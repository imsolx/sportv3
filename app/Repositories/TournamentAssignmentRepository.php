<?php

declare(strict_types=1);

namespace App\Repositories;

use DomainException;
use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

/**
 * Staff Assignment Management
 *
 * จัดการการมอบหมายเจ้าหน้าที่ระดับกีฬา
 * ตรวจสอบ RBAC, Tournament Scope และ Sport Scope
 * บันทึกข้อมูลและ Audit Log ภายใน Transaction
 */
final class TournamentAssignmentRepository
{
    public function __construct(private PDO $pdo) {}

    private const DUTIES = [
        'MANAGER' => 'SPORT_MANAGER',
        'REFEREE' => 'MATCH_OFFICIAL',
        'SCORER' => 'MATCH_OFFICIAL',
    ];


    // ==========================================
    // 1. อ่านข้อมูลหน้ามอบหมายงาน
    // ==========================================

    public function read(
        string $tid,
        string $uid,
        ?string $sid = null
    ): array {

        return $this->transaction(function () use (
            $tid,
            $uid,
            $sid
        ): array {

            $actor = $this->context($tid, $uid);

            $isAdmin =
                $actor['role_code'] === 'OPERATION_ADMIN';

            // อ่านรายการกีฬาตามขอบเขตของผู้ใช้งาน

            $sql = "
                SELECT
                    ts.tournament_sport_id,
                    ts.display_name,
                    ts.event_code,
                    ts.is_active,
                    ts.competition_status,
                    s.name_th AS sport_name_th

                FROM tournament_sports ts

                JOIN sports s
                  ON s.sport_id = ts.sport_id

                WHERE ts.tournament_id = ?
            ";

            $params = [$tid];

            if (!$isAdmin) {

                $sql .= "
                    AND EXISTS (
                        SELECT 1
                        FROM sport_staff_assignments a

                        WHERE a.tournament_id =
                              ts.tournament_id

                          AND a.tournament_sport_id =
                              ts.tournament_sport_id

                          AND a.staff_id = ?
                          AND a.duty = 'MANAGER'
                    )
                ";

                $params[] = $actor['staff_id'];
            }

            $sql .= "
                ORDER BY
                    ts.is_active DESC,
                    s.name_th,
                    ts.display_name,
                    ts.tournament_sport_id
            ";

            $sports = $this->query(
                $sql,
                $params
            )->fetchAll(PDO::FETCH_ASSOC);


            // เลือกกีฬารายการแรกเมื่อไม่ได้ส่ง ID

            if ($sid === null && $sports !== []) {

                $sid = (string)
                $sports[0]['tournament_sport_id'];
            }

            $sport = $sid === null
                ? null
                : $this->sport($tid, $sid, $actor);


            // ตรวจสอบความพร้อมของการแก้ไข

            $canEdit =
                $sport !== null
                && $this->isEditable($actor, $sport);


            return [
                'role_code' => $actor['role_code'],
                'sports' => $sports,
                'sport' => $sport,
                'selected_sport_id' => $sid,

                'staff' => $sport === null
                    ? []
                    : $this->readEligibleStaff(
                        $tid,
                        $isAdmin
                    ),

                'assignments' => $sport === null
                    ? []
                    : $this->readAssignments(
                        $tid,
                        $sid
                    ),

                'can_edit' => $canEdit,

                'can_manage_managers' =>
                $canEdit && $isAdmin,
            ];
        });
    }


    // ==========================================
    // 2. อ่านรายชื่อเจ้าหน้าที่ที่มอบหมายได้
    // ==========================================

    private function readEligibleStaff(
        string $tid,
        bool $isAdmin
    ): array {

        $sql = "
            SELECT
                s.staff_id,
                s.user_id,
                s.role_code,
                s.job_title,
                u.display_name,
                u.email

            FROM tournament_staff s

            JOIN users u
              ON u.user_id = s.user_id
             AND u.scope = s.scope

            WHERE s.tournament_id = ?
              AND s.scope = 'TOURNAMENT'
              AND s.status = 'ACTIVE'
              AND u.status = 'ACTIVE'
        ";

        $sql .= $isAdmin

            ? " AND s.role_code IN (
                    'SPORT_MANAGER',
                    'MATCH_OFFICIAL'
                )"

            : " AND s.role_code = 'MATCH_OFFICIAL'";

        $sql .= "
            ORDER BY u.display_name, s.staff_id
        ";

