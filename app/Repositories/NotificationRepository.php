<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;
use RuntimeException;

final class NotificationRepository
{
    public function __construct(private PDO $pdo) {}

    public function insertMembershipAdded(
        string $userId,
        string $tournamentId,
        string $roleCode
    ): void {
        $statement = $this->pdo->prepare(
            "INSERT INTO notifications (
                recipient_user_id, tournament_id, notification_type, title, message, role_name
             )
             SELECT ?, ?, 'TOURNAMENT_MEMBERSHIP_ADDED', ?, ?, name_th
             FROM roles WHERE role_code = ? AND scope = 'TOURNAMENT'"
        );
        $statement->execute([
            $userId,
            $tournamentId,
            'คุณได้รับการเพิ่มเป็นทีมงาน',
            'บทบาทใหม่พร้อมใช้งานในทัวร์นาเมนท์',
            $roleCode,
        ]);

        if ($statement->rowCount() !== 1) {
            throw new RuntimeException('Unable to create membership notification.');
        }
    }

    public function latestForUser(string $userId): array
    {
        $statement = $this->pdo->prepare(
            "SELECT n.notification_id, n.title, n.message, n.role_name, n.read_at, n.created_at,
                    t.name AS tournament_name
             FROM notifications n
             JOIN tournaments t ON t.tournament_id = n.tournament_id
             WHERE n.recipient_user_id = ? AND t.deleted_at IS NULL
             ORDER BY n.created_at DESC, n.notification_id DESC
             LIMIT 10"
        );
        $statement->execute([$userId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function unreadCount(string $userId): int
    {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*) FROM notifications n
             JOIN tournaments t ON t.tournament_id = n.tournament_id
             WHERE n.recipient_user_id = ? AND n.read_at IS NULL AND t.deleted_at IS NULL'
        );
        $statement->execute([$userId]);

        return (int) $statement->fetchColumn();
    }

    public function tournamentForNotification(string $userId, string $notificationId): ?string
    {
        $statement = $this->pdo->prepare(
            'SELECT tournament_id FROM notifications WHERE recipient_user_id = ? AND notification_id = ?'
        );
        $statement->execute([$userId, $notificationId]);
        $tournamentId = $statement->fetchColumn();

        return $tournamentId === false ? null : (string) $tournamentId;
    }

    public function markRead(string $userId, string $notificationId): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE notifications SET read_at = UTC_TIMESTAMP(6)
             WHERE recipient_user_id = ? AND notification_id = ? AND read_at IS NULL'
        );
        $statement->execute([$userId, $notificationId]);
    }

    public function markAllRead(string $userId): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE notifications SET read_at = UTC_TIMESTAMP(6)
             WHERE recipient_user_id = ? AND read_at IS NULL'
        );
        $statement->execute([$userId]);
    }
}
