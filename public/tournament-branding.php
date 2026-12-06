<?php

declare(strict_types=1);

/**
 * หน้าที่: ทางเข้าเว็บสำหรับจัดการภาพลักษณ์ทัวร์นาเมนท์
 *
 * การทำงาน:
 * - รองรับ GET และ POST
 * - โหลด Branding Service และ Controller
 * - กำหนด HTTP Response และ Redirect
 * - แสดง Branding View ผ่าน Layout กลาง
 */

use App\Controllers\TournamentBrandingController;
use App\Core\Database;
use App\Repositories\PermissionRepository;
use App\Services\AuthService;
use App\Services\NavigationService;
use App\Services\TournamentBrandingService;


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
    // 3. โหลด Branding Service
    // ======================================

    $service = require dirname(__DIR__)
        . '/app/bootstrap-tournament-branding.php';

    if (!$service instanceof TournamentBrandingService) {

        throw new RuntimeException(
            'Invalid tournament branding service.'
        );
    }


    // ======================================
    // 4. เรียก Branding Controller
    // ======================================

    $controller = new TournamentBrandingController(
        $service
    );

    $data = $controller->handle(
        $tournamentId
    );

    header('Cache-Control: no-store');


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

    if ($method === 'GET' && $data['http_status'] === 200 && is_array($data['tournament'])) {
        $id = (string) $data['tournament']['tournament_id'];
        header('Location: tournament-management.php?tournament_id=' . rawurlencode($id) . '&edit=1', true, 302);
        exit;
    }


    // ======================================
    // 6. Redirect หลังบันทึกสำเร็จ
    // ======================================

    if ($data['http_status'] === 303) {

        if (
            !is_string($data['redirect'])
            || $data['redirect'] === ''
        ) {

            throw new RuntimeException(
                'Invalid branding redirect.'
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


    // 8. Prepare Layout Context

    $data['notice'] = $data['notice'] ?? '';

    $data['dashboard_navigation_enabled'] = false;

    $dashboardHeader = '';

    $dashboardSidebar = '';


    // ======================================
    // 9. Render Branding View
    // ======================================

    // แยกขอบเขตตัวแปร View
    // ป้องกันตัวแปรชนกับ Endpoint

    $content = (static function (
        array $data
    ): string {

        ob_start();

        try {

            require BASE_PATH
                . '/app/Views/tournaments/branding.php';

            return (string) ob_get_contents();
        } finally {

            ob_end_clean();
        }
    })($data);


    // ======================================
    // 10. Dashboard Navigation
    // ======================================

    if (
        is_array($data['tournament'])
        && in_array(
            $data['http_status'],
            [200, 409, 413, 422],
            true
        )
    ) {
        $auth = require BASE_PATH . '/app/bootstrap-auth.php';
        if (!$auth instanceof AuthService) {
            throw new RuntimeException('Invalid authentication service.');
        }

        $user = $auth->currentUser();
        if ($user === null) {
            header('Location: login.php', true, $method === 'POST' ? 303 : 302);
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

        $brandingError = $data['error'];
        try {
            $data['error'] = '';

            ob_start();
            require BASE_PATH . '/app/Views/components/dashboard-header.php';
            $dashboardHeader = (string) ob_get_clean();

            ob_start();
            require BASE_PATH . '/app/Views/components/dashboard-sidebar.php';
            $dashboardSidebar = (string) ob_get_clean();
        } finally {
            $data['error'] = $brandingError;
        }
    }

    // ======================================
    // 11. Render Dashboard Layout
    // ======================================

    ob_start();

    require BASE_PATH
        . '/app/Views/layouts/dashboard.php';

    $html = (string) ob_get_clean();

    echo $html;
} catch (Throwable $exception) {


    // ======================================
    // 12. Internal Error Handling
    // ======================================

    while (ob_get_level() > $bufferLevel) {

        ob_end_clean();
    }

    error_log(
        '[Sport V3 Branding Endpoint] '
            . $exception->getMessage()
    );

    http_response_code(500);

    header('Cache-Control: no-store');

    header('Content-Type: text/plain; charset=UTF-8');

    exit('เปิดหน้าจัดการภาพลักษณ์ไม่สำเร็จ '
        . 'กรุณาลองใหม่ภายหลัง');
}
