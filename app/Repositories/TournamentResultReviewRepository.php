<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\Scoring\MatchAdvancementPlanner;
use App\Services\Scoring\ScoreCalculator;
use DomainException;
use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

/**
 * Result Review Management
 *
 * - อ่านผลการแข่งขันที่ส่งตรวจสอบแล้ว
 * - ตรวจ RBAC และ Independent Review
 * - ตรวจ Result Revision และ Optimistic Locking
 * - รองรับ APPROVE / REJECT / REQUEST_CHANGES
 * - เปลี่ยนแมตช์เป็น FINISHED เมื่ออนุมัติ
 * - บันทึก Review และ Audit ภายใน Transaction
 */
final class TournamentResultReviewRepository
{
    public function __construct(
        private PDO $pdo
    ) {}


    // ==========================================
    // 1. Read Review Workspace
    // ==========================================

    public function read(
        string $tid,
        string $uid,
        ?string $resultId = null,
        int $page = 1
    ): array {

        $this->assertId($tid);
        $this->assertId($uid);

        if ($resultId !== null) {
            $this->assertId($resultId);
        }

        if ($page < 1 || $page > 100000) {

            throw new DomainException(
                'หมายเลขหน้าไม่ถูกต้อง',
                422
            );
        }

        return $this->transaction(
            function () use (
                $tid,
                $uid,
                $resultId,
                $page
            ): array {

                $actor = $this->guard($tid, $uid);

                // แสดงครั้งละ 50 รายการ
                // ให้ผลที่รอตรวจสอบอยู่ด้านบน

                $offset = ($page - 1) * 50;

                $results = $this->query(

                    "SELECT
                        r.result_id,
                        r.revision_no,
                        r.status,
                        r.submitted_at,
                        r.approved_at,
                        r.updated_at,

                        m.match_id,
                        m.match_code,
                        m.status AS match_status,

                        ts.tournament_sport_id,
                        ts.display_name AS sport_name,

                        u.display_name AS author_name

                     FROM match_results r

                     JOIN matches m
                       ON m.tournament_id = r.tournament_id
                      AND m.tournament_sport_id =
                          r.tournament_sport_id
                      AND m.match_id = r.match_id

                     JOIN tournament_sports ts
                       ON ts.tournament_id = r.tournament_id
                      AND ts.tournament_sport_id =
                          r.tournament_sport_id

                     JOIN tournament_staff s
                       ON s.tournament_id = r.tournament_id
                      AND s.staff_id = r.entered_by_staff_id

                     JOIN users u
                       ON u.user_id = s.user_id
                      AND u.scope = s.scope

                     WHERE r.tournament_id = ?

                       AND r.status IN (
                           'SUBMITTED',
                           'APPROVED',
                           'REJECTED',
                           'VOID'
                       )

                     ORDER BY
                        CASE
                            WHEN r.status = 'SUBMITTED'
                            THEN 0
                            ELSE 1
                        END,

                        r.submitted_at DESC,
                        r.result_id DESC

                     LIMIT 51 OFFSET " . $offset,

                    [$tid]

                )->fetchAll(PDO::FETCH_ASSOC);

                $hasMore = count($results) > 50;

                $results = array_slice(
                    $results,
                    0,
                    50
                );

                $detail = $resultId === null

                    ? null

                    : $this->loadDetail(
                        $tid,
                        $uid,
                        $resultId,
                        $actor
                    );

                return [

                    'actor' => $actor,

                    'results' => $results,

                    'selected_result_id' => $resultId,

                    'selected_result' => $detail,

                    'page' => $page,

                    'has_more' => $hasMore,

                ];
            }
        );
    }


    // ==========================================
    // 2. Review Result Transaction
    // ==========================================

