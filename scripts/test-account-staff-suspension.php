<?php

declare(strict_types=1);

/**
 * หน้าที่: ทดสอบการระงับบัญชีและสมาชิกโครงการ
 * การทำงาน:
 * - ตรวจสอบ Session และสิทธิ์ก่อนระงับ
 * - ทดสอบการระงับสมาชิกโครงการ
 * - ทดสอบการระงับบัญชีผู้ใช้งาน
 * - Rollback การเปลี่ยนแปลงทั้งหมด
 */

use App\Repositories\AuthRepository;
use App\Repositories\PermissionRepository;
use App\Repositories\TournamentRepository;
use App\Services\NavigationService;

// อนุญาตเฉพาะ CLI
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);

require_once $root
    . '/app/Repositories/AuthRepository.php';

require_once $root
    . '/app/Repositories/PermissionRepository.php';

require_once $root
    . '/app/Repositories/TournamentRepository.php';

require_once $root
    . '/app/Services/NavigationService.php';

$pdo = null;
$passed = 0;

$tournamentId = '1';
$testEmail = 'sport-manager@test.local';
$permissionCode = 'tournament.teams.manage';

// ฟังก์ชันตรวจสอบผลทดสอบ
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

    $pdo->exec(
        "SET SESSION time_zone = '+00:00'"
    );

    // ตรวจสอบว่าตารางรองรับ Transaction
    $nonTransactional = $pdo->query(
        "SELECT TABLE_NAME
         FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_TYPE = 'BASE TABLE'
           AND ENGINE <> 'InnoDB'"
    )->fetchAll(PDO::FETCH_COLUMN);

    if ($nonTransactional !== []) {
        throw new RuntimeException(
            'Non-transactional tables detected.'
        );
    }

    $pdo->beginTransaction();


    // ==========================================
    // 2. ตรวจสอบบัญชีทดสอบ
    // ==========================================

    $statement = $pdo->prepare(
        "SELECT
            u.user_id,
            staff.staff_id
         FROM users AS u
         JOIN tournament_staff AS staff
            ON staff.user_id = u.user_id
           AND staff.scope = u.scope
         WHERE u.email = :email
           AND u.scope = 'TOURNAMENT'
           AND u.status = 'ACTIVE'
           AND staff.tournament_id = :tournament_id
           AND staff.role_code = 'SPORT_MANAGER'
           AND staff.status = 'ACTIVE'
         FOR UPDATE"
    );

    $statement->execute([
        'email' => $testEmail,
        'tournament_id' => $tournamentId,
    ]);

    $testUser = $statement->fetch(PDO::FETCH_ASSOC);

    if ($testUser === false) {
        throw new RuntimeException(
            'Active Sport Manager test account not found.'
        );
    }

    $userId = (string) $testUser['user_id'];
    $staffId = (string) $testUser['staff_id'];

    echo "Test User ID: {$userId}\n";
    echo "Tournament ID: {$tournamentId}\n\n";


    // ==========================================
    // 3. เตรียม Repository และ Service
    // ==========================================

    $authRepository = new AuthRepository($pdo);

    $permissionRepository =
        new PermissionRepository($pdo);

    $tournamentRepository =
        new TournamentRepository($pdo);

    $navigationService =
        new NavigationService(
            $permissionRepository
        );

    $config = require $root
        . '/config/navigation.php';

    $menuDefinitions =
        $config['SPORT_MANAGER'] ?? [];

    $getMenuKeys = function () use (
        $navigationService,
        $userId,
        $tournamentId,
        $menuDefinitions
    ): array {

        return array_column(
            $navigationService->getTournamentMenus(
                $userId,
                $tournamentId,
                $menuDefinitions
            ),
            'key'
        );
    };

    // ตรวจสอบว่าโครงการปรากฏใน Workspace หรือไม่
    $hasProjectInWorkspace = function () use (
        $tournamentRepository,
        $userId,
        $tournamentId
    ): bool {

        $projects =
            $tournamentRepository->findAllForUser(
                $userId
            );

        foreach ($projects as $project) {

            if (
                (string) $project['tournament_id']
                === $tournamentId
            ) {
                return true;
            }
        }

        return false;
    };

    // ตรวจสอบการเข้าถึง Dashboard
    $canAccessProject = function () use (
        $tournamentRepository,
        $userId,
        $tournamentId
    ): bool {

        return $tournamentRepository
            ->findOneForUser(
                $tournamentId,
                $userId
            ) !== null;
    };

    // ตรวจสอบ Permission
    $hasPermission = function () use (
        $permissionRepository,
        $userId,
        $tournamentId,
        $permissionCode
    ): bool {

        return $permissionRepository
            ->hasTournamentPermission(
                $userId,
                $tournamentId,
                $permissionCode
            );
    };


    // ==========================================
    // 4. สร้าง Session สำหรับทดสอบ
    // ==========================================

    $token = bin2hex(random_bytes(32));

    $tokenHash = hash(
        'sha256',
        $token,
        true
    );

    $sessionId = $authRepository->createSession(
        $userId,
        $tokenHash,
        gmdate(
            'Y-m-d H:i:s',
            time() + 600
        )
    );

    $hasActiveSession = function () use (
        $authRepository,
        $sessionId,
        $tokenHash
    ): bool {

        return $authRepository
            ->findActiveSession(
                $sessionId,
                $tokenHash
            ) !== null;
    };


    // ==========================================
    // TEST 1–3: Baseline
    // ==========================================

    $assert(
        $hasActiveSession(),
        'Active account has a valid session.'
    );

    $assert(
        $hasProjectInWorkspace()
            && $canAccessProject(),
        'Active staff can access the project.'
    );

    $originalMenus = $getMenuKeys();

    $originalPermissions =
        $permissionRepository
        ->getTournamentPermissionCodes(
            $userId,
            $tournamentId
        );

    $assert(
        $hasPermission()
            && $originalMenus === [
                'sports',
                'teams',
                'competitions',
                'staff-assignments',
                'results-write',
            ],
        'Active staff has all 5 expected menus.'
    );


    // ==========================================
    // 5. ระงับสมาชิกโครงการชั่วคราว
    // ==========================================

    $pdo->exec('SAVEPOINT before_staff_suspension');

    $statement = $pdo->prepare(
        "UPDATE tournament_staff
         SET status = 'SUSPENDED'
         WHERE staff_id = :staff_id
           AND status = 'ACTIVE'"
    );

    $statement->execute([
        'staff_id' => $staffId,
    ]);

    if ($statement->rowCount() !== 1) {
        throw new RuntimeException(
            'Staff suspension failed.'
        );
    }


    // ==========================================
    // TEST 4–6: Staff Suspension
    // ==========================================

    $assert(
        !$hasProjectInWorkspace()
            && !$canAccessProject(),
        'Suspended staff cannot access the project.'
    );

    $assert(
        !$hasPermission()
            && $permissionRepository
            ->getTournamentPermissionCodes(
                $userId,
                $tournamentId
            ) === []
            && $getMenuKeys() === [],
        'Suspended staff has no project permissions.'
    );

    $assert(
        $hasActiveSession(),
        'Staff suspension does not disable the account session.'
    );

    // คืนสถานะสมาชิกก่อนทดสอบระงับบัญชี
    $pdo->exec(
        'ROLLBACK TO SAVEPOINT before_staff_suspension'
    );

    if (
        !$canAccessProject()
        || $getMenuKeys() !== $originalMenus
    ) {
        throw new RuntimeException(
            'Staff baseline was not restored.'
        );
    }


    // ==========================================
    // 6. ระงับบัญชีผู้ใช้ชั่วคราว
    // ==========================================

    $statement = $pdo->prepare(
        "UPDATE users
         SET status = 'SUSPENDED'
         WHERE user_id = :user_id
           AND status = 'ACTIVE'"
    );

    $statement->execute([
        'user_id' => $userId,
    ]);

    if ($statement->rowCount() !== 1) {
        throw new RuntimeException(
            'Account suspension failed.'
        );
    }


    // ==========================================
    // TEST 7–9: Account Suspension
    // ==========================================

    $assert(
        !$hasActiveSession(),
        'Suspended account session is denied.'
    );

    $assert(
        !$hasProjectInWorkspace()
            && !$canAccessProject(),
        'Suspended account cannot access the project.'
    );

    $assert(
        !$hasPermission()
            && $permissionRepository
            ->getTournamentPermissionCodes(
                $userId,
                $tournamentId
            ) === []
            && $getMenuKeys() === [],
        'Suspended account has no project permissions.'
    );


    // ==========================================
    // 7. Rollback การเปลี่ยนแปลงทั้งหมด
    // ==========================================

    $pdo->rollBack();

    echo "\n[ROLLBACK] Changes rolled back.\n\n";


    // ==========================================
    // TEST 10: ตรวจสอบหลัง Rollback
    // ==========================================

    $assert(
        $hasProjectInWorkspace()
            && $canAccessProject()
            && $hasPermission()
            && $getMenuKeys() === $originalMenus
            && $permissionRepository
            ->getTournamentPermissionCodes(
                $userId,
                $tournamentId
            ) === $originalPermissions
            && !$hasActiveSession(),
        'Original access restored. Temporary session removed.'
    );


    // ==========================================
    // 8. สรุปผล
    // ==========================================

    echo "\n============================\n";
    echo "Account & Staff Suspension Test\n";
    echo "Passed: {$passed}/10\n";
    echo "============================\n";
} catch (Throwable $exception) {

    if (
        $pdo instanceof PDO
        && $pdo->inTransaction()
    ) {
        $pdo->rollBack();

        echo "\n[ROLLBACK] Changes rolled back.\n";
    }

    fwrite(
        STDERR,
        "\n" . $exception->getMessage() . "\n"
    );

    echo "Passed: {$passed}/10\n";

    exit(1);
}
