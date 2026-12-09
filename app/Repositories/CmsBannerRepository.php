<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;
use App\Services\PublicPublicationPolicy as Policy;

final class CmsBannerRepository
{
    public function __construct(private PDO $pdo) {}

    public function listAll(): array
    {
        return $this->pdo->query(
            "SELECT b.*, COALESCE(b.alt_text, a.alt_text) AS display_alt,
                CASE
                    WHEN b.is_active = 0 THEN 'INACTIVE'
                    WHEN b.ends_at <= UTC_TIMESTAMP(6) THEN 'EXPIRED'
                    WHEN " . Policy::BANNER . " THEN 'PUBLISHED'
                    ELSE 'SCHEDULED'
                END AS publication_status
             FROM cms_banners b JOIN media_assets a ON a.asset_id = b.asset_id
             ORDER BY b.sort_order, b.banner_id"
        )->fetchAll();
    }

    public function findForUpdate(string $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT * FROM cms_banners WHERE banner_id = :id FOR UPDATE'
        );
        $statement->execute(['id' => $id]);
        return $statement->fetch() ?: null;
    }

    public function previewAsset(string $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT a.storage_key, a.mime_type, a.byte_size
             FROM cms_banners b JOIN media_assets a ON a.asset_id = b.asset_id
             WHERE b.banner_id = :id'
        );
        $statement->execute(['id' => $id]);
        return $statement->fetch() ?: null;
    }

    public function create(array $fields): string
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO cms_banners (title, alt_text, asset_id, target_url, sort_order, starts_at, ends_at, is_active)
             VALUES (:title, :alt_text, :asset_id, :target_url, :sort_order, :starts_at, :ends_at, 0)'
        );
        $statement->execute($fields);
        return $this->pdo->lastInsertId();
    }

    public function update(string $id, array $fields): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE cms_banners
             SET title = :title, alt_text = :alt_text, asset_id = :asset_id, target_url = :target_url,
                 sort_order = :sort_order, starts_at = :starts_at, ends_at = :ends_at,
                 revision = revision + 1
             WHERE banner_id = :id'
        );
        $statement->execute(['id' => $id] + $fields);
    }

    public function setActive(string $id, string $active): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE cms_banners SET is_active = :active, revision = revision + 1 WHERE banner_id = :id'
        );
        $statement->execute(['active' => $active, 'id' => $id]);
    }

    public function audit(string $actor, string $action, string $id, ?array $before, array $after): void
    {
        $statement = $this->pdo->prepare(
            "INSERT INTO audit_logs (actor_user_id, action_code, entity_table, entity_key, before_json, after_json)
             VALUES (:actor, :action, 'cms_banners', :id, :before, :after)"
        );
        $statement->execute([
            'actor' => $actor,
            'action' => 'system.cms.banner.' . $action,
            'id' => $id,
            'before' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'after' => json_encode($after, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]);
    }
}
