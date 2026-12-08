<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\CompetitionSchedule;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use PDO;

trait CompetitionMatchOperations
{

    /**
     * อ่านรายการแมตช์ที่ได้รับมอบหมาย
     *
     * - ตรวจสอบสิทธิ์ Match Official
     * - อ่านข้อมูลการแข่งขันและทีม
     * - ตรวจสอบหน้าที่สำหรับเปิดหน้าบันทึกผล
     *
     * ใช้สำหรับ Assigned Matches และ Result Management
     */
    public function readAssignedMatches(
        string $tid,
        string $uid,
        ?string $sid
    ): array {

        // ==========================================
        // 1. ตรวจสอบสิทธิ์ระดับโครงการ
        // ==========================================

        $staff = $this->query(

            "SELECT s.staff_id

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
           AND s.role_code = 'MATCH_OFFICIAL'
           AND s.status = 'ACTIVE'
           AND u.status = 'ACTIVE'
           AND rp.permission_code =
               'tournament.results.write'

         LIMIT 1",

            [$tid, $uid]

        )->fetchColumn();

        if ($staff === false) {

            throw new DomainException(
                'ไม่มีสิทธิ์ดูแมตช์ที่ได้รับมอบหมาย',
                403
            );
        }


        // ==========================================
        // 2. กำหนดขอบเขตรายการกีฬา
        // ==========================================

        $sport = $sid === null

            ? ''

            : ' AND m.tournament_sport_id = ?';


        $params = [

            $tid,

            $staff,

            $uid,

        ];

        if ($sid !== null) {

            $params[] = $sid;
        }


        // ==========================================
        // 3. อ่านข้อมูลแมตช์ที่ได้รับมอบหมาย
        // ==========================================

        return $this->query(

            "SELECT

            m.match_id,

            m.tournament_id,

            m.tournament_sport_id,

            m.match_code,

            m.round_no,

            m.starts_at,

            m.ends_at,

            m.status,

            cs.name AS stage_name,

            ts.display_name AS sport_name,

            v.name AS venue_name,

            r.scoring_mode,

            t.name AS team_name,

            p.slot_no,

            p.lane_label,


            -- ตรวจสอบหน้าที่สำหรับเข้าหน้าบันทึกผล

            EXISTS (

                SELECT 1

                FROM match_officials mo

                JOIN sport_staff_assignments a

                  ON a.tournament_id =
                     mo.tournament_id

                 AND a.tournament_sport_id =
                     mo.tournament_sport_id

                 AND a.staff_id = mo.staff_id

                 AND a.duty = mo.duty

                WHERE mo.tournament_id =
                      m.tournament_id

                  AND mo.tournament_sport_id =
                      m.tournament_sport_id

                  AND mo.match_id = m.match_id

                  AND mo.staff_id = s.staff_id

                  AND mo.duty IN (
                      'SCORER',
                      'REFEREE'
                  )

            ) AS can_open_result


         FROM matches m


         -- ตรวจสอบสมาชิกและสิทธิ์ซ้ำ

         JOIN tournament_staff s

           ON s.tournament_id = m.tournament_id

         JOIN users u

           ON u.user_id = s.user_id

          AND u.scope = s.scope

         JOIN role_permissions rp

           ON rp.role_code = s.role_code

          AND rp.scope = s.scope


         -- ข้อมูลรอบการแข่งขัน

         JOIN competition_stages cs

           ON cs.tournament_id =
              m.tournament_id

          AND cs.tournament_sport_id =
              m.tournament_sport_id

          AND cs.stage_id = m.stage_id


         -- ข้อมูลกีฬา

         JOIN tournament_sports ts

           ON ts.tournament_id =
              m.tournament_id

          AND ts.tournament_sport_id =
              m.tournament_sport_id


         -- ใช้กติกาที่ผูกกับแมตช์จริง

         JOIN sport_rules r

           ON r.tournament_id =
              m.tournament_id

          AND r.tournament_sport_id =
              m.tournament_sport_id

          AND r.rule_id = m.rule_id


         -- ข้อมูลสนาม

         LEFT JOIN venues v

           ON v.tournament_id =
              m.tournament_id

          AND v.venue_id = m.venue_id


         -- ข้อมูลผู้เข้าร่วมแมตช์

         LEFT JOIN match_participants p

           ON p.tournament_id =
              m.tournament_id

          AND p.tournament_sport_id =
              m.tournament_sport_id

          AND p.stage_id = m.stage_id

          AND p.match_id = m.match_id


         -- ข้อมูลการเข้าร่วมกีฬา

         LEFT JOIN team_sport_entries e

           ON e.tournament_id =
              p.tournament_id

          AND e.tournament_sport_id =
              p.tournament_sport_id

          AND e.entry_id = p.entry_id


         -- ข้อมูลทีม

         LEFT JOIN teams t

           ON t.tournament_id =
              e.tournament_id

          AND t.team_id = e.team_id


         WHERE m.tournament_id = ?

           AND s.staff_id = ?

           AND s.user_id = ?

           AND s.scope = 'TOURNAMENT'

           AND s.role_code = 'MATCH_OFFICIAL'

           AND s.status = 'ACTIVE'

           AND u.status = 'ACTIVE'

           AND rp.permission_code =
               'tournament.results.write'


           -- แสดงเฉพาะแมตช์ที่ได้รับมอบหมาย

           AND EXISTS (

               SELECT 1

               FROM match_officials o

               WHERE o.tournament_id =
                     m.tournament_id

                 AND o.tournament_sport_id =
                     m.tournament_sport_id

                 AND o.match_id = m.match_id

                 AND o.staff_id = s.staff_id

           )


         $sport


         ORDER BY

             m.starts_at IS NULL,

             m.starts_at,

             m.match_id,

             p.slot_no",

            $params

        )->fetchAll(PDO::FETCH_ASSOC);
    }

