<?php

// หน้าที่: ตรวจสิทธิ์ก่อนเข้าพื้นที่ระบบหรือโครงการ
// การทำงาน: ตรวจผู้ใช้ปัจจุบันและสิทธิ์ที่ร้องขอ ก่อนอนุญาตให้ดำเนินการ

declare(strict_types=1);

namespace App\Middleware;

use App\Repositories\PermissionRepository;
use App\Services\AuthService;

final class PermissionMiddleware
{
    public function __construct(
        private AuthService $auth,
        private PermissionRepository $permissions,
        private string $loginUrl = '/sport_v3/public/login.php'
    ) {}

    /**
     * ตรวจสิทธิ์ก่อนเข้าพื้นที่ระดับระบบ
     */
    public function requireSystemPermission(
        string $permissionCode
    ): array {
        $user = $this->requireSystemWorkspace();

        if (!in_array($permissionCode, $user['system_permissions'], true)) {
            $this->forbidden();
        }

        return $user;
    }

    public function requireSystemWorkspace(): array
    {
        $user = $this->authenticatedUser();
        $codes = $this->permissions->getSystemPermissionCodes((string) $user['user_id']);
        if ($codes === []) {
            $this->forbidden();
        }

        $user['system_permissions'] = $codes;
        return $user;
    }

    /**
     * ตรวจสิทธิ์ก่อนเข้าพื้นที่ของโครงการที่ระบุ
     */
    public function requireTournamentPermission(
        string $tournamentId,
        string $permissionCode
    ): array {
        $user = $this->authenticatedUser();

        $allowed = $this->permissions->hasTournamentPermission(
            (string) $user['user_id'],
            $tournamentId,
            $permissionCode
        );

        if (!$allowed) {
            $this->forbidden();
        }

        return $user;
    }

    /**
     * ตรวจ Session และรับข้อมูลผู้ใช้จากฐานข้อมูล
     */
    private function authenticatedUser(): array
    {
        header('Cache-Control: no-store');

        $user = $this->auth->currentUser();

        if ($user === null) {
            header('Location: ' . $this->loginUrl, true, 302);
            exit;
        }

        return $user;
    }

    /**
     * หยุดคำขอเมื่อไม่มีสิทธิ์
     */
    private function forbidden(): void
    {
        http_response_code(403);

        header('Content-Type: text/plain; charset=UTF-8');

        exit('คุณไม่มีสิทธิ์เข้าถึงส่วนนี้');
    }
}
