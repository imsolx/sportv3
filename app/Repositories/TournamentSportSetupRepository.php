<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;
use DomainException;
use RuntimeException;
use Throwable;

/**
 * จัดการผู้รับผิดชอบกีฬาและกติกาการแข่งขัน
 * ตรวจสอบสิทธิ์และควบคุม Transaction
 */
final class TournamentSportSetupRepository
{
    public function __construct(private PDO $pdo) {}

    private function query(
        string $sql,
        array $params = []
    ): \PDOStatement {

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt;
    }

    private function transaction(callable $operation): mixed
    {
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

    // ตรวจสอบโครงการ ผู้ดำเนินการ และรายการกีฬา
    private function guard(
        string $tid,
        string $sid,
        string $uid,
        bool $write
    ): array {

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
            "SELECT s.staff_id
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
               AND s.role_code = 'OPERATION_ADMIN'
               AND s.status = 'ACTIVE'
               AND u.status = 'ACTIVE'
               AND p.permission_code = 'tournament.sports.manage'
             LIMIT 1 FOR UPDATE",
            [$tid, $uid]
        )->fetchColumn();

        if ($actor === false) {
            throw new DomainException('ไม่มีสิทธิ์จัดการกีฬา', 403);
        }

        $sport = $this->query(
            "SELECT *
             FROM tournament_sports
             WHERE tournament_id = ?
               AND tournament_sport_id = ?
             FOR UPDATE",
            [$tid, $sid]
        )->fetch(PDO::FETCH_ASSOC);

        if ($sport === false) {
            throw new DomainException('ไม่พบรายการกีฬา', 404);
        }

        if (
            $write
            && (
                $status !== 'DRAFT'
                || $sport['competition_status'] !== 'PREPARING'
            )
        ) {
            throw new DomainException(
                'ไม่สามารถแก้ไขการตั้งค่ากีฬาในสถานะปัจจุบัน',
                409
            );
        }

        return $sport;
    }

    // อ่านข้อมูลหน้าตั้งค่ากีฬา
    public function read(
        string $tid,
        string $sid,
        string $uid
    ): array {

        return $this->transaction(
            function () use ($tid, $sid, $uid): array {

                $sport = $this->guard($tid, $sid, $uid, false);

                $managers = $this->query(
                    "SELECT s.staff_id, u.display_name, u.email
                     FROM tournament_staff s
                     JOIN users u
                       ON u.user_id = s.user_id
                       AND u.scope = s.scope
                     WHERE s.tournament_id = ?
                       AND s.scope = 'TOURNAMENT'
                       AND s.role_code = 'SPORT_MANAGER'
                       AND s.status = 'ACTIVE'
                       AND u.status = 'ACTIVE'
                       AND NOT EXISTS (
                           SELECT 1
                           FROM sport_staff_assignments a
                           WHERE a.tournament_id = s.tournament_id
                             AND a.tournament_sport_id = ?
                             AND a.staff_id = s.staff_id
                             AND a.duty = 'MANAGER'
                       )
                     ORDER BY u.display_name",
                    [$tid, $sid]
                )->fetchAll(PDO::FETCH_ASSOC);

                $assignments = $this->query(
                    "SELECT
                        a.staff_id,
                        u.display_name,
                        u.email,
                        s.status AS staff_status
                     FROM sport_staff_assignments a
                     JOIN tournament_staff s
                       ON s.tournament_id = a.tournament_id
                       AND s.staff_id = a.staff_id
                     JOIN users u
                       ON u.user_id = s.user_id
                       AND u.scope = s.scope
                     WHERE a.tournament_id = ?
                       AND a.tournament_sport_id = ?
                       AND a.duty = 'MANAGER'
                     ORDER BY u.display_name",
                    [$tid, $sid]
                )->fetchAll(PDO::FETCH_ASSOC);

                $rules = $this->query(
                    "SELECT r.*,
                        (
                            SELECT GROUP_CONCAT(
                                CONCAT(p.placement, ':', p.points)
                                ORDER BY p.placement
                                SEPARATOR ', '
                            )
                            FROM rule_rank_points p
                            WHERE p.rule_id = r.rule_id
                        ) AS rank_points
                     FROM sport_rules r
                     WHERE r.tournament_id = ?
                       AND r.tournament_sport_id = ?
                     ORDER BY r.version_no DESC",
                    [$tid, $sid]
                )->fetchAll(PDO::FETCH_ASSOC);

                return compact(
                    'sport',
                    'managers',
                    'assignments',
                    'rules'
                );
            }
        );
    }

