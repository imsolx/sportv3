<?php

declare(strict_types=1);

namespace App\Repositories;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use PDO;
use PDOStatement;
use RuntimeException;

/**
 * Competition Lifecycle Management
 *
 * หน้าที่:
 * - ตรวจความพร้อมก่อนเผยแพร่และเริ่มการแข่งขัน
 * - ตรวจสอบกีฬา ทีม ตาราง และเจ้าหน้าที่
 * - ตรวจสอบความขัดแย้งของตารางแข่งขัน
 * - ส่งรายการปัญหาให้ Service และ View
 *
 * ไม่เปลี่ยนสถานะหรือ Commit Transaction ด้วยตัวเอง
 * ต้องเรียกจาก Status Repository หลังตรวจสิทธิ์แล้ว
 */
final class TournamentLifecycleRepository
{
    public function __construct(private PDO $pdo) {}

    // ==========================================
    // 1. ตรวจสอบความพร้อม
    // ==========================================

    public function inspect(
        string $tid,
        string $targetStatus
    ): array {

        $this->assertId($tid);

        if (!$this->pdo->inTransaction()) {
            throw new RuntimeException(
                'Lifecycle inspection requires an active transaction.'
            );
        }

        $states = match ($targetStatus) {

            'PUBLISHED' => ['DRAFT', 'PREPARING'],

            'ONGOING' => ['PUBLISHED', 'SCHEDULED'],

            default => throw new DomainException(
                'ยังไม่รองรับการตรวจสอบสถานะนี้',
                422
            ),
        };

        [$expectedTournament, $expectedSport] = $states;

        // ล็อกโครงการก่อนอ่านข้อมูลที่เกี่ยวข้อง

        $tournament = $this->query(

            "SELECT
                status,
                starts_on,
                ends_on,
                timezone_name

             FROM tournaments

             WHERE tournament_id = ?

             FOR UPDATE",

            [$tid]

        )->fetch(PDO::FETCH_ASSOC);

        if ($tournament === false) {

            throw new DomainException(
                'ไม่พบโครงการ',
                404
            );
        }

        if ($tournament['status'] !== $expectedTournament) {

            throw new DomainException(
                'สถานะโครงการมีการเปลี่ยนแปลง กรุณาโหลดข้อมูลใหม่',
                409
            );
        }

        $blockers = [];
        $sportIds = [];
        $resources = [];

        // อ่านเฉพาะกีฬาที่เปิดใช้งาน

        $sports = $this->query(

            "SELECT
                tournament_sport_id,
                display_name,
                competition_status

             FROM tournament_sports

             WHERE tournament_id = ?
               AND is_active = 1

             ORDER BY tournament_sport_id

             FOR UPDATE",

            [$tid]

        )->fetchAll(PDO::FETCH_ASSOC);

        if ($sports === []) {

            $this->block(
                $blockers,
                'NO_ACTIVE_SPORTS',
                'ยังไม่มีกีฬาที่เปิดใช้งาน'
            );
        }

        // ตรวจสอบผู้ตรวจผลการแข่งขัน

        if (!$this->hasReviewer($tid)) {

            $this->block(
                $blockers,
                'NO_RESULT_REVIEWER',
                'ยังไม่มีผู้จัดการโครงการที่มีสิทธิ์ตรวจสอบผลการแข่งขัน'
            );
        }

        foreach ($sports as $sport) {

            $sid = (string) $sport['tournament_sport_id'];
            $name = (string) $sport['display_name'];

            $sportIds[] = $sid;

            // ตรวจสอบสถานะของกีฬา

            if ($sport['competition_status'] !== $expectedSport) {

                $this->block(
                    $blockers,
                    'INVALID_SPORT_STATUS',
                    $name . ': สถานะกีฬาไม่พร้อม',
                    $sid
                );
            }

            // ตรวจสอบผู้จัดการกีฬา

            if (!$this->hasManager($tid, $sid)) {

                $this->block(
                    $blockers,
                    'NO_SPORT_MANAGER',
                    $name . ': ยังไม่มีผู้จัดการกีฬาที่มีสิทธิ์',
                    $sid
                );
            }

            // ป้องกันข้อมูลผลเดิมที่ขัดกับ Lifecycle

            if ($this->exists(

                "SELECT 1
                 FROM match_results
                 WHERE tournament_id = ?
                   AND tournament_sport_id = ?
                 LIMIT 1 FOR UPDATE",

                [$tid, $sid]

            )) {

                $this->block(
                    $blockers,
                    'UNEXPECTED_RESULT_HISTORY',
                    $name . ': มีประวัติผลการแข่งขันก่อนเปิดดำเนินการแข่งขัน',
                    $sid
                );
            }

            $matches = $this->readMatches($tid, $sid);

            if ($matches === []) {

                $this->block(
                    $blockers,
                    'NO_MATCHES',
                    $name . ': ยังไม่มีแมตช์การแข่งขัน',
                    $sid
                );

                continue;
            }

            $incoming = $this->inspectDependencies($tid, $sid, $name, $matches, $blockers);
            foreach ($matches as $match) {

                $this->inspectMatch(
                    $tid,
                    $sid,
                    $name,
                    $tournament,
                    $match,
                    $incoming[$match['match_id']] ?? [],
                    $blockers,
                    $resources
                );
            }
        }

        // ตรวจสอบสนาม ทีม และเจ้าหน้าที่ที่มีเวลาชนกัน

        $this->inspectConflicts(
            $resources,
            $blockers
        );

        return [
            'target_status' => $targetStatus,
            'ready' => $blockers === [],
            'sport_ids' => $sportIds,
            'active_sport_count' => count($sports),
            'blockers' => $blockers,
        ];
    }


