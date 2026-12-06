<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;
use RuntimeException;

final class TournamentStaffRepository
{
    public function __construct(private PDO $pdo) {}

    public function roles(): array
    {
        return $this->pdo->query(
            "SELECT role_code, name_th FROM roles
             WHERE scope = 'TOURNAMENT' ORDER BY name_th"
        )->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function counts(string $id): array
    {
        $statement = $this->pdo->prepare(
            "SELECT COUNT(*) AS total,
                    COUNT(CASE WHEN status = 'ACTIVE' THEN 1 END) AS active,
                    COUNT(CASE WHEN status = 'SUSPENDED' THEN 1 END) AS suspended
             FROM tournament_staff WHERE tournament_id = ?"
        );
        $statement->execute([$id]);
        return $statement->fetch();
    }

    public function list(string $id, string $search, string $role): array
    {
        $sql = "SELECT s.staff_id, s.role_code, r.name_th AS role_name,
                       s.status, u.display_name, u.email, u.status AS account_status
                FROM tournament_staff s
                JOIN users u ON u.user_id = s.user_id AND u.scope = s.scope
                JOIN roles r ON r.role_code = s.role_code AND r.scope = s.scope
                WHERE s.tournament_id = ?";
        $params = [$id];

        if ($search !== '') {
            $pattern = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $sql .= " AND (u.display_name LIKE ? ESCAPE '!' OR u.email LIKE ? ESCAPE '!')";
            array_push($params, $pattern, $pattern);
        }
        if ($role !== '') {
            $sql .= ' AND s.role_code = ?';
            $params[] = $role;
        }

        $statement = $this->pdo->prepare($sql . ' ORDER BY u.display_name, s.staff_id');
        $statement->execute($params);
        return $statement->fetchAll();
    }

    public function transaction(callable $write): void
    {
        $this->pdo->beginTransaction();
        try {
            $write();
            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    public function lockTournamentStatus(string $id): ?string
    {
        $statement = $this->pdo->prepare(
            'SELECT status FROM tournaments WHERE tournament_id = ? FOR UPDATE'
        );
        $statement->execute([$id]);
        $status = $statement->fetchColumn();
        return $status === false ? null : $status;
    }

    // Lock both membership and its permission mapping before writing, so a
    // concurrent account suspension or permission revocation cannot race the save.
    public function lockAuthorization(string $id, string $actor, string $permission): bool
    {
        $statement = $this->pdo->prepare(
            "SELECT s.staff_id
             FROM tournament_staff s
             JOIN users u ON u.user_id = s.user_id AND u.scope = s.scope
             JOIN role_permissions rp ON rp.role_code = s.role_code AND rp.scope = s.scope
             WHERE s.tournament_id = ? AND s.user_id = ?
               AND s.scope = 'TOURNAMENT' AND s.status = 'ACTIVE'
               AND u.status = 'ACTIVE' AND rp.permission_code = ?
             FOR UPDATE"
        );
        $statement->execute([$id, $actor, $permission]);
        return $statement->fetchColumn() !== false;
    }

    public function lockEligibleAccount(string $email): ?string
    {
        $statement = $this->pdo->prepare(
            "SELECT user_id FROM users
             WHERE email = ? AND scope = 'TOURNAMENT' AND status = 'ACTIVE'
             FOR UPDATE"
        );
        $statement->execute([$email]);
        $userId = $statement->fetchColumn();
        return $userId === false ? null : (string) $userId;
    }

    public function isMember(string $id, string $userId): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT staff_id FROM tournament_staff WHERE tournament_id = ? AND user_id = ? FOR UPDATE'
        );
        $statement->execute([$id, $userId]);
        return $statement->fetchColumn() !== false;
    }

    public function add(string $id, string $userId, string $role): string
    {
        $statement = $this->pdo->prepare(
            "INSERT INTO tournament_staff (tournament_id, user_id, role_code, scope, status)
             VALUES (?, ?, ?, 'TOURNAMENT', 'ACTIVE')"
        );
        $statement->execute([$id, $userId, $role]);
        return $this->pdo->lastInsertId();
    }

    public function lockMember(string $id, string $staffId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT s.role_code, s.status, u.status AS account_status
             FROM tournament_staff s
             JOIN users u ON u.user_id = s.user_id AND u.scope = s.scope
             WHERE s.tournament_id = ? AND s.staff_id = ?
             FOR UPDATE'
        );
        $statement->execute([$id, $staffId]);
        return $statement->fetch() ?: null;
    }

    public function hasPendingWork(string $id, string $staffId): bool
    {
        // Finished results and past reviews/settings remain attributable to the
        // same staff row. Current assignments and unfinished work block the change.
        $queries = [
            'SELECT 1 FROM sport_staff_assignments WHERE tournament_id = ? AND staff_id = ?',
            "SELECT 1 FROM match_results WHERE tournament_id = ? AND entered_by_staff_id = ?
             AND status IN ('DRAFT', 'SUBMITTED')",
            "SELECT 1 FROM pr_posts WHERE tournament_id = ? AND author_staff_id = ?
             AND status IN ('DRAFT', 'SCHEDULED')",
        ];

        foreach ($queries as $sql) {
            $statement = $this->pdo->prepare($sql . ' LIMIT 1 FOR UPDATE');
            $statement->execute([$id, $staffId]);
            if ($statement->fetchColumn() !== false) {
                return true;
            }
        }

        return false;
    }

    public function update(string $id, string $staffId, string $role, string $status): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE tournament_staff SET role_code = ?, status = ?
             WHERE tournament_id = ? AND staff_id = ?'
        );
        $statement->execute([$role, $status, $id, $staffId]);
        if ($statement->rowCount() !== 1) {
            throw new RuntimeException('Staff update affected an unexpected number of rows.');
        }
    }

    public function audit(
        string $id,
        string $actor,
        string $staffId,
        string $action,
        ?array $before,
        array $after
    ): void {
        $statement = $this->pdo->prepare(
            "INSERT INTO audit_logs
                 (tournament_id, actor_user_id, action_code, entity_table, entity_key, before_json, after_json)
             VALUES (?, ?, ?, 'tournament_staff', ?, ?, ?)"
        );
        $statement->execute([
            $id,
            $actor,
            $action,
            $staffId,
            $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            json_encode($after, JSON_THROW_ON_ERROR),
        ]);
    }
}
