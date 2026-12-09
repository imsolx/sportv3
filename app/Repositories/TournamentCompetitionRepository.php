<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\CompetitionPlan;
use PDO;
use DomainException;
use PDOException;
use Throwable;

/**
 * จัดการรอบการแข่งขันและสร้างคู่แข่งขัน
 * ตรวจสอบสิทธิ์และบันทึกข้อมูลภายใน Transaction
 */
final class TournamentCompetitionRepository
{
    use CompetitionMatchOperations;

    public function __construct(private PDO $pdo) {}

    private function query(
        string $sql,
        array $params = []
    ): \PDOStatement {

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt;
    }

    private function transaction(callable $operation, bool $rollback = false): mixed
    {
        $this->pdo->beginTransaction();

        try {
            $result = $operation();
            if ($rollback) {
                $this->pdo->rollBack();
            } else {
                $this->pdo->commit();
            }

            return $result;
        } catch (Throwable $e) {

            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    // ตรวจสอบสิทธิ์ระดับโครงการ

    private function guard(string $tid, string $uid): array
    {
        $status = $this->query(
            "SELECT status FROM tournaments
             WHERE tournament_id = ?
             FOR UPDATE",
            [$tid]
        )->fetchColumn();

        if ($status === false) {
            throw new DomainException('ไม่พบโครงการ', 404);
        }

        $actor = $this->query(
            "SELECT s.staff_id, s.role_code
             FROM tournament_staff s
             JOIN users u
               ON u.user_id = s.user_id
               AND u.scope = s.scope
             JOIN role_permissions p
               ON p.role_code = s.role_code
               AND p.scope = s.scope
             WHERE s.tournament_id = ?
               AND s.user_id = ?
               AND s.scope = 'TOURNAMENT'
               AND s.status = 'ACTIVE'
               AND u.status = 'ACTIVE'
               AND s.role_code IN (
                   'OPERATION_ADMIN', 'SPORT_MANAGER'
               )
               AND p.permission_code =
                   'tournament.competition.manage'
             LIMIT 1 FOR UPDATE",
            [$tid, $uid]
        )->fetch(PDO::FETCH_ASSOC);

        if (!$actor) {
            throw new DomainException(
                'ไม่มีสิทธิ์จัดการการแข่งขัน',
                403
            );
        }

        return $actor + ['status' => $status];
    }

    // ตรวจสอบขอบเขตกีฬาที่ได้รับมอบหมาย

    private function sport(
        string $tid,
        string $sid,
        array $actor,
        bool $write = false
    ): array {

        $sport = $this->query(
            "SELECT * FROM tournament_sports
             WHERE tournament_id = ?
               AND tournament_sport_id = ?
             FOR UPDATE",
            [$tid, $sid]
        )->fetch(PDO::FETCH_ASSOC);

        if (!$sport) {
            throw new DomainException('ไม่พบรายการกีฬา', 404);
        }

        if ($actor['role_code'] === 'SPORT_MANAGER') {

            $assigned = $this->query(
                "SELECT staff_id
                 FROM sport_staff_assignments
                 WHERE tournament_id = ?
                   AND tournament_sport_id = ?
                   AND staff_id = ?
                   AND duty = 'MANAGER'
                 FOR UPDATE",
                [$tid, $sid, $actor['staff_id']]
            )->fetchColumn();

            if ($assigned === false) {
                throw new DomainException(
                    'คุณไม่ได้รับมอบหมายกีฬานี้',
                    403
                );
            }
        }

        if ($write && (
            $actor['status'] !== 'DRAFT'
            || (int) $sport['is_active'] !== 1
            || $sport['competition_status'] !== 'PREPARING'
        )) {
            throw new DomainException(
                'ไม่สามารถจัดเตรียมการแข่งขันในสถานะปัจจุบัน',
                409
            );
        }

        return $sport;
    }

    // 1. อ่านข้อมูลหน้าจัดการแข่งขัน

    public function read(
        string $tid,
        string $uid,
        ?string $sid
    ): array {

        return $this->transaction(function () use (
            $tid,
            $uid,
            $sid
        ): array {

            $actor = $this->guard($tid, $uid);

            $sql = "SELECT ts.*, s.name_th AS sport_name_th
                    FROM tournament_sports ts
                    JOIN sports s ON s.sport_id = ts.sport_id
                    WHERE ts.tournament_id = ?";

            $params = [$tid];

            if ($actor['role_code'] === 'SPORT_MANAGER') {

                $sql .= " AND EXISTS (
                    SELECT 1 FROM sport_staff_assignments a
                    WHERE a.tournament_id = ts.tournament_id
                      AND a.tournament_sport_id =
                          ts.tournament_sport_id
                      AND a.staff_id = ?
                      AND a.duty = 'MANAGER'
                )";

                $params[] = $actor['staff_id'];
            }

            $sports = $this->query(
                $sql . ' ORDER BY s.name_th, ts.display_name',
                $params
            )->fetchAll();

            $selected = $sid ?? (
                isset($sports[0])
                ? (string) $sports[0]['tournament_sport_id']
                : null
            );

            $sport = $selected === null
                ? null
                : $this->sport($tid, $selected, $actor);

            $entries = [];
            $stages = [];
            $matches = [];
            $rule = null;

            if ($selected !== null) {

                $context = [$tid, $selected];

                $entries = $this->query(
                    "SELECT e.entry_id, e.team_id, e.entry_code,
                            e.display_name, e.seed_no,
                            t.name AS team_name, t.color_hex, t.logo_asset_id,
                            (
                                SELECT COUNT(*)
                                FROM team_sport_entries x
                                WHERE x.tournament_id = e.tournament_id
                                AND x.tournament_sport_id = e.tournament_sport_id
                                AND x.team_id = e.team_id
                            ) AS team_entry_count
                     FROM team_sport_entries e
                     JOIN teams t
                       ON t.tournament_id = e.tournament_id
                       AND t.team_id = e.team_id
                     WHERE e.tournament_id = ?
                       AND e.tournament_sport_id = ?
                       AND e.status = 'CONFIRMED'
                       AND t.is_active = 1
                     ORDER BY e.seed_no IS NULL,
                              e.seed_no, t.name, e.entry_code",
                    $context
                )->fetchAll();

                $stages = $this->query(
                    "SELECT s.*,
                        COALESCE((SELECT MAX(a.audit_id) FROM audit_logs a
                            WHERE a.tournament_id = s.tournament_id AND a.entity_table = 'competition_stages'
                              AND a.entity_key = CAST(s.stage_id AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_unicode_ci
                        ), 0) AS revision,
                        (SELECT COUNT(*) FROM stage_entries e
                         WHERE e.stage_id = s.stage_id
                        ) AS entry_count,
                        (SELECT COUNT(*) FROM matches m
                         WHERE m.stage_id = s.stage_id
                        ) AS match_count,
                        EXISTS (SELECT 1 FROM matches m WHERE m.stage_id = s.stage_id AND (
                            m.status <> 'DRAFT' OR m.purpose <> 'COMPETITION' OR m.venue_id IS NOT NULL
                            OR m.starts_at IS NOT NULL OR m.ends_at IS NOT NULL
                        )) AS has_locked_matches,
                        EXISTS (SELECT 1 FROM matches m JOIN match_results r ON r.match_id = m.match_id
                            WHERE m.stage_id = s.stage_id) AS has_stage_results,
                        EXISTS (SELECT 1 FROM matches m JOIN match_officials o ON o.match_id = m.match_id
                            WHERE m.stage_id = s.stage_id) AS has_stage_officials,
                        EXISTS (SELECT 1 FROM matches m WHERE m.stage_id = s.stage_id AND (
                            EXISTS (SELECT 1 FROM match_dependencies d
                                JOIN matches target ON target.match_id = d.target_match_id
                                WHERE d.source_match_id = m.match_id AND target.stage_id <> s.stage_id)
                            OR EXISTS (SELECT 1 FROM match_dependencies d
                                JOIN matches source ON source.match_id = d.source_match_id
                                WHERE d.target_match_id = m.match_id AND source.stage_id <> s.stage_id)
                        )) AS has_external_dependencies
                     FROM competition_stages s
                     WHERE s.tournament_id = ?
                       AND s.tournament_sport_id = ?
                     ORDER BY s.sort_order, s.stage_id",
                    $context
                )->fetchAll();

                $rule = $this->query(
                    "SELECT rule_id, version_no, scoring_mode
                     FROM sport_rules
                     WHERE tournament_id = ?
                       AND tournament_sport_id = ?
                     ORDER BY version_no DESC LIMIT 1",
                    $context
                )->fetch() ?: null;

                $matches = $this->query(
                    "SELECT m.match_id, m.stage_id, m.group_id,
                            m.round_no, m.match_code,
                            m.status, m.rule_id, m.purpose, m.updated_at,
                            m.venue_id, m.starts_at, m.ends_at, v.name AS venue_name,
                            v.is_active AS venue_active,
                            EXISTS (SELECT 1 FROM match_results r WHERE r.match_id = m.match_id) AS has_results,
                            bracket_result.status AS bracket_result_status,
                            bracket_line.score_value AS bracket_score, bracket_line.outcome AS bracket_outcome,
                            p.slot_no, p.lane_label, e.entry_id, e.entry_code,
                            t.name AS team_name, t.color_hex, t.logo_asset_id,
                            (SELECT COUNT(*) FROM team_sport_entries x
                             WHERE x.tournament_id = e.tournament_id
                               AND x.tournament_sport_id = e.tournament_sport_id
                               AND x.team_id = e.team_id) AS team_entry_count
                     FROM matches m
                     LEFT JOIN venues v ON v.tournament_id = m.tournament_id AND v.venue_id = m.venue_id
                     LEFT JOIN match_participants p
                       ON p.tournament_id = m.tournament_id
                       AND p.tournament_sport_id =
                           m.tournament_sport_id
                       AND p.match_id = m.match_id
                     LEFT JOIN team_sport_entries e
                       ON e.tournament_id = p.tournament_id
                       AND e.tournament_sport_id =
                           p.tournament_sport_id
                       AND e.entry_id = p.entry_id
                     LEFT JOIN teams t
                       ON t.tournament_id = e.tournament_id
                       AND t.team_id = e.team_id
                     LEFT JOIN match_results bracket_result
                       ON bracket_result.tournament_id = m.tournament_id
                       AND bracket_result.tournament_sport_id = m.tournament_sport_id
                       AND bracket_result.match_id = m.match_id
                       AND bracket_result.result_id = (
                           SELECT latest.result_id FROM match_results latest
                           WHERE latest.match_id = m.match_id
                           ORDER BY latest.revision_no DESC LIMIT 1
                       )
                     LEFT JOIN result_lines bracket_line
                       ON bracket_line.tournament_id = m.tournament_id
                       AND bracket_line.tournament_sport_id = m.tournament_sport_id
                       AND bracket_line.match_id = m.match_id
                       AND bracket_line.result_id = bracket_result.result_id
                       AND bracket_line.participant_id = p.participant_id
                     WHERE m.tournament_id = ?
                       AND m.tournament_sport_id = ?
                     ORDER BY m.stage_id, m.group_id,
                            m.round_no, m.match_id, p.slot_no",
                    $context
                )->fetchAll();
            }

            $groups = $selected === null ? [] : $this->query(
                "SELECT
        g.group_id,
        g.stage_id,
        g.name AS group_name,
        e.entry_id,
        e.entry_code,
        t.name AS team_name,
        (SELECT COUNT(*) FROM team_sport_entries x
         WHERE x.tournament_id = e.tournament_id
           AND x.tournament_sport_id = e.tournament_sport_id
           AND x.team_id = e.team_id) AS team_entry_count
     FROM competition_groups g
     LEFT JOIN group_entries ge
       ON ge.tournament_id = g.tournament_id
       AND ge.tournament_sport_id = g.tournament_sport_id
       AND ge.stage_id = g.stage_id
       AND ge.group_id = g.group_id
     LEFT JOIN team_sport_entries e
       ON e.tournament_id = ge.tournament_id
       AND e.tournament_sport_id = ge.tournament_sport_id
       AND e.entry_id = ge.entry_id
     LEFT JOIN teams t
       ON t.tournament_id = e.tournament_id
       AND t.team_id = e.team_id
     WHERE g.tournament_id = ?
       AND g.tournament_sport_id = ?
     ORDER BY g.stage_id, g.name, t.name, e.entry_code",
                [$tid, $selected]
            )->fetchAll(PDO::FETCH_ASSOC);

            return [
                'groups' => $groups,
                'stage_entries' => $selected === null ? [] : $this->query(
                    'SELECT stage_id, entry_id FROM stage_entries
                     WHERE tournament_id = ? AND tournament_sport_id = ? ORDER BY stage_id, entry_id',
                    [$tid, $selected]
                )->fetchAll(),
                'sports' => $sports,
                'selected_sport_id' => $selected,
                'sport' => $sport,
                'entries' => $entries,
                'stages' => $stages,
                'matches' => $matches,
                'rule' => $rule,
                'role_code' => $actor['role_code'],
                'tournament_status' => $actor['status'],
                'can_edit' => $actor['status'] === 'DRAFT'
                    && $sport !== null
                    && (int) $sport['is_active'] === 1
                    && $sport['competition_status'] === 'PREPARING',
            ] + ($selected === null ? [] : $this->matchOperationsData($tid, $selected));
        });
    }

    // 2. สร้างรอบการแข่งขันพร้อมทีมที่เลือก

    public function createStage(
        string $tid,
        string $sid,
        string $uid,
        string $name,
        string $format,

        array $entryIds,
        ?array $plan = null,
        ?string $expectedRuleId = null,
        ?array $manualMatches = null,
        ?array $advancedOptions = null,
        ?array $replaceStage = null
    ): string {

        return $this->transaction(function () use (
            $tid,
            $sid,
            $uid,
            $name,
            $format,
            $entryIds,
            $plan,
            $expectedRuleId,
            $manualMatches,
            $advancedOptions,
            $replaceStage
        ): string {

            $actor = $this->guard($tid, $uid);
            $this->sport($tid, $sid, $actor, true);

            $ruleId = null;
            $advanced = $advancedOptions === null ? null : CompetitionPlan::build($format, $entryIds, $advancedOptions);
            if ($manualMatches !== null) {

                if ($plan === null) {
                    throw new DomainException(
                        'ไม่พบแผนกลุ่มการแข่งขัน',
                        422
                    );
                }

                $this->validateManualMatches(
                    $plan,
                    $manualMatches
                );
            }

            if ($plan !== null) {

                if (
                    $format !== 'ROUND_ROBIN'
                    || count($plan) < 1
                    || count($plan) > 16
                    || count($entryIds) < 2
                    || count($entryIds) > 32
                ) {
                    throw new DomainException(
                        'แผนการแข่งขันไม่ถูกต้อง',
                        422
                    );
                }

                $assigned = [];

                foreach ($plan as $group) {

                    if (
                        !is_array($group)
                        || count($group) < 2
                    ) {
                        throw new DomainException(
                            'แต่ละกลุ่มต้องมีอย่างน้อย 2 ทีม',
                            422
                        );
                    }

                    foreach ($group as $entryId) {

                        if (
                            !is_string($entryId)
                            || !in_array($entryId, $entryIds, true)
                            || isset($assigned[$entryId])
                        ) {
                            throw new DomainException(
                                'พบทีมซ้ำหรือทีมที่ไม่อยู่ในแผน',
                                422
                            );
                        }

                        $assigned[$entryId] = true;
                    }
                }

                if (count($assigned) !== count($entryIds)) {
                    throw new DomainException(
                        'จัดทีมเข้าสู่แผนไม่ครบ',
                        422
                    );
                }

            }

            if ($plan !== null || $advanced !== null) {
                // ใช้กติกาเวอร์ชันเดียวกับที่ผู้ใช้ตรวจสอบก่อนบันทึก
                $currentRuleId = $this->query(
                    "SELECT rule_id
         FROM sport_rules
         WHERE tournament_id = ?
           AND tournament_sport_id = ?
         ORDER BY version_no DESC
         LIMIT 1 FOR UPDATE",
                    [$tid, $sid]
                )->fetchColumn();

                if ($currentRuleId === false) {
                    throw new DomainException(
                        'กรุณากำหนดกติกาการแข่งขันก่อน',
                        409
                    );
                }

                $ruleId = (string) $currentRuleId;

                if ($ruleId !== $expectedRuleId) {
                    throw new DomainException(
                        'กติกาการแข่งขันเปลี่ยนแปลง กรุณาตรวจสอบแผนใหม่',
                        409
                    );
                }
            }

            $old = null;
            if ($replaceStage !== null) {
                [$oldId, $expectedRevision] = $replaceStage;
                $old = $this->lockStage($tid, $sid, $oldId);
                $this->assertStageRevision($tid, $oldId, $expectedRevision);
            }

            $exists = $this->query(
                "SELECT stage_id FROM competition_stages
                 WHERE tournament_id = ?
                   AND tournament_sport_id = ?
                   AND name = ?
                   AND (? IS NULL OR stage_id <> ?)
                 LIMIT 1 FOR UPDATE",
                [$tid, $sid, $name, $old['stage_id'] ?? null, $old['stage_id'] ?? null]
            )->fetchColumn();

            if ($exists !== false) {
                throw new DomainException('ชื่อรอบซ้ำ', 409);
            }


            $seenTeams = [];

            foreach ($entryIds as $entryId) {

                $valid = $this->query(
                    "SELECT e.team_id
         FROM team_sport_entries e
         JOIN teams t
           ON t.tournament_id = e.tournament_id
           AND t.team_id = e.team_id
         WHERE e.tournament_id = ?
           AND e.tournament_sport_id = ?
           AND e.entry_id = ?
           AND e.status = 'CONFIRMED'
           AND t.is_active = 1
         FOR UPDATE",
                    [$tid, $sid, $entryId]
                )->fetchColumn();

                if ($valid === false) {

                    throw new DomainException(
                        'พบทีมที่ยังไม่พร้อมแข่งขัน',
                        409
                    );
                }

                $teamId = (string) $valid;

                if (isset($seenTeams[$teamId])) {

                    throw new DomainException(
                        'พบทีมเดียวกันซ้ำในรอบการแข่งขัน',
                        409
                    );
                }

                $seenTeams[$teamId] = true;
            }


            if ($old !== null) {
                $stageId = (string) $old['stage_id'];
                $removed = $this->deleteDraftStage([$tid, $sid, $stageId], keepStage: true);
                $this->query(
                    'UPDATE competition_stages SET name = ?, format = ?
                     WHERE tournament_id = ? AND tournament_sport_id = ? AND stage_id = ?',
                    [$name, $format, $tid, $sid, $stageId]
                );
            } else {
                $order = (int) $this->query(
                    'SELECT COALESCE(MAX(sort_order), 0) FROM competition_stages
                     WHERE tournament_id = ? AND tournament_sport_id = ?',
                    [$tid, $sid]
                )->fetchColumn() + 1;

                $this->query(
                    'INSERT INTO competition_stages (tournament_id, tournament_sport_id, name, format, sort_order)
                     VALUES (?, ?, ?, ?, ?)',
                    [$tid, $sid, $name, $format, $order]
                );
                $stageId = (string) $this->pdo->lastInsertId();
            }

            foreach ($entryIds as $entryId) {

                $this->query(
                    "INSERT INTO stage_entries (
                        tournament_id, tournament_sport_id,
                        stage_id, entry_id
                     ) VALUES (?, ?, ?, ?)",
                    [$tid, $sid, $stageId, $entryId]
                );
            }

            $this->audit(
                $tid,
                $uid,
                $old === null ? 'tournament.stage.created' : 'tournament.stage.replaced',
                'competition_stages',
                $stageId,
                [
                    'tournament_sport_id' => $sid,
                    'name' => $name,
                    'format' => $format,
                    'entry_ids' => $entryIds,
                ] + ($old === null ? [] : ['previous_stage' => $old, 'removed_rows' => $removed])
            );


            if ($plan !== null) {

                $this->saveRoundRobinPlan(
                    $tid,
                    $sid,
                    $uid,
                    $stageId,
                    $ruleId,
                    $plan,
                    $manualMatches
                );
            }

            if ($advanced !== null) {
                $this->saveAdvancedPlan($tid, $sid, $uid, $stageId, $ruleId, $format, $advanced);
            }

            return $stageId;
        });
    }

    private function saveAdvancedPlan(string $tid, string $sid, string $uid, string $stage, string $rule, string $format, array $plan): void
    {
        $matchIds = [];
        foreach ($plan['fixtures'] as $index => $fixture) {
            $code = ($format === 'HEATS' ? 'HEAT' : 'KO') . "_{$stage}_" . ($fixture['label'] === 'THIRD' ? 'THIRD' : $index + 1);
            $this->query('INSERT INTO matches (tournament_id, tournament_sport_id, stage_id, rule_id, match_code, round_no)
                          VALUES (?, ?, ?, ?, ?, ?)', [$tid, $sid, $stage, $rule, $code, $fixture['round']]);
            $mid = $matchIds[$index] = (string) $this->pdo->lastInsertId();
            foreach ($fixture['slots'] as $slot => $participant) {
                if ($participant === null) {
                    continue;
                }
                if (isset($participant['entry'])) {
                    $this->query('INSERT INTO match_participants (tournament_id, tournament_sport_id, stage_id, match_id, entry_id, slot_no, lane_label)
                                  VALUES (?, ?, ?, ?, ?, ?, ?)', [$tid, $sid, $stage, $mid, $participant['entry'], $slot + 1, $participant['lane'] ?? null]);
                } else {
                    $this->query('INSERT INTO match_dependencies (tournament_id, tournament_sport_id, source_match_id, target_match_id, target_slot, source_outcome)
                                  VALUES (?, ?, ?, ?, ?, ?)', [$tid, $sid, $matchIds[$participant['source']], $mid, $slot + 1, $participant['outcome']]);
                }
            }
            $this->audit($tid, $uid, 'tournament.match.created', 'matches', $mid, ['stage_id' => $stage, 'rule_id' => $rule, 'fixture' => $fixture]);
        }
        $this->audit($tid, $uid, 'tournament.stage.plan.created', 'competition_stages', $stage, [
            'format' => $format, 'rule_id' => $rule, 'match_count' => count($matchIds),
            'seeds' => $plan['seeds'], 'bracket_slots' => $plan['bracket_slots'], 'byes' => $plan['byes'],
        ]);
    }

    // 3. สร้างคู่แข่งขัน Round Robin แบบพบกันหมดหนึ่งครั้ง


    // ==========================================
    // 3.1 ตรวจสอบรอบ Round Robin
    // ==========================================


    /**
     * บันทึกกลุ่มและคู่แข่งขันจากแผนที่ตรวจสอบแล้ว
     * เรียกใช้ภายใน Transaction ของ createStage()
     */


    /**
     * ตรวจสอบคู่แข่งขันแบบพบกันหมดที่จัดด้วยตนเอง
     */
    private function validateManualMatches(
        array $plan,
        array $manualMatches
    ): void {

        if (
            array_values($manualMatches) !== $manualMatches
            || count($plan) !== count($manualMatches)
        ) {
            throw new DomainException(
                'แผนคู่แข่งขันไม่ตรงกับจำนวนกลุ่ม',
                422
            );
        }

        foreach ($plan as $index => $entries) {

            $matches = $manualMatches[$index];

            $n = count($entries);
            $expected = intdiv($n * ($n - 1), 2);

            if (
                !is_array($matches)
                || array_values($matches) !== $matches
                || count($matches) !== $expected
            ) {
                throw new DomainException(
                    'กำหนดคู่แข่งขันไม่ครบ',
                    422
                );
            }

            $seenPairs = [];
            $seenRounds = [];

            foreach ($matches as $match) {

                if (!is_array($match)) {
                    throw new DomainException(
                        'ข้อมูลคู่แข่งขันไม่ถูกต้อง',
                        422
                    );
                }

                $a = $match['a'] ?? null;
                $b = $match['b'] ?? null;
                $round = $match['round'] ?? null;

                if (
                    !is_string($a)
                    || !is_string($b)
                    || $a === $b
                    || !in_array($a, $entries, true)
                    || !in_array($b, $entries, true)
                    || !is_int($round)
                    || $round < 1
                    || $round > $expected
                ) {
                    throw new DomainException(
                        'ทีม คู่แข่งขัน หรือหมายเลขรอบไม่ถูกต้อง',
                        422
                    );
                }

                $pair = [$a, $b];

                sort($pair, SORT_STRING);

                $key = implode(':', $pair);

                // A VS B และ B VS A ถือเป็นคู่เดียวกัน

                if (isset($seenPairs[$key])) {

                    throw new DomainException(
                        'พบคู่แข่งขันซ้ำ',
                        422
                    );
                }

                // หนึ่งทีมลงแข่งได้หนึ่งแมตช์ต่อรอบย่อย

                if (
                    isset($seenRounds[$round][$a])
                    || isset($seenRounds[$round][$b])
                ) {
                    throw new DomainException(
                        'ทีมมีการแข่งขันในรอบนี้แล้ว',
                        422
                    );
                }

                $seenPairs[$key] = true;

                $seenRounds[$round][$a] = true;
                $seenRounds[$round][$b] = true;
            }
        }
    }

    private function saveRoundRobinPlan(
        string $tid,
        string $sid,
        string $uid,
        string $stageId,
        string $ruleId,
        array $plan,
        ?array $manualMatches = null
    ): void {

        $created = 0;
        $savedGroups = [];

        foreach (array_values($plan) as $index => $entries) {

            $groupId = null;
            $groupName = null;

            // สร้างกลุ่มเมื่อมีมากกว่าหนึ่งกลุ่ม
            if (count($plan) > 1) {

                $groupName = 'กลุ่ม ' . chr(65 + $index);

                $this->query(
                    "INSERT INTO competition_groups (
                        tournament_id,
                        tournament_sport_id,
                        stage_id,
                        name
                     ) VALUES (?, ?, ?, ?)",
                    [$tid, $sid, $stageId, $groupName]
                );

                $groupId = (string) $this->pdo->lastInsertId();

                foreach ($entries as $entryId) {

                    $this->query(
                        "INSERT INTO group_entries (
                            tournament_id,
                            tournament_sport_id,
                            stage_id,
                            group_id,
                            entry_id
                         ) VALUES (?, ?, ?, ?, ?)",
                        [
                            $tid,
                            $sid,
                            $stageId,
                            $groupId,
                            $entryId,
                        ]
                    );
                }
            }

            // ใช้ Circle Method เดิม
            $created += $this->createRoundRobinMatches(
                $tid,
                $sid,
                $uid,
                $stageId,
                $ruleId,
                $groupId,
                $entries,
                $manualMatches[$index] ?? null
            );

            $savedGroups[] = [
                'group_id' => $groupId,
                'name' => $groupName,
                'entry_ids' => $entries,
            ];
        }

        $this->audit(
            $tid,
            $uid,
            'tournament.stage.plan.created',

            'competition_stages',
            $stageId,
            [
                'rule_id' => $ruleId,
                'pairing_method' => $manualMatches === null
                    ? 'AUTO'
                    : 'MANUAL',
                'groups' => $savedGroups,
                'match_count' => $created,
            ]
        );
    }



    public function manageStage(
        string $tid,
        string $sid,
        string $uid,
        string $stageId,
        string $expectedName,
        ?string $newName,
        ?string $expectedRevision = null
    ): void {
        try {
            $this->transaction(function () use ($tid, $sid, $uid, $stageId, $expectedName, $newName, $expectedRevision): void {
                $actor = $this->guard($tid, $uid);
                $this->sport($tid, $sid, $actor, true);
                $stage = $this->lockStage($tid, $sid, $stageId);
                if (hash('sha256', $stage['name']) !== $expectedName) {
                    throw new DomainException('ชื่อรอบเปลี่ยนแปลงแล้ว กรุณาโหลดหน้าใหม่', 409);
                }

                $context = [$tid, $sid, $stageId];
                if ($newName === null) {
                    if ($expectedRevision !== null) {
                        $this->assertStageRevision($tid, $stageId, $expectedRevision);
                    }
                    $removed = $this->deleteDraftStage($context);
                    $this->audit($tid, $uid, 'tournament.stage.deleted', 'competition_stages', $stageId, [
                        'deleted' => true,
                        'stage' => $stage,
                        'removed_rows' => $removed,
                    ]);
                    return;
                }

                if ($newName === $stage['name']) {
                    return;
                }
                $exists = $this->query(
                    'SELECT stage_id FROM competition_stages
                     WHERE tournament_id = ? AND tournament_sport_id = ?
                       AND stage_id <> ? AND name = ? LIMIT 1 FOR UPDATE',
                    [...$context, $newName]
                )->fetchColumn();
                if ($exists !== false) {
                    throw new DomainException('ชื่อรอบซ้ำ', 409);
                }
                $this->query(
                    'UPDATE competition_stages SET name = ?
                     WHERE tournament_id = ? AND tournament_sport_id = ? AND stage_id = ?',
                    [$newName, ...$context]
                );
                $this->audit($tid, $uid, 'tournament.stage.renamed', 'competition_stages', $stageId, [
                    'tournament_sport_id' => $sid,
                    'previous_name' => $stage['name'],
                    'name' => $newName,
                ]);
            });
        } catch (PDOException $e) {
            if ($newName === null && (in_array((int) ($e->errorInfo[1] ?? 0), [1217, 1451], true)
                || ($e->errorInfo[0] ?? null) === '45000')) {
                throw new DomainException('ลบรอบไม่ได้ เพราะมีข้อมูลอ้างอิงหรือกฎฐานข้อมูลป้องกันไว้', 409, $e);
            }
            throw $e;
        }
    }

    private function assertStageRevision(string $tid, string $stageId, string $expected): void
    {
        $current = $this->query(
            "SELECT audit_id FROM audit_logs
             WHERE tournament_id = ? AND entity_table = 'competition_stages' AND entity_key = ?
             ORDER BY audit_id DESC LIMIT 1",
            [$tid, $stageId]
        )->fetchColumn();
        if ((string) ($current === false ? 0 : $current) !== $expected) {
            throw new DomainException('แผนรอบการแข่งขันเปลี่ยนแล้ว กรุณาโหลดหน้าใหม่', 409);
        }
    }

    private function deleteDraftStage(array $context, bool $keepStage = false): array
    {
        $scope = 'tournament_id = ? AND tournament_sport_id = ? AND stage_id = ?';
        $matches = $this->query(
            "SELECT match_id, status, purpose, starts_at, ends_at, venue_id
             FROM matches WHERE $scope FOR UPDATE",
            $context
        )->fetchAll(PDO::FETCH_ASSOC);

        // ล็อกแมตช์ก่อนตรวจ FK เพื่อให้การเพิ่มข้อมูลอ้างอิงพร้อมกันต้องรอ
        foreach ($matches as $match) {
            if ($match['status'] !== 'DRAFT' || $match['purpose'] !== 'COMPETITION'
                || $match['starts_at'] !== null || $match['ends_at'] !== null
                || $match['venue_id'] !== null) {
                throw new DomainException('ลบรอบไม่ได้ เพราะมีแมตช์ที่จัดตารางแล้วหรือไม่ใช่ฉบับร่าง', 409);
            }
        }

        $references = [
            ['match_results', 'd.match_id = m.match_id', 'มีผลหรือประวัติผลการแข่งขัน'],
            ['match_officials', 'd.match_id = m.match_id', 'มีการมอบหมายเจ้าหน้าที่'],
        ];
        if ($matches !== []) {
            foreach ($references as [$table, $join, $reason]) {
                $exists = $this->query(
                    "SELECT 1 FROM matches m JOIN $table d
                       ON d.tournament_id = m.tournament_id
                      AND d.tournament_sport_id = m.tournament_sport_id AND $join
                     WHERE m.tournament_id = ? AND m.tournament_sport_id = ? AND m.stage_id = ?
                     LIMIT 1 FOR UPDATE",
                    $context
                )->fetchColumn();
                if ($exists !== false) {
                    throw new DomainException('ลบรอบไม่ได้ เพราะ' . $reason, 409);
                }
            }
        }

        // ผู้เข้าร่วมแมตช์ต้องลบก่อนแมตช์และสมาชิกกลุ่มตามลำดับ FK และ Trigger
        $removed = [];
        if ($matches !== []) {
            $ids = array_column($matches, 'match_id');
            $in = implode(',', array_fill(0, count($ids), '?'));
            $dependencies = $this->query("SELECT source_match_id, target_match_id FROM match_dependencies
                WHERE tournament_id = ? AND tournament_sport_id = ? AND (source_match_id IN ($in) OR target_match_id IN ($in)) FOR UPDATE",
                [$context[0], $context[1], ...$ids, ...$ids])->fetchAll();
            $local = array_fill_keys($ids, true);
            foreach ($dependencies as $dependency) {
                if (!isset($local[$dependency['source_match_id']], $local[$dependency['target_match_id']])) {
                    throw new DomainException('ลบรอบไม่ได้ เพราะมีความสัมพันธ์กับแมตช์นอกรอบ', 409);
                }
            }
            $removed['match_dependencies'] = $this->query("DELETE FROM match_dependencies WHERE tournament_id = ?
                AND tournament_sport_id = ? AND source_match_id IN ($in) AND target_match_id IN ($in)",
                [$context[0], $context[1], ...$ids, ...$ids])->rowCount();
        }
        $tables = ['match_participants', 'matches', 'group_entries', 'competition_groups', 'stage_entries'];
        if (!$keepStage) {
            $tables[] = 'competition_stages';
        }
        foreach ($tables as $table) {
            $removed[$table] = $this->query("DELETE FROM $table WHERE $scope", $context)->rowCount();
        }
        return $removed;
    }

    private function lockStage(
        string $tid,
        string $sid,
        string $stageId
    ): array {

        $stage = $this->query(
            "SELECT *
             FROM competition_stages
             WHERE tournament_id = ?
               AND tournament_sport_id = ?
               AND stage_id = ?
             FOR UPDATE",
            [$tid, $sid, $stageId]
        )->fetch(PDO::FETCH_ASSOC);

        if (!$stage) {
            throw new DomainException(
                'ไม่พบรอบการแข่งขัน',
                404
            );
        }

        return $stage;
    }

    private function lockRoundRobinStage(string $tid, string $sid, string $stageId): void
    {
        $stage = $this->lockStage($tid, $sid, $stageId);
        if ($stage['format'] !== 'ROUND_ROBIN') {
            throw new DomainException(
                'รอบนี้ไม่ใช่การแข่งขันแบบพบกันหมด',
                422
            );
        }

        $exists = $this->query(
            "SELECT match_id
             FROM matches
             WHERE tournament_id = ?
               AND tournament_sport_id = ?
               AND stage_id = ?
             LIMIT 1 FOR UPDATE",
            [$tid, $sid, $stageId]
        )->fetchColumn();

        if ($exists !== false) {
            throw new DomainException(
                'รอบนี้ถูกสร้างคู่แข่งขันแล้ว',
                409
            );
        }
    }


    // ==========================================
    // 3.2 อ่านทีมที่พร้อมแข่งขัน
    // ==========================================

    private function lockStageTeams(
        string $tid,
        string $sid,
        string $stageId
    ): array {

        $teams = $this->query(
            "SELECT
                e.entry_id,
                e.team_id,
                e.status,
                e.seed_no,
                t.is_active
             FROM stage_entries se
             JOIN team_sport_entries e
               ON e.tournament_id = se.tournament_id
               AND e.tournament_sport_id =
                   se.tournament_sport_id
               AND e.entry_id = se.entry_id
             JOIN teams t
               ON t.tournament_id = e.tournament_id
               AND t.team_id = e.team_id
             WHERE se.tournament_id = ?
               AND se.tournament_sport_id = ?
               AND se.stage_id = ?
             ORDER BY e.seed_no IS NULL,
                      e.seed_no,
                      e.entry_id
             FOR UPDATE",
            [$tid, $sid, $stageId]
        )->fetchAll(PDO::FETCH_ASSOC);

        if (
            count($teams) < 2
            || count($teams) > 32
        ) {
            throw new DomainException(
                'Round Robin รองรับ 2–32 ทีมต่อรอบ',
                422
            );
        }

        foreach ($teams as $team) {

            if (
                $team['status'] !== 'CONFIRMED'
                || (int) $team['is_active'] !== 1
            ) {
                throw new DomainException(
                    'พบทีมที่ไม่พร้อมแข่งขัน',
                    409
                );
            }
        }

        // ป้องกันทีมเดียวกันเข้าร่วมรอบการแข่งขันซ้ำ
        $teamIds = array_map(
            'strval',
            array_column($teams, 'team_id')
        );

        if (count(array_unique($teamIds)) !== count($teamIds)) {

            throw new DomainException(
                'รอบการแข่งขันนี้มีทีมซ้ำจากข้อมูลเดิม',
                409
            );
        }

        return array_map(
            'strval',
            array_column($teams, 'entry_id')
        );
    }


    // ==========================================
    // 3.3 สุ่มจับฉลากแบ่งกลุ่ม
    // ==========================================

    public function drawGroups(
        string $tid,
        string $sid,
        string $uid,
        string $stageId,
        int $groupCount
    ): int {

        return $this->transaction(function () use (
            $tid,
            $sid,
            $uid,
            $stageId,
            $groupCount
        ): int {

            $actor = $this->guard($tid, $uid);

            $this->sport(
                $tid,
                $sid,
                $actor,
                true
            );

            $this->lockRoundRobinStage(
                $tid,
                $sid,
                $stageId
            );

            $teams = $this->lockStageTeams(
                $tid,
                $sid,
                $stageId
            );

            if (
                $groupCount < 2
                || $groupCount > intdiv(count($teams), 2)
                || $groupCount > 16
            ) {
                throw new DomainException(
                    'แต่ละกลุ่มต้องมีอย่างน้อย 2 ทีม',
                    422
                );
            }

            // ห้ามจับฉลากซ้ำเมื่อมีการแบ่งกลุ่มแล้ว

            $exists = $this->query(
                "SELECT group_id
                 FROM competition_groups
                 WHERE tournament_id = ?
                   AND tournament_sport_id = ?
                   AND stage_id = ?
                 LIMIT 1 FOR UPDATE",
                [$tid, $sid, $stageId]
            )->fetchColumn();

            if ($exists !== false) {
                throw new DomainException(
                    'รอบนี้แบ่งกลุ่มเรียบร้อยแล้ว',
                    409
                );
            }

            // Fisher-Yates Shuffle
            // สุ่มลำดับทีมก่อนกระจายเข้ากลุ่ม

            for ($i = count($teams) - 1; $i > 0; $i--) {

                $j = random_int(0, $i);

                [$teams[$i], $teams[$j]] =
                    [$teams[$j], $teams[$i]];
            }

            $groups = [];

            for ($i = 0; $i < $groupCount; $i++) {

                $name = 'กลุ่ม ' . chr(65 + $i);

                $this->query(
                    "INSERT INTO competition_groups (
                        tournament_id,
                        tournament_sport_id,
                        stage_id,
                        name
                     ) VALUES (?, ?, ?, ?)",
                    [
                        $tid,
                        $sid,
                        $stageId,
                        $name,
                    ]
                );

                $groups[] = [
                    'group_id' => (string)
                    $this->pdo->lastInsertId(),

                    'name' => $name,
                    'entries' => [],
                ];
            }

            // กระจายทีมวนไปแต่ละกลุ่ม
            // จำนวนทีมระหว่างกลุ่มต่างกันไม่เกิน 1

            foreach ($teams as $index => $entryId) {

                $groupIndex = $index % $groupCount;

                $groupId =
                    $groups[$groupIndex]['group_id'];

                $this->query(
                    "INSERT INTO group_entries (
                        tournament_id,
                        tournament_sport_id,
                        stage_id,
                        group_id,
                        entry_id
                     ) VALUES (?, ?, ?, ?, ?)",
                    [
                        $tid,
                        $sid,
                        $stageId,
                        $groupId,
                        $entryId,
                    ]
                );

                $groups[$groupIndex]['entries'][] =
                    $entryId;
            }

            $this->audit(
                $tid,
                $uid,
                'tournament.stage.groups.drawn',
                'competition_stages',
                $stageId,
                [
                    'tournament_sport_id' => $sid,
                    'method' => 'RANDOM_BALANCED',
                    'groups' => $groups,
                ]
            );

            return $groupCount;
        });
    }