    // ==========================================
    // 2. บังคับใช้ Readiness ก่อนเปลี่ยนสถานะ
    // ==========================================

    public function assertReady(
        string $tid,
        string $targetStatus
    ): array {

        $result = $this->inspect(
            $tid,
            $targetStatus
        );

        if (!$result['ready']) {

            $first = $result['blockers'][0]['message'];

            $remaining =
                count($result['blockers']) - 1;

            throw new DomainException(
                $first
                    . (
                        $remaining > 0
                        ? ' และอีก ' . $remaining . ' เงื่อนไข'
                        : ''
                    ),
                409
            );
        }

        return $result['sport_ids'];
    }


    // ==========================================
    // 3. อ่านแมตช์และกติกา
    // ==========================================

    private function readMatches(
        string $tid,
        string $sid
    ): array {

        return $this->query(

            "SELECT
                m.match_id,
                m.match_code,
                m.stage_id,
                m.group_id,
                m.round_no,
                m.purpose,
                m.status,
                m.starts_at,
                m.ends_at,
                m.venue_id,

                r.scoring_mode,
                r.allow_draw,

                cs.format AS stage_format,

                v.is_active AS venue_active

             FROM matches m

             JOIN sport_rules r
               ON r.tournament_id = m.tournament_id
              AND r.tournament_sport_id =
                  m.tournament_sport_id
              AND r.rule_id = m.rule_id

             JOIN competition_stages cs
               ON cs.tournament_id = m.tournament_id
              AND cs.tournament_sport_id =
                  m.tournament_sport_id
              AND cs.stage_id = m.stage_id

             LEFT JOIN venues v
               ON v.tournament_id = m.tournament_id
              AND v.venue_id = m.venue_id

             WHERE m.tournament_id = ?
               AND m.tournament_sport_id = ?
               AND m.status <> 'CANCELLED'

             ORDER BY m.match_id

             FOR UPDATE",

            [$tid, $sid]

        )->fetchAll(PDO::FETCH_ASSOC);
    }


    // ==========================================
    // 4. ตรวจสอบความพร้อมของแต่ละแมตช์
    // ==========================================

    private function inspectDependencies(string $tid, string $sid, string $sportName, array $matches, array &$blockers): array
    {
        $byId = array_column($matches, null, 'match_id');
        $edges = $this->query(
            'SELECT source_match_id, target_match_id, target_slot, source_outcome, source_placement
             FROM match_dependencies WHERE tournament_id = ? AND tournament_sport_id = ?
             ORDER BY target_match_id, target_slot FOR UPDATE',
            [$tid, $sid]
        )->fetchAll(PDO::FETCH_ASSOC);
        $incoming = [];
        $incomingSources = [];
        $outcomes = [];
        foreach ($edges as $edge) {
            $sourceId = (string) $edge['source_match_id'];
            $targetId = (string) $edge['target_match_id'];
            $source = $byId[$sourceId] ?? null;
            $target = $byId[$targetId] ?? null;
            $slot = (int) $edge['target_slot'];
            $outcome = $edge['source_outcome'];

            // Every edge must increase round number, which also rules out cycles.
            if ($source === null || $target === null
                || $source['stage_format'] !== 'KNOCKOUT' || $target['stage_format'] !== 'KNOCKOUT'
                || (string) $source['stage_id'] !== (string) $target['stage_id']
                || (int) $source['round_no'] >= (int) $target['round_no']
                || !in_array($slot, [1, 2], true) || $edge['source_placement'] !== null
                || !in_array($outcome, ['WINNER', 'LOSER'], true)
                || isset($incoming[$targetId][$slot]) || isset($outcomes[$sourceId][$outcome])
                || isset($incomingSources[$targetId][$sourceId])) {
                $this->block($blockers, 'INVALID_MATCH_DEPENDENCY',
                    $sportName . ': แมตช์ต้นทางหรือปลายทางในสายไม่ถูกต้อง', $sid, $targetId);
                continue;
            }

            $incoming[$targetId][$slot] = $slot;
            $incomingSources[$targetId][$sourceId] = true;
            $outcomes[$sourceId][$outcome] = true;
            if ($source['ends_at'] !== null && $target['starts_at'] !== null && $source['ends_at'] > $target['starts_at']) {
                $this->block($blockers, 'DEPENDENCY_SCHEDULE_CONFLICT',
                    $sportName . ': แมตช์ปลายทางเริ่มก่อนแมตช์ต้นทางจบ', $sid, $targetId);
            }
        }
        return $incoming;
    }

