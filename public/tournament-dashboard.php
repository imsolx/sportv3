<?php

declare(strict_types=1);

/**
 * หน้าที่: ทางเข้า Dashboard ของโครงการ
 * การทำงาน:
 * - ตรวจสอบ Authentication และการเข้าถึงโครงการ
 * - ดึง Permission และคัดกรองรายการเมนู
 * - ประกอบ Header, Sidebar, Content และ Layout
 */

use App\Controllers\TournamentDashboardController;
use App\Core\Database;
use App\Repositories\PermissionRepository;
use App\Services\AuthService;
use App\Services\NavigationService;
use App\Services\TournamentService;

header('Cache-Control: no-store');
header('Content-Type: text/html; charset=UTF-8');

// อนุญาตเฉพาะ GET
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {

    header('Allow: GET');

    http_response_code(405);

    exit('Method not allowed');
}

// รับรหัสโครงการจาก URL
$tournamentId = $_GET['tournament_id'] ?? '';

if (!is_string($tournamentId)) {
    $tournamentId = '';
}

$bufferLevel = ob_get_level();

try {

    // ==========================================
    // 1. Tournament Service
    // ==========================================

    $service = require dirname(__DIR__)
        . '/app/bootstrap-tournaments.php';

    if (!$service instanceof TournamentService) {

        throw new RuntimeException(
            'bootstrap-tournaments.php must return TournamentService.'
        );
    }

    // ตรวจสอบสิทธิ์การเข้าถึงโครงการ
    $controller = new TournamentDashboardController(
        $service
    );

    $data = $controller->handle($tournamentId);

    // Session ไม่ถูกต้อง
    if ($data['requires_login']) {

        header('Location: login.php', true, 302);

        exit;
    }


    // ==========================================
    // 2. เตรียมข้อมูลสำหรับ Layout
    // ==========================================

    $data['dashboard_user'] = [];
    $data['dashboard_menus'] = [];
    $data['active_menu'] = 'overview';
    $data['dashboard_navigation_enabled'] = false;

    $dashboardHeader = '';
    $dashboardSidebar = '';

    // ใช้ Guest Layout เมื่อไม่สามารถเข้าถึงโครงการ
    $layout = 'guest.php';


    // ==========================================
    // 3. ตรวจสอบบัญชีผู้ใช้งาน
    // ==========================================

    if (
        $data['error'] === ''
        && is_array($data['tournament'])
    ) {

        $auth = require BASE_PATH
            . '/app/bootstrap-auth.php';

        if (!$auth instanceof AuthService) {

            throw new RuntimeException(
                'bootstrap-auth.php must return AuthService.'
            );
        }

        $user = $auth->currentUser();

        if ($user === null) {

            header('Location: login.php', true, 302);

            exit;
        }

        // ป้องกันบัญชีระดับระบบเข้าพื้นที่โครงการ
        if ($user['scope'] !== 'TOURNAMENT') {

            http_response_code(403);

            $data['title'] = 'เปิดโครงการไม่ได้';
            $data['tournament'] = null;

            $data['error'] =
                'บัญชีนี้ไม่มีสิทธิ์เข้าพื้นที่โครงการ';
        } else {

            // ข้อมูลบัญชีสำหรับ Dashboard Header
            $data['dashboard_user'] = [

                'display_name' => $user['display_name'],
                'email' => $user['email'],

            ];


            // ==================================
            // 4. Navigation Configuration
            // ==================================

            $navigationConfig = require BASE_PATH
                . '/config/navigation.php';

            if (!is_array($navigationConfig)) {

                throw new RuntimeException(
                    'Invalid navigation configuration.'
                );
            }

            // ใช้ Role จากโครงการที่ผ่านการตรวจสอบแล้ว
            $roleCode = (string)
            $data['tournament']['role_code'];

            $menuDefinitions =
                $navigationConfig[$roleCode] ?? [];

            if (!is_array($menuDefinitions)) {

                throw new RuntimeException(
                    'Invalid role navigation configuration.'
                );
            }


            // ==================================
            // 5. Permission-based Navigation
            // ==================================

            $permissionRepository =
                new PermissionRepository(
                    Database::connection()
                );

            $navigationService =
                new NavigationService(
                    $permissionRepository
                );

            // ใช้ User ID และ Tournament ID จาก Backend
            $data['dashboard_menus'] =
                $navigationService->getTournamentMenus(

                    (string) $user['user_id'],

                    (string)
                    $data['tournament']['tournament_id'],

                    $menuDefinitions

                );


            // ==================================
            // 6. Render Dashboard Components
            // ==================================

            // Dashboard Header
            ob_start();

            require BASE_PATH
                . '/app/Views/components/dashboard-header.php';

            $dashboardHeader =
                (string) ob_get_clean();

            // Dashboard Sidebar
            ob_start();

            require BASE_PATH
                . '/app/Views/components/dashboard-sidebar.php';

            $dashboardSidebar =
                (string) ob_get_clean();

            // ตรวจสอบว่า Navigation พร้อมแสดงผล
            if (
                trim($dashboardHeader) === ''
                || trim($dashboardSidebar) === ''
            ) {

                throw new RuntimeException(
                    'Dashboard navigation could not be rendered.'
                );
            }

            $data['dashboard_navigation_enabled'] = true;

            $layout = 'dashboard.php';
        }
    }


    // ==========================================
    // 7. Render Main Content
    // ==========================================

    ob_start();

    require BASE_PATH
        . '/app/Views/tournaments/dashboard.php';

    $content = (string) ob_get_clean();


    // ==========================================
    // 8. Render Layout
    // ==========================================

    ob_start();

    require BASE_PATH
        . '/app/Views/layouts/' . $layout;

    $page = (string) ob_get_clean();

    echo $page;
} catch (Throwable $exception) {

    // ล้าง Output Buffer ที่ยังค้างอยู่
    while (ob_get_level() > $bufferLevel) {

        ob_end_clean();
    }

    // บันทึกข้อผิดพลาดฝั่ง Server
    error_log(
        '[Sport V3 Tournament Dashboard] '
            . $exception->getMessage()
    );

    http_response_code(500);

    header(
        'Content-Type: text/plain; charset=UTF-8'
    );

    exit('เปิดหน้าโครงการไม่สำเร็จ '
        . 'กรุณาตรวจ Apache error.log');
}
