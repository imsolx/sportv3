<?php

declare(strict_types=1);

use App\Services\Scoring\ScoreCalculator;

// Run inside sport_v3/tests. Pure calculator tests: no DB or session.
$path = dirname(__DIR__) . '/app/Services/Scoring/ScoreCalculator.php';
if (!is_file($path)) {
    fwrite(STDERR, "MISSING: $path\n");
    exit(2);
}
require_once $path;
$c = new ScoreCalculator();
$rr = ['purpose'=>'COMPETITION', 'scoring_mode'=>'SCORE', 'stage_format'=>'ROUND_ROBIN', 'lower_is_better'=>0, 'allow_draw'=>1];
$ko = array_replace($rr, ['stage_format'=>'KNOCKOUT', 'group_id'=>null, 'allow_draw'=>0]);
$p = [
    ['participant_id'=>'10', 'team_id'=>'1', 'slot_no'=>1],
    ['participant_id'=>'20', 'team_id'=>'2', 'slot_no'=>2],
];
$run = static fn(array $ctx, array $scores, ?array $participants=null): array => $c->calculate($ctx, $participants ?? $p, $scores);
$eq = static function (mixed $actual, mixed $expected): void {
    if ($actual !== $expected) {
        throw new RuntimeException('Expected '.var_export($expected,true).' got '.var_export($actual,true));
    }
};
$out = static fn(array $ctx, array $scores, ?array $participants=null): array => array_column($run($ctx,$scores,$participants),'outcome');
$reject = static function(callable $fn,int $code): void {
    try {$fn();} catch(DomainException $e) {
        if ($e->getCode() === $code) return;
        throw new RuntimeException('Unexpected code '.$e->getCode().': '.$e->getMessage());
    }
    throw new RuntimeException('Expected DomainException '.$code);
};
$tests = [
    'RR-01 exact original output contract' => fn()=> $eq($run($rr,['10'=>'4','20'=>'1']),[
        ['participant_id'=>'10','score_value'=>'4.000000','outcome'=>'WIN','placement'=>null],
        ['participant_id'=>'20','score_value'=>'1.000000','outcome'=>'LOSS','placement'=>null],
    ]),
    'RR-02 second team wins' => fn()=> $eq($out($rr,['10'=>'1','20'=>'4']),['LOSS','WIN']),
    'RR-03 allowed draw' => fn()=> $eq($out($rr,['10'=>'2','20'=>'2.000000']),['DRAW','DRAW']),
    'RR-04 forbidden draw' => fn()=> $reject(fn()=> $run(array_replace($rr,['allow_draw'=>0]),['10'=>'2','20'=>'2']),422),
    'RR-05 lower is better' => fn()=> $eq($out(array_replace($rr,['lower_is_better'=>'1']),['10'=>'1','20'=>'4']),['WIN','LOSS']),
    'RR-06 grouped context unchanged' => fn()=> $eq($out(array_replace($rr,['group_id'=>'7']),['10'=>'4','20'=>'1']),['WIN','LOSS']),
    'RR-07 maximum decimal precision' => fn()=> $eq($out($rr,['10'=>'999999999999.999999','20'=>'999999999999.999998']),['WIN','LOSS']),
    'RR-08 malformed score rejected' => function() use($reject,$run,$rr){foreach(['-1','1e2','01','1.1234567','1000000000000',1,1.5] as $bad){$reject(fn()=> $run($rr,['10'=>$bad,'20'=>'0']),422);}},
    'RR-09 malformed participant scope' => fn()=> $reject(fn()=> $run($rr,['10'=>'1','20'=>'0'],[array_replace($p[0],['participant_id'=>'18446744073709551616']),$p[1]]),409),
    'RR-10 unknown score participant' => fn()=> $reject(fn()=> $run($rr,['10'=>'1','21'=>'0']),422),
    'RR-11 unsupported format and mode' => function() use($reject,$run,$rr){foreach([['stage_format'=>'HEATS'],['stage_format'=>'DOUBLE_ELIMINATION'],['purpose'=>'FINAL_CLASSIFICATION'],['scoring_mode'=>'SET']] as $bad){$reject(fn()=> $run(array_replace($rr,$bad),['10'=>'1','20'=>'0']),409);}},
    'RR-12 invalid rule flag' => fn()=> $reject(fn()=> $run(array_replace($rr,['allow_draw'=>'true']),['10'=>'1','20'=>'0']),409),
    'KO-01 first team wins' => fn()=> $eq($out($ko,['10'=>'4','20'=>'1']),['WIN','LOSS']),
    'KO-02 second team wins' => fn()=> $eq($out($ko,['10'=>'1','20'=>'4']),['LOSS','WIN']),
    'KO-03 lower is better' => fn()=> $eq($out(array_replace($ko,['lower_is_better'=>true]),['10'=>'1','20'=>'4']),['WIN','LOSS']),
    'KO-04 exact decimal comparison' => fn()=> $eq($out($ko,['10'=>'999999999999.999999','20'=>'999999999999.999998']),['WIN','LOSS']),
    'KO-05 equal score rejected' => fn()=> $reject(fn()=> $run($ko,['10'=>'2','20'=>'2.000000']),422),
    'KO-06 allow_draw rule rejected' => function() use($reject,$run,$ko){foreach([1,'1',true] as $flag){$reject(fn()=> $run(array_replace($ko,['allow_draw'=>$flag]),['10'=>'4','20'=>'1']),409);}},
    'KO-07 grouped knockout rejected' => fn()=> $reject(fn()=> $run(array_replace($ko,['group_id'=>'7']),['10'=>'4','20'=>'1']),409),
    'KO-08 missing group context rejected' => function() use($reject,$run,$ko){unset($ko['group_id']);$reject(fn()=> $run($ko,['10'=>'4','20'=>'1']),409);},
    'KO-09 missing participant rejected' => fn()=> $reject(fn()=> $run($ko,['10'=>'4','20'=>'1'],[$p[0]]),409),
    'KO-10 duplicate team rejected' => fn()=> $reject(fn()=> $run($ko,['10'=>'4','20'=>'1'],[$p[0],array_replace($p[1],['team_id'=>'1'])]),409),
    'KO-11 duplicate slot rejected' => fn()=> $reject(fn()=> $run($ko,['10'=>'4','20'=>'1'],[$p[0],array_replace($p[1],['slot_no'=>1])]),409),
    'KO-12 wrong score participant rejected' => fn()=> $reject(fn()=> $run($ko,['10'=>'4','21'=>'1']),422),
];
$passed=0;
foreach($tests as $name=>$test){try{$test();++$passed;echo "PASS $name\n";}catch(Throwable $e){echo "FAIL $name: ".$e->getMessage()."\n";}}
echo "\nKnockout Score Calculator Regression: $passed/".count($tests)."\n";
exit($passed===count($tests)?0:1);
