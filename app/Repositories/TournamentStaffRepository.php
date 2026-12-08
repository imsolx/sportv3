<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;
use PDOException;
use DomainException;
use RuntimeException;
use Throwable;

/**
 * หน้าที่: เข้าถึงข้อมูลทีมงานภายในทัวร์นาเมนท์
 *
 * การทำงาน:
 * - อ่านรายการทีมงานของโครงการ
 * - ตรวจสอบสิทธิ์ก่อนเข้าถึงข้อมูล
 * - เชื่อมข้อมูลบัญชีและบทบาท
 */

final class TournamentStaffRepository
{
    // บทบาทที่อนุญาตให้จัดการภายในโครงการ
    private const MANAGEABLE_ROLES = [
        'SPORT_MANAGER',
        'MATCH_OFFICIAL',
        'PUBLIC_RELATION',
    ];

    public function __construct(
        private PDO $pdo
    ) {}


    // ==========================================
    // 1. อ่านรายการทีมงานภายในโครงการ
    // ==========================================

    public function findAllForTournament(
        string $tournamentId,
        string $actorUserId
    ): array {

        if (
            !$this->validId($tournamentId)
            || !$this->validId($actorUserId)
        ) {
            return [];
        }

        $statement = $this->pdo->prepare(

            "SELECT

                CAST(s.staff_id AS CHAR) AS staff_id,

                CAST(s.tournament_id AS CHAR)
                    AS tournament_id,

                CAST(s.user_id AS CHAR) AS user_id,

                u.display_name,

                u.email,

                u.status AS user_status,

                s.role_code,

                r.name_th AS role_name,

                s.status AS staff_status,

                s.job_title,

                s.joined_at

             FROM tournament_staff AS s

             JOIN users AS u
                ON u.user_id = s.user_id
               AND u.scope = s.scope

             JOIN roles AS r
                ON r.role_code = s.role_code
               AND r.scope = s.scope

             WHERE s.tournament_id = :tournament_id

               AND s.scope = 'TOURNAMENT'

               AND EXISTS (

                    SELECT 1

                    FROM tournament_staff AS actor

                    JOIN users AS actor_user
                        ON actor_user.user_id = actor.user_id
                       AND actor_user.scope = actor.scope

                    JOIN role_permissions AS rp
                        ON rp.role_code = actor.role_code
                       AND rp.scope = actor.scope

                    WHERE actor.tournament_id = s.tournament_id

                      AND actor.user_id = :actor_user_id

                      AND actor.scope = 'TOURNAMENT'

                      AND actor.status = 'ACTIVE'

                      AND actor_user.status = 'ACTIVE'

                      AND rp.permission_code =
                          'tournament.staff.manage'

               )

             ORDER BY

                CASE
                    WHEN s.role_code = 'OPERATION_ADMIN'
                    THEN 0
                    ELSE 1
                END,

                CASE
                    WHEN s.status = 'ACTIVE'
                    THEN 0
                    ELSE 1
                END,

                u.display_name ASC,

                s.staff_id ASC"
        );

        $statement->execute([

            'tournament_id' => $tournamentId,

            'actor_user_id' => $actorUserId,

        ]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }


    /**
     * ค้นหาบัญชีที่ยังไม่เป็นสมาชิกโครงการ
     */
    public function searchAvailableUsers(
        string $tournamentId,
        string $actorUserId,
        string $keyword
    ): array {

        $pattern = '%' . strtr($keyword, [
            '!' => '!!',
            '%' => '!%',
            '_' => '!_',
        ]) . '%';

        $statement = $this->pdo->prepare(
            "SELECT
                u.display_name,
                u.email
             FROM users u

             WHERE u.scope = 'TOURNAMENT'
               AND u.status = 'ACTIVE'

               AND NOT EXISTS (
                   SELECT 1
                   FROM tournament_staff s
                   WHERE s.tournament_id = :target_id
                     AND s.user_id = u.user_id
               )

               AND EXISTS (
                   SELECT 1
                   FROM tournament_staff actor
                   JOIN users au
                     ON au.user_id = actor.user_id
                     AND au.scope = actor.scope
                   JOIN role_permissions rp
                     ON rp.role_code = actor.role_code
                     AND rp.scope = actor.scope
                   JOIN tournaments t
                     ON t.tournament_id = actor.tournament_id

                   WHERE actor.tournament_id = :actor_tid
                     AND actor.user_id = :actor_uid
                     AND actor.scope = 'TOURNAMENT'
                     AND actor.status = 'ACTIVE'
                     AND au.status = 'ACTIVE'
                     AND t.status = 'DRAFT'
                     AND rp.permission_code =
                         'tournament.staff.manage'
               )

               AND (
                   u.display_name LIKE :name ESCAPE '!'
                   OR u.email LIKE :email ESCAPE '!'
               )

             ORDER BY u.display_name, u.user_id
             LIMIT 20"
        );

        $statement->execute([
            'target_id' => $tournamentId,
            'actor_tid' => $tournamentId,
            'actor_uid' => $actorUserId,
            'name' => $pattern,
            'email' => $pattern,
        ]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }


    // ==========================================
    // 2. เพิ่มสมาชิกจากบัญชีที่มีอยู่
    // ==========================================

    public function addStaff(
        string $tournamentId,
        string $actorUserId,
        string $email,
        string $roleCode
    ): string {

        $email = trim($email);

        if (
            strlen($email) > 254
            || !filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {
            throw new DomainException(
                'รูปแบบอีเมลไม่ถูกต้อง',
                422
            );
        }

        $this->assertManageableRole($roleCode);

        return $this->writeTransaction(
            $tournamentId,
            $actorUserId,

            function () use (
                $tournamentId,
                $actorUserId,
                $email,
                $roleCode
            ): string {

                // ตรวจสอบบัญชีปลายทาง

                $statement = $this->pdo->prepare(
                    "SELECT CAST(user_id AS CHAR)

                     FROM users

                     WHERE email = :email
                       AND scope = 'TOURNAMENT'
                       AND status = 'ACTIVE'

                     LIMIT 1 FOR UPDATE"
                );

                $statement->execute([
                    'email' => $email,
                ]);

                $userId = $statement->fetchColumn();

                if ($userId === false) {
                    throw new DomainException(
                        'ไม่พบบัญชีที่สามารถเพิ่มเป็นทีมงานได้',
                        422
                    );
                }

                return $this->insertStaff($tournamentId, $actorUserId, (string) $userId, $email, $roleCode);
            }
        );
    }

    public function createTestStaff(
        string $tournamentId,
        string $actorUserId,
        string $email,
        string $roleCode,
        string $name,
        string $passwordHash
    ): string {
        $this->assertManageableRole($roleCode);

        return $this->writeTransaction(
            $tournamentId,
            $actorUserId,
            function () use ($tournamentId, $actorUserId, $email, $roleCode, $name, $passwordHash): string {
                $statement = $this->pdo->prepare(
                    "INSERT INTO users (email, display_name, password_hash, scope, status, email_verified_at)
                     VALUES (?, ?, ?, 'TOURNAMENT', 'ACTIVE', NULL)"
                );
                try {
                    $statement->execute([$email, $name, $passwordHash]);
                } catch (PDOException $exception) {
                    if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
                        throw new DomainException('อีเมลนี้มีบัญชีอยู่แล้ว', 422);
                    }
                    throw $exception;
                }

                $userId = (string) $this->pdo->lastInsertId();
                return $this->insertStaff($tournamentId, $actorUserId, $userId, $email, $roleCode, true);
            }
        );
    }

    private function insertStaff(
        string $tournamentId,
        string $actorUserId,
        string $userId,
        string $email,
        string $roleCode,
        bool $accountCreated = false
    ): string {
        $statement = $this->pdo->prepare(
            'SELECT status FROM tournament_staff WHERE tournament_id = ? AND user_id = ? FOR UPDATE'
        );
        $statement->execute([$tournamentId, $userId]);
        $existingStatus = $statement->fetchColumn();
        if ($existingStatus !== false) {
            $message = $existingStatus === 'ACTIVE'
                ? 'บัญชีนี้เป็นสมาชิกของโครงการอยู่แล้ว'
                : 'บัญชีนี้มีประวัติเป็นสมาชิก กรุณาคืนสถานะจากรายการทีมงาน';
            throw new DomainException($message, 409);
        }

        $statement = $this->pdo->prepare(
            "INSERT INTO tournament_staff (tournament_id, user_id, role_code, scope, status)
             VALUES (?, ?, ?, 'TOURNAMENT', 'ACTIVE')"
        );
        $statement->execute([$tournamentId, $userId, $roleCode]);
        $staffId = (string) $this->pdo->lastInsertId();
        if (!$this->validId($staffId)) {
            throw new RuntimeException('Unable to retrieve staff ID.');
        }

        // Invitation writes take the same tournament lock before touching this account.
        $statement = $this->pdo->prepare(
            "UPDATE invitations SET status = 'REVOKED'
             WHERE tournament_id = ? AND scope = 'TOURNAMENT' AND email = ? AND status = 'PENDING'"
        );
        $statement->execute([$tournamentId, $email]);
        $revokedInvitations = $statement->rowCount();

        (new NotificationRepository($this->pdo))->insertMembershipAdded($userId, $tournamentId, $roleCode);
        $this->writeStaffAudit($tournamentId, $actorUserId, $staffId, 'tournament.staff.added', null, [
            'user_id' => $userId,
            'role_code' => $roleCode,
            'status' => 'ACTIVE',
            'account_created' => $accountCreated,
            'revoked_invitations' => $revokedInvitations,
        ]);

        return $staffId;
    }


    // ==========================================
    // 3. เปลี่ยนบทบาทสมาชิก
    // ==========================================

    public function changeRole(
        string $tournamentId,
        string $actorUserId,
        string $staffId,
        string $expectedRole,
        string $newRole
    ): bool {

        $this->assertManageableRole($newRole);

        return $this->writeTransaction(
            $tournamentId,
            $actorUserId,

            function () use (
                $tournamentId,
                $actorUserId,
                $staffId,
                $expectedRole,
                $newRole
            ): bool {

                $staff = $this->findStaffForUpdate(
                    $tournamentId,
                    $staffId
                );

                if ($staff['role_code'] !== $expectedRole) {
                    throw new DomainException(
                        'บทบาทมีการเปลี่ยนแปลง กรุณาโหลดข้อมูลใหม่',
                        409
                    );
                }

                if (
                    $staff['status'] !== 'ACTIVE'
                    || $staff['user_status'] !== 'ACTIVE'
                ) {
                    throw new DomainException(
                        'สมาชิกไม่ได้อยู่ในสถานะพร้อมใช้งาน',
                        409
                    );
                }

                if ($expectedRole === $newRole) {
                    return false;
                }

                $this->assertNoAssignments(
                    $tournamentId,
                    $staffId
                );

                $statement = $this->pdo->prepare(
                    "UPDATE tournament_staff

                     SET role_code = :role_code

                     WHERE tournament_id = :tournament_id
                       AND staff_id = :staff_id"
                );

                $statement->execute([
                    'role_code' => $newRole,
                    'tournament_id' => $tournamentId,
                    'staff_id' => $staffId,
                ]);

                if ($statement->rowCount() !== 1) {
                    throw new RuntimeException(
                        'Unable to update staff role.'
                    );
                }

                $this->writeStaffAudit(
                    $tournamentId,
                    $actorUserId,
                    $staffId,
                    'tournament.staff.role.updated',
                    ['role_code' => $expectedRole],
                    ['role_code' => $newRole]
                );

                return true;
            }
        );
    }


    // ==========================================
    // 4. ระงับ เปิดใช้งาน ถอน และคืนสมาชิก
    // ==========================================

    public function updateStaffStatus(
        string $tournamentId,
        string $actorUserId,
        string $staffId,
        string $expectedStatus,
        string $targetStatus
    ): bool {

        if (!in_array(
            $targetStatus,
            ['ACTIVE', 'SUSPENDED', 'REMOVED'],
            true
        )) {
            throw new DomainException(
                'สถานะสมาชิกไม่ถูกต้อง',
                422
            );
        }

        return $this->writeTransaction(
            $tournamentId,
            $actorUserId,

            function () use (
                $tournamentId,
                $actorUserId,
                $staffId,
                $expectedStatus,
                $targetStatus
            ): bool {

                $staff = $this->findStaffForUpdate(
                    $tournamentId,
                    $staffId
                );

                $current = $staff['status'];

                if ($current !== $expectedStatus) {
                    throw new DomainException(
                        'สถานะมีการเปลี่ยนแปลง กรุณาโหลดข้อมูลใหม่',
                        409
                    );
                }

                // สมาชิกที่ถูกถอนสามารถคืนเป็น ACTIVE เท่านั้น
                if ($current === 'REMOVED') {

                    if ($targetStatus !== 'ACTIVE') {
                        throw new DomainException(
                            'สมาชิกที่ถูกถอนสามารถคืนสถานะเป็นใช้งานได้เท่านั้น',
                            409
                        );
                    }
                } elseif (!in_array(
                    $current,
                    ['ACTIVE', 'SUSPENDED'],
                    true
                )) {
                    throw new DomainException(
                        'ไม่สามารถแก้ไขสถานะสมาชิกนี้ได้',
                        409
                    );
                }

                // ไม่แก้ไขฐานข้อมูลหากสถานะไม่เปลี่ยนแปลง
                if ($current === $targetStatus) {
                    return false;
                }

                // ตรวจสอบงานค้างก่อนระงับหรือถอนสมาชิก
                if (in_array(
                    $targetStatus,
                    ['SUSPENDED', 'REMOVED'],
                    true
                )) {

                    $this->assertNoAssignments(
                        $tournamentId,
                        $staffId
                    );
                }

                if (
                    $targetStatus === 'ACTIVE'
                    && $staff['user_status'] !== 'ACTIVE'
                ) {
                    throw new DomainException(
                        'บัญชีผู้ใช้งานยังไม่พร้อมใช้งาน',
                        409
                    );
                }

                $statement = $this->pdo->prepare(
                    "UPDATE tournament_staff

                     SET status = :status

                     WHERE tournament_id = :tournament_id
                       AND staff_id = :staff_id"
                );

                $statement->execute([
                    'status' => $targetStatus,
                    'tournament_id' => $tournamentId,
                    'staff_id' => $staffId,
                ]);

                if ($statement->rowCount() !== 1) {
                    throw new RuntimeException(
                        'Unable to update staff status.'
                    );
                }

                $this->writeStaffAudit(
                    $tournamentId,
                    $actorUserId,
                    $staffId,
                    'tournament.staff.status.updated',
                    ['status' => $current],
                    ['status' => $targetStatus]
                );

                return true;
            }
        );
    }


    // ==========================================
    // 5. Transaction และ Authorization
    // ==========================================

    private function writeTransaction(
        string $tournamentId,
        string $actorUserId,
        callable $operation
    ): mixed {

        if (
            !$this->validId($tournamentId)
            || !$this->validId($actorUserId)
        ) {
            throw new DomainException(
                'ข้อมูลอ้างอิงไม่ถูกต้อง',
                404
            );
        }

        if ($this->pdo->inTransaction()) {
            throw new RuntimeException(
                'Unexpected active transaction.'
            );
        }

        $this->pdo->beginTransaction();

        try {

            // ล็อกโครงการเพื่อป้องกันการเปลี่ยนสถานะ
            // ระหว่างแก้ไขสมาชิก

            $statement = $this->pdo->prepare(
                "SELECT status

                 FROM tournaments

                 WHERE tournament_id = :tournament_id

                 FOR UPDATE"
            );

            $statement->execute([
                'tournament_id' => $tournamentId,
            ]);

            $status = $statement->fetchColumn();

            if ($status === false) {
                throw new DomainException(
                    'ไม่พบโครงการที่ต้องการ',
                    404
                );
            }

            // ตรวจสอบสิทธิ์ซ้ำภายใน Transaction

            $statement = $this->pdo->prepare(
                "SELECT s.staff_id

                 FROM tournament_staff AS s

                 JOIN users AS u
                    ON u.user_id = s.user_id
                   AND u.scope = s.scope

                 JOIN role_permissions AS rp
                    ON rp.role_code = s.role_code
                   AND rp.scope = s.scope

                 WHERE s.tournament_id = :tournament_id
                   AND s.user_id = :user_id
                   AND s.scope = 'TOURNAMENT'
                   AND s.status = 'ACTIVE'
                   AND u.status = 'ACTIVE'
                   AND rp.permission_code =
                       'tournament.staff.manage'

                 LIMIT 1 FOR UPDATE"
            );

            $statement->execute([
                'tournament_id' => $tournamentId,
                'user_id' => $actorUserId,
            ]);

            if ($statement->fetchColumn() === false) {
                throw new DomainException(
                    'คุณไม่มีสิทธิ์จัดการทีมงานของโครงการนี้',
                    403
                );
            }

            if ($status !== 'DRAFT') {
                throw new DomainException(
                    'ไม่สามารถแก้ไขทีมงานในสถานะโครงการปัจจุบัน',
                    409
                );
            }

            $result = $operation();

            $this->pdo->commit();

            return $result;
        } catch (Throwable $exception) {

            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $exception;
        }
    }


    // ==========================================
    // 6. อ่านและล็อกสมาชิกก่อนแก้ไข
    // ==========================================

    private function findStaffForUpdate(
        string $tournamentId,
        string $staffId
    ): array {

        if (!$this->validId($staffId)) {
            throw new DomainException(
                'ไม่พบสมาชิกที่ต้องการ',
                404
            );
        }

        $statement = $this->pdo->prepare(
            "SELECT

                CAST(s.staff_id AS CHAR) AS staff_id,
                CAST(s.user_id AS CHAR) AS user_id,
                s.role_code,
                s.status,
                u.status AS user_status,
                CAST(t.owner_user_id AS CHAR) AS owner_user_id

             FROM tournament_staff AS s

             JOIN users AS u
                ON u.user_id = s.user_id
               AND u.scope = s.scope

             JOIN tournaments AS t
                ON t.tournament_id = s.tournament_id

             WHERE s.tournament_id = :tournament_id
               AND s.staff_id = :staff_id
               AND s.scope = 'TOURNAMENT'

             LIMIT 1 FOR UPDATE"
        );

        $statement->execute([
            'tournament_id' => $tournamentId,
            'staff_id' => $staffId,
        ]);

        $staff = $statement->fetch(PDO::FETCH_ASSOC);

        if ($staff === false) {
            throw new DomainException(
                'ไม่พบสมาชิกที่ต้องการ',
                404
            );
        }

        // ป้องกันเจ้าของโครงการและ Operation Admin

        if (
            $staff['user_id'] === $staff['owner_user_id']
            || !in_array(
                $staff['role_code'],
                self::MANAGEABLE_ROLES,
                true
            )
        ) {
            throw new DomainException(
                'ไม่สามารถแก้ไขสมาชิกประเภทนี้ได้',
                403
            );
        }

        return $staff;
    }


    // ==========================================
    // 7. ตรวจสอบงานที่มอบหมาย
    // ==========================================

    private function assertNoAssignments(
        string $tournamentId,
        string $staffId
    ): void {

        // ตรวจสอบงานกีฬาที่ได้รับมอบหมาย

        $statement = $this->pdo->prepare(
            "SELECT staff_id

         FROM sport_staff_assignments

         WHERE tournament_id = :tournament_id
           AND staff_id = :staff_id

         LIMIT 1 FOR UPDATE"
        );

        $statement->execute([
            'tournament_id' => $tournamentId,
            'staff_id' => $staffId,
        ]);

        if ($statement->fetchColumn() !== false) {

            throw new DomainException(
                'สมาชิกยังมีงานกีฬาที่ได้รับมอบหมาย '
                    . 'กรุณาจัดการการมอบหมายงานก่อน',
                409
            );
        }


        // ตรวจสอบงานบันทึกผลการแข่งขันที่ยังไม่เสร็จ

        $statement = $this->pdo->prepare(
            "SELECT entered_by_staff_id

         FROM match_results

         WHERE tournament_id = :tournament_id
           AND entered_by_staff_id = :staff_id
           AND status IN ('DRAFT', 'SUBMITTED')

         LIMIT 1 FOR UPDATE"
        );

        $statement->execute([
            'tournament_id' => $tournamentId,
            'staff_id' => $staffId,
        ]);

        if ($statement->fetchColumn() !== false) {

            throw new DomainException(
                'สมาชิกยังมีรายการผลการแข่งขันที่ดำเนินการไม่เสร็จ '
                    . 'กรุณาจัดการผลการแข่งขันก่อน',
                409
            );
        }


        // ตรวจสอบงานประชาสัมพันธ์ที่ยังไม่เสร็จ

        $statement = $this->pdo->prepare(
            "SELECT author_staff_id

         FROM pr_posts

         WHERE tournament_id = :tournament_id
           AND author_staff_id = :staff_id
           AND status IN ('DRAFT', 'SCHEDULED')

         LIMIT 1 FOR UPDATE"
        );

        $statement->execute([
            'tournament_id' => $tournamentId,
            'staff_id' => $staffId,
        ]);

        if ($statement->fetchColumn() !== false) {

            throw new DomainException(
                'สมาชิกยังมีงานประชาสัมพันธ์ที่ดำเนินการไม่เสร็จ '
                    . 'กรุณาจัดการงานประชาสัมพันธ์ก่อน',
                409
            );
        }
    }


    // ==========================================
    // 8. ตรวจสอบบทบาทที่อนุญาต
    // ==========================================

    private function assertManageableRole(
        string $roleCode
    ): void {

        if (!in_array(
            $roleCode,
            self::MANAGEABLE_ROLES,
            true
        )) {
            throw new DomainException(
                'ไม่อนุญาตให้กำหนดบทบาทนี้',
                422
            );
        }
    }


    // ==========================================
    // 9. บันทึก Audit Log
    // ==========================================

    private function writeStaffAudit(
        string $tournamentId,
        string $actorUserId,
        string $staffId,
        string $actionCode,
        ?array $before,
        array $after
    ): void {

        $options = JSON_THROW_ON_ERROR
            | JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES;

        $statement = $this->pdo->prepare(
            "INSERT INTO audit_logs (

                actor_user_id,
                tournament_id,
                action_code,
                entity_table,
                entity_key,
                before_json,
                after_json

             ) VALUES (

                :actor_user_id,
                :tournament_id,
                :action_code,
                'tournament_staff',
                :entity_key,
                :before_json,
                :after_json

             )"
        );

        $statement->execute([

            'actor_user_id' => $actorUserId,

            'tournament_id' => $tournamentId,

            'action_code' => $actionCode,

            'entity_key' => $staffId,

            'before_json' => $before === null
                ? null
                : json_encode($before, $options),

            'after_json' => json_encode($after, $options),

        ]);
    }


    // ==========================================
    // 10. ตรวจสอบรหัส BIGINT UNSIGNED
    // ==========================================

    private function validId(string $id): bool
    {
        return preg_match(
            '/\A[1-9][0-9]{0,19}\z/',
            $id
        ) === 1

            && (
                strlen($id) < 20

                || strcmp(
                    $id,
                    '18446744073709551615'
                ) <= 0
            );
    }
}
