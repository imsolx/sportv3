<?php

declare(strict_types=1);

namespace App\Repositories;

use DomainException;
use PDO;
use PDOStatement;
use Throwable;

/**
 * Phase 3.8.1 — Result Management
 *
 * หน้าที่:
 * - อ่านบริบทของแมตช์สำหรับบันทึกผล
 * - ตรวจสอบ RBAC และ Assignment
 * - อ่านผู้เข้าแข่งขันและกติกา
 * - อ่าน Revision ของผลการแข่งขัน
 * - ตรวจสอบความพร้อมก่อนบันทึกคะแนน
 *
 * Read-only Foundation
 * ยังไม่มีการเขียนข้อมูลผลการแข่งขัน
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
    // 2. Authorization & Match Context
    // ==========================================

    private function readContext(
        string $tid,
        string $uid,
        string $sid,
        string $mid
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

             LIMIT 1",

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
        array $scope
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

             ORDER BY p.slot_no',

            $scope

        )->fetchAll(PDO::FETCH_ASSOC);
    }


    // ==========================================
    // 4. Read Result Revisions
    // ==========================================

    private function readRevisions(
        array $scope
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

             ORDER BY revision_no DESC',

            $scope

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
            || !in_array(
                $context['stage_format'],
                ['ROUND_ROBIN', 'KNOCKOUT'],
                true
            )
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
