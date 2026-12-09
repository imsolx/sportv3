<?php

declare(strict_types=1);

namespace App\Repositories;

use DomainException;
use PDO;
use PDOStatement;
use Throwable;

/**
 * Standings Management — Repository Layer
 *
 * - ตรวจสิทธิ์ระดับ Tournament และ Sport
 * - อ่าน Stage, Group และ Entries
 * - อ่านเฉพาะผลการแข่งขัน APPROVED
 * - เตรียมข้อมูลสำหรับ StandingsCalculator
 * - ใช้ Read-only Transaction
 */
final class TournamentStandingsRepository
{
    public function __construct(private PDO $pdo) {}


    // ==========================================
    // 1. Read Standings Context
    // ==========================================

    public function read(
        string $tid,
        string $uid,
        ?string $sid = null,
        ?string $stageId = null,
        ?string $groupId = null
    ): array {

        foreach ([$tid, $uid, $sid, $stageId, $groupId] as $id) {

            if ($id !== null) {
                $this->assertId($id);
            }
        }

        if (
            ($stageId !== null && $sid === null)
            || ($groupId !== null && $stageId === null)
        ) {

            throw new DomainException(
                'กรุณาระบุกีฬาและรอบการแข่งขันให้ครบถ้วน',
                422
            );
        }

        return $this->snapshot(
            function () use (
                $tid,
                $uid,
                $sid,
                $stageId,
                $groupId
            ): array {

                // 1.1 Authorization

                $actor = $this->guard($tid, $uid);


                // 1.2 Sport Selection

                $sports = $this->readSports(
                    $tid,
                    $actor
                );

                $sport = $this->selectRow(
                    $sports,
                    'tournament_sport_id',
                    $sid,
                    'ไม่พบกีฬาหรือไม่มีสิทธิ์เข้าถึง',
                    403
                );


                // เตรียมโครงสร้างสำหรับ Empty State

                $data = [

                    'actor' => $actor,

                    'sports' => $sports,
                    'sport' => $sport,

                    'selected_sport_id' => null,
                    'selected_stage_id' => null,
                    'selected_group_id' => null,

                    'stages' => [],
                    'stage' => null,

                    'groups' => [],
                    'group' => null,

                    'context' => null,

                    'entries' => [],
                    'matches' => [],
                ];

                if ($sport === null) {
                    return $data;
                }

                $selectedSportId =
                    (string) $sport['tournament_sport_id'];

                $data['selected_sport_id'] =
                    $selectedSportId;


                // 1.3 Stage Selection

                $stages = $this->readStages(
                    $tid,
                    $selectedSportId
                );

                $stage = $this->selectRow(
                    $stages,
                    'stage_id',
                    $stageId,
                    'ไม่พบรอบการแข่งขันที่รองรับตารางอันดับ'
                );

                $data['stages'] = $stages;
                $data['stage'] = $stage;

                if ($stage === null) {
                    return $data;
                }

                $selectedStageId =
                    (string) $stage['stage_id'];

                $data['selected_stage_id'] =
                    $selectedStageId;


                // 1.4 Group Selection

                $groups = $this->readGroups(
                    $tid,
                    $selectedSportId,
                    $selectedStageId
                );

                $group = $this->selectRow(
                    $groups,
                    'group_id',
                    $groupId,
                    'ไม่พบกลุ่มการแข่งขัน'
                );

                $selectedGroupId = $group === null

                    ? null

                    : (string) $group['group_id'];

                $data['groups'] = $groups;
                $data['group'] = $group;

                $data['selected_group_id'] =
                    $selectedGroupId;


                // ตรวจข้อมูลของรอบแบ่งกลุ่ม

                if ($groups !== []) {

                    $this->assertGroupedStage(
                        $tid,
                        $selectedSportId,
                        $selectedStageId
                    );
                }


                // 1.5 Calculator Context

                $context = [

                    'tournament_id' => $tid,

                    'tournament_sport_id' =>
                    $selectedSportId,

                    'stage_id' =>
                    $selectedStageId,

                    'group_id' =>
                    $selectedGroupId,

                    'stage_format' =>
                    $stage['stage_format'],

                    'stage_name' =>
                    $stage['stage_name'],

                    'sport_name' =>
                    $sport['display_name'],

                    'group_name' =>
                    $group['group_name'] ?? null,
                ];


                // 1.6 Read Standings Source Data

                $data['context'] = $context;

                $data['entries'] =
                    $this->readEntries($context);

                $data['matches'] =
                    $this->readMatches($context);

                return $data;
            }
        );
    }


    // ==========================================
    // 2. Tournament Authorization
    // ==========================================