    private function inspectMatch(
        string $tid,
        string $sid,
        string $sportName,
        array $tournament,
        array $match,
        array $incomingSlots,
        array &$blockers,
        array &$resources
    ): void {

        $mid = (string) $match['match_id'];

        $prefix = $sportName
            . ' / '
            . $match['match_code']
            . ': ';

        // 4.1 ประเภทการแข่งขันที่รองรับใน MVP

        if (
            $match['purpose'] !== 'COMPETITION'

            || $match['scoring_mode'] !== 'SCORE'

            || !in_array($match['stage_format'], ['ROUND_ROBIN', 'KNOCKOUT'], true)
            || ($match['stage_format'] === 'KNOCKOUT' && ($match['group_id'] !== null || (int) $match['allow_draw'] !== 0))
        ) {

            $this->block(
                $blockers,
                'UNSUPPORTED_MATCH_FORMAT',
                $prefix
                    . 'รองรับ SCORE แบบพบกันหมดหรือแพ้คัดออกแบบไม่แบ่งกลุ่มและไม่เสมอ',
                $sid,
                $mid
            );
        }

        // 4.2 สถานะและตารางการแข่งขัน

        if ($match['status'] !== 'SCHEDULED') {

            $this->block(
                $blockers,
                'MATCH_NOT_SCHEDULED',
                $prefix . 'ยังจัดตารางแข่งขันไม่สมบูรณ์',
                $sid,
                $mid
            );
        }

        $validSchedule =
            $match['starts_at'] !== null
            && $match['ends_at'] !== null
            && $match['starts_at'] < $match['ends_at'];

        if (!$validSchedule) {

            $this->block(
                $blockers,
                'INVALID_MATCH_SCHEDULE',
                $prefix . 'วันหรือเวลาแข่งขันไม่ครบถ้วน',
                $sid,
                $mid
            );
        } elseif (
            !$this->withinTournamentDates(
                $tournament,
                $match
            )
        ) {

            $this->block(
                $blockers,
                'MATCH_OUTSIDE_TOURNAMENT_DATES',
                $prefix . 'วันแข่งขันอยู่นอกช่วงทัวร์นาเมนท์',
                $sid,
                $mid
            );
        }

        // 4.3 สนามแข่งขัน

        if (
            $match['venue_id'] === null
            || (int) $match['venue_active'] !== 1
        ) {

            $this->block(
                $blockers,
                'INVALID_VENUE',
                $prefix . 'ยังไม่มีสนามแข่งขันที่พร้อมใช้งาน',
                $sid,
                $mid
            );
        }

        // 4.4 ทีมและผู้เข้าร่วมการแข่งขัน

        $participants = $this->readParticipants(
            $tid,
            $sid,
            $mid
        );

        $seededSlots = array_map('intval', array_column($participants, 'slot_no'));
        $plannedSlots = [...$seededSlots, ...$incomingSlots];
        sort($plannedSlots);
        if ($plannedSlots !== [1, 2]) {
            $this->block($blockers, 'INVALID_PARTICIPANTS',
                $prefix . 'แต่ละตำแหน่งต้องมีทีมจริงหรือแมตช์ต้นทางที่ถูกต้อง', $sid, $mid);
        } elseif (count($participants) === 2
            && (string) $participants[0]['team_id'] === (string) $participants[1]['team_id']) {
            $this->block($blockers, 'DUPLICATE_TEAM', $prefix . 'พบทีมแข่งขันซ้ำ', $sid, $mid);
        }

        foreach ($participants as $participant) {

            if (
                $participant['entry_status'] !== 'CONFIRMED'

                || (int) $participant['team_active'] !== 1
            ) {

                $this->block(
                    $blockers,
                    'PARTICIPANT_NOT_READY',
                    $prefix . 'มีทีมที่ยังไม่พร้อมแข่งขัน',
                    $sid,
                    $mid
                );
            }
        }

        // 4.5 เจ้าหน้าที่ประจำแมตช์

        $officials = $this->readOfficials(
            $tid,
            $sid,
            $mid
        );

        if ($officials === []) {

            $this->block(
                $blockers,
                'NO_MATCH_OFFICIAL',
                $prefix . 'ยังไม่มีเจ้าหน้าที่บันทึกผลที่มีสิทธิ์',
                $sid,
                $mid
            );
        }

        // 4.6 เตรียมข้อมูลตรวจสอบเวลาชนกัน

        if ($validSchedule) {

            $record = [
                'match_id' => $mid,
                'sport_id' => $sid,
                'label' => $sportName . ' / ' . $match['match_code'],
                'start' => $match['starts_at'],
                'end' => $match['ends_at'],
            ];

            if ($match['venue_id'] !== null) {

                $resources['venue:' . $match['venue_id']][$mid] = $record;
            }

            foreach ($participants as $participant) {

                $resources['team:' . $participant['team_id']][$mid] = $record;
            }

            foreach ($officials as $staffId) {

                $resources['staff:' . $staffId][$mid] = $record;
            }
        }
    }


