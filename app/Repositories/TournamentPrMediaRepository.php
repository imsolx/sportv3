<?php

declare(strict_types=1);

namespace App\Repositories;

use DomainException;
use PDO;
use PDOStatement;
use RuntimeException;

final class TournamentPrMediaRepository
{
    public const MAX_IMAGES = 8;

    private const IMAGE_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    private TournamentPrRepository $posts;
    private TournamentPrWriteRepository $drafts;
    private MediaRepository $assets;

    public function __construct(private PDO $pdo)
    {
        $this->posts = new TournamentPrRepository($pdo);
        $this->drafts = new TournamentPrWriteRepository($pdo);
        $this->assets = new MediaRepository($pdo);
    }

    public function listPostMedia(string $tournamentId, string $postId): array
    {
        return $this->posts->listPostMedia($tournamentId, $postId);
    }

    /**
     * Attach a stored news image. The caller owns the transaction and rolls it
     * back on failure, including if other work in the same transaction fails.
     */
    public function attachImage(
        string $tournamentId,
        string $userId,
        string $postId,
        string $expectedUpdatedAt,
        array $image
    ): string {
        $this->lockDraft($tournamentId, $userId, $postId, $expectedUpdatedAt);
        $scope = ['tournament_id' => $tournamentId, 'post_id' => $postId];
        $current = $this->mediaOrder($scope);

        if (count($current) >= self::MAX_IMAGES) {
            throw new DomainException('แนบรูปประกอบข่าวได้สูงสุด 8 รูป', 422);
        }

        $storageKey = $image['storage_key'] ?? null;
        $mimeType = $image['mime_type'] ?? null;
        $originalName = $image['original_name'] ?? null;
        $byteSize = $image['byte_size'] ?? null;
        $altText = $image['alt_text'] ?? null;
        $caption = $image['caption'] ?? null;

        if (
            !$this->isNewsImage($storageKey, $mimeType)
            || !is_string($originalName)
            || preg_match('/\A.{1,255}\z/us', $originalName) !== 1
            || !is_int($byteSize)
            || $byteSize < 1
            || !$this->validOptionalText($altText)
            || !$this->validOptionalText($caption)
        ) {
            throw new DomainException('ข้อมูลรูปประกอบข่าวไม่ถูกต้อง', 422);
        }

        $assetId = $this->assets->create(
            $userId,
            $storageKey,
            $originalName,
            $mimeType,
            $byteSize,
            $altText
        );

        $this->writeOrder($scope, $current, array_keys($current));
        $this->query(
            'INSERT INTO pr_post_media (tournament_id, post_id, asset_id, sort_order, caption)
             VALUES (:tournament_id, :post_id, :asset_id, :sort_order, :caption)',
            $scope + ['asset_id' => $assetId, 'sort_order' => count($current), 'caption' => $caption]
        );
        $this->touchDraft($scope);

        return $assetId;
    }

    /**
     * Replace the order using a complete list of the post's attached asset IDs.
     */
    public function reorderImages(
        string $tournamentId,
        string $userId,
        string $postId,
        string $expectedUpdatedAt,
        array $assetIds
    ): bool {
        $this->lockDraft($tournamentId, $userId, $postId, $expectedUpdatedAt);
        $scope = ['tournament_id' => $tournamentId, 'post_id' => $postId];
        $current = $this->mediaOrder($scope);
        $order = [];

        foreach ($assetIds as $assetId) {
            if (is_int($assetId)) {
                $assetId = (string) $assetId;
            }
            if (!is_string($assetId) || !$this->validId($assetId)) {
                throw new DomainException('รหัสรูปประกอบข่าวไม่ถูกต้อง', 422);
            }
            $order[] = $assetId;
        }

        if (
            count($order) !== count($current)
            || count(array_unique($order)) !== count($current)
            || array_diff($order, array_keys($current)) !== []
        ) {
            throw new DomainException('ต้องระบุรูปประกอบข่าวที่แนบไว้ทั้งหมดอย่างละหนึ่งครั้ง', 422);
        }

        if (!$this->writeOrder($scope, $current, $order)) {
            return false;
        }

        $this->touchDraft($scope);

        return true;
    }

    public function removeImage(
        string $tournamentId,
        string $userId,
        string $postId,
        string $assetId,
        string $expectedUpdatedAt
    ): bool {
        if (!$this->validId($assetId)) {
            throw new DomainException('รหัสรูปประกอบข่าวไม่ถูกต้อง', 422);
        }

        $this->lockDraft($tournamentId, $userId, $postId, $expectedUpdatedAt);
        $scope = ['tournament_id' => $tournamentId, 'post_id' => $postId];
        $removed = $this->query(
            'DELETE FROM pr_post_media
             WHERE tournament_id = :tournament_id AND post_id = :post_id AND asset_id = :asset_id',
            $scope + ['asset_id' => $assetId]
        );

        if ($removed->rowCount() === 0) {
            return false;
        }

        $current = $this->mediaOrder($scope);
        $this->writeOrder($scope, $current, array_keys($current));
        $this->touchDraft($scope);

        return true;
    }

