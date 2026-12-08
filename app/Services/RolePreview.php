<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

final class RolePreview
{
    public function __construct(private PDO $pdo) {}

    public static function isLocal(): bool
    {
        $host = strtolower($_SERVER['HTTP_HOST'] ?? '');

        return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
            && preg_match('/\A(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]+)?\z/', $host) === 1
            && !isset($_SERVER['HTTP_FORWARDED'])
            && !isset($_SERVER['HTTP_X_FORWARDED_FOR']);
    }

    public function options(array $account): array
    {
        if (!self::isLocal()) {
            return [];
        }

        // Only the fixture seed accounts in their original fixture project are eligible.
        $statement = $this->pdo->prepare(
            "SELECT DISTINCT t.tournament_id, t.name AS tournament_name,
                    r.role_code, r.name_th AS role_name,
                    u.user_id, u.display_name, u.email, u.scope
             FROM tournaments t
             JOIN tournament_staff s ON s.tournament_id = t.tournament_id
             JOIN roles r ON r.role_code = s.role_code AND r.scope = s.scope
             JOIN users u ON u.user_id = s.user_id AND u.scope = s.scope
             JOIN audit_logs project_fixture
               ON project_fixture.tournament_id = t.tournament_id
              AND project_fixture.action_code = 'test.fixture.created'
              AND project_fixture.entity_table = 'tournaments'
              AND BINARY project_fixture.entity_key = CAST(t.tournament_id AS CHAR)
             WHERE s.status = 'ACTIVE' AND u.status = 'ACTIVE'
               AND (
                   (BINARY JSON_UNQUOTE(JSON_EXTRACT(project_fixture.after_json, '$.user_id')) = CAST(u.user_id AS CHAR)
                    AND s.role_code = 'OPERATION_ADMIN')
                   OR EXISTS (
                       SELECT 1 FROM audit_logs user_fixture
                       WHERE user_fixture.tournament_id = t.tournament_id
                         AND user_fixture.action_code = 'test.fixture.created'
                         AND user_fixture.entity_table = 'users'
                         AND BINARY user_fixture.entity_key = CAST(u.user_id AS CHAR)
                         AND BINARY JSON_UNQUOTE(JSON_EXTRACT(user_fixture.after_json, '$.role_code')) = s.role_code
                   )
               )
               AND (
                   EXISTS (
                       SELECT 1 FROM system_user_roles admin
                       WHERE admin.user_id = :system_user AND admin.scope = 'SYSTEM'
                         AND admin.role_code = 'SYSTEM_ADMIN'
                   )
                   OR EXISTS (
                       SELECT 1 FROM tournament_staff admin
                       WHERE admin.user_id = :project_user AND admin.tournament_id = t.tournament_id
                         AND admin.status = 'ACTIVE' AND admin.role_code = 'OPERATION_ADMIN'
                   )
               )
             ORDER BY t.name, t.tournament_id, r.name_th, u.user_id"
        );
        $statement->execute([
            'system_user' => $account['user_id'],
            'project_user' => $account['user_id'],
        ]);

        $options = [];
        foreach ($statement->fetchAll() as $option) {
            $key = $option['tournament_id'] . ':' . $option['role_code'];
            $options[$key] ??= $option;
        }

        return $options;
    }
}
