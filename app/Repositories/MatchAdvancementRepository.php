<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\Scoring\MatchAdvancementPlanner;
use DomainException;
use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

/**
 * SCORE / KNOCKOUT advancement, within the caller's approval transaction.
 * Only trusted backend callers; no direct HTTP endpoint.
 * Never commits. Any failure rolls back the ENTIRE approval transaction.
 */
final class MatchAdvancementRepository
{
    public function __construct(
        private PDO $pdo,
        private MatchAdvancementPlanner $planner
    ) {}

    /** Invoke AFTER APPROVED + FINISHED, BEFORE the caller commits. */
    public function applyWithinApproval(
        string $tid,
        string $sid,
        string $mid,
        string $rid,
        string $uid
    ): array {
        if (!$this->pdo->inTransaction()) {
            throw new DomainException('Advancement requires an approval transaction', 409);
        }

        try {
            foreach ([$tid, $sid, $mid, $rid, $uid] as $id) {
                $this->assertId($id);
            }

            // Reuse the lock order of the review repository: tournament -> actor -> sport.
            $staffId = $this->guard($tid, $sid, $uid);
            $scope = [$tid, $sid, $mid];
            $source = $this->readMatch($scope);

            $result = $this->query(
                "SELECT result_id, status AS result_status, approved_at
                 FROM match_results
                 WHERE tournament_id = ? AND tournament_sport_id = ?
                   AND match_id = ? AND result_id = ? FOR UPDATE",
                [...$scope, $rid]
            )->fetch(PDO::FETCH_ASSOC);

            if ($result === false || $result['result_status'] !== 'APPROVED'
                || $result['approved_at'] === null || $source['match_status'] !== 'FINISHED') {
                throw new DomainException('Source result is not approved and finished', 409);
            }
            $source += $result;

            // Only the active admin who approved this exact revision may apply it.
            if ($this->query(
                "SELECT review_id FROM result_reviews
                 WHERE tournament_id = ? AND tournament_sport_id = ?
                   AND match_id = ? AND result_id = ?
                   AND reviewer_staff_id = ? AND decision = 'APPROVE'
                 LIMIT 1 FOR UPDATE",
                [...$scope, $rid, $staffId]
            )->fetchColumn() === false) {
                throw new DomainException('Approval review does not match the actor', 403);
            }

            $participants = $this->readParticipants($scope);
            $lines = $this->query(
                "SELECT tournament_id, tournament_sport_id, match_id, result_id,
                        participant_id, score_value, outcome, placement
                 FROM result_lines
                 WHERE tournament_id = ? AND tournament_sport_id = ?
                   AND match_id = ? AND result_id = ?
                 ORDER BY participant_id FOR UPDATE",
                [...$scope, $rid]
            )->fetchAll(PDO::FETCH_ASSOC);

            // Lock all outgoing dependencies and target match metadata.
            $dependencies = $this->query(
                "SELECT d.*, m.stage_id AS target_stage_id,
                        m.round_no AS target_round_no, m.group_id AS target_group_id
                 FROM match_dependencies d
                 JOIN matches m ON m.tournament_id = d.tournament_id
                   AND m.tournament_sport_id = d.tournament_sport_id
                   AND m.match_id = d.target_match_id
                 WHERE d.tournament_id = ? AND d.tournament_sport_id = ?
                   AND d.source_match_id = ?
                 ORDER BY d.target_match_id, d.target_slot FOR UPDATE",
                $scope
            )->fetchAll(PDO::FETCH_ASSOC);

            $plan = $this->planner->plan($source, $participants, $lines, $dependencies);
            $this->assertScoreOutcome($source, $lines);

            $sourceTeams = [];
            foreach ($participants as $p) {
                $this->assertEligible($p);
                $sourceTeams[(string) $p['entry_id']] = (string) $p['team_id'];
            }

            // Preflight EVERY destination before writing any participant.
            $pending = [];
            $unchanged = [];
            foreach ($plan as $item) {
                $eid = (string) $item['entry_id'];
                $targetScope = [$tid, $sid, (string) $item['target_match_id']];
                $target = $this->readMatch($targetScope);
                if ((string) $target['stage_id'] !== (string) $source['stage_id']
                    || (int) $target['round_no'] <= (int) $source['round_no']
                    || $target['group_id'] !== null
                    || $target['match_status'] === 'CANCELLED') {
                    throw new DomainException('Invalid target match scope or status', 409);
                }

                $slot = (int) $item['target_slot'];
                $existing = $this->readParticipants($targetScope);
                $same = null;
                $seenSlots = [];
                $seenTeams = [];
                foreach ($existing as $p) {
                    $pSlot = (int) $p['slot_no'];
                    $pTeam = (string) $p['team_id'];
                    if (!in_array($pSlot, [1, 2], true) || isset($seenSlots[$pSlot])
                        || isset($seenTeams[$pTeam])) {
                        throw new DomainException('Invalid target participants', 409);
                    }
                    $seenSlots[$pSlot] = $seenTeams[$pTeam] = true;
                    if ($pSlot === $slot) {
                        if ((string) $p['entry_id'] !== $eid) {
                            throw new DomainException('Target slot already contains another entry', 409);
                        }
                        $same = $p;
                    } elseif ((string) $p['entry_id'] === $eid || $pTeam === $sourceTeams[$eid]) {
                        throw new DomainException('Duplicate team in target match', 409);
                    }
                }

                // Idempotent replay: no UPDATE, INSERT or duplicate audit for an exact slot match.
                // This is safe even when the target already has result history.
                if ($same !== null) {
                    $unchanged[] = $item + ['participant_id' => (string) $same['participant_id']];
                    continue;
                }

                // A missing slot may be populated only before the match starts.
                if (!in_array($target['match_status'], ['DRAFT', 'SCHEDULED'], true)) {
                    throw new DomainException('Target match is not open for participant insertion', 409);
                }
                if ($this->query(
                    "SELECT result_id FROM match_results
                     WHERE tournament_id = ? AND tournament_sport_id = ? AND match_id = ?
                     LIMIT 1 FOR UPDATE",
                    $targetScope
                )->fetchColumn() !== false) {
                    throw new DomainException('Target participant list is frozen by result history', 409);
                }
                if ($target['starts_at'] !== null && $target['ends_at'] !== null
                    && $this->query(
                        "SELECT 1 FROM matches m
                         JOIN match_participants p ON p.tournament_id = m.tournament_id AND p.match_id = m.match_id
                         JOIN team_sport_entries e ON e.entry_id = p.entry_id
                         WHERE m.tournament_id = ? AND m.match_id <> ? AND e.team_id = ?
                           AND m.status IN ('SCHEDULED', 'LIVE', 'FINISHED')
                           AND m.starts_at < ? AND m.ends_at > ? LIMIT 1 FOR UPDATE",
                        [$tid, $targetScope[2], $sourceTeams[$eid], $target['ends_at'], $target['starts_at']]
                    )->fetchColumn() !== false) {
                    throw new DomainException('ทีมที่ผ่านเข้ารอบมีตารางแข่งทับกับแมตช์ปลายทาง', 409);
                }
                foreach ($existing as $p) {
                    $this->assertEligible($p);
                }

                // Entry must already belong to this stage; never create stage membership here.
                if ($this->query(
                    "SELECT entry_id FROM stage_entries
                     WHERE tournament_id = ? AND tournament_sport_id = ?
                       AND stage_id = ? AND entry_id = ? FOR UPDATE",
                    [$tid, $sid, (string) $target['stage_id'], $eid]
                )->fetchColumn() === false) {
                    throw new DomainException('Advancing entry is not in target stage', 409);
                }
                $pending[] = $item;
            }

            $inserted = [];
            foreach ($pending as $item) {
                $inserted[] = $this->insertParticipant($item, $uid);
            }

            return [
                'source_match_id' => $mid,
                'source_result_id' => $rid,
                'inserted' => $inserted,
                'unchanged' => $unchanged,
                'inserted_count' => count($inserted),
                'unchanged_count' => count($unchanged),
            ];
        } catch (Throwable $e) {
            // Deliberately fail closed: approval, match status, advancement and audit roll back together.
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function guard(string $tid, string $sid, string $uid): string
    {
        $status = $this->query(
            'SELECT status FROM tournaments WHERE tournament_id = ? FOR UPDATE', [$tid]
        )->fetchColumn();
        if ($status === false) {
            throw new DomainException('Tournament not found', 404);
        }
        $staff = $this->query(
            "SELECT s.staff_id FROM tournament_staff s
             JOIN users u ON u.user_id = s.user_id AND u.scope = s.scope
             JOIN role_permissions p ON p.role_code = s.role_code AND p.scope = s.scope
             WHERE s.tournament_id = ? AND s.user_id = ? AND s.scope = 'TOURNAMENT'
               AND s.status = 'ACTIVE' AND u.status = 'ACTIVE'
               AND s.role_code = 'OPERATION_ADMIN'
               AND p.permission_code = 'tournament.results.review'
             LIMIT 1 FOR UPDATE", [$tid, $uid]
        )->fetchColumn();
        if ($staff === false) {
            throw new DomainException('Result review permission required', 403);
        }
        $sport = $this->query(
            'SELECT is_active, competition_status FROM tournament_sports
             WHERE tournament_id = ? AND tournament_sport_id = ? FOR UPDATE', [$tid, $sid]
        )->fetch(PDO::FETCH_ASSOC);
        if ($sport === false) {
            throw new DomainException('Tournament sport not found', 404);
        }
        if ($status !== 'ONGOING' || (int) $sport['is_active'] !== 1
            || $sport['competition_status'] !== 'ONGOING') {
            throw new DomainException('Tournament and sport must be ongoing', 409);
        }
        return (string) $staff;
    }

    private function readMatch(array $scope): array
    {
        $row = $this->query(
            "SELECT m.tournament_id, m.tournament_sport_id, m.match_id, m.stage_id,
                    m.group_id, m.round_no, m.purpose, m.status AS match_status,
                    m.starts_at, m.ends_at,
                    cs.format AS stage_format, sr.scoring_mode,
                    sr.lower_is_better, sr.allow_draw
             FROM matches m
             JOIN competition_stages cs ON cs.tournament_id = m.tournament_id
               AND cs.tournament_sport_id = m.tournament_sport_id AND cs.stage_id = m.stage_id
             JOIN sport_rules sr ON sr.tournament_id = m.tournament_id
               AND sr.tournament_sport_id = m.tournament_sport_id AND sr.rule_id = m.rule_id
             WHERE m.tournament_id = ? AND m.tournament_sport_id = ? AND m.match_id = ?
             FOR UPDATE", $scope
        )->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new DomainException('Match not found in scope', 404);
        }
        if ($row['stage_format'] !== 'KNOCKOUT' || $row['purpose'] !== 'COMPETITION'
            || $row['scoring_mode'] !== 'SCORE' || $row['group_id'] !== null
            || !in_array($row['allow_draw'], [0, '0', false], true)
            || !in_array($row['lower_is_better'], [0, '0', false, 1, '1', true], true)) {
            throw new DomainException('Only ungrouped SCORE knockout without draws is supported', 409);
        }
        return $row;
    }

    private function readParticipants(array $scope): array
    {
        return $this->query(
            "SELECT p.tournament_id, p.tournament_sport_id, p.stage_id, p.match_id,
                    p.participant_id, p.entry_id, p.slot_no, e.team_id,
                    e.status AS entry_status, t.is_active AS team_is_active
             FROM match_participants p
             JOIN team_sport_entries e ON e.tournament_id = p.tournament_id
               AND e.tournament_sport_id = p.tournament_sport_id AND e.entry_id = p.entry_id
             JOIN teams t ON t.tournament_id = e.tournament_id AND t.team_id = e.team_id
             WHERE p.tournament_id = ? AND p.tournament_sport_id = ? AND p.match_id = ?
             ORDER BY p.slot_no FOR UPDATE", $scope
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    private function assertEligible(array $p): void
    {
        if ($p['entry_status'] !== 'CONFIRMED' || (int) $p['team_is_active'] !== 1) {
            throw new DomainException('Participant is not confirmed or active', 409);
        }
    }

    // Planner validates line shape and WIN/LOSS; independently verify the score direction.
    private function assertScoreOutcome(array $source, array $lines): void
    {
        $normalized = [];
        foreach ($lines as $line) {
            $parts = explode('.', $line['score_value'], 2);
            $normalized[$line['outcome']] = str_pad($parts[0], 12, '0', STR_PAD_LEFT)
                . str_pad($parts[1] ?? '', 6, '0');
        }
        $cmp = strcmp($normalized['WIN'], $normalized['LOSS']);
        $lower = in_array($source['lower_is_better'], [1, '1', true], true);
        if ($cmp === 0 || ($lower ? $cmp > 0 : $cmp < 0)) {
            throw new DomainException('Approved outcome does not match the SCORE rule', 409);
        }
    }

    private function insertParticipant(array $item, string $uid): array
    {
        $scope = [$item['tournament_id'], $item['tournament_sport_id'], $item['target_match_id']];
        $statement = $this->query(
            'INSERT INTO match_participants
             (tournament_id, tournament_sport_id, stage_id, match_id, entry_id, slot_no)
             VALUES (?, ?, ?, ?, ?, ?)',
            [$scope[0], $scope[1], $item['stage_id'], $scope[2], $item['entry_id'], $item['target_slot']]
        );
        if ($statement->rowCount() !== 1) {
            throw new RuntimeException('Unable to insert advanced participant');
        }
        $pid = (string) $this->pdo->lastInsertId();
        $this->assertId($pid);

        // Invalidate stale target match forms without changing schedule or status.
        if ($this->query(
            "UPDATE matches SET updated_at = GREATEST(UTC_TIMESTAMP(6), TIMESTAMPADD(MICROSECOND, 1, updated_at))
             WHERE tournament_id = ? AND tournament_sport_id = ? AND match_id = ?
               AND status IN ('DRAFT', 'SCHEDULED')", $scope
        )->rowCount() !== 1) {
            throw new DomainException('Target match version update failed', 409);
        }

        $after = $item + ['participant_id' => $pid];
        if ($this->query(
            "INSERT INTO audit_logs
             (actor_user_id, tournament_id, action_code, entity_table, entity_key, before_json, after_json)
             VALUES (?, ?, 'tournament.match.participant.advanced', 'match_participants', ?, NULL, ?)",
            [$uid, $scope[0], $pid, json_encode($after, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]
        )->rowCount() !== 1) {
            throw new RuntimeException('Unable to write advancement audit');
        }
        return $after;
    }

    private function assertId(string $id): void
    {
        if (preg_match('/\A[1-9][0-9]{0,19}\z/', $id) !== 1
            || (strlen($id) === 20 && strcmp($id, '18446744073709551615') > 0)) {
            throw new DomainException('Invalid identifier', 422);
        }
    }

    private function query(string $sql, array $params = []): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        return $statement;
    }
}
