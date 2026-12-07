<?php

declare(strict_types=1);

/**
 * หน้าที่: ทดสอบการถอน Permission ภายในโครงการ
 * การทำงาน:
 * - ตรวจสอบสิทธิ์ก่อนและหลังถอน Permission
 * - ตรวจสอบรายการเมนูจาก NavigationService
 * - ตรวจสอบผลกระทบต่อ Role อื่น
 * - Rollback การเปลี่ยนแปลงทั้งหมด
 */

use App\Repositories\PermissionRepository;
use App\Services\NavigationService;

// อนุญาตให้เรียกใช้ผ่าน CLI เท่านั้น
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);

require_once $root
    . '/app/Repositories/PermissionRepository.php';

require_once $root
    . '/app/Services/NavigationService.php';

$pdo = null;
$passed = 0;

$tournamentId = '1';

$testEmail = 'sport-manager@test.local';

$targetRole = 'SPORT_MANAGER';

$targetPermission = 'tournament.teams.manage';

// ฟังก์ชันตรวจสอบผลการทดสอบ
$assert = function (
    bool $condition,
    string $message
) use (&$passed): void {

    if (!$condition) {
        throw new RuntimeException(
            '[FAIL] ' . $message
        );
    }

    $passed++;

    echo "[PASS] {$message}\n";
};

