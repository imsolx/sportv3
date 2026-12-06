<?php

declare(strict_types=1);

use App\Controllers\TournamentStaffController;
use App\Core\Database;
use App\Repositories\PermissionRepository;
use App\Services\NavigationService;
use App\Services\TournamentStaffService;

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Content-Type: text/html; charset=UTF-8');

if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Method not allowed.');
}

$level = ob_get_level();
ob_start();

try {
    $service = require dirname(__DIR__) . '/app/bootstrap-tournament-staff.php';
    $id = $_GET['tournament_id'] ?? null;
    if (!TournamentStaffService::validId($id)) {
        throw new DomainException('ไม่พบทัวร์นาเมนท์', 404);
    }
    $staffUrl = 'tournament-staff.php?tournament_id=' . rawurlencode($id);
    $data = (new TournamentStaffController($service))->handle($id, $method, $_GET, $_POST);

    if ($data['http_status'] === 303) {
        ob_end_clean();
        $filters = array_filter([
            'q' => is_string($_GET['q'] ?? null) ? $_GET['q'] : '',
            'role_filter' => is_string($_GET['role_filter'] ?? null) ? $_GET['role_filter'] : '',
        ], static fn (string $value): bool => $value !== '');
        $destination = $staffUrl . ($filters ? '&' . http_build_query($filters) : '');
        header('Location: ' . $destination, true, 303);
        exit;
    }

    $data['title'] = 'จัดการทีมงาน';
    $data['active_menu'] = 'staff';
    $data['dashboard_navigation_enabled'] = true;
    $data['dashboard_user'] = $data['user'];
    $navigation = new NavigationService(new PermissionRepository(Database::connection()));
    $menuConfig = require BASE_PATH . '/config/navigation.php';
    $data['dashboard_menus'] = $navigation->getTournamentMenus(
        (string) $data['user']['user_id'],
        $id,
        $menuConfig[$data['tournament']['role_code']] ?? []
    );

    ob_start();
    require BASE_PATH . '/app/Views/components/dashboard-header.php';
    $dashboardHeader = (string) ob_get_clean();

    ob_start();
    require BASE_PATH . '/app/Views/components/dashboard-sidebar.php';
    $dashboardSidebar = (string) ob_get_clean();

    ob_start();
    require BASE_PATH . '/app/Views/tournaments/staff.php';
    $content = (string) ob_get_clean();

    http_response_code($data['http_status']);
    require BASE_PATH . '/app/Views/layouts/dashboard.php';
    ob_end_flush();
} catch (Throwable $error) {
    while (ob_get_level() > $level) {
        ob_end_clean();
    }

    if ($error instanceof DomainException && $error->getCode() === 401) {
        header('Location: login.php', true, $method === 'POST' ? 303 : 302);
        exit;
    }

    if ($error instanceof DomainException && in_array($error->getCode(), [403, 404, 413], true)) {
        http_response_code($error->getCode());
        echo e($error->getMessage());
        exit;
    }

    error_log('Tournament staff endpoint: ' . $error->getMessage());
    http_response_code(500);
    echo 'เกิดข้อผิดพลาดในการเปิดหน้าทีมงาน';
}
