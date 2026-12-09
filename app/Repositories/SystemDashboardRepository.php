<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\PublicPublicationPolicy as Policy;
use PDO;

final class SystemDashboardRepository
{
    public function __construct(private PDO $pdo) {}

    public function counts(): array
    {
        return $this->pdo->query(
            "SELECT
                (SELECT COUNT(*) FROM users) AS users,
                (SELECT COUNT(*) FROM tournaments WHERE deleted_at IS NULL) AS tournaments,
                (SELECT COUNT(*) FROM sports WHERE is_active = 1) AS sports,
                (SELECT COUNT(*) FROM cms_banners AS b JOIN media_assets AS a ON a.asset_id = b.asset_id
                    WHERE " . Policy::BANNER . " AND " . Policy::IMAGE . ") AS banners"
        )->fetch(PDO::FETCH_ASSOC);
    }

    public function recentSystemActivity(): array
    {
        return $this->pdo->query(
            'SELECT log.action_code, log.created_at, actor.display_name AS actor_name
             FROM audit_logs AS log
             LEFT JOIN users AS actor ON actor.user_id = log.actor_user_id
             WHERE log.tournament_id IS NULL
             ORDER BY log.created_at DESC, log.audit_id DESC
             LIMIT 8'
        )->fetchAll(PDO::FETCH_ASSOC);
    }
}
