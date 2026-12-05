<?php

// หน้าที่: ตรวจสิทธิ์จากฐานข้อมูล
// การทำงาน: ค้นหาสิทธิ์ระดับระบบและระดับโครงการของผู้ใช้

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class PermissionRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * ตรวจสิทธิ์ระดับระบบของผู้ใช้
     */
    public function hasSystemPermission(
        string $userId,
        string $permissionCode
    ): bool {
        $statement = $this->pdo->prepare(
            "SELECT 1
             FROM users AS u
             JOIN system_user_roles AS ur
                ON ur.user_id = u.user_id
               AND ur.scope = u.scope
             JOIN role_permissions AS rp
                ON rp.role_code = ur.role_code
               AND rp.scope = ur.scope
             WHERE u.user_id = :user_id
               AND u.status = 'ACTIVE'
               AND u.scope = 'SYSTEM'
               AND rp.permission_code = :permission_code
             LIMIT 1"
        );

        $statement->execute([
            'user_id' => $userId,
            'permission_code' => $permissionCode,
        ]);

        return $statement->fetchColumn() !== false;
    }

    /**
     * ตรวจสิทธิ์ระดับโครงการของผู้ใช้
     */
    public function hasTournamentPermission(
        string $userId,
        string $tournamentId,
        string $permissionCode
    ): bool {
        $statement = $this->pdo->prepare(
            "SELECT 1
             FROM users AS u
             JOIN tournament_staff AS staff
                ON staff.user_id = u.user_id
               AND staff.scope = u.scope
             JOIN role_permissions AS rp
                ON rp.role_code = staff.role_code
               AND rp.scope = staff.scope
             WHERE u.user_id = :user_id
               AND u.status = 'ACTIVE'
               AND u.scope = 'TOURNAMENT'
               AND staff.tournament_id = :tournament_id
               AND staff.status = 'ACTIVE'
               AND rp.permission_code = :permission_code
             LIMIT 1"
        );

        $statement->execute([
            'user_id' => $userId,
            'tournament_id' => $tournamentId,
            'permission_code' => $permissionCode,
        ]);

        return $statement->fetchColumn() !== false;
    }
}
