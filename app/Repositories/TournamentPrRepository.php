<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

/**
 * หน้าที่: อ่านข้อมูลข่าวประชาสัมพันธ์ภายในทัวร์นาเมนต์
 * ทุก Query สำหรับผู้จัดการข่าวต้องอยู่ภายใต้
 * Tournament Context และสิทธิ์ของผู้ใช้งาน
 */
final class TournamentPrRepository
{
    private const PERMISSION = 'tournament.pr.manage';

    private const POST_TYPES = [
        'NEWS',
        'ANNOUNCEMENT',
        'HIGHLIGHT',
    ];

    private const POST_STATUSES = [
        'DRAFT',
        'SCHEDULED',
        'PUBLISHED',
        'ARCHIVED',
    ];

    private const EFFECTIVE_STATUS_SQL = "
    CASE
        WHEN p.status = 'SCHEDULED'
             AND p.publish_at IS NOT NULL
             AND p.publish_at <= UTC_TIMESTAMP(6)
        THEN 'PUBLISHED'
        ELSE p.status
    END
";

    public function __construct(private PDO $pdo) {}

    // ==========================================
    // 1. ตรวจสอบขอบเขตงานประชาสัมพันธ์
    // ==========================================

    public function findContext(
        string $tournamentId,
        string $userId
    ): ?array {

        if (
            !$this->validId($tournamentId)
            || !$this->validId($userId)
        ) {
            return null;
        }

        $statement = $this->pdo->prepare(
            "SELECT
                t.tournament_id,
                t.name,
                t.status,
                staff.staff_id,
                staff.user_id,
                staff.role_code

             FROM tournaments AS t

             JOIN tournament_staff AS staff
                ON staff.tournament_id = t.tournament_id

             JOIN users AS u
                ON u.user_id = staff.user_id
                AND u.scope = staff.scope

             JOIN role_permissions AS rp
                ON rp.role_code = staff.role_code
                AND rp.scope = staff.scope

             WHERE t.tournament_id = :tournament_id
               AND t.deleted_at IS NULL

               AND u.user_id = :user_id
               AND u.status = 'ACTIVE'
               AND u.scope = 'TOURNAMENT'

               AND staff.status = 'ACTIVE'
               AND rp.permission_code = :permission

             LIMIT 1"
        );

        $statement->execute([
            'tournament_id' => $tournamentId,
            'user_id' => $userId,
            'permission' => self::PERMISSION,
        ]);

        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }


    // ==========================================
    // 2. นับจำนวนข่าวตามสถานะ
    // ==========================================

    public function getSummary(
        string $tournamentId
    ): array {

        $this->assertId($tournamentId);

        $effectiveStatus = self::EFFECTIVE_STATUS_SQL;

        $statement = $this->pdo->prepare(

            "SELECT

                COUNT(*) AS total,

                COALESCE(
                    SUM(({$effectiveStatus}) = 'DRAFT'), 0
                ) AS draft,

                COALESCE(
                    SUM(({$effectiveStatus}) = 'SCHEDULED'), 0
                ) AS scheduled,

                COALESCE(
                    SUM(({$effectiveStatus}) = 'PUBLISHED'), 0
                ) AS published,

                COALESCE(
                    SUM(({$effectiveStatus}) = 'ARCHIVED'), 0
                ) AS archived

             FROM pr_posts AS p

             WHERE p.tournament_id = :tournament_id"
        );

        $statement->execute([
            'tournament_id' => $tournamentId,
        ]);

        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return array_map(
            'intval',
            $row === false ? [] : $row
        );
    }


    // ==========================================
    // 3. อ่านรายการข่าว
    // ==========================================

    public function listPosts(
        string $tournamentId,
        string $search = '',
        string $type = '',
        string $status = '',
        int $limit = 15,
        int $offset = 0
    ): array {

        [$where, $params] = $this->buildFilters(
            $tournamentId,
            $search,
            $type,
            $status
        );

        $limit = max(1, min(50, $limit));
        $offset = max(0, $offset);

        $sql = "
            SELECT
                p.post_id,
                p.tournament_id,
                p.author_staff_id,
                p.slug,
                p.post_type,
                p.title,
                p.excerpt,
                p.status AS stored_status,
                " . self::EFFECTIVE_STATUS_SQL . " AS status,
                p.publish_at,
                p.pinned,
                p.created_at,
                p.updated_at,

                u.display_name AS author_name,

                (
                    SELECT pm.asset_id

                    FROM pr_post_media AS pm

                    JOIN media_assets AS a
                        ON a.asset_id = pm.asset_id

                    WHERE pm.tournament_id = p.tournament_id
                      AND pm.post_id = p.post_id
                      AND a.mime_type IN (
                          'image/jpeg',
                          'image/png',
                          'image/webp'
                      )
                      AND a.byte_size > 0

                    ORDER BY
                        pm.sort_order,
                        pm.asset_id

                    LIMIT 1

                ) AS cover_asset_id

            FROM pr_posts AS p

            JOIN tournament_staff AS staff
                ON staff.tournament_id = p.tournament_id
                AND staff.staff_id = p.author_staff_id

            JOIN users AS u
                ON u.user_id = staff.user_id

            WHERE {$where}

            ORDER BY
                p.updated_at DESC,
                p.post_id DESC

            LIMIT :row_limit
            OFFSET :row_offset
        ";

        $statement = $this->pdo->prepare($sql);

        foreach ($params as $key => $value) {
            $statement->bindValue(
                ':' . $key,
                $value,
                PDO::PARAM_STR
            );
        }

        $statement->bindValue(
            ':row_limit',
            $limit,
            PDO::PARAM_INT
        );

        $statement->bindValue(
            ':row_offset',
            $offset,
            PDO::PARAM_INT
        );

        $statement->execute();

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }


    // ==========================================
    // 4. นับข่าวสำหรับ Pagination
    // ==========================================

    public function countPosts(
        string $tournamentId,
        string $search = '',
        string $type = '',
        string $status = ''
    ): int {

        [$where, $params] = $this->buildFilters(
            $tournamentId,
            $search,
            $type,
            $status
        );

        $statement = $this->pdo->prepare(
            "SELECT COUNT(*)
             FROM pr_posts AS p
             WHERE {$where}"
        );

        $statement->execute($params);

        return (int) $statement->fetchColumn();
    }


    // ==========================================
    // 5. อ่านรายละเอียดข่าว
    // ==========================================

    public function findPost(
        string $tournamentId,
        string $postId
    ): ?array {

        if (
            !$this->validId($tournamentId)
            || !$this->validId($postId)
        ) {
            return null;
        }

        $statement = $this->pdo->prepare(
            "SELECT
                p.post_id,
                p.tournament_id,
                p.author_staff_id,
                p.slug,
                p.post_type,
                p.title,
                p.excerpt,
                p.body,
                p.status AS stored_status,
                " . self::EFFECTIVE_STATUS_SQL . " AS status,
                p.publish_at,
                p.pinned,
                p.created_at,
                p.updated_at,

                u.display_name AS author_name

             FROM pr_posts AS p

             JOIN tournament_staff AS staff
                ON staff.tournament_id = p.tournament_id
                AND staff.staff_id = p.author_staff_id

             JOIN users AS u
                ON u.user_id = staff.user_id

             WHERE p.tournament_id = :tournament_id
               AND p.post_id = :post_id

             LIMIT 1"
        );

        $statement->execute([
            'tournament_id' => $tournamentId,
            'post_id' => $postId,
        ]);

        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }


    // ==========================================
    // 6. อ่านรูปประกอบข่าว
    // ==========================================

    public function listPostMedia(
        string $tournamentId,
        string $postId
    ): array {

        $this->assertId($tournamentId);
        $this->assertId($postId);

        $statement = $this->pdo->prepare(
            "SELECT
                pm.asset_id,
                pm.sort_order,
                pm.caption,

                a.original_name,
                a.alt_text,
                a.mime_type,
                a.byte_size

             FROM pr_post_media AS pm

             JOIN pr_posts AS p
                ON p.tournament_id = pm.tournament_id
                AND p.post_id = pm.post_id

             JOIN media_assets AS a
                ON a.asset_id = pm.asset_id

             WHERE pm.tournament_id = :tournament_id
               AND pm.post_id = :post_id

             ORDER BY
                pm.sort_order,
                pm.asset_id"
        );

        $statement->execute([
            'tournament_id' => $tournamentId,
            'post_id' => $postId,
        ]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }


    // ==========================================
    // 7. Shared Query Filters
    // ==========================================

    private function buildFilters(
        string $tournamentId,
        string $search,
        string $type,
        string $status
    ): array {

        $this->assertId($tournamentId);

        $conditions = [
            'p.tournament_id = :tournament_id',
        ];

        $params = [
            'tournament_id' => $tournamentId,
        ];

        if ($type !== '') {

            if (!in_array($type, self::POST_TYPES, true)) {
                throw new \InvalidArgumentException(
                    'Invalid post type.'
                );
            }

            $conditions[] = 'p.post_type = :post_type';
            $params['post_type'] = $type;
        }

        if ($status !== '') {

            if (!in_array($status, self::POST_STATUSES, true)) {
                throw new \InvalidArgumentException(
                    'Invalid post status.'
                );
            }

            $conditions[] =
                '(' . self::EFFECTIVE_STATUS_SQL . ') = :post_status';

            $params['post_status'] = $status;
        }

        $search = trim($search);

        if ($search !== '') {

            // ค้นหาแบบข้อความตรงตัว
            // ไม่ให้ % และ _ เปลี่ยนความหมายของ LIKE

            $escaped = str_replace(
                ['!', '%', '_'],
                ['!!', '!%', '!_'],
                $search
            );

            $conditions[] =
                "p.title LIKE :search ESCAPE '!'";

            $params['search'] = '%' . $escaped . '%';
        }

        return [
            implode(' AND ', $conditions),
            $params,
        ];
    }


    // ==========================================
    // 8. Identifier Validation
    // ==========================================

    private function validId(string $id): bool
    {
        return preg_match(
            '/\A[1-9][0-9]{0,19}\z/',
            $id
        ) === 1
            && (
                strlen($id) < 20
                || strcmp($id, '18446744073709551615') <= 0
            );
    }

    private function assertId(string $id): void
    {
        if (!$this->validId($id)) {

            throw new \InvalidArgumentException(
                'Invalid identifier.'
            );
        }
    }
}
