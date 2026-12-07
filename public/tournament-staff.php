<?php

declare(strict_types=1);

use App\Controllers\TournamentStaffController;
use App\Core\Database;
use App\Repositories\PermissionRepository;
use App\Services\AuthService;
use App\Services\NavigationService;
use App\Services\TournamentStaffService;

/**
 * หน้าที่: HTTP Endpoint สำหรับจัดการทีมงาน
 *
 * การทำงาน:
 * - ตรวจสอบ HTTP Method และ Tournament ID
 * - โหลด Staff Service และ Controller
 * - จัดการ HTTP Response และ Redirect
 * - เชื่อม Dashboard Navigation
 * - แสดง Staff View ผ่าน Layout กลาง
 */


// ==========================================
// 1. Response Headers
// ==========================================

$sendHeaders = static function (): void {
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: text/html; charset=UTF-8');
};

$sendHeaders();

$method = $_SERVER['REQUEST_METHOD'] ?? '';


// ==========================================
// 2. ตรวจสอบ HTTP Method
// ==========================================

if (!in_array($method, ['GET', 'POST'], true)) {

    header('Allow: GET, POST');
    http_response_code(405);

    exit('Method not allowed.');
}


// ==========================================
// 3. ตรวจสอบ Tournament ID
// ==========================================

$tournamentId = $_GET['tournament_id'] ?? null;

if (
    !is_string($tournamentId)

    || preg_match(
        '/\A[1-9][0-9]{0,19}\z/',
        $tournamentId
    ) !== 1

    || (
        strlen($tournamentId) === 20

        && strcmp(
            $tournamentId,
            '18446744073709551615'
        ) > 0
    )
) {

    http_response_code(404);

    exit('ไม่พบโครงการที่ต้องการ');
}


// ==========================================
// 4. ตรวจสอบความพร้อมของ View
// ==========================================

$viewPath = dirname(__DIR__)
    . '/app/Views/tournaments/staff.php';

$viewReady =
    is_file($viewPath)
    && is_readable($viewPath);

// ป้องกันการบันทึกข้อมูลก่อน View พร้อม

if ($method === 'POST' && !$viewReady) {

    http_response_code(503);

    exit('หน้าจัดการทีมงานยังไม่พร้อมใช้งาน');
}


// ==========================================
// 5. เตรียม Output Buffer
// ==========================================

$bufferLevel = ob_get_level();

ob_start();

$clearOutput = static function () use (
    $bufferLevel
): void {

    while (ob_get_level() > $bufferLevel) {
        ob_end_clean();
    }
};


