<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\TournamentSportRepository;

/**
 * Integration Test: Tournament Sport Repository Write
 *
 * - ทดสอบ Create, Update, Enable, Disable และ Remove
 * - ใช้เฉพาะโครงการทดสอบ
 * - สร้างข้อมูลทดสอบแยกจากข้อมูลเดิม
 * - เก็บรายการกีฬาหนึ่งรายการไว้ทดสอบ Read
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

$pdo = Database::connection();
$repository = new TournamentSportRepository($pdo);

$tournamentId = $argv[1] ?? '';

$passed = 0;
$total = 15;


// ==========================================
// เครื่องมือสำหรับทดสอบ
// ==========================================

$read = static function (
    string $sql,
    array $params = []
) use ($pdo): array {

    $statement = $pdo->prepare($sql);
    $statement->execute($params);

    return $statement->fetchAll(PDO::FETCH_ASSOC);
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

        return $exception->getCode() === $expectedCode;
    }
};

$getSport = static function (
    string $sportId
) use ($read, $tournamentId): ?array {

    $rows = $read(
        "SELECT *
         FROM tournament_sports
         WHERE tournament_id = :tournament_id
           AND tournament_sport_id = :sport_id",
        [
            'tournament_id' => $tournamentId,
            'sport_id' => $sportId,
        ]
    );

    return $rows[0] ?? null;
};

$getAudit = static function (
    string $sportId
) use ($read, $tournamentId): array {

    return $read(
        "SELECT action_code, before_json, after_json
         FROM audit_logs
         WHERE tournament_id = :tournament_id
           AND entity_table = 'tournament_sports'
           AND entity_key = :sport_id",
        [
            'tournament_id' => $tournamentId,
            'sport_id' => $sportId,
        ]
    );
};


try {

    // ==========================================
    // เตรียมโครงการและบัญชีทดสอบ
    // ==========================================

    if (
        preg_match(
            '/\A[1-9][0-9]{0,19}\z/',
            $tournamentId
        ) !== 1
    ) {
        throw new RuntimeException(
            'Please provide a test tournament ID.'
        );
    }

    $actors = $read(
        "SELECT DISTINCT s.user_id

         FROM tournaments AS t

         JOIN tournament_staff AS s
            ON s.tournament_id = t.tournament_id

         JOIN users AS u
            ON u.user_id = s.user_id
           AND u.scope = s.scope

         JOIN role_permissions AS rp
            ON rp.role_code = s.role_code
           AND rp.scope = s.scope

         WHERE t.tournament_id = :id
           AND t.status = 'DRAFT'
           AND t.slug LIKE 'test-v3-%'
           AND s.user_id = t.owner_user_id
           AND s.scope = 'TOURNAMENT'
           AND s.role_code = 'OPERATION_ADMIN'
           AND s.status = 'ACTIVE'
           AND u.status = 'ACTIVE'
           AND rp.permission_code =
               'tournament.sports.manage'",
        ['id' => $tournamentId]
    );

    if (count($actors) !== 1) {
        throw new RuntimeException(
            'Valid test tournament administrator not found.'
        );
    }

    $actorUserId = (string) $actors[0]['user_id'];

    // สร้างรหัสเฉพาะสำหรับการทดสอบแต่ละครั้ง
    $suffix = strtoupper(bin2hex(random_bytes(5)));

    $masterCode = 'TEST_SPORT_' . $suffix;
    $eventCode = 'TEST_EVENT_' . $suffix;
    $updatedCode = $eventCode . '_UPDATED';

    echo "Tournament ID: $tournamentId\n";
    echo "Actor User ID: $actorUserId\n";
    echo "Test Code: $suffix\n\n";

    // สร้างกีฬาต้นแบบสำหรับทดสอบโดยเฉพาะ
    $statement = $pdo->prepare(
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
         )"
    );

    $statement->execute([
        'code' => $masterCode,
        'name_th' => 'กีฬาทดสอบ ' . $suffix,
        'name_en' => 'Test Sport ' . $suffix,
    ]);

    $masterSportId = (string) $pdo->lastInsertId();

    echo "Master Sport ID: $masterSportId\n\n";


    // ==========================================
    // TW-01 เพิ่มรายการกีฬา
    // ==========================================

    $sportId = $repository->createSport(
        $tournamentId,
        $actorUserId,
        $masterSportId,
        $eventCode,
        'รายการกีฬาทดสอบ',
        'ชาย'
    );

    echo "Tournament Sport ID: $sportId\n";

    $sport = $getSport($sportId);

    $check(
        'TW-01 Create tournament sport',
        $sport !== null
            && $sport['event_code'] === $eventCode
            && (int) $sport['is_active'] === 1
            && $sport['competition_status'] === 'PREPARING'
    );


    // ==========================================
    // TW-02 ป้องกัน Event Code ซ้ำ
    // ==========================================

    $check(
        'TW-02 Duplicate event code protection',

        $expectError(
            fn() => $repository->createSport(
                $tournamentId,
                $actorUserId,
                $masterSportId,
                $eventCode,
                'Duplicate sport',
                null
            ),
            409
        )
    );


    // ==========================================
    // TW-03 ตรวจสอบ Audit หลังสร้าง
    // ==========================================

    $audit = $getAudit($sportId);

    $check(
        'TW-03 Create audit log',
        count($audit) === 1
            && $audit[0]['action_code']
            === 'tournament.sport.created'
    );


    // ข้อมูลต้นฉบับสำหรับตรวจสอบ Conflict
    $expected = [
        'event_code' => $eventCode,
        'display_name' => 'รายการกีฬาทดสอบ',
        'category_label' => 'ชาย',
    ];


    // ==========================================
    // TW-04 แก้ไขรายละเอียดกีฬา
    // ==========================================

    $changed = $repository->updateSport(
        $tournamentId,
        $actorUserId,
        $sportId,
        $expected,
        $updatedCode,
        'รายการกีฬาทดสอบแก้ไข',
        'ทั่วไป'
    );

    $sport = $getSport($sportId);

    $check(
        'TW-04 Update tournament sport',
        $changed
            && $sport !== null
            && $sport['event_code'] === $updatedCode
            && $sport['display_name']
            === 'รายการกีฬาทดสอบแก้ไข'
            && $sport['category_label'] === 'ทั่วไป'
            && (string) $sport['sport_id'] === $masterSportId
    );


    // ==========================================
    // TW-05 ป้องกันการบันทึกข้อมูลเก่า
    // ==========================================

    $check(
        'TW-05 Stale update protection',

        $expectError(
            fn() => $repository->updateSport(
                $tournamentId,
                $actorUserId,
                $sportId,
                $expected,
                $eventCode,
                'Stale update',
                null
            ),
            409
        )
    );


    // ==========================================
    // TW-06 ไม่มีข้อมูลเปลี่ยนแปลง
    // ==========================================

    $expected = [
        'event_code' => $updatedCode,
        'display_name' => 'รายการกีฬาทดสอบแก้ไข',
        'category_label' => 'ทั่วไป',
    ];

    $beforeCount = count($getAudit($sportId));

    $changed = $repository->updateSport(
        $tournamentId,
        $actorUserId,
        $sportId,
        $expected,
        $updatedCode,
        'รายการกีฬาทดสอบแก้ไข',
        'ทั่วไป'
    );

    $check(
        'TW-06 No-op update protection',
        $changed === false
            && count($getAudit($sportId)) === $beforeCount
    );


    // ==========================================
    // TW-07 ห้ามลบกีฬาที่ยังเปิดใช้งาน
    // ==========================================

    $check(
        'TW-07 Active sport removal protection',

        $expectError(
            fn() => $repository->removeSport(
                $tournamentId,
                $actorUserId,
                $sportId,
                $updatedCode
            ),
            409
        )
            && $getSport($sportId) !== null
    );


    // ==========================================
    // TW-08 ปิดใช้งานกีฬา
    // ==========================================

    $changed = $repository->updateSportActiveStatus(
        $tournamentId,
        $actorUserId,
        $sportId,
        true,
        false
    );

    $sport = $getSport($sportId);

    $check(
        'TW-08 Disable tournament sport',
        $changed
            && $sport !== null
            && (int) $sport['is_active'] === 0
            && $sport['competition_status'] === 'PREPARING'
    );


    // ==========================================
    // TW-09 ป้องกันสถานะเก่า
    // ==========================================

    $check(
        'TW-09 Stale active status protection',

        $expectError(
            fn() => $repository->updateSportActiveStatus(
                $tournamentId,
                $actorUserId,
                $sportId,
                true,
                false
            ),
            409
        )
    );


    // ==========================================
    // TW-10 เปิดใช้งานกีฬา
    // ==========================================

    $changed = $repository->updateSportActiveStatus(
        $tournamentId,
        $actorUserId,
        $sportId,
        false,
        true
    );

    $sport = $getSport($sportId);

    $check(
        'TW-10 Enable tournament sport',
        $changed
            && $sport !== null
            && (int) $sport['is_active'] === 1
    );


    // ==========================================
    // TW-11 ไม่เปลี่ยนสถานะซ้ำ
    // ==========================================

    $beforeCount = count($getAudit($sportId));

    $changed = $repository->updateSportActiveStatus(
        $tournamentId,
        $actorUserId,
        $sportId,
        true,
        true
    );

    $check(
        'TW-11 No-op active status protection',
        $changed === false
            && count($getAudit($sportId)) === $beforeCount
    );


    // ==========================================
    // TW-12 ปิดใช้งานก่อนลบ
    // ==========================================

    $changed = $repository->updateSportActiveStatus(
        $tournamentId,
        $actorUserId,
        $sportId,
        true,
        false
    );

    $sport = $getSport($sportId);

    $check(
        'TW-12 Disable before removal',
        $changed
            && $sport !== null
            && (int) $sport['is_active'] === 0
    );


    // ==========================================
    // TW-13 ลบรายการกีฬาทดสอบ
    // ==========================================

    $removed = $repository->removeSport(
        $tournamentId,
        $actorUserId,
        $sportId,
        $updatedCode
    );

    $check(
        'TW-13 Remove tournament sport',
        $removed && $getSport($sportId) === null
    );


    // ==========================================
    // TW-14 ตรวจสอบ Audit Log ทั้งหมด
    // ==========================================

    $audit = $getAudit($sportId);

    $actualActions = array_column(
        $audit,
        'action_code'
    );

    $expectedActions = [
        'tournament.sport.created',
        'tournament.sport.updated',
        'tournament.sport.active.updated',
        'tournament.sport.active.updated',
        'tournament.sport.active.updated',
        'tournament.sport.removed',
    ];

    sort($actualActions);
    sort($expectedActions);

    $check(
        'TW-14 Complete audit history',
        $actualActions === $expectedActions
    );


    // ==========================================
    // TW-15 สร้างข้อมูลสำหรับ Read Test
    // ==========================================

    $readSportId = $repository->createSport(
        $tournamentId,
        $actorUserId,
        $masterSportId,
        'TEST_READ_' . $suffix,
        'กีฬาสำหรับทดสอบ Read',
        null
    );

    $sports = $repository->findAllForTournament(
        $tournamentId,
        $actorUserId
    );

    $available = $repository->findAvailableSports(
        $tournamentId,
        $actorUserId
    );

    $sportIds = array_map(
        'strval',
        array_column($sports, 'tournament_sport_id')
    );

    $masterIds = array_map(
        'strval',
        array_column($available, 'sport_id')
    );

    $check(
        'TW-15 Read created sport and master sport',
        in_array($readSportId, $sportIds, true)
            && in_array($masterSportId, $masterIds, true)
    );

    echo "\nRetained test data:\n";
    echo "Master Sport ID: $masterSportId\n";
    echo "Read Test Sport ID: $readSportId\n";
} catch (Throwable $exception) {

    echo PHP_EOL;
    echo '[ERROR] ' . $exception->getMessage();
    echo PHP_EOL;

    echo "Passed: $passed/$total\n";

    echo "Stopped early. Test data may remain.\n";

    exit(1);
}


// ==========================================
// สรุปผลการทดสอบ
// ==========================================

echo PHP_EOL;
echo '========================================' . PHP_EOL;
echo "Passed: $passed/$total" . PHP_EOL;
echo '========================================' . PHP_EOL;

exit(0);
