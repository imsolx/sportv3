<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\TournamentRepository;
use App\Repositories\PermissionRepository;
use App\Repositories\TournamentCompetitionRepository;
use App\Services\TournamentCompetitionService;
use App\Services\TournamentStatusService;
use App\Services\NavigationService;

/**
 * Endpoint สำหรับจัดการแข่งขัน
 */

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
$tab = $_GET['tab'] ?? null;
$tab = in_array($tab, ['pairs', 'schedule', 'readiness'], true) ? $tab : 'pairs';

$validId = static fn (mixed $value): bool => is_string($value)
    && preg_match('/\A[1-9][0-9]{0,19}\z/', $value) === 1
    && (strlen($value) < 20 || strcmp($value, '18446744073709551615') <= 0);
foreach ($sid === null ? [$tid] : [$tid, $sid] as $id) {
    if (!$validId($id)) {
        http_response_code(404);
        exit('ไม่พบข้อมูล');
    }
}

$stageFilter = $_GET['stage'] ?? null;
$dateFilter = $_GET['date'] ?? null;
$filters = [
    'stage' => $validId($stageFilter) ? $stageFilter : null,
    'date' => is_string($dateFilter) && preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $dateFilter, $dateParts) === 1
        && checkdate((int) $dateParts[2], (int) $dateParts[3], (int) $dateParts[1]) ? $dateFilter : null,
    'unscheduled' => ($_GET['unscheduled'] ?? null) === '1' ? '1' : null,
    'unstaffed' => ($_GET['unstaffed'] ?? null) === '1' ? '1' : null,
];

$makeUrl = static fn (?string $sportId, string $view, array $overrides = []): string =>
    'tournament-competitions.php?' . http_build_query([
        'tournament_id' => $tid,
        'tournament_sport_id' => $sportId,
        'tab' => $view === 'pairs' ? null : $view,
    ] + array_replace($filters, $overrides));

$url = $makeUrl($sid, $tab);

$level = ob_get_level();

ob_start();

$clearOutput = static function () use ($level): void {
    while (ob_get_level() > $level) {
        ob_end_clean();
    }
};

