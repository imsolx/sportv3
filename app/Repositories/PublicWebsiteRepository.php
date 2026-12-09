<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\PublicPublicationPolicy as Policy;
use PDO;

/**
 * หน้าที่: อ่านข้อมูลที่เผยแพร่ได้สำหรับ Public Landing Page
 * ใช้ฐานข้อมูลเดิม ไม่เขียนข้อมูลหรือเรียก Admin RBAC
 */
final class PublicWebsiteRepository
{
    public function __construct(private PDO $pdo) {}


    // ==========================================
    // 1. ทัวร์นาเมนต์ที่กำลังแข่งขัน
    // ==========================================

    public function listActiveTournaments(
        int $limit = 3
    ): array {

        return $this->rows(
            "SELECT
                t.tournament_id,
                t.slug,
                t.name,
                t.short_name,
                t.location_text,
                t.starts_on,
                t.ends_on,
                t.status,
                t.logo_asset_id,
                t.cover_asset_id

             FROM tournaments AS t

             WHERE " . Policy::TOURNAMENT . "
               AND " . Policy::ACTIVE_TOURNAMENT . "

             ORDER BY
                t.starts_on IS NULL,
                t.starts_on,
                t.tournament_id

             LIMIT :row_limit",

            $limit
        );
    }


    // ==========================================
    // 2. หมวดหมู่กีฬาที่กำลังจัดแข่งขัน
    // ==========================================

    public function listActiveSports(
        int $limit = 8
    ): array {

        // รวมกีฬาชนิดเดียวกันจากหลายทัวร์นาเมนต์
        // นับจำนวนทัวร์นาเมนต์โดยไม่ซ้ำ

        return $this->rows(
            "SELECT
                s.sport_id,
                s.code,
                s.name_th,
                s.name_en,
                s.icon_asset_id,

                COUNT(
                    DISTINCT ts.tournament_id
                ) AS tournament_count

             FROM sports AS s

             JOIN tournament_sports AS ts
                ON ts.sport_id = s.sport_id

             JOIN tournaments AS t
                ON t.tournament_id = ts.tournament_id

             WHERE " . Policy::TOURNAMENT . "
               AND " . Policy::ACTIVE_TOURNAMENT . "
               AND " . Policy::SPORT . "
               AND " . Policy::ACTIVE_SPORT . "

             GROUP BY
                s.sport_id,
                s.code,
                s.name_th,
                s.name_en,
                s.icon_asset_id

             ORDER BY
                s.name_th,
                s.sport_id

             LIMIT :row_limit",

            $limit
        );
    }


    // ==========================================
    // 3. Banner ประชาสัมพันธ์
    // ==========================================

    public function listBanners(
        int $limit = 8
    ): array {

        return $this->rows(
            "SELECT
                b.banner_id,
                b.title,
                b.asset_id,
                b.target_url,
                b.sort_order,
                a.alt_text

             FROM cms_banners AS b

             JOIN media_assets AS a
                ON a.asset_id = b.asset_id

             WHERE " . Policy::BANNER . "
               AND " . Policy::IMAGE . "

             ORDER BY
                b.sort_order,
                b.banner_id

             LIMIT :row_limit",

            $limit
        );
    }


    // ==========================================
    // 4. ข่าวและไฮไลท์การแข่งขัน
    // ==========================================

    public function listLatestPosts(
        int $limit = 3
    ): array {

        // ใช้ Database View เดิมที่กรองข่าว
        // PUBLISHED และทัวร์ที่เผยแพร่แล้ว

        return $this->rows(
            "SELECT
                p.post_id,
                p.tournament_id,
                p.slug,
                p.post_type,
                p.title,
                p.excerpt,
                p.publish_at,
                p.pinned,
                t.name AS tournament_name,

                (
                    SELECT pm.asset_id

                    FROM pr_post_media AS pm

                    JOIN media_assets AS a
                        ON a.asset_id = pm.asset_id

                    WHERE pm.tournament_id = p.tournament_id
                      AND pm.post_id = p.post_id
                      AND " . Policy::IMAGE . "

                    ORDER BY
                        pm.sort_order,
                        pm.asset_id

                    LIMIT 1

                ) AS cover_asset_id

             FROM v_public_pr_posts AS p

             JOIN tournaments AS t
                ON t.tournament_id = p.tournament_id

             WHERE " . Policy::TOURNAMENT . "

             ORDER BY
                p.pinned DESC,
                p.publish_at DESC,
                p.post_id DESC

             LIMIT :row_limit",

            $limit
        );
    }


    // ==========================================
    // 5. เนื้อหาหน้าเว็บไซต์จาก CMS
    // ==========================================

    public function findPublishedPage(
        string $slug
    ): ?array {

        if ($slug === '' || strlen($slug) > 640) {
            return null;
        }

        $statement = $this->pdo->prepare(
            "SELECT
                p.page_id,
                p.slug,
                p.title,
                p.body,
                p.publish_at

             FROM cms_pages AS p

             WHERE p.slug = :slug
               AND " . Policy::PAGE . "

             LIMIT 1"
        );

        $statement->execute([
            'slug' => $slug,
        ]);

        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false
            ? null
            : $row;
    }


    // ==========================================
    // 6. Shared Read Query
    // ==========================================

    private function rows(
        string $sql,
        int $limit
    ): array {

        $statement = $this->pdo->prepare($sql);

        $statement->bindValue(
            ':row_limit',
            max(1, min(50, $limit)),
            PDO::PARAM_INT
        );

        $statement->execute();

        return $statement->fetchAll(
            PDO::FETCH_ASSOC
        );
    }
}
