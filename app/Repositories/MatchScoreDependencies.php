<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\Scoring\ScoreCalculator;
use DomainException;
use PDO;

final class MatchScoreDependencies
{
    public function __construct(private PDO $pdo) {}

    public function blocked(array $scope, array $match, array $participants, bool $lock = false): bool
    {
        $locking = $lock ? ' FOR UPDATE' : '';
        if ($match['stage_format'] !== 'KNOCKOUT') {
            $statement = $this->pdo->prepare(
                'SELECT 1 FROM match_dependencies WHERE tournament_id = ? AND tournament_sport_id = ?
                 AND (source_match_id = ? OR target_match_id = ?) LIMIT 1' . $locking
            );
            $statement->execute([...$scope, $scope[2]]);
            return $statement->fetchColumn() !== false;
        }

        $statement = $this->pdo->prepare(
            'SELECT d.source_match_id, d.target_slot, d.source_outcome, d.source_placement,
                    m.stage_id, m.group_id, m.round_no, m.purpose, m.status AS match_status,
                    cs.format AS stage_format, sr.scoring_mode, sr.allow_draw, sr.lower_is_better, r.result_id
             FROM match_dependencies d
             JOIN matches m ON m.tournament_id = d.tournament_id AND m.tournament_sport_id = d.tournament_sport_id
                  AND m.match_id = d.source_match_id
             JOIN competition_stages cs ON cs.stage_id = m.stage_id
             JOIN sport_rules sr ON sr.rule_id = m.rule_id
             LEFT JOIN match_results r ON r.tournament_id = d.tournament_id AND r.tournament_sport_id = d.tournament_sport_id
                  AND r.match_id = m.match_id AND r.status = \'APPROVED\'
             WHERE d.tournament_id = ? AND d.tournament_sport_id = ? AND d.target_match_id = ?
             ORDER BY d.source_match_id, d.target_slot' . $locking
        );
        $statement->execute($scope);
        $incoming = $statement->fetchAll(PDO::FETCH_ASSOC);
        $entries = array_column($participants, 'entry_id', 'slot_no');

        $sourceLines = $this->pdo->prepare(
            'SELECT p.participant_id, p.slot_no, p.entry_id, e.team_id, l.score_value, l.outcome, l.placement
             FROM match_participants p
             JOIN team_sport_entries e ON e.entry_id = p.entry_id
             LEFT JOIN result_lines l ON l.participant_id = p.participant_id AND l.result_id = ?
             WHERE p.tournament_id = ? AND p.tournament_sport_id = ? AND p.match_id = ?
             ORDER BY p.slot_no' . $locking
        );

        $sources = [];
        foreach ($incoming as $source) {
            $slot = (int) $source['target_slot'];
            $sourceId = (string) $source['source_match_id'];
            if (!in_array($slot, [1, 2], true) || !isset($entries[$slot]) || isset($sources[$sourceId])
                || $source['source_placement'] !== null || !in_array($source['source_outcome'], ['WINNER', 'LOSER'], true)
                || (string) $source['stage_id'] !== (string) $match['stage_id']
                || (int) $source['round_no'] >= (int) $match['round_no']
                || $source['match_status'] !== 'FINISHED' || $source['stage_format'] !== 'KNOCKOUT'
                || $source['result_id'] === null) {
                return true;
            }
            $sources[$sourceId] = true;
            $sourceLines->execute([$source['result_id'], $scope[0], $scope[1], $sourceId]);
            $lines = $sourceLines->fetchAll(PDO::FETCH_ASSOC);
            try {
                $calculated = (new ScoreCalculator())->calculate(
                    $source, $lines, array_column($lines, 'score_value', 'participant_id')
                );
            } catch (DomainException) {
                return true;
            }
            $stored = array_column($lines, null, 'participant_id');
            $required = $source['source_outcome'] === 'WINNER' ? 'WIN' : 'LOSS';
            foreach ($calculated as $line) {
                $actual = $stored[$line['participant_id']];
                if ($actual['placement'] !== null || $actual['outcome'] !== $line['outcome']
                    || ($line['outcome'] === $required && (string) $actual['entry_id'] !== (string) $entries[$slot])) {
                    return true;
                }
            }
        }
        return false;
    }
}
