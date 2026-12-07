<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;
use DomainException;
use RuntimeException;
use Throwable;

/**
 * จัดการทีมหลักและทีมที่เข้าร่วมกีฬา
 * ควบคุมสิทธิ์ ขอบเขตข้อมูล Transaction และ Audit Log
 */
final class TournamentTeamRepository
{
    public function __construct(
        private PDO $pdo
    ) {}

    private function query(
        string $sql,
        array $params = []
    ): \PDOStatement {

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt;
    }

    private function transaction(
        callable $operation
    ): mixed {
        if ($this->pdo->inTransaction()) {
            throw new RuntimeException('Unexpected transaction.');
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

    // ตรวจสอบสิทธิ์ภายใน Transaction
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
                   'OPERATION_ADMIN',
                   'SPORT_MANAGER'
               )
               AND p.permission_code = 'tournament.teams.manage'
             LIMIT 1 FOR UPDATE",
            [$tid, $uid]
        )->fetch(PDO::FETCH_ASSOC);

        if (!$actor) {
            throw new DomainException('ไม่มีสิทธิ์จัดการทีม', 403);
        }

        return $actor + ['status' => $status];
    }

    private function sportScope(
        string $tid,
        string $sid,
        array $actor
    ): array {

        $sport = $this->query(
            "SELECT *
             FROM tournament_sports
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
                    'คุณไม่ได้รับมอบหมายให้ดูแลกีฬานี้',
                    403
                );
            }
        }

        return $sport;
    }

    // ==========================================
    // 1. อ่านข้อมูลทีมตามขอบเขตผู้ใช้งาน
    // ==========================================

    public function read(
        string $tid,
        string $uid,
        ?string $sid
    ): array {

        return $this->transaction(
            function () use ($tid, $uid, $sid): array {

                $actor = $this->guard($tid, $uid);

                $isAdmin =
                    $actor['role_code'] === 'OPERATION_ADMIN';

                $sql = "SELECT
                            ts.*,
                            ms.name_th AS sport_name_th,
                            ms.code AS sport_code
                        FROM tournament_sports ts
                        JOIN sports ms
                        ON ms.sport_id = ts.sport_id
                        WHERE ts.tournament_id = ?";

                $params = [$tid];

                if (!$isAdmin) {

                    $sql .= " AND EXISTS (
                        SELECT 1
                        FROM sport_staff_assignments a
                        WHERE a.tournament_id = ts.tournament_id
                          AND a.tournament_sport_id = ts.tournament_sport_id
                          AND a.staff_id = ?
                          AND a.duty = 'MANAGER'
                    )";

                    $params[] = $actor['staff_id'];
                }

                $sports = $this->query(
                    $sql . ' ORDER BY ms.name_th, ts.display_name',
                    $params
                )->fetchAll(PDO::FETCH_ASSOC);

                $selected = $sid;

                if ($selected === null && $sports !== []) {
                    $selected = (string) $sports[0]['tournament_sport_id'];
                }

                $sport = $selected === null
                    ? null
                    : $this->sportScope($tid, $selected, $actor);

                // Sport Manager เห็นเฉพาะทีมหลักที่เปิดใช้งาน
                $teams = $this->query(
                    "SELECT *
                     FROM teams
                     WHERE tournament_id = ?"
                        . ($isAdmin ? '' : ' AND is_active = 1')
                        . ' ORDER BY name',
                    [$tid]
                )->fetchAll(PDO::FETCH_ASSOC);

                $entries = $selected === null ? [] : $this->query(
                    "SELECT e.*,
                            t.name AS team_name,
                            t.code AS team_code,
                            t.color_hex,
                            t.is_active AS team_active,
                            EXISTS (
                                SELECT 1 FROM stage_entries se
                                WHERE se.tournament_id = e.tournament_id
                                  AND se.tournament_sport_id = e.tournament_sport_id
                                  AND se.entry_id = e.entry_id
                            ) AS in_stage
                     FROM team_sport_entries e
                     JOIN teams t
                       ON t.tournament_id = e.tournament_id
                       AND t.team_id = e.team_id
                     WHERE e.tournament_id = ?
                       AND e.tournament_sport_id = ?
                     ORDER BY t.name, e.entry_code",
                    [$tid, $selected]
                )->fetchAll(PDO::FETCH_ASSOC);

                // อ่านรายการแข่งขันทุกประเภทของชนิดกีฬาที่เลือก
                $matrixSports = [];

                if ($sport !== null) {

                    $matrixSports = array_values(array_filter(
                        $sports,
                        static fn(array $item): bool =>
                        (string) $item['sport_id']
                            === (string) $sport['sport_id']
                    ));
                }

                $matrixEntries = [];

                if ($matrixSports !== []) {

                    $sportIds = array_map(
                        'strval',
                        array_column(
                            $matrixSports,
                            'tournament_sport_id'
                        )
                    );

                    $placeholders = implode(
                        ',',
                        array_fill(0, count($sportIds), '?')
                    );

                    $matrixEntries = $this->query(
                        "SELECT tournament_sport_id,
                team_id,
                entry_code,
                status
         FROM team_sport_entries
         WHERE tournament_id = ?
           AND tournament_sport_id IN ($placeholders)
         ORDER BY entry_code",
                        array_merge([$tid], $sportIds)
                    )->fetchAll(PDO::FETCH_ASSOC);
                }

                return [
                    'matrix_sports' => $matrixSports,
                    'matrix_entries' => $matrixEntries,
                    'role_code' => $actor['role_code'],
                    'tournament_status' => $actor['status'],
                    'sports' => $sports,
                    'selected_sport_id' => $selected,
                    'sport' => $sport,
                    'teams' => $teams,
                    'entries' => $entries,

                    'can_manage_teams' =>
                    $isAdmin && $actor['status'] === 'DRAFT',

                    'can_manage_entries' =>
                    $actor['status'] === 'DRAFT'
                        && $sport !== null
                        && (int) $sport['is_active'] === 1
                        && $sport['competition_status'] === 'PREPARING',
                ];
            }
        );
    }

    // ==========================================
    // 2. ดำเนินการกับทีมหลัก
    // ==========================================

    public function writeTeam(
        string $tid,
        string $uid,
        string $action,
        array $input
    ): void {

        $this->transaction(
            function () use ($tid, $uid, $action, $input): void {

                $actor = $this->guard($tid, $uid);

                if ($actor['role_code'] !== 'OPERATION_ADMIN') {
                    throw new DomainException(
                        'ไม่มีสิทธิ์แก้ไขทีมหลัก',
                        403
                    );
                }

                if ($actor['status'] !== 'DRAFT') {
                    throw new DomainException(
                        'จัดการทีมหลักได้เฉพาะโครงการฉบับร่าง',
                        409
                    );
                }

                if ($action === 'create_team') {

                    $this->assertTeamCode(
                        $tid,
                        $input['code']
                    );

                    $this->query(
                        "INSERT INTO teams (
                            tournament_id, code,
                            name, short_name, color_hex
                         ) VALUES (?, ?, ?, ?, ?)",
                        [
                            $tid,
                            $input['code'],
                            $input['name'],
                            $input['short_name'],
                            $input['color_hex'],
                        ]
                    );

                    $id = (string) $this->pdo->lastInsertId();

                    $this->audit(
                        $tid,
                        $uid,
                        'tournament.team.created',
                        'teams',
                        $id,
                        null,
                        $input
                    );

                    return;
                }

                $id = $input['team_id'];

                $team = $this->query(
                    "SELECT *
                     FROM teams
                     WHERE tournament_id = ?
                       AND team_id = ?
                     FOR UPDATE",
                    [$tid, $id]
                )->fetch(PDO::FETCH_ASSOC);

                if (!$team) {
                    throw new DomainException('ไม่พบทีม', 404);
                }

                $this->assertVersion($team, $input);

                if ($action === 'update_team') {

                    // ไม่เปลี่ยนชื่อหรือรหัสทีมที่ใช้จัดการแข่งขันแล้ว
                    $used = $this->query(
                        "SELECT se.entry_id
                         FROM stage_entries se
                         JOIN team_sport_entries e
                           ON e.tournament_id = se.tournament_id
                           AND e.tournament_sport_id = se.tournament_sport_id
                           AND e.entry_id = se.entry_id
                         WHERE e.tournament_id = ?
                           AND e.team_id = ?
                         LIMIT 1 FOR UPDATE",
                        [$tid, $id]
                    )->fetchColumn();

                    if ($used !== false) {
                        throw new DomainException(
                            'ทีมนี้ถูกนำไปจัดการแข่งขันแล้ว',
                            409
                        );
                    }

                    // รหัสทีมเป็นข้อมูลภายในที่ไม่เปลี่ยนเมื่อแก้ไขทีม
                    $stmt = $this->query(
                        "UPDATE teams
                        SET name = ?,
                            short_name = ?,
                            color_hex = ?
                        WHERE tournament_id = ?
                        AND team_id = ?",
                        [
                            $input['name'],
                            $input['short_name'],
                            $input['color_hex'],
                            $tid,
                            $id,
                        ]
                    );
                } elseif ($action === 'set_team_active') {

                    if ($input['is_active'] === 0) {

                        $used = $this->query(
                            "SELECT entry_id
                             FROM team_sport_entries
                             WHERE tournament_id = ?
                               AND team_id = ?
                               AND status IN (
                                   'REGISTERED',
                                   'CONFIRMED'
                               )
                             LIMIT 1 FOR UPDATE",
                            [$tid, $id]
                        )->fetchColumn();

                        if ($used !== false) {
                            throw new DomainException(
                                'ทีมนี้ยังมีรายการเข้าร่วมแข่งขัน',
                                409
                            );
                        }
                    }

                    $stmt = $this->query(
                        "UPDATE teams
                         SET is_active = ?
                         WHERE tournament_id = ?
                           AND team_id = ?",
                        [$input['is_active'], $tid, $id]
                    );
                } else {

                    throw new DomainException('คำสั่งไม่ถูกต้อง', 422);
                }

                if ($stmt->rowCount() > 0) {

                    $this->audit(
                        $tid,
                        $uid,
                        'tournament.team.' . $action,
                        'teams',
                        $id,
                        $team,
                        $input
                    );
                }
            }
        );
    }

    // ==========================================
    // 3. จัดการทีมในแต่ละรายการกีฬา
    // ==========================================

    public function writeEntry(
        string $tid,
        string $sid,
        string $uid,
        string $action,
        array $input
    ): void {

        $this->transaction(
            function () use ($tid, $sid, $uid, $action, $input): void {

                $actor = $this->guard($tid, $uid);
                $sport = $this->sportScope($tid, $sid, $actor);

                if (
                    $actor['status'] !== 'DRAFT'
                    || (int) $sport['is_active'] !== 1
                    || $sport['competition_status'] !== 'PREPARING'
                ) {
                    throw new DomainException(
                        'ไม่สามารถจัดการทีมในสถานะกีฬาปัจจุบัน',
                        409
                    );
                }

                if ($action === 'add_entry') {

                    $team = $this->query(
                        "SELECT team_id
                         FROM teams
                         WHERE tournament_id = ?
                           AND team_id = ?
                           AND is_active = 1
                         FOR UPDATE",
                        [$tid, $input['team_id']]
                    )->fetchColumn();

                    if ($team === false) {
                        throw new DomainException(
                            'ไม่พบทีมหลักที่เปิดใช้งาน',
                            422
                        );
                    }

                    $this->assertEntryCode(
                        $tid,
                        $sid,
                        $input['team_id'],
                        $input['entry_code']
                    );

                    $this->query(
                        "INSERT INTO team_sport_entries (
                            tournament_id,
                            tournament_sport_id,
                            team_id,
                            entry_code,
                            display_name,
                            seed_no,
                            status
                         ) VALUES (?, ?, ?, ?, ?, ?, 'REGISTERED')",
                        [
                            $tid,
                            $sid,
                            $input['team_id'],
                            $input['entry_code'],
                            $input['display_name'],
                            $input['seed_no'],
                        ]
                    );

                    $entryId = (string) $this->pdo->lastInsertId();

                    $this->audit(
                        $tid,
                        $uid,
                        'tournament.team.entry.added',
                        'team_sport_entries',
                        $entryId,
                        null,
                        $input + [
                            'tournament_sport_id' => $sid,
                            'status' => 'REGISTERED',
                        ]
                    );

                    return;
                }

                $entryId = $input['entry_id'];

                $entry = $this->query(
                    "SELECT *
                     FROM team_sport_entries
                     WHERE tournament_id = ?
                       AND tournament_sport_id = ?
                       AND entry_id = ?
                     FOR UPDATE",
                    [$tid, $sid, $entryId]
                )->fetch(PDO::FETCH_ASSOC);

                if (!$entry) {
                    throw new DomainException(
                        'ไม่พบทีมในรายการกีฬานี้',
                        404
                    );
                }

                $this->assertVersion($entry, $input);

                $used = $this->query(
                    "SELECT entry_id
                     FROM stage_entries
                     WHERE tournament_id = ?
                       AND tournament_sport_id = ?
                       AND entry_id = ?
                     LIMIT 1 FOR UPDATE",
                    [$tid, $sid, $entryId]
                )->fetchColumn();

                if ($used !== false) {
                    throw new DomainException(
                        'ทีมนี้ถูกนำไปจัดรอบการแข่งขันแล้ว',
                        409
                    );
                }

                if ($action === 'rename_entry') {

                    if (!in_array(
                        $entry['status'],
                        ['REGISTERED', 'CONFIRMED'],
                        true
                    )) {
                        throw new DomainException(
                            'ไม่สามารถแก้ไขชื่อทีมในสถานะปัจจุบัน',
                            409
                        );
                    }

                    $stmt = $this->query(
                        "UPDATE team_sport_entries
                        SET display_name = ?
                        WHERE tournament_id = ?
                        AND tournament_sport_id = ?
                        AND entry_id = ?",
                        [
                            $input['display_name'],
                            $tid,
                            $sid,
                            $entryId,
                        ]
                    );
                } elseif ($action === 'rename_entry') {

                    if (!in_array(
                        $entry['status'],
                        ['REGISTERED', 'CONFIRMED'],
                        true
                    )) {
                        throw new DomainException(
                            'ไม่สามารถแก้ไขชื่อทีมในสถานะปัจจุบัน',
                            409
                        );
                    }

                    $stmt = $this->query(
                        "UPDATE team_sport_entries
         SET display_name = ?
         WHERE tournament_id = ?
           AND tournament_sport_id = ?
           AND entry_id = ?",
                        [
                            $input['display_name'],
                            $tid,
                            $sid,
                            $entryId,
                        ]
                    );
                } else

                if ($action === 'update_entry') {

                    if (!in_array(
                        $entry['status'],
                        ['REGISTERED', 'CONFIRMED'],
                        true
                    )) {
                        throw new DomainException(
                            'ไม่สามารถแก้ไขทีมที่ถอนหรือตัดสิทธิ์แล้ว',
                            409
                        );
                    }

                    $this->assertEntryCode(
                        $tid,
                        $sid,
                        (string) $entry['team_id'],
                        $input['entry_code'],
                        $entryId
                    );

                    $stmt = $this->query(
                        "UPDATE team_sport_entries
                         SET entry_code = ?,
                             display_name = ?,
                             seed_no = ?
                         WHERE tournament_id = ?
                           AND tournament_sport_id = ?
                           AND entry_id = ?",
                        [
                            $input['entry_code'],
                            $input['display_name'],
                            $input['seed_no'],
                            $tid,
                            $sid,
                            $entryId,
                        ]
                    );
                } elseif ($action === 'set_entry_status') {

                    $target = $input['status'];

                    $transitions = [
                        'REGISTERED' => [
                            'CONFIRMED',
                            'WITHDRAWN',
                            'DISQUALIFIED',
                        ],
                        'CONFIRMED' => [
                            'REGISTERED',
                            'WITHDRAWN',
                            'DISQUALIFIED',
                        ],
                        'WITHDRAWN' => ['REGISTERED'],
                        'DISQUALIFIED' => [],
                    ];

                    if (!in_array(
                        $target,
                        $transitions[$entry['status']] ?? [],
                        true
                    )) {
                        throw new DomainException(
                            'ไม่สามารถเปลี่ยนสถานะนี้ได้',
                            409
                        );
                    }

                    if (
                        $target === 'DISQUALIFIED'
                        && $actor['role_code'] !== 'OPERATION_ADMIN'
                    ) {
                        throw new DomainException(
                            'ไม่มีสิทธิ์ตัดสิทธิ์ทีม',
                            403
                        );
                    }

                    if (in_array(
                        $target,
                        ['REGISTERED', 'CONFIRMED'],
                        true
                    )) {

                        $active = $this->query(
                            "SELECT is_active
                             FROM teams
                             WHERE tournament_id = ?
                               AND team_id = ?
                             FOR UPDATE",
                            [$tid, $entry['team_id']]
                        )->fetchColumn();

                        if ((int) $active !== 1) {
                            throw new DomainException(
                                'ทีมหลักถูกปิดใช้งาน',
                                409
                            );
                        }
                    }

                    $stmt = $this->query(
                        "UPDATE team_sport_entries
                         SET status = ?
                         WHERE tournament_id = ?
                           AND tournament_sport_id = ?
                           AND entry_id = ?",
                        [$target, $tid, $sid, $entryId]
                    );
                } else {

                    throw new DomainException('คำสั่งไม่ถูกต้อง', 422);
                }

                if ($stmt->rowCount() > 0) {

                    $this->audit(
                        $tid,
                        $uid,
                        'tournament.team.entry.' . $action,
                        'team_sport_entries',
                        $entryId,
                        $entry,
                        $input + [
                            'tournament_sport_id' => $sid,
                        ]
                    );
                }
            }
        );
    }

    // ==========================================
    // 3.1 เพิ่มทีมหลายรายการใน Transaction เดียว
    // ==========================================

    public function addEntriesBatch(
        string $tid,
        string $anchorSid,
        string $uid,
        array $rows,
        bool $confirm
    ): int {

        if (count($rows) < 1 || count($rows) > 200) {
            throw new DomainException(
                'เพิ่มทีมได้ครั้งละ 1–200 รายการ',
                422
            );
        }

        return $this->transaction(
            function () use (
                $tid,
                $anchorSid,
                $uid,
                $rows,
                $confirm
            ): int {

                $actor = $this->guard($tid, $uid);

                if ($actor['status'] !== 'DRAFT') {
                    throw new DomainException(
                        'โครงการไม่ได้อยู่ในสถานะฉบับร่าง',
                        409
                    );
                }

                $anchor = $this->sportScope(
                    $tid,
                    $anchorSid,
                    $actor
                );

                $masterId = (string) $anchor['sport_id'];

                $status = $confirm
                    ? 'CONFIRMED'
                    : 'REGISTERED';

                $inserted = 0;
                $checkedSports = [];
                $checkedTeams = [];

                foreach ($rows as $row) {

                    $sid = $row['tournament_sport_id'];
                    $teamId = $row['team_id'];
                    $code = $row['entry_code'];

                    // ตรวจสอบสิทธิ์ทุกประเภทการแข่งขัน
                    if (!isset($checkedSports[$sid])) {

                        $sport = $this->sportScope(
                            $tid,
                            $sid,
                            $actor
                        );

                        if (
                            (string) $sport['sport_id']
                            !== $masterId
                        ) {
                            throw new DomainException(
                                'รายการกีฬาไม่อยู่ในกลุ่มที่เลือก',
                                422
                            );
                        }

                        if (
                            (int) $sport['is_active'] !== 1
                            || $sport['competition_status']
                            !== 'PREPARING'
                        ) {
                            throw new DomainException(
                                'รายการกีฬาไม่พร้อมให้เพิ่มทีม',
                                409
                            );
                        }

                        $checkedSports[$sid] = true;
                    }

                    // ตรวจสอบทีมหลัก
                    if (!isset($checkedTeams[$teamId])) {

                        $team = $this->query(
                            "SELECT team_id
                             FROM teams
                             WHERE tournament_id = ?
                               AND team_id = ?
                               AND is_active = 1
                             FOR UPDATE",
                            [$tid, $teamId]
                        )->fetchColumn();

                        if ($team === false) {
                            throw new DomainException(
                                'ไม่พบทีมหลักที่เปิดใช้งาน',
                                422
                            );
                        }

                        $checkedTeams[$teamId] = true;
                    }

                    // ไม่สร้างรหัสทีมใหม่แทนรหัสที่ซ้ำ
                    $this->assertEntryCode(
                        $tid,
                        $sid,
                        $teamId,
                        $code
                    );

                    $this->query(
                        "INSERT INTO team_sport_entries (
                            tournament_id,
                            tournament_sport_id,
                            team_id,
                            entry_code,
                            status
                         ) VALUES (?, ?, ?, ?, ?)",
                        [
                            $tid,
                            $sid,
                            $teamId,
                            $code,
                            $status,
                        ]
                    );

                    $entryId = (string) $this->pdo->lastInsertId();

                    $this->audit(
                        $tid,
                        $uid,
                        'tournament.team.entry.added',
                        'team_sport_entries',
                        $entryId,
                        null,
                        $row + [
                            'status' => $status,
                            'source' => 'BULK_MATRIX',
                        ]
                    );

                    $inserted++;
                }

                return $inserted;
            }
        );
    }

    // ==========================================
    // 4. ตรวจสอบข้อมูลซ้ำและ Concurrent Update
    // ==========================================

    private function assertTeamCode(
        string $tid,
        string $code,
        string $exclude = '0'
    ): void {

        $exists = $this->query(
            "SELECT team_id
             FROM teams
             WHERE tournament_id = ?
               AND code = ?
               AND team_id <> ?
             LIMIT 1 FOR UPDATE",
            [$tid, $code, $exclude]
        )->fetchColumn();

        if ($exists !== false) {
            throw new DomainException('รหัสทีมซ้ำ', 409);
        }
    }

    private function assertEntryCode(
        string $tid,
        string $sid,
        string $teamId,
        string $code,
        string $exclude = '0'
    ): void {

        $exists = $this->query(
            "SELECT entry_id
             FROM team_sport_entries
             WHERE tournament_id = ?
               AND tournament_sport_id = ?
               AND team_id = ?
               AND entry_code = ?
               AND entry_id <> ?
             LIMIT 1 FOR UPDATE",
            [$tid, $sid, $teamId, $code, $exclude]
        )->fetchColumn();

        if ($exists !== false) {
            throw new DomainException(
                'ทีมนี้มีรหัสทีมย่อยดังกล่าวอยู่แล้ว',
                409
            );
        }
    }

    private function assertVersion(
        array $row,
        array $input
    ): void {

        if ($row['updated_at'] !== $input['expected_updated_at']) {
            throw new DomainException(
                'ข้อมูลถูกเปลี่ยนแปลงแล้ว กรุณาโหลดหน้าใหม่',
                409
            );
        }
    }

    // ==========================================
    // 5. Audit Log
    // ==========================================

    private function audit(
        string $tid,
        string $uid,
        string $action,
        string $table,
        string $id,
        ?array $before,
        array $after
    ): void {

        $flags = JSON_THROW_ON_ERROR
            | JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES;

        $this->query(
            "INSERT INTO audit_logs (
                actor_user_id, tournament_id,
                action_code, entity_table,
                entity_key, before_json, after_json
             ) VALUES (?, ?, ?, ?, ?, ?, ?)",
            [
                $uid,
                $tid,
                $action,
                $table,
                $id,
                $before === null ? null : json_encode($before, $flags),
                json_encode($after, $flags),
            ]
        );
    }
}
