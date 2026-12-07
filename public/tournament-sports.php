<?php

declare(strict_types=1);

use App\Controllers\TournamentSportController;
use App\Core\Database;
use App\Repositories\PermissionRepository;
use App\Repositories\TournamentRepository;
use App\Services\NavigationService;
use App\Services\TournamentSportService;

// HTTP Endpoint ของโมดูลจัดการกีฬา

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Content-Type: text/html; charset=UTF-8');

$method = $_SERVER['REQUEST_METHOD'] ?? '';

if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Method not allowed.');
}

$tournamentId = $_GET['tournament_id'] ?? null;

if (
    !is_string($tournamentId)
    || preg_match('/\A[1-9][0-9]{0,19}\z/', $tournamentId) !== 1
    || (
        strlen($tournamentId) === 20
        && strcmp($tournamentId, '18446744073709551615') > 0
    )
) {
    http_response_code(404);
    exit('ไม่พบโครงการที่ต้องการ');
}

$viewPath = dirname(__DIR__)
    . '/app/Views/tournaments/sports.php';

if (!is_file($viewPath) || !is_readable($viewPath)) {
    http_response_code(503);
    exit('หน้าจัดการกีฬายังไม่พร้อมใช้งาน');
}

$bufferLevel = ob_get_level();
ob_start();

$clearOutput = static function () use ($bufferLevel): void {
    while (ob_get_level() > $bufferLevel) {
        ob_end_clean();
    }
};

try {

    $service = require dirname(__DIR__)
        . '/app/bootstrap-tournament-sports.php';

    if (!$service instanceof TournamentSportService) {
        throw new RuntimeException('Invalid Sport Service.');
    }

    $controller = new TournamentSportController($service);

    $data = $controller->handle($tournamentId);
    $code = $data['http_status'];

    if (!in_array(
        $code,
        [200, 303, 401, 403, 404, 405, 409, 413, 422, 500],
        true
    )) {
        throw new RuntimeException('Unexpected HTTP status.');
    }

    if ($code === 401) {
        $clearOutput();
        header(
            'Location: login.php',
            true,
            $method === 'POST' ? 303 : 302
        );
        exit;
    }

    // Post / Redirect / Get
    if ($code === 303) {

        $destination = 'tournament-sports.php?tournament_id='
            . rawurlencode($tournamentId);

        if (
            $method !== 'POST'
            || $data['redirect'] !== $destination
        ) {
            throw new RuntimeException('Invalid redirect.');
        }

        $clearOutput();
        header('Location: ' . $destination, true, 303);
        exit;
    }

    $data['active_menu'] = 'sports';
    $data['dashboard_navigation_enabled'] = false;

    $dashboardHeader = '';
    $dashboardSidebar = '';

    // เชื่อม Dashboard Navigation เดิม
    if (
        is_array($data['tournament'])
        && in_array($code, [200, 409, 422], true)
    ) {

        $auth = require BASE_PATH . '/app/bootstrap-auth.php';
        $user = $auth->currentUser();

        if ($user === null) {
            $clearOutput();
            header(
                'Location: login.php',
                true,
                $method === 'POST' ? 303 : 302
            );
            exit;
        }

        $userId = (string) $user['user_id'];
        $pdo = Database::connection();

        $permissions = new PermissionRepository($pdo);
        $tournaments = new TournamentRepository($pdo);

        $current = $tournaments->findOneForUser(
            $tournamentId,
            $userId
        );

        if (
            $current === null
            || $current['role_code'] !== $data['role_code']
            || $current['status'] !== $data['tournament']['status']
            || !$permissions->hasTournamentPermission(
                $userId,
                $tournamentId,
                'tournament.sports.manage'
            )
        ) {
            $clearOutput();
            http_response_code(403);
            exit('สิทธิ์หรือสถานะโครงการเปลี่ยนแปลง กรุณาโหลดหน้าใหม่');
        }

        $data['dashboard_user'] = [
            'display_name' => $user['display_name'],
            'email' => $user['email'],
        ];

        $config = require BASE_PATH . '/config/navigation.php';

        $navigation = new NavigationService($permissions);

        $data['dashboard_menus'] = $navigation->getTournamentMenus(
            $userId,
            $tournamentId,
            $config[$current['role_code']] ?? []
        );

        $data['dashboard_navigation_enabled'] = true;

        $originalError = $data['error'];
        $data['error'] = '';

        ob_start();
        require BASE_PATH
            . '/app/Views/components/dashboard-header.php';
        $dashboardHeader = (string) ob_get_clean();

        ob_start();
        require BASE_PATH
            . '/app/Views/components/dashboard-sidebar.php';
        $dashboardSidebar = (string) ob_get_clean();

        $data['error'] = $originalError;
    }

    ob_start();
    require $viewPath;
    $content = (string) ob_get_clean();

    $clearOutput();

    ob_start();
    require BASE_PATH . '/app/Views/layouts/dashboard.php';
    $html = (string) ob_get_clean();

    http_response_code($code);
    echo $html;
} catch (Throwable $exception) {

    $clearOutput();

    error_log(
        '[Tournament Sport Endpoint] '
            . get_class($exception)
            . ' Code: ' . $exception->getCode()
    );

    http_response_code(500);
    echo 'ไม่สามารถเปิดหน้าจัดการกีฬาได้';
}