    public function review(
        string $tid,
        string $uid,
        string $resultId,
        string $expectedVersion,
        string $decision,
        mixed $comment = null,
        mixed $scores = null
    ): array {

        foreach ([$tid, $uid, $resultId] as $id) {
            $this->assertId($id);
        }

        if (!in_array(
            $decision,
            [
                'APPROVE',
                'REJECT',
                'REQUEST_CHANGES',
                'CORRECT_AND_APPROVE',
                'EMERGENCY_CORRECT_AND_APPROVE',
            ],
            true
        )) {

            throw new DomainException(
                'คำสั่งตรวจสอบผลไม่ถูกต้อง',
                422
            );
        }

        if (preg_match(
            '/\A[0-9]{4}-[0-9]{2}-[0-9]{2}'
                . ' [0-9]{2}:[0-9]{2}:[0-9]{2}'
                . '\.[0-9]{6}\z/',
            $expectedVersion
        ) !== 1) {

            throw new DomainException(
                'ข้อมูลเวอร์ชันผลการแข่งขันไม่ถูกต้อง',
                422
            );
        }

        $comment = $this->normalizeComment(
            $comment,
            $decision
        );


        return $this->transaction(

            function () use (
                $tid,
                $uid,
                $resultId,
                $expectedVersion,
                $decision,
                $comment,
                $scores
            ): array {

                // ตรวจสิทธิ์ใหม่และล็อก Tournament

                $actor = $this->guard(
                    $tid,
                    $uid
                );

                $detail = $this->loadDetail(
                    $tid,
                    $uid,
                    $resultId,
                    $actor
                );

                $result = $detail['result'];

                $context = $detail['context'];

                $reviewerId =
                    (string) $actor['staff_id'];


                // 2.1 Optimistic Locking

                if (
                    (string) $result['updated_at']
                    !== $expectedVersion
                ) {

                    throw new DomainException(
                        'ผลการแข่งขันมีการเปลี่ยนแปลง '
                            . 'กรุณาโหลดข้อมูลล่าสุด',
                        409
                    );
                }


                // 2.2 Independent Review

                if (
                    (string) $result['entered_by_staff_id']
                    === $reviewerId

                    || (string) $result['author_user_id']
                    === $uid
                ) {

                    throw new DomainException(
                        'ไม่สามารถตรวจสอบผลการแข่งขันของตนเองได้',
                        403
                    );
                }


                // 2.3 Review Permission & Readiness

                $emergencyCorrection = $decision === 'EMERGENCY_CORRECT_AND_APPROVE';
                if ($emergencyCorrection && ($context['stage_format'] === 'KNOCKOUT' || !$detail['can_correct_approved_score'])) {
                    throw new DomainException('ผลที่อนุมัติแล้วรายการนี้ไม่สามารถแก้ไขได้', 409);
                }

                if (!$emergencyCorrection && !$detail['can_review']) {

                    throw new DomainException(
                        $detail['review_blockers'][0]
                            ?? 'ไม่สามารถตรวจสอบผลรายการนี้ได้',
                        409
                    );
                }

                if (
                    $decision === 'APPROVE'
                    && !$detail['can_approve']
                ) {

                    throw new DomainException(
                        $detail['approval_error']
                            ?? 'ผลการแข่งขันยังไม่พร้อมอนุมัติ',
                        409
                    );
                }


                $sid = (string)
                $context['tournament_sport_id'];

                $mid = (string)
                $context['match_id'];

                $scope = [$tid, $sid, $mid];

                $sourceResultId = $resultId;
                $sourceReviewId = null;
                $correctedLines = null;
                $verdict = $decision;

                if ($emergencyCorrection || $decision === 'CORRECT_AND_APPROVE') {
                    $this->assertScoreReviewContext($scope, $resultId, $context, $detail['participants']);
                    $correctedLines = (new ScoreCalculator())->calculate($context, $detail['participants'], $scores);

                    if ($emergencyCorrection) {
                        $this->voidApprovedResult($scope, $resultId, $expectedVersion);
                    } else {
                        $sourceReviewId = $this->recordDecision(
                            $scope, $resultId, $expectedVersion, $reviewerId, 'REQUEST_CHANGES', $comment
                        );
                    }
                    [$resultId, $expectedVersion] = $this->createCorrectedRevision(
                        $scope, $result, $reviewerId, $correctedLines
                    );
                    $verdict = 'APPROVE';
                }

                $targetStatus = $verdict === 'APPROVE' ? 'APPROVED' : 'REJECTED';
                $reviewId = $this->recordDecision(
                    $scope, $resultId, $expectedVersion, $reviewerId, $verdict, $comment
                );


                // 2.6 Finalize Match
                // เฉพาะกรณีอนุมัติผลเท่านั้น

                $matchStatusBefore =
                    $context['match_status'];

                $matchStatusAfter =
                    $matchStatusBefore;

                if (
                    $verdict === 'APPROVE'

                    && $matchStatusBefore !== 'FINISHED'
                ) {

                    $statement = $this->query(

                        "UPDATE matches

                         SET
                            status = 'FINISHED',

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

                           AND status IN (
                               'SCHEDULED',
                               'LIVE'
                           )",

                        $scope
                    );

                    if ($statement->rowCount() !== 1) {

                        throw new DomainException(
                            'ไม่สามารถปิดสถานะแมตช์ได้',
                            409
                        );
                    }

                    $matchStatusAfter = 'FINISHED';
                }


                $advancement = null;
                if ($verdict === 'APPROVE' && $context['stage_format'] === 'KNOCKOUT') {
                    $advancement = (new MatchAdvancementRepository($this->pdo, new MatchAdvancementPlanner()))
                        ->applyWithinApproval($tid, $sid, $mid, $resultId, $uid);
                }

                // 2.7 Verify Saved Result

                $saved = $this->query(

                    "SELECT
                        result_id,
                        revision_no,
                        status,
                        submitted_at,
                        approved_at,
                        updated_at

                     FROM match_results

                     WHERE tournament_id = ?
                       AND tournament_sport_id = ?
                       AND match_id = ?
                       AND result_id = ?

                     FOR UPDATE",

                    [...$scope, $resultId]

                )->fetch(PDO::FETCH_ASSOC);

                if (
                    $saved === false
                    || $saved['status'] !== $targetStatus
                ) {

                    throw new RuntimeException(
                        'Invalid reviewed result snapshot.'
                    );
                }

                if (
                    $targetStatus === 'APPROVED'
                    && $saved['approved_at'] === null
                ) {

                    throw new RuntimeException(
                        'Missing approved timestamp.'
                    );
                }


                // 2.8 Audit Log
                // เก็บผลการตรวจสอบและสถานะแมตช์
                // ใน Transaction เดียวกัน

                $before = [

                    'result' => [
                        'result_id' => $sourceResultId,
                        'revision_no' => $result['revision_no'],
                        'status' => $result['status'],
                        'updated_at' => $result['updated_at'],
                    ],

                    'match_id' => $mid,

                    'match_status' => $matchStatusBefore,
                ];

                $after = [

                    'result' => $saved,

                    'review_id' => $reviewId,

                    'reviewer_staff_id' => $reviewerId,

                    'decision' => $decision,

                    'comment' => $comment,

                    'match_id' => $mid,

                    'match_status' => $matchStatusAfter,
                ];

                if ($correctedLines !== null) {
                    $before['result_lines'] = $detail['result_lines'];
                    $after['result_lines'] = $correctedLines;
                    $after['source_review_id'] = $sourceReviewId;
                    $after['source_result_status'] = $emergencyCorrection ? 'VOID' : 'REJECTED';
                }

                if ($advancement !== null) {
                    $after['advanced_participants'] = $advancement['inserted'];
                }

                $this->writeAudit(

                    $tid,

                    $uid,

                    $resultId,

                    match ($decision) {

                        'APPROVE' =>
                        'tournament.result.approved',

                        'CORRECT_AND_APPROVE' =>
                        'tournament.result.scores_corrected_and_approved',

                        'EMERGENCY_CORRECT_AND_APPROVE' =>
                        'tournament.result.approved_scores_corrected',

                        'REJECT' =>
                        'tournament.result.rejected',

                        'REQUEST_CHANGES' =>
                        'tournament.result.changes_requested',
                    },

                    $before,

                    $after
                );


                return [

                    'review_id' => $reviewId,

                    'result_id' => $resultId,

                    'revision_no' =>
                    (string) $saved['revision_no'],

                    'decision' => $decision,

                    'status' => $saved['status'],

                    'match_status' => $matchStatusAfter,

                    'updated_at' => $saved['updated_at'],
                ];
            }
        );
    }


