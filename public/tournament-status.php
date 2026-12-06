<?php

declare(strict_types=1);

use App\Controllers\TournamentStatusController;
use App\Services\TournamentStatusPolicy;
use App\Core\Database;
use App\Repositories\PermissionRepository;
use App\Services\AuthService;
use App\Services\NavigationService;

/** Tournament status HTTP endpoint with Dashboard navigation. */

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

$sendHeaders = static function (): void {
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: text/html; charset=UTF-8');
};

$sendHeaders();

if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Method not allowed.');
}

$id = $_GET['tournament_id'] ?? null;

if (!is_string($id) || preg_match('/\A[1-9][0-9]{0,19}\z/', $id) !== 1
    || (strlen($id) === 20 && strcmp($id, '18446744073709551615') > 0)) {
    http_response_code(404);
    exit('Tournament not found.');
}

$bufferLevel = ob_get_level();
ob_start();

try {
    $service = require dirname(__DIR__) . '/app/bootstrap-tournament-status.php';

    $controller = new TournamentStatusController(
        $service,
        new TournamentStatusPolicy()
    );

    $data = $controller->handle($id);

    $code = $data['http_status'] ?? 500;

    if (!in_array($code, [200, 303, 401, 403, 404, 405, 409, 422, 500], true)) {
        throw new RuntimeException('Unexpected controller status.');
    }

    while (ob_get_level() > $bufferLevel) {
        ob_end_clean();
    }

    $sendHeaders();

    // Authentication redirect

    if ($code === 401 && !empty($data['requires_login'])) {
        header('Location: login.php', true, $method === 'POST' ? 303 : 302);
        exit;
    }

    // Successful status update: Post/Redirect/Get

    if ($code === 303) {
        $destination = 'tournament-management.php?tournament_id=' . rawurlencode($id);

        if ($method !== 'POST' || ($data['redirect'] ?? null) !== $destination) {
            throw new RuntimeException('Invalid status redirect.');
        }

        header('Location: ' . $destination, true, 303);
        exit;
    }

    if ($code === 405) {
        header('Allow: GET, POST');
    }

    http_response_code($code);

    // Dashboard Layout Integration
    ob_start();

    $tournamentId = $id;
    $httpStatus = $code;
    $data['notice'] = $data['notice'] ?? '';
    $data['active_menu'] = 'tournament';
    $data['dashboard_navigation_enabled'] = false;
    $dashboardHeader = '';
    $dashboardSidebar = '';

    // Dashboard Context & Navigation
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

        $statusError = $data['error'];
        try {
            $data['error'] = '';

            ob_start();
            require BASE_PATH . '/app/Views/components/dashboard-header.php';
            $dashboardHeader = (string) ob_get_clean();

            ob_start();
            require BASE_PATH . '/app/Views/components/dashboard-sidebar.php';
            $dashboardSidebar = (string) ob_get_clean();
        } finally {
            $data['error'] = $statusError;
        }
    }


    // Render Status View
    $content = (static function (array $data): string {
        ob_start();
        try {
            require BASE_PATH . '/app/Views/tournaments/status.php';
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    })($data);

    // Render Dashboard Layout
    require BASE_PATH . '/app/Views/layouts/dashboard.php';
    $page = (string) ob_get_clean();
    $sendHeaders();
    http_response_code($code);
    echo $page;

} catch (Throwable $e) {

    while (ob_get_level() > $bufferLevel) {
        ob_end_clean();
    }

    error_log('Tournament status endpoint: ' . $e->getMessage());

    $sendHeaders();
    http_response_code(500);

    echo 'Internal server error.';
}