    public function findPreviewForUser(
        string $tournamentId,
        string $userId,
        string $postId,
        string $assetId
    ): ?array {
        if (
            !$this->validId($tournamentId) || !$this->validId($userId)
            || !$this->validId($postId) || !$this->validId($assetId)
        ) {
            return null;
        }

        $asset = $this->query(
            "SELECT a.asset_id, a.storage_key, a.original_name, a.mime_type, a.byte_size, a.alt_text
             FROM pr_post_media AS pm
             JOIN media_assets AS a ON a.asset_id = pm.asset_id
             JOIN tournaments AS t ON t.tournament_id = pm.tournament_id
             JOIN tournament_staff AS staff ON staff.tournament_id = t.tournament_id
             JOIN users AS u ON u.user_id = staff.user_id AND u.scope = staff.scope
             JOIN role_permissions AS rp ON rp.role_code = staff.role_code AND rp.scope = staff.scope
             WHERE pm.tournament_id = :tournament_id AND pm.post_id = :post_id AND pm.asset_id = :asset_id
               AND t.deleted_at IS NULL AND u.user_id = :user_id AND u.scope = 'TOURNAMENT'
               AND u.status = 'ACTIVE' AND staff.status = 'ACTIVE'
               AND rp.permission_code = 'tournament.pr.manage'
             LIMIT 1",
            ['tournament_id' => $tournamentId, 'post_id' => $postId, 'asset_id' => $assetId, 'user_id' => $userId]
        )->fetch(PDO::FETCH_ASSOC);

        if ($asset === false || !$this->isNewsImage($asset['storage_key'], $asset['mime_type'])) {
            return null;
        }

        return $asset;
    }

    private function lockDraft(
        string $tournamentId,
        string $userId,
        string $postId,
        string $expectedUpdatedAt
    ): void {
        if (!$this->validId($tournamentId) || !$this->validId($userId) || !$this->validId($postId)) {
            throw new DomainException('รหัสโครงการ ผู้ใช้ หรือข่าวไม่ถูกต้อง', 422);
        }
        if (!$this->pdo->inTransaction()) {
            throw new RuntimeException('News media changes require an active transaction.');
        }

        $this->drafts->lockDraftForUpdate($tournamentId, $postId, $userId, $expectedUpdatedAt);
    }

    private function mediaOrder(array $scope): array
    {
        $rows = $this->query(
            'SELECT asset_id, sort_order FROM pr_post_media
             WHERE tournament_id = :tournament_id AND post_id = :post_id
             ORDER BY sort_order, asset_id FOR UPDATE',
            $scope
        );

        return array_map('intval', $rows->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    private function writeOrder(array $scope, array $current, array $order): bool
    {
        $changed = false;
        foreach ($order as $position => $assetId) {
            if ($current[$assetId] === $position) {
                continue;
            }

            $this->query(
                'UPDATE pr_post_media SET sort_order = :sort_order
                 WHERE tournament_id = :tournament_id AND post_id = :post_id AND asset_id = :asset_id',
                $scope + ['asset_id' => $assetId, 'sort_order' => $position]
            );
            $changed = true;
        }

        return $changed;
    }

    private function touchDraft(array $scope): void
    {
        $this->query(
            'UPDATE pr_posts
             SET updated_at = GREATEST(UTC_TIMESTAMP(6), DATE_ADD(updated_at, INTERVAL 1 MICROSECOND))
             WHERE tournament_id = :tournament_id AND post_id = :post_id',
            $scope
        );
    }

    private function query(string $sql, array $parameters): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);

        return $statement;
    }

    private function validId(string $id): bool
    {
        return preg_match('/\A[1-9][0-9]{0,19}\z/', $id) === 1
            && (strlen($id) < 20 || strcmp($id, '18446744073709551615') <= 0);
    }

    private function validOptionalText($text): bool
    {
        return $text === null || (is_string($text) && preg_match('/\A.{0,255}\z/us', $text) === 1);
    }

    private function isNewsImage($storageKey, $mimeType): bool
    {
        return is_string($storageKey) && is_string($mimeType)
            && isset(self::IMAGE_EXTENSIONS[$mimeType])
            && preg_match('~\Apr/news-[a-f0-9]{32}\.(jpg|png|webp)\z~', $storageKey, $matches) === 1
            && $matches[1] === self::IMAGE_EXTENSIONS[$mimeType];
    }
}
