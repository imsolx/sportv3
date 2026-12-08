<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\PermissionRepository;
use App\Repositories\TournamentAssignmentRepository;
use App\Repositories\TournamentRepository;
use DomainException;

/**
 * Staff Assignment Management — Business Logic
 * ตรวจ Session, Permission และ Request ก่อนส่งงานไป Repository
 */
final class TournamentAssignmentService
{
    private const PERMISSIONS = [
        'OPERATION_ADMIN' => 'tournament.staff.manage',
        'SPORT_MANAGER' => 'tournament.staff.assign',
    ];

    private const DUTIES = [
        'MANAGER' => 'ผู้จัดการกีฬา',
        'REFEREE' => 'กรรมการ',
        'SCORER' => 'ผู้บันทึกคะแนน',
    ];

    public function __construct(
        private AuthService $auth,
        private TournamentRepository $tournaments,
        private PermissionRepository $permissions,
        private TournamentAssignmentRepository $assignments
    ) {}

    // 1. อ่านข้อมูลหน้ามอบหมายงาน
    public function get(mixed $tid, mixed $sid = null): array
    {
        $tid = $this->validateId($tid);
        $sid = $sid === null || $sid === ''
            ? null : $this->validateId($sid);

        $context = $this->context($tid);
        $role = $context['tournament']['role_code'];

        $data = $this->assignments->read(
            $tid,
            $context['user_id'],
            $sid
        );

        if ($data['role_code'] !== $role) {
            throw new DomainException(
                'บทบาทเปลี่ยนแปลง กรุณาโหลดหน้าใหม่',
                409
            );
        }

        $preview = $this->isPreview();
        $allowed = $this->allowedDuties($role);

        // UI flags เท่านั้น: Repository ตรวจสิทธิ์ซ้ำเมื่อเขียน
        $data['can_edit'] = $data['can_edit']
            && $context['tournament']['status'] === 'DRAFT'
            && !$preview;

        $data['can_manage_managers'] = $data['can_edit']
            && $data['can_manage_managers'];

        foreach ($data['staff'] as $index => $staff) {
            $options = match ($staff['role_code']) {
                'SPORT_MANAGER' => ['MANAGER'],
                'MATCH_OFFICIAL' => ['REFEREE', 'SCORER'],
                default => [],
            };
            $data['staff'][$index]['allowed_duties'] =
                array_intersect_key($allowed, array_flip($options));
        }

        // ห้ามแสดงปุ่มถอนงานที่มี Dependency
        foreach ($data['assignments'] as $index => $assignment) {
            $data['assignments'][$index]['can_remove'] =
                $data['can_edit']
                && isset($allowed[$assignment['duty']])
                && (int) $assignment['has_match_assignments'] === 0
                && (int) $assignment['has_pending_results'] === 0;
        }

        return $data + $context + [
            'title' => 'มอบหมายงาน',
            'active_menu' => 'staff-assignments',
            'duty_labels' => self::DUTIES,
            'allowed_duties' => $allowed,
            'is_role_preview' => $preview,
        ];
    }

    // 2. มอบหมายหรือถอนงานจริง
    public function execute(
        mixed $tid,
        mixed $sid,
        array $input
    ): string {
        // Preview มีไว้สำหรับอ่านข้อมูลเท่านั้น
        if ($this->isPreview()) {
            throw new DomainException(
                'โหมดทดสอบบทบาทไม่อนุญาตให้แก้ไขข้อมูล',
                403
            );
        }

        $tid = $this->validateId($tid);
        $sid = $this->validateId($sid);
        $context = $this->context($tid);
        $uid = $context['user_id'];
        $role = $context['tournament']['role_code'];

        if ($context['tournament']['status'] !== 'DRAFT') {
            throw new DomainException(
                'แก้ไขการมอบหมายได้เฉพาะโครงการฉบับร่าง',
                409
            );
        }

        $action = $input['action'] ?? null;

        if (!in_array($action, ['assign', 'unassign'], true)) {
            throw new DomainException('คำสั่งไม่ถูกต้อง', 422);
        }

        $staffId = $this->validateId($input['staff_id'] ?? null);
        $duty = $input['duty'] ?? null;

        if (!is_string($duty) || !isset(self::DUTIES[$duty])) {
            throw new DomainException('หน้าที่ไม่ถูกต้อง', 422);
        }

        if (!isset($this->allowedDuties($role)[$duty])) {
            throw new DomainException('ไม่มีสิทธิ์จัดการหน้าที่นี้', 403);
        }

        // Repository ตรวจสถานะกีฬา ขอบเขต และ Dependency ซ้ำ
        if ($action === 'assign') {
            $this->assignments->assign(
                $tid,
                $uid,
                $sid,
                $staffId,
                $duty
            );

            return 'มอบหมายงานสำเร็จ';
        }

        $this->assignments->unassign(
            $tid,
            $uid,
            $sid,
            $staffId,
            $duty
        );

        return 'ถอนการมอบหมายงานสำเร็จ';
    }

    // 3. ตรวจ Session, Role และ Permission
    private function context(string $tid): array
    {
        $user = $this->auth->currentUser();

        if ($user === null) {
            throw new DomainException('กรุณาเข้าสู่ระบบ', 401);
        }

        if (($user['scope'] ?? '') !== 'TOURNAMENT') {
            throw new DomainException(
                'ไม่มีสิทธิ์เข้าถึงพื้นที่โครงการ',
                403
            );
        }

        $uid = (string) ($user['user_id'] ?? '');

        if (!$this->validId($uid)) {
            throw new DomainException(
                'กรุณาเข้าสู่ระบบใหม่',
                401
            );
        }

        $tournament = $this->tournaments->findOneForUser(
            $tid,
            $uid
        );

        if ($tournament === null) {
            throw new DomainException('ไม่พบโครงการ', 404);
        }

        $permission =
            self::PERMISSIONS[$tournament['role_code']] ?? null;

        if ($permission === null || !$this->permissions
            ->hasTournamentPermission($uid, $tid, $permission)) {

            throw new DomainException(
                'ไม่มีสิทธิ์จัดการการมอบหมายงาน',
                403
            );
        }

        return [
            'user' => $user,
            'user_id' => $uid,
            'tournament' => $tournament,
        ];
    }

    // 4. จำกัดหน้าที่ตาม Role
    private function allowedDuties(string $role): array
    {
        return match ($role) {
            'OPERATION_ADMIN' => self::DUTIES,

            'SPORT_MANAGER' => array_diff_key(
                self::DUTIES,
                ['MANAGER' => true]
            ),

            default => [],
        };
    }

    // 5. Local Role Preview
    private function isPreview(): bool
    {
        return isset($_SESSION['role_preview']);
    }

    // 6. ตรวจสอบ BIGINT UNSIGNED จาก Request
    private function validateId(mixed $value): string
    {
        if (!is_string($value) || !$this->validId($value)) {
            throw new DomainException(
                'รหัสอ้างอิงไม่ถูกต้อง',
                422
            );
        }

        return $value;
    }

    private function validId(string $id): bool
    {
        return preg_match('/\A[1-9][0-9]{0,19}\z/', $id) === 1
            && (
                strlen($id) < 20
                || strcmp($id, '18446744073709551615') <= 0
            );
    }
}
