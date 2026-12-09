<?php

declare(strict_types=1);

namespace App\Repositories;


use App\Services\Scoring\ScoreCalculator;
use DomainException;
use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;


/**
 * Phase 3.8.2 — Score Processing Management
 *
 * หน้าที่:
 * - อ่านบริบทและตรวจสอบสิทธิ์บันทึกผล
 * - คำนวณคะแนน SCORE ฝั่ง Server
 * - บันทึก Draft และ Submit
 * - ควบคุม Result Revision และ Optimistic Locking
 * - บันทึก Audit Log ภายใน Transaction
 */
final class TournamentResultRepository
{
    public function __construct(private PDO $pdo) {}


    // ==========================================
    // 1. Read Result Context
    // ==========================================

    public function read(
        string $tid,
        string $uid,
        string $sid,
        string $mid
    ): array {

        foreach ([$tid, $uid, $sid, $mid] as $id) {
            $this->assertId($id);
        }

        $ownsTransaction = !$this->pdo->inTransaction();

        if ($ownsTransaction) {
            $this->pdo->beginTransaction();
        }

        try {

            $context = $this->readContext(
                $tid,
                $uid,
                $sid,
                $mid
            );

            $scope = [$tid, $sid, $mid];

            $participants = $this->readParticipants($scope);

            $revisions = $this->readRevisions($scope);

            $latest = $revisions[0] ?? null;

            $lines = $latest === null
                ? []
                : $this->query(
                    'SELECT
                        participant_id,
                        outcome,
                        score_value,
                        placement

                     FROM result_lines

                     WHERE tournament_id = ?
                       AND tournament_sport_id = ?
                       AND match_id = ?
                       AND result_id = ?

                     ORDER BY participant_id',

                    [...$scope, $latest['result_id']]

                )->fetchAll(PDO::FETCH_ASSOC);

            $reviewFeedback = $latest === null
                ? null
                : $this->readLatestReviewFeedback($scope);

            $unresolved = $this->hasUnresolvedDependencies(
                $scope
            );

            $blockers = $this->scoreBlockers(
                $context,
                $participants,
                $revisions,
                $unresolved
            );

            // Operational readiness สำหรับ MVP จริง
            $operational =
                $context['tournament_status'] === 'ONGOING'
                && $context['sport_status'] === 'ONGOING';

            // Demo ใช้สำหรับเตรียมหน้าจอเท่านั้น
            $demo =
                $context['tournament_status'] === 'DRAFT'
                && $context['sport_status'] === 'PREPARING';

            $data = [

                'context' => $context,

                'participants' => $participants,

                'latest_result' => $latest,

                'result_lines' => $lines,
                'review_feedback' => $reviewFeedback,

                'has_unresolved_dependencies' => $unresolved,

                'score_blockers' => $blockers,

                'score_entry_ready' =>
                $blockers === [] && $operational,

                'demo_context_ready' =>
                $blockers === [] && $demo,

                'operational_status_ready' => $operational,

            ];

            if ($ownsTransaction) {
                $this->pdo->commit();
            }

            return $data;
        } catch (Throwable $e) {

            if (
                $ownsTransaction
                && $this->pdo->inTransaction()
            ) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }



    // ==========================================
    // Save SCORE Draft / Submit Result
    // ==========================================

    public function saveScore(
        string $tid,
        string $uid,
        string $sid,
        string $mid,
        string $action,
        array $expected,
        mixed $scores,
        mixed $note = null
    ): array {

        // 1. Validate Request

        foreach ([$tid, $uid, $sid, $mid] as $id) {
            $this->assertId($id);
        }

        if (
            !in_array(
                $action,
                ['save_draft', 'submit'],
                true
            )
        ) {
            throw new DomainException(
                'คำสั่งบันทึกผลการแข่งขันไม่ถูกต้อง',
                422
            );
        }

        $versions = $this->validateWriteVersions(
            $expected
        );

        $note = $this->normalizeResultNote($note);

        if ($this->pdo->inTransaction()) {
            throw new RuntimeException(
                'Unexpected active transaction.'
            );
        }

        $scope = [$tid, $sid, $mid];

        $this->pdo->beginTransaction();

        try {

            // ==================================
            // 2. Lock Tournament / Sport / Match
            // ==================================

            $this->lockResultScope(
                $tid,
                $sid,
                $mid
            );

            // ตรวจ Permission และ Assignment ใหม่
            // โดยอ่านข้อมูลล่าสุดภายใน Transaction

            $context = $this->readContext(
                $tid,
                $uid,
                $sid,
                $mid,
                true
            );

            $staffId = (string) $context['staff_id'];

            $this->assertId($staffId);

            $this->lockWriteAssignment(
                $tid,
                $sid,
                $mid,
                $staffId,
                $context['role_code']
            );


            // ==================================
            // 3. Operational Readiness
            // ==================================

            if (
                $context['tournament_status'] !== 'ONGOING'

                || $context['sport_status'] !== 'ONGOING'
            ) {

                throw new DomainException(
                    'โครงการหรือกีฬายังไม่อยู่ในสถานะดำเนินการแข่งขัน',
                    409
                );
            }

            $participants = $this->readParticipants(
                $scope,
                true
            );

            $revisions = $this->readRevisions(
                $scope,
                true
            );

            $latest = $revisions[0] ?? null;

            // ยังไม่รองรับ Match Advancement
            // จึงไม่เขียนผลให้แมตช์ที่มี Dependency

            $hasDependencies = $this->query(

                "SELECT 1

             FROM match_dependencies

             WHERE tournament_id = ?
               AND tournament_sport_id = ?

               AND (
                   source_match_id = ?
                   OR target_match_id = ?
               )

             LIMIT 1 FOR UPDATE",

                [$tid, $sid, $mid, $mid]

            )->fetchColumn() !== false;

            $blockers = $this->scoreBlockers(
                $context,
                $participants,
                $revisions,
                $hasDependencies
            );

            if ($blockers !== []) {

                throw new DomainException(
                    'ไม่สามารถบันทึกผลการแข่งขันในสถานะปัจจุบัน '
                        . 'กรุณาโหลดข้อมูลล่าสุด',
                    409
                );
            }


            // ==================================
            // 4. Optimistic Locking
            // ==================================

            $this->assertWriteVersions(
                $context,
                $latest,
                $versions
            );


            // ==================================
            // 5. Server-side Score Calculation
            // ==================================

            $calculator = new ScoreCalculator();

            $lines = $calculator->calculate(
                $context,
                $participants,
                $scores
            );


            // ==================================
            // 6. Prepare Revision
            // ==================================

            $before = null;

            $previousResultId = null;

            $createdRevision = false;

            if (
                $latest !== null
                && $latest['status'] === 'DRAFT'
            ) {

                // อนุญาตให้แก้ไขเฉพาะร่างของตนเอง

                if (
                    (string) $latest['entered_by_staff_id']
                    !== $staffId
                ) {

                    throw new DomainException(
                        'คุณไม่ใช่เจ้าของร่างผลการแข่งขัน',
                        403
                    );
                }

                $resultId = (string) $latest['result_id'];

                // ป้องกันการลบคะแนนย่อยจากระบบอื่น

                if ($this->query(

                    "SELECT 1
                 FROM result_segments
                 WHERE result_id = ?
                 LIMIT 1 FOR UPDATE",

                    [$resultId]

                )->fetchColumn() !== false) {

                    throw new DomainException(
                        'ผลการแข่งขันนี้มีคะแนนย่อยที่ยังไม่รองรับ',
                        409
                    );
                }

                $before = [
                    'result' => $latest,
                    'lines' => $this->readResultLines(
                        $scope,
                        $resultId
                    ),
                ];
            } else {

                // สร้าง Revision ใหม่เฉพาะ:
                // - ยังไม่มีผลการแข่งขัน
                // - ผล Revision ล่าสุดถูกปฏิเสธ

                if (
                    $latest !== null
                    && $latest['status'] !== 'REJECTED'
                ) {

                    throw new DomainException(
                        'ไม่สามารถสร้าง Revision ใหม่ได้',
                        409
                    );
                }

                $previousRevision = (string) (
                    $latest['revision_no'] ?? '0'
                );

                if ($previousRevision === '4294967295') {

                    throw new DomainException(
                        'หมายเลข Revision ถึงขีดจำกัดแล้ว',
                        409
                    );
                }

                $previousResultId = $latest === null
                    ? null
                    : (string) $latest['result_id'];

                // Trigger กำหนดให้ผลใหม่เริ่มเป็น DRAFT

                $insert = $this->query(

                    "INSERT INTO match_results (
                    tournament_id,
                    tournament_sport_id,
                    match_id,
                    revision_no,
                    entered_by_staff_id,
                    status,
                    note
                 ) VALUES (
                    ?, ?, ?,
                    CAST(? AS UNSIGNED) + 1,
                    ?,
                    'DRAFT',
                    ?
                 )",

                    [
                        ...$scope,
                        $previousRevision,
                        $staffId,
                        $note,
                    ]
                );

                if ($insert->rowCount() !== 1) {

                    throw new RuntimeException(
                        'Unable to create result revision.'
                    );
                }

                $resultId = $this->pdo->lastInsertId();

                if (!is_string($resultId)) {

                    throw new RuntimeException(
                        'Unable to read new result ID.'
                    );
                }

                $this->assertId($resultId);

                $createdRevision = true;
            }


            // ==================================
            // 7. Write Result Lines
            // ==================================

            // แก้ไขเฉพาะ Revision ที่ยังเป็น DRAFT
            // ไม่แตะต้อง Revision เก่าที่ส่งตรวจสอบแล้ว

            $this->query(

                "DELETE FROM result_lines

             WHERE tournament_id = ?
               AND tournament_sport_id = ?
               AND match_id = ?
               AND result_id = ?",

                [...$scope, $resultId]
            );

            foreach ($lines as $line) {

                $insert = $this->query(

                    "INSERT INTO result_lines (
                    tournament_id,
                    tournament_sport_id,
                    match_id,
                    result_id,
                    participant_id,
                    outcome,
                    score_value,
                    placement
                 ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?
                 )",

                    [
                        ...$scope,
                        $resultId,
                        $line['participant_id'],
                        $line['outcome'],
                        $line['score_value'],
                        $line['placement'],
                    ]
                );

                if ($insert->rowCount() !== 1) {

                    throw new RuntimeException(
                        'Unable to write result line.'
                    );
                }
            }


            // ==================================
            // 8. Update Result Status
            // ==================================

            $targetStatus = $action === 'submit'

                ? 'SUBMITTED'

                : 'DRAFT';

            // ต้องเขียน Result Lines ให้เสร็จก่อน Submit
            // หลัง Submit แล้ว Trigger จะป้องกันการแก้ไข

            $statement = $this->query(

                "UPDATE match_results

             SET
                status = ?,
                note = ?,

                updated_at = GREATEST(
                    UTC_TIMESTAMP(6),
                    TIMESTAMPADD(
                        MICROSECOND,
                        1,
                        updated_at
                    )
                )

             WHERE tournament_id = ?
               AND tournament_sport_id = ?
               AND match_id = ?
               AND result_id = ?

               AND entered_by_staff_id = ?
               AND status = 'DRAFT'",

                [
                    $targetStatus,
                    $note,
                    ...$scope,
                    $resultId,
                    $staffId,
                ]
            );

            if ($statement->rowCount() !== 1) {

                throw new DomainException(
                    'ผลการแข่งขันมีการเปลี่ยนแปลง '
                        . 'กรุณาโหลดข้อมูลล่าสุด',
                    409
                );
            }


            // ==================================
            // 9. Read Final Result Snapshot
            // ==================================

            $updatedRevisions = $this->readRevisions(
                $scope,
                true
            );

            $saved = $updatedRevisions[0] ?? null;

            if (
                $saved === null

                || (string) $saved['result_id'] !== $resultId

                || $saved['status'] !== $targetStatus
            ) {

                throw new RuntimeException(
                    'Invalid saved result snapshot.'
                );
            }

            $savedLines = $this->readResultLines(
                $scope,
                $resultId
            );

            if (count($savedLines) !== 2) {

                throw new RuntimeException(
                    'Incomplete result lines.'
                );
            }

            if (
                $targetStatus === 'SUBMITTED'
                && $saved['submitted_at'] === null
            ) {

                throw new RuntimeException(
                    'Missing submitted timestamp.'
                );
            }


            // ==================================
            // 10. Audit Log
            // ==================================

            $after = [
                'result' => $saved,
                'lines' => $savedLines,
                'created_new_revision' => $createdRevision,
                'previous_result_id' => $previousResultId,
            ];

            $auditAction = match (true) {

                $action === 'submit' =>
                'tournament.result.submitted',

                $createdRevision =>
                'tournament.result.draft.created',

                default =>
                'tournament.result.draft.updated',
            };

            $this->writeResultAudit(
                $tid,
                $uid,
                $resultId,
                $auditAction,
                $before,
                $after
            );


            // ==================================
            // 11. Commit Transaction
            // ==================================

            $this->pdo->commit();

            return [
                'result_id' => $resultId,

                'revision_no' =>
                (string) $saved['revision_no'],

                'status' => $saved['status'],

                'updated_at' => $saved['updated_at'],

                'created_new_revision' =>
                $createdRevision,
            ];
        } catch (Throwable $exception) {

            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $exception;
        }
    }



    // ==========================================
    // 2. Authorization & Match Context
    // ==========================================


    private function readContext(
        string $tid,
        string $uid,
        string $sid,
        string $mid,
        bool $lock = false
    ): array {


        $row = $this->query(

            "SELECT
                s.staff_id,
                s.role_code,

                t.tournament_id,
                t.name AS tournament_name,
                t.status AS tournament_status,
                t.timezone_name,

                ts.tournament_sport_id,
                ts.display_name AS sport_name,
                ts.is_active AS sport_is_active,
                ts.competition_status AS sport_status,

                m.match_id,
                m.match_code,
                m.stage_id,
                m.group_id,
                m.round_no,
                m.purpose,
                m.status AS match_status,
                m.starts_at,
                m.ends_at,
                m.updated_at AS match_updated_at,

                cs.name AS stage_name,
                cs.format AS stage_format,

                v.name AS venue_name,

                r.rule_id,
                r.version_no,
                r.scoring_mode,
                r.lower_is_better,
                r.allow_draw,
                r.win_points,
                r.draw_points,
                r.loss_points,
                r.measurement_unit,
                r.rules_text,
                r.configuration

             FROM matches m

             JOIN tournaments t
               ON t.tournament_id = m.tournament_id

             JOIN tournament_sports ts
               ON ts.tournament_id = m.tournament_id
              AND ts.tournament_sport_id =
                  m.tournament_sport_id

             JOIN competition_stages cs
               ON cs.tournament_id = m.tournament_id
              AND cs.tournament_sport_id =
                  m.tournament_sport_id
              AND cs.stage_id = m.stage_id

             JOIN sport_rules r
               ON r.tournament_id = m.tournament_id
              AND r.tournament_sport_id =
                  m.tournament_sport_id
              AND r.rule_id = m.rule_id

             LEFT JOIN venues v
               ON v.tournament_id = m.tournament_id
              AND v.venue_id = m.venue_id

             JOIN tournament_staff s
               ON s.tournament_id = m.tournament_id

             JOIN users u
               ON u.user_id = s.user_id
              AND u.scope = s.scope

             JOIN role_permissions rp
               ON rp.role_code = s.role_code
              AND rp.scope = s.scope

             WHERE m.tournament_id = ?
               AND m.tournament_sport_id = ?
               AND m.match_id = ?
               AND s.user_id = ?

               AND s.scope = 'TOURNAMENT'
               AND s.status = 'ACTIVE'
               AND u.status = 'ACTIVE'

               AND rp.permission_code =
                   'tournament.results.write'

               AND EXISTS (

                   SELECT 1
                   FROM sport_staff_assignments a

                   WHERE a.tournament_id =
                         m.tournament_id

                     AND a.tournament_sport_id =
                         m.tournament_sport_id

                     AND a.staff_id = s.staff_id

                     AND (

                         (
                             s.role_code = 'SPORT_MANAGER'
                             AND a.duty = 'MANAGER'
                         )

                         OR

                         (
                             s.role_code = 'MATCH_OFFICIAL'

                             AND a.duty IN (
                                 'SCORER',
                                 'REFEREE'
                             )

                             AND EXISTS (

                                 SELECT 1
                                 FROM match_officials mo

                                 WHERE mo.tournament_id =
                                       m.tournament_id

                                   AND mo.tournament_sport_id =
                                       m.tournament_sport_id

                                   AND mo.match_id =
                                       m.match_id

                                   AND mo.staff_id =
                                       a.staff_id

                                   AND mo.duty = a.duty
                             )
                         )
                     )
               )

             LIMIT 1"
                . ($lock ? ' FOR UPDATE' : ''),

            [$tid, $sid, $mid, $uid]


        )->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {

            throw new DomainException(
                'ไม่พบแมตช์หรือไม่มีสิทธิ์บันทึกผลการแข่งขัน',
                404
            );
        }

        return $row;
    }


    // ==========================================
    // 3. Read Match Participants
    // ==========================================

    private function readParticipants(
        array $scope,
        bool $lock = false
    ): array {

        return $this->query(

            'SELECT
                p.participant_id,
                p.entry_id,
                p.slot_no,
                p.lane_label,

                e.team_id,
                e.entry_code,
                e.display_name AS entry_name,
                e.status AS entry_status,

                t.name AS team_name,
                t.short_name,
                t.color_hex,
                t.logo_asset_id,
                t.is_active AS team_is_active

             FROM match_participants p

             JOIN team_sport_entries e
               ON e.tournament_id = p.tournament_id
              AND e.tournament_sport_id =
                  p.tournament_sport_id
              AND e.entry_id = p.entry_id

             JOIN teams t
               ON t.tournament_id = e.tournament_id
              AND t.team_id = e.team_id

             WHERE p.tournament_id = ?
               AND p.tournament_sport_id = ?
               AND p.match_id = ?

             ORDER BY p.slot_no'
                . ($lock ? ' FOR UPDATE' : ''),

            $scope

        )->fetchAll(PDO::FETCH_ASSOC);
    }


    // ==========================================
    // 4. Read Result Revisions
    // ==========================================

    private function readRevisions(
        array $scope,
        bool $lock = false
    ): array {

        return $this->query(

            'SELECT
                result_id,
                revision_no,
                entered_by_staff_id,
                status,
                submitted_at,
                approved_at,
                note,
                updated_at

             FROM match_results

             WHERE tournament_id = ?
               AND tournament_sport_id = ?
               AND match_id = ?

             ORDER BY revision_no DESC'
                . ($lock ? ' FOR UPDATE' : ''),

            $scope

        )->fetchAll(PDO::FETCH_ASSOC);
    }


    // ==========================================
    // Read Latest Result Review Feedback
    // ==========================================

    private function readLatestReviewFeedback(array $scope): ?array
    {
        // Keep the last decision visible when a newer revision has no review yet.
        $feedback = $this->query(
            "SELECT rv.review_id, rv.result_id, r.revision_no, r.status AS result_status,
                    rv.reviewer_staff_id, u.display_name AS reviewer_name,
                    rv.decision, rv.comment, rv.created_at
             FROM result_reviews rv
             JOIN match_results r
               ON r.tournament_id = rv.tournament_id
              AND r.tournament_sport_id = rv.tournament_sport_id
              AND r.match_id = rv.match_id
              AND r.result_id = rv.result_id
             JOIN tournament_staff s
               ON s.tournament_id = rv.tournament_id AND s.staff_id = rv.reviewer_staff_id
             JOIN users u ON u.user_id = s.user_id AND u.scope = s.scope
             WHERE rv.tournament_id = ?
               AND rv.tournament_sport_id = ?
               AND rv.match_id = ?
             ORDER BY r.revision_no DESC, rv.review_id DESC
             LIMIT 1",
            $scope
        )->fetch(PDO::FETCH_ASSOC);

        return $feedback === false ? null : $feedback;
    }


    // ==========================================
    // Read Locked Result Lines
    // ==========================================

    private function readResultLines(
        array $scope,
        string $resultId
    ): array {
        return $this->query(
            "SELECT
                participant_id,
                outcome,
                score_value,
                placement
             FROM result_lines
             WHERE tournament_id = ?
               AND tournament_sport_id = ?
               AND match_id = ?
               AND result_id = ?
             ORDER BY participant_id
             FOR UPDATE",
            [...$scope, $resultId]
        )->fetchAll(PDO::FETCH_ASSOC);
    }


    // ==========================================
    // 5. Check Match Dependencies
    // ==========================================

    private function hasUnresolvedDependencies(
        array $scope
    ): bool {

        return $this->query(

            "SELECT 1

             FROM match_dependencies d

             WHERE d.tournament_id = ?
               AND d.tournament_sport_id = ?
               AND d.target_match_id = ?

               AND (

                   NOT EXISTS (

                       SELECT 1
                       FROM match_participants p

                       WHERE p.tournament_id =
                             d.tournament_id

                         AND p.tournament_sport_id =
                             d.tournament_sport_id

                         AND p.match_id =
                             d.target_match_id

                         AND p.slot_no = d.target_slot
                   )

                   OR

                   NOT EXISTS (

                       SELECT 1
                       FROM match_results r

                       WHERE r.tournament_id =
                             d.tournament_id

                         AND r.tournament_sport_id =
                             d.tournament_sport_id

                         AND r.match_id =
                             d.source_match_id

                         AND r.status = 'APPROVED'
                   )
               )

             LIMIT 1",

            $scope

        )->fetchColumn() !== false;
    }


    // ==========================================
    // 6. Score Entry Readiness
    // ==========================================

    private function scoreBlockers(
        array $context,
        array $participants,
        array $revisions,
        bool $unresolved
    ): array {

        $blockers = [];

        if ((int) $context['sport_is_active'] !== 1) {
            $blockers[] = 'SPORT_INACTIVE';
        }

        if (!in_array(
            $context['match_status'],
            ['SCHEDULED', 'LIVE', 'FINISHED'],
            true
        )) {
            $blockers[] = 'MATCH_NOT_READY';
        }

        // MVP รองรับ SCORE แบบสองทีมก่อน
        if (
            $context['purpose'] !== 'COMPETITION'
            || $context['scoring_mode'] !== 'SCORE'
            || $context['stage_format'] !== 'ROUND_ROBIN'
        ) {
            $blockers[] = 'UNSUPPORTED_SCORE_CONTEXT';
        }

        // ตรวจสอบจำนวนทีมและตำแหน่งการแข่งขัน
        if (
            count($participants) !== 2
            || array_map(
                static fn(array $p): int =>
                (int) $p['slot_no'],
                $participants
            ) !== [1, 2]
        ) {
            $blockers[] = 'PARTICIPANTS_NOT_READY';
        }

        // ป้องกันทีมเดียวกันแข่งขันกับตัวเอง
        if (
            count(array_unique(
                array_column($participants, 'team_id')
            )) !== count($participants)
        ) {
            $blockers[] = 'DUPLICATE_TEAM';
        }

        foreach ($participants as $participant) {

            if (
                $participant['entry_status'] !== 'CONFIRMED'
                || (int) $participant['team_is_active'] !== 1
            ) {
                $blockers[] = 'PARTICIPANT_INACTIVE';

                break;
            }
        }

        if ($unresolved) {
            $blockers[] = 'UNRESOLVED_DEPENDENCIES';
        }

        $draftCount = 0;

        foreach ($revisions as $revision) {

            if ($revision['status'] === 'APPROVED') {

                $blockers[] = 'RESULT_ALREADY_APPROVED';
            } elseif ($revision['status'] === 'SUBMITTED') {

                $blockers[] = 'RESULT_PENDING_REVIEW';
            } elseif ($revision['status'] === 'DRAFT') {

                ++$draftCount;

                if (
                    (string) $revision['entered_by_staff_id']
                    !== (string) $context['staff_id']
                ) {
                    $blockers[] = 'DRAFT_OWNED_BY_OTHER_STAFF';
                }

                if (
                    (string) $revision['result_id']
                    !== (string) $revisions[0]['result_id']
                ) {
                    $blockers[] = 'OLDER_DRAFT_EXISTS';
                }
            }
        }

        if ($draftCount > 1) {
            $blockers[] = 'MULTIPLE_DRAFTS';
        }

        if (($revisions[0]['status'] ?? null) === 'VOID') {

            $blockers[] = 'VOID_REQUIRES_CORRECTION_POLICY';
        }

        return array_values(
            array_unique($blockers)
        );
    }



    // ==========================================
    // Lock Result Write Scope
    // ==========================================

    private function lockResultScope(
        string $tid,
        string $sid,
        string $mid
    ): void {

        $queries = [

            [
                "SELECT tournament_id
             FROM tournaments
             WHERE tournament_id = ?
             FOR UPDATE",

                [$tid],
            ],

            [
                "SELECT tournament_sport_id
             FROM tournament_sports
             WHERE tournament_id = ?
               AND tournament_sport_id = ?
             FOR UPDATE",

                [$tid, $sid],
            ],

            [
                "SELECT match_id
             FROM matches
             WHERE tournament_id = ?
               AND tournament_sport_id = ?
               AND match_id = ?
             FOR UPDATE",

                [$tid, $sid, $mid],
            ],

        ];

        foreach ($queries as [$sql, $params]) {

            if (
                $this->query(
                    $sql,
                    $params
                )->fetchColumn() === false
            ) {

                throw new DomainException(
                    'ไม่พบแมตช์หรือไม่มีสิทธิ์บันทึกผลการแข่งขัน',
                    404
                );
            }
        }
    }





    // ==========================================
    // Lock Authorized Assignment
    // ==========================================

    private function lockWriteAssignment(
        string $tid,
        string $sid,
        string $mid,
        string $staffId,
        string $roleCode
    ): void {
        if ($roleCode === 'SPORT_MANAGER') {
            $sql = "SELECT a.staff_id
                    FROM sport_staff_assignments a
                    WHERE a.tournament_id = ?
                      AND a.tournament_sport_id = ?
                      AND a.staff_id = ?
                      AND a.duty = 'MANAGER'
                    LIMIT 1 FOR UPDATE";
            $params = [$tid, $sid, $staffId];
        } elseif ($roleCode === 'MATCH_OFFICIAL') {
            $sql = "SELECT a.staff_id
                    FROM sport_staff_assignments a
                    JOIN match_officials mo
                      ON mo.tournament_id = a.tournament_id
                     AND mo.tournament_sport_id = a.tournament_sport_id
                     AND mo.staff_id = a.staff_id
                     AND mo.duty = a.duty
                    WHERE a.tournament_id = ?
                      AND a.tournament_sport_id = ?
                      AND a.staff_id = ?
                      AND mo.match_id = ?
                      AND a.duty IN ('SCORER', 'REFEREE')
                    LIMIT 1 FOR UPDATE";
            $params = [$tid, $sid, $staffId, $mid];
        } else {
            throw new DomainException(
                'ไม่มีสิทธิ์บันทึกผลการแข่งขัน',
                403
            );
        }

        if ($this->query($sql, $params)->fetchColumn() === false) {
            throw new DomainException(
                'คุณไม่ได้รับมอบหมายให้บันทึกผลการแข่งขันนี้',
                403
            );
        }
    }

    // ==========================================
    // Validate Optimistic Locking Input
    // ==========================================

    private function validateWriteVersions(array $expected): array
    {
        $matchVersion = $expected['match_version'] ?? null;
        $resultId = $expected['result_id'] ?? null;
        $resultVersion = $expected['result_version'] ?? null;
        $datePattern = '/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\.[0-9]{6}\z/';

        if (
            !is_string($matchVersion)
            || preg_match($datePattern, $matchVersion) !== 1
            || !is_string($resultId)
            || !is_string($resultVersion)
        ) {
            throw new DomainException('ข้อมูลเวอร์ชันผลการแข่งขันไม่ถูกต้อง', 422);
        }

        // result_id = 0 หมายถึงตอนเปิดฟอร์มยังไม่มีผลการแข่งขัน
        if ($resultId === '0') {
            if ($resultVersion !== '') {
                throw new DomainException('ข้อมูลเวอร์ชันผลการแข่งขันไม่ถูกต้อง', 422);
            }
        } else {
            $this->assertId($resultId);

            if (preg_match($datePattern, $resultVersion) !== 1) {
                throw new DomainException('หมายเลขเวอร์ชันผลการแข่งขันไม่ถูกต้อง', 422);
            }
        }

        return [
            'match_version' => $matchVersion,
            'result_id' => $resultId,
            'result_version' => $resultVersion,
        ];
    }


    // ==========================================
    // Assert Current Result Versions
    // ==========================================

    private function assertWriteVersions(
        array $context,
        ?array $latest,
        array $expected
    ): void {
        $actualMatchVersion = (string) $context['match_updated_at'];
        $actualResultId = $latest === null ? '0' : (string) $latest['result_id'];
        $actualResultVersion = $latest === null ? '' : (string) $latest['updated_at'];

        if (
            $actualMatchVersion !== $expected['match_version']
            || $actualResultId !== $expected['result_id']
            || $actualResultVersion !== $expected['result_version']
        ) {
            throw new DomainException(
                'ข้อมูลผลการแข่งขันมีการเปลี่ยนแปลง กรุณาโหลดข้อมูลล่าสุดก่อนบันทึกอีกครั้ง',
                409
            );
        }
    }


    // ==========================================
    // Validate Result Note
    // ==========================================

    private function normalizeResultNote(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (!is_string($value) || strlen($value) > 4000 || preg_match('//u', $value) !== 1) {
            throw new DomainException('รูปแบบหมายเหตุผลการแข่งขันไม่ถูกต้อง', 422);
        }

        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F-\x9F]/u', $value) === 1) {
            throw new DomainException('หมายเหตุมีอักขระที่ไม่รองรับ', 422);
        }

        $value = preg_replace('/^\s+|\s+$/u', '', $value);

        if ($value === null || $value === '') {
            return null;
        }

        $length = preg_match_all('/./us', $value);

        if ($length === false || $length > 1000) {
            throw new DomainException('หมายเหตุต้องไม่เกิน 1,000 ตัวอักษร', 422);
        }

        return $value;
    }


    // ==========================================
    // Result Audit Log
    // ==========================================

    private function writeResultAudit(
        string $tid,
        string $uid,
        string $resultId,
        string $actionCode,
        ?array $before,
        array $after
    ): void {
        $flags = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        $statement = $this->query(
            "INSERT INTO audit_logs (
                actor_user_id,
                tournament_id,
                action_code,
                entity_table,
                entity_key,
                before_json,
                after_json
             ) VALUES (?, ?, ?, 'match_results', ?, ?, ?)",
            [
                $uid,
                $tid,
                $actionCode,
                $resultId,
                $before === null ? null : json_encode($before, $flags),
                json_encode($after, $flags),
            ]
        );

        if ($statement->rowCount() !== 1) {
            throw new RuntimeException('Unable to write result audit log.');
        }
    }


    // ==========================================
    // 7. ID Validation
    // ==========================================

    private function assertId(string $id): void
    {
        if (
            !preg_match('/\A[1-9][0-9]{0,19}\z/', $id)

            || (
                strlen($id) === 20
                && strcmp(
                    $id,
                    '18446744073709551615'
                ) > 0
            )
        ) {

            throw new DomainException(
                'รหัสข้อมูลไม่ถูกต้อง',
                422
            );
        }
    }


    // ==========================================
    // 8. Database Query
    // ==========================================

    private function query(
        string $sql,
        array $params
    ): PDOStatement {

        $statement = $this->pdo->prepare($sql);

        $statement->execute($params);

        return $statement;
    }
}