try {

    // ======================================
    // 6. โหลด Staff Service
    // ======================================

    $service = require dirname(__DIR__)
        . '/app/bootstrap-tournament-staff.php';

    if (!$service instanceof TournamentStaffService) {

        throw new RuntimeException(
            'Invalid Tournament Staff Service.'
        );
    }


    // ======================================
    // 7. เรียก Controller
    // ======================================

    $controller = new TournamentStaffController(
        $service
    );

    $data = $controller->handle(
        $tournamentId
    );

    $code = $data['http_status'] ?? 500;

    if (!in_array(
        $code,
        [200, 303, 401, 403, 404, 405, 409, 413, 422, 500],
        true
    )) {

        throw new RuntimeException(
            'Unexpected controller status.'
        );
    }


    // ======================================
    // 8. Authentication Redirect
    // ======================================

    if (
        $code === 401
        && ($data['requires_login'] ?? false) === true
    ) {

        $clearOutput();

        $sendHeaders();

        header(
            'Location: login.php',
            true,
            $method === 'POST' ? 303 : 302
        );

        exit;
    }


    // ======================================
    // 9. Post / Redirect / Get
    // ======================================

    if ($code === 303) {

        $destination =
            'tournament-staff.php?tournament_id='
            . rawurlencode($tournamentId);

        if (
            $method !== 'POST'

            || ($data['redirect'] ?? null)
            !== $destination
        ) {

            throw new RuntimeException(
                'Invalid staff redirect.'
            );
        }

        $clearOutput();

        $sendHeaders();

        header(
            'Location: ' . $destination,
            true,
            303
        );

        exit;
    }


    // ======================================
    // 10. เตรียม Dashboard Context
    // ======================================

    $data['active_menu'] = 'staff';

    $data['dashboard_navigation_enabled'] = false;

    $dashboardHeader = '';

    $dashboardSidebar = '';

    $httpStatus = $code;


    // ======================================
    // 11. Dashboard Navigation
    // ======================================

    if (
        is_array($data['tournament'] ?? null)

        && in_array(
            $code,
            [200, 409, 422],
            true
        )
    ) {

        $auth = require BASE_PATH
            . '/app/bootstrap-auth.php';

        if (!$auth instanceof AuthService) {

            throw new RuntimeException(
                'Invalid Authentication Service.'
            );
        }

        $user = $auth->currentUser();

        if ($user === null) {

            $clearOutput();

            $sendHeaders();

            header(
                'Location: login.php',
                true,
                $method === 'POST' ? 303 : 302
            );

            exit;
        }


        // ตรวจสอบ Permission ก่อนแสดงข้อมูล

        $permissionRepository =
            new PermissionRepository(
                Database::connection()
            );

        if (
            !$permissionRepository
                ->hasTournamentPermission(
                    (string) $user['user_id'],
                    $tournamentId,
                    'tournament.staff.manage'
                )
        ) {

            $clearOutput();

            $sendHeaders();

            http_response_code(403);

            exit('คุณไม่มีสิทธิ์จัดการทีมงานของโครงการนี้');
        }


        // ข้อมูลบัญชีสำหรับ Header

        $data['dashboard_user'] = [

            'display_name' => $user['display_name'],

            'email' => $user['email'],

        ];


        // โหลด Navigation เดิมของระบบ

        $navigationConfig = require BASE_PATH
            . '/config/navigation.php';

        $roleCode = (string)
        $data['tournament']['role_code'];

        $navigationService =
            new NavigationService(
                $permissionRepository
            );

        $data['dashboard_menus'] =
            $navigationService->getTournamentMenus(
                (string) $user['user_id'],
                $tournamentId,
                $navigationConfig[$roleCode] ?? []
            );

        $data['dashboard_navigation_enabled'] = true;


        // ==================================
        // 12. Render Dashboard Components
        // ==================================

        $originalError = $data['error'];

        try {

            $data['error'] = '';

            ob_start();

            require BASE_PATH
                . '/app/Views/components/dashboard-header.php';

            $dashboardHeader =
                (string) ob_get_clean();


            ob_start();

            require BASE_PATH
                . '/app/Views/components/dashboard-sidebar.php';

            $dashboardSidebar =
                (string) ob_get_clean();
        } finally {

            $data['error'] = $originalError;
        }
    }


    // ======================================
    // 13. Render Staff View
    // ======================================

    if ($viewReady) {

        $content = (
            static function (
                array $data,
                string $viewPath
            ): string {

                ob_start();

                try {

                    require $viewPath;

                    return (string) ob_get_contents();
                } finally {

                    ob_end_clean();
                }
            }
        )($data, $viewPath);
    } else {

        // หน้าแสดงผลชั่วคราวสำหรับทดสอบ Backend

        if (
            $code === 200
            && is_array($data['tournament'])
        ) {

            $content =
                '<div class="space-y-4">'

                . '<h1 class="text-page-title font-semibold">'
                . 'จัดการทีมงาน'
                . '</h1>'

                . '<section class="rounded-card border border-border bg-surface p-6">'

                . '<p class="font-medium text-success">'
                . 'เชื่อมต่อ Staff Backend สำเร็จ'
                . '</p>'

                . '<p class="mt-2 text-menu text-muted">'
                . 'ระบบอ่านข้อมูลทีมงานได้แล้ว กำลังเตรียมส่วนแสดงผล'
                . '</p>'

                . '</section>'

                . '</div>';
        } else {

            $content =
                '<div class="rounded-card border border-border bg-surface p-6">'

                . '<p class="text-menu text-danger">'

                . e((string) (
                    $data['error']
                    ?? 'ไม่สามารถเปิดหน้านี้ได้'
                ))

                . '</p>'

                . '</div>';
        }
    }


    // ======================================
    // 14. Render Dashboard Layout
    // ======================================

    $clearOutput();

    ob_start();

    require BASE_PATH
        . '/app/Views/layouts/dashboard.php';

    $html = (string) ob_get_clean();


    // ======================================
    // 15. ส่ง HTTP Response
    // ======================================

    $sendHeaders();

    if ($code === 405) {
        header('Allow: GET, POST');
    }

    http_response_code($code);

    echo $html;
} catch (Throwable $exception) {

    // ======================================
    // 16. Internal Error Handling
    // ======================================

    $clearOutput();

    error_log(
        '[Sport V3 Tournament Staff Endpoint] '
            . get_class($exception)
            . ' (Code: '
            . $exception->getCode()
            . ')'
    );

    $sendHeaders();

    http_response_code(500);

    echo 'ไม่สามารถเปิดหน้าจัดการทีมงานได้ '
        . 'กรุณาลองใหม่ภายหลัง';
}