    // เพิ่มหรือนำผู้จัดการกีฬาออก
    public function changeManager(
        string $tid,
        string $sid,
        string $uid,
        string $staffId,
        bool $assign
    ): void {

        $this->transaction(
            function () use (
                $tid,
                $sid,
                $uid,
                $staffId,
                $assign
            ): void {

                $sport = $this->guard($tid, $sid, $uid, true);

                $existing = $this->query(
                    "SELECT staff_id
                     FROM sport_staff_assignments
                     WHERE tournament_id = ?
                       AND tournament_sport_id = ?
                       AND staff_id = ?
                       AND duty = 'MANAGER'
                     FOR UPDATE",
                    [$tid, $sid, $staffId]
                )->fetchColumn();

                if ($assign) {

                    if ((int) $sport['is_active'] !== 1) {
                        throw new DomainException(
                            'กรุณาเปิดใช้งานกีฬาก่อน',
                            409
                        );
                    }

                    if ($existing !== false) {
                        throw new DomainException(
                            'มอบหมายผู้จัดการกีฬานี้แล้ว',
                            409
                        );
                    }

                    $staff = $this->query(
                        "SELECT s.staff_id
                         FROM tournament_staff s
                         JOIN users u
                           ON u.user_id = s.user_id
                           AND u.scope = s.scope
                         WHERE s.tournament_id = ?
                           AND s.staff_id = ?
                           AND s.role_code = 'SPORT_MANAGER'
                           AND s.scope = 'TOURNAMENT'
                           AND s.status = 'ACTIVE'
                           AND u.status = 'ACTIVE'
                         FOR UPDATE",
                        [$tid, $staffId]
                    )->fetchColumn();

                    if ($staff === false) {
                        throw new DomainException(
                            'ผู้จัดการกีฬาไม่พร้อมรับมอบหมาย',
                            422
                        );
                    }

                    $this->query(
                        "INSERT INTO sport_staff_assignments
                         (tournament_id, tournament_sport_id,
                          staff_id, duty)
                         VALUES (?, ?, ?, 'MANAGER')",
                        [$tid, $sid, $staffId]
                    );
                } else {

                    if ($existing === false) {
                        throw new DomainException(
                            'ไม่พบการมอบหมายนี้',
                            409
                        );
                    }

                    // ป้องกันการถอนผู้รับผิดชอบที่มีผลรอตรวจสอบ
                    $pending = $this->query(
                        "SELECT result_id FROM match_results
                         WHERE tournament_id = ?
                           AND tournament_sport_id = ?
                           AND entered_by_staff_id = ?
                           AND status IN ('DRAFT', 'SUBMITTED')
                         LIMIT 1 FOR UPDATE",
                        [$tid, $sid, $staffId]
                    )->fetchColumn();

                    if ($pending !== false) {
                        throw new DomainException(
                            'ยังมีผลการแข่งขันที่ดำเนินการไม่เสร็จ',
                            409
                        );
                    }

                    $live = $this->query(
                        "SELECT match_id FROM matches
                         WHERE tournament_id = ?
                           AND tournament_sport_id = ?
                           AND status = 'LIVE'
                         LIMIT 1 FOR UPDATE",
                        [$tid, $sid]
                    )->fetchColumn();

                    if ($live !== false) {
                        throw new DomainException(
                            'ยังมีการแข่งขันที่กำลังดำเนินอยู่',
                            409
                        );
                    }

                    $this->query(
                        "DELETE FROM sport_staff_assignments
                         WHERE tournament_id = ?
                           AND tournament_sport_id = ?
                           AND staff_id = ?
                           AND duty = 'MANAGER'",
                        [$tid, $sid, $staffId]
                    );
                }

                $this->audit(
                    $tid,
                    $uid,
                    $assign
                        ? 'tournament.sport.manager.assigned'
                        : 'tournament.sport.manager.removed',
                    'sport_staff_assignments',
                    "$sid:$staffId:MANAGER",
                    ['assigned' => !$assign],
                    [
                        'assigned' => $assign,
                        'staff_id' => $staffId,
                        'tournament_sport_id' => $sid,
                        'duty' => 'MANAGER',
                    ]
                );
            }
        );
    }

