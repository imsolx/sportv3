<?php

declare(strict_types=1);

use App\Controllers\TournamentPrController;
use App\Core\Database;
use App\Repositories\PermissionRepository;
use App\Repositories\TournamentRepository;
use App\Services\NavigationService;
use App\Services\TournamentPrService;

/**
 * หน้าที่: HTTP Endpoint สำหรับจัดการข่าวสาร
 * Phase 03.4: Read-only
 */

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Content-Type: text/html; charset=UTF-8');


// ==========================================
// 1. HTTP Method
// ==========================================

$method = $_SERVER['REQUEST_METHOD'] ?? '';

if ($method !== 'GET') {

    header('Allow: GET');

    http_response_code(405);

    exit('Method not allowed.');
}


// ==========================================
// 2. Tournament Identifier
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
// 3. Output Buffer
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
    // 4. Bootstrap and Controller
    // ======================================

    $service = require dirname(__DIR__)
        . '/app/bootstrap-tournament-pr.php';

    if (!$service instanceof TournamentPrService) {

        throw new RuntimeException(
            'Invalid Tournament PR Service.'
        );
    }

    $controller = new TournamentPrController(
        $service
    );

    $data = $controller->handle(
        $tournamentId
    );

    $httpStatus = $data['http_status'];

    if (!in_array(
        $httpStatus,
        [200, 401, 403, 404, 405, 409, 422, 500],
        true
    )) {

        throw new RuntimeException(
            'Unexpected HTTP status.'
        );
    }


    // ======================================
    // 5. Authentication Response
    // ======================================

    if ($httpStatus === 401) {

        $clearOutput();

        header('Location: login.php', true, 302);

        exit;
    }

    if ($httpStatus === 405) {

        $clearOutput();

        header('Allow: GET');

        http_response_code(405);

        exit('Method not allowed.');
    }


    // ======================================
    // 6. Dashboard Configuration
    // ======================================

    $dashboardHeader = '';
    $dashboardSidebar = '';

    $data['dashboard_navigation_enabled'] = false;

    $data['active_menu'] = 'news';

    $layout = 'guest.php';


    // ======================================
    // 7. Recheck Authorization
    // ======================================

    if (
        $httpStatus === 200

        && is_array($data['tournament'])
    ) {

        $auth = require BASE_PATH
            . '/app/bootstrap-auth.php';

        $user = $auth->currentUser();

        if ($user === null) {

            $clearOutput();

            header(
                'Location: login.php',
                true,
                302
            );

            exit;
        }

        $userId = (string) $user['user_id'];

        $pdo = Database::connection();

        $permissions =
            new PermissionRepository($pdo);

        $tournaments =
            new TournamentRepository($pdo);

        $current = $tournaments->findOneForUser(
            $tournamentId,
            $userId
        );


        // ตรวจสมาชิกและ Permission ล่าสุด
        // ก่อนแสดงข้อมูลที่มีการป้องกัน

        if (
            $user['scope'] !== 'TOURNAMENT'

            || $current === null

            || $current['role_code']
            !== $data['role_code']

            || $current['status']
            !== $data['tournament']['status']

            || (string) $current['staff_id']
            !== (string) $data['tournament']['staff_id']

            || !$permissions->hasTournamentPermission(
                $userId,
                $tournamentId,
                TournamentPrService::PERMISSION
            )
        ) {

            $clearOutput();

            http_response_code(403);

            exit('สิทธิ์หรือสถานะโครงการเปลี่ยนแปลง '
                . 'กรุณาโหลดหน้าใหม่');
        }


        // ==================================
        // 8. Permission-based Navigation
        // ==================================

        $data['tournament'] = $current;

        $data['dashboard_user'] = [

            'display_name' =>
            (string) $user['display_name'],

            'email' =>
            (string) $user['email'],

        ];

        $config = require BASE_PATH
            . '/config/navigation.php';

        $navigation = new NavigationService(
            $permissions
        );

        $data['dashboard_menus'] =
            $navigation->getTournamentMenus(

                $userId,

                $tournamentId,

                $config[$current['role_code']] ?? []
            );

        $data['dashboard_navigation_enabled'] = true;


        // ==================================
        // 9. Shared Header and Sidebar
        // ==================================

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

        if (
            trim($dashboardHeader) === ''
            || trim($dashboardSidebar) === ''
        ) {

            throw new RuntimeException(
                'Dashboard navigation could not be rendered.'
            );
        }

        // JavaScript สำหรับจัดการการเผยแพร่ข่าว

        $dashboardPageScripts = array_merge(
            $dashboardPageScripts ?? [],
            [
                'assets/js/dialog.js',
                'assets/js/tournament-news.js',
            ]
        );

        $layout = 'dashboard.php';
    }





    // ======================================
    // 9.1 Read PR Flash Message
    // ======================================

    if (
        $httpStatus === 200
        && is_array($data['tournament'])
    ) {

        $notice = $_SESSION['tournament_pr_notice'] ?? null;

        if (
            is_array($notice)

            && ($notice['tournament_id'] ?? null)
            === $tournamentId

            && ($notice['staff_id'] ?? null)
            === (string) $data['tournament']['staff_id']

            && is_string($notice['message'] ?? null)
        ) {

            $data['notice'] = $notice['message'];

            unset($_SESSION['tournament_pr_notice']);
        }
    }


    // ======================================
    // 10. Render News View
    // ======================================

    ob_start();

    require BASE_PATH
        . '/app/Views/tournaments/news.php';

    $content = (string) ob_get_clean();


    // ======================================
    // 11. Render Layout
    // ======================================

    ob_start();

    require BASE_PATH
        . '/app/Views/layouts/' . $layout;

    $html = (string) ob_get_clean();

    $clearOutput();

    http_response_code($httpStatus);

    echo $html;
} catch (Throwable $exception) {

    $clearOutput();

    error_log(

        '[Sport V3 Tournament News] '

            . $exception->getMessage()
    );

    http_response_code(500);

    echo 'ไม่สามารถเปิดหน้าจัดการข่าวสารได้';
}
