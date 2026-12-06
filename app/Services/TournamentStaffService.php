<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\PermissionRepository;
use App\Repositories\TournamentRepository;
use App\Repositories\TournamentStaffRepository;
use DomainException;
use PDOException;

final class TournamentStaffService
{
    public const PERMISSION = 'tournament.staff.manage';

    private const ASSIGNABLE = ['SPORT_MANAGER', 'MATCH_OFFICIAL', 'PUBLIC_RELATION'];

    public function __construct(
        private AuthService $auth,
        private TournamentRepository $tournaments,
        private PermissionRepository $permissions,
        private TournamentStaffRepository $staff
    ) {}

    public function authorize(string $id): array
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            throw new DomainException('กรุณาเข้าสู่ระบบ', 401);
        }

        $actor = (string) $user['user_id'];
        $tournament = $this->tournaments->findOneForUser($id, $actor);
        if ($tournament === null || !$this->permissions->hasTournamentPermission($actor, $id, self::PERMISSION)) {
            throw new DomainException('คุณไม่มีสิทธิ์เข้าถึงทีมงานของทัวร์นาเมนท์นี้', 403);
        }

        return ['user' => $user, 'tournament' => $tournament];
    }

    public function listing(string $id, string $search, string $role): array
    {
        $roles = $this->staff->roles();
        $role = isset($roles[$role]) ? $role : '';

        return [
            'roles' => $roles,
            'assignable_roles' => array_intersect_key($roles, array_flip(self::ASSIGNABLE)),
            'search' => $search,
            'role_filter' => $role,
            'members' => $this->staff->list($id, $search, $role),
            'counts' => $this->staff->counts($id),
        ];
    }

    public function mutate(string $id, string $action, array $input): string
    {
        $context = $this->authorize($id);
        $actor = (string) $context['user']['user_id'];

        $this->staff->transaction(function () use ($id, $actor, $action, $input): void {
            $status = $this->staff->lockTournamentStatus($id);
            if ($status === null || !$this->staff->lockAuthorization($id, $actor, self::PERMISSION)) {
                throw new DomainException('คุณไม่มีสิทธิ์จัดการทีมงานของทัวร์นาเมนท์นี้', 403);
            }
            if ($status !== 'DRAFT') {
                throw new DomainException('แก้ไขทีมงานได้เฉพาะทัวร์นาเมนท์ฉบับร่าง', 409);
            }

            if ($action === 'add') {
                $this->add($id, $actor, $input);
                return;
            }

            $this->change($id, $actor, $action, $input);
        });

        return match ($action) {
            'add' => 'เพิ่มทีมงานแล้ว',
            'role' => 'เปลี่ยนบทบาทแล้ว',
            'suspend' => 'ระงับสมาชิกแล้ว',
            'enable' => 'เปิดใช้งานสมาชิกแล้ว',
        };
    }

    private function add(string $id, string $actor, array $input): void
    {
        $role = $this->role($input);
        $email = is_string($input['email'] ?? null) ? trim($input['email']) : '';
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new DomainException('กรุณากรอกอีเมลให้ถูกต้อง', 422);
        }

        $userId = $this->staff->lockEligibleAccount($email);
        if ($userId === null) {
            throw new DomainException('ไม่พบบัญชีที่พร้อมเพิ่มเป็นทีมงานด้วยอีเมลนี้', 422);
        }
        if ($this->staff->isMember($id, $userId)) {
            throw new DomainException('บัญชีนี้มีรายการสมาชิกในทัวร์นาเมนท์แล้ว', 409);
        }

        try {
            $staffId = $this->staff->add($id, $userId, $role);
        } catch (PDOException $error) {
            if ((int) ($error->errorInfo[1] ?? 0) !== 1062) {
                throw $error;
            }
            throw new DomainException('บัญชีนี้มีรายการสมาชิกในทัวร์นาเมนท์แล้ว', 409, $error);
        }

        $this->staff->audit($id, $actor, $staffId, 'tournament.staff.added', null, [
            'role_code' => $role,
            'status' => 'ACTIVE',
        ]);
    }

    private function change(string $id, string $actor, string $action, array $input): void
    {
        $staffId = $input['staff_id'] ?? null;
        if (!self::validId($staffId)) {
            throw new DomainException('รหัสสมาชิกไม่ถูกต้อง', 422);
        }
        if (!in_array($action, ['role', 'suspend', 'enable'], true)) {
            throw new DomainException('รายการดำเนินการไม่ถูกต้อง', 422);
        }

        $member = $this->staff->lockMember($id, $staffId);
        if ($member === null) {
            throw new DomainException('ไม่พบสมาชิกในทัวร์นาเมนท์นี้', 404);
        }
        $role = $member['role_code'];
        $status = $member['status'];
        if (!in_array($role, self::ASSIGNABLE, true) || !in_array($status, ['ACTIVE', 'SUSPENDED'], true)) {
            throw new DomainException('สมาชิกนี้ไม่สามารถเปลี่ยนบทบาทหรือสถานะได้', 403);
        }

        $previous = ['role_code' => $role, 'status' => $status];
        $event = match ($action) {
            'role' => 'tournament.staff.role_changed',
            'suspend' => 'tournament.staff.suspended',
            'enable' => 'tournament.staff.enabled',
        };

        if ($action === 'role') {
            $role = $this->role($input);
        } elseif ($action === 'suspend') {
            $status = 'SUSPENDED';
        } else {
            if ($member['account_status'] !== 'ACTIVE') {
                throw new DomainException('เปิดใช้งานสมาชิกได้เมื่อบัญชีพร้อมใช้งาน', 409);
            }
            $status = 'ACTIVE';
        }

        $next = ['role_code' => $role, 'status' => $status];
        if ($next === $previous) {
            throw new DomainException('บทบาทหรือสถานะนี้ถูกบันทึกไว้แล้ว', 409);
        }
        if ($action !== 'enable' && $this->staff->hasPendingWork($id, $staffId)) {
            throw new DomainException('สมาชิกมีงานที่ได้รับมอบหมายหรือยังไม่เสร็จ กรุณาจัดการงานนั้นก่อน', 409);
        }

        $this->staff->update($id, $staffId, $role, $status);
        $this->staff->audit($id, $actor, $staffId, $event, $previous, $next);
    }

    private function role(array $input): string
    {
        $role = $input['role'] ?? null;
        if (!in_array($role, self::ASSIGNABLE, true) || !isset($this->staff->roles()[$role])) {
            throw new DomainException('บทบาทนี้ไม่สามารถมอบหมายได้', 422);
        }

        return $role;
    }

    public static function validId(mixed $id): bool
    {
        return is_string($id)
            && preg_match('/\A[1-9][0-9]{0,19}\z/', $id) === 1
            && (strlen($id) < 20 || strcmp($id, '18446744073709551615') <= 0);
    }
}
