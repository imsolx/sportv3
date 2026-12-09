<?php

declare(strict_types=1);

// The shared runner creates a fresh synthetic schema. This test never targets the application schema.
if (PHP_SAPI !== 'cli' || getenv('SPORTV3_TEST_CREATE') !== '1') {
    exit("NOT TESTED: set SPORTV3_TEST_CREATE=1 for the isolated fixture.\n");
}
require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/competition-integration-test.php';

use App\Repositories\MatchAdvancementRepository;
use App\Repositories\TournamentResultRepository;
use App\Repositories\TournamentResultReviewRepository;
use App\Repositories\TournamentStatusRepository;
use App\Services\TournamentStatusPolicy;
use App\Services\Scoring\MatchAdvancementPlanner;

$pdo->exec("INSERT INTO tournaments (tournament_id,slug,name,owner_user_id,starts_on,ends_on)
    VALUES (3,'advancement-fixture','Knockout advancement fixture',1,'2030-05-01','2030-05-02')");
$pdo->exec("INSERT INTO tournament_staff (staff_id,tournament_id,user_id,role_code,status) VALUES
    (10,3,1,'OPERATION_ADMIN','ACTIVE'),(11,3,2,'SPORT_MANAGER','ACTIVE'),(12,3,3,'MATCH_OFFICIAL','ACTIVE')");
$pdo->exec("INSERT INTO tournament_sports (tournament_sport_id,tournament_id,sport_id,event_code,display_name)
    VALUES (4,3,1,'knockout-fixture','Knockout fixture event')");
$pdo->exec("INSERT INTO sport_staff_assignments (tournament_id,tournament_sport_id,staff_id,duty)
    VALUES (3,4,11,'MANAGER'),(3,4,12,'REFEREE')");
$pdo->exec("INSERT INTO sport_rules (rule_id,tournament_id,tournament_sport_id,version_no,scoring_mode,allow_draw)
    VALUES (4,3,4,1,'SCORE',0)");
foreach (['A','B','C','D'] as $i => $team) {
    $teamId = 11 + $i;
    $entryId = 51 + $i;
    $pdo->prepare('INSERT INTO teams (team_id,tournament_id,code,name) VALUES (?,3,?,?)')
        ->execute([$teamId, $team, $team]);
    $pdo->prepare("INSERT INTO team_sport_entries (entry_id,tournament_id,tournament_sport_id,team_id,entry_code,status)
        VALUES (?,3,4,?,'A','CONFIRMED')")->execute([$entryId, $teamId]);
}
$venue = (string) $repo->createVenue('3', '4', '1', 'Knockout fixture court');
$stageId = $repo->createStage('3', '4', '1', 'Four-team knockout', 'KNOCKOUT', ['51','52','53','54'],
    null, '4', null, ['slots'=>['51','52','53','54'], 'third'=>true]);
$matches = $pdo->query('SELECT match_id,match_code FROM matches WHERE stage_id=' . (int) $stageId . ' ORDER BY match_id')->fetchAll();
[$semi1, $semi2, $final, $third] = array_map('strval', array_column($matches, 'match_id'));
check(str_ends_with($matches[3]['match_code'], '_THIRD'), 'KO-01 fixture has a third-place match');
$byeStage = $repo->createStage('3','4','1','Three-team BYE','KNOCKOUT',['51','52','53'],
    null,'4',null,['slots'=>['51',null,'52','53']]);
[$byeSemi, $byeFinal] = array_map('strval', $pdo->query(
    'SELECT match_id FROM matches WHERE stage_id=' . (int) $byeStage . ' ORDER BY round_no,match_id'
)->fetchAll(PDO::FETCH_COLUMN));
foreach ([$semi1, $semi2, $final, $third, $byeSemi, $byeFinal] as $index => $matchId) {
    $start = sprintf('2030-05-01T%02d:00', 9 + $index);
    $end = sprintf('2030-05-01T%02d:45', 9 + $index);
    $repo->manageMatch('3','4','1',$matchId,$readVersion($matchId),'schedule_match',[$start,$end,$venue]);
    $repo->manageMatch('3','4','1',$matchId,$readVersion($matchId),'assign_official',['12','REFEREE',null,null]);
}
$lifecycle = new TournamentStatusRepository($pdo, new TournamentStatusPolicy());
$slot = $pdo->prepare('UPDATE match_dependencies SET target_slot=? WHERE target_match_id=? AND source_match_id=?');
$slot->execute([3,$final,$semi1]);
$blocked = $lifecycle->inspectReadiness('3','1','1','PUBLISHED');
check(!$blocked['ready'] && in_array('INVALID_MATCH_DEPENDENCY', array_column($blocked['blockers'], 'code'), true),
    'KO-14 invalid bracket slot blocks publication');
$slot->execute([1,$final,$semi1]);
$pdo->prepare("INSERT INTO match_dependencies (tournament_id,tournament_sport_id,source_match_id,
    target_match_id,target_slot,source_outcome) VALUES (3,4,?,?,1,'WINNER')")->execute([$final,$semi1]);
$cycle = $lifecycle->inspectReadiness('3','1','1','PUBLISHED');
check(!$cycle['ready'] && in_array('INVALID_MATCH_DEPENDENCY', array_column($cycle['blockers'], 'code'), true),
    'KO-22 a cycle in the existing graph blocks publication');
$pdo->prepare('DELETE FROM match_dependencies WHERE target_match_id=? AND source_match_id=?')->execute([$semi1,$final]);
check($lifecycle->inspectReadiness('3','1','1','PUBLISHED')['ready']
    && $lifecycle->updateStatus('3','1','1','PUBLISHED'), 'KO-15 Knockout publishes while valid future slots are empty');
check($lifecycle->inspectReadiness('3','1','2','ONGOING')['ready']
    && $lifecycle->updateStatus('3','1','2','ONGOING'), 'KO-16 start Knockout with unresolved valid slots');

$recording = new TournamentResultRepository($pdo);
$reviews = new TournamentResultReviewRepository($pdo);
$entries = static fn (string $match): array => array_map('strval', $pdo->query(
    'SELECT entry_id FROM match_participants WHERE match_id=' . (int)$match . ' ORDER BY slot_no'
)->fetchAll(PDO::FETCH_COLUMN));
$submit = static function (string $match, string $first, string $second) use ($recording): array {
    $before = $recording->read('3','3','4',$match);
    $ids = array_column($before['participants'], 'participant_id');
    return $recording->saveScore('3','3','4',$match,'submit',[
        'match_version'=>$before['context']['match_updated_at'], 'result_id'=>'0', 'result_version'=>'',
    ], array_combine($ids, [$first, $second]));
};
$approve = static fn (array $result) => $reviews->review('3','1',$result['result_id'],$result['updated_at'],'APPROVE');
$staged = $submit($semi1, '3', '1');
$emptyFinalVersion = $readVersion($final);
check($entries($final) === [] && $entries($third) === [], 'KO-02 submission does not advance participants');
rejects(403, fn () => $reviews->review('3','3',$staged['result_id'],$staged['updated_at'],'APPROVE'), 'KO-03 scorer cannot approve');
$pdo->exec("CREATE TRIGGER fixture_advancement_failure BEFORE INSERT ON audit_logs FOR EACH ROW
    BEGIN IF NEW.action_code = 'tournament.result.approved' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Fixture approval audit failure'; END IF; END");
try {
    try {
        $approve($staged);
        throw new RuntimeException('Expected audit failure');
    } catch (PDOException $exception) {
        check(str_contains($exception->getMessage(), 'Fixture approval audit failure'), 'KO-04 inject failure after advancement');
    }
    $pending = $reviews->read('3','1',$staged['result_id'])['selected_result'];
    check($entries($final) === [] && $entries($third) === []
        && $pending['result']['status'] === 'SUBMITTED' && $pending['reviews'] === []
        && $pending['context']['match_status'] === 'SCHEDULED', 'KO-05 roll back result, match, review and propagation');
} finally {
    $pdo->exec('DROP TRIGGER fixture_advancement_failure');
}
$wrongSlot = $pdo->prepare('INSERT INTO match_participants (tournament_id,tournament_sport_id,stage_id,match_id,entry_id,slot_no)
    VALUES (3,4,?,?,54,1)');
$wrongSlot->execute([$stageId, $final]);
rejects(409, fn () => $approve($staged), 'KO-06 occupied target rejects approval');
check($entries($final) === ['54'] && $entries($third) === []
    && $reviews->read('3','1',$staged['result_id'])['selected_result']['result']['status'] === 'SUBMITTED',
    'KO-07 occupied target does not change the bracket or approval');
$pdo->exec('DELETE FROM match_participants WHERE match_id=' . (int) $final . ' AND slot_no=1');
$firstApproval = $approve($staged);
check($entries($final) === ['51'] && $entries($third) === ['52']
    && !$recording->read('3','3','4',$final)['score_entry_ready'], 'KO-08 one semifinal advances both outcomes and final waits');
rejects(409, fn () => $recording->saveScore('3','3','4',$final,'submit',[
    'match_version'=>$readVersion($final), 'result_id'=>'0', 'result_version'=>'',
], []), 'KO-20 score writes are blocked until both slots resolve');
rejects(409, fn () => $approve($staged), 'KO-09 repeated stale approval is rejected');

$processor = new MatchAdvancementRepository($pdo, new MatchAdvancementPlanner());
$pdo->beginTransaction();
$replay = $processor->applyWithinApproval('3','4',$semi1,$staged['result_id'],'1');
$pdo->commit();
check($replay['inserted_count'] === 0 && $replay['unchanged_count'] === 2, 'KO-10 advancement replay is a no-op');
rejects(409, fn () => $reviews->review('3','1',$staged['result_id'],$firstApproval['updated_at'],
    'EMERGENCY_CORRECT_AND_APPROVE','Fixture',[]), 'KO-11 approved knockout correction is blocked on the server');

$second = $submit($semi2,'2','0');
$approve($second);
check($entries($final) === ['51','53'] && $entries($third) === ['52','54']
    && $recording->read('3','3','4',$final)['score_entry_ready'], 'KO-12 both semifinals fill final and third-place slots');
$finalParticipants = array_column($recording->read('3','3','4',$final)['participants'], 'participant_id');
rejects(409, fn () => $recording->saveScore('3','3','4',$final,'submit',[
    'match_version'=>$emptyFinalVersion, 'result_id'=>'0', 'result_version'=>'',
], array_combine($finalParticipants,['4','2'])), 'KO-21 advancement invalidates previously loaded result forms');
$champion = $approve($submit($final,'4','2'));
check($champion['status'] === 'APPROVED' && $champion['match_status'] === 'FINISHED', 'KO-13 approve final with no outbound dependency');
$thirdSubmission = $submit($third,'1','2');
$thirdContext = $recording->read('3','3','4',$third);
$thirdScores = array_combine(array_column($thirdContext['participants'], 'participant_id'), ['2','1']);
$corrected = $reviews->review('3','1',$thirdSubmission['result_id'],$thirdSubmission['updated_at'],
    'CORRECT_AND_APPROVE','Fixture score sheet',$thirdScores);
check($corrected['status'] === 'APPROVED' && $corrected['result_id'] !== $thirdSubmission['result_id'],
    'KO-17 recalculate and approve a pending knockout correction in a new revision');
check($entries($byeFinal) === ['51'] && !$recording->read('3','3','4',$byeFinal)['score_entry_ready'],
    'KO-18 seeded BYE reaches final while the other slot remains blocked');
$approve($submit($byeSemi,'1','0'));
check($entries($byeFinal) === ['51','52'] && $recording->read('3','3','4',$byeFinal)['score_entry_ready'],
    'KO-19 BYE and approved winner complete the final');
// Browser checks use this assigned final to verify score entry and the live bracket.
echo "Knockout browser fixture: tournament=3 sport=4 final=$byeFinal\n";
echo "PASS knockout approval integration\n";
