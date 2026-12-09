<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;
use Throwable;
use DomainException;
use RuntimeException;

/**
 * หน้าที่: จัดการการแก้ไขข้อมูลทัวร์นาเมนท์
 * การทำงาน:
 * - ตรวจสอบสิทธิ์ภายใน Transaction
 * - บันทึกข้อมูลทั่วไปและกำหนดการ
 * - ตรวจสอบการเปลี่ยนแปลงของข้อมูล
 * - บันทึก Audit Log
 * - Rollback เมื่อเกิดข้อผิดพลาด
 */

final class TournamentManagementRepository
{
    public function __construct(
        private PDO $pdo
    ) {}


    // ==========================================
    // 1. แก้ไขข้อมูลทั่วไปของทัวร์นาเมนท์
    // ==========================================

    public function updateGeneralInformation(
        string $tournamentId,
        string $userId,
        string $name,
        ?string $shortName,
        ?string $description,
        ?string $organizerName,
        ?string $locationText,
        ?string $startsOn,
        ?string $endsOn,
        string $expectedRevision,
        bool $withinTransaction = false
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

        // ตรวจสอบรูปแบบ Revision
        if (
            preg_match(
                '/\A[1-9][0-9]{0,19}\z/',
                $expectedRevision
            ) !== 1
            || (
                strlen($expectedRevision) === 20
                && strcmp(
                    $expectedRevision,
                    '18446744073709551615'
                ) > 0
            )
        ) {
            throw new DomainException(
                'หมายเลขเวอร์ชันข้อมูลไม่ถูกต้อง',
                422
            );
        }

        // Repository นี้เป็นผู้ควบคุม Transaction
        if ($this->pdo->inTransaction() !== $withinTransaction) {

            throw new RuntimeException(
                'Unexpected active transaction.'
            );
        }

        if (!$withinTransaction) {
            $this->pdo->beginTransaction();
        }

        try {

            // ตรวจสอบสิทธิ์และล็อกข้อมูล
            $current = $this->findEditableForUpdate(
                $tournamentId,
                $userId
            );

            if ($current === null) {

                throw new DomainException(
                    'คุณไม่มีสิทธิ์จัดการทัวร์นาเมนท์นี้',
                    403
                );
            }

            // ระยะแรกอนุญาตให้แก้ไขฉบับร่างเท่านั้น
            if ($current['status'] !== 'DRAFT') {

                throw new DomainException(
                    'ขณะนี้สามารถแก้ไขได้เฉพาะทัวร์นาเมนท์ฉบับร่าง',
                    409
                );
            }


            // ==========================================
            // Optimistic Locking
            // ==========================================

            $currentRevision = (string) $current['general_revision'];

            if ($currentRevision !== $expectedRevision) {
                throw new DomainException(
                    'ข้อมูลทัวร์นาเมนท์มีการเปลี่ยนแปลง '
                    . 'กรุณาโหลดข้อมูลล่าสุดก่อนแก้ไขอีกครั้ง',
                    409
                );
            }


            // ==================================
            // 2. เตรียมข้อมูลก่อนและหลังแก้ไข
            // ==================================

            $after = [

                'name' => $name,

                'short_name' => $shortName,

                'description' => $description,

                'organizer_name' => $organizerName,

                'location_text' => $locationText,

                'starts_on' => $startsOn,

                'ends_on' => $endsOn,

            ];

            $before = [];

            foreach ($after as $field => $value) {

                $before[$field] =
                    $current[$field] === null
                    ? null
                    : (string) $current[$field];
            }


            // ==================================
            // 3. ตรวจสอบว่าข้อมูลเปลี่ยนหรือไม่
            // ==================================

            if ($before === $after) {

                if (!$withinTransaction) {
                    $this->pdo->commit();
                }

                // false หมายถึงไม่มีข้อมูลเปลี่ยน
                return false;
            }


            // ==================================
            // 4. บันทึกข้อมูลทัวร์นาเมนท์
            // ==================================

            $statement = $this->pdo->prepare(

                "UPDATE tournaments

                 SET
                    name = :name,
                    short_name = :short_name,
                    description = :description,
                    organizer_name = :organizer_name,
                    location_text = :location_text,
                    starts_on = :starts_on,
                    ends_on = :ends_on,
                    general_revision = general_revision + 1,
                    updated_at = CURRENT_TIMESTAMP

                 WHERE tournament_id = :tournament_id
                   AND general_revision = CAST(:expected_revision AS UNSIGNED)
                   AND status = 'DRAFT'"

            );

            $statement->execute(

                $after + [
                    'tournament_id' => $tournamentId,
                    'expected_revision' => $expectedRevision,
                ]

            );

            if ($statement->rowCount() !== 1) {

                throw new RuntimeException(
                    'Unable to update tournament.'
                );
            }


            // ==================================
            // 5. บันทึก Audit Log
            // ==================================

            $this->writeAuditLog(
                (string) $current['tournament_id'],
                $userId,
                $before,
                $after
            );


            // ==================================
            // 6. ยืนยัน Transaction
            // ==================================

            if (!$withinTransaction) {
                $this->pdo->commit();
            }

            // true หมายถึงบันทึกการแก้ไขสำเร็จ
            return true;
        } catch (Throwable $exception) {

            if (!$withinTransaction && $this->pdo->inTransaction()) {

                $this->pdo->rollBack();
            }

            throw $exception;
        }
    }


