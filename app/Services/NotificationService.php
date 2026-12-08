<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\NotificationRepository;
use App\Repositories\TournamentRepository;
use DomainException;

final class NotificationService
{
    public function __construct(
        private NotificationRepository $notifications,
        private TournamentRepository $tournaments
    ) {}

    public function inbox(string $userId): array
    {
        return [
            'notifications' => $this->notifications->latestForUser($userId),
            'unread_count' => $this->notifications->unreadCount($userId),
        ];
    }

    public function open(string $userId, string $notificationId): string
    {
        $tournamentId = $this->notifications->tournamentForNotification($userId, $notificationId);
        if ($tournamentId === null) {
            throw new DomainException('ไม่พบการแจ้งเตือน', 404);
        }

        $this->notifications->markRead($userId, $notificationId);

        if ($this->tournaments->findOneForUser($tournamentId, $userId) === null) {
            throw new DomainException('คุณไม่มีสิทธิ์เข้าถึงทัวร์นาเมนท์นี้แล้ว', 403);
        }

        return $tournamentId;
    }

    public function markAllRead(string $userId): void
    {
        $this->notifications->markAllRead($userId);
    }
}
