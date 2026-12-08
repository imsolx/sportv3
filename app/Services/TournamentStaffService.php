<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\TournamentRepository;
use App\Repositories\PermissionRepository;
use App\Repositories\TournamentStaffRepository;
use DomainException;

/**
 * หน้าที่: จัดการ Business Logic ของทีมงานภายในโครงการ
 * ตรวจสอบบัญชี สิทธิ์ และข้อมูลก่อนส่งไปยัง Repository
 */

final class TournamentStaffService
{
    private const PERMISSION =
    'tournament.staff.manage';

    private const MANAGEABLE_ROLES = [
        'SPORT_MANAGER',
        'MATCH_OFFICIAL',
        'PUBLIC_RELATION',
    ];

    private const MANAGEABLE_STATUSES = [
        'ACTIVE',
        'SUSPENDED',
        'REMOVED',
    ];

    public function __construct(
        private AuthService $auth,
        private TournamentRepository $tournaments,
        private PermissionRepository $permissions,
        private TournamentStaffRepository $staff,
        private bool $testProvisioningEnabled = false
    ) {}


    // ==========================================
    // 1. อ่านรายการทีมงาน
    // ==========================================

    public function getForCurrentUser(
        string $tournamentId
    ): array {

        $context = $this->getAuthorizedContext(
            $tournamentId
        );

        $tournament = $context['tournament'];

        $members = $this->staff->findAllForTournament(
            (string) $tournament['tournament_id'],
            $context['user_id']
        );

        return [
            'tournament' => $tournament,
            'staff' => $members,
            'can_edit' =>
            $tournament['status'] === 'DRAFT' && !isset($_SESSION['role_preview']),
            'can_create_test_staff' => $this->testProvisioningEnabled,
            'manageable_roles' =>
            self::MANAGEABLE_ROLES,
        ];
    }


    // ==========================================
    // 2. เพิ่มสมาชิก
    // ==========================================


    /**
     * ค้นหาบัญชีสำหรับเพิ่มเป็นทีมงาน
     */
    public function searchForCurrentUser(
        string $tournamentId,
        mixed $keyword
    ): array {

        $context = $this->getEditableContext(
            $tournamentId
        );

        if (
            !is_string($keyword)
            || strlen($keyword) > 1016
            || preg_match('//u', $keyword) !== 1
        ) {
            throw new DomainException(
                'คำค้นไม่ถูกต้อง',
                422
            );
        }

        $keyword = trim($keyword);

        $length = mb_strlen($keyword, 'UTF-8');

        if ($length < 2 || $length > 254) {

            throw new DomainException(
                'กรุณาระบุคำค้น 2–254 ตัวอักษร',
                422
            );
        }

        return $this->staff->searchAvailableUsers(
            (string) $context['tournament']['tournament_id'],
            $context['user_id'],
            $keyword
        );
    }


    public function addForCurrentUser(
        string $tournamentId,
        array $input
    ): string {

        $context = $this->getEditableContext(
            $tournamentId
        );

        $email = $this->validateEmail(
            $input['email'] ?? null
        );

        $roleCode = $this->validateRole(
            $input['role_code'] ?? null
        );

        return $this->staff->addStaff(
            (string) $context['tournament']['tournament_id'],
            $context['user_id'],
            $email,
            $roleCode
        );
    }

    public function createTestStaffForCurrentUser(string $tournamentId, array $input): string
    {
        $context = $this->getEditableContext($tournamentId);
        if (!$this->testProvisioningEnabled) {
            throw new DomainException('เซิร์ฟเวอร์ไม่ได้เปิดการสร้างบัญชีทดสอบ', 403);
        }

        $email = $this->validateEmail($input['email'] ?? null);
        $roleCode = $this->validateRole($input['role_code'] ?? null);
        $name = $input['display_name'] ?? null;
        if (!is_string($name) || strlen($name) > 640 || preg_match('//u', $name) !== 1
            || trim($name) === '' || mb_strlen(trim($name), 'UTF-8') > 160) {
            throw new DomainException('กรุณากรอกชื่อไม่เกิน 160 ตัวอักษร', 422);
        }

        $password = $input['password'] ?? null;
        if (!is_string($password) || strlen($password) > 72 || preg_match('//u', $password) !== 1
            || str_contains($password, "\0") || mb_strlen($password, 'UTF-8') < 15) {
            throw new DomainException('รหัสผ่านต้องมีอย่างน้อย 15 ตัวอักษร และไม่เกิน 72 ไบต์', 422);
        }

        return $this->staff->createTestStaff(
            (string) $context['tournament']['tournament_id'],
            $context['user_id'],
            $email,
            $roleCode,
            trim($name),
            password_hash($password, PASSWORD_DEFAULT)
        );
    }


    // ==========================================
    // 3. เปลี่ยนบทบาทสมาชิก
    // ==========================================

