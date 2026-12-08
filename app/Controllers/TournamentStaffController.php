<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\TournamentStaffService;
use DomainException;
use Throwable;

/**
 * หน้าที่: ควบคุม HTTP Request สำหรับจัดการทีมงาน
 * ตรวจสอบ CSRF, Action, Response และ Error Handling
 */
final class TournamentStaffController
{
    private const ACTIONS = [
        'add_staff',
        'create_test_staff',
        'change_role',
        'update_status',
    ];

    private const NOTICE_KEY = 'tournament_staff_notice';

    public function __construct(
        private TournamentStaffService $staff
    ) {}


    // ==========================================
    // 1. ควบคุม HTTP Request
    // ==========================================

    public function handle(string $tournamentId): array
    {
        $data = [
            'title' => 'จัดการทีมงาน',
            'tournament' => null,
            'staff' => [],
            'manageable_roles' => [],
            'form' => [],
            'error' => '',
            'notice' => '',
            'can_edit' => false,
            'conflict' => false,
            'reload_required' => false,
            'requires_login' => false,
            'http_status' => 200,
            'redirect' => null,
        ];

        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if (!in_array($method, ['GET', 'POST'], true)) {
            $data['http_status'] = 405;
            $data['error'] = 'ไม่รองรับวิธีการส่งคำขอนี้';
            return $data;
        }

        try {

            // ตรวจสอบสิทธิ์และอ่านข้อมูลโครงการ

            $context = $this->staff
                ->getForCurrentUser($tournamentId);

            $data = $this->applyContext($data, $context);

            $id = (string) $context['tournament']['tournament_id'];


            // GET Request

            if ($method === 'GET') {
                $data['notice'] = $this->consumeNotice($id);
                return $data;
            }


            // ตรวจสอบ POST Request

            if (\post_body_too_large()) {
                throw new DomainException(
                    'ข้อมูลที่ส่งมีขนาดเกินกำหนด',
                    413
                );
            }

            $csrf = $_POST['csrf_token'] ?? null;

            if (!is_string($csrf) || !\csrf_valid($csrf)) {
                throw new DomainException(
                    'คำขอไม่ถูกต้อง กรุณาโหลดหน้าใหม่',
                    403
                );
            }

            if (!$data['can_edit']) {
                throw new DomainException(
                    'ไม่สามารถแก้ไขทีมงานในสถานะโครงการปัจจุบัน',
                    409
                );
            }


            // ตรวจสอบ Action

            $action = $_POST['action'] ?? null;

            if (
                !is_string($action)
                || !in_array($action, self::ACTIONS, true)
            ) {
                throw new DomainException(
                    'คำสั่งดำเนินการไม่ถูกต้อง',
                    422
                );
            }

            $data['form'] = $this->extractForm($_POST);

            $message = $this->executeAction(
                $id,
                $action,
                $_POST
            );


            // Flash Message และ Redirect

            $_SESSION[self::NOTICE_KEY] = [
                'tournament_id' => $id,
                'message' => $message,
            ];

            $data = $this->clearProtectedData($data);

            $data['http_status'] = 303;

            $data['redirect'] =
                'tournament-staff.php?tournament_id='
                . rawurlencode($id);

            return $data;
        } catch (DomainException $exception) {

            return $this->handleDomainError(
                $data,
                $exception,
                $tournamentId,
                $method
            );
        } catch (Throwable $exception) {

            return $this->internalError(
                $data,
                $exception
            );
        }
    }


    // ==========================================
    // 2. ประมวลผล Action
    // ==========================================

    private function executeAction(
        string $tournamentId,
        string $action,
        array $input
    ): string {

        switch ($action) {

            case 'add_staff':

                $this->staff->addForCurrentUser(
                    $tournamentId,
                    $input
                );

                return 'เพิ่มทีมงานสำเร็จ';

            case 'create_test_staff':
                $this->staff->createTestStaffForCurrentUser($tournamentId, $input);

                return 'สร้างบัญชีทดสอบและเพิ่มทีมงานสำเร็จ';

            case 'change_role':

                $changed = $this->staff
                    ->changeRoleForCurrentUser(
                        $tournamentId,
                        $input
                    );

                return $changed
                    ? 'เปลี่ยนบทบาททีมงานสำเร็จ'
                    : 'ไม่มีข้อมูลที่เปลี่ยนแปลง';


            case 'update_status':

                $changed = $this->staff
                    ->updateStatusForCurrentUser(
                        $tournamentId,
                        $input
                    );

                if (!$changed) {
                    return 'ไม่มีข้อมูลที่เปลี่ยนแปลง';
                }

                // แยกข้อความสำหรับการคืนสมาชิกที่ถูกถอน
                if (
                    $input['expected_status'] === 'REMOVED'
                    && $input['target_status'] === 'ACTIVE'
                ) {
                    return 'คืนสมาชิกเข้าสู่โครงการสำเร็จ';
                }

                // แสดงข้อความตามสถานะปลายทาง
                return match ($input['target_status']) {

                    'ACTIVE' => 'เปิดใช้งานสมาชิกสำเร็จ',

                    'SUSPENDED' => 'ระงับสิทธิ์สมาชิกสำเร็จ',

                    'REMOVED' => 'ถอนสมาชิกออกจากโครงการสำเร็จ',

                    default => 'อัปเดตสถานะสมาชิกสำเร็จ',
                };


            default:

                throw new DomainException(
                    'คำสั่งดำเนินการไม่ถูกต้อง',
                    422
                );
        }
    }