    public function deleteTournament(
        string $tournamentId,
        string $userId,
        string $generalRevision,
        string $statusRevision
    ): void {
        $this->pdo->beginTransaction();

        try {
            $current = $this->findEditableForUpdate($tournamentId, $userId);
            if ($current === null || $current['role_code'] !== 'OPERATION_ADMIN') {
                throw new DomainException('คุณไม่มีสิทธิ์ลบทัวร์นาเมนท์นี้', 403);
            }

            if ((string) $current['general_revision'] !== $generalRevision
                || (string) $current['status_revision'] !== $statusRevision) {
                throw new DomainException('ข้อมูลทัวร์นาเมนท์เปลี่ยนแปลงแล้ว กรุณาโหลดหน้าใหม่ก่อนลบ', 409);
            }

            $deletedAt = (string) $this->pdo->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn();
            $statement = $this->pdo->prepare(
                "UPDATE tournaments
                 SET deleted_at = :deleted_at,
                     status = 'ARCHIVED',
                     general_revision = general_revision + 1,
                     status_revision = status_revision + 1
                 WHERE tournament_id = :tournament_id AND deleted_at IS NULL"
            );
            $statement->execute(['deleted_at' => $deletedAt, 'tournament_id' => $tournamentId]);
            if ($statement->rowCount() !== 1) {
                throw new RuntimeException('Unable to mark tournament as deleted.');
            }

            $this->writeAuditLog(
                $tournamentId,
                $userId,
                ['name' => $current['name'], 'status' => $current['status'], 'deleted_at' => null],
                ['name' => $current['name'], 'status' => 'ARCHIVED', 'deleted_at' => $deletedAt],
                'tournament.deleted'
            );
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    // ==========================================
    // 7. ตรวจสอบสิทธิ์พร้อมล็อกข้อมูล
    // ==========================================

    private function findEditableForUpdate(
        string $tournamentId,
        string $userId
    ): ?array {

        $statement = $this->pdo->prepare(

            "SELECT

                t.tournament_id,
                t.name,
                t.short_name,
                t.description,
                t.organizer_name,
                t.location_text,
                t.starts_on,
                t.ends_on,
                t.status,
                t.general_revision,
                t.status_revision,
                staff.role_code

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
               AND t.deleted_at IS NULL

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

        $tournament = $statement->fetch(
            PDO::FETCH_ASSOC
        );

        return $tournament === false
            ? null
            : $tournament;
    }


    // ==========================================
    // 8. บันทึกประวัติการแก้ไข
    // ==========================================

    private function writeAuditLog(
        string $tournamentId,
        string $userId,
        array $before,
        array $after,
        string $action = 'tournament.general.updated'
    ): void {

        $jsonOptions =
            JSON_THROW_ON_ERROR
            | JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES;

        $beforeJson = json_encode(
            $before,
            $jsonOptions
        );

        $afterJson = json_encode(
            $after,
            $jsonOptions
        );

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

            'action_code' => $action,

            'entity_table' => 'tournaments',

            'entity_key' => $tournamentId,

            'before_json' => $beforeJson,

            'after_json' => $afterJson,

        ]);

        if ($statement->rowCount() !== 1) {

            throw new RuntimeException(
                'Unable to write tournament audit log.'
            );
        }
    }


    // ==========================================
    // 9. ตรวจสอบรูปแบบ ID
    // ==========================================

    private function validId(string $id): bool
    {
        return ctype_digit($id)
            && ltrim($id, '0') !== '';
    }
}