    // ==========================================
    // 3.4 สร้างคู่แข่งขันภายในรอบหรือกลุ่ม
    // ==========================================

    public function generateRoundRobin(
        string $tid,
        string $sid,
        string $uid,
        string $stageId
    ): int {

        return $this->transaction(function () use (
            $tid,
            $sid,
            $uid,
            $stageId
        ): int {

            $actor = $this->guard($tid, $uid);

            $this->sport(
                $tid,
                $sid,
                $actor,
                true
            );

            $this->lockRoundRobinStage(
                $tid,
                $sid,
                $stageId
            );

            $teams = $this->lockStageTeams(
                $tid,
                $sid,
                $stageId
            );

            $ruleId = $this->query(
                "SELECT rule_id
                 FROM sport_rules
                 WHERE tournament_id = ?
                   AND tournament_sport_id = ?
                 ORDER BY version_no DESC
                 LIMIT 1 FOR UPDATE",
                [$tid, $sid]
            )->fetchColumn();

            if ($ruleId === false) {
                throw new DomainException(
                    'กรุณากำหนดกติกาการแข่งขันก่อน',
                    409
                );
            }

            $groups = $this->query(
                "SELECT group_id
                 FROM competition_groups
                 WHERE tournament_id = ?
                   AND tournament_sport_id = ?
                   AND stage_id = ?
                 ORDER BY name, group_id
                 FOR UPDATE",
                [$tid, $sid, $stageId]
            )->fetchAll(PDO::FETCH_COLUMN);

            // ไม่มีการแบ่งกลุ่ม: พบกันหมดทั้งรอบ

            $this->audit($tid, $uid, 'tournament.stage.matches.generated', 'competition_stages', $stageId, [
                'rule_id' => (string) $ruleId,
            ]);

            if ($groups === []) {

                return $this->createRoundRobinMatches(
                    $tid,
                    $sid,
                    $uid,
                    $stageId,
                    (string) $ruleId,
                    null,
                    $teams
                );
            }

            // มีการแบ่งกลุ่ม: ตรวจสอบสมาชิกทั้งหมด

            $membership = $this->query(
                "SELECT group_id, entry_id
                 FROM group_entries
                 WHERE tournament_id = ?
                   AND tournament_sport_id = ?
                   AND stage_id = ?
                 ORDER BY group_id, entry_id
                 FOR UPDATE",
                [$tid, $sid, $stageId]
            )->fetchAll(PDO::FETCH_ASSOC);

            $groupMap = [];
            $assigned = [];

            foreach ($groups as $groupId) {
                $groupMap[(string) $groupId] = [];
            }

            foreach ($membership as $member) {

                $groupId = (string) $member['group_id'];

                $entryId = (string) $member['entry_id'];

                if (
                    !isset($groupMap[$groupId])
                    || !in_array($entryId, $teams, true)
                    || isset($assigned[$entryId])
                ) {
                    throw new DomainException(
                        'ข้อมูลสมาชิกกลุ่มไม่ถูกต้อง',
                        409
                    );
                }

                $groupMap[$groupId][] = $entryId;

                $assigned[$entryId] = true;
            }

            if (count($assigned) !== count($teams)) {

                throw new DomainException(
                    'ยังมีทีมที่ไม่ได้ถูกจัดเข้ากลุ่ม',
                    409
                );
            }

            foreach ($groupMap as $entries) {

                if (count($entries) < 2) {

                    throw new DomainException(
                        'แต่ละกลุ่มต้องมีอย่างน้อย 2 ทีม',
                        409
                    );
                }
            }

            // สร้างคู่แยกตามกลุ่ม
            // ใช้ Transaction เดียวทั้งรอบการแข่งขัน

            $created = 0;

            foreach ($groupMap as $groupId => $entries) {

                $created += $this->createRoundRobinMatches(
                    $tid,
                    $sid,
                    $uid,
                    $stageId,
                    (string) $ruleId,
                    (string) $groupId,
                    $entries
                );
            }

            return $created;
        });
    }


