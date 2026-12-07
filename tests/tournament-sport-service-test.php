<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\AuthRepository;
use App\Repositories\TournamentRepository;
use App\Repositories\PermissionRepository;
use App\Repositories\TournamentSportRepository;
use App\Services\AuthService;
use App\Services\TournamentSportService;

/**
 * Integration Test: Tournament Sport Service
 *
 * - สร้างข้อมูลทดสอบแยกจากข้อมูลเดิม
 * - ตรวจสอบ Authentication, Authorization และ Validation
 * - เพิกถอน Session ทดสอบเมื่อทำงานเสร็จ
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

$pdo = Database::connection();

$authRepository = new AuthRepository($pdo);

$service = new TournamentSportService(
    new AuthService($authRepository),
    new TournamentRepository($pdo),
    new PermissionRepository($pdo),
    new TournamentSportRepository($pdo)
);

// Test helper: send one event through the current batch API.
$createSport = static function (
    string $tournamentId,
    array $event
) use ($service): string {
    $ids = $service->createBatchForCurrentUser($tournamentId, [
        'batch_count' => '1',
        'events' => [$event],
    ]);

    return (string) $ids[0];
};

$passed = 0;
$total = 23;
$failed = false;
$sessions = [];


// ==========================================
// เครื่องมือสำหรับทดสอบ
// ==========================================

$query = static function (
    string $sql,
    array $params = []
) use ($pdo): PDOStatement {

    $statement = $pdo->prepare($sql);
    $statement->execute($params);

    return $statement;
};

$insert = static function (
    string $sql,
    array $params = []
) use ($pdo, $query): string {

    $query($sql, $params);

    return (string) $pdo->lastInsertId();
};

$check = static function (
    string $name,
    bool $condition
) use (&$passed): void {

    echo ($condition ? '[PASS] ' : '[FAIL] ')
        . $name . PHP_EOL;

    if (!$condition) {
        throw new RuntimeException(
            'Test failed: ' . $name
        );
    }

    $passed++;
};

$expectError = static function (
    callable $operation,
    int $expectedCode
): bool {

    try {

        $operation();

        return false;
    } catch (DomainException $exception) {

        if ($exception->getCode() !== $expectedCode) {

            echo 'Expected: ' . $expectedCode
                . ', Actual: ' . $exception->getCode()
                . PHP_EOL;

            echo $exception->getMessage() . PHP_EOL;

            return false;
        }

        return true;
    }
};


// สร้าง Session ชั่วคราวผ่าน AuthRepository เดิม

$authenticate = static function (
    string $userId
) use ($authRepository, &$sessions): void {

    $token = bin2hex(random_bytes(32));

    $tokenHash = hash(
        'sha256',
        $token,
        true
    );

    $sessionId = $authRepository->createSession(
        $userId,
        $tokenHash,
        gmdate('Y-m-d H:i:s', time() + 600)
    );

    $sessions[] = [
        'session_id' => $sessionId,
        'token_hash' => $tokenHash,
    ];

    $_SESSION = [
        'auth' => [
            'session_id' => $sessionId,
            'token' => $token,
        ],
    ];
};


try {

    // ==========================================
    // 1. ตรวจสอบฐานข้อมูลและ Permission
    // ==========================================

    if (
        $pdo->query(
            'SELECT DATABASE()'
        )->fetchColumn() !== 'sportv3'
    ) {
        throw new RuntimeException(
            'Test requires sportv3 database.'
        );
    }

    $permissionCount = $query(
        "SELECT COUNT(DISTINCT role_code)
         FROM role_permissions
         WHERE scope = 'TOURNAMENT'
           AND permission_code =
               'tournament.sports.manage'
           AND role_code IN (
               'OPERATION_ADMIN',
               'SPORT_MANAGER'
           )"
    )->fetchColumn();

    if ((int) $permissionCount !== 2) {
        throw new RuntimeException(
            'Required sport permissions are missing.'
        );
    }


    // ==========================================
    // 2. สร้าง Test Fixtures
    // ==========================================

    $suffix = strtoupper(
        bin2hex(random_bytes(5))
    );

    $pdo->beginTransaction();

    $createUser = static function (
        string $label
    ) use ($insert, $suffix): string {

        return $insert(
            "INSERT INTO users (
                scope,
                email,
                password_hash,
                display_name,
                status
             ) VALUES (
                'TOURNAMENT',
                :email,
                :password_hash,
                :display_name,
                'ACTIVE'
             )",
            [
                'email' =>
                strtolower($label . '-' . $suffix)
                    . '@test.local',

                'password_hash' => password_hash(
                    bin2hex(random_bytes(32)),
                    PASSWORD_DEFAULT
                ),

                'display_name' =>
                'TEST Sport ' . $label,
            ]
        );
    };

    $adminId = $createUser('Admin');
    $managerId = $createUser('Manager');
    $outsiderId = $createUser('Outsider');

    $createTournament = static function (
        string $label,
        string $status
    ) use ($insert, $suffix, $adminId): string {

        return $insert(
            "INSERT INTO tournaments (
                slug,
                name,
                owner_user_id,
                scope,
                status
             ) VALUES (
                :slug,
                :name,
                :owner_user_id,
                'TOURNAMENT',
                :status
             )",
            [
                'slug' => strtolower(
                    'test-v3-sport-service-'
                        . $label . '-' . $suffix
                ),

                'name' =>
                'TEST - Sport Service '
                    . $label . ' ' . $suffix,

                'owner_user_id' => $adminId,
                'status' => $status,
            ]
        );
    };

    $tournamentId = $createTournament(
        'Draft',
        'DRAFT'
    );

    $closedTournamentId = $createTournament(
        'Closed',
        'CANCELLED'
    );

    $addStaff = static function (
        string $projectId,
        string $userId,
        string $role
    ) use ($insert): string {

        return $insert(
            "INSERT INTO tournament_staff (
                tournament_id,
                user_id,
                role_code,
                scope,
                status
             ) VALUES (
                :tournament_id,
                :user_id,
                :role_code,
                'TOURNAMENT',
                'ACTIVE'
             )",
            [
                'tournament_id' => $projectId,
                'user_id' => $userId,
                'role_code' => $role,
            ]
        );
    };

    $addStaff(
        $tournamentId,
        $adminId,
        'OPERATION_ADMIN'
    );

    $managerStaffId = $addStaff(
        $tournamentId,
        $managerId,
        'SPORT_MANAGER'
    );

    $addStaff(
        $closedTournamentId,
        $adminId,
        'OPERATION_ADMIN'
    );

    $masterSportId = $insert(
        "INSERT INTO sports (
            code,
            name_th,
            name_en,
            is_active
         ) VALUES (
            :code,
            :name_th,
            :name_en,
            1
         )",
        [
            'code' => 'TEST_SERVICE_' . $suffix,
            'name_th' => 'กีฬาทดสอบ Service',
            'name_en' => 'Service Test Sport',
        ]
    );

    $pdo->commit();

    echo "Test Tournament ID: $tournamentId\n";
    echo "Closed Tournament ID: $closedTournamentId\n";
    echo "Master Sport ID: $masterSportId\n\n";

    $input = [
        'sport_id' => $masterSportId,
        'event_code' => 'service_test_a',
        'display_name' => ' กีฬาทดสอบ A ',
        'category_label' => '',
    ];

    $getSport = static function (
        string $id
    ) use ($query, $tournamentId): array {

        return $query(
            "SELECT *
             FROM tournament_sports
             WHERE tournament_id = :tournament_id
               AND tournament_sport_id = :id",
            [
                'tournament_id' => $tournamentId,
                'id' => $id,
            ]
        )->fetch(PDO::FETCH_ASSOC) ?: [];
    };


    // ==========================================
    // 3. Authentication
    // ==========================================

    $_SESSION = [];

    $check(
        'TS-01 Guest read denied',
        $expectError(
            fn() => $service->getForCurrentUser(
                $tournamentId
            ),
            401
        )
    );

    $check(
        'TS-02 Guest write denied',
        $expectError(
            fn() => $createSport(
                $tournamentId,
                $input
            ),
            401
        )
    );

    $authenticate($adminId);

    $data = $service->getForCurrentUser(
        $tournamentId
    );

    $check(
        'TS-03 Operation Admin authorization',
        $data['role_code'] === 'OPERATION_ADMIN'
            && $data['can_edit'] === true
            && in_array(
                $masterSportId,
                array_map(
                    'strval',
                    array_column(
                        $data['available_sports'],
                        'sport_id'
                    )
                ),
                true
            )
    );


    // ==========================================
    // 4. Validation
    // ==========================================

    $check(
        'TS-04 Invalid sport ID rejected',
        $expectError(
            fn() => $createSport(
                $tournamentId,
                array_replace(
                    $input,
                    ['sport_id' => '0']
                )
            ),
            422
        )
    );

    $check(
        'TS-05 Invalid event code rejected',
        $expectError(
            fn() => $createSport(
                $tournamentId,
                array_replace(
                    $input,
                    ['event_code' => 'INVALID CODE']
                )
            ),
            422
        )
    );

    $check(
        'TS-06 Invalid display name rejected',
        $expectError(
            fn() => $createSport(
                $tournamentId,
                array_replace(
                    $input,
                    ['display_name' => ['Invalid']]
                )
            ),
            422
        )
    );

    $check(
        'TS-07 Oversized category rejected',
        $expectError(
            fn() => $createSport(
                $tournamentId,
                array_replace(
                    $input,
                    [
                        'category_label' =>
                        str_repeat('A', 101),
                    ]
                )
            ),
            422
        )
    );


    // ==========================================
    // 5. Create Sport
    // ==========================================

    $sportA = $createSport(
        $tournamentId,
        $input
    );

    $row = $getSport($sportA);

    $check(
        'TS-08 Create and normalize input',
        ($row['event_code'] ?? null)
            === 'SERVICE_TEST_A'
            && ($row['display_name'] ?? null)
            === 'กีฬาทดสอบ A'
            && array_key_exists('category_label', $row)
            && $row['category_label'] === null
    );

    $check(
        'TS-09 Duplicate event code rejected',
        $expectError(
            fn() => $createSport(
                $tournamentId,
                $input
            ),
            409
        )
    );

    $sportB = $createSport(
        $tournamentId,
        array_replace(
            $input,
            [
                'event_code' => 'SERVICE_TEST_B',
                'display_name' => 'กีฬาทดสอบ B',
            ]
        )
    );

    $check(
        'TS-10 Same master sport supports multiple events',
        $sportA !== $sportB
            && (string) $getSport($sportB)['sport_id']
            === $masterSportId
    );


    // ==========================================
    // 6. Update Sport
    // ==========================================

    $updateInput = [
        'tournament_sport_id' => $sportB,

        'expected_event_code' => 'SERVICE_TEST_B',
        'expected_display_name' => 'กีฬาทดสอบ B',
        'expected_category_label' => '',

        'event_code' => 'SERVICE_TEST_B_UPDATED',
        'display_name' => 'กีฬาทดสอบ B แก้ไข',
        'category_label' => 'ทั่วไป',
    ];

    $check(
        'TS-11 Invalid expected details rejected',
        $expectError(
            fn() => $service->updateForCurrentUser(
                $tournamentId,
                array_replace(
                    $updateInput,
                    [
                        'expected_display_name' => [],
                    ]
                )
            ),
            422
        )
    );

    $check(
        'TS-12 Update sport details',
        $service->updateForCurrentUser(
            $tournamentId,
            $updateInput
        ) === true
            && $getSport($sportB)['display_name']
            === 'กีฬาทดสอบ B แก้ไข'
    );

    $check(
        'TS-13 Stale update rejected',
        $expectError(
            fn() => $service->updateForCurrentUser(
                $tournamentId,
                $updateInput
            ),
            409
        )
    );


    // ==========================================
    // 7. Active Status
    // ==========================================

    $statusInput = [
        'tournament_sport_id' => $sportB,
        'expected_active' => '1',
        'target_active' => '0',
    ];

    $check(
        'TS-14 Invalid active status rejected',
        $expectError(
            fn() =>
            $service->updateActiveStatusForCurrentUser(
                $tournamentId,
                array_replace(
                    $statusInput,
                    ['target_active' => 'INVALID']
                )
            ),
            422
        )
    );

    $check(
        'TS-15 Disable sport',
        $service->updateActiveStatusForCurrentUser(
            $tournamentId,
            $statusInput
        ) === true
            && (int) $getSport($sportB)['is_active'] === 0
    );


    // ==========================================
    // 8. Sport Manager Scope
    // ==========================================

    $query(
        "INSERT INTO sport_staff_assignments (
            tournament_id,
            tournament_sport_id,
            staff_id,
            duty
         ) VALUES (
            :tournament_id,
            :sport_id,
            :staff_id,
            'MANAGER'
         )",
        [
            'tournament_id' => $tournamentId,
            'sport_id' => $sportA,
            'staff_id' => $managerStaffId,
        ]
    );

    $authenticate($managerId);

    $data = $service->getForCurrentUser(
        $tournamentId
    );

    $check(
        'TS-16 Sport Manager assignment scope',
        $data['role_code'] === 'SPORT_MANAGER'
            && $data['can_edit'] === false
            && $data['available_sports'] === []
            && count($data['sports']) === 1
            && (string) $data['sports'][0]['tournament_sport_id'] === $sportA
    );

    $check(
        'TS-17 Sport Manager write denied',

        $expectError(
            fn() => $createSport(
                $tournamentId,
                $input
            ),
            403
        )

            && $expectError(
                fn() => $service->updateForCurrentUser(
                    $tournamentId,
                    $updateInput
                ),
                403
            )

            && $expectError(
                fn() =>
                $service->updateActiveStatusForCurrentUser(
                    $tournamentId,
                    $statusInput
                ),
                403
            )

            && $expectError(
                fn() => $service->removeForCurrentUser(
                    $tournamentId,
                    [
                        'tournament_sport_id' => $sportA,
                        'expected_event_code' =>
                        'SERVICE_TEST_A',
                    ]
                ),
                403
            )
    );


    // ==========================================
    // 9. Unauthorized Access
    // ==========================================

    $authenticate($outsiderId);

    $check(
        'TS-18 Non-member access denied',
        $expectError(
            fn() => $service->getForCurrentUser(
                $tournamentId
            ),
            404
        )
            && $expectError(
                fn() => $createSport(
                    $tournamentId,
                    $input
                ),
                404
            )
    );

    $authenticate($adminId);

    $data = $service->getForCurrentUser(
        $closedTournamentId
    );

    $check(
        'TS-19 Non-DRAFT write denied',
        $data['can_edit'] === false
            && $data['available_sports'] === []
            && $expectError(
                fn() => $createSport(
                    $closedTournamentId,
                    $input
                ),
                409
            )
    );


    // ==========================================
    // 10. Enable and Remove
    // ==========================================

    $check(
        'TS-20 Enable sport',
        $service->updateActiveStatusForCurrentUser(
            $tournamentId,
            [
                'tournament_sport_id' => $sportB,
                'expected_active' => '0',
                'target_active' => '1',
            ]
        ) === true
            && (int) $getSport($sportB)['is_active'] === 1
    );

    $check(
        'TS-21 Remove unused sport',
        $service->updateActiveStatusForCurrentUser(
            $tournamentId,
            $statusInput
        ) === true
            && $service->removeForCurrentUser(
                $tournamentId,
                [
                    'tournament_sport_id' => $sportB,
                    'expected_event_code' =>
                    'SERVICE_TEST_B_UPDATED',
                ]
            ) === true
            && $getSport($sportB) === []
    );


    // ห้ามลบกีฬาที่มีทีมงานรับผิดชอบ

    $service->updateActiveStatusForCurrentUser(
        $tournamentId,
        [
            'tournament_sport_id' => $sportA,
            'expected_active' => '1',
            'target_active' => '0',
        ]
    );

    $check(
        'TS-22 Assigned sport removal denied',
        $expectError(
            fn() => $service->removeForCurrentUser(
                $tournamentId,
                [
                    'tournament_sport_id' => $sportA,
                    'expected_event_code' =>
                    'SERVICE_TEST_A',
                ]
            ),
            409
        )
            && $getSport($sportA) !== []
    );


    // เปิดรายการ A ไว้สำหรับ Read Test รอบถัดไป

    $service->updateActiveStatusForCurrentUser(
        $tournamentId,
        [
            'tournament_sport_id' => $sportA,
            'expected_active' => '0',
            'target_active' => '1',
        ]
    );


    // ==========================================
    // 11. Audit Log
    // ==========================================

    $actions = $query(
        "SELECT action_code
         FROM audit_logs
         WHERE tournament_id = :tournament_id
           AND entity_table = 'tournament_sports'
           AND entity_key = :sport_id",
        [
            'tournament_id' => $tournamentId,
            'sport_id' => $sportB,
        ]
    )->fetchAll(PDO::FETCH_COLUMN);

    $expectedActions = [
        'tournament.sport.created',
        'tournament.sport.updated',
        'tournament.sport.active.updated',
        'tournament.sport.active.updated',
        'tournament.sport.active.updated',
        'tournament.sport.removed',
    ];

    sort($actions);
    sort($expectedActions);

    $check(
        'TS-23 Audit history integrity',
        $actions === $expectedActions
            && !$pdo->inTransaction()
    );
} catch (Throwable $exception) {

    $failed = true;

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    echo PHP_EOL;
    echo '[ERROR] '
        . $exception->getMessage()
        . PHP_EOL;
} finally {

    // เพิกถอน Session ทดสอบทั้งหมด

    $_SESSION = [];

    foreach ($sessions as $session) {

        try {

            $authRepository->revokeSession(
                $session['session_id'],
                $session['token_hash']
            );
        } catch (Throwable $exception) {

            $failed = true;

            echo '[ERROR] Session cleanup failed: '
                . $exception->getMessage()
                . PHP_EOL;
        }
    }
}


// ==========================================
// สรุปผลการทดสอบ
// ==========================================

echo PHP_EOL;
echo '========================================' . PHP_EOL;
echo "Passed: $passed/$total" . PHP_EOL;
echo '========================================' . PHP_EOL;

if ($failed) {
    echo "Test stopped or cleanup failed.\n";
}

exit(!$failed && $passed === $total
    ? 0
    : 1);
