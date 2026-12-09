<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\PublicPublicationPolicy as Policy;
use PDO;

/** อ่านเฉพาะรูปที่มีความสัมพันธ์กับเนื้อหาสาธารณะ */
final class PublicMediaRepository
{
    public function __construct(private PDO $pdo) {}

    public function find(string $kind, string $id): ?array
    {
        if (
            preg_match('/\A[1-9][0-9]{0,19}\z/', $id) !== 1
            || (
                strlen($id) === 20
                && strcmp($id, '18446744073709551615') > 0
            )
        ) {
            return null;
        }

        $select = 'SELECT a.storage_key, a.mime_type, a.byte_size ';

        $from = match ($kind) {

            // โลโก้และภาพปกทัวร์นาเมนต์
            'tournament-logo', 'tournament-cover' =>
            'FROM tournaments AS t
                 JOIN media_assets AS a ON a.asset_id = t.' .
                (
                    $kind === 'tournament-logo'
                    ? 'logo_asset_id'
                    : 'cover_asset_id'
                ) .
                ' WHERE t.tournament_id = :id
                  AND ' . Policy::TOURNAMENT,

            // ไอคอนประเภทกีฬา
            'sport-icon' =>
            'FROM sports AS s
                 JOIN media_assets AS a
                    ON a.asset_id = s.icon_asset_id

                 WHERE s.sport_id = :id

                   AND EXISTS (
                       SELECT 1

                       FROM tournament_sports AS ts

                       JOIN tournaments AS t
                         ON t.tournament_id = ts.tournament_id

                       WHERE ts.sport_id = s.sport_id
                         AND ' . Policy::TOURNAMENT . '
                         AND ' . Policy::SPORT . '
                   )',

            // Banner ประชาสัมพันธ์
            'banner' =>
            'FROM cms_banners AS b

                 JOIN media_assets AS a
                    ON a.asset_id = b.asset_id

                 WHERE b.banner_id = :id
                   AND ' . Policy::BANNER,

            // ภาพปกข่าวที่เผยแพร่แล้ว
            'post-cover' =>
            'FROM v_public_pr_posts AS p

                 JOIN tournaments AS t
                    ON t.tournament_id = p.tournament_id

                 JOIN pr_post_media AS pm
                    ON pm.tournament_id = p.tournament_id
                   AND pm.post_id = p.post_id

                 JOIN media_assets AS a
                    ON a.asset_id = pm.asset_id

                 WHERE p.post_id = :id
                   AND ' . Policy::TOURNAMENT,

            default => null,
        };

        if ($from === null) {
            return null;
        }

        $order = $kind === 'post-cover'
            ? ' ORDER BY pm.sort_order, pm.asset_id'
            : '';

        $statement = $this->pdo->prepare(
            $select
                . $from
                . ' AND '
                . Policy::IMAGE
                . $order
                . ' LIMIT 1'
        );

        $statement->execute([
            'id' => $id,
        ]);

        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }
}
