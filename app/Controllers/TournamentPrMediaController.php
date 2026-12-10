<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\TournamentPrMediaService;
use DomainException;

final class TournamentPrMediaController
{
    public function __construct(private TournamentPrMediaService $media) {}

    public function handleMutation(string $tournamentId, string $postId, array $input, mixed $file = null): array
    {
        return match ($input['action'] ?? null) {
            'upload' => $this->media->uploadForCurrentUser($tournamentId, $postId, $input, $file),
            'reorder' => $this->media->reorderForCurrentUser($tournamentId, $postId, $input),
            'remove' => $this->media->removeForCurrentUser($tournamentId, $postId, $input),
            default => throw new DomainException('คำสั่งจัดการรูปภาพไม่ถูกต้อง', 422),
        };
    }

    public function handlePreview(string $tournamentId, string $postId, string $assetId): ?array
    {
        return $this->media->previewForCurrentUser($tournamentId, $postId, $assetId);
    }
}
