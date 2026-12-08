<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\PermissionRepository;
use App\Repositories\TournamentAssignmentRepository;
use App\Repositories\TournamentRepository;
use App\Services\NavigationService;
use App\Services\TournamentAssignmentService;

/**
 * Staff Assignment Management — HTTP Endpoint
 *
 * หน้าที่:
 * - GET: อ่านข้อมูลการมอบหมาย
 * - POST: มอบหมายและถอนงานจริง
 * - ตรวจ CSRF และ Session
 * - จัดการ HTTP Response และ Redirect
 * - ใช้ Dashboard Layout เดิม
 */

// 1. Response Headers
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Content-Type: text/html; charset=UTF-8');

$method = $_SERVER['REQUEST_METHOD'] ?? '';

if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('ไม่รองรับคำขอประเภทนี้');
}

// 2. ตรวจสอบ Request Parameters
$tid = $_GET['tournament_id'] ?? null;
$sid = $_GET['tournament_sport_id'] ?? null;

$validId = static function (mixed $value): bool {
    return is_string($value)
        && preg_match('/\A[1-9][0-9]{0,19}\z/', $value) === 1
        && (
            strlen($value) < 20
            || strcmp($value, '18446744073709551615') <= 0
        );
};

if (!$validId($tid) || ($sid !== null && !$validId($sid))) {
    http_response_code(404);
    exit('ไม่พบข้อมูลที่ต้องการ');
}

if ($method === 'POST' && $sid === null) {
    http_response_code(422);
    exit('กรุณาเลือกรายการกีฬา');
}

// 3. URL Builder
$makeUrl = static fn(?string $sportId): string =>
'tournament-assignments.php?' . http_build_query([
    'tournament_id' => $tid,
    'tournament_sport_id' => $sportId,
]);

$url = $makeUrl($sid);

// 4. Output Buffer
$bufferLevel = ob_get_level();
ob_start();

$clearOutput = static function () use ($bufferLevel): void {
    while (ob_get_level() > $bufferLevel) {
        ob_end_clean();
    }
};