    // ==========================================
    // 5. ตรวจสอบผู้จัดการกีฬา
    // ==========================================

    private function hasManager(
        string $tid,
        string $sid
    ): bool {

        return $this->exists(

            "SELECT 1

             FROM sport_staff_assignments a

             JOIN tournament_staff s
               ON s.tournament_id = a.tournament_id
              AND s.staff_id = a.staff_id

             JOIN users u
               ON u.user_id = s.user_id
              AND u.scope = s.scope

             JOIN role_permissions rp
               ON rp.role_code = s.role_code
              AND rp.scope = s.scope

             WHERE a.tournament_id = ?
               AND a.tournament_sport_id = ?
               AND a.duty = 'MANAGER'

               AND s.role_code = 'SPORT_MANAGER'
               AND s.scope = 'TOURNAMENT'
               AND s.status = 'ACTIVE'
               AND u.status = 'ACTIVE'

               AND rp.permission_code =
                   'tournament.competition.manage'

             LIMIT 1 FOR UPDATE",

            [$tid, $sid]
        );
    }


    // ==========================================
    // 6. ตรวจสอบผู้ตรวจผลการแข่งขัน
    // ==========================================

    private function hasReviewer(
        string $tid
    ): bool {

        return $this->exists(

            "SELECT 1

             FROM tournament_staff s

             JOIN users u
               ON u.user_id = s.user_id
              AND u.scope = s.scope

             JOIN role_permissions rp
               ON rp.role_code = s.role_code
              AND rp.scope = s.scope

             WHERE s.tournament_id = ?

               AND s.role_code = 'OPERATION_ADMIN'
               AND s.scope = 'TOURNAMENT'
               AND s.status = 'ACTIVE'
               AND u.status = 'ACTIVE'

               AND rp.permission_code =
                   'tournament.results.review'

             LIMIT 1 FOR UPDATE",

            [$tid]
        );
    }


    // ==========================================
    // 7. อ่านผู้เข้าร่วมการแข่งขัน
    // ==========================================

    private function readParticipants(
        string $tid,
        string $sid,
        string $mid
    ): array {

        return $this->query(

            "SELECT
                p.participant_id,
                p.slot_no,
                e.team_id,
                e.status AS entry_status,
                t.is_active AS team_active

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

            [$tid, $sid, $mid]

        )->fetchAll(PDO::FETCH_ASSOC);
    }


    // ==========================================
    // 8. อ่านเจ้าหน้าที่ที่มีสิทธิ์บันทึกผล
    // ==========================================