try {

    // ==========================================
    // 1. Database Connection
    // ==========================================

    $pdo = require $root . '/config/database.php';

    if (!$pdo instanceof PDO) {
        throw new RuntimeException(
            'Invalid database connection.'
        );
    }

    $pdo->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    if (
        $pdo->query('SELECT DATABASE()')
        ->fetchColumn() !== 'sportv3'
    ) {
        throw new RuntimeException(
            'Unexpected database.'
        );
    }

    // ตรวจสอบว่าตารางรองรับ Transaction
    $engine = $pdo->query(
        "SELECT ENGINE
         FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'role_permissions'"
    )->fetchColumn();

    if (strtoupper((string) $engine) !== 'INNODB') {

        throw new RuntimeException(
            'role_permissions must use InnoDB.'
        );
    }


    // ==========================================
    // 2. ตรวจสอบบัญชีทดสอบ
    // ==========================================

    $statement = $pdo->prepare(
        "SELECT u.user_id
         FROM users AS u
         JOIN tournament_staff AS staff
            ON staff.user_id = u.user_id
           AND staff.scope = u.scope
         WHERE u.email = :email
           AND u.scope = 'TOURNAMENT'
           AND u.status = 'ACTIVE'
           AND staff.tournament_id = :tournament_id
           AND staff.role_code = :role_code
           AND staff.status = 'ACTIVE'
         LIMIT 1"
    );

    $statement->execute([
        'email' => $testEmail,
        'tournament_id' => $tournamentId,
        'role_code' => $targetRole,
    ]);

    $userId = $statement->fetchColumn();

    if ($userId === false) {

        throw new RuntimeException(
            'Sport Manager test account not found.'
        );
    }

    $userId = (string) $userId;


    // ==========================================
    // 3. เตรียม Navigation Service
    // ==========================================

    $permissionRepository =
        new PermissionRepository($pdo);

    $navigationService =
        new NavigationService(
            $permissionRepository
        );

    $config = require $root
        . '/config/navigation.php';

    $menuDefinitions =
        $config[$targetRole] ?? [];

    $getMenuKeys = function () use (
        $navigationService,
        $userId,
        $tournamentId,
        $menuDefinitions
    ): array {

        $menus = $navigationService
            ->getTournamentMenus(
                $userId,
                $tournamentId,
                $menuDefinitions
            );

        return array_column($menus, 'key');
    };


    // ==========================================
    // 4. เริ่ม Transaction
    // ==========================================

    $pdo->beginTransaction();

    // เก็บข้อมูล Permission ก่อนทดสอบ
    $originalPermissions = $permissionRepository
        ->getTournamentPermissionCodes(
            $userId,
            $tournamentId
        );

    $originalMenus = $getMenuKeys();

    // Operation Admin ของโครงการ 1
    $adminPermissions = $permissionRepository
        ->getTournamentPermissionCodes(
            '2',
            $tournamentId
        );


    // ==========================================
    // TEST 1: ตรวจสอบเมนูเดิม
    // ==========================================

    $assert(
        $originalMenus === [
            'sports',
            'teams',
            'competitions',
            'staff-assignments',
            'results-write',
        ],
        'Sport Manager has all 5 expected menus.'
    );


    // ==========================================
    // TEST 2: ตรวจสอบ Permission เดิม
    // ==========================================

    $assert(
        $permissionRepository
            ->hasTournamentPermission(
                $userId,
                $tournamentId,
                $targetPermission
            ),
        'Team management permission exists.'
    );


    // ==========================================
    // 5. ถอนสิทธิ์จัดการทีมชั่วคราว
    // ==========================================

    $statement = $pdo->prepare(
        "DELETE FROM role_permissions
         WHERE role_code = :role_code
           AND scope = 'TOURNAMENT'
           AND permission_code = :permission_code"
    );

    $statement->execute([
        'role_code' => $targetRole,
        'permission_code' => $targetPermission,
    ]);

    if ($statement->rowCount() !== 1) {

        throw new RuntimeException(
            'Unexpected number of deleted permissions.'
        );
    }


    // ==========================================
    // TEST 3: ตรวจสอบสิทธิ์หลังถอน
    // ==========================================

    $assert(
        !$permissionRepository
            ->hasTournamentPermission(
                $userId,
                $tournamentId,
                $targetPermission
            ),
        'Revoked permission is denied.'
    );


    // ==========================================
    // TEST 4: ตรวจสอบรายการเมนูหลังถอน
    // ==========================================

    $expectedMenus = array_values(
        array_filter(
            $originalMenus,
            fn($key) => $key !== 'teams'
        )
    );

    $assert(
        $getMenuKeys() === $expectedMenus,
        'Team menu is removed. Other 4 menus remain.'
    );


    // ==========================================
    // TEST 5: ตรวจสอบ Role อื่น
    // ==========================================

    $currentAdminPermissions = $permissionRepository
        ->getTournamentPermissionCodes(
            '2',
            $tournamentId
        );

    $assert(
        in_array(
            $targetPermission,
            $adminPermissions,
            true
        )
            && $adminPermissions === $currentAdminPermissions,
        'Operation Admin permissions are unaffected.'
    );


    // ==========================================
    // 6. ถอน Permission ทั้งหมดชั่วคราว
    // ==========================================

    $statement = $pdo->prepare(
        "DELETE FROM role_permissions
         WHERE role_code = :role_code
           AND scope = 'TOURNAMENT'"
    );

    $statement->execute([
        'role_code' => $targetRole,
    ]);


    // ==========================================
    // TEST 6: ตรวจสอบกรณีไม่มีสิทธิ์
    // ==========================================

    $assert(
        $permissionRepository
            ->getTournamentPermissionCodes(
                $userId,
                $tournamentId
            ) === [],
        'Sport Manager has no permissions.'
    );


    // ==========================================
    // TEST 7: ตรวจสอบ Fail Closed
    // ==========================================

    $assert(
        $getMenuKeys() === [],
        'No management menus are returned.'
    );


    // ==========================================
    // 7. คืนค่า Permission เดิม
    // ==========================================

    $pdo->rollBack();

    echo "\n[ROLLBACK] Changes rolled back.\n\n";


    // ==========================================
    // TEST 8: ตรวจสอบข้อมูลหลัง Rollback
    // ==========================================

    $restoredPermissions = $permissionRepository
        ->getTournamentPermissionCodes(
            $userId,
            $tournamentId
        );

    $assert(
        $restoredPermissions === $originalPermissions,
        'Original permissions are restored.'
    );


    // ==========================================
    // TEST 9: ตรวจสอบเมนูหลัง Rollback
    // ==========================================

    $assert(
        $getMenuKeys() === $originalMenus,
        'All 5 original menus are restored.'
    );


    // ==========================================
    // 8. สรุปผล
    // ==========================================

    echo "\n============================\n";
    echo "Permission Revocation Test\n";
    echo "Passed: {$passed}/9\n";
    echo "============================\n";
} catch (Throwable $exception) {

    // ย้อนกลับข้อมูลเมื่อเกิดข้อผิดพลาด
    if ($pdo instanceof PDO && $pdo->inTransaction()) {

        $pdo->rollBack();

        echo "\n[ROLLBACK] Changes rolled back.\n";
    }

    fwrite(
        STDERR,
        "\n" . $exception->getMessage() . "\n"
    );

    echo "Passed: {$passed}/9\n";

    exit(1);
}
