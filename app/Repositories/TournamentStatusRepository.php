<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\TournamentStatusPolicy;
use PDO;
use DomainException;
use RuntimeException;
use Throwable;

/**
 * หน้าที่: จัดการการเปลี่ยนสถานะทัวร์นาเมนท์
 *
 * การทำงาน:
 * - ตรวจสอบสิทธิ์และล็อกข้อมูล
 * - ตรวจสอบ Status Revision
 * - บังคับใช้ State Transition Policy
 * - ตรวจสอบเงื่อนไขการเปลี่ยนสถานะ
 * - บันทึกสถานะและ Audit Log
 * - ควบคุม Database Transaction
 */

final class TournamentStatusRepository
{
    public function __construct(
        private PDO $pdo,
        private TournamentStatusPolicy $policy
    ) {}


    // ==========================================
    // Read Lifecycle Readiness
    // ==========================================

    public function inspectReadiness(
        string $tournamentId,
        string $userId,
        string $expectedRevision,
        string $targetStatus
    ): array {

        if (
            !$this->validId($tournamentId)
            || !$this->validId($userId)
        ) {
            throw new DomainException(
                'ข้อมูลอ้างอิงโครงการไม่ถูกต้อง',
                404
            );
        }

        if (!$this->validId($expectedRevision)) {
            throw new DomainException(
                'หมายเลขเวอร์ชันสถานะไม่ถูกต้อง',
                422
            );
        }

        if (!in_array($targetStatus, ['PUBLISHED', 'ONGOING'], true)) {
            throw new DomainException(
                'สถานะนี้ยังไม่รองรับ Readiness',
                422
            );
        }

        if ($this->pdo->inTransaction()) {
            throw new RuntimeException(
                'Unexpected active transaction.'
            );
        }

        $this->pdo->beginTransaction();

        try {
            $current = $this->findEditableForUpdate($tournamentId, $userId);

            if ($current === null) {
                throw new DomainException(
                    'คุณไม่มีสิทธิ์จัดการสถานะทัวร์นาเมนท์นี้',
                    403
                );
            }

            if ((string) $current['status_revision'] !== $expectedRevision) {
                throw new DomainException(
                    'สถานะทัวร์นาเมนท์มีการเปลี่ยนแปลง กรุณาโหลดข้อมูลล่าสุด',
                    409
                );
            }

            $this->policy->assertTransition(
                (string) $current['status'],
                $targetStatus
            );

            $lifecycle = new TournamentLifecycleRepository($this->pdo);
            $result = $lifecycle->inspect($tournamentId, $targetStatus);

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
    // 1. Update Tournament Status
    // ==========================================

    public function updateStatus(
        string $tournamentId,
        string $userId,
        string $expectedRevision,
        string $targetStatus,
        ?string $reason = null
    ): bool {

        if (
            !$this->validId($tournamentId)
            || !$this->validId($userId)
        ) {

            throw new DomainException(
                'ข้อมูลอ้างอิงโครงการไม่ถูกต้อง',
                404
            );
        }

        if (!$this->validId($expectedRevision)) {

            throw new DomainException(
                'หมายเลขเวอร์ชันสถานะไม่ถูกต้อง',
                422
            );
        }

        if ($this->pdo->inTransaction()) {

            throw new RuntimeException(
                'Unexpected active transaction.'
            );
        }

        $this->pdo->beginTransaction();

        try {

            // ==================================
            // 2. Authorization & Row Lock
            // ==================================

            $current = $this->findEditableForUpdate(
                $tournamentId,
                $userId
            );

            if ($current === null) {

                throw new DomainException(
                    'คุณไม่มีสิทธิ์จัดการสถานะทัวร์นาเมนท์นี้',
                    403
                );
            }


            // ==================================
            // 3. Optimistic Locking
            // ==================================

            $currentRevision =
                (string) $current['status_revision'];

            if ($currentRevision !== $expectedRevision) {

                throw new DomainException(
                    'สถานะทัวร์นาเมนท์มีการเปลี่ยนแปลง '
                        . 'กรุณาโหลดข้อมูลล่าสุด',
                    409
                );
            }

            $currentStatus =
                (string) $current['status'];


            // ==================================
            // 4. State Transition Validation
            // ==================================

            $this->policy->assertTransition(
                $currentStatus,
                $targetStatus
            );

            $reason = $this->validateReason(
                $targetStatus,
                $reason
            );



            // ==================================
            // 5. Readiness Protection
            // ==================================

            // ตรวจความพร้อมภายใน Transaction
            // และรับรายการกีฬาที่ผ่านเงื่อนไขทั้งหมด

            $sportIds = $this->assertReadiness(
                $tournamentId,
                $targetStatus
            );



            // ==================================
            // 6. Update Tournament
            // ==================================

            $statement = $this->pdo->prepare(

                "UPDATE tournaments

                 SET
                    status = :target_status,

                    status_revision =
                        status_revision + 1,

                    updated_at = CURRENT_TIMESTAMP

                 WHERE tournament_id = :tournament_id

                   AND status = :current_status

                   AND status_revision = :revision"

            );

            $statement->execute([

                'target_status' => $targetStatus,

                'tournament_id' => $tournamentId,

                'current_status' => $currentStatus,

                'revision' => $expectedRevision,

            ]);

            if ($statement->rowCount() !== 1) {

                throw new RuntimeException(
                    'Unable to update tournament status.'
                );
            }


            // ==================================
            // 7. Read New Revision
            // ==================================

            $statement = $this->pdo->prepare(

                "SELECT
                    CAST(status_revision AS CHAR)

                 FROM tournaments

                 WHERE tournament_id = :tournament_id"

            );

            $statement->execute([
                'tournament_id' => $tournamentId,
            ]);

            $newRevision = $statement->fetchColumn();

            if (
                $newRevision === false
                || !$this->validId((string) $newRevision)
            ) {

                throw new RuntimeException(
                    'Unable to read new status revision.'
                );
            }


            // ==================================
            // 8. Audit Log
            // ==================================

            $before = [

                'status' => $currentStatus,

                'status_revision' => $currentRevision,

            ];

            $after = [

                'status' => $targetStatus,

                'status_revision' =>
                (string) $newRevision,

                'reason' => $reason,

            ];


            $this->writeAuditLog(
                $tournamentId,
                $userId,
                $before,
                $after
            );

            // ==================================
            // Synchronize Sport Lifecycle
            // ==================================

            // เปลี่ยนสถานะกีฬาที่ผ่าน Readiness
            // โดยใช้ Transaction เดียวกับ Tournament

            $this->updateSportStatuses(
                $tournamentId,
                $userId,
                $sportIds,
                $targetStatus
            );

            $this->pdo->commit();

            return true;
        } catch (Throwable $exception) {

            if ($this->pdo->inTransaction()) {

                $this->pdo->rollBack();
            }

            throw $exception;
        }
    }


    // ==========================================
    // 9. Authorization & Row Lock
    // ==========================================

    private function findEditableForUpdate(
        string $tournamentId,
        string $userId
    ): ?array {

        $statement = $this->pdo->prepare(

            "SELECT

                t.tournament_id,

                t.status,

                CAST(t.status_revision AS CHAR)
                    AS status_revision

             FROM tournaments AS t

             JOIN tournament_staff AS staff

                ON staff.tournament_id = t.tournament_id

             JOIN users AS u

                ON u.user_id = staff.user_id

               AND u.scope = staff.scope

             JOIN role_permissions AS rp

                ON rp.role_code = staff.role_code

               AND rp.scope = staff.scope

             WHERE t.tournament_id = :tournament_id

               AND u.user_id = :user_id

               AND u.scope = 'TOURNAMENT'

               AND u.status = 'ACTIVE'

               AND staff.status = 'ACTIVE'

               AND rp.permission_code = 'tournament.manage'

             LIMIT 1

             FOR UPDATE"

        );

        $statement->execute([

            'tournament_id' => $tournamentId,

            'user_id' => $userId,

        ]);

        $result = $statement->fetch(
            PDO::FETCH_ASSOC
        );

        return $result === false
            ? null
            : $result;
    }


    // ==========================================
    // 10. Validate Transition Reason
    // ==========================================

    private function validateReason(
        string $targetStatus,
        ?string $reason
    ): ?string {

        if ($reason !== null) {

            if (preg_match('//u', $reason) !== 1) {

                throw new DomainException(
                    'เหตุผลมีรูปแบบไม่ถูกต้อง',
                    422
                );
            }

            // ไม่อนุญาตอักขระควบคุม
            // ยกเว้น Tab และการขึ้นบรรทัดใหม่

            if (
                preg_match(
                    '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F-\x9F]/u',
                    $reason
                ) === 1
            ) {

                throw new DomainException(
                    'เหตุผลมีอักขระที่ไม่รองรับ',
                    422
                );
            }

            $reason = preg_replace(
                '/^\s+|\s+$/u',
                '',
                $reason
            );

            if ($reason === '') {

                $reason = null;
            }
        }

        if (
            $targetStatus === 'CANCELLED'
            && $reason === null
        ) {

            throw new DomainException(
                'กรุณาระบุเหตุผลในการยกเลิกทัวร์นาเมนท์',
                422
            );
        }

        if (
            $reason !== null

            && preg_match_all('/./us', $reason) > 500
        ) {

            throw new DomainException(
                'เหตุผลต้องไม่เกิน 500 ตัวอักษร',
                422
            );
        }

        return $reason;
    }


    // ==========================================
    // 11. Readiness Protection
    // ==========================================


    private function assertReadiness(
        string $tournamentId,
        string $targetStatus
    ): array {

        // รักษาพฤติกรรมการยกเลิกและเก็บประวัติเดิม

        if (
            in_array(
                $targetStatus,
                ['CANCELLED', 'ARCHIVED'],
                true
            )
        ) {
            return [];
        }

        // เปิดเฉพาะสถานะที่มี Readiness รองรับแล้ว

        if (
            !in_array(
                $targetStatus,
                ['PUBLISHED', 'ONGOING'],
                true
            )
        ) {
            throw new DomainException(
                'ยังไม่สามารถสิ้นสุดการแข่งขันได้ '
                    . 'เนื่องจากระบบตรวจสอบผลการแข่งขัน'
                    . 'ยังไม่พร้อมใช้งาน',
                409
            );
        }

        // ใช้ PDO Connection เดียวกับ Transaction ปัจจุบัน

        $lifecycle = new TournamentLifecycleRepository(
            $this->pdo
        );

        return $lifecycle->assertReady(
            $tournamentId,
            $targetStatus
        );
    }



    private function updateSportStatuses(
        string $tournamentId,
        string $userId,
        array $sportIds,
        string $targetStatus
    ): void {
        if ($sportIds === []) {
            return;
        }

        [$currentSportStatus, $nextSportStatus] = match ($targetStatus) {
            'PUBLISHED' => ['PREPARING', 'SCHEDULED'],
            'ONGOING' => ['SCHEDULED', 'ONGOING'],
            default => throw new RuntimeException('Unsupported sport lifecycle transition.'),
        };

        $statement = $this->pdo->prepare(
            "UPDATE tournament_sports
             SET competition_status = :next_status
             WHERE tournament_id = :tournament_id
               AND tournament_sport_id = :sport_id
               AND is_active = 1
               AND competition_status = :current_status"
        );

        foreach ($sportIds as $sportId) {
            $statement->execute([
                'next_status' => $nextSportStatus,
                'tournament_id' => $tournamentId,
                'sport_id' => $sportId,
                'current_status' => $currentSportStatus,
            ]);

            if ($statement->rowCount() !== 1) {
                throw new RuntimeException('Unable to update tournament sport status.');
            }

            $this->writeAuditLog(
                $tournamentId,
                $userId,
                ['competition_status' => $currentSportStatus],
                ['competition_status' => $nextSportStatus],
                $sportId
            );
        }
    }


    // ==========================================
    // 12. Write Status Audit Log
    // ==========================================


    private function writeAuditLog(
        string $tournamentId,
        string $userId,
        array $before,
        array $after,
        ?string $sportId = null
    ): void {


        $jsonOptions =

            JSON_THROW_ON_ERROR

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

                :entity_table,

                :entity_key,

                :before_json,

                :after_json

             )"

        );

        $statement->execute([

            'actor_user_id' => $userId,

            'tournament_id' => $tournamentId,


            'action_code' => $sportId === null
                ? 'tournament.status.updated'
                : 'tournament.sport.status.updated',

            'entity_table' => $sportId === null
                ? 'tournaments'
                : 'tournament_sports',

            'entity_key' => $sportId ?? $tournamentId,


            'before_json' => json_encode(
                $before,
                $jsonOptions
            ),

            'after_json' => json_encode(
                $after,
                $jsonOptions
            ),

        ]);

        if ($statement->rowCount() !== 1) {

            throw new RuntimeException(
                'Unable to write status audit log.'
            );
        }
    }


    // ==========================================
    // 13. Validate Unsigned BIGINT
    // ==========================================

    private function validId(string $value): bool
    {
        return preg_match(
            '/\A[1-9][0-9]{0,19}\z/',
            $value
        ) === 1

            && (

                strlen($value) < 20

                || strcmp(
                    $value,
                    '18446744073709551615'
                ) <= 0

            );
    }
}