        return $this->query(
            $sql,
            [$tid]
        )->fetchAll(PDO::FETCH_ASSOC);
    }


    // ==========================================
    // 3. อ่านรายการมอบหมายปัจจุบัน
    // ==========================================

    private function readAssignments(
        string $tid,
        string $sid
    ): array {

        return $this->query(

            "SELECT
                a.tournament_id,
                a.tournament_sport_id,
                a.staff_id,
                a.duty,

                s.role_code,
                s.status AS staff_status,
                u.status AS user_status,
                u.display_name,
                u.email,

                EXISTS (
                    SELECT 1

                    FROM match_officials mo

                    WHERE mo.tournament_id =
                          a.tournament_id

                      AND mo.tournament_sport_id =
                          a.tournament_sport_id

                      AND mo.staff_id = a.staff_id
                      AND mo.duty = a.duty

                ) AS has_match_assignments,

                EXISTS (
                    SELECT 1

                    FROM match_results mr

                    WHERE mr.tournament_id =
                          a.tournament_id

                      AND mr.tournament_sport_id =
                          a.tournament_sport_id

                      AND mr.entered_by_staff_id =
                          a.staff_id

                      AND mr.status IN (
                          'DRAFT', 'SUBMITTED'
                      )

                ) AS has_pending_results

             FROM sport_staff_assignments a

             JOIN tournament_staff s
               ON s.tournament_id = a.tournament_id
              AND s.staff_id = a.staff_id

             JOIN users u
               ON u.user_id = s.user_id
              AND u.scope = s.scope

             WHERE a.tournament_id = ?
               AND a.tournament_sport_id = ?

             ORDER BY
                a.duty = 'MANAGER' DESC,
                u.display_name,
                a.duty",

            [$tid, $sid]

        )->fetchAll(PDO::FETCH_ASSOC);
    }


    // ==========================================
    // 4. เพิ่มการมอบหมายงาน
    // ==========================================

    public function assign(
        string $tid,
        string $uid,
        string $sid,
        string $staffId,
        string $duty
    ): void {

        $this->transaction(function () use (
            $tid,
            $uid,
            $sid,
            $staffId,
            $duty
        ): void {

            $actor = $this->context($tid, $uid);

            $sport = $this->sport(
                $tid,
                $sid,
                $actor
            );

            $this->assertEditable($actor, $sport);

            $this->assertDuty($actor, $duty);

            $target = $this->targetStaff(
                $tid,
                $staffId
            );

            if (
                $target['staff_status'] !== 'ACTIVE'
                || $target['user_status'] !== 'ACTIVE'
            ) {
                throw new DomainException(
                    'เจ้าหน้าที่ไม่ได้เปิดใช้งาน',
                    409
                );
            }

            // ป้องกัน Role และ Duty ไม่ตรงกัน

            if (
                $target['role_code']
                !== self::DUTIES[$duty]
            ) {
                throw new DomainException(
                    'บทบาทเจ้าหน้าที่ไม่ตรงกับหน้าที่',
                    422
                );
            }

            $scope = [
                $tid,
                $sid,
                $staffId,
                $duty,
            ];

            // ป้องกันการมอบหมายซ้ำ

            if ($this->assignmentExists($scope)) {

                throw new DomainException(
                    'เจ้าหน้าที่ได้รับมอบหมายหน้าที่นี้แล้ว',
                    409
                );
            }

            // บันทึกข้อมูลจริง

            $this->query(
                "INSERT INTO sport_staff_assignments (
                    tournament_id,
                    tournament_sport_id,
                    staff_id,
                    duty
                 ) VALUES (?, ?, ?, ?)",
                $scope
            );

            $this->audit(
                $tid,
                $uid,
                $sid,
                $staffId,
                $duty,
                'tournament.sport.assignment.created',
                null,
                [
                    'tournament_id' => $tid,
                    'tournament_sport_id' => $sid,
                    'staff_id' => $staffId,
                    'duty' => $duty,
                ]
            );
        });
    }


    // ==========================================
    // 5. ถอนการมอบหมายงาน
    // ==========================================

    public function unassign(
        string $tid,
        string $uid,
        string $sid,
        string $staffId,
        string $duty
    ): void {

        $this->transaction(function () use (
            $tid,
            $uid,
            $sid,
            $staffId,
            $duty
        ): void {

            $actor = $this->context($tid, $uid);

            $sport = $this->sport(
                $tid,
                $sid,
                $actor
            );

            $this->assertEditable($actor, $sport);

            $this->assertDuty($actor, $duty);

            $this->targetStaff($tid, $staffId);

            $scope = [
                $tid,
                $sid,
                $staffId,
                $duty,
            ];

            if (!$this->assignmentExists($scope)) {

                throw new DomainException(
                    'ไม่พบการมอบหมายงานที่ต้องการ',
                    404
                );
            }


            // ป้องกันการถอนงานที่ถูกผูกกับแมตช์

            $hasMatches = $this->query(

                "SELECT 1
                 FROM match_officials

                 WHERE tournament_id = ?
                   AND tournament_sport_id = ?
                   AND staff_id = ?
                   AND duty = ?

                 LIMIT 1 FOR UPDATE",

                $scope

            )->fetchColumn();

            if ($hasMatches !== false) {

                throw new DomainException(
                    'เจ้าหน้าที่ยังมีแมตช์ที่ได้รับมอบหมาย '
                        . 'กรุณาถอนงานระดับแมตช์ก่อน',
                    409
                );
            }


            // ป้องกันการถอนผู้ที่มีผลค้างดำเนินการ

            $pending = $this->query(

                "SELECT result_id
                 FROM match_results

                 WHERE tournament_id = ?
                   AND tournament_sport_id = ?
                   AND entered_by_staff_id = ?

                   AND status IN (
                       'DRAFT', 'SUBMITTED'
                   )

                 LIMIT 1 FOR UPDATE",

                [$tid, $sid, $staffId]

            )->fetchColumn();

            if ($pending !== false) {

                throw new DomainException(
                    'เจ้าหน้าที่ยังมีผลการแข่งขันค้างดำเนินการ',
                    409
                );
            }


            // ถอนเฉพาะ Assignment ที่ระบุ

            $deleted = $this->query(

                "DELETE FROM sport_staff_assignments

                 WHERE tournament_id = ?
                   AND tournament_sport_id = ?
                   AND staff_id = ?
                   AND duty = ?",

                $scope

            )->rowCount();

            if ($deleted !== 1) {

                throw new DomainException(
                    'ข้อมูลการมอบหมายเปลี่ยนแปลงแล้ว',
                    409
                );
            }

            $this->audit(
                $tid,
                $uid,
                $sid,
                $staffId,
                $duty,
                'tournament.sport.assignment.removed',
                [
                    'tournament_id' => $tid,
                    'tournament_sport_id' => $sid,
                    'staff_id' => $staffId,
                    'duty' => $duty,
                ],
                null
            );
        });
    }


    // ==========================================
    // 6. ตรวจสอบสิทธิ์ระดับโครงการ
    // ==========================================

    private function context(
        string $tid,
        string $uid
    ): array {

        $this->assertId($tid);
        $this->assertId($uid);

        // Lock Tournament ก่อนเสมอ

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

        // ตรวจสอบ Role และ Permission จริง

        $actor = $this->query(

            "SELECT
                s.staff_id,
                s.role_code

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

               AND (
                    (
                        s.role_code = 'OPERATION_ADMIN'

                        AND rp.permission_code =
                            'tournament.staff.manage'
                    )
                    OR
                    (
                        s.role_code = 'SPORT_MANAGER'

                        AND rp.permission_code =
                            'tournament.staff.assign'
                    )
               )

             LIMIT 1 FOR UPDATE",

            [$tid, $uid]

        )->fetch(PDO::FETCH_ASSOC);

        if ($actor === false) {

            throw new DomainException(
                'ไม่มีสิทธิ์จัดการการมอบหมายงาน',
                403
            );
        }

        return $actor + [
            'tournament_status' => $status,
        ];
    }


    // ==========================================
    // 7. ตรวจสอบขอบเขตกีฬา
    // ==========================================

    private function sport(
        string $tid,
        string $sid,
        array $actor
    ): array {

        $this->assertId($sid);

        $sport = $this->query(

            "SELECT
                ts.*,
                s.name_th AS sport_name_th

             FROM tournament_sports ts

             JOIN sports s
               ON s.sport_id = ts.sport_id

             WHERE ts.tournament_id = ?
               AND ts.tournament_sport_id = ?

             LIMIT 1 FOR UPDATE",

            [$tid, $sid]

        )->fetch(PDO::FETCH_ASSOC);

        if ($sport === false) {

            throw new DomainException(
                'ไม่พบรายการกีฬา',
                404
            );
        }

        // Sport Manager เข้าถึงเฉพาะกีฬาที่รับผิดชอบ

        if ($actor['role_code'] === 'SPORT_MANAGER') {

            $assigned = $this->query(

                "SELECT staff_id
                 FROM sport_staff_assignments

                 WHERE tournament_id = ?
                   AND tournament_sport_id = ?
                   AND staff_id = ?
                   AND duty = 'MANAGER'

                 LIMIT 1 FOR UPDATE",

                [
                    $tid,
                    $sid,
                    $actor['staff_id'],
                ]

            )->fetchColumn();

            if ($assigned === false) {

                throw new DomainException(
                    'คุณไม่ได้รับมอบหมายกีฬานี้',
                    403
                );
            }
        }

        return $sport;
    }


    // ==========================================
    // 8. ตรวจสอบเจ้าหน้าที่เป้าหมาย
    // ==========================================

    private function targetStaff(
        string $tid,
        string $staffId
    ): array {

        $this->assertId($staffId);

        $staff = $this->query(

            "SELECT
                s.staff_id,
                s.user_id,
                s.role_code,
                s.status AS staff_status,
                u.status AS user_status

             FROM tournament_staff s

             JOIN users u
               ON u.user_id = s.user_id
              AND u.scope = s.scope

             WHERE s.tournament_id = ?
               AND s.staff_id = ?
               AND s.scope = 'TOURNAMENT'

             LIMIT 1 FOR UPDATE",

            [$tid, $staffId]

        )->fetch(PDO::FETCH_ASSOC);

        if ($staff === false) {

            throw new DomainException(
                'ไม่พบเจ้าหน้าที่ในโครงการนี้',
                404
            );
        }

        return $staff;
    }


    // ==========================================
    // 9. ตรวจสอบหน้าที่ที่อนุญาต
    // ==========================================

    private function assertDuty(
        array $actor,
        string $duty
    ): void {

        if (!isset(self::DUTIES[$duty])) {

            throw new DomainException(
                'หน้าที่นี้ยังไม่รองรับ',
                422
            );
        }

        // เฉพาะ Admin ที่กำหนดผู้จัดการกีฬาได้

        if (
            $duty === 'MANAGER'
            && $actor['role_code'] !== 'OPERATION_ADMIN'
        ) {

            throw new DomainException(
                'ไม่มีสิทธิ์กำหนดผู้จัดการกีฬา',
                403
            );
        }
    }


    // ==========================================
    // 10. ตรวจสอบสถานะการแก้ไข
    // ==========================================

    private function isEditable(
        array $actor,
        array $sport
    ): bool {

        return
            $actor['tournament_status'] === 'DRAFT'

            && (int) $sport['is_active'] === 1

            && $sport['competition_status']
            === 'PREPARING';
    }


    private function assertEditable(
        array $actor,
        array $sport
    ): void {

        if (!$this->isEditable($actor, $sport)) {

            throw new DomainException(
                'ไม่สามารถแก้ไขการมอบหมายในสถานะปัจจุบัน',
                409
            );
        }
    }


    // ==========================================
    // 11. ตรวจสอบการมอบหมายเดิม
    // ==========================================

    private function assignmentExists(
        array $scope
    ): bool {

        return $this->query(

            "SELECT 1
             FROM sport_staff_assignments

             WHERE tournament_id = ?
               AND tournament_sport_id = ?
               AND staff_id = ?
               AND duty = ?

             LIMIT 1 FOR UPDATE",

            $scope

        )->fetchColumn() !== false;
    }


    // ==========================================
    // 12. Audit Log
    // ==========================================

    private function audit(
        string $tid,
        string $uid,
        string $sid,
        string $staffId,
        string $duty,
        string $action,
        ?array $before,
        ?array $after
    ): void {

        $options =
            JSON_THROW_ON_ERROR
            | JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES;

        $entityKey = implode(':', [
            $tid,
            $sid,
            $staffId,
            $duty,
        ]);

        $this->query(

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
                'sport_staff_assignments',
                ?, ?, ?
             )",

            [
                $uid,
                $tid,
                $action,
                $entityKey,

                $before === null
                    ? null
                    : json_encode($before, $options),

                $after === null
                    ? null
                    : json_encode($after, $options),
            ]
        );
    }


    // ==========================================
    // 13. Transaction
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
    // 14. Database Query
    // ==========================================

    private function query(
        string $sql,
        array $params = []
    ): PDOStatement {

        $statement = $this->pdo->prepare($sql);

        $statement->execute($params);

        return $statement;
    }


    // ==========================================
    // 15. BIGINT UNSIGNED ID Validation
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
                'รหัสอ้างอิงไม่ถูกต้อง',
                422
            );
        }
    }
}