    private function matchOperationsData(string $tid, string $sid): array
    {
        $scope = [$tid, $sid];
        return [
            'venues' => $this->query('SELECT venue_id, name FROM venues WHERE tournament_id = ? AND is_active = 1 ORDER BY name', [$tid])->fetchAll(),
            'eligible_officials' => $this->query(
                "SELECT a.staff_id, a.duty, u.display_name FROM sport_staff_assignments a
                 JOIN tournament_staff s ON s.tournament_id = a.tournament_id AND s.staff_id = a.staff_id
                 JOIN users u ON u.user_id = s.user_id AND u.scope = s.scope
                 WHERE a.tournament_id = ? AND a.tournament_sport_id = ?
                   AND s.status = 'ACTIVE' AND u.status = 'ACTIVE' AND s.role_code = 'MATCH_OFFICIAL'
                   AND EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.scope = s.scope
                     AND rp.role_code = s.role_code AND rp.permission_code = 'tournament.results.write')
                 ORDER BY u.display_name, a.duty", $scope
            )->fetchAll(),
            'officials' => $this->query(
                "SELECT o.match_id, o.staff_id, o.duty, u.display_name,
                    (s.scope = 'TOURNAMENT' AND s.role_code = 'MATCH_OFFICIAL'
                     AND s.status = 'ACTIVE' AND u.status = 'ACTIVE'
                     AND o.duty IN ('SCORER', 'REFEREE')
                     AND EXISTS (SELECT 1 FROM sport_staff_assignments a
                         WHERE a.tournament_id = o.tournament_id AND a.tournament_sport_id = o.tournament_sport_id
                           AND a.staff_id = o.staff_id AND a.duty = o.duty)
                     AND EXISTS (SELECT 1 FROM role_permissions rp
                         WHERE rp.scope = s.scope AND rp.role_code = s.role_code
                           AND rp.permission_code = 'tournament.results.write')) AS can_record
                 FROM match_officials o
                 JOIN tournament_staff s ON s.tournament_id = o.tournament_id AND s.staff_id = o.staff_id
                 JOIN users u ON u.user_id = s.user_id AND u.scope = s.scope
                 WHERE o.tournament_id = ? AND o.tournament_sport_id = ? ORDER BY u.display_name, o.duty", $scope
            )->fetchAll(),
            'dependencies' => $this->query(
                'SELECT source_match_id, target_match_id, target_slot, source_outcome FROM match_dependencies
                 WHERE tournament_id = ? AND tournament_sport_id = ? ORDER BY target_slot', $scope
            )->fetchAll(),
            'bracket_metadata' => $this->query(
                "SELECT s.stage_id, a.after_json FROM competition_stages s
                 JOIN audit_logs a ON a.tournament_id = s.tournament_id
                 AND a.entity_key = CAST(s.stage_id AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_unicode_ci
                 AND a.entity_table = 'competition_stages' AND a.action_code = 'tournament.stage.plan.created'
                 AND a.audit_id = (SELECT MAX(latest.audit_id) FROM audit_logs latest
                     WHERE latest.tournament_id = a.tournament_id AND latest.entity_table = a.entity_table
                       AND latest.entity_key = a.entity_key AND latest.action_code = a.action_code)
                 WHERE s.tournament_id = ? AND s.tournament_sport_id = ? AND s.format = 'KNOCKOUT'", $scope
            )->fetchAll(),
        ];
    }

