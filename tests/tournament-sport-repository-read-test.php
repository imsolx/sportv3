<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\TournamentSportRepository;

/**
 * Integration Test: Tournament Sport Repository Read
 *
 * - ตรวจสอบ Schema และการอ่านข้อมูล
 * - ตรวจสอบขอบเขตสิทธิ์ของผู้ใช้งาน
 * - ไม่แก้ไขข้อมูลในฐานข้อมูล
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

$pdo = Database::connection();
$repository = new TournamentSportRepository($pdo);

$results = [];

// เครื่องมือสำหรับอ่านข้อมูลจากฐานข้อมูล
$read = static function (
    string $sql,
    array $params = []
) use ($pdo): array {

    $statement = $pdo->prepare($sql);
    $statement->execute($params);

    return $statement->fetchAll(PDO::FETCH_ASSOC);
};

// เปรียบเทียบรายการ ID โดยไม่สนใจลำดับ
$ids = static function (
    array $rows,
    string $column
): array {

    $values = array_map(
        'strval',
        array_column($rows, $column)
    );

    sort($values, SORT_STRING);

    return $values;
};

// แสดงผลการทดสอบ
$check = static function (
    string $name,
    ?bool $passed
) use (&$results): void {

    $status = match ($passed) {
        true => 'PASS',
        false => 'FAIL',
        null => 'SKIP',
    };

    $results[] = $status;

    echo "[$status] $name" . PHP_EOL;
};

try {

    // ==========================================
    // TR-01: ตรวจสอบ Schema และ SQL Query
    // ==========================================

    $repository->findAllForTournament('1', '1');
    $repository->findAvailableSports('1', '1');

    $check('TR-01 Schema and query execution', true);


    // ==========================================
    // TR-02: ตรวจสอบ ID ที่ไม่ถูกต้อง
    // ==========================================

    $check(
        'TR-02 Invalid ID protection',

        $repository->findAllForTournament('0', '1') === []
            && $repository->findAllForTournament('1', 'abc') === []
            && $repository->findAvailableSports('0', '1') === []
            && $repository->findAvailableSports('1', 'abc') === []
    );


    // อ่านบัญชีที่มี Permission จัดการกีฬา

    $actors = $read(
        "SELECT DISTINCT
            s.tournament_id,
            s.staff_id,
            s.user_id,
            s.role_code,
            t.status AS tournament_status

         FROM tournament_staff AS s

         JOIN users AS u
            ON u.user_id = s.user_id
           AND u.scope = s.scope

         JOIN tournaments AS t
            ON t.tournament_id = s.tournament_id

         JOIN role_permissions AS rp
            ON rp.role_code = s.role_code
           AND rp.scope = s.scope

         WHERE s.scope = 'TOURNAMENT'
           AND s.status = 'ACTIVE'
           AND u.status = 'ACTIVE'
           AND rp.permission_code =
               'tournament.sports.manage'
           AND s.role_code IN (
               'OPERATION_ADMIN',
               'SPORT_MANAGER'
           )"
    );


    // อ่านกีฬาต้นแบบที่เปิดใช้งาน

    $masterSports = $read(
        "SELECT CAST(sport_id AS CHAR) AS sport_id
         FROM sports
         WHERE is_active = 1"
    );

    $expectedMasterIds = $ids(
        $masterSports,
        'sport_id'
    );

    $adminPass = true;
    $adminReady = false;

    $masterPass = true;
    $masterReady = false;

    $managerPass = true;
    $managerReady = false;

    $managerAddPass = true;
    $managerAddReady = false;

    $nonDraftPass = true;
    $nonDraftReady = false;


    foreach ($actors as $actor) {

        $tournamentId = (string) $actor['tournament_id'];
        $userId = (string) $actor['user_id'];
        $staffId = (string) $actor['staff_id'];

        $actual = $repository->findAllForTournament(
            $tournamentId,
            $userId
        );

        $available = $repository->findAvailableSports(
            $tournamentId,
            $userId
        );


        // ==========================================
        // ตรวจสอบ Operation Admin
        // ==========================================

        if ($actor['role_code'] === 'OPERATION_ADMIN') {

            $expected = $read(
                "SELECT tournament_sport_id
                 FROM tournament_sports
                 WHERE tournament_id = :id",
                ['id' => $tournamentId]
            );

            $adminReady = $adminReady || $expected !== [];

            $adminPass = $adminPass
                && $ids($actual, 'tournament_sport_id')
                === $ids($expected, 'tournament_sport_id');


            if ($actor['tournament_status'] === 'DRAFT') {

                $masterReady = $masterReady
                    || $expectedMasterIds !== [];

                $masterPass = $masterPass
                    && $ids($available, 'sport_id')
                    === $expectedMasterIds;
            } else {

                $nonDraftReady = $nonDraftReady
                    || $expectedMasterIds !== [];

                $nonDraftPass = $nonDraftPass
                    && $available === [];
            }
        }


        // ==========================================
        // ตรวจสอบ Sport Manager
        // ==========================================

        if ($actor['role_code'] === 'SPORT_MANAGER') {

            $expected = $read(
                "SELECT DISTINCT tournament_sport_id

                 FROM sport_staff_assignments

                 WHERE tournament_id = :tournament_id
                   AND staff_id = :staff_id
                   AND duty = 'MANAGER'",

                [
                    'tournament_id' => $tournamentId,
                    'staff_id' => $staffId,
                ]
            );

            $managerReady = $managerReady
                || $expected !== [];

            $managerPass = $managerPass
                && $ids($actual, 'tournament_sport_id')
                === $ids($expected, 'tournament_sport_id');

            $managerAddReady = $managerAddReady
                || (
                    $actor['tournament_status'] === 'DRAFT'
                    && $expectedMasterIds !== []
                );

            $managerAddPass = $managerAddPass
                && $available === [];
        }
    }


    // ==========================================
    // สรุปผลการตรวจสอบ Role
    // ==========================================

    $check(
        'TR-03 Operation Admin reads tournament sports',
        !$adminPass ? false : ($adminReady ? true : null)
    );

    $check(
        'TR-04 Read active master sports',
        !$masterPass ? false : ($masterReady ? true : null)
    );

    $check(
        'TR-05 Sport Manager assignment scope',
        !$managerPass ? false : ($managerReady ? true : null)
    );

    $check(
        'TR-06 Sport Manager cannot add sports',
        !$managerAddPass
            ? false
            : ($managerAddReady ? true : null)
    );


    // ==========================================
    // TR-07: ผู้ใช้ภายนอกทัวร์นาเมนท์
    // ==========================================

    $outsiders = $read(
        "SELECT t.tournament_id, u.user_id

         FROM tournaments AS t

         CROSS JOIN users AS u

         WHERE u.status = 'ACTIVE'

           AND EXISTS (
               SELECT 1
               FROM tournament_sports AS ts
               WHERE ts.tournament_id = t.tournament_id
           )

           AND NOT EXISTS (
               SELECT 1
               FROM tournament_staff AS s
               WHERE s.tournament_id = t.tournament_id
                 AND s.user_id = u.user_id
                 AND s.status = 'ACTIVE'
           )

         LIMIT 1"
    );

    if ($outsiders === []) {

        $check('TR-07 Unauthorized user protection', null);
    } else {

        $outsider = $outsiders[0];

        $tournamentId = (string) $outsider['tournament_id'];
        $userId = (string) $outsider['user_id'];

        $check(
            'TR-07 Unauthorized user protection',

            $repository->findAllForTournament(
                $tournamentId,
                $userId
            ) === []

                && $repository->findAvailableSports(
                    $tournamentId,
                    $userId
                ) === []
        );
    }


    // ==========================================
    // TR-08: โครงการที่ไม่ใช่ DRAFT
    // ==========================================

    $check(
        'TR-08 Non-DRAFT tournament protection',
        !$nonDraftPass
            ? false
            : ($nonDraftReady ? true : null)
    );
} catch (Throwable $exception) {

    echo PHP_EOL;
    echo '[ERROR] ' . $exception->getMessage() . PHP_EOL;

    exit(1);
}


// ==========================================
// สรุปผลทั้งหมด
// ==========================================

$passed = count(array_filter(
    $results,
    static fn($status) => $status === 'PASS'
));

$failed = count(array_filter(
    $results,
    static fn($status) => $status === 'FAIL'
));

$skipped = count(array_filter(
    $results,
    static fn($status) => $status === 'SKIP'
));

echo PHP_EOL;
echo '========================================' . PHP_EOL;
echo "Passed:  $passed/8" . PHP_EOL;
echo "Failed:  $failed" . PHP_EOL;
echo "Skipped: $skipped" . PHP_EOL;
echo '========================================' . PHP_EOL;

exit($failed > 0 ? 1 : ($skipped > 0 ? 2 : 0));