    // ==========================================
    // 3. เตรียมข้อมูลสำหรับ View
    // ==========================================

    private function applyContext(
        array $data,
        array $context
    ): array {

        $data['tournament'] = $context['tournament'];

        $data['staff'] = $context['staff'];

        $data['manageable_roles'] =
            $context['manageable_roles'];

        $data['can_edit'] =
            $context['can_edit'] === true;

        $data['can_create_test_staff'] = $context['can_create_test_staff'] === true;

        return $data;
    }


    // ==========================================
    // 4. เตรียมข้อมูลฟอร์ม
    // ==========================================

    private function extractForm(array $input): array
    {
        $action = $input['action'] ?? null;

        if (
            !is_string($action)
            || !in_array($action, self::ACTIONS, true)
        ) {
            return [];
        }

        if (!in_array($action, ['add_staff', 'create_test_staff'], true)) {
            return ['action' => $action];
        }

        $email = $input['email'] ?? '';
        $role = $input['role_code'] ?? '';
        $name = $input['display_name'] ?? '';

        return [
            'action' => $action,

            'display_name' => is_string($name) && strlen($name) <= 640 && preg_match('//u', $name) === 1
                ? $name : '',

            'email' =>
            is_string($email)
                && strlen($email) <= 254
                && preg_match('//u', $email) === 1
                ? $email
                : '',

            'role_code' =>
            is_string($role)
                && strlen($role) <= 40
                && preg_match('//u', $role) === 1
                ? $role
                : '',
        ];
    }


    // ==========================================
    // 5. จัดการ Domain Error
    // ==========================================

    private function handleDomainError(
        array $data,
        DomainException $exception,
        string $tournamentId,
        string $method
    ): array {

        $code = $exception->getCode();

        if (!in_array(
            $code,
            [401, 403, 404, 409, 413, 422],
            true
        )) {
            return $this->internalError($data, $exception);
        }

        $data['http_status'] = $code;

        $data['error'] = $exception->getMessage();

        $data['requires_login'] = $code === 401;

        if (in_array($code, [401, 403, 404, 413], true)) {
            return $this->clearProtectedData($data);
        }

        if (
            $method !== 'POST'
            || $data['tournament'] === null
        ) {
            return $this->internalError($data, $exception);
        }


        // ตรวจสอบสิทธิ์ซ้ำก่อนแสดงข้อมูล

        try {

            $context = $this->staff
                ->getForCurrentUser($tournamentId);

            $data = $this->applyContext($data, $context);
        } catch (DomainException $accessError) {

            $accessCode = $accessError->getCode();

            if (!in_array($accessCode, [401, 403, 404], true)) {
                return $this->internalError(
                    $data,
                    $accessError
                );
            }

            $data['http_status'] = $accessCode;
            $data['error'] = $accessError->getMessage();
            $data['requires_login'] = $accessCode === 401;

            return $this->clearProtectedData($data);
        } catch (Throwable $accessError) {

            return $this->internalError($data, $accessError);
        }


        // Conflict Protection

        if ($code === 409) {

            $data['conflict'] = true;
            $data['reload_required'] = true;
            $data['can_edit'] = false;
            $data['form'] = [];

            return $data;
        }


        // อนุญาตให้แก้ไขฟอร์มเพิ่มสมาชิกซ้ำ

        $retryAdd =
            in_array($data['form']['action'] ?? '', ['add_staff', 'create_test_staff'], true)
            && $data['can_edit'];

        if (!$retryAdd) {
            $data['can_edit'] = false;
            $data['reload_required'] = true;
            $data['form'] = [];
        }

        return $data;
    }


    // ==========================================
    // 6. อ่าน Flash Message
    // ==========================================

    private function consumeNotice(
        string $tournamentId
    ): string {

        $notice = $_SESSION[self::NOTICE_KEY] ?? null;

        if (
            !is_array($notice)
            || ($notice['tournament_id'] ?? '') !== $tournamentId
        ) {
            return '';
        }

        unset($_SESSION[self::NOTICE_KEY]);

        return is_string($notice['message'] ?? null)
            ? $notice['message']
            : '';
    }


    // ==========================================
    // 7. ล้างข้อมูลที่ได้รับการป้องกัน
    // ==========================================

    private function clearProtectedData(
        array $data
    ): array {

        $data['tournament'] = null;
        $data['staff'] = [];
        $data['manageable_roles'] = [];
        $data['form'] = [];
        $data['notice'] = '';
        $data['can_edit'] = false;
        $data['conflict'] = false;
        $data['reload_required'] = false;
        $data['redirect'] = null;

        return $data;
    }


    // ==========================================
    // 8. จัดการข้อผิดพลาดภายในระบบ
    // ==========================================

    private function internalError(
        array $data,
        Throwable $exception
    ): array {

        error_log(
            '[Sport V3 Tournament Staff] '
                . get_class($exception)
                . ' (Code: '
                . $exception->getCode()
                . ')'
        );

        $data['http_status'] = 500;

        $data['error'] =
            'เกิดข้อผิดพลาดในการจัดการทีมงาน กรุณาลองใหม่ภายหลัง';

        $data['requires_login'] = false;

        return $this->clearProtectedData($data);
    }
}