    private function recordDecision(
        array $scope,
        string $resultId,
        string $expectedVersion,
        string $reviewerId,
        string $decision,
        ?string $comment
    ): string {
        // The database requires the review row before changing the result status.
        $this->query(
            'INSERT INTO result_reviews (tournament_id, tournament_sport_id, match_id, result_id,
                                         reviewer_staff_id, decision, comment)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [...$scope, $resultId, $reviewerId, $decision, $comment]
        );
        $reviewId = (string) $this->pdo->lastInsertId();
        $this->assertId($reviewId);

        $statement = $this->query(
            "UPDATE match_results
             SET status = ?, updated_at = GREATEST(UTC_TIMESTAMP(6), TIMESTAMPADD(MICROSECOND, 1, updated_at))
             WHERE tournament_id = ? AND tournament_sport_id = ? AND match_id = ? AND result_id = ?
               AND status = 'SUBMITTED' AND updated_at = ?",
            [$decision === 'APPROVE' ? 'APPROVED' : 'REJECTED', ...$scope, $resultId, $expectedVersion]
        );
        if ($statement->rowCount() !== 1) {
            throw new DomainException('ไม่สามารถเปลี่ยนสถานะผลการแข่งขันได้', 409);
        }
        return $reviewId;
    }

    private function voidApprovedResult(array $scope, string $resultId, string $expectedVersion): void
    {
        $statement = $this->query(
            "UPDATE match_results
             SET status = 'VOID', updated_at = GREATEST(UTC_TIMESTAMP(6), TIMESTAMPADD(MICROSECOND, 1, updated_at))
             WHERE tournament_id = ? AND tournament_sport_id = ? AND match_id = ? AND result_id = ?
               AND status = 'APPROVED' AND updated_at = ?",
            [...$scope, $resultId, $expectedVersion]
        );
        if ($statement->rowCount() !== 1) {
            throw new DomainException('ผลการแข่งขันมีการเปลี่ยนแปลง กรุณาโหลดข้อมูลล่าสุด', 409);
        }
    }

    private function createCorrectedRevision(
        array $scope,
        array $source,
        string $reviewerId,
        array $lines
    ): array {
        $this->query(
            "INSERT INTO match_results (tournament_id, tournament_sport_id, match_id, revision_no,
                                        entered_by_staff_id, corrected_by_staff_id, note, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'DRAFT')",
            [...$scope, (int) $source['revision_no'] + 1, $source['entered_by_staff_id'], $reviewerId, $source['note']]
        );
        $resultId = (string) $this->pdo->lastInsertId();
        $this->assertId($resultId);

        foreach ($lines as $line) {
            $this->query(
                'INSERT INTO result_lines (tournament_id, tournament_sport_id, match_id, result_id,
                                           participant_id, outcome, score_value, placement)
                 VALUES (?, ?, ?, ?, ?, ?, ?, NULL)',
                [...$scope, $resultId, $line['participant_id'], $line['outcome'], $line['score_value']]
            );
        }

        $statement = $this->query(
            "UPDATE match_results SET status = 'SUBMITTED',
                 updated_at = GREATEST(UTC_TIMESTAMP(6), TIMESTAMPADD(MICROSECOND, 1, updated_at))
             WHERE result_id = ? AND status = 'DRAFT'",
            [$resultId]
        );
        if ($statement->rowCount() !== 1) {
            throw new RuntimeException('Unable to submit corrected result.');
        }

        $version = $this->query('SELECT updated_at FROM match_results WHERE result_id = ?', [$resultId])->fetchColumn();
        if ($version === false) {
            throw new RuntimeException('Missing corrected result version.');
        }
        return [$resultId, (string) $version];
    }

    // ==========================================
    // 3. Authorization & Tournament Lock
    // ==========================================

    private function guard(
        string $tid,
        string $uid
    ): array {

        $status = $this->query(

            "SELECT status

             FROM tournaments

             WHERE tournament_id = ?

             FOR UPDATE",

            [$tid]

        )->fetchColumn();

        if ($status === false) {

            throw new DomainException(
                'ไม่พบโครงการ',
                404
            );
        }

        $actor = $this->query(

            "SELECT
                s.staff_id,
                s.role_code,
                s.user_id

             FROM tournament_staff s

             JOIN users u
               ON u.user_id = s.user_id
              AND u.scope = s.scope

             JOIN role_permissions rp
               ON rp.role_code = s.role_code
              AND rp.scope = s.scope

             WHERE s.tournament_id = ?
               AND s.user_id = ?

               AND s.scope = 'TOURNAMENT'
               AND s.status = 'ACTIVE'
               AND u.status = 'ACTIVE'

               AND s.role_code = 'OPERATION_ADMIN'

               AND rp.permission_code =
                   'tournament.results.review'

             LIMIT 1 FOR UPDATE",

            [$tid, $uid]

        )->fetch(PDO::FETCH_ASSOC);

        if ($actor === false) {

            throw new DomainException(
                'ไม่มีสิทธิ์ตรวจสอบผลการแข่งขัน',
                403
            );
        }

        $actor['tournament_status'] = $status;

        return $actor;
    }


    // ==========================================
    // 4. Load Result Review Detail
    // ==========================================

    private function loadDetail(
        string $tid,
        string $uid,
        string $resultId,
        array $actor
    ): array {

        // อ่านขอบเขตกีฬาและแมตช์
        // หลังจากล็อก Tournament แล้ว

        $reference = $this->query(

            "SELECT
                tournament_sport_id,
                match_id

             FROM match_results

             WHERE tournament_id = ?
               AND result_id = ?",

            [$tid, $resultId]

        )->fetch(PDO::FETCH_ASSOC);

        if ($reference === false) {

            throw new DomainException(
                'ไม่พบผลการแข่งขัน',
                404
            );
        }

        $sid = (string)
        $reference['tournament_sport_id'];

        $mid = (string)
        $reference['match_id'];

        $scope = [$tid, $sid, $mid];


        // 4.1 Lock Sport

        $sport = $this->query(

            "SELECT
                tournament_sport_id,
                display_name AS sport_name,
                is_active,
                competition_status AS sport_status

             FROM tournament_sports

             WHERE tournament_id = ?
               AND tournament_sport_id = ?

             FOR UPDATE",

            [$tid, $sid]

        )->fetch(PDO::FETCH_ASSOC);

        if ($sport === false) {

            throw new DomainException(
                'ไม่พบรายการกีฬา',
                404
            );
        }


        // 4.2 Lock Match & Scoring Rules

        $match = $this->query(

            "SELECT
                m.match_id,
                m.match_code,
                m.stage_id,
                m.group_id,
                m.round_no,
                m.status AS match_status,
                m.purpose,
                m.starts_at,
                m.ends_at,
                m.updated_at AS match_updated_at,

                cs.name AS stage_name,
                cs.format AS stage_format,

                r.scoring_mode,
                r.lower_is_better,
                r.allow_draw,
                r.version_no

             FROM matches m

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

             WHERE m.tournament_id = ?
               AND m.tournament_sport_id = ?
               AND m.match_id = ?

             FOR UPDATE",

            $scope

        )->fetch(PDO::FETCH_ASSOC);

        if ($match === false) {

            throw new DomainException(
                'ไม่พบแมตช์การแข่งขัน',
                404
            );
        }

        $context = array_merge(

            $sport,

            $match,

            [
                'tournament_id' => $tid,

                'tournament_status' =>
                $actor['tournament_status'],
            ]
        );


        // 4.3 Lock Result Revisions

        $revisions = $this->query(

            "SELECT
                r.result_id,
                r.revision_no,
                r.status,
                r.entered_by_staff_id,
                r.corrected_by_staff_id,
                corrector_user.display_name AS corrected_by_name,
                r.note,
                r.submitted_at,
                r.approved_at,
                r.updated_at,

                s.user_id AS author_user_id,

                u.display_name AS author_name

             FROM match_results r

             JOIN tournament_staff s
               ON s.tournament_id = r.tournament_id
              AND s.staff_id = r.entered_by_staff_id

             JOIN users u
               ON u.user_id = s.user_id
              AND u.scope = s.scope

             LEFT JOIN tournament_staff corrector
               ON corrector.tournament_id = r.tournament_id
              AND corrector.staff_id = r.corrected_by_staff_id
             LEFT JOIN users corrector_user
               ON corrector_user.user_id = corrector.user_id AND corrector_user.scope = corrector.scope

             WHERE r.tournament_id = ?
               AND r.tournament_sport_id = ?
               AND r.match_id = ?

             ORDER BY r.revision_no DESC

             FOR UPDATE",

            $scope

        )->fetchAll(PDO::FETCH_ASSOC);

        $result = null;
        $sourceRevisionId = null;
        $replacementRevisionId = null;

        foreach ($revisions as $index => $revision) {

            if (
                (string) $revision['result_id']
                === $resultId
            ) {

                $result = $revision;
                if ($revision['corrected_by_staff_id'] !== null && isset($revisions[$index + 1])) {
                    $sourceRevisionId = (string) $revisions[$index + 1]['result_id'];
                }
                if (in_array($revision['status'], ['VOID', 'REJECTED'], true)
                    && isset($revisions[$index - 1]['corrected_by_staff_id'])) {
                    $replacementRevisionId = (string) $revisions[$index - 1]['result_id'];
                }

                break;
            }
        }

        // ร่างที่ยังไม่ส่งตรวจสอบ
        // ไม่ใช่ข้อมูลสำหรับหน้า Review

        if (
            $result === null
            || $result['status'] === 'DRAFT'
        ) {

            throw new DomainException(
                'ไม่พบผลการแข่งขันที่ส่งตรวจสอบแล้ว',
                404
            );
        }


        // 4.4 Read Participants

        $participants = $this->query(

            "SELECT
                p.participant_id,
                p.entry_id,
                p.slot_no,

                e.team_id,
                e.status AS entry_status,

                t.name AS team_name,
                t.color_hex,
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

             ORDER BY p.slot_no

             FOR UPDATE",

            $scope

        )->fetchAll(PDO::FETCH_ASSOC);


        // 4.5 Read Submitted Scores

        $lines = $this->query(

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


        // 4.6 Read Review History

        $reviews = $this->query(

            "SELECT
                rv.review_id,
                rv.reviewer_staff_id,
                rv.decision,
                rv.comment,
                rv.created_at,

                u.display_name AS reviewer_name

             FROM result_reviews rv

             JOIN tournament_staff s
               ON s.tournament_id = rv.tournament_id
              AND s.staff_id = rv.reviewer_staff_id

             JOIN users u
               ON u.user_id = s.user_id
              AND u.scope = s.scope

             WHERE rv.tournament_id = ?
               AND rv.tournament_sport_id = ?
               AND rv.match_id = ?
               AND rv.result_id = ?

             ORDER BY rv.review_id DESC

             FOR UPDATE",

            [...$scope, $resultId]

        )->fetchAll(PDO::FETCH_ASSOC);


        // 4.7 Review Readiness

        $blockers = [];

        if (
            (string) $revisions[0]['result_id']
            !== $resultId
        ) {

            $blockers[] =
                'ผลการแข่งขันนี้ไม่ใช่ Revision ล่าสุด';
        }

        if (
            $context['tournament_status'] !== 'ONGOING'
            || $context['sport_status'] !== 'ONGOING'
            || (int) $context['is_active'] !== 1
        ) {

            $blockers[] =
                'โครงการหรือกีฬาไม่ได้อยู่ในสถานะดำเนินการแข่งขัน';
        }

        if (
            (string) $result['entered_by_staff_id']
            === (string) $actor['staff_id']

            || (string) $result['author_user_id']
            === $uid
        ) {

            $blockers[] =
                'ไม่สามารถตรวจสอบผลของตนเองได้';
        }

        if (
            !in_array(
                $context['match_status'],
                ['SCHEDULED', 'LIVE', 'FINISHED'],
                true
            )
        ) {

            $blockers[] =
                'สถานะแมตช์ไม่รองรับการตรวจสอบผล';
        }

        foreach ($revisions as $revision) {

            if (
                (string) $revision['result_id']
                !== $resultId

                && in_array(
                    $revision['status'],
                    ['DRAFT', 'SUBMITTED', 'APPROVED'],
                    true
                )
            ) {

                $blockers[] =
                    'พบ Revision อื่นที่ยังมีผลใช้งาน';

                break;
            }
        }


        $canCorrectApproved = false;
        if ($blockers === [] && $context['stage_format'] === 'ROUND_ROBIN'
            && $result['status'] === 'APPROVED' && $context['match_status'] === 'FINISHED'
            && in_array('APPROVE', array_column($reviews, 'decision'), true)) {
            try {
                $this->assertScoreReviewContext($scope, $resultId, $context, $participants);
                $canCorrectApproved = $this->query(
                    'SELECT 1 FROM classification_evidence
                     WHERE tournament_id = ? AND tournament_sport_id = ?
                       AND source_match_id = ? AND source_result_id = ? LIMIT 1 FOR UPDATE',
                    [...$scope, $resultId]
                )->fetchColumn() === false;
            } catch (DomainException) {
                $canCorrectApproved = false;
            }
        }

        if ($result['status'] !== 'SUBMITTED') {
            $blockers[] = 'ผลการแข่งขันไม่ได้อยู่ในสถานะรอตรวจสอบ';
        }
        if ($reviews !== []) {
            $blockers[] = 'ผลการแข่งขันนี้มีประวัติการตรวจสอบแล้ว';
        }

        // 4.8 Approval Readiness
        // ผลที่ผิดกติกาสามารถส่งกลับแก้ไขได้
        // แต่ไม่สามารถอนุมัติได้

        $approvalError = null;
        $canCorrect = false;

        if ($blockers === []) {

            try {

                $this->assertScoreReviewContext($scope, $resultId, $context, $participants);
                $canCorrect = true;
                $this->assertStoredScores($context, $participants, $lines);
            } catch (DomainException $e) {

                $approvalError = $e->getMessage();
            }
        }


        return [

            'context' => $context,

            'result' => $result,

            'participants' => $participants,

            'result_lines' => $lines,

            'reviews' => $reviews,

            'review_blockers' => $blockers,

            'approval_error' => $approvalError,

            'can_review' => $blockers === [],
            'can_correct_score' => $canCorrect,
            'can_correct_approved_score' => $canCorrectApproved,
            'source_revision_id' => $sourceRevisionId,
            'replacement_revision_id' => $replacementRevisionId,

            'can_approve' =>
            $blockers === []
                && $approvalError === null,

            'result_version' =>
            (string) $result['updated_at'],

        ];
    }


    // ==========================================
    // 5. Validate Before Approval
    // ==========================================

    private function assertScoreReviewContext(
        array $scope,
        string $resultId,
        array $context,
        array $participants
    ): void {

        // ตรวจผลเฉพาะ SCORE / ROUND_ROBIN
        // ตามขอบเขต Score Processing ปัจจุบัน

        if (
            $context['scoring_mode'] !== 'SCORE'

            || !in_array($context['stage_format'], ['ROUND_ROBIN', 'KNOCKOUT'], true)
            || ($context['stage_format'] === 'KNOCKOUT' && ($context['group_id'] !== null || (int) $context['allow_draw'] !== 0))

            || $context['purpose'] !== 'COMPETITION'
        ) {

            throw new DomainException(
                'ยังไม่รองรับการอนุมัติผลรูปแบบนี้',
                409
            );
        }


        if ((new MatchScoreDependencies($this->pdo))->blocked($scope, $context, $participants, true)) {
            throw new DomainException('ทีมจากแมตช์ต้นทางยังไม่พร้อมหรือไม่ตรงกับผลที่อนุมัติ', 409);
        }

        // ไม่อนุมัติคะแนนย่อยที่ยังไม่มี Calculator

        if ($this->query(

            "SELECT 1

             FROM result_segments

             WHERE result_id = ?

             LIMIT 1 FOR UPDATE",

            [$resultId]

        )->fetchColumn() !== false) {

            throw new DomainException(
                'ผลการแข่งขันมีคะแนนย่อยที่ยังไม่รองรับ',
                409
            );
        }


        foreach ($participants as $participant) {

            if (
                $participant['entry_status'] !== 'CONFIRMED'

                || (int) $participant['team_is_active'] !== 1
            ) {

                throw new DomainException(
                    'ข้อมูลทีมที่เข้าร่วมแข่งขันไม่พร้อม',
                    409
                );
            }
        }


        if (count($participants) !== 2) {
            throw new DomainException('ต้องมีผู้แข่งขันครบสองทีม', 409);
        }
    }

    private function assertStoredScores(array $context, array $participants, array $lines): void
    {
        if (count($lines) !== 2) {

            throw new DomainException(
                'คะแนนการแข่งขันไม่ครบสองทีม',
                409
            );
        }


        // คำนวณผลซ้ำจากคะแนนที่ส่งตรวจสอบแล้ว
        // ไม่แก้ไขคะแนนเดิม

        $scores = [];

        $storedLines = [];

        foreach ($lines as $line) {

            $id = (string)
            $line['participant_id'];

            if (
                $line['score_value'] === null

                || $line['placement'] !== null
            ) {

                throw new DomainException(
                    'รูปแบบผลการแข่งขันไม่ถูกต้อง',
                    409
                );
            }

            $scores[$id] = (string)
            $line['score_value'];

            $storedLines[$id] = $line;
        }

        $calculator = new ScoreCalculator();

        $calculated = $calculator->calculate(

            $context,

            $participants,

            $scores
        );

        foreach ($calculated as $line) {

            $id = $line['participant_id'];

            $stored = $storedLines[$id] ?? null;

            if (
                $stored === null

                || $stored['outcome'] !== $line['outcome']
            ) {

                throw new DomainException(
                    'ผลแพ้ชนะไม่ตรงกับคะแนนและกติกาการแข่งขัน',
                    409
                );
            }
        }
    }


    // ==========================================
    // 6. Review Comment Validation
    // ==========================================

    private function normalizeComment(
        mixed $value,
        string $decision
    ): ?string {

        if ($value !== null) {

            if (
                !is_string($value)

                || strlen($value) > 4000

                || preg_match('//u', $value) !== 1
            ) {

                throw new DomainException(
                    'รูปแบบความคิดเห็นไม่ถูกต้อง',
                    422
                );
            }

            if (preg_match(
                '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F-\x9F]/u',
                $value
            ) === 1) {

                throw new DomainException(
                    'ความคิดเห็นมีอักขระที่ไม่รองรับ',
                    422
                );
            }

            $value = preg_replace(
                '/^\s+|\s+$/u',
                '',
                $value
            );

            if ($value === '') {
                $value = null;
            }
        }

        if (
            $value !== null

            && preg_match_all('/./us', $value) > 1000
        ) {

            throw new DomainException(
                'ความคิดเห็นต้องไม่เกิน 1,000 ตัวอักษร',
                422
            );
        }

        // การไม่อนุมัติต้องมีเหตุผลเสมอ

        if (
            $decision !== 'APPROVE'
            && $value === null
        ) {

            throw new DomainException(
                in_array($decision, ['CORRECT_AND_APPROVE', 'EMERGENCY_CORRECT_AND_APPROVE'], true)
                    ? 'กรุณาระบุเหตุผลที่แก้คะแนน'
                    : 'กรุณาระบุเหตุผลในการส่งกลับแก้ไข',
                422
            );
        }

        return $value;
    }


    // ==========================================
    // 7. Audit Log
    // ==========================================

    private function writeAudit(
        string $tid,
        string $uid,
        string $resultId,
        string $action,
        array $before,
        array $after
    ): void {

        $flags = JSON_THROW_ON_ERROR

            | JSON_UNESCAPED_UNICODE

            | JSON_UNESCAPED_SLASHES;

        $statement = $this->query(

            "INSERT INTO audit_logs (
                actor_user_id,
                tournament_id,
                action_code,
                entity_table,
                entity_key,
                before_json,
                after_json
             ) VALUES (
                ?, ?, ?,
                'match_results',
                ?, ?, ?
             )",

            [
                $uid,

                $tid,

                $action,

                $resultId,

                json_encode($before, $flags),

                json_encode($after, $flags),
            ]
        );

        if ($statement->rowCount() !== 1) {

            throw new RuntimeException(
                'Unable to write result review audit.'
            );
        }
    }


    // ==========================================
    // 8. Transaction Management
    // ==========================================

    private function transaction(
        callable $operation
    ): mixed {

        if ($this->pdo->inTransaction()) {

            throw new RuntimeException(
                'Unexpected active transaction.'
            );
        }

        $this->pdo->beginTransaction();

        try {

            $result = $operation();

            $this->pdo->commit();

            return $result;
        } catch (Throwable $e) {

            if ($this->pdo->inTransaction()) {

                $this->pdo->rollBack();
            }

            throw $e;
        }
    }


    // ==========================================
    // 9. ID Validation
    // ==========================================

    private function assertId(
        string $id
    ): void {

        if (

            preg_match(
                '/\A[1-9][0-9]{0,19}\z/',
                $id
            ) !== 1

            || (
                strlen($id) === 20

                && strcmp(
                    $id,
                    '18446744073709551615'
                ) > 0
            )
        ) {

            throw new DomainException(
                'รหัสอ้างอิงไม่ถูกต้อง',
                422
            );
        }
    }


    // ==========================================
    // 10. Database Query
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
