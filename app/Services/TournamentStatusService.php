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
    ) {
    }

    // 1. อ่านข้อมูลโครงการที่ผู้ใช้มีสิทธิ์จัดการ
    public function getForCurrentUser(string $tournamentId): array
    {
        return $this->management->getForCurrentUser($tournamentId);
    }

    // 2. ตรวจสอบคำสั่งก่อนส่งไปยัง Repository
    public function updateStatusForCurrentUser(
        string $tournamentId,
        array $input
    ): bool {
        $user = $this->auth->currentUser();

        if ($user === null) {
            throw new DomainException('กรุณาเข้าสู่ระบบ', 401);
        }

        $tournament = $this->getForCurrentUser($tournamentId);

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
