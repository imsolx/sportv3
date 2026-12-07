<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\PermissionRepository;
use App\Repositories\TournamentRepository;
use App\Repositories\TournamentTeamRepository;
use App\Services\TournamentTeamService;
use App\Services\NavigationService;

// Endpoint จัดการทีมภายในโครงการ

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Content-Type: text/html; charset=UTF-8');

$method = $_SERVER['REQUEST_METHOD'] ?? '';

if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit;
}

$tid = $_GET['tournament_id'] ?? null;
$sid = $_GET['tournament_sport_id'] ?? null;

$ids = $sid === null ? [$tid] : [$tid, $sid];

foreach ($ids as $id) {

    if (
        !is_string($id)
        || !preg_match('/\A[1-9][0-9]{0,19}\z/', $id)
        || (
            strlen($id) === 20
            && strcmp($id, '18446744073709551615') > 0
        )
    ) {
        http_response_code(404);
        exit('ไม่พบข้อมูล');
    }
}

$viewMode = $_GET['view'] ?? 'matrix';

if (!in_array(
    $viewMode,
    ['master', 'matrix', 'entries'],
    true
)) {
    $viewMode = 'matrix';
}

$url = 'tournament-teams.php?' . http_build_query([
    'tournament_id' => $tid,
    'tournament_sport_id' => $sid,
    'view' => $viewMode,
]);

$level = ob_get_level();

ob_start();

$clearOutput = static function () use ($level): void {

    while (ob_get_level() > $level) {
        ob_end_clean();
    }
};

try {

    $auth = require dirname(__DIR__) . '/app/bootstrap-auth.php';

    if ($auth->currentUser() === null) {
        throw new DomainException('กรุณาเข้าสู่ระบบ', 401);
    }

    $pdo = Database::connection();

    $service = new TournamentTeamService(
        $auth,
        new TournamentRepository($pdo),
        new TournamentTeamRepository($pdo)
    );

    $status = 200;
    $error = '';

    $noticeKey = 'tournament_team_notice';

    if ($method === 'POST') {

        if (!is_readable(
            BASE_PATH . '/app/Views/tournaments/teams.php'
        )) {
            throw new RuntimeException('Team view is not ready.');
        }

        if (post_body_too_large()) {
            throw new DomainException('ข้อมูลมีขนาดเกินกำหนด', 413);
        }

        $token = $_POST['csrf_token'] ?? null;

        if (!is_string($token) || !csrf_valid($token)) {
            throw new DomainException('คำขอไม่ถูกต้อง', 403);
        }

        try {

            $message = $service->execute($tid, $sid, $_POST);

            $_SESSION[$noticeKey] = [
                'url' => $url,
                'message' => $message,
            ];

            $clearOutput();

            header('Location: ' . $url, true, 303);
            exit;
        } catch (DomainException $e) {

            if (!in_array($e->getCode(), [409, 422], true)) {
                throw $e;
            }

            $status = $e->getCode();
            $error = $e->getMessage();
        }
    }

    $data = $service->get($tid, $sid);

    $data['title'] = 'จัดการทีมที่เข้าร่วมการแข่งขัน';
    $data['error'] = '';
    $data['notice'] = '';
    $data['active_menu'] = 'teams';
    $data['dashboard_navigation_enabled'] = true;

    $data['dashboard_user'] = [
        'display_name' => $data['user']['display_name'],
        'email' => $data['user']['email'],
    ];

    $notice = $_SESSION[$noticeKey] ?? null;

    if (is_array($notice) && ($notice['url'] ?? '') === $url) {

        $data['notice'] = (string) ($notice['message'] ?? '');

        unset($_SESSION[$noticeKey]);
    }

    $navigation = new NavigationService(
        new PermissionRepository($pdo)
    );

    $config = require BASE_PATH . '/config/navigation.php';

    $data['dashboard_menus'] = $navigation->getTournamentMenus(
        (string) $data['user']['user_id'],
        $tid,
        $config[$data['role_code']] ?? []
    );

    // ใช้ URL ของกีฬาที่เลือกจริงสำหรับฟอร์ม
    if (
        $data['role_code'] !== 'OPERATION_ADMIN'
        && $viewMode === 'master'
    ) {
        $viewMode = 'matrix';
    }

    $formUrl = 'tournament-teams.php?' . http_build_query([
        'tournament_id' => $tid,
        'tournament_sport_id' => $data['selected_sport_id'],
        'view' => $viewMode,
    ]);

    ob_start();

    require BASE_PATH . '/app/Views/components/dashboard-header.php';

    $dashboardHeader = (string) ob_get_clean();

    ob_start();

    require BASE_PATH . '/app/Views/components/dashboard-sidebar.php';

    $dashboardSidebar = (string) ob_get_clean();

    $data['error'] = $error;
    $data['http_status'] = $status;

    ob_start();

    require BASE_PATH . '/app/Views/tournaments/teams.php';

    $content = (string) ob_get_clean();

    $clearOutput();

    ob_start();

    require BASE_PATH . '/app/Views/layouts/dashboard.php';

    $html = (string) ob_get_clean();

    http_response_code($status);

    echo $html;
} catch (DomainException $e) {

    $clearOutput();

    if ($e->getCode() === 401) {
        header('Location: login.php', true, 303);
        exit;
    }

    $code = in_array(
        $e->getCode(),
        [403, 404, 409, 413, 422],
        true
    ) ? $e->getCode() : 500;

    http_response_code($code);

    echo $code === 500
        ? 'เกิดข้อผิดพลาดภายในระบบ'
        : e($e->getMessage());
} catch (Throwable $e) {

    $clearOutput();

    error_log(
        '[Tournament Teams] '
            . get_class($e)
            . ' Code: ' . $e->getCode()
            . ' at ' . basename($e->getFile()) . ':' . $e->getLine()
    );

    http_response_code(500);

    echo 'ไม่สามารถเปิดหน้าจัดการทีมได้';
}
