<?php

declare(strict_types=1);

use App\Repositories\TournamentCompetitionRepository;

if (PHP_SAPI !== 'cli' || getenv('SPORTV3_TEST_CREATE') !== '1') {
    exit("NOT TESTED: set SPORTV3_TEST_CREATE=1 to make an isolated, synthetic fixture schema.\n");
}

require dirname(__DIR__) . '/app/Services/CompetitionPlan.php';
require dirname(__DIR__) . '/app/Repositories/CompetitionMatchOperations.php';
require dirname(__DIR__) . '/app/Repositories/TournamentCompetitionRepository.php';

$dsn = getenv('SPORTV3_TEST_SERVER') ?: 'mysql:host=127.0.0.1;charset=utf8mb4';
if (stripos($dsn, 'dbname') !== false) {
    throw new RuntimeException('Specify a server DSN without dbname.');
}
$pdo = new PDO($dsn, getenv('SPORTV3_TEST_USER') ?: 'root', getenv('SPORTV3_TEST_PASSWORD') ?: '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$schema = 'sportv3_competition_fixture_' . bin2hex(random_bytes(5));
$pdo->exec("CREATE DATABASE `$schema` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `$schema`");
$pdo->exec("SET time_zone = '+00:00'");
echo "Fixture: $schema (synthetic data only)\n";

// Clone definitions only, in FK order. Enforcement remains enabled during schema and fixture creation.
$parents = $pdo->query("SELECT TABLE_NAME, REFERENCED_TABLE_NAME FROM INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = 'sportv3' AND UNIQUE_CONSTRAINT_SCHEMA = 'sportv3'")->fetchAll();
$created = [];
$copy = function (string $table) use (&$copy, &$created, $parents, $pdo): void {
    if (isset($created[$table])) {
        return;
    }
    foreach ($parents as $fk) {
        if ($fk['TABLE_NAME'] === $table && $fk['REFERENCED_TABLE_NAME'] !== $table) {
            $copy($fk['REFERENCED_TABLE_NAME']);
        }
    }
    $ddl = $pdo->query("SHOW CREATE TABLE sportv3.`$table`")->fetch()['Create Table'];
    $ddl = preg_replace('/\bAUTO_INCREMENT=\d+\s*/', '', $ddl);
    $pdo->exec($ddl);
    $created[$table] = true;
};
foreach (['audit_logs', 'role_permissions', 'match_officials', 'match_dependencies', 'venues', 'match_participants',
    'match_results', 'group_entries', 'sport_rules', 'user_sessions', 'login_rate_limits'] as $table) {
    $copy($table);
}
foreach (['assert_sport_active', 'assert_draft_result'] as $routine) {
    $ddl = $pdo->query("SHOW CREATE PROCEDURE sportv3.`$routine`")->fetch()['Create Procedure'];
    $pdo->exec(preg_replace('/DEFINER\s*=\s*`[^`]+`@`[^`]+`\s*/i', '', $ddl));
}
$triggers = $pdo->query("SELECT TRIGGER_NAME, EVENT_OBJECT_TABLE FROM INFORMATION_SCHEMA.TRIGGERS
    WHERE TRIGGER_SCHEMA = 'sportv3' ORDER BY EVENT_OBJECT_TABLE, ACTION_ORDER")->fetchAll();
foreach ($triggers as $trigger) {
    if (!isset($created[$trigger['EVENT_OBJECT_TABLE']])) {
        continue;
    }
    $name = $trigger['TRIGGER_NAME'];
    $ddl = $pdo->query("SHOW CREATE TRIGGER sportv3.`$name`")->fetch()['SQL Original Statement'];
    $pdo->exec(preg_replace('/DEFINER\s*=\s*`[^`]+`@`[^`]+`\s*/i', '', $ddl));
}

$pdo->exec("INSERT INTO roles (role_code,scope,name_th) VALUES
    ('OPERATION_ADMIN','TOURNAMENT','Admin'),('SPORT_MANAGER','TOURNAMENT','Manager'),
    ('MATCH_OFFICIAL','TOURNAMENT','Official'),('PUBLIC_RELATION','TOURNAMENT','PR')");
$pdo->exec("INSERT INTO permissions (permission_code,scope,description_th) VALUES
    ('tournament.competition.manage','TOURNAMENT','Manage'),('tournament.results.write','TOURNAMENT','Existing match permission')");
$pdo->exec("INSERT INTO role_permissions (role_code,permission_code,scope) VALUES
    ('OPERATION_ADMIN','tournament.competition.manage','TOURNAMENT'),('SPORT_MANAGER','tournament.competition.manage','TOURNAMENT'),
    ('MATCH_OFFICIAL','tournament.results.write','TOURNAMENT')");
$passwordHash = password_hash(getenv('SPORTV3_FIXTURE_PASSWORD') ?: bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
$user = $pdo->prepare("INSERT INTO users (user_id,scope,email,display_name,password_hash,status) VALUES (?,'TOURNAMENT',?,?,?,'ACTIVE')");
foreach ([1 => 'admin', 2 => 'manager', 3 => 'official', 4 => 'pr', 5 => 'backup'] as $id => $name) {
    $user->execute([$id, "$name@fixture.invalid", ucfirst($name), $passwordHash]);
}
$pdo->exec("INSERT INTO sports (sport_id,code,name_th) VALUES (1,'fixture','Fixture sport')");
$pdo->exec("INSERT INTO tournaments (tournament_id,slug,name,owner_user_id,starts_on,ends_on)
    VALUES (1,'fixture','Competition fixture',1,'2030-03-01','2030-03-02')");
$pdo->exec("INSERT INTO tournament_staff (staff_id,tournament_id,user_id,role_code,status) VALUES
    (1,1,1,'OPERATION_ADMIN','ACTIVE'),(2,1,2,'SPORT_MANAGER','ACTIVE'),(3,1,3,'MATCH_OFFICIAL','ACTIVE'),
    (4,1,4,'PUBLIC_RELATION','ACTIVE'),(5,1,5,'MATCH_OFFICIAL','ACTIVE')");
$pdo->exec("INSERT INTO tournament_sports (tournament_sport_id,tournament_id,sport_id,event_code,display_name) VALUES
    (1,1,1,'fixture-a','Event A'),(2,1,1,'fixture-b','Event B')");
$pdo->exec("INSERT INTO sport_staff_assignments (tournament_id,tournament_sport_id,staff_id,duty) VALUES
    (1,1,2,'MANAGER'),(1,1,3,'REFEREE'),(1,2,3,'REFEREE'),(1,1,5,'SCORER')");
$pdo->exec("INSERT INTO sport_rules (rule_id,tournament_id,tournament_sport_id,version_no,scoring_mode) VALUES
    (1,1,1,1,'SCORE'),(2,1,2,1,'TIME')");
foreach (range(1, 6) as $n) {
    $pdo->exec("INSERT INTO teams (team_id,tournament_id,code,name) VALUES ($n,1,'T$n','Team $n')");
    foreach ([1, 2] as $sport) {
        $entry = ($sport - 1) * 10 + $n;
        $pdo->exec("INSERT INTO team_sport_entries (entry_id,tournament_id,tournament_sport_id,team_id,entry_code,status)
            VALUES ($entry,1,$sport,$n,'A','CONFIRMED')");
    }
}
$pdo->exec("INSERT INTO team_sport_entries (entry_id,tournament_id,tournament_sport_id,team_id,entry_code,status)
    VALUES (30,1,1,1,'B','CONFIRMED'),(31,1,1,2,'B','WITHDRAWN')");

function check(bool $ok, string $label): void
{
    if (!$ok) {
        throw new RuntimeException('FAIL ' . $label);
    }
    echo "PASS $label\n";
}

function rejects(int $code, callable $action, string $label): void
{
    try {
        $action();
    } catch (DomainException $e) {
        check($e->getCode() === $code, $label . ' (' . $e->getMessage() . ')');
        return;
    }
    check(false, $label);
}

$repo = new TournamentCompetitionRepository($pdo);
$stage = static fn (string $name, array $teams, array $groups, ?array $manual = null): string =>
    $repo->createStage('1', '1', '1', $name, 'ROUND_ROBIN', $teams, $groups, '1', $manual);
$count = static fn (string $table, string $id): int => (int) $pdo->query("SELECT COUNT(*) FROM $table WHERE stage_id = " . (int) $id)->fetchColumn();
$round4 = $stage('Round 4', ['1','2','3','4'], [['1','2','3','4']]);
check($count('matches', $round4) === 6, 'Round Robin even');
$round5 = $stage('Round 5', ['1','2','3','4','5'], [['1','2','3','4','5']]);
check($count('matches', $round5) === 10, 'Round Robin odd without fake participants');
$groups = $stage('Groups', ['1','2','3','4','5','6'], [['1','2','3'],['4','5','6']]);
check($count('matches', $groups) === 6 && $count('competition_groups', $groups) === 2, 'Grouped Round Robin');
$manual = [[['round'=>3,'a'=>'1','b'=>'2'],['round'=>1,'a'=>'1','b'=>'3'],['round'=>2,'a'=>'2','b'=>'3']]];
$manualId = $stage('Manual', ['1','2','3'], [['1','2','3']], $manual);
$firstRound = $pdo->query('SELECT round_no FROM matches WHERE stage_id = ' . (int) $manualId . ' ORDER BY match_id LIMIT 1')->fetchColumn();
check((int) $firstRound === 3, 'Manual pairing persists chosen round');
$invalid = $manual;
$invalid[0][2] = ['round'=>2,'a'=>'2','b'=>'1'];
rejects(422, fn () => $stage('Duplicate pair', ['1','2','3'], [['1','2','3']], $invalid), 'Reject reversed duplicate pair');
$invalid = $manual;
$invalid[0][2]['round'] = 1;
rejects(422, fn () => $stage('Round collision', ['1','2','3'], [['1','2','3']], $invalid), 'Reject team conflict per round');
rejects(409, fn () => $stage('Duplicate team', ['1','30'], [['1','30']]), 'Reject duplicate team with different entries');
rejects(409, fn () => $stage('Invalid team', ['1','31'], [['1','31']]), 'Reject withdrawn team');
rejects(409, fn () => $stage('Manual', ['1','2','3'], [['1','2','3']]), 'Reject duplicate submission');
rejects(409, fn () => $repo->createStage('1','1','1','Stale','ROUND_ROBIN',['1','2'],[['1','2']],'2'), 'Reject stale rule');
rejects(403, fn () => $repo->read('1','2','2'), 'Reject manager outside assigned sport');
rejects(403, fn () => $repo->read('1','3','1'), 'Reject match official from management');
rejects(403, fn () => $repo->read('1','4','1'), 'Reject public relations from management');
check($repo->read('1','2','1')['can_edit'] === true, 'Manager can manage assigned sport');

$ko = $repo->createStage('1','1','1','Knockout','KNOCKOUT',['1','2','3','4','5','6'],null,'1',null,['third'=>true]);
check($count('matches', $ko) === 6 && (int) $pdo->query("SELECT COUNT(*) FROM match_dependencies WHERE source_outcome='LOSER'")->fetchColumn() === 2,
    'Knockout inserts matches and loser dependencies');
$repo->createStage('1','1','1','Bracket sample','KNOCKOUT',['1','2','3','4','5','6'],null,'1',null,['third'=>true]);
$heat = $repo->createStage('1','2','1','Heats','HEATS',['11','12','13','14'],null,'2',null,['limit'=>4,'heats'=>[['11','12',null,'13'],['14',null,null,null]]]);
check($count('matches', $heat) === 2 && $count('match_participants', $heat) === 4, 'Heats persist multiple participants and unoccupied lanes');

$repo->manageStage('1','1','1',$round4,hash('sha256','Round 4'),'Renamed');
check($pdo->query('SELECT name FROM competition_stages WHERE stage_id = ' . (int) $round4)->fetchColumn() === 'Renamed', 'Rename stage');
$repo->manageStage('1','1','1',$ko,hash('sha256','Knockout'),null);
check($count('matches', $ko) === 0 && (int) $pdo->query('SELECT COUNT(*) FROM match_dependencies')->fetchColumn() === 6, 'Delete safe knockout and its local dependencies');
rejects(409, fn () => $repo->createStage('1','1','1','Manual','ROUND_ROBIN',['1','2'],[['1','2']],'1',null,null,[$round4,hash('sha256','Renamed')]), 'Reject replacement that would duplicate a name');
check($count('matches', $round4) === 6, 'Replacement failure rolls back stage and matches');

$repo->createVenue('1','1','1','Court A');
$repo->createVenue('1','1','1','Court B');
$matchId = static fn (string $id, int $offset = 0): string => (string) $pdo->query('SELECT match_id FROM matches WHERE stage_id = ' . (int) $id . " ORDER BY match_id LIMIT 1 OFFSET $offset")->fetchColumn();
$readVersion = static fn (string $id): string => (string) $pdo->query('SELECT updated_at FROM matches WHERE match_id = ' . (int) $id)->fetchColumn();
$schedule = static fn (string $sport, string $id, string $venue, string $start = '2030-03-01T09:00', string $end = '2030-03-01T10:00') =>
    $repo->manageMatch('1',$sport,'1',$id,$readVersion($id),'schedule_match',[$start,$end,$venue]);
$first = $matchId($manualId);
$other = $matchId($heat);
$schedule('1', $first, '1');
check(str_starts_with((string) $pdo->query('SELECT starts_at FROM matches WHERE match_id = ' . (int) $first)->fetchColumn(), '2030-03-01 02:00:00'), 'Schedule converts tournament time to UTC');
rejects(409, fn () => $schedule('2',$other,'1'), 'Reject venue conflict across sports');
rejects(409, fn () => $schedule('2',$other,'2'), 'Reject team conflict across sports');
rejects(422, fn () => $schedule('2',$other,'2','2030-03-03T09:00','2030-03-03T10:00'), 'Reject date outside tournament');
rejects(409, fn () => $repo->manageStage('1','1','1',$manualId,hash('sha256','Manual'),null), 'Block deletion of scheduled stage');
$repo->manageMatch('1','1','1',$first,$readVersion($first),'assign_official',['3','REFEREE',null,null]);
check(array_unique(array_map('strval', array_column($repo->readAssignedMatches('1','3',null), 'match_id'))) === [$first]
    && $repo->readAssignedMatches('1','3','2') === [], 'Match official reads assigned matches only');
rejects(409, fn () => $repo->manageMatch('1','1','1',$first,$readVersion($first),'assign_official',['3','REFEREE',null,null]), 'Block duplicate official assignment');
$nonOverlapTeam = $matchId($heat, 1);
$schedule('2', $nonOverlapTeam, '2');
rejects(409, fn () => $repo->manageMatch('1','2','1',$nonOverlapTeam,$readVersion($nonOverlapTeam),'assign_official',['3','REFEREE',null,null]), 'Reject overlapping official schedule');
rejects(422, fn () => $repo->manageMatch('1','2','1',$nonOverlapTeam,$readVersion($nonOverlapTeam),'assign_official',['5','SCORER',null,null]), 'Reject official outside sport');
$repo->manageMatch('1','1','1',$first,$readVersion($first),'assign_official',['5','SCORER','3','REFEREE']);
check((int) $pdo->query('SELECT staff_id FROM match_officials WHERE match_id = ' . (int) $first)->fetchColumn() === 5, 'Replace official atomically');
$repo->manageMatch('1','1','1',$first,$readVersion($first),'remove_official',[null,null,'5','SCORER']);
$repo->manageMatch('1','1','1',$first,$readVersion($first),'unschedule_match',[]);
check($pdo->query('SELECT status FROM matches WHERE match_id = ' . (int) $first)->fetchColumn() === 'DRAFT', 'Unassign official and return match to draft');

$dependency = $pdo->query('SELECT source_match_id, target_match_id FROM match_dependencies ORDER BY source_match_id, target_match_id LIMIT 1')->fetch();
$schedule('1', (string) $dependency['source_match_id'], '1', '2030-03-01T11:00', '2030-03-01T12:00');
rejects(409, fn () => $schedule('1',(string) $dependency['target_match_id'],'2','2030-03-01T10:00','2030-03-01T11:00'), 'Reject dependency scheduled before its source ends');
echo "PASS isolated integration tests\n";
