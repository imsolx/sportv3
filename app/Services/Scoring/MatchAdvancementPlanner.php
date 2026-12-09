<?php

declare(strict_types=1);

namespace App\Services\Scoring;

use DomainException;

/**
 * Knockout advancement plan from an approved, finished source match.
 * Pure calculation: no SQL, no authorization, no writes.
 * Call only with trusted, locked repository data.
 */
final class MatchAdvancementPlanner
{
    public function plan(array $source, array $participants, array $lines, array $dependencies): array
    {
        if (($source['stage_format'] ?? null) !== 'KNOCKOUT'
            || ($source['purpose'] ?? null) !== 'COMPETITION'
            || ($source['scoring_mode'] ?? null) !== 'SCORE'
            || !array_key_exists('group_id', $source)
            || $source['group_id'] !== null) {
            throw new DomainException('Unsupported knockout context', 409);
        }
        if (($source['result_status'] ?? null) !== 'APPROVED'
            || ($source['match_status'] ?? null) !== 'FINISHED') {
            throw new DomainException('Source result must be approved and finished', 409);
        }

        $tid = $this->id($source['tournament_id'] ?? null);
        $sid = $this->id($source['tournament_sport_id'] ?? null);
        $stage = $this->id($source['stage_id'] ?? null);
        $mid = $this->id($source['match_id'] ?? null);
        $rid = $this->id($source['result_id'] ?? null);
        $round = $this->round($source['round_no'] ?? null);

        if (count($participants) !== 2 || count($lines) !== 2) {
            throw new DomainException('Exactly two participants and result lines are required', 409);
        }

        // Map participant IDs to entry IDs; reject duplicate teams and slots.
        $byParticipant = [];
        $entries = [];
        $teams = [];
        $slots = [];
        foreach ($participants as $p) {
            $this->assertMatchScope($p, $tid, $sid, $mid);
            $pid = $this->id($p['participant_id'] ?? null);
            $eid = $this->id($p['entry_id'] ?? null);
            $team = $this->id($p['team_id'] ?? null);
            $slot = $this->slot($p['slot_no'] ?? null);
            if ($this->id($p['stage_id'] ?? null) !== $stage
                || isset($byParticipant[$pid]) || isset($entries[$eid])
                || isset($teams[$team]) || isset($slots[$slot])) {
                throw new DomainException('Invalid or duplicate participant', 409);
            }
            $byParticipant[$pid] = $eid;
            $entries[$eid] = $teams[$team] = $slots[$slot] = true;
        }

        // Use approved outcomes, not scores supplied by the browser.
        $outcomes = [];
        $seenLines = [];
        foreach ($lines as $line) {
            $this->assertMatchScope($line, $tid, $sid, $mid);
            $pid = $this->id($line['participant_id'] ?? null);
            $outcome = $line['outcome'] ?? null;
            $score = $line['score_value'] ?? null;
            if ($this->id($line['result_id'] ?? null) !== $rid
                || !isset($byParticipant[$pid]) || isset($seenLines[$pid])
                || !in_array($outcome, ['WIN', 'LOSS'], true)
                || isset($outcomes[$outcome])
                || !is_string($score)
                || preg_match('/\A[0-9]{1,12}(?:\.[0-9]{1,6})?\z/', $score) !== 1
                || ($line['placement'] ?? null) !== null) {
                throw new DomainException('Invalid approved knockout result line', 409);
            }
            $seenLines[$pid] = true;
            $outcomes[$outcome] = $byParticipant[$pid];
        }

        // Single elimination: at most one destination per outcome.
        // Destination metadata must be joined from matches by the repository.
        $plan = [];
        $usedOutcomes = [];
        $usedTargets = [];
        foreach ($dependencies as $d) {
            $target = $this->id($d['target_match_id'] ?? null);
            $slot = $this->slot($d['target_slot'] ?? null);
            $outcome = $d['source_outcome'] ?? null;
            if ($this->id($d['tournament_id'] ?? null) !== $tid
                || $this->id($d['tournament_sport_id'] ?? null) !== $sid
                || $this->id($d['source_match_id'] ?? null) !== $mid
                || $target === $mid
                || $this->id($d['target_stage_id'] ?? null) !== $stage
                || $this->round($d['target_round_no'] ?? null) <= $round
                || !array_key_exists('target_group_id', $d)
                || $d['target_group_id'] !== null
                || !in_array($outcome, ['WINNER', 'LOSER'], true)
                || ($d['source_placement'] ?? null) !== null
                || isset($usedOutcomes[$outcome]) || isset($usedTargets[$target])) {
                throw new DomainException('Invalid knockout dependency', 409);
            }
            $usedOutcomes[$outcome] = $usedTargets[$target] = true;
            $plan[] = [
                'tournament_id' => $tid,
                'tournament_sport_id' => $sid,
                'stage_id' => $stage,
                'source_match_id' => $mid,
                'source_result_id' => $rid,
                'source_outcome' => $outcome,
                'target_match_id' => $target,
                'target_slot' => $slot,
                'entry_id' => $outcomes[$outcome === 'WINNER' ? 'WIN' : 'LOSS'],
            ];
        }

        return $plan;
    }

    private function assertMatchScope(array $row, string $tid, string $sid, string $mid): void
    {
        if ($this->id($row['tournament_id'] ?? null) !== $tid
            || $this->id($row['tournament_sport_id'] ?? null) !== $sid
            || $this->id($row['match_id'] ?? null) !== $mid) {
            throw new DomainException('Match scope mismatch', 409);
        }
    }

    private function slot(mixed $value): int
    {
        if (!in_array($value, [1, 2, '1', '2'], true)) {
            throw new DomainException('Invalid knockout slot', 409);
        }
        return (int) $value;
    }

    private function round(mixed $value): int
    {
        $id = $this->id($value);
        if (strlen($id) > 10 || (strlen($id) === 10 && strcmp($id, '4294967295') > 0)) {
            throw new DomainException('Invalid round number', 409);
        }
        return (int) $id;
    }

    private function id(mixed $value): string
    {
        $id = is_string($value) || is_int($value) ? (string) $value : '';
        if (preg_match('/\A[1-9][0-9]{0,19}\z/', $id) !== 1
            || (strlen($id) === 20 && strcmp($id, '18446744073709551615') > 0)) {
            throw new DomainException('Invalid identifier', 409);
        }
        return $id;
    }
}
