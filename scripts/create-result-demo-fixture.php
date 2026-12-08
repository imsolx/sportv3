<?php

declare(strict_types=1);

use App\Repositories\TournamentResultRepository;

/**
 * Development Fixture — Result Management
 *
 * หน้าที่:
 * - เตรียมข้อมูลทดสอบหน้าบันทึกผลการแข่งขัน
 * - ใช้บัญชี Fixture เดิม
 * - มอบหมายเจ้าหน้าที่ระดับกีฬาและแมตช์
 * - ตรวจสอบความพร้อมผ่าน Result Repository
 *
 * CLI only / Local development
 */


// ==========================================
// 1. CLI Protection
// ==========================================

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$tid = $argv[1] ?? '';

if (
    !preg_match('/\A[1-9][0-9]{0,19}\z/', $tid)
    || (
        strlen($tid) === 20
        && strcmp($tid, '18446744073709551615') > 0
    )
    || ($argv[2] ?? '') !== '--apply'
) {
    exit("Usage:\n"
        . "php scripts/create-result-demo-fixture.php "
        . "TOURNAMENT_ID --apply\n");
}

$pdo = null;

try {

    // ======================================
    // 2. Database Connection
    // ======================================

    $pdo = require dirname(__DIR__)
        . '/config/database.php';

    if (
        !$pdo instanceof PDO
        || $pdo->query('SELECT DATABASE()')
        ->fetchColumn() !== 'sportv3'
    ) {
        throw new RuntimeException(
            'Invalid database connection.'
        );
    }

    $pdo->exec("SET SESSION time_zone = '+00:00'");

    require_once dirname(__DIR__)
        . '/app/Repositories/TournamentResultRepository.php';


    // Prepared Statement Helper

    $query = static function (
        string $sql,
        array $params = []
    ) use ($pdo): PDOStatement {

        $statement = $pdo->prepare($sql);
        $statement->execute($params);

        return $statement;
    };

    // INSERT และคืน ID ที่สร้างขึ้น

    $insert = static function (
        string $sql,
        array $params
    ) use ($pdo, $query): string {

        $query($sql, $params);

        return $pdo->lastInsertId();
    };


    // ======================================
    // 3. Begin Transaction
    // ======================================

    $pdo->beginTransaction();


    // ======================================
    // 4. Validate Fixture Tournament
    // ======================================

    $tournament = $query(

        "SELECT t.*

         FROM tournaments t

         JOIN tournament_staff s
           ON s.tournament_id = t.tournament_id
          AND s.user_id = t.owner_user_id

         JOIN users u
           ON u.user_id = s.user_id
          AND u.scope = s.scope

         WHERE t.tournament_id = ?
           AND t.status = 'DRAFT'
           AND s.role_code = 'OPERATION_ADMIN'
           AND s.scope = 'TOURNAMENT'
           AND s.status = 'ACTIVE'
           AND u.status = 'ACTIVE'

           AND EXISTS (

               SELECT 1
               FROM audit_logs a

               WHERE a.tournament_id = t.tournament_id
                 AND a.action_code = 'test.fixture.created'
                 AND a.entity_table = 'tournaments'

                 AND BINARY a.entity_key =
                     CAST(t.tournament_id AS CHAR)

                 AND BINARY JSON_UNQUOTE(
                     JSON_EXTRACT(a.after_json, '$.user_id')
                 ) = CAST(t.owner_user_id AS CHAR)

           )

         LIMIT 1 FOR UPDATE",

        [$tid]

    )->fetch();

    if (!$tournament) {
        throw new RuntimeException(
            'ต้องเป็นโครงการ Fixture เดิมที่อยู่ในสถานะ DRAFT'
        );
    }



    // ==========================================
    // 5. Find or Create Fixture Staff
    // ==========================================

    $findStaff = static function (
        string $role,
        string $email,
        string $displayName
    ) use ($query, $insert, $tid): array {

        // ตรวจสอบบัญชี Fixture เดิมของโครงการ

        $staff = $query(
            "SELECT s.staff_id, u.user_id, u.email
         FROM tournament_staff s

         JOIN users u
           ON u.user_id = s.user_id
          AND u.scope = s.scope

         WHERE s.tournament_id = ?
           AND s.role_code = ?
           AND u.email = ?
           AND s.scope = 'TOURNAMENT'
           AND s.status = 'ACTIVE'
           AND u.status = 'ACTIVE'

           AND EXISTS (
               SELECT 1
               FROM audit_logs a
               WHERE a.tournament_id = s.tournament_id
                 AND a.action_code = 'test.fixture.created'
                 AND a.entity_table = 'users'
                 AND BINARY a.entity_key =
                     CAST(u.user_id AS CHAR)
                 AND BINARY JSON_UNQUOTE(
                     JSON_EXTRACT(a.after_json, '$.role_code')
                 ) = s.role_code
           )

         LIMIT 1 FOR UPDATE",

            [$tid, $role, $email]

        )->fetch();

        if ($staff !== false) {
            return $staff;
        }

        // ป้องกันการเขียนทับบัญชีที่มีอยู่

        $existing = $query(
            'SELECT user_id FROM users
         WHERE email = ? LIMIT 1',
            [$email]
        )->fetchColumn();

        if ($existing !== false) {
            throw new RuntimeException(
                'บัญชีมีอยู่แล้วแต่ไม่ผ่านเงื่อนไข Fixture: '
                    . $email
            );
        }

        // สร้างบัญชีสำหรับทดสอบ

        $password = bin2hex(random_bytes(16));

        $userId = $insert(
            "INSERT INTO users (
            scope,
            email,
            password_hash,
            display_name,
            status
         ) VALUES (
            'TOURNAMENT', ?, ?, ?, 'ACTIVE'
         )",
            [
                $email,
                password_hash($password, PASSWORD_DEFAULT),
                $displayName,
            ]
        );

        // กำหนด Role ภายในโครงการ

        $staffId = $insert(
            "INSERT INTO tournament_staff (
            tournament_id,
            user_id,
            role_code,
            scope,
            status
         ) VALUES (
            ?, ?, ?, 'TOURNAMENT', 'ACTIVE'
         )",
            [$tid, $userId, $role]
        );

        // Audit Log สำหรับ Local Role Preview

        $query(
            "INSERT INTO audit_logs (
            tournament_id,
            action_code,
            entity_table,
            entity_key,
            after_json
         ) VALUES (
            ?, 'test.fixture.created', 'users', ?, ?
         )",
            [
                $tid,
                $userId,
                json_encode([
                    'user_id' => $userId,
                    'tournament_id' => $tid,
                    'role_code' => $role,
                ], JSON_THROW_ON_ERROR),
            ]
        );

        return [
            'staff_id' => $staffId,
            'user_id' => $userId,
            'email' => $email,
            'new_password' => $password,
        ];
    };


    // ใช้ Tournament ID แยกบัญชีของแต่ละโครงการ

    $manager = $findStaff(
        'SPORT_MANAGER',
        "result-demo-manager-{$tid}@test.local",
        'Sport Manager — Result Demo'
    );

    $official = $findStaff(
        'MATCH_OFFICIAL',
        "result-demo-official-{$tid}@test.local",
        'Match Official — Result Demo'
    );



    // ======================================
    // 6. Validate Existing Fixture
    // ======================================

    $eventCode = 'RESULT-DEMO-FOOTBALL';

    $matchCode = 'RESULT-DEMO-001';

    $existing = $query(

        "SELECT tournament_sport_id
         FROM tournament_sports
         WHERE tournament_id = ?
           AND event_code = ?
         FOR UPDATE",

        [$tid, $eventCode]

    )->fetchColumn();

    $repository = new TournamentResultRepository($pdo);


    // ตรวจสอบข้อมูลผ่าน Repository เดิม

    $verify = static function (
        string $sid,
        string $mid
    ) use (
        $repository,
        $tid,
        $manager,
        $official
    ): void {

        foreach ([$manager, $official] as $person) {

            $result = $repository->read(
                $tid,
                (string) $person['user_id'],
                $sid,
                $mid
            );

            if (!$result['demo_context_ready']) {

                throw new RuntimeException(
                    'Fixture ยังไม่พร้อม: '
                        . implode(', ', $result['score_blockers'])
                );
            }
        }
    };


    $printResult = static function (
        string $sid,
        string $mid
    ) use ($tid, $manager, $official): void {

        echo "\nTournament ID: {$tid}\n";
        echo "Sport ID: {$sid}\n";
        echo "Match ID: {$mid}\n";

        echo "\nSport Manager: "
            . $manager['email'] . "\n";

        echo "Match Official: "
            . $official['email'] . "\n";

        foreach ([$manager, $official] as $person) {

            if (isset($person['new_password'])) {

                echo "\nNew test account:\n";

                echo "Email: "
                    . $person['email'] . "\n";

                echo "Password: "
                    . $person['new_password'] . "\n";
            }
        }

        echo "\nAssigned Matches:\n";

        echo "http://localhost/sport_v3/public/"
            . "tournament-competitions.php?"
            . http_build_query([
                'tournament_id' => $tid,
                'tournament_sport_id' => $sid,
            ]) . "\n";

        echo "\nResult Entry:\n";

        echo "http://localhost/sport_v3/public/"
            . "tournament-results.php?"
            . http_build_query([
                'tournament_id' => $tid,
                'tournament_sport_id' => $sid,
                'match_id' => $mid,
            ]) . "\n";
    };


    // หากมี Fixture อยู่แล้ว ไม่สร้างซ้ำ

    if ($existing !== false) {

        $sid = (string) $existing;

        $marker = $query(

            "SELECT 1
             FROM audit_logs
             WHERE tournament_id = ?
               AND action_code = 'test.result_fixture.created'
               AND entity_table = 'tournament_sports'
               AND BINARY entity_key = ?
             LIMIT 1",

            [$tid, $sid]

        )->fetchColumn();

        if ($marker === false) {

            throw new RuntimeException(
                'พบ Event Code ซ้ำที่ไม่ใช่ Result Fixture'
            );
        }

        $mid = $query(

            "SELECT match_id
             FROM matches
             WHERE tournament_id = ?
               AND tournament_sport_id = ?
               AND match_code = ?",

            [$tid, $sid, $matchCode]

        )->fetchColumn();

        if ($mid === false) {
            throw new RuntimeException(
                'Fixture เดิมไม่สมบูรณ์'
            );
        }

        $verify($sid, (string) $mid);

        $pdo->commit();

        echo "\nFixture already exists.\n";
        echo "No duplicate data created.\n";

        $printResult($sid, (string) $mid);

        exit(0);
    }


    // ======================================
    // 7. Find Football Master Sport
    // ======================================

    $sportId = $query(

        "SELECT sport_id
         FROM sports
         WHERE code = 'FOOTBALL'
           AND is_active = 1
         LIMIT 1",

    )->fetchColumn();

    if ($sportId === false) {

        throw new RuntimeException(
            'ไม่พบ FOOTBALL ใน Master Sports'
        );
    }


    // ======================================
    // 8. Create Tournament Sport
    // ======================================

    $sid = $insert(

        "INSERT INTO tournament_sports (
            tournament_id,
            sport_id,
            event_code,
            display_name,
            is_active,
            competition_status
         ) VALUES (?, ?, ?, ?, 1, 'PREPARING')",

        [
            $tid,
            $sportId,
            $eventCode,
            'ฟุตบอล — Result Demo',
        ]
    );


    // ======================================
    // 9. Sport Staff Assignments
    // ======================================

    foreach (
        [
            [$manager['staff_id'], 'MANAGER'],
            [$official['staff_id'], 'SCORER'],
        ] as [$staffId, $duty]
    ) {

        $query(

            "INSERT INTO sport_staff_assignments (
                tournament_id,
                tournament_sport_id,
                staff_id,
                duty
             ) VALUES (?, ?, ?, ?)",

            [$tid, $sid, $staffId, $duty]
        );
    }


    // ======================================
    // 10. Create Scoring Rule
    // ======================================

    $ruleId = $insert(

        "INSERT INTO sport_rules (
            tournament_id,
            tournament_sport_id,
            version_no,
            scoring_mode,
            lower_is_better,
            allow_draw,
            win_points,
            draw_points,
            loss_points,
            rules_text
         ) VALUES (
            ?, ?, 1, 'SCORE', 0, 1,
            3, 1, 0, ?
         )",

        [
            $tid,
            $sid,
            'กติกาสำหรับทดสอบระบบบันทึกคะแนนฟุตบอล',
        ]
    );


    // ======================================
    // 11. Create Teams and Entries
    // ======================================

    $entries = [];

    $teams = [

        [
            'RESULT-DEMO-BLUE',
            'ทีมสีน้ำเงิน',
            'BLUE',
            '#2563eb',
        ],

        [
            'RESULT-DEMO-RED',
            'ทีมสีแดง',
            'RED',
            '#dc2626',
        ],

    ];

    foreach ($teams as $team) {

        $teamId = $insert(

            "INSERT INTO teams (
                tournament_id,
                code,
                name,
                short_name,
                color_hex,
                is_active
             ) VALUES (?, ?, ?, ?, ?, 1)",

            [$tid, ...$team]
        );

        $entries[] = $insert(

            "INSERT INTO team_sport_entries (
                tournament_id,
                tournament_sport_id,
                team_id,
                entry_code,
                status
             ) VALUES (?, ?, ?, 'A', 'CONFIRMED')",

            [$tid, $sid, $teamId]
        );
    }


    // ======================================
    // 12. Create Competition Stage
    // ======================================

    $stageId = $insert(

        "INSERT INTO competition_stages (
            tournament_id,
            tournament_sport_id,
            name,
            format,
            sort_order
         ) VALUES (?, ?, ?, 'ROUND_ROBIN', 1)",

        [$tid, $sid, 'รอบทดสอบบันทึกผล']
    );

    foreach ($entries as $entryId) {

        $query(

            "INSERT INTO stage_entries (
                tournament_id,
                tournament_sport_id,
                stage_id,
                entry_id
             ) VALUES (?, ?, ?, ?)",

            [$tid, $sid, $stageId, $entryId]
        );
    }


    // ======================================
    // 13. Create Venue
    // ======================================

    $venueId = $insert(

        "INSERT INTO venues (
            tournament_id,
            name,
            is_active
         ) VALUES (?, ?, 1)",

        [$tid, 'สนามฟุตบอล — Result Demo']
    );


    // ======================================
    // 14. Prepare Match Schedule
    // ======================================

    $zone = new DateTimeZone(
        $tournament['timezone_name']
    );

    $utc = new DateTimeZone('UTC');

    $day = $tournament['starts_on']
        ?? $tournament['ends_on']
        ?? (new DateTimeImmutable('today', $zone))
        ->format('Y-m-d');

    $start = (new DateTimeImmutable(
        $day . ' 14:00:00',
        $zone
    ))->setTimezone($utc)->format('Y-m-d H:i:s');

    $end = (new DateTimeImmutable(
        $day . ' 15:00:00',
        $zone
    ))->setTimezone($utc)->format('Y-m-d H:i:s');


    // ป้องกันเจ้าหน้าที่มีแมตช์อื่นในเวลาเดียวกัน

    $conflict = $query(

        "SELECT 1
         FROM matches m

         JOIN match_officials o
           ON o.match_id = m.match_id

         WHERE m.tournament_id = ?
           AND o.staff_id = ?
           AND m.status <> 'CANCELLED'
           AND m.starts_at < ?
           AND m.ends_at > ?

         LIMIT 1 FOR UPDATE",

        [
            $tid,
            $official['staff_id'],
            $end,
            $start,
        ]

    )->fetchColumn();

    if ($conflict !== false) {

        throw new RuntimeException(
            'เจ้าหน้าที่มีการแข่งขันอื่นในช่วงเวลาทดสอบ'
        );
    }


    // ======================================
    // 15. Create Match
    // ======================================

    $mid = $insert(

        "INSERT INTO matches (
            tournament_id,
            tournament_sport_id,
            stage_id,
            rule_id,
            venue_id,
            match_code,
            purpose,
            round_no,
            starts_at,
            ends_at,
            status
         ) VALUES (
            ?, ?, ?, ?, ?, ?,
            'COMPETITION', 1, ?, ?, 'SCHEDULED'
         )",

        [
            $tid,
            $sid,
            $stageId,
            $ruleId,
            $venueId,
            $matchCode,
            $start,
            $end,
        ]
    );


    // ======================================
    // 16. Create Match Participants
    // ======================================

    foreach ($entries as $index => $entryId) {

        $query(

            "INSERT INTO match_participants (
                tournament_id,
                tournament_sport_id,
                stage_id,
                match_id,
                entry_id,
                slot_no
             ) VALUES (?, ?, ?, ?, ?, ?)",

            [
                $tid,
                $sid,
                $stageId,
                $mid,
                $entryId,
                $index + 1,
            ]
        );
    }


    // ======================================
    // 17. Assign Match Official
    // ======================================

    $query(

        "INSERT INTO match_officials (
            tournament_id,
            tournament_sport_id,
            match_id,
            staff_id,
            duty
         ) VALUES (?, ?, ?, ?, 'SCORER')",

        [
            $tid,
            $sid,
            $mid,
            $official['staff_id'],
        ]
    );


    // ======================================
    // 18. Verify Fixture Readiness
    // ======================================

    $verify($sid, $mid);


    // ======================================
    // 19. Record Fixture Audit Log
    // ======================================

    $query(

        "INSERT INTO audit_logs (
            tournament_id,
            action_code,
            entity_table,
            entity_key,
            after_json
         ) VALUES (
            ?,
            'test.result_fixture.created',
            'tournament_sports',
            ?,
            ?
         )",

        [
            $tid,
            $sid,

            json_encode([

                'fixture' => 'RESULT_DEMO_V1',

                'tournament_sport_id' => $sid,

                'match_id' => $mid,

                'manager_staff_id' =>
                $manager['staff_id'],

                'official_staff_id' =>
                $official['staff_id'],

            ], JSON_THROW_ON_ERROR),
        ]
    );


    // ======================================
    // 20. Commit
    // ======================================

    $pdo->commit();

    echo "\n==============================\n";
    echo "RESULT DEMO FIXTURE CREATED\n";
    echo "==============================\n";

    echo "Sport Manager readiness: PASS\n";
    echo "Match Official readiness: PASS\n";

    $printResult($sid, $mid);
} catch (Throwable $e) {

    if (
        $pdo instanceof PDO
        && $pdo->inTransaction()
    ) {
        $pdo->rollBack();
    }

    fwrite(
        STDERR,
        "\nFixture failed: "
            . $e->getMessage()
            . "\n"
    );

    exit(1);
}
