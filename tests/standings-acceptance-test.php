<?php

declare(strict_types=1);

// Run from tests/ inside sport_v3. No DB connection or writes.
use App\Services\Scoring\StandingsCalculator;
use App\Services\Scoring\ScoreCalculator;

$root = dirname(__DIR__);
foreach (['StandingsCalculator', 'ScoreCalculator'] as $class) {
    $path = $root . '/app/Services/Scoring/' . $class . '.php';
    if (!is_file($path)) {
        fwrite(STDERR, "MISSING: $path\nCopy this test into sport_v3/tests/ first.\n");
        exit(2);
    }
    require_once $path;
}
$c = new StandingsCalculator();
$s = new ScoreCalculator();
$ctx = ['tournament_id'=>'25','tournament_sport_id'=>'1','stage_id'=>'1',
        'group_id'=>'10','stage_format'=>'ROUND_ROBIN'];
$entries = [];
for ($i=1; $i<=4; ++$i) {
    $entries[] = $ctx + ['entry_id'=>(string)$i,'team_id'=>(string)$i,
        'team_name'=>'Team '.$i,'entry_status'=>'CONFIRMED','team_is_active'=>1];
}
$match = static function (int $id, int $a, int $b, string $x, string $y,
    string $oa, string $ob, array $overrides = []) use ($ctx): array {
    $p = (string)($id*2-1); $q = (string)($id*2); $rid = (string)$id;
    return array_replace($ctx + [
        'match_id'=>(string)$id,'result_id'=>$rid,'rule_id'=>'1',
        'purpose'=>'COMPETITION','scoring_mode'=>'SCORE','match_status'=>'FINISHED',
        'result_status'=>'APPROVED','win_points'=>'3.125','draw_points'=>'1.250',
        'loss_points'=>'0.125','allow_draw'=>1,'lower_is_better'=>0,
        'participants'=>[
            ['participant_id'=>$p,'entry_id'=>(string)$a,'slot_no'=>1],
            ['participant_id'=>$q,'entry_id'=>(string)$b,'slot_no'=>2],
        ],
        'result_lines'=>[
            ['result_id'=>$rid,'participant_id'=>$p,'score_value'=>$x,'outcome'=>$oa,'placement'=>null],
            ['result_id'=>$rid,'participant_id'=>$q,'score_value'=>$y,'outcome'=>$ob,'placement'=>null],
        ],
    ], $overrides);
};
$calc = static fn(array $m, ?array $e=null, ?array $context=null): array =>
    $c->calculate($context ?? $ctx, $e ?? $entries, $m);
