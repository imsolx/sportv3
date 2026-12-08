<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\TournamentStatusRepository;
use DomainException;

/**
 * หน้าที่: ตรวจสอบบัญชี สิทธิ์ และคำสั่งเปลี่ยนสถานะทัวร์นาเมนท์
 * Repository เป็นผู้ตรวจ FSM, Readiness, Revision และสิทธิ์ซ้ำใน Transaction
 */
final class TournamentStatusService
{
    public function __construct(
        private AuthService $auth,
        private TournamentManagementService $management,
        private TournamentStatusRepository $statuses,
        private TournamentStatusPolicy $policy
    ) {}


    // 1. อ่านข้อมูลโครงการที่ผู้ใช้มีสิทธิ์จัดการ
    public function getForCurrentUser(string $tournamentId): array
    {
        return $this->management->getForCurrentUser($tournamentId);
    }


    // ==========================================
    // Read Lifecycle Readiness
    // ==========================================

    public function inspectReadinessForCurrentUser(
        string $tournamentId,
        mixed $expectedRevision,
        mixed $targetStatus
    ): array {

        // 1. ตรวจสอบบัญชีผู้ใช้งานปัจจุบัน

        $user = $this->auth->currentUser();

        if ($user === null) {

            throw new DomainException(
                'กรุณาเข้าสู่ระบบ',
                401
            );
        }

        if (($user['scope'] ?? '') !== 'TOURNAMENT') {

            throw new DomainException(
                'บัญชีนี้ไม่มีสิทธิ์เข้าถึงพื้นที่จัดการโครงการ',
                403
            );
        }

        // 2. จำกัดขอบเขตของ Local Role Preview

        if (
            $this->isReadOnlyPreview()
            && (string) ($user['tournament_id'] ?? '')
            !== $tournamentId
        ) {

            throw new DomainException(
                'ไม่มีสิทธิ์เข้าถึงโครงการนี้ในโหมดทดสอบบทบาท',
                403
            );
        }

        // 3. ตรวจสอบสิทธิ์จัดการทัวร์นาเมนท์
        // ใช้ Management Service เดิม

        $tournament = $this->getForCurrentUser(
            $tournamentId
        );

        // 4. ตรวจสอบ Status Revision

        $revision = $this->validateRevision(
            $expectedRevision
        );

        if (
            (string) $tournament['status_revision']
            !== $revision
        ) {

            throw new DomainException(
                'สถานะทัวร์นาเมนท์มีการเปลี่ยนแปลง '
                    . 'กรุณาโหลดข้อมูลล่าสุด',
                409
            );
        }

        // 5. ตรวจสอบสถานะที่รองรับ Readiness

        if (
            !is_string($targetStatus)

            || !in_array(
                $targetStatus,
                ['PUBLISHED', 'ONGOING'],
                true
            )
        ) {

            throw new DomainException(
                'สถานะนี้ยังไม่รองรับการตรวจสอบความพร้อม',
                422
            );
        }

        // 6. ตรวจสอบ State Transition Policy

        $this->policy->assertTransition(
            (string) $tournament['status'],
            $targetStatus
        );

        // 7. ตรวจสอบข้อมูลจริงผ่าน Repository
        // Repository จะตรวจ Permission และ Revision ซ้ำ

        $readiness = $this->statuses->inspectReadiness(

            (string) $tournament['tournament_id'],

            (string) $user['user_id'],

            $revision,

            $targetStatus
        );

        // 8. เตรียมข้อมูลสำหรับ Controller และ View

        $readiness['tournament_id'] =
            (string) $tournament['tournament_id'];

        $readiness['status_revision'] = $revision;

        $readiness['current_status'] =
            (string) $tournament['status'];

        $readiness['is_role_preview'] =
            $this->isReadOnlyPreview();

        $readiness['can_transition'] =
            $readiness['ready'] === true

            && !$readiness['is_role_preview'];

        return $readiness;
    }


    // ==========================================
    // Local Role Preview Protection
    // ==========================================

    public function isReadOnlyPreview(): bool
    {
        return isset($_SESSION['role_preview']);
    }


    // 2. ตรวจสอบคำสั่งก่อนส่งไปยัง Repository

    public function updateStatusForCurrentUser(
        string $tournamentId,
        array $input
    ): bool {

        $user = $this->auth->currentUser();

        if ($user === null) {

            throw new DomainException(
                'กรุณาเข้าสู่ระบบ',
                401
            );
        }

        // ป้องกันการเปลี่ยนสถานะผ่าน Role Preview

        if ($this->isReadOnlyPreview()) {

            throw new DomainException(
                'โหมดทดสอบบทบาทอนุญาตให้อ่านข้อมูลเท่านั้น',
                403
            );
        }

        $tournament = $this->getForCurrentUser(
            $tournamentId
        );


        $revision = $this->validateRevision(
            $input['status_revision'] ?? null
        );

        $target = $input['target_status'] ?? null;

        if (!is_string($target) || !$this->policy->isKnownStatus($target)) {
            throw new DomainException('สถานะทัวร์นาเมนท์ไม่ถูกต้อง', 422);
        }

        $reason = $input['reason'] ?? null;

        if ($reason !== null && !is_string($reason)) {
            throw new DomainException('เหตุผลมีรูปแบบไม่ถูกต้อง', 422);
        }

        // ไม่ใช้ user_id หรือสถานะปัจจุบันจาก POST
        // ไม่จำกัดเฉพาะ DRAFT เพราะต้องรองรับการเก็บประวัติด้วย
        return $this->statuses->updateStatus(
            (string) $tournament['tournament_id'],
            (string) $user['user_id'],
            $revision,
            $target,
            $reason
        );
    }

    // 3. ตรวจสอบ Revision โดยไม่แปลง BIGINT เป็น int
    private function validateRevision(mixed $value): string
    {
        if (
            !is_string($value)
            || preg_match('/\A[1-9][0-9]{0,19}\z/', $value) !== 1
            || (strlen($value) === 20
                && strcmp($value, '18446744073709551615') > 0)
        ) {
            throw new DomainException('หมายเลขเวอร์ชันสถานะไม่ถูกต้อง', 422);
        }

        return $value;
    }
}