    private function readOfficials(
        string $tid,
        string $sid,
        string $mid
    ): array {

        return $this->query(

            "SELECT mo.staff_id

             FROM match_officials mo

             JOIN sport_staff_assignments a
               ON a.tournament_id = mo.tournament_id
              AND a.tournament_sport_id =
                  mo.tournament_sport_id
              AND a.staff_id = mo.staff_id
              AND a.duty = mo.duty

             JOIN tournament_staff s
               ON s.tournament_id = mo.tournament_id
              AND s.staff_id = mo.staff_id

             JOIN users u
               ON u.user_id = s.user_id
              AND u.scope = s.scope

             JOIN role_permissions rp
               ON rp.role_code = s.role_code
              AND rp.scope = s.scope

             WHERE mo.tournament_id = ?
               AND mo.tournament_sport_id = ?
               AND mo.match_id = ?

               AND mo.duty IN ('SCORER', 'REFEREE')
               AND s.role_code = 'MATCH_OFFICIAL'
               AND s.scope = 'TOURNAMENT'

               AND s.status = 'ACTIVE'
               AND u.status = 'ACTIVE'

               AND rp.permission_code =
                   'tournament.results.write'

             FOR UPDATE",

            [$tid, $sid, $mid]

        )->fetchAll(PDO::FETCH_COLUMN);
    }


    // ==========================================
    // 9. ตรวจสอบวันที่แข่งขัน
    // ==========================================

    private function withinTournamentDates(
        array $tournament,
        array $match
    ): bool {

        $utc = new DateTimeZone('UTC');

        $zone = new DateTimeZone(
            $tournament['timezone_name']
        );

        // เวลาในฐานข้อมูลเก็บเป็น UTC
        // เปรียบเทียบวันที่ด้วย Timezone ของโครงการ

        foreach (
            [$match['starts_at'], $match['ends_at']]
            as $value
        ) {

            $date = (new DateTimeImmutable($value, $utc))
                ->setTimezone($zone)
                ->format('Y-m-d');

            if (
                $tournament['starts_on'] !== null
                && $date < $tournament['starts_on']
            ) {
                return false;
            }

            if (
                $tournament['ends_on'] !== null
                && $date > $tournament['ends_on']
            ) {
                return false;
            }
        }

        return true;
    }


    // ==========================================
    // 10. ตรวจสอบตารางการแข่งขันที่ทับซ้อน
    // ==========================================

    private function inspectConflicts(
        array $resources,
        array &$blockers
    ): void {

        $labels = [
            'venue' => 'สนามแข่งขัน',
            'team' => 'ทีมแข่งขัน',
            'staff' => 'เจ้าหน้าที่',
        ];

        foreach ($resources as $key => $records) {

            $rows = array_values($records);

            if (count($rows) < 2) {
                continue;
            }

            // เรียงตามเวลาเริ่มการแข่งขัน

            usort(
                $rows,
                static fn(array $a, array $b): int =>
                strcmp($a['start'], $b['start'])
            );

            $previous = null;

            $type = explode(':', $key, 2)[0];

            foreach ($rows as $current) {

                if (
                    $previous !== null
                    && $current['start'] < $previous['end']
                ) {

                    $this->block(
                        $blockers,
                        'SCHEDULE_CONFLICT',
                        ($labels[$type] ?? 'ทรัพยากร')
                            . ' มีเวลาชนกัน: '
                            . $previous['label']
                            . ' และ '
                            . $current['label'],

                        $current['sport_id'],
                        $current['match_id']
                    );
                }

                // เก็บรายการที่มีเวลาสิ้นสุดล่าสุด
                // เพื่อรองรับช่วงเวลาที่ซ้อนกันหลายแมตช์

                if (
                    $previous === null
                    || $current['end'] > $previous['end']
                ) {

                    $previous = $current;
                }
            }
        }
    }


    // ==========================================
    // 11. สร้างข้อมูล Readiness Blocker
    // ==========================================

    private function block(
        array &$blockers,
        string $code,
        string $message,
        ?string $sid = null,
        ?string $mid = null
    ): void {

        $blockers[] = [
            'code' => $code,
            'message' => $message,
            'tournament_sport_id' => $sid,
            'match_id' => $mid,
        ];
    }


    // ==========================================
    // 12. Database Helpers
    // ==========================================

    private function exists(
        string $sql,
        array $params
    ): bool {

        return $this->query(
            $sql,
            $params
        )->fetchColumn() !== false;
    }

    private function query(
        string $sql,
        array $params = []
    ): PDOStatement {

        $statement = $this->pdo->prepare($sql);

        $statement->execute($params);

        return $statement;
    }


    // ==========================================
    // 13. BIGINT UNSIGNED Validation
    // ==========================================

    private function assertId(string $id): void
    {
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
                'รหัสอ้างอิงโครงการไม่ถูกต้อง',
                422
            );
        }
    }
}