    // ==========================================
    // 3.5 Round Robin Generator: Circle Method
    // ==========================================

    private function createRoundRobinMatches(
        string $tid,
        string $sid,
        string $uid,
        string $stageId,
        string $ruleId,
        ?string $groupId,
        array $entries,
        ?array $manualMatches = null
    ): int {

        $fixtures = [];

        if ($manualMatches !== null) {

            // ใช้คู่แข่งขันตามที่ผู้ใช้ยืนยัน

            foreach ($manualMatches as $i => $match) {

                $fixtures[] = [
                    'round' => $match['round'],
                    'position' => $i + 1,
                    'a' => $match['a'],
                    'b' => $match['b'],
                ];
            }

        } else {

            // ใช้ Circle Method เดิม

            $rotation = array_values($entries);

            if (count($rotation) % 2 !== 0) {
                $rotation[] = null;
            }

            $size = count($rotation);

            for ($round = 1; $round < $size; $round++) {

                for ($i = 0; $i < intdiv($size, 2); $i++) {

                    $a = $rotation[$i];
                    $b = $rotation[$size - 1 - $i];

                    if ($a === null || $b === null) {
                        continue;
                    }

                    $fixtures[] = [
                        'round' => $round,
                        'position' => $i + 1,
                        'a' => $a,
                        'b' => $b,
                    ];
                }

                $last = array_pop($rotation);

                array_splice(
                    $rotation,
                    1,
                    0,
                    [$last]
                );
            }
        }

        $created = 0;

        foreach ($fixtures as $fixture) {

            $round = $fixture['round'];
            $position = $fixture['position'];
            $a = $fixture['a'];
            $b = $fixture['b'];

            $code = "RR_{$stageId}";

            if ($groupId !== null) {
                $code .= "_G{$groupId}";
            }

            $code .= "_{$round}_{$position}";

            $this->query(
                "INSERT INTO matches (
                    tournament_id,
                    tournament_sport_id,
                    stage_id,
                    group_id,
                    rule_id,
                    match_code,
                    round_no,
                    status
                 ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, 'DRAFT'
                 )",
                [
                    $tid,
                    $sid,
                    $stageId,
                    $groupId,
                    $ruleId,
                    $code,
                    $round,
                ]
            );

            $matchId = (string)
                $this->pdo->lastInsertId();

            foreach ([$a, $b] as $slot => $entryId) {

                $this->query(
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
                        $matchId,
                        $entryId,
                        $slot + 1,
                    ]
                );
            }

            $this->audit(
                $tid,
                $uid,
                'tournament.match.created',
                'matches',
                $matchId,
                [
                    'tournament_sport_id' => $sid,
                    'stage_id' => $stageId,
                    'group_id' => $groupId,
                    'rule_id' => $ruleId,
                    'round_no' => $round,
                    'entry_ids' => [$a, $b],
                    'status' => 'DRAFT',
                    'pairing_method' =>
                        $manualMatches === null
                            ? 'AUTO'
                            : 'MANUAL',
                ]
            );

            $created++;
        }

        return $created;
    }

    // 4. Audit Log

    private function audit(
        string $tid,
        string $uid,
        string $action,
        string $table,
        string $id,
        array $after
    ): void {

        $this->query(
            "INSERT INTO audit_logs (
                actor_user_id, tournament_id,
                action_code, entity_table, entity_key,
                before_json, after_json
             ) VALUES (?, ?, ?, ?, ?, NULL, ?)",
            [
                $uid,
                $tid,
                $action,
                $table,
                $id,
                json_encode(
                    $after,
                    JSON_THROW_ON_ERROR
                        | JSON_UNESCAPED_UNICODE
                ),
            ]
        );
    }
}