    // สร้างกติกาเวอร์ชันใหม่ ไม่เขียนทับประวัติ
    public function updateSchedulingDefaults(
        string $tid,
        string $sid,
        string $uid,
        string $expectedVersion,
        ?int $duration,
        ?int $break
    ): void {
        $this->transaction(function () use ($tid, $sid, $uid, $expectedVersion, $duration, $break): void {
            $sport = $this->guard($tid, $sid, $uid, true);
            if ((int) $sport['is_active'] !== 1 || $sport['updated_at'] !== $expectedVersion) {
                throw new DomainException('ข้อมูลรายการกีฬาเปลี่ยนแปลง กรุณาโหลดหน้าใหม่', 409);
            }
            $before = [
                'default_match_duration_minutes' => $sport['default_match_duration_minutes'] === null
                    ? null : (int) $sport['default_match_duration_minutes'],
                'default_match_break_minutes' => $sport['default_match_break_minutes'] === null
                    ? null : (int) $sport['default_match_break_minutes'],
            ];
            $after = ['default_match_duration_minutes' => $duration, 'default_match_break_minutes' => $break];
            if ($before === $after) {
                return;
            }
            $this->query(
                'UPDATE tournament_sports SET default_match_duration_minutes = ?, default_match_break_minutes = ?,
                     updated_at = GREATEST(UTC_TIMESTAMP(6), TIMESTAMPADD(MICROSECOND, 1, updated_at))
                 WHERE tournament_id = ? AND tournament_sport_id = ?',
                [$duration, $break, $tid, $sid]
            );
            $this->audit($tid, $uid, 'tournament.sport.schedule_defaults.updated', 'tournament_sports', $sid, $before, $after);
        });
    }

    public function createRule(
        string $tid,
        string $sid,
        string $uid,
        array $rule
    ): string {

        return $this->transaction(
            function () use ($tid, $sid, $uid, $rule): string {

                $sport = $this->guard($tid, $sid, $uid, true);

                if ((int) $sport['is_active'] !== 1) {
                    throw new DomainException(
                        'กรุณาเปิดใช้งานกีฬาก่อน',
                        409
                    );
                }

                $latest = $this->query(
                    "SELECT version_no FROM sport_rules
                     WHERE tournament_id = ?
                       AND tournament_sport_id = ?
                     ORDER BY version_no DESC
                     LIMIT 1 FOR UPDATE",
                    [$tid, $sid]
                )->fetchColumn();

                $currentVersion = $latest === false
                    ? 0 : (int) $latest;

                if ($currentVersion !== $rule['expected_version']) {
                    throw new DomainException(
                        'มีกติกาเวอร์ชันใหม่แล้ว กรุณาโหลดหน้าใหม่',
                        409
                    );
                }

                $version = $currentVersion + 1;

                $this->query(
                    "INSERT INTO sport_rules (
                        tournament_id,
                        tournament_sport_id,
                        version_no,
                        scoring_mode,
                        lower_is_better,
                        allow_draw,
                        win_points,
                        draw_points,
                        loss_points,
                        measurement_unit,
                        rules_text
                     ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [
                        $tid,
                        $sid,
                        $version,
                        $rule['scoring_mode'],
                        $rule['lower_is_better'],
                        $rule['allow_draw'],
                        $rule['win_points'],
                        $rule['draw_points'],
                        $rule['loss_points'],
                        $rule['measurement_unit'],
                        $rule['rules_text'],
                    ]
                );

                $ruleId = (string) $this->pdo->lastInsertId();

                foreach ($rule['rank_points'] as $placement => $points) {
                    $this->query(
                        "INSERT INTO rule_rank_points
                         (rule_id, placement, points)
                         VALUES (?, ?, ?)",
                        [$ruleId, $placement, $points]
                    );
                }

                $this->audit(
                    $tid,
                    $uid,
                    'tournament.sport.rule.created',
                    'sport_rules',
                    $ruleId,
                    null,
                    $rule + [
                        'version_no' => $version,
                        'tournament_sport_id' => $sid,
                    ]
                );

                return $ruleId;
            }
        );
    }

    private function audit(
        string $tid,
        string $uid,
        string $action,
        string $table,
        string $key,
        ?array $before,
        array $after
    ): void {

        $flags = JSON_THROW_ON_ERROR
            | JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES;

        $this->query(
            "INSERT INTO audit_logs (
                actor_user_id, tournament_id,
                action_code, entity_table, entity_key,
                before_json, after_json
             ) VALUES (?, ?, ?, ?, ?, ?, ?)",
            [
                $uid,
                $tid,
                $action,
                $table,
                $key,
                $before === null ? null : json_encode($before, $flags),
                json_encode($after, $flags),
            ]
        );
    }
}