$row = static function (array $out, string $id): array {
    foreach ($out['rows'] as $r) { if ((string)$r['entry_id'] === $id) return $r; }
    throw new RuntimeException('Missing entry '.$id);
};
$eq = static function ($actual, $expected): void {
    if ($actual !== $expected) throw new RuntimeException('Expected '.var_export($expected,true).' got '.var_export($actual,true));
};
$reject = static function (callable $fn, int $expected=409): void {
    try { $fn(); } catch (DomainException $e) {
        if ($e->getCode() === $expected) return;
        throw new RuntimeException('Unexpected DomainException code: '.$e->getCode());
    }
    throw new RuntimeException('Expected DomainException');
};
$a=$match(1,1,2,'4.123456','1.000001','WIN','LOSS');
$b=$match(2,1,3,'2.500000','2.500000','DRAW','DRAW',['rule_id'=>'2','draw_points'=>'2.375']);
$tests=[];
$tests['ST-01 empty match list'] = function() use($calc,$eq){$o=$calc([]);$eq(count($o['rows']),4);$eq($o['approved_matches'],0);$eq($o['all_matches_approved'],false);foreach($o['rows'] as $r){$eq($r['played'],0);$eq($r['points'],'0.000');}};
$tests['ST-02 approved win/loss stats'] = function() use($calc,$eq,$row,$a){$o=$calc([$a]);$r=$row($o,'1');$eq([$r['played'],$r['won'],$r['points'],$r['score_difference']],[1,1,'3.125','3.123455']);$r=$row($o,'2');$eq([$r['lost'],$r['points'],$r['score_difference']],[1,'0.125','-3.123455']);};
$tests['ST-03 per-match rule and decimal draw'] = function() use($calc,$eq,$row,$a,$b){$o=$calc([$a,$b]);$r=$row($o,'1');$eq([$r['played'],$r['won'],$r['drawn'],$r['points'],$r['score_for'],$r['score_against']],[2,1,1,'5.500','6.623456','3.500001']);$eq($row($o,'3')['points'],'2.375');};
$tests['ST-04 ignore unapproved revisions'] = function() use($calc,$eq,$row,$match){$m=[];foreach([null,'DRAFT','SUBMITTED','REJECTED','VOID'] as $i=>$st){$m[]=$match($i+1,1,2,'4','1','WIN','LOSS',['result_status'=>$st]);}$o=$calc($m);$eq($o['total_matches'],5);$eq($o['approved_matches'],0);$eq($row($o,'1')['points'],'0.000');};
$tests['ST-05 shared rank and zero-match teams'] = function() use($calc,$eq,$match){$o=$calc([$match(1,1,3,'4','1','WIN','LOSS'),$match(2,2,4,'2','1','WIN','LOSS')]);$eq(array_column($o['rows'],'rank'),[1,1,3,3]);$eq(array_column($o['rows'],'is_tied'),[true,true,true,true]);};
$tests['ST-06 approved progress and cancelled exclusion'] = function() use($calc,$eq,$a,$match){$o=$calc([$a,$match(2,2,3,'0','0','DRAW','DRAW',['match_status'=>'CANCELLED','result_status'=>null])]);$eq([$o['total_matches'],$o['approved_matches'],$o['all_matches_approved']],[1,1,true]);};
$tests['ST-07 partial approval'] = function() use($calc,$eq,$a,$b){$o=$calc([$a,array_replace($b,['result_status'=>'SUBMITTED'])]);$eq([$o['total_matches'],$o['approved_matches'],$o['all_matches_approved']],[2,1,false]);};
$tests['ST-08 reject cross-group match'] = fn()=> $reject(fn()=> $calc([array_replace($a,['group_id'=>'11'])]));
$tests['ST-09 reject cross-tournament entry'] = function() use($calc,$reject,$entries){$e=$entries;$e[0]['tournament_id']='26';$reject(fn()=> $calc([],$e));};
$tests['ST-10 reject duplicate match'] = fn()=> $reject(fn()=> $calc([$a,$a]));
$tests['ST-11 reject inconsistent outcome'] = function() use($calc,$reject,$a){$m=$a;$m['result_lines'][0]['outcome']='LOSS';$reject(fn()=> $calc([$m]));};
$tests['ST-12 reject approved but not finished'] = fn()=> $reject(fn()=> $calc([array_replace($a,['match_status'=>'LIVE'])]));
$tests['ST-13 reject wrong result line revision'] = function() use($calc,$reject,$a){$m=$a;$m['result_lines'][0]['result_id']='999';$reject(fn()=> $calc([$m]));};
$tests['ST-14 exact large decimal accumulation'] = function() use($calc,$eq,$row,$match){$m=[];for($i=1;$i<=10;++$i){$m[]=$match($i,1,2,'999999999999.999999','0','WIN','LOSS');}$r=$row($calc($m),'1');$eq($r['score_for'],'9999999999999.999990');$eq($r['points'],'31.250');};
$tests['ST-15 lower score wins'] = function() use($calc,$eq,$row,$match){$o=$calc([$match(1,1,2,'1','2','WIN','LOSS',['lower_is_better'=>1])]);$eq($row($o,'1')['points'],'3.125');};
$tests['ST-16 reject unsupported scoring mode'] = fn()=> $reject(fn()=> $calc([array_replace($a,['scoring_mode'=>'SET'])]));
$tests['ST-17 ungrouped scope'] = function() use($c,$ctx,$entries,$a,$eq){$k=array_replace($ctx,['group_id'=>null]);$e=array_map(fn($r)=>array_replace($r,['group_id'=>null]),$entries);$o=$c->calculate($k,$e,[array_replace($a,['group_id'=>null])]);$eq($o['approved_matches'],1);};
$tests['ST-18 reject missing approved line'] = function() use($calc,$reject,$a){$m=$a;array_pop($m['result_lines']);$reject(fn()=> $calc([$m]));};
// Small regression subset; does not test saving or authorization.
$sc = ['purpose'=>'COMPETITION','scoring_mode'=>'SCORE','stage_format'=>'ROUND_ROBIN','lower_is_better'=>0,'allow_draw'=>1];
$sp = [['participant_id'=>'1','team_id'=>'1','slot_no'=>1],['participant_id'=>'2','team_id'=>'2','slot_no'=>2]];
$tests['SC-01 score win/loss'] = function() use($s,$sc,$sp,$eq){$r=$s->calculate($sc,$sp,['1'=>'4','2'=>'1']);$eq(array_column($r,'outcome'),['WIN','LOSS']);$eq($r[0]['score_value'],'4.000000');};
$tests['SC-02 exact fractional comparison'] = function() use($s,$sc,$sp,$eq){$r=$s->calculate($sc,$sp,['1'=>'999999999999.999999','2'=>'999999999999.999998']);$eq(array_column($r,'outcome'),['WIN','LOSS']);};
$tests['SC-03 reject negative score'] = fn()=> $reject(fn()=> $s->calculate($sc,$sp,['1'=>'-1','2'=>'0']),422);
$tests['SC-04 reject prohibited draw'] = fn()=> $reject(fn()=> $s->calculate(array_replace($sc,['allow_draw'=>0]),$sp,['1'=>'2','2'=>'2']),422);
$passed=0;
foreach($tests as $name=>$test){try{$test();++$passed;echo "PASS $name\n";}catch(Throwable $e){echo "FAIL $name: ".$e->getMessage()."\n";}}
echo "\nCalculator + Score Regression: $passed/".count($tests)."\n";
exit($passed===count($tests)?0:1);
