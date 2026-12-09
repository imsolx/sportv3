<?php
/** In-memory PDO contract test. No database connections or actual SQL execution. */
declare(strict_types=1);

use App\Repositories\MatchAdvancementRepository;
use App\Services\Scoring\MatchAdvancementPlanner;

require dirname(__DIR__) . '/app/Services/Scoring/MatchAdvancementPlanner.php';
require dirname(__DIR__) . '/app/Repositories/MatchAdvancementRepository.php';

final class FakeAdvancementStatement extends PDOStatement
{
    private array $rows = [];
    private int $affected = 0;
    public function __construct(private FakeAdvancementPDO $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        [$this->rows, $this->affected] = $this->db->run($this->sql, $params ?? []);
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    { return $this->rows[0] ?? false; }
    public function fetchColumn(int $column = 0): mixed
    { return isset($this->rows[0]) ? (array_values($this->rows[0])[$column] ?? false) : false; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
    public function rowCount(): int { return $this->affected; }
}

final class FakeAdvancementPDO extends PDO
{
    public bool $tx = false;
    public bool $denied = false;
    public bool $failAudit = false;
    public bool $badOutcome = false;
    public bool $pendingResult = false;
    public bool $lower = false;
    public bool $scheduleConflict = false;
    public array $targets = [];
    public array $history = [];
    public array $audits = [];
    public array $versions = [];
    private array $backup = [];
    private int $lastId = 300;
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false { return new FakeAdvancementStatement($this, $query); }
    public function inTransaction(): bool { return $this->tx; }
    public function beginTransaction(): bool
    { $this->backup = [$this->targets, $this->audits, $this->versions]; $this->tx = true; return true; }
    public function rollBack(): bool
    { [$this->targets, $this->audits, $this->versions] = $this->backup; $this->tx = false; return true; }
    public function commit(): bool { $this->tx = false; return true; }
    public function lastInsertId(?string $name = null): string|false { return (string) $this->lastId; }
    public function participant(string $mid, string $eid, string $team, int $slot): array
    { return ['tournament_id'=>'1','tournament_sport_id'=>'2','stage_id'=>'3','match_id'=>$mid,'participant_id'=>(string) ++$this->lastId,'entry_id'=>$eid,'team_id'=>$team,'slot_no'=>$slot,'entry_status'=>'CONFIRMED','team_is_active'=>1]; }
    public function run(string $sql, array $params): array
    {
        $q = preg_replace('/\s+/', ' ', trim($sql));
        $scope = ['tournament_id'=>'1','tournament_sport_id'=>'2','match_id'=>'10'];
        if (str_starts_with($q, 'SELECT status FROM tournaments')) return [[['status'=>'ONGOING']],0];
        if (str_starts_with($q, 'SELECT s.staff_id FROM tournament_staff')) return [$this->denied ? [] : [['staff_id'=>'5']],0];
        if (str_starts_with($q, 'SELECT is_active, competition_status')) return [[['is_active'=>1,'competition_status'=>'ONGOING']],0];
        if (str_starts_with($q, 'SELECT m.tournament_id, m.tournament_sport_id, m.match_id')) {
            $mid=(string)$params[2];
            return [[array_replace($scope,['match_id'=>$mid,'stage_id'=>'3','group_id'=>null,'round_no'=>$mid==='10'?1:2,'purpose'=>'COMPETITION','match_status'=>$mid==='10'?'FINISHED':'SCHEDULED','stage_format'=>'KNOCKOUT','scoring_mode'=>'SCORE','lower_is_better'=>$this->lower?1:0,'allow_draw'=>0,'starts_at'=>'2030-05-01 10:00:00','ends_at'=>'2030-05-01 11:00:00'])],0];
        }
        if (str_starts_with($q, 'SELECT result_id, status AS result_status')) return [[['result_id'=>'90','result_status'=>$this->pendingResult?'SUBMITTED':'APPROVED','approved_at'=>$this->pendingResult?null:'2026-12-09 10:00:00']],0];
        if (str_starts_with($q, 'SELECT review_id FROM result_reviews')) return [[['review_id'=>'1']],0];
        if (str_starts_with($q, 'SELECT p.tournament_id, p.tournament_sport_id')) {
            $mid=(string)$params[2];
            if($mid==='10') return [[ $scope+['stage_id'=>'3','participant_id'=>'100','entry_id'=>'11','team_id'=>'1','slot_no'=>1,'entry_status'=>'CONFIRMED','team_is_active'=>1],$scope+['stage_id'=>'3','participant_id'=>'101','entry_id'=>'12','team_id'=>'2','slot_no'=>2,'entry_status'=>'CONFIRMED','team_is_active'=>1]],0];
            return [$this->targets[$mid]??[],0];
        }
        if (str_starts_with($q, 'SELECT tournament_id, tournament_sport_id, match_id, result_id')) {
            // Set score direction explicitly; badOutcome deliberately reverses it.
            $reverse=($this->badOutcome !== $this->lower);
            return [[$scope+['result_id'=>'90','participant_id'=>'100','score_value'=>$reverse?'1.000000':'3.000000','outcome'=>'WIN','placement'=>null],$scope+['result_id'=>'90','participant_id'=>'101','score_value'=>$reverse?'3.000000':'1.000000','outcome'=>'LOSS','placement'=>null]],0];
        }
        if (str_starts_with($q, 'SELECT d.*, m.stage_id')) {
            $d=['tournament_id'=>'1','tournament_sport_id'=>'2','source_match_id'=>'10','target_match_id'=>'20','target_slot'=>1,'source_outcome'=>'WINNER','source_placement'=>null,'target_stage_id'=>'3','target_round_no'=>2,'target_group_id'=>null];
            return [[$d,array_replace($d,['target_match_id'=>'21','source_outcome'=>'LOSER'])],0];
        }
        if (str_starts_with($q, 'SELECT result_id FROM match_results')) return [isset($this->history[(string)$params[2]])?[['result_id'=>'999']]:[],0];
        if (str_starts_with($q, 'SELECT 1 FROM matches m JOIN match_participants')) return [$this->scheduleConflict ? [['conflict'=>1]] : [],0];
        if (str_starts_with($q, 'SELECT entry_id FROM stage_entries')) return [[['entry_id'=>$params[3]]],0];
        if (str_starts_with($q, 'INSERT INTO match_participants')) {
            $mid=(string)$params[3];$eid=(string)$params[4];
            $this->targets[$mid][]=$this->participant($mid,$eid,$eid==='11'?'1':'2',(int)$params[5]);
            return [[],1];
        }
        if (str_starts_with($q, 'UPDATE matches SET updated_at')) { $this->versions[]=$params[2];return [[],1]; }
        if (str_starts_with($q, 'INSERT INTO audit_logs')) {
            if($this->failAudit) throw new RuntimeException('Simulated audit failure');
            $this->audits[]=json_decode($params[3],true,512,JSON_THROW_ON_ERROR);return [[],1];
        }
        throw new RuntimeException('Unrecognized test SQL: '.$q);
    }
}

$pass=0;$total=0;
$test=static function(string $name, callable $fn) use (&$pass,&$total):void {
    ++$total;
    try { if (!$fn()) throw new RuntimeException('assertion failed'); ++$pass; echo "PASS $name\n"; }
    catch(Throwable $e) { echo "FAIL $name: {$e->getMessage()}\n"; }
};
$apply=static fn(FakeAdvancementPDO $db):array => (new MatchAdvancementRepository($db,new MatchAdvancementPlanner()))->applyWithinApproval('1','2','10','90','6');
$reject=static function(FakeAdvancementPDO $db,int $code)use($apply):bool {
    try{$apply($db);return false;}catch(DomainException $e){return $e->getCode()===$code&&!$db->inTransaction();}
};
$test('AR-01 requires active transaction',fn()=> $reject(new FakeAdvancementPDO(),409));
$test('AR-02 inserts winner and loser, no commit',function()use($apply){$d=new FakeAdvancementPDO();$d->beginTransaction();$r=$apply($d);return $d->tx&&$r['inserted_count']===2&&$d->targets['20'][0]['entry_id']==='11'&&$d->targets['21'][0]['entry_id']==='12'&&count($d->audits)===2&&count($d->versions)===2;});
$test('AR-03 idempotent replay with history',function()use($apply){$d=new FakeAdvancementPDO();$d->beginTransaction();$apply($d);$d->commit();$d->history['20']=true;$d->beginTransaction();$r=$apply($d);return $r['inserted_count']===0&&$r['unchanged_count']===2&&count($d->audits)===2&&count($d->versions)===2;});
$test('AR-04 occupied second target rolls back all',function()use($reject){$d=new FakeAdvancementPDO();$d->targets['21'][]=$d->participant('21','99','9',1);$d->beginTransaction();return $reject($d,409)&&!isset($d->targets['20'])&&count($d->audits)===0;});
$test('AR-05 same main team other entry rejected',function()use($reject){$d=new FakeAdvancementPDO();$d->targets['20'][]=$d->participant('20','99','1',2);$d->beginTransaction();return $reject($d,409)&&count($d->audits)===0;});
$test('AR-06 history prevents new insert',function()use($reject){$d=new FakeAdvancementPDO();$d->history['20']=true;$d->beginTransaction();return $reject($d,409)&&$d->targets===[];});
$test('AR-07 permission rejected',function()use($reject){$d=new FakeAdvancementPDO();$d->denied=true;$d->beginTransaction();return $reject($d,403);});
$test('AR-08 submitted result rejected',function()use($reject){$d=new FakeAdvancementPDO();$d->pendingResult=true;$d->beginTransaction();return $reject($d,409);});
$test('AR-09 inconsistent score outcome rejected',function()use($reject){$d=new FakeAdvancementPDO();$d->badOutcome=true;$d->beginTransaction();return $reject($d,409);});
$test('AR-10 audit failure rolls back participant and version',function()use($apply){$d=new FakeAdvancementPDO();$d->failAudit=true;$d->beginTransaction();try{$apply($d);return false;}catch(RuntimeException $e){return !$d->tx&&$d->targets===[]&&$d->versions===[]&&$d->audits===[];}});
$test('AR-11 lower score wins',function()use($apply){$d=new FakeAdvancementPDO();$d->lower=true;$d->beginTransaction();return $apply($d)['inserted_count']===2;});
$test('AR-12 advancing team schedule conflict',function()use($reject){$d=new FakeAdvancementPDO();$d->scheduleConflict=true;$d->beginTransaction();return $reject($d,409)&&$d->targets===[];});
echo "Advancement Repository (mock PDO): $pass/$total\n";
exit($pass===$total?0:1);