    private function guard(
        string $tid,
        string $uid
    ): array {

        $actor = $this->query(

            "SELECT
                s.staff_id,
                s.user_id,
                s.role_code,

                t.status AS tournament_status

             FROM tournament_staff s

             JOIN users u
               ON u.user_id = s.user_id
              AND u.scope = s.scope

             JOIN tournaments t
               ON t.tournament_id = s.tournament_id

             JOIN role_permissions rp
               ON rp.role_code = s.role_code
              AND rp.scope = s.scope

             WHERE s.tournament_id = ?

               AND s.user_id = ?

               AND s.scope = 'TOURNAMENT'

               AND s.status = 'ACTIVE'

               AND u.status = 'ACTIVE'

               AND s.role_code IN (
                   'OPERATION_ADMIN',
                   'SPORT_MANAGER'
               )

               AND rp.permission_code =
                   'tournament.competition.manage'

             LIMIT 1",

            [$tid, $uid]

        )->fetch(PDO::FETCH_ASSOC);

        if ($actor === false) {

            throw new DomainException(
                'ไม่มีสิทธิ์ดูตารางอันดับของโครงการนี้',
                403
            );
        }

        return $actor;
    }


    // ==========================================
    // 3. Read Available Sports
    // ==========================================

    private function readSports(
        string $tid,
        array $actor
    ): array {

        $sql =

            "SELECT
                ts.tournament_sport_id,
                ts.tournament_id,
                ts.sport_id,
                ts.display_name,
                ts.category_label,
                ts.is_active,
                ts.competition_status,

                s.name_th AS sport_name_th

             FROM tournament_sports ts

             JOIN sports s
               ON s.sport_id = ts.sport_id

             WHERE ts.tournament_id = ?";

        $params = [$tid];


        // Sport Manager เห็นเฉพาะกีฬาที่รับผิดชอบ

        if ($actor['role_code'] === 'SPORT_MANAGER') {

            $sql .=

                " AND EXISTS (

                    SELECT 1

                    FROM sport_staff_assignments a

                    WHERE a.tournament_id =
                          ts.tournament_id

                      AND a.tournament_sport_id =
                          ts.tournament_sport_id

                      AND a.staff_id = ?

                      AND a.duty = 'MANAGER'
                )";

            $params[] = $actor['staff_id'];
        }

        $sql .=

            " ORDER BY
                s.name_th,
                ts.display_name,
                ts.tournament_sport_id";