    public function createVenue(string $tid, string $sid, string $uid, string $name): string
    {
        return $this->transaction(function () use ($tid, $sid, $uid, $name): string {
            $actor = $this->guard($tid, $uid);
            $this->sport($tid, $sid, $actor, true);
            if ($actor['role_code'] !== 'OPERATION_ADMIN') {
                throw new DomainException('ให้ผู้จัดการโครงการเพิ่มสนามแข่งขัน', 403);
            }
            if ($this->query('SELECT 1 FROM venues WHERE tournament_id = ? AND name = ? FOR UPDATE', [$tid, $name])->fetchColumn()) {
                throw new DomainException('มีสนามชื่อนี้แล้ว', 409);
            }
            $this->query('INSERT INTO venues (tournament_id, name) VALUES (?, ?)', [$tid, $name]);
            $venueId = (string) $this->pdo->lastInsertId();
            $this->audit($tid, $uid, 'tournament.venue.created', 'venues', $venueId, ['name' => $name]);
            return $venueId;
        });
    }

    public function manageMatch(string $tid, string $sid, string $uid, string $mid, string $version, string $action, array $values): void
    {
        $this->transaction(function () use ($tid, $sid, $uid, $mid, $version, $action, $values): void {
            $actor = $this->guard($tid, $uid);
            $this->sport($tid, $sid, $actor, true);
            $this->applyMatchOperation($tid, $sid, $uid, $mid, $version, $action, $values);
        });
    }

    public function scheduleMatch(
        string $tid,
        string $sid,
        string $uid,
        string $mid,
        string $version,
        array $proposal,
        bool $preview
    ): array {
        return $this->transaction(function () use ($tid, $sid, $uid, $mid, $version, $proposal, $preview): array {
            $actor = $this->guard($tid, $uid);
            $this->sport($tid, $sid, $actor, true);
            return $this->applyMatchOperation($tid, $sid, $uid, $mid, $version, 'schedule_match', $proposal, $preview);
        }, $preview);
    }

    /**
     * @param list<array{id: string, version: string, values: array}> $operations
     * @return list<array{id: string, error: ?string}>
     */
    public function manageMatches(
        string $tid,
        string $sid,
        string $uid,
        string $action,
        array $operations,
        bool $preview
    ): array {
        return $this->transaction(function () use ($tid, $sid, $uid, $action, $operations, $preview): array {
            // Serialize competition changes across all sports before checking each row.
            $actor = $this->guard($tid, $uid);
            $this->sport($tid, $sid, $actor, true);
            $results = [];
            foreach ($operations as $operation) {
                $id = $operation['id'];
                $error = null;
                try {
                    $this->applyMatchOperation(
                        $tid, $sid, $uid, $id, $operation['version'], $action, $operation['values'], $preview, true
                    );
                } catch (DomainException $exception) {
                    $error = $exception->getMessage();
                    if (!$preview) {
                        throw new DomainException(
                            'แมตช์ #' . $id . ' · ' . $error,
                            $exception->getCode(),
                            $exception
                        );
                    }
                }
                $results[] = ['id' => $id, 'error' => $error];
            }
            return $results;
        }, $preview);
    }

