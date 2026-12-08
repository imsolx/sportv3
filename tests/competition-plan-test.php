<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/Services/CompetitionPlan.php';

use App\Services\CompetitionPlan;

function check(bool $ok, string $label): void
{
    if (!$ok) {
        throw new RuntimeException('FAIL ' . $label);
    }
    echo "PASS $label\n";
}

foreach ([2, 3, 4, 5, 6, 8, 10, 16, 17, 32] as $count) {
    $ids = array_map('strval', range(1, $count));
    $plan = CompetitionPlan::build('KNOCKOUT', $ids, ['seeds' => ['1', '2']]);
    $capacity = count($plan['bracket_slots']);
    $valid = count($plan['fixtures']) === $count - 1 && count($plan['byes']) === $capacity - $count;
    $valid = $valid && array_search('1', $plan['bracket_slots'], true) < $capacity / 2
        && array_search('2', $plan['bracket_slots'], true) >= $capacity / 2;
    $direct = [];
    foreach ($plan['fixtures'] as $index => $fixture) {
        foreach ($fixture['slots'] as $slot) {
            if (isset($slot['source'])) {
                $valid = $valid && $slot['source'] < $index && $plan['fixtures'][$slot['source']]['round'] < $fixture['round'];
            } else {
                $direct[] = $slot['entry'];
            }
        }
    }
    check($valid && count(array_unique($direct)) === $count, "Knockout $count teams, seeds, BYEs and dependencies");
}

$third = CompetitionPlan::build('KNOCKOUT', ['1', '2', '3', '4', '5', '6'], ['third' => true]);
$bronze = $third['fixtures'][count($third['fixtures']) - 1];
check(count($third['fixtures']) === 6 && array_column($bronze['slots'], 'outcome') === ['LOSER', 'LOSER'], 'Third-place match from semifinal losers');
$manual = CompetitionPlan::build('KNOCKOUT', ['1', '2', '3'], ['slots' => ['3', null, '2', '1']]);
check($manual['byes'] === [['entry' => '3']] && $manual['fixtures'][0]['slots'][0]['entry'] === '2', 'Manual knockout slots');
$heat = CompetitionPlan::build('HEATS', ['1', '2', '3', '4'], ['limit' => 4, 'heats' => [['3', null, '1', '2'], [null, '4', null, null]]]);
check($heat['fixtures'][0]['slots'][2] === ['entry' => '1', 'lane' => '3'] && count($heat['fixtures']) === 2, 'Heats preserve lane gaps and allow multiple participants');

foreach ([
    ['KNOCKOUT', ['1', '2', '3'], ['slots' => ['1', '1', '2', null]], 'Duplicate knockout entry'],
    ['KNOCKOUT', ['1', '2', '3'], ['seeds' => ['1', '1']], 'Duplicate seed'],
    ['HEATS', ['1', '2'], ['limit' => 2, 'heats' => [['1', '1']]], 'Duplicate heat entry'],
    ['HEATS', ['1', '2'], ['limit' => 2, 'heats' => [['1', null]]], 'Unassigned heat entry'],
] as [$format, $ids, $options, $label]) {
    $rejected = false;
    try {
        CompetitionPlan::build($format, $ids, $options);
    } catch (DomainException $e) {
        $rejected = $e->getCode() === 422;
    }
    check($rejected, $label);
}
