<?php

declare(strict_types=1);

/**
 * หน้าที่: ทางเข้าเว็บสำหรับจัดการทัวร์นาเมนท์
 *
 * การทำงาน:
 * - รับ GET และ POST Request
 * - โหลด Management Service
 * - เรียก Controller
 * - จัดการ HTTP Status และ Redirect
 * - แสดง Management View ผ่าน Layout กลาง
 */

use App\Controllers\TournamentManagementController;
use App\Core\Database;
use App\Repositories\PermissionRepository;
use App\Services\AuthService;
use App\Services\NavigationService;
use App\Services\TournamentManagementService;


// ==========================================
// 1. Response Headers
// ==========================================

header('Cache-Control: no-store');
header('Content-Type: text/html; charset=UTF-8');
header('X-Content-Type-Options: nosniff');

$method = $_SERVER['REQUEST_METHOD'] ?? '';

if (!in_array($method, ['GET', 'POST'], true)) {

    header('Allow: GET, POST');

    http_response_code(405);

    exit('Method not allowed');
}


// ==========================================
// 2. รับ Tournament ID
// ==========================================

$tournamentId = $_GET['tournament_id'] ?? '';

if (!is_string($tournamentId)) {

    $tournamentId = '';
}

$bufferLevel = ob_get_level();

try {


    // ======================================
    // 3. โหลด Management Service
    // ======================================

    $service = require dirname(__DIR__)
        . '/app/bootstrap-tournament-management.php';

    if (!$service instanceof TournamentManagementService) {

        throw new RuntimeException(
            'Management bootstrap must return '
                . 'TournamentManagementService.'
        );
    }


    // ======================================
    // 4. เรียก Management Controller
    // ======================================

    $controller =
        new TournamentManagementController(
            $service
        );

    $data = $controller->handle(
        $tournamentId
    );


    // ======================================
    // 5. Login Redirect
    // ======================================

    if ($data['requires_login']) {

        header(
            'Location: login.php',
            true,
            $method === 'POST' ? 303 : 302
        );

        exit;
    }


    // ======================================
    // 6. Post / Redirect / Get
    // ======================================

    if ($data['http_status'] === 303) {

        if (
            !is_string($data['redirect'])
            || $data['redirect'] === ''
        ) {

            throw new RuntimeException(
                'Invalid management redirect.'
            );
        }

        header(
            'Location: ' . $data['redirect'],
            true,
            303
        );

        exit;
    }


    // ======================================
    // 7. HTTP Response Status
    // ======================================

    http_response_code(
        $data['http_status']
    );

    if ($data['http_status'] === 405) {

        header('Allow: GET, POST');
    }


    // ======================================
    // 8. Render Management View
    // ======================================

    ob_start();

    require BASE_PATH
        . '/app/Views/tournaments/management.php';

    $content = (string) ob_get_clean();



    // ======================================
    // 9. Dashboard Layout Integration
    // ======================================

    $dashboardHeader = '';
    $dashboardSidebar = '';

    // แสดง Navigation เฉพาะหน้าที่มีข้อมูลโครงการ
    // และผ่านการตรวจสอบสิทธิ์แล้ว
    if (
        is_array($data['tournament'])
        && in_array(
            $data['http_status'],
            [200, 409, 422],
            true
        )
    ) {

        $auth = require BASE_PATH . '/app/bootstrap-auth.php';
        if (!$auth instanceof AuthService) {
            throw new RuntimeException('Invalid authentication service.');
        }

        $user = $auth->currentUser();
        if ($user === null) {
            header('Location: login.php', true, 302);
            exit;
        }

        $data['dashboard_user'] = [
            'display_name' => $user['display_name'],
            'email' => $user['email'],
        ];

        $navigationConfig = require BASE_PATH . '/config/navigation.php';
        $roleCode = (string) $data['tournament']['role_code'];
        $navigationService = new NavigationService(
            new PermissionRepository(Database::connection())
        );
        $data['dashboard_menus'] = $navigationService->getTournamentMenus(
            (string) $user['user_id'],
            (string) $data['tournament']['tournament_id'],
            $navigationConfig[$roleCode] ?? []
        );

        $data['active_menu'] = 'tournament';

        $data['dashboard_navigation_enabled'] = true;

        // คง Navigation ไว้แม้ฟอร์มเกิด Validation Error
        $managementError = $data['error'];

        try {

            $data['error'] = '';

            // Render Dashboard Header
            ob_start();

            require BASE_PATH
                . '/app/Views/components/dashboard-header.php';

            $dashboardHeader = (string) ob_get_clean();

            // Render Dashboard Sidebar
            ob_start();

            require BASE_PATH
                . '/app/Views/components/dashboard-sidebar.php';

            $dashboardSidebar = (string) ob_get_clean();
        } finally {

            $data['error'] = $managementError;
        }
    }

    // Render Dashboard Layout
    ob_start();

    require BASE_PATH
        . '/app/Views/layouts/dashboard.php';

    $html = (string) ob_get_clean();

    echo $html;
} catch (Throwable $exception) {


    // ======================================
    // 10. Internal Error Handling
    // ======================================

    while (ob_get_level() > $bufferLevel) {

        ob_end_clean();
    }

    error_log(
        '[Sport V3 Tournament Management Endpoint] '
            . $exception->getMessage()
    );

    http_response_code(500);

    header('Content-Type: text/plain; charset=UTF-8');

    exit('เปิดหน้าจัดการทัวร์นาเมนท์ไม่สำเร็จ '
        . 'กรุณาลองใหม่ภายหลัง');
}