        return $this->query(
            $sql,
            $params

        )->fetchAll(PDO::FETCH_ASSOC);
    }


    // ==========================================
    // 4. Read Competition Stages
    // ==========================================

    private function readStages(
        string $tid,
        string $sid
    ): array {

        // MVP รองรับเฉพาะ ROUND_ROBIN
        // ตรวจ scoring_mode ของแมตช์ใน Calculator

        return $this->query(

            "SELECT
                stage_id,
                tournament_id,
                tournament_sport_id,

                name AS stage_name,

                format AS stage_format,

                sort_order

             FROM competition_stages

             WHERE tournament_id = ?

               AND tournament_sport_id = ?

               AND format = 'ROUND_ROBIN'

             ORDER BY sort_order, stage_id",

            [$tid, $sid]

        )->fetchAll(PDO::FETCH_ASSOC);
    }


    // ==========================================
    // 5. Read Competition Groups
    // ==========================================

    private function readGroups(
        string $tid,
        string $sid,
        string $stageId
    ): array {

        return $this->query(

            "SELECT
                group_id,
                tournament_id,
                tournament_sport_id,
                stage_id,

                name AS group_name

             FROM competition_groups

             WHERE tournament_id = ?

               AND tournament_sport_id = ?

               AND stage_id = ?

             ORDER BY name, group_id",

            [$tid, $sid, $stageId]

        )->fetchAll(PDO::FETCH_ASSOC);
    }


    // ==========================================
    // 6. Validate Grouped Stage
    // ==========================================

    private function assertGroupedStage(
        string $tid,
        string $sid,
        string $stageId
    ): void {

        // ป้องกันทีมในรอบที่ยังไม่ได้อยู่ในกลุ่ม

        $unassignedEntry = $this->query(

            "SELECT 1

             FROM stage_entries se

             LEFT JOIN group_entries ge
               ON ge.tournament_id = se.tournament_id

              AND ge.tournament_sport_id =
                  se.tournament_sport_id

              AND ge.stage_id = se.stage_id

              AND ge.entry_id = se.entry_id

             WHERE se.tournament_id = ?

               AND se.tournament_sport_id = ?

               AND se.stage_id = ?

               AND ge.entry_id IS NULL

             LIMIT 1",

            [$tid, $sid, $stageId]

        )->fetchColumn();

        if ($unassignedEntry !== false) {

            throw new DomainException(
                'พบทีมที่ยังไม่ได้กำหนดกลุ่มการแข่งขัน',
                409
            );
        }


        // ป้องกันแมตช์ที่ตกหล่นจากกลุ่ม

        $ungroupedMatch = $this->query(

            "SELECT 1

             FROM matches

             WHERE tournament_id = ?

               AND tournament_sport_id = ?

               AND stage_id = ?

               AND group_id IS NULL

               AND (
                   status <> 'CANCELLED'

                   OR EXISTS (
                       SELECT 1
                       FROM match_results r
                       WHERE r.match_id = matches.match_id
                         AND r.tournament_id =
                             matches.tournament_id
                         AND r.tournament_sport_id =
                             matches.tournament_sport_id
                         AND r.status = 'APPROVED'
                   )
               )

             LIMIT 1",

            [$tid, $sid, $stageId]

        )->fetchColumn();

        if ($ungroupedMatch !== false) {

            throw new DomainException(
                'พบแมตช์ที่ไม่มีข้อมูลกลุ่มการแข่งขัน',
                409
            );
        }
    }


    // ==========================================
    // 7. Read Stage / Group Entries
    // ==========================================

    private function readEntries(
        array $context
    ): array {

        // เริ่มจาก stage_entries
        // เพื่อให้แสดงทีมที่ยังไม่ได้แข่งขันด้วย

        return $this->query(

            "SELECT
                se.tournament_id,
                se.tournament_sport_id,
                se.stage_id,

                ge.group_id,

                e.entry_id,
                e.team_id,
                e.entry_code,
                e.display_name,

                e.status AS entry_status,

                t.name AS team_name,

                t.color_hex,

                t.logo_asset_id,

                t.is_active AS team_is_active

             FROM stage_entries se

             JOIN team_sport_entries e
               ON e.tournament_id = se.tournament_id

              AND e.tournament_sport_id =
                  se.tournament_sport_id

              AND e.entry_id = se.entry_id

             JOIN teams t
               ON t.tournament_id = e.tournament_id

              AND t.team_id = e.team_id

             LEFT JOIN group_entries ge
               ON ge.tournament_id = se.tournament_id

              AND ge.tournament_sport_id =
                  se.tournament_sport_id

              AND ge.stage_id = se.stage_id

              AND ge.entry_id = se.entry_id

             WHERE se.tournament_id = ?

               AND se.tournament_sport_id = ?

               AND se.stage_id = ?

               AND ge.group_id <=> ?

             ORDER BY e.entry_id",

            $this->scopeParams($context)

        )->fetchAll(PDO::FETCH_ASSOC);
    }


    // ==========================================
    // 8. Read Matches & Approved Results
    // ==========================================

    private function readMatches(
        array $context
    ): array {

        // LEFT JOIN เฉพาะผล APPROVED
        // แมตช์ที่ยังไม่อนุมัติจะมี result_id = NULL

        $matches = $this->query(

            "SELECT
                m.tournament_id,
                m.tournament_sport_id,
                m.stage_id,
                m.group_id,

                m.match_id,
                m.match_code,
                m.round_no,
                m.purpose,

                m.status AS match_status,

                m.rule_id,

                sr.version_no,
                sr.scoring_mode,
                sr.lower_is_better,
                sr.allow_draw,

                sr.win_points,
                sr.draw_points,
                sr.loss_points,

                r.result_id,
                r.revision_no,

                r.status AS result_status,

                r.approved_at

             FROM matches m

             JOIN sport_rules sr
               ON sr.tournament_id = m.tournament_id

              AND sr.tournament_sport_id =
                  m.tournament_sport_id

              AND sr.rule_id = m.rule_id

             LEFT JOIN match_results r
               ON r.tournament_id = m.tournament_id

              AND r.tournament_sport_id =
                  m.tournament_sport_id

              AND r.match_id = m.match_id

              AND r.status = 'APPROVED'

             WHERE m.tournament_id = ?

               AND m.tournament_sport_id = ?

               AND m.stage_id = ?

               AND m.group_id <=> ?

             ORDER BY m.round_no, m.match_id",

            $this->scopeParams($context)

        )->fetchAll(PDO::FETCH_ASSOC);


        // เตรียมหนึ่งรายการต่อ Match ID

        $indexed = [];

        foreach ($matches as $match) {

            $mid = (string) $match['match_id'];

            if (isset($indexed[$mid])) {

                throw new DomainException(
                    'พบข้อมูลผลการแข่งขันซ้ำในแมตช์เดียวกัน',
                    409
                );
            }

            $match['participants'] = [];
            $match['result_lines'] = [];

            $indexed[$mid] = $match;
        }

        if ($indexed === []) {
            return [];
        }


        // ======================================
        // 8.1 Read Approved Participants & Lines
        // ======================================

        $details = $this->query(

            "SELECT
                p.match_id,
                p.participant_id,
                p.entry_id,
                p.slot_no,

                r.result_id,

                rl.participant_id
                    AS line_participant_id,

                rl.score_value,
                rl.outcome,
                rl.placement

             FROM matches m

             JOIN match_results r
               ON r.tournament_id = m.tournament_id

              AND r.tournament_sport_id =
                  m.tournament_sport_id

              AND r.match_id = m.match_id

              AND r.status = 'APPROVED'

             JOIN match_participants p
               ON p.tournament_id = m.tournament_id

              AND p.tournament_sport_id =
                  m.tournament_sport_id

              AND p.stage_id = m.stage_id

              AND p.match_id = m.match_id

             LEFT JOIN result_lines rl
               ON rl.tournament_id = r.tournament_id

              AND rl.tournament_sport_id =
                  r.tournament_sport_id

              AND rl.match_id = r.match_id

              AND rl.result_id = r.result_id

              AND rl.participant_id =
                  p.participant_id

             WHERE m.tournament_id = ?

               AND m.tournament_sport_id = ?

               AND m.stage_id = ?

               AND m.group_id <=> ?

             ORDER BY p.match_id, p.slot_no",

            $this->scopeParams($context)

        )->fetchAll(PDO::FETCH_ASSOC);


        // ======================================
        // 8.2 Build Calculator Input
        // ======================================

        foreach ($details as $detail) {

            $mid = (string) $detail['match_id'];

            if (
                !isset($indexed[$mid])

                || (string) $indexed[$mid]['result_id']
                !== (string) $detail['result_id']
            ) {

                throw new DomainException(
                    'ข้อมูลผลการแข่งขันไม่สอดคล้องกัน',
                    409
                );
            }

            $indexed[$mid]['participants'][] = [

                'participant_id' =>
                (string) $detail['participant_id'],

                'entry_id' =>
                (string) $detail['entry_id'],

                'slot_no' =>
                $detail['slot_no'],
            ];


            // หากไม่มี Result Line
            // Calculator จะตรวจพบว่าข้อมูลไม่ครบ

            if ($detail['line_participant_id'] !== null) {

                $indexed[$mid]['result_lines'][] = [

                    'result_id' =>
                    (string) $detail['result_id'],

                    'participant_id' =>
                    (string) $detail['line_participant_id'],

                    'score_value' =>
                    $detail['score_value'],

                    'outcome' =>
                    $detail['outcome'],

                    'placement' =>
                    $detail['placement'],
                ];
            }
        }

        return array_values($indexed);
    }


    // ==========================================
    // 9. Selection Helper
    // ==========================================

    private function selectRow(
        array $rows,
        string $key,
        ?string $selectedId,
        string $message,
        int $errorCode = 404
    ): ?array {

        // ไม่ระบุ ID ให้เลือกข้อมูลรายการแรก

        if ($selectedId === null) {
            return $rows[0] ?? null;
        }

        foreach ($rows as $row) {

            if ((string) $row[$key] === $selectedId) {
                return $row;
            }
        }

        throw new DomainException(
            $message,
            $errorCode
        );
    }


    // ==========================================
    // 10. Scope Parameters
    // ==========================================

    private function scopeParams(
        array $context
    ): array {

        return [

            $context['tournament_id'],

            $context['tournament_sport_id'],

            $context['stage_id'],

            $context['group_id'],
        ];
    }


    // ==========================================
    // 11. Read-only Database Snapshot
    // ==========================================

    private function snapshot(
        callable $operation
    ): array {

        // Repository ต้องควบคุม Transaction ของตัวเอง
        // เพื่อให้ข้อมูลทุก Query มาจาก Snapshot เดียวกัน

        if ($this->pdo->inTransaction()) {

            throw new DomainException(
                'ไม่สามารถเปิด Standings Snapshot ซ้อนกันได้',
                409
            );
        }

        // ใช้กับ Transaction ถัดไปเท่านั้น
        // ไม่เปลี่ยน Isolation Level ของ Session ถาวร

        $this->pdo->exec(
            'SET TRANSACTION
             ISOLATION LEVEL REPEATABLE READ,
             READ ONLY'
        );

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
    // 12. ID Validation
    // ==========================================

    private function assertId(
        string $id
    ): void {

        if (

            !preg_match(
                '/\A[1-9][0-9]{0,19}\z/',
                $id
            )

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
    // 13. Prepared Statement
    // ==========================================

    private function query(
        string $sql,
        array $params = []
    ): PDOStatement {

        $statement = $this->pdo->prepare($sql);

        $statement->execute($params);

        return $statement;
    }
}