    private function applyMatchOperation(
        string $tid,
        string $sid,
        string $uid,
        string $mid,
        string $version,
        string $action,
        array $values,
        bool $preview = false,
        bool $bulk = false
    ): ?array {
        $scope = [$tid, $sid, $mid];
        $match = $this->query(
            'SELECT * FROM matches WHERE tournament_id = ? AND tournament_sport_id = ? AND match_id = ? FOR UPDATE',
            $scope
        )->fetch(PDO::FETCH_ASSOC);
        if (!$match) {
            throw new DomainException('ไม่พบแมตช์ในรายการนี้', 404);
        }
        if ($match['updated_at'] !== $version || !in_array($match['status'], ['DRAFT', 'SCHEDULED'], true)
            || $match['purpose'] !== 'COMPETITION'
            || $this->query('SELECT 1 FROM match_results WHERE match_id = ? LIMIT 1 FOR UPDATE', [$mid])->fetchColumn()) {
            throw new DomainException('แมตช์ถูกเปลี่ยนหรือมีประวัติการแข่งขัน กรุณาโหลดหน้าใหม่', 409);
        }

        if ($action === 'swap_match_sides') {
            $this->swapRoundRobinSides($tid, $sid, $uid, $mid, (string) $match['stage_id']);
            return null;
        }

        if ($action === 'schedule_match' || $action === 'unschedule_match') {
            if ($bulk && ($match['status'] !== 'DRAFT' || $match['starts_at'] !== null || $match['ends_at'] !== null)) {
                throw new DomainException('แมตช์นี้มีตารางแล้ว กรุณาแก้ไขทีละแมตช์', 409);
            }
            $proposal = $action === 'schedule_match' ? $this->validateSchedule($tid, $match, $values) : null;
            [$start, $end, $venue] = $proposal['values'] ?? [null, null, null];
            $status = $start === null ? 'DRAFT' : 'SCHEDULED';
            $this->query('UPDATE matches SET starts_at = ?, ends_at = ?, venue_id = ?, status = ?,
                          updated_at = GREATEST(UTC_TIMESTAMP(6), TIMESTAMPADD(MICROSECOND, 1, updated_at))
                          WHERE tournament_id = ? AND tournament_sport_id = ? AND match_id = ?',
                [$start, $end, $venue, $status, ...$scope]);
            if (!$preview) {
                $this->audit($tid, $uid, 'tournament.match.' . $action, 'matches', $mid, [
                    'starts_at' => $start, 'ends_at' => $end, 'venue_id' => $venue, 'status' => $status,
                    'previous' => array_intersect_key($match, array_flip(['starts_at', 'ends_at', 'venue_id', 'status'])),
                ]);
            }
            return $proposal['review'] ?? null;
        }

        [$staff, $duty, $oldStaff, $oldDuty] = $values;
        if ($action === 'assign_official') {
            $valid = $this->query("SELECT a.staff_id FROM sport_staff_assignments a
                JOIN tournament_staff s ON s.tournament_id = a.tournament_id AND s.staff_id = a.staff_id
                JOIN users u ON u.user_id = s.user_id AND u.scope = s.scope
                JOIN role_permissions rp ON rp.role_code = s.role_code AND rp.scope = s.scope
                  AND rp.permission_code = 'tournament.results.write'
                WHERE a.tournament_id = ? AND a.tournament_sport_id = ? AND a.staff_id = ? AND a.duty = ?
                AND s.status = 'ACTIVE' AND u.status = 'ACTIVE' AND s.role_code = 'MATCH_OFFICIAL' FOR UPDATE",
                [$tid, $sid, $staff, $duty])->fetchColumn();
            if ($valid === false) {
                throw new DomainException('เจ้าหน้าที่หรือหน้าที่อยู่นอกขอบเขตรายการนี้', 422);
            }
            if ($match['starts_at'] !== null && $match['ends_at'] !== null) {
                $this->checkOfficialConflict($tid, $mid, $match['starts_at'], $match['ends_at'], $staff);
            }
        }
        if ($oldStaff !== null) {
            $deleted = $this->query('DELETE FROM match_officials WHERE tournament_id = ? AND tournament_sport_id = ?
                AND match_id = ? AND staff_id = ? AND duty = ?', [...$scope, $oldStaff, $oldDuty])->rowCount();
            if ($deleted !== 1) {
                throw new DomainException('การมอบหมายเปลี่ยนแปลงแล้ว', 409);
            }
        }
        if ($action === 'assign_official') {
            if ($this->query('SELECT 1 FROM match_officials WHERE match_id = ? AND staff_id = ? AND duty = ? FOR UPDATE',
                [$mid, $staff, $duty])->fetchColumn()) {
                throw new DomainException('เจ้าหน้าที่มีหน้าที่นี้ในแมตช์แล้ว', 409);
            }
            $this->query('INSERT INTO match_officials (tournament_id, tournament_sport_id, match_id, staff_id, duty)
                          VALUES (?, ?, ?, ?, ?)', [...$scope, $staff, $duty]);
        }
        $this->query('UPDATE matches SET updated_at = UTC_TIMESTAMP(6) WHERE match_id = ?', [$mid]);
        if (!$preview) {
            $this->audit($tid, $uid, 'tournament.match.' . $action, 'matches', $mid, ['staff_id' => $staff, 'duty' => $duty,
                'previous_staff_id' => $oldStaff, 'previous_duty' => $oldDuty]);
        }
        return null;
    }

    private function swapRoundRobinSides(string $tid, string $sid, string $uid, string $mid, string $stageId): void
    {
        $stage = $this->lockStage($tid, $sid, $stageId);
        if ($stage['format'] !== 'ROUND_ROBIN' || $this->query(
            'SELECT 1 FROM match_dependencies
             WHERE tournament_id = ? AND tournament_sport_id = ? AND (source_match_id = ? OR target_match_id = ?)
             LIMIT 1 FOR UPDATE',
            [$tid, $sid, $mid, $mid]
        )->fetchColumn() !== false) {
            throw new DomainException('สลับทีมได้เฉพาะแมตช์พบกันหมดที่ไม่มีแมตช์เชื่อมโยง', 409);
        }

        $scope = [$tid, $sid, $stageId, $mid];
        $participants = $this->query(
            'SELECT participant_id, slot_no, entry_id, lane_label FROM match_participants
             WHERE tournament_id = ? AND tournament_sport_id = ? AND stage_id = ? AND match_id = ?
             ORDER BY slot_no FOR UPDATE',
            $scope
        )->fetchAll();
        if (array_map('intval', array_column($participants, 'slot_no')) !== [1, 2]
            || array_column($participants, 'lane_label') !== [null, null]) {
            throw new DomainException('สลับทีมได้เฉพาะคู่ที่มีทีมครบสองฝั่ง', 409);
        }

        // Move the first participant through a free slot to preserve both participant IDs.
        $update = 'UPDATE match_participants SET slot_no = ?
                   WHERE tournament_id = ? AND tournament_sport_id = ? AND stage_id = ? AND match_id = ? AND participant_id = ?';
        $this->query($update, [3, ...$scope, $participants[0]['participant_id']]);
        $this->query($update, [1, ...$scope, $participants[1]['participant_id']]);
        $this->query($update, [2, ...$scope, $participants[0]['participant_id']]);
        $this->query('UPDATE matches SET updated_at = UTC_TIMESTAMP(6) WHERE match_id = ?', [$mid]);
        $entryIds = array_map('strval', array_column($participants, 'entry_id'));
        $this->audit($tid, $uid, 'tournament.stage.match.sides.swapped', 'competition_stages', $stageId, [
            'match_id' => $mid, 'previous_entry_ids' => $entryIds, 'entry_ids' => array_reverse($entryIds),
        ]);
    }

    private function validateSchedule(string $tid, array $match, array $values): array
    {
        $mid = (string) $match['match_id'];
        $tournament = $this->query('SELECT starts_on, ends_on, timezone_name FROM tournaments WHERE tournament_id = ?', [$tid])->fetch();
        $zone = new DateTimeZone($tournament['timezone_name']);
        $before = null;
        if (isset($values['local_start'])) {
            $previousStart = $match['starts_at'] === null ? null : CompetitionSchedule::utc($match['starts_at']);
            $previousEnd = $match['ends_at'] === null ? null : CompetitionSchedule::utc($match['ends_at']);
            $startTime = $previousStart !== null && $previousStart->setTimezone($zone)->format('Y-m-d\TH:i') === $values['local_start']
                ? $previousStart : CompetitionSchedule::localStart($values['local_start'], $zone);
            $durationMicros = $values['duration_minutes'] === null
                ? ($previousStart && $previousEnd ? CompetitionSchedule::elapsedMicros($previousStart, $previousEnd) : 0)
                : $values['duration_minutes'] * 60000000;
            if ($durationMicros <= 0) {
                throw new DomainException('กรุณาระบุระยะเวลาจองต่อแมตช์', 422);
            }
            $endTime = CompetitionSchedule::endsAfter($startTime, $durationMicros);
            $venue = $values['venue_id'];
            if ($previousStart && $previousEnd) {
                $previousVenue = $this->query('SELECT name FROM venues WHERE tournament_id = ? AND venue_id = ?',
                    [$tid, $match['venue_id']])->fetchColumn();
                $before = $this->scheduleSummary(
                    $previousStart, $previousEnd, $zone, $previousVenue === false ? '—' : $previousVenue
                );
            }
        } elseif (isset($values['start_utc'])) {
            if ($values['timezone'] !== $zone->getName()) {
                throw new DomainException('เขตเวลาโครงการเปลี่ยนแปลง กรุณาโหลดหน้าใหม่', 409);
            }
            $startTime = $values['start_utc'];
            $endTime = $values['end_utc'];
            $venue = $values['venue_id'];
        } else {
            [$startLocal, $endLocal, $venue] = $values;
            $startTime = CompetitionSchedule::localStart($startLocal, $zone);
            $endTime = CompetitionSchedule::localStart($endLocal, $zone);
        }
        foreach ([$startTime, $endTime] as $time) {
            $day = $time->setTimezone($zone)->format('Y-m-d');
            if (!preg_match('/\A[1-9][0-9]{3}-\d{2}-\d{2}\z/', $day) || (int) $time->format('Y') > 9999
                || (int) $time->format('Y') < 1000) {
                throw new DomainException('วันแข่งขันอยู่นอกช่วงที่ระบบรองรับ', 422);
            }
            if (($tournament['starts_on'] !== null && $day < $tournament['starts_on'])
                || ($tournament['ends_on'] !== null && $day > $tournament['ends_on'])) {
                $limit = $tournament['starts_on'] !== null && $day < $tournament['starts_on']
                    ? 'เลือกตั้งแต่ ' . $tournament['starts_on']
                    : 'เลือกไม่เกิน ' . $tournament['ends_on'];
                throw new DomainException('วันแข่งขันอยู่นอกช่วงทัวร์นาเมนท์ กรุณา' . $limit, 422);
            }
        }
        if ($endTime <= $startTime) {
            throw new DomainException('เวลาสิ้นสุดต้องมากกว่าเวลาเริ่ม', 422);
        }
        $start = $startTime->format('Y-m-d H:i:s.u');
        $end = $endTime->format('Y-m-d H:i:s.u');
        $venueName = $this->query('SELECT name FROM venues WHERE tournament_id = ? AND venue_id = ? AND is_active = 1 FOR UPDATE',
            [$tid, $venue])->fetchColumn();
        if ($venueName === false) {
            throw new DomainException('สนามแข่งขันไม่พร้อมใช้งานในทัวร์นาเมนท์นี้', 422);
        }

        $overlap = "m.tournament_id = ? AND m.match_id <> ? AND m.starts_at < ? AND m.ends_at > ? AND m.status <> 'CANCELLED'";
        $window = [$tid, $mid, $end, $start];
        if ($this->query("SELECT 1 FROM matches m WHERE $overlap AND m.venue_id = ? LIMIT 1 FOR UPDATE", [...$window, $venue])->fetchColumn()) {
            throw new DomainException('สนามถูกใช้ในช่วงเวลานี้แล้ว', 409);
        }
        if ($this->query("SELECT 1 FROM matches m
             JOIN match_participants p ON p.match_id = m.match_id
             JOIN team_sport_entries e ON e.entry_id = p.entry_id
             JOIN team_sport_entries mine ON mine.tournament_id = e.tournament_id AND mine.team_id = e.team_id
             JOIN match_participants mp ON mp.entry_id = mine.entry_id AND mp.match_id = ?
             WHERE $overlap LIMIT 1 FOR UPDATE", [$mid, ...$window])->fetchColumn()) {
            throw new DomainException('มีทีมที่แข่งขันในช่วงเวลาเดียวกัน', 409);
        }
        if ($this->query('SELECT 1 FROM match_dependencies d JOIN matches m ON m.match_id = d.source_match_id
             WHERE d.target_match_id = ? AND m.ends_at IS NOT NULL AND m.ends_at > ? LIMIT 1 FOR UPDATE', [$mid, $start])->fetchColumn()
            || $this->query('SELECT 1 FROM match_dependencies d JOIN matches m ON m.match_id = d.target_match_id
             WHERE d.source_match_id = ? AND m.starts_at IS NOT NULL AND m.starts_at < ? LIMIT 1 FOR UPDATE', [$mid, $end])->fetchColumn()) {
            throw new DomainException('เวลาแข่งขันขัดกับลำดับแมตช์ในสาย', 409);
        }
        foreach ($this->query('SELECT DISTINCT staff_id FROM match_officials WHERE match_id = ?', [$mid])->fetchAll(PDO::FETCH_COLUMN) as $staff) {
            $this->checkOfficialConflict($tid, $mid, $start, $end, (string) $staff);
        }
        return [
            'values' => [$start, $end, $venue],
            'review' => ['before' => $before, 'after' => $this->scheduleSummary($startTime, $endTime, $zone, $venueName)],
        ];
    }

    private function scheduleSummary(DateTimeImmutable $start, DateTimeImmutable $end, DateTimeZone $zone, string $venue): array
    {
        return [
            'start' => $start->setTimezone($zone)->format('Y-m-d\TH:i:s.uP'),
            'end' => $end->setTimezone($zone)->format('Y-m-d\TH:i:s.uP'),
            'duration_micros' => CompetitionSchedule::elapsedMicros($start, $end),
            'venue' => $venue,
        ];
    }

    private function checkOfficialConflict(string $tid, string $mid, string $start, string $end, string $staff): void
    {
        if ($this->query("SELECT 1 FROM matches m JOIN match_officials o ON o.match_id = m.match_id
             WHERE m.tournament_id = ? AND m.match_id <> ? AND o.staff_id = ? AND m.status <> 'CANCELLED'
             AND m.starts_at < ? AND m.ends_at > ? LIMIT 1 FOR UPDATE", [$tid, $mid, $staff, $end, $start])->fetchColumn()) {
            throw new DomainException('เจ้าหน้าที่มีแมตช์อื่นในช่วงเวลาเดียวกัน', 409);
        }
    }
}