try {

    $auth = require dirname(__DIR__) . '/app/bootstrap-auth.php';

    $pdo = Database::connection();

    $service = new TournamentCompetitionService(
        $auth,
        new TournamentRepository($pdo),
        new TournamentCompetitionRepository($pdo)
    );
    $loadLifecycle = static fn (): TournamentStatusService =>
        require BASE_PATH . '/app/bootstrap-tournament-status.php';

    $viewPath = BASE_PATH
        . '/app/Views/tournaments/competitions.php';

    if (!is_readable($viewPath)) {
        throw new RuntimeException('Competition view unavailable.');
    }

    $status = 200;
    $error = '';
    $noticeKey = 'tournament_competition_notice';
    $transitionPosted = $method === 'POST' && ($_POST['action'] ?? null) === 'transition_competition';

    if ($method === 'POST') {

        if ($auth->currentUser() === null) {
            throw new DomainException('กรุณาเข้าสู่ระบบ', 401);
        }

        if (post_body_too_large()) {
            throw new DomainException('ข้อมูลมีขนาดเกินกำหนด', 413);
        }

        $token = $_POST['csrf_token'] ?? null;

        if (!is_string($token) || !csrf_valid($token)) {
            throw new DomainException('คำขอไม่ถูกต้อง', 403);
        }

        try {

            $action = $_POST['action'] ?? null;
            if (in_array($action, [
                'preview_advanced_plan', 'preview_match_batch', 'save_match_batch',
                'preview_match_schedule', 'save_match_schedule', 'create_schedule_venue',
            ], true)) {
                $clearOutput();
                header('Content-Type: application/json; charset=UTF-8');
                try {
                    if ($action === 'preview_advanced_plan') {
                        $payload = $service->previewAdvanced($tid, $sid, $_POST);
                    } elseif ($action === 'create_schedule_venue') {
                        $payload = $service->addVenue($tid, $sid, $_POST);
                    } else {
                        $single = in_array($action, ['preview_match_schedule', 'save_match_schedule'], true);
                        $input = $_POST[$single ? 'schedule_json' : 'batch_json'] ?? null;
                        $preview = in_array($action, ['preview_match_schedule', 'preview_match_batch'], true);
                        $reviewKey = $single ? 'competition_match_schedule_review' : 'competition_match_batch_review';
                        $signature = is_string($input) ? hash('sha256', $tid . '/' . $sid . '/' . $input) : null;
                        $review = $_SESSION[$reviewKey] ?? null;
                        if (!$preview && (!is_array($review) || $review['signature'] !== $signature
                            || !is_string($_POST['preview_token'] ?? null)
                            || !hash_equals($review['token'], $_POST['preview_token']))) {
                            throw new DomainException('กรุณาตรวจตัวอย่างรายการนี้อีกครั้งก่อนยืนยัน', 409);
                        }
                        unset($_SESSION[$reviewKey]);
                        $result = $single
                            ? $service->matchSchedule($tid, $sid, $input, $preview)
                            : $service->matchBatch($tid, $sid, $input, $preview);
                        if ($preview) {
                            $token = ($single || array_filter(array_column($result, 'error')) === [])
                                ? bin2hex(random_bytes(24)) : null;
                            if ($token !== null) {
                                $_SESSION[$reviewKey] = ['signature' => $signature, 'token' => $token];
                            }
                            $payload = [$single ? 'schedule' : 'rows' => $result, 'token' => $token];
                        } else {
                            $_SESSION[$noticeKey] = [
                                'url' => $url,
                                'message' => $single
                                    ? ($result['before'] === null ? 'บันทึกตารางแข่งขันแล้ว' : 'เลื่อนการแข่งขันแล้ว')
                                    : 'บันทึกสำเร็จ ' . count($result) . ' แมตช์',
                            ];
                            $payload = ['redirect' => $url];
                        }
                    }
                    echo json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                } catch (DomainException $e) {
                    http_response_code(in_array($e->getCode(), [403, 404, 409, 422], true) ? $e->getCode() : 500);
                    echo json_encode(['error' => $e->getMessage()], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                }
                exit;
            }

            if ($transitionPosted) {
                $lifecycle = $loadLifecycle();
                if ($lifecycle->isReadOnlyPreview() || $lifecycle->getForCurrentUser($tid)['role_code'] !== 'OPERATION_ADMIN') {
                    throw new DomainException('เฉพาะผู้จัดการโครงการที่มีสิทธิ์เท่านั้นที่เปลี่ยนสถานะได้', 403);
                }
                $target = $_POST['target_status'] ?? null;
                if (!in_array($target, ['PUBLISHED', 'ONGOING'], true)) {
                    throw new DomainException('คำสั่งเปลี่ยนสถานะไม่ถูกต้อง', 422);
                }
                if (!$lifecycle->updateStatusForCurrentUser($tid, $_POST)) {
                    throw new RuntimeException('Competition lifecycle update did not complete.');
                }
                $result = ['message' => $target === 'PUBLISHED' ? 'เผยแพร่ทัวร์นาเมนท์แล้ว' : 'เริ่มการแข่งขันแล้ว'];
            } else {
                $result = $service->execute($tid, $sid, $_POST);
            }
            $changedStage = $result['stage_id'] ?? null;
            $redirect = $changedStage === null ? $url : $makeUrl($sid, 'pairs');

            $_SESSION[$noticeKey] = [
                'url' => $redirect,
                'message' => $result['message'],
                'stage_id' => $changedStage,
            ];

            $clearOutput();

            header('Location: ' . $redirect . ($changedStage === null ? '' : '#competition-stage-' . $changedStage), true, 303);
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

    $assigned = $data['role_code'] === 'MATCH_OFFICIAL';
    $data['title'] = $assigned ? 'แมตช์ที่ได้รับมอบหมาย' : 'จัดการการแข่งขัน';
    $data['notice'] = '';
    $data['notice_stage_id'] = null;
    $data['error'] = '';
    $data['active_menu'] = $assigned ? 'assigned-matches' : 'competitions';
    if ($assigned) {
        $viewPath = BASE_PATH . '/app/Views/tournaments/assigned-competition-matches.php';
    }
    $data['dashboard_navigation_enabled'] = true;

    $data['dashboard_user'] = [
        'display_name' => $data['user']['display_name'],
        'email' => $data['user']['email'],
    ];

    $notice = $_SESSION[$noticeKey] ?? null;

    if (is_array($notice) && ($notice['url'] ?? '') === $url) {

        $data['notice'] = (string) ($notice['message'] ?? '');
        $data['notice_stage_id'] = $notice['stage_id'] ?? null;

        unset($_SESSION[$noticeKey]);
    }

    $config = require BASE_PATH . '/config/navigation.php';

    $permissions = new PermissionRepository($pdo);
    $navigation = new NavigationService($permissions);

    $data['dashboard_menus'] = $navigation->getTournamentMenus(
        (string) $data['user']['user_id'],
        $tid,
        $config[$data['role_code']] ?? []
    );

    $workspaceUrl = static fn (string $view, array $overrides = []): string =>
        $makeUrl($data['selected_sport_id'], $view, $overrides);
    $formUrl = $workspaceUrl($tab);
    $data['workspace_tab'] = $tab;
    $data['schedule_filters'] = $filters;
    $data['can_manage_lifecycle'] = $data['role_code'] === 'OPERATION_ADMIN'
        && !isset($_SESSION['role_preview'])
        && $permissions->hasTournamentPermission((string) $data['user']['user_id'], $tid, 'tournament.manage');
    $data['lifecycle_target'] = match ($data['tournament']['status']) {
        'DRAFT' => 'PUBLISHED',
        'PUBLISHED' => 'ONGOING',
        default => null,
    };
    $data['lifecycle_report'] = null;
    $data['lifecycle_error'] = '';
    if ($tab === 'readiness' && $data['can_manage_lifecycle'] && $data['lifecycle_target'] !== null) {
        if ($transitionPosted) {
            $data['lifecycle_error'] = 'ตรวจสอบความพร้อมอีกครั้งก่อนยืนยัน';
        } else {
            try {
                $data['lifecycle_report'] = $loadLifecycle()->inspectReadinessForCurrentUser(
                    $tid,
                    $data['tournament']['status_revision'],
                    $data['lifecycle_target']
                );
            } catch (DomainException $exception) {
                $data['lifecycle_error'] = $exception->getMessage();
            } catch (Throwable $exception) {
                error_log('[Competition readiness] ' . get_class($exception) . ' Code: ' . $exception->getCode());
                $data['lifecycle_error'] = 'ไม่สามารถตรวจสอบความพร้อมได้ในขณะนี้';
            }
        }
    }

    ob_start();
    require BASE_PATH . '/app/Views/components/dashboard-header.php';
    $dashboardHeader = (string) ob_get_clean();

    ob_start();
    require BASE_PATH . '/app/Views/components/dashboard-sidebar.php';
    $dashboardSidebar = (string) ob_get_clean();

    $data['error'] = $error;
    $data['http_status'] = $status;

    ob_start();
    require $viewPath;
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
        '[Competition] ' . get_class($e)
            . ' Code: ' . $e->getCode()
    );

    http_response_code(500);
    echo 'ไม่สามารถเปิดหน้าจัดการแข่งขันได้';
}
