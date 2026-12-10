<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;
use DomainException;
use RuntimeException;
use Throwable;


/**
 * หน้าที่: บันทึกข้อมูลข่าวประชาสัมพันธ์
 *
 * การทำงาน:
 * - ตรวจสิทธิ์ซ้ำภายใน Transaction
 * - ตรวจสถานะทัวร์นาเมนท์
 * - สร้างและแก้ไขฉบับร่าง
 * - ป้องกัน Concurrent Update
 * - บันทึก Audit Log
 *
 * ข้อมูล fields ต้องผ่าน Validation
 * จาก Service ก่อนเรียก Repository
 */
final class TournamentPrWriteRepository
{
    private const PERMISSION =
    'tournament.pr.manage';

    private const EDITABLE_TOURNAMENT_STATUSES = [
        'DRAFT',
        'PUBLISHED',
        'ONGOING',
        'COMPLETED',
    ];

    public function __construct(private PDO $pdo) {}


    // ==========================================
    // 1. สร้างข่าวฉบับร่าง
    // ==========================================

    public function createDraft(
        string $tournamentId,
        string $userId,
        array $fields
    ): string {

        $this->assertId($tournamentId);
        $this->assertId($userId);

        return $this->transaction(

            function () use (
                $tournamentId,
                $userId,
                $fields
            ): string {

                // ตรวจสิทธิ์จากฐานข้อมูล
                // และหา Staff ID ฝั่ง Server

                $context = $this->lockEditableContext(
                    $tournamentId,
                    $userId
                );

                $staffId = (string)
                $context['staff_id'];


                // สร้าง Slug ที่ไม่ขึ้นกับหัวข้อข่าว
                // เพื่อรักษา URL เมื่อเปลี่ยนชื่อข่าว

                $slug = 'post-'
                    . bin2hex(random_bytes(16));


                // บังคับข่าวใหม่เป็น DRAFT เสมอ

                $statement = $this->pdo->prepare(

                    "INSERT INTO pr_posts (

                        tournament_id,
                        author_staff_id,
                        slug,
                        post_type,
                        title,
                        excerpt,
                        body,
                        status,
                        publish_at,
                        pinned

                    ) VALUES (

                        :tournament_id,
                        :author_staff_id,
                        :slug,
                        :post_type,
                        :title,
                        :excerpt,
                        :body,
                        'DRAFT',
                        NULL,
                        0

                    )"
                );

                $statement->execute([

                    'tournament_id' =>
                    $tournamentId,

                    'author_staff_id' =>
                    $staffId,

                    'slug' => $slug,

                    'post_type' =>
                    $fields['post_type'],

                    'title' =>
                    $fields['title'],

                    'excerpt' =>
                    $fields['excerpt'],

                    'body' =>
                    $fields['body'],

                ]);


                $postId = $this->pdo->lastInsertId();

                if (
                    !is_string($postId)
                    || !$this->validId($postId)
                ) {

                    throw new RuntimeException(
                        'Unable to obtain created post ID.'
                    );
                }


                // อ่านข้อมูลหลังบันทึกสำหรับ Audit

                $after = $this->requirePostForUpdate(
                    $tournamentId,
                    $postId
                );


                $this->writeAuditLog(

                    $tournamentId,

                    $userId,

                    $postId,

                    'tournament.pr.post.create',

                    null,

                    $after
                );

                return $postId;
            }
        );
    }


    // ==========================================
    // 2. แก้ไขข่าวฉบับร่าง
    // ==========================================

    public function updateDraft(
        string $tournamentId,
        string $userId,
        string $postId,
        string $expectedUpdatedAt,
        array $fields
    ): bool {

        $this->assertId($tournamentId);
        $this->assertId($userId);
        $this->assertId($postId);

        return $this->transaction(

            function () use (
                $tournamentId,
                $userId,
                $postId,
                $expectedUpdatedAt,
                $fields
            ): bool {

                $before = $this->lockDraftForUpdate(
                    $tournamentId,
                    $postId,
                    $userId,
                    $expectedUpdatedAt
                );

                // ไม่บันทึกซ้ำหากข้อมูลไม่เปลี่ยน

                $changed =
                    $before['post_type']
                    !== $fields['post_type']

                    || $before['title']
                    !== $fields['title']

                    || $before['excerpt']
                    !== $fields['excerpt']

                    || $before['body']
                    !== $fields['body'];

                if (!$changed) {
                    return false;
                }


                // แก้เฉพาะเนื้อหา
                // ไม่เปลี่ยน Slug, Author หรือ Status
                //
                // เพิ่ม updated_at แบบ Monotonic
                // เพื่อไม่ให้ Version ใหม่ซ้ำกับค่าเดิม

                $statement = $this->pdo->prepare(

                    "UPDATE pr_posts

                     SET

                        post_type = :post_type,

                        title = :title,

                        excerpt = :excerpt,

                        body = :body,

                        updated_at = GREATEST(

                            UTC_TIMESTAMP(6),

                            DATE_ADD(
                                updated_at,
                                INTERVAL 1 MICROSECOND
                            )
                        )

                     WHERE tournament_id = :tournament_id

                       AND post_id = :post_id

                       AND status = 'DRAFT'

                       AND updated_at = :expected_updated_at"
                );


                $statement->execute([

                    'tournament_id' =>
                    $tournamentId,

                    'post_id' =>
                    $postId,

                    'post_type' =>
                    $fields['post_type'],

                    'title' =>
                    $fields['title'],

                    'excerpt' =>
                    $fields['excerpt'],

                    'body' =>
                    $fields['body'],

                    'expected_updated_at' =>
                    $expectedUpdatedAt,

                ]);


                if ($statement->rowCount() !== 1) {

                    throw new DomainException(
                        'ไม่สามารถบันทึกข้อมูลข่าวได้ '
                            . 'กรุณาโหลดข้อมูลล่าสุด',
                        409
                    );
                }


                // อ่านข้อมูลหลังแก้ไข

                $after = $this->requirePostForUpdate(
                    $tournamentId,
                    $postId
                );


                // บันทึก Before / After

                $this->writeAuditLog(

                    $tournamentId,

                    $userId,

                    $postId,

                    'tournament.pr.post.update',

                    $before,

                    $after
                );

                return true;
            }
        );
    }



    // ==========================================
    // 2.1 Publication & Scheduled Management
    // ==========================================

    public function changePublication(
        string $tournamentId,
        string $userId,
        string $postId,
        string $expectedUpdatedAt,
        string $action,
        ?string $scheduledAtUtc = null
    ): array {

        $this->assertId($tournamentId);
        $this->assertId($userId);
        $this->assertId($postId);

        $allowedActions = [
            'publish',
            'schedule',
            'unpublish',
            'cancel_schedule',
            'archive',
            'restore',
            'pin',
            'unpin',
        ];

        if (!in_array($action, $allowedActions, true)) {
            throw new DomainException(
                'คำสั่งเผยแพร่ข่าวไม่ถูกต้อง',
                422
            );
        }

        if ($action === 'schedule') {

            $scheduledAtUtc = $this->validateScheduledUtc(
                $scheduledAtUtc
            );
        } elseif ($scheduledAtUtc !== null) {

            throw new DomainException(
                'คำสั่งนี้ไม่รองรับการตั้งเวลา',
                422
            );
        }

        return $this->transaction(

            function () use (
                $tournamentId,
                $userId,
                $postId,
                $expectedUpdatedAt,
                $action,
                $scheduledAtUtc
            ): array {

                // 1. ตรวจ Permission และล็อกข้อมูล

                $context = $this->lockEditableContext(
                    $tournamentId,
                    $userId
                );

                $before = $this->requirePostForUpdate(
                    $tournamentId,
                    $postId
                );

                if (
                    (string) $before['updated_at']
                    !== $expectedUpdatedAt
                ) {
                    throw new DomainException(
                        'ข่าวสารนี้ถูกแก้ไขแล้ว '
                            . 'กรุณาโหลดข้อมูลล่าสุด',
                        409
                    );
                }


                // 2. อ่านเวลาปัจจุบันจากฐานข้อมูล

                $now = $this->pdo
                    ->query('SELECT UTC_TIMESTAMP(6)')
                    ->fetchColumn();

                if (!is_string($now)) {
                    throw new RuntimeException(
                        'Unable to retrieve database time.'
                    );
                }


                // 3. คำนวณ Effective Status

                $storedStatus = (string) $before['status'];

                $effectiveStatus = $storedStatus;

                $publishAt = $before['publish_at'];

                $pinned = (int) $before['pinned'];

                if (
                    $storedStatus === 'SCHEDULED'
                    && $publishAt !== null
                    && strcmp((string) $publishAt, $now) <= 0
                ) {

                    $effectiveStatus = 'PUBLISHED';
                }

                $status = $effectiveStatus;


                // 4. ตรวจ State Transition

                $allowedStatuses = match ($action) {

                    'publish', 'schedule' => [
                        'DRAFT',
                        'SCHEDULED',
                    ],

                    'unpublish' => [
                        'PUBLISHED',
                    ],

                    'cancel_schedule' => [
                        'SCHEDULED',
                    ],

                    'archive' => [
                        'DRAFT',
                        'SCHEDULED',
                        'PUBLISHED',
                    ],

                    'restore' => [
                        'ARCHIVED',
                    ],

                    'pin', 'unpin' => [
                        'PUBLISHED',
                    ],
                };

                if (!in_array(
                    $effectiveStatus,
                    $allowedStatuses,
                    true
                )) {

                    throw new DomainException(
                        'สถานะข่าวมีการเปลี่ยนแปลง '
                            . 'กรุณาโหลดข้อมูลล่าสุด',
                        409
                    );
                }


                // 5. ตรวจ Tournament Publication Policy

                if (
                    in_array(
                        $action,
                        ['publish', 'schedule', 'pin'],
                        true
                    )

                    && !in_array(
                        $context['status'],
                        [
                            'PUBLISHED',
                            'ONGOING',
                            'COMPLETED',
                        ],
                        true
                    )
                ) {

                    throw new DomainException(
                        'โครงการยังไม่อยู่ในสถานะ'
                            . 'ที่อนุญาตให้เผยแพร่ข่าว',
                        409
                    );
                }


                // 6. กำหนดสถานะใหม่ตาม Action

                switch ($action) {

                    case 'publish':

                        $status = 'PUBLISHED';
                        $publishAt = $now;
                        $pinned = 0;

                        break;


                    case 'schedule':

                        // ตรวจเวลาซ้ำหลังได้รับ Lock

                        if (
                            $scheduledAtUtc === null

                            || strcmp(
                                $scheduledAtUtc,
                                $now
                            ) <= 0
                        ) {

                            throw new DomainException(
                                'เวลาเผยแพร่ต้องเป็นเวลาในอนาคต',
                                422
                            );
                        }

                        $status = 'SCHEDULED';
                        $publishAt = $scheduledAtUtc;
                        $pinned = 0;

                        break;


                    case 'unpublish':

                    case 'cancel_schedule':

                    case 'restore':

                        $status = 'DRAFT';
                        $publishAt = null;
                        $pinned = 0;

                        break;


                    case 'archive':

                        $status = 'ARCHIVED';

                        if ($effectiveStatus !== 'PUBLISHED') {
                            $publishAt = null;
                        }

                        $pinned = 0;

                        break;


                    case 'pin':

                        $pinned = 1;

                        break;


                    case 'unpin':

                        $pinned = 0;

                        break;
                }


                // 7. ตรวจ No-op Mutation

                if (
                    $status === $effectiveStatus

                    && $publishAt === $before['publish_at']

                    && $pinned === (int) $before['pinned']
                ) {

                    return [
                        'changed' => false,
                        'post_id' => $postId,
                        'status' => $effectiveStatus,
                        'publish_at' => $publishAt,
                        'pinned' => $pinned,
                        'updated_at' => $expectedUpdatedAt,
                    ];
                }


                // 8. บันทึกสถานะใหม่

                $statement = $this->pdo->prepare(

                    "UPDATE pr_posts

                     SET status = :status,

                         publish_at = :publish_at,

                         pinned = :pinned,

                         updated_at = GREATEST(
                             UTC_TIMESTAMP(6),
                             DATE_ADD(
                                 updated_at,
                                 INTERVAL 1 MICROSECOND
                             )
                         )

                     WHERE tournament_id = :tournament_id

                       AND post_id = :post_id

                       AND status = :previous_status

                       AND updated_at = :expected_updated_at"
                );

                $statement->execute([

                    'status' => $status,

                    'publish_at' => $publishAt,

                    'pinned' => $pinned,

                    'tournament_id' => $tournamentId,

                    'post_id' => $postId,

                    // ใช้สถานะจริงในฐานข้อมูล
                    // ไม่ใช้ Effective Status ใน WHERE

                    'previous_status' => $storedStatus,

                    'expected_updated_at' =>
                    $expectedUpdatedAt,

                ]);

                if ($statement->rowCount() !== 1) {

                    throw new DomainException(
                        'ข้อมูลข่าวมีการเปลี่ยนแปลง '
                            . 'กรุณาโหลดข้อมูลล่าสุด',
                        409
                    );
                }


                // 9. อ่านผลลัพธ์และบันทึก Audit

                $after = $this->requirePostForUpdate(
                    $tournamentId,
                    $postId
                );

                $this->writeAuditLog(

                    $tournamentId,

                    $userId,

                    $postId,

                    'tournament.pr.post.' . $action,

                    $before,

                    $after
                );

                return [

                    'changed' => true,

                    'post_id' => $postId,

                    'status' => (string) $after['status'],

                    'publish_at' => $after['publish_at'],

                    'pinned' => (int) $after['pinned'],

                    'updated_at' =>
                    (string) $after['updated_at'],

                ];
            }
        );
    }


    // ==========================================
    // 2.2 Scheduled UTC Validation
    // ==========================================

    private function validateScheduledUtc(
        ?string $value
    ): string {

        if (
            $value === null

            || preg_match(
                '/\A[0-9]{4}-[0-9]{2}-[0-9]{2}'
                    . ' [0-9]{2}:[0-9]{2}:[0-9]{2}'
                    . '\.[0-9]{6}\z/',
                $value
            ) !== 1
        ) {

            throw new DomainException(
                'วันเวลาเผยแพร่ไม่ถูกต้อง',
                422
            );
        }

        $format = 'Y-m-d H:i:s.u';

        $date = \DateTimeImmutable::createFromFormat(
            '!' . $format,
            $value,
            new \DateTimeZone('UTC')
        );

        if (
            $date === false

            || $date->format($format) !== $value

            || strcmp(
                $value,
                '1000-01-01 00:00:00.000000'
            ) < 0
        ) {

            throw new DomainException(
                'วันเวลาเผยแพร่ไม่ถูกต้อง',
                422
            );
        }

        return $value;
    }


    // ==========================================
    // 3. Authorization และ Context Lock
    // ==========================================

    /**
     * Verify access and lock the current draft within the caller's transaction.
     */
    public function lockDraftForUpdate(
        string $tournamentId,
        string $postId,
        string $userId,
        string $expectedUpdatedAt
    ): array {
        if (!$this->pdo->inTransaction()) {
            throw new RuntimeException('Draft locking requires an active transaction.');
        }

        $this->lockEditableContext($tournamentId, $userId);
        $draft = $this->requirePostForUpdate($tournamentId, $postId);

        if ($draft['status'] !== 'DRAFT') {
            throw new DomainException('สามารถแก้ไขได้เฉพาะข่าวฉบับร่าง', 409);
        }

        if ((string) $draft['updated_at'] !== $expectedUpdatedAt) {
            throw new DomainException('ข่าวสารนี้ถูกแก้ไขแล้ว กรุณาโหลดข้อมูลล่าสุด', 409);
        }

        return $draft;
    }

    private function lockEditableContext(
        string $tournamentId,
        string $userId
    ): array {

        $statement = $this->pdo->prepare(

            "SELECT

                t.tournament_id,
                t.status,
                staff.staff_id,
                staff.role_code,
                u.user_id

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

               AND u.scope = 'TOURNAMENT'

               AND u.status = 'ACTIVE'

               AND staff.status = 'ACTIVE'

               AND rp.permission_code = :permission

             LIMIT 1

             FOR UPDATE"
        );


        $statement->execute([

            'tournament_id' =>
            $tournamentId,

            'user_id' =>
            $userId,

            'permission' =>
            self::PERMISSION,

        ]);


        $context = $statement->fetch(
            PDO::FETCH_ASSOC
        );

        if ($context === false) {

            throw new DomainException(
                'คุณไม่มีสิทธิ์จัดการข่าวสารของโครงการนี้',
                403
            );
        }


        if (!in_array(

            $context['status'],

            self::EDITABLE_TOURNAMENT_STATUSES,

            true

        )) {

            throw new DomainException(
                'ไม่สามารถแก้ไขข่าวสาร '
                    . 'ในสถานะโครงการปัจจุบัน',
                409
            );
        }


        return $context;
    }


    // ==========================================
    // 4. อ่านและล็อกข้อมูลข่าว
    // ==========================================

    private function requirePostForUpdate(
        string $tournamentId,
        string $postId
    ): array {

        $statement = $this->pdo->prepare(

            "SELECT

                post_id,
                tournament_id,
                author_staff_id,
                slug,
                post_type,
                title,
                excerpt,
                body,
                status,
                publish_at,
                pinned,
                created_at,
                updated_at

             FROM pr_posts

             WHERE tournament_id = :tournament_id

               AND post_id = :post_id

             LIMIT 1

             FOR UPDATE"
        );


        $statement->execute([

            'tournament_id' =>
            $tournamentId,

            'post_id' =>
            $postId,

        ]);


        $post = $statement->fetch(
            PDO::FETCH_ASSOC
        );

        if ($post === false) {

            throw new DomainException(
                'ไม่พบข่าวสารที่ต้องการ',
                404
            );
        }

        return $post;
    }


    // ==========================================
    // 5. Audit Log
    // ==========================================

    private function writeAuditLog(
        string $tournamentId,
        string $userId,
        string $postId,
        string $action,
        ?array $before,
        array $after
    ): void {

        $statement = $this->pdo->prepare(

            "INSERT INTO audit_logs (

                actor_user_id,
                tournament_id,
                action_code,
                entity_table,
                entity_key,
                before_json,
                after_json

             ) VALUES (

                :actor_user_id,
                :tournament_id,
                :action_code,
                'pr_posts',
                :entity_key,
                :before_json,
                :after_json

             )"
        );


        $statement->execute([

            'actor_user_id' =>
            $userId,

            'tournament_id' =>
            $tournamentId,

            'action_code' =>
            $action,

            'entity_key' =>
            $postId,

            'before_json' =>
            $before === null

                ? null

                : json_encode(
                    $before,
                    JSON_UNESCAPED_UNICODE
                        | JSON_THROW_ON_ERROR
                ),

            'after_json' =>
            json_encode(
                $after,
                JSON_UNESCAPED_UNICODE
                    | JSON_THROW_ON_ERROR
            ),

        ]);


        if ($statement->rowCount() !== 1) {

            throw new RuntimeException(
                'Unable to write PR audit log.'
            );
        }
    }


    // ==========================================
    // 6. Transaction Manager
    // ==========================================

    private function transaction(
        callable $operation
    ): mixed {

        if ($this->pdo->inTransaction()) {

            throw new RuntimeException(
                'Unexpected nested PR transaction.'
            );
        }


        $this->pdo->beginTransaction();

        try {

            $result = $operation();

            $this->pdo->commit();

            return $result;
        } catch (Throwable $exception) {

            if ($this->pdo->inTransaction()) {

                $this->pdo->rollBack();
            }

            throw $exception;
        }
    }


    // ==========================================
    // 7. Identifier Validation
    // ==========================================

    private function validId(string $id): bool
    {
        return preg_match(
            '/\A[1-9][0-9]{0,19}\z/',
            $id
        ) === 1

            && (
                strlen($id) < 20

                || strcmp(
                    $id,
                    '18446744073709551615'
                ) <= 0
            );
    }


    private function assertId(string $id): void
    {
        if (!$this->validId($id)) {

            throw new DomainException(
                'รหัสข้อมูลไม่ถูกต้อง',
                422
            );
        }
    }
}