    public function changeRoleForCurrentUser(
        string $tournamentId,
        array $input
    ): bool {

        $context = $this->getEditableContext(
            $tournamentId
        );

        $staffId = $this->validateStaffId(
            $input['staff_id'] ?? null
        );

        $expectedRole = $this->validateRole(
            $input['expected_role'] ?? null
        );

        $newRole = $this->validateRole(
            $input['role_code'] ?? null
        );

        return $this->staff->changeRole(
            (string) $context['tournament']['tournament_id'],
            $context['user_id'],
            $staffId,
            $expectedRole,
            $newRole
        );
    }


    // ==========================================
    // 4. เปลี่ยนสถานะสมาชิก
    // ==========================================

    public function updateStatusForCurrentUser(
        string $tournamentId,
        array $input
    ): bool {

        $context = $this->getEditableContext(
            $tournamentId
        );

        $staffId = $this->validateStaffId(
            $input['staff_id'] ?? null
        );

        // ตรวจสอบสถานะต้นทางและปลายทาง
        $expectedStatus = $this->validateStatus(
            $input['expected_status'] ?? null
        );

        $targetStatus = $this->validateStatus(
            $input['target_status'] ?? null
        );

        return $this->staff->updateStaffStatus(
            (string) $context['tournament']['tournament_id'],
            $context['user_id'],
            $staffId,
            $expectedStatus,
            $targetStatus
        );
    }


    // ==========================================
    // 5. ตรวจสอบบัญชีและสิทธิ์
    // ==========================================

    private function getAuthorizedContext(
        string $tournamentId
    ): array {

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

        $userId = (string) ($user['user_id'] ?? '');

        if (!$this->validId($userId)) {
            throw new DomainException(
                'ข้อมูลบัญชีไม่ถูกต้อง กรุณาเข้าสู่ระบบใหม่',
                401
            );
        }

        if (!$this->validId($tournamentId)) {
            throw new DomainException(
                'ไม่พบโครงการที่ต้องการ',
                404
            );
        }

        $tournament = $this->tournaments
            ->findOneForUser(
                $tournamentId,
                $userId
            );

        if ($tournament === null) {
            throw new DomainException(
                'ไม่พบโครงการที่ต้องการ',
                404
            );
        }

        $allowed = $this->permissions
            ->hasTournamentPermission(
                $userId,
                (string) $tournament['tournament_id'],
                self::PERMISSION
            );

        if (!$allowed) {
            throw new DomainException(
                'คุณไม่มีสิทธิ์จัดการทีมงานของโครงการนี้',
                403
            );
        }

        return [
            'user_id' => $userId,
            'tournament' => $tournament,
        ];
    }


    // ==========================================
    // 6. ตรวจสอบเงื่อนไขการแก้ไข
    // ==========================================

    private function getEditableContext(
        string $tournamentId
    ): array {
        if (isset($_SESSION['role_preview'])) {
            throw new DomainException('โหมดทดสอบบทบาทเปิดให้อ่านข้อมูลเท่านั้น', 403);
        }

        $context = $this->getAuthorizedContext(
            $tournamentId
        );

        if ($context['tournament']['status'] !== 'DRAFT') {
            throw new DomainException(
                'ขณะนี้สามารถจัดการทีมงานได้เฉพาะโครงการฉบับร่าง',
                409
            );
        }

        return $context;
    }


    // ==========================================
    // 7. ตรวจสอบอีเมล
    // ==========================================

    private function validateEmail(
        mixed $value
    ): string {

        if (!is_string($value)) {
            throw new DomainException(
                'กรุณาระบุอีเมลผู้ใช้งาน',
                422
            );
        }

        $email = trim($value);

        if (
            $email === ''
            || strlen($email) > 254
            || !filter_var(
                $email,
                FILTER_VALIDATE_EMAIL
            )
        ) {
            throw new DomainException(
                'รูปแบบอีเมลไม่ถูกต้อง',
                422
            );
        }

        return $email;
    }


    // ==========================================
    // 8. ตรวจสอบบทบาท
    // ==========================================

    private function validateRole(
        mixed $value
    ): string {

        if (
            !is_string($value)
            || !in_array(
                $value,
                self::MANAGEABLE_ROLES,
                true
            )
        ) {
            throw new DomainException(
                'บทบาทที่ระบุไม่ถูกต้องหรือไม่ได้รับอนุญาต',
                422
            );
        }

        return $value;
    }


    // ==========================================
    // 9. ตรวจสอบสถานะ
    // ==========================================

    private function validateStatus(
        mixed $value
    ): string {

        // ตรวจสอบว่าสถานะอยู่ในรายการที่ระบบรองรับ
        if (
            !is_string($value)
            || !in_array(
                $value,
                self::MANAGEABLE_STATUSES,
                true
            )
        ) {
            throw new DomainException(
                'สถานะสมาชิกไม่ถูกต้อง',
                422
            );
        }

        return $value;
    }


    // ==========================================
    // 10. ตรวจสอบ Staff ID
    // ==========================================

    private function validateStaffId(
        mixed $value
    ): string {

        if (
            !is_string($value)
            || !$this->validId($value)
        ) {
            throw new DomainException(
                'รหัสสมาชิกไม่ถูกต้อง',
                422
            );
        }

        return $value;
    }


    // ==========================================
    // 11. ตรวจสอบ BIGINT UNSIGNED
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