try {

    // 5. Application Bootstrap
    $auth = require dirname(__DIR__) . '/app/bootstrap-auth.php';

    $pdo = Database::connection();
    $permissions = new PermissionRepository($pdo);

    $service = new TournamentAssignmentService(
        $auth,
        new TournamentRepository($pdo),
        $permissions,
        new TournamentAssignmentRepository($pdo)
    );

    $viewPath = BASE_PATH
        . '/app/Views/tournaments/assignments.php';

    $viewReady = is_file($viewPath);

    if ($viewReady && !is_readable($viewPath)) {
        throw new RuntimeException('Assignment view unavailable.');
    }

    $status = 200;
    $error = '';
    $noticeKey = 'tournament_assignment_notice';

    // 6. POST — ดำเนินการมอบหมายจริง
    if ($method === 'POST') {

        $user = $auth->currentUser();

        if ($user === null) {
            throw new DomainException('กรุณาเข้าสู่ระบบ', 401);
        }

        // Role Preview ต้องไม่สามารถเขียนฐานข้อมูลได้
        if (isset($_SESSION['role_preview'])) {
            throw new DomainException(
                'โหมดทดสอบบทบาทอนุญาตให้อ่านข้อมูลเท่านั้น',
                403
            );
        }

        if (post_body_too_large()) {
            throw new DomainException(
                'ข้อมูลมีขนาดเกินกำหนด',
                413
            );
        }

        // ตรวจ CSRF ด้วย Helper เดิม
        $token = $_POST['csrf_token'] ?? null;

        if (!is_string($token) || !csrf_valid($token)) {
            throw new DomainException(
                'คำขอไม่ถูกต้อง กรุณาโหลดหน้าใหม่',
                403
            );
        }

        try {

            // เรียก INSERT / DELETE ผ่าน Service
            $message = $service->execute($tid, $sid, $_POST);

            // Flash Message ผูกกับบัญชีและหน้าปัจจุบัน
            $_SESSION[$noticeKey] = [
                'user_id' => (string) $user['user_id'],
                'url' => $url,
                'message' => $message,
            ];

            // Post / Redirect / Get
            $clearOutput();

            header('Location: ' . $url, true, 303);
            exit;
        } catch (DomainException $e) {

            if (!in_array($e->getCode(), [409, 422], true)) {
                throw $e;
            }

            // แสดง Error ภายในหน้าเดิม
            $status = $e->getCode();
            $error = $e->getMessage();
        }
    }

    // 7. GET — อ่านข้อมูลล่าสุด
    $data = $service->get($tid, $sid);

    $data['title'] = 'มอบหมายงาน';
    $data['active_menu'] = 'staff-assignments';
    $data['notice'] = '';
    $data['error'] = '';
    $data['http_status'] = $status;
    $data['dashboard_navigation_enabled'] = true;
    $data['csrf_token'] = csrf_token();

    $formUrl = $makeUrl($data['selected_sport_id']);
    $data['form_url'] = $formUrl;

    $data['page_url'] = $makeUrl(null);

    // 8. อ่าน Flash Message หลัง Redirect
    $notice = $_SESSION[$noticeKey] ?? null;

    if (
        $method === 'GET'
        && !$data['is_role_preview']
        && is_array($notice)
        && ($notice['url'] ?? '') === $url
        && ($notice['user_id'] ?? '') ===
        (string) $data['user']['user_id']
    ) {
        $data['notice'] = (string) ($notice['message'] ?? '');
        unset($_SESSION[$noticeKey]);
    }

    // 9. Dashboard Context
    $data['dashboard_user'] = [
        'display_name' => $data['user']['display_name'],
        'email' => $data['user']['email'],
    ];

    // 10. Permission-based Navigation
    $config = require BASE_PATH . '/config/navigation.php';

    $navigation = new NavigationService($permissions);

    $data['dashboard_menus'] =
        $navigation->getTournamentMenus(
            (string) $data['user']['user_id'],
            $tid,
            $config[$data['role_code']] ?? []
        );

    // 11. Render Header และ Sidebar
    // ต้อง Render ก่อนกำหนด Form Error
    // เพราะ Component เดิมจะซ่อนตัวเองเมื่อ error ไม่ว่าง
    ob_start();

    require BASE_PATH
        . '/app/Views/components/dashboard-header.php';

    $dashboardHeader = (string) ob_get_clean();

    ob_start();

    require BASE_PATH
        . '/app/Views/components/dashboard-sidebar.php';

    $dashboardSidebar = (string) ob_get_clean();

    $data['error'] = $error;

    // 12. Render Assignment View
    ob_start();

    if ($viewReady) {

        // File 04 จะถูกเรียกใช้งานโดยอัตโนมัติ
        require $viewPath;
    } else {

        // Temporary Functional View
        // ใช้ข้อมูลจริงและส่ง POST จริงเพื่อทดสอบ Backend
?>

        <section class="min-w-0 space-y-4">

            <h1 class="text-page-title font-semibold">
                มอบหมายงาน
            </h1>

            <?php if ($data['notice'] !== ''): ?>
                <p role="status"
                    class="rounded-card bg-success-soft p-3 text-success">
                    <?= e($data['notice']) ?>
                </p>
            <?php endif; ?>

            <?php if ($data['error'] !== ''): ?>
                <p role="alert"
                    class="rounded-card bg-danger-soft p-3 text-danger">
                    <?= e($data['error']) ?>
                </p>
            <?php endif; ?>

            <!-- เลือกรายการกีฬา -->
            <form method="get"
                action="tournament-assignments.php"
                class="flex flex-wrap items-end gap-3">

                <input type="hidden"
                    name="tournament_id"
                    value="<?= e($tid) ?>">

                <label class="block space-y-1">

                    <span class="block text-menu font-medium">
                        รายการกีฬา
                    </span>

                    <select name="tournament_sport_id"
                        required
                        class="min-h-control rounded-control border border-border px-3">

                        <?php foreach ($data['sports'] as $item): ?>

                            <option
                                value="<?= e((string) $item['tournament_sport_id']) ?>"
                                <?= (string) $item['tournament_sport_id']
                                    === $data['selected_sport_id']
                                    ? 'selected' : '' ?>>

                                <?= e($item['display_name']) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>
                </label>

                <button type="submit"
                    <?= $data['sports'] === [] ? 'disabled' : '' ?>
                    class="min-h-control rounded-control border border-border px-4">
                    เลือกกีฬา
                </button>

            </form>

            <?php if ($data['sport'] === null): ?>

                <p class="text-menu text-muted">
                    ยังไม่มีรายการกีฬาที่คุณมีสิทธิ์จัดการ
                </p>

            <?php else: ?>

                <h2 class="text-section-title font-semibold">
                    <?= e($data['sport']['display_name']) ?>
                </h2>

                <?php if ($data['can_edit'] && $data['staff'] !== []): ?>

                    <!-- Form มอบหมายจริง -->
                    <form method="post"
                        action="<?= e($formUrl) ?>"
                        class="space-y-3 rounded-card border border-border p-4">

                        <input type="hidden"
                            name="csrf_token"
                            value="<?= e($data['csrf_token']) ?>">

                        <input type="hidden"
                            name="action"
                            value="assign">

                        <label class="block space-y-1">

                            <span class="block text-menu">
                                เจ้าหน้าที่
                            </span>

                            <select name="staff_id"
                                required
                                class="min-h-control w-full rounded-control border border-border px-3">

                                <option value="">
                                    เลือกเจ้าหน้าที่
                                </option>

                                <?php foreach ($data['staff'] as $member): ?>

                                    <?php if ($member['allowed_duties'] !== []): ?>

                                        <option value="<?= e((string) $member['staff_id']) ?>">

                                            <?= e($member['display_name']) ?>
                                            · <?= e($member['role_code']) ?>

                                        </option>

                                    <?php endif; ?>

                                <?php endforeach; ?>

                            </select>

                        </label>

                        <label class="block space-y-1">

                            <span class="block text-menu">
                                หน้าที่
                            </span>

                            <select name="duty"
                                required
                                class="min-h-control w-full rounded-control border border-border px-3">

                                <option value="">
                                    เลือกหน้าที่
                                </option>

                                <?php foreach ($data['allowed_duties'] as $code => $label): ?>

                                    <option value="<?= e($code) ?>">
                                        <?= e($label) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </label>

                        <p class="text-caption text-muted">
                            เลือกหน้าที่ให้ตรงกับบทบาทของเจ้าหน้าที่
                        </p>

                        <button type="submit"
                            class="min-h-control cursor-pointer rounded-control bg-primary px-4 text-white hover:bg-primary-hover">
                            มอบหมายงาน
                        </button>

                    </form>

                <?php elseif (!$data['can_edit']): ?>

                    <p class="text-menu text-muted">
                        ขณะนี้เปิดให้อ่านข้อมูลเท่านั้น
                    </p>

                <?php else: ?>

                    <p class="text-menu text-muted">
                        ยังไม่มีเจ้าหน้าที่ที่สามารถมอบหมายได้
                    </p>

                <?php endif; ?>

                <!-- รายการมอบหมายจริง -->
                <section class="space-y-3">

                    <h2 class="text-section-title font-semibold">
                        เจ้าหน้าที่ที่ได้รับมอบหมาย
                    </h2>

                    <?php if ($data['assignments'] === []): ?>

                        <p class="text-menu text-muted">
                            ยังไม่มีการมอบหมายงาน
                        </p>

                    <?php endif; ?>

                    <?php foreach ($data['assignments'] as $assignment): ?>

                        <article class="flex flex-wrap items-center justify-between gap-3 rounded-card border border-border p-4">

                            <div>

                                <p class="font-medium">
                                    <?= e($assignment['display_name']) ?>
                                </p>

                                <p class="text-caption text-muted">
                                    <?= e(
                                        $data['duty_labels'][$assignment['duty']]
                                            ?? $assignment['duty']
                                    ) ?>
                                </p>

                            </div>

                            <?php if ($assignment['can_remove']): ?>

                                <!-- Form ถอนการมอบหมายจริง -->
                                <form method="post"
                                    action="<?= e($formUrl) ?>">

                                    <input type="hidden"
                                        name="csrf_token"
                                        value="<?= e($data['csrf_token']) ?>">

                                    <input type="hidden"
                                        name="action"
                                        value="unassign">

                                    <input type="hidden"
                                        name="staff_id"
                                        value="<?= e((string) $assignment['staff_id']) ?>">

                                    <input type="hidden"
                                        name="duty"
                                        value="<?= e($assignment['duty']) ?>">

                                    <button type="submit"
                                        class="min-h-control cursor-pointer rounded-control border border-border px-3 text-danger">
                                        ถอนการมอบหมาย
                                    </button>

                                </form>

                            <?php else: ?>

                                <span class="text-caption text-muted">
                                    ไม่สามารถถอนงานได้
                                </span>

                            <?php endif; ?>

                        </article>

                    <?php endforeach; ?>

                </section>

            <?php endif; ?>

        </section>

<?php
    }

    $content = (string) ob_get_clean();

    // 13. Render Dashboard Layout
    ob_start();

    require BASE_PATH . '/app/Views/layouts/dashboard.php';

    $html = (string) ob_get_clean();

    $clearOutput();

    http_response_code($status);

    echo $html;
} catch (DomainException $e) {

    // 14. Domain Error Handling
    $clearOutput();

    if ($e->getCode() === 401) {

        header(
            'Location: login.php',
            true,
            $method === 'POST' ? 303 : 302
        );

        exit;
    }

    $code = in_array(
        $e->getCode(),
        [403, 404, 409, 413, 422],
        true
    ) ? $e->getCode() : 500;

    http_response_code($code);

    if ($code === 500) {

        error_log('[TournamentAssignment] Unexpected domain error');

        echo 'เกิดข้อผิดพลาดภายในระบบ';
    } else {

        echo htmlspecialchars(
            $e->getMessage(),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    }
} catch (Throwable $e) {

    // 15. Unexpected Error Handling
    $clearOutput();

    error_log(
        '[TournamentAssignment] '
            . get_class($e)
            . ' Code: '
            . $e->getCode()
    );

    http_response_code(500);

    echo 'ไม่สามารถเปิดหน้ามอบหมายงานได้';
}
