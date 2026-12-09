<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

/**
 * หน้าที่: ตรวจสอบสิทธิ์ผู้ใช้งานจากฐานข้อมูล
 * การทำงาน:
 * - ตรวจสอบสิทธิ์ระดับระบบ
 * - ตรวจสอบสิทธิ์ระดับโครงการ
 * - ดึงรายการ Permission สำหรับ Navigation
 * - ตรวจสอบสิทธิ์สร้างโครงการใหม่
 */

final class PermissionRepository
{
    public function __construct(private PDO $pdo) {}


    // ==========================================
    // 1. System Permission
    // ==========================================

    public function hasSystemPermission(
        string $userId,
        string $permissionCode
    ): bool {
        return in_array($permissionCode, $this->getSystemPermissionCodes($userId), true);
    }

    public function getSystemPermissionCodes(string $userId): array
    {
        $statement = $this->pdo->prepare(
            "SELECT DISTINCT rp.permission_code
             FROM users AS u

             JOIN system_user_roles AS ur
                ON ur.user_id = u.user_id
               AND ur.scope = u.scope

             JOIN role_permissions AS rp
                ON rp.role_code = ur.role_code
               AND rp.scope = ur.scope

             WHERE u.user_id = :user_id
               AND u.status = 'ACTIVE'
               AND u.scope = 'SYSTEM'"
        );

        $statement->execute([
            'user_id' => $userId,
        ]);

        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }


    // ==========================================
    // 2. Tournament Permission
    // ==========================================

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

             JOIN tournaments AS t
                ON t.tournament_id = staff.tournament_id
               AND t.deleted_at IS NULL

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


    // ==========================================
    // 3. Tournament Permission Codes
    // ==========================================

    /**
     * ดึง Permission ทั้งหมดของผู้ใช้ภายในโครงการ
     * สำหรับ Navigation Service
     */
    public function getTournamentPermissionCodes(
        string $userId,
        string $tournamentId
    ): array {

        $statement = $this->pdo->prepare(
            "SELECT DISTINCT rp.permission_code

             FROM users AS u

             JOIN tournament_staff AS staff
                ON staff.user_id = u.user_id
               AND staff.scope = u.scope

             JOIN tournaments AS t
                ON t.tournament_id = staff.tournament_id
               AND t.deleted_at IS NULL

             JOIN role_permissions AS rp
                ON rp.role_code = staff.role_code
               AND rp.scope = staff.scope

             WHERE u.user_id = :user_id
               AND u.status = 'ACTIVE'
               AND u.scope = 'TOURNAMENT'
               AND staff.tournament_id = :tournament_id
               AND staff.status = 'ACTIVE'

             ORDER BY rp.permission_code ASC"
        );

        $statement->execute([
            'user_id' => $userId,
            'tournament_id' => $tournamentId,
        ]);

        return array_map(
            'strval',
            $statement->fetchAll(PDO::FETCH_COLUMN)
        );
    }


    // ==========================================
    // 4. Tournament Creation Permission
    // ==========================================

    /**
     * ตรวจสอบสิทธิ์สร้างโครงการระดับบัญชี
     * ไม่จำเป็นต้องเป็นสมาชิกของโครงการเดิม
     */
    public function canCreateTournament(
        string $userId
    ): bool {

        // ปฏิเสธ User ID ที่ไม่ถูกต้อง
        if (
            !ctype_digit($userId)
            || ltrim($userId, '0') === ''
        ) {
            return false;
        }

        $statement = $this->pdo->prepare(
            "SELECT 1

             FROM users AS u

             WHERE u.user_id = :user_id
               AND u.scope = 'TOURNAMENT'
               AND u.status = 'ACTIVE'
               AND u.can_create_tournament = 1

               AND EXISTS (

                   SELECT 1

                   FROM role_permissions AS rp

                   WHERE rp.role_code = 'OPERATION_ADMIN'
                     AND rp.scope = 'TOURNAMENT'
                     AND rp.permission_code = 'tournament.create'

               )

             LIMIT 1"
        );

        $statement->execute([
            'user_id' => $userId,
        ]);

        return $statement->fetchColumn() !== false;
    }
}
