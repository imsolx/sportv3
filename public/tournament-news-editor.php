<?php

declare(strict_types=1);

use App\Controllers\TournamentPrWriteController;
use App\Core\Database;
use App\Repositories\PermissionRepository;
use App\Repositories\TournamentRepository;
use App\Services\NavigationService;
use App\Services\TournamentPrService;
use App\Services\TournamentPrWriteService;

/**
 * หน้าที่: HTTP Endpoint สำหรับ News Editor
 * GET: โหลดฟอร์ม
 * POST: บันทึกฉบับร่าง
 */

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Content-Type: text/html; charset=UTF-8');


// ==========================================
// 1. Request Validation
// ==========================================

$method = $_SERVER['REQUEST_METHOD'] ?? '';

if (!in_array($method, ['GET', 'POST'], true)) {

    header('Allow: GET, POST');
    http_response_code(405);
    exit('Method not allowed.');
}

$validId = static function (mixed $id): bool {

    return is_string($id)

        && preg_match(
            '/\A[1-9][0-9]{0,19}\z/',
            $id
        ) === 1

        && (
            strlen($id) < 20
            || strcmp($id, '18446744073709551615') <= 0
        );
};

$tournamentId = $_GET['tournament_id'] ?? null;

$postId = $_GET['post_id'] ?? null;

if (
    !$validId($tournamentId)
    || (
        array_key_exists('post_id', $_GET)
        && !$validId($postId)
    )
) {

    http_response_code(404);
    exit('ไม่พบข้อมูลที่ต้องการ');
}

$isEdit = $postId !== null;

$postId = $isEdit ? $postId : '';

$newsUrl = 'tournament-news.php?tournament_id='
    . rawurlencode($tournamentId);


// ==========================================
// 2. Output Buffer
// ==========================================

$bufferLevel = ob_get_level();

ob_start();

$clearOutput = static function () use ($bufferLevel): void {

    while (ob_get_level() > $bufferLevel) {
        ob_end_clean();
    }
};

$abort = static function (
    int $status,
    string $message
) use ($clearOutput): void {

    $clearOutput();

    http_response_code($status);
    header('Content-Type: text/plain; charset=UTF-8');

    exit($message);
};


// ==========================================
// 3. Editor Processing
// ==========================================

try {

    $reader = require dirname(__DIR__)
        . '/app/bootstrap-tournament-pr.php';

    if (!$reader instanceof TournamentPrService) {

        throw new RuntimeException(
            'Invalid PR Read Service.'
        );
    }


    // โหลดข้อมูลผ่าน Service ที่ตรวจ Permission แล้ว

    $loadEditor = static function () use (
        $reader,
        $tournamentId,
        $postId,
        $isEdit
    ): array {

        return $isEdit

            ? $reader->getPostForCurrentUser(
                $tournamentId,
                $postId
            )

            : $reader->getOverviewForCurrentUser(
                $tournamentId
            );
    };

    $data = $loadEditor();


    // ======================================
    // 4. Tournament Lifecycle Guard
    // ======================================

    $editableStatuses = [
        'DRAFT',
        'PUBLISHED',
        'ONGOING',
        'COMPLETED',
    ];

    $assertEditable = static function (
        array $context
    ) use ($editableStatuses, $isEdit): void {

        if (!in_array(
            $context['tournament']['status'],
            $editableStatuses,
            true
        )) {

            throw new DomainException(
                'ไม่สามารถแก้ไขข่าวในสถานะโครงการปัจจุบัน',
                409
            );
        }

        if (
            $isEdit
            && ($context['post']['status'] ?? '') !== 'DRAFT'
        ) {

            throw new DomainException(
                'สามารถแก้ไขได้เฉพาะข่าวฉบับร่าง',
                409
            );
        }
    };

    $assertEditable($data);

    $error = '';
    $httpStatus = 200;
    $canSubmit = true;
    $retry = null;


    // ======================================
    // 5. Save Request
    // ======================================

    if ($method === 'POST') {

        if (post_body_too_large()) {

            throw new DomainException(
                'ข้อมูลมีขนาดเกินกำหนด',
                413
            );
        }

        $expectedAction = $isEdit
            ? 'update_draft'
            : 'create_draft';


        // ป้องกัน Action ไม่ตรงกับหน้า Editor

        if (
            ($_POST['action'] ?? null) !== $expectedAction

            || (
                $isEdit
                && ($_POST['post_id'] ?? null) !== $postId
            )
        ) {

            throw new DomainException(
                'คำสั่งหรือรหัสข่าวไม่ถูกต้อง',
                422
            );
        }


        $writer = require BASE_PATH
            . '/app/bootstrap-tournament-pr-write.php';

        if (!$writer instanceof TournamentPrWriteService) {

            throw new RuntimeException(
                'Invalid PR Write Service.'
            );
        }

        $controller = new TournamentPrWriteController(
            $writer
        );

        $result = $controller->handle($tournamentId);

        $httpStatus = $result['http_status'];


        // ----------------------------------
        // 5.1 Save Success
        // ----------------------------------

        if ($httpStatus === 303) {

            if ($result['redirect'] !== $newsUrl) {

                throw new RuntimeException(
                    'Invalid PR redirect.'
                );
            }

            $_SESSION['tournament_pr_notice'] = [

                'tournament_id' => $tournamentId,

                'staff_id' => (string)
                $data['tournament']['staff_id'],

                'message' => $result['notice'],

            ];

            $clearOutput();

            header('Location: ' . $newsUrl, true, 303);

            exit;
        }


        // ----------------------------------
        // 5.2 Validation and Conflict
        // ----------------------------------

        if (!in_array(
            $httpStatus,
            [409, 422],
            true
        )) {

            throw new DomainException(
                $result['error'],
                $httpStatus
            );
        }

        $error = $result['error'];


        // โหลด Context ใหม่หลังบันทึกไม่สำเร็จ
        // เพื่อตรวจสอบว่า Permission ยังถูกต้อง

        $data = $loadEditor();

        $assertEditable($data);


        // ไม่อนุญาตให้บันทึกซ้ำจากฟอร์มเก่า

        $canSubmit = $httpStatus !== 409;

        if (
            $isEdit
            && ($_POST['expected_updated_at'] ?? null)
            !== (string) $data['post']['updated_at']
        ) {

            $httpStatus = 409;

            $canSubmit = false;

            $error = 'ข่าวสารนี้ถูกแก้ไขแล้ว '
                . 'กรุณาโหลดข้อมูลล่าสุด';
        }


        // เก็บข้อมูลที่กรอกไว้สำหรับ Validation Retry
        // โดยจำกัดขนาดและตรวจ UTF-8

        $retry = [];

        foreach (
            [
                'post_type' => 64,
                'title' => 4096,
                'excerpt' => 8192,
                'body' => 160000,
            ] as $key => $maxBytes
        ) {

            $value = $_POST[$key] ?? '';

            $retry[$key] =

                is_string($value)

                && strlen($value) <= $maxBytes

                && preg_match('//u', $value) === 1

                ? $value

                : '';
        }

        if ($isEdit) {

            $token = $_POST['expected_updated_at'] ?? '';

            $retry['expected_updated_at'] =
                is_string($token) && strlen($token) <= 26
                ? $token
                : '';
        }
    }


    // ======================================
    // 6. Recheck Authorization
    // ======================================

    $auth = require BASE_PATH
        . '/app/bootstrap-auth.php';

    $user = $auth->currentUser();

    if ($user === null) {

        throw new DomainException(
            'กรุณาเข้าสู่ระบบ',
            401
        );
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
        $user['scope'] !== 'TOURNAMENT'

        || $current === null

        || (string) $current['staff_id']
        !== (string) $data['tournament']['staff_id']

        || $current['role_code']
        !== $data['role_code']

        || $current['status']
        !== $data['tournament']['status']

        || !$permissions->hasTournamentPermission(
            $userId,
            $tournamentId,
            TournamentPrService::PERMISSION
        )
    ) {

        throw new DomainException(
            'สิทธิ์หรือสถานะโครงการเปลี่ยนแปลง',
            403
        );
    }


    // ======================================
    // 7. Prepare Form Data
    // ======================================

    $form = [

        'post_type' => 'NEWS',

        'title' => '',

        'excerpt' => '',

        'body' => '',

        'expected_updated_at' => '',

    ];

    if ($isEdit) {

        $post = $data['post'];

        $form = [

            'post_type' => (string) $post['post_type'],

            'title' => (string) $post['title'],

            'excerpt' => (string) ($post['excerpt'] ?? ''),

            'body' => (string) $post['body'],

            'expected_updated_at' =>
            (string) $post['updated_at'],

        ];
    }

    if ($retry !== null) {

        $form = array_replace($form, $retry);
    }


    // ======================================
    // 8. Dashboard Navigation
    // ======================================

    $data['tournament'] = $current;

    $data['dashboard_user'] = [

        'display_name' => (string) $user['display_name'],

        'email' => (string) $user['email'],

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

    $data['active_menu'] = 'news';

    $data['title'] = $isEdit
        ? 'แก้ไขข่าวสาร'
        : 'สร้างข่าวสาร';

    $data['editor_mode'] = $isEdit
        ? 'edit'
        : 'create';

    $data['editor_post_id'] = $postId;

    $data['form'] = $form;

    $data['can_submit'] = $canSubmit;


    // ==========================================
    // News Media Context
    // ==========================================

    $data['can_manage_media'] = $isEdit
        && $canSubmit
        && $method === 'GET'
        && $error === '';

    $data['media_notice'] = '';


    // อ่าน Flash Message หลังจัดการรูปภาพสำเร็จ

    $mediaNotice = $_SESSION['tournament_pr_media_notice']
        ?? null;

    if (
        $isEdit
        && $method === 'GET'
        && is_array($mediaNotice)
        && ($mediaNotice['tournament_id'] ?? null) === $tournamentId
        && ($mediaNotice['post_id'] ?? null) === $postId
        && ($mediaNotice['user_id'] ?? null) === $userId
        && is_string($mediaNotice['message'] ?? null)
    ) {

        $data['media_notice'] = $mediaNotice['message'];

        unset($_SESSION['tournament_pr_media_notice']);
    }


    // โหลด JavaScript เฉพาะหน้า News Editor

    if ($isEdit) {

        $dashboardPageScripts = [
            'assets/js/tournament-news-editor.js',
        ];
    }


    // Header และ Sidebar เดิมไม่ render เมื่อ error ไม่ว่าง
    // จึงกำหนด error ของฟอร์มหลัง render Navigation

    $data['error'] = '';

    ob_start();

    require BASE_PATH
        . '/app/Views/components/dashboard-header.php';

    $dashboardHeader = (string) ob_get_clean();

    ob_start();

    require BASE_PATH
        . '/app/Views/components/dashboard-sidebar.php';

    $dashboardSidebar = (string) ob_get_clean();

    if (
        trim($dashboardHeader) === ''
        || trim($dashboardSidebar) === ''
    ) {

        throw new RuntimeException(
            'Unable to render PR navigation.'
        );
    }


    // ======================================
    // 9. Render Editor
    // ======================================

    $data['error'] = $error;

    ob_start();

    require BASE_PATH
        . '/app/Views/tournaments/news-editor.php';

    $content = (string) ob_get_clean();

    ob_start();

    require BASE_PATH
        . '/app/Views/layouts/dashboard.php';

    $html = (string) ob_get_clean();

    $clearOutput();

    http_response_code($httpStatus);

    echo $html;
} catch (DomainException $exception) {

    $status = $exception->getCode();

    if ($status === 401) {

        $clearOutput();

        header(
            'Location: login.php',
            true,
            $method === 'POST' ? 303 : 302
        );

        exit;
    }

    if (in_array(
        $status,
        [403, 404, 409, 413, 422],
        true
    )) {

        $abort(
            $status,
            $exception->getMessage()
        );
    }

    error_log(
        '[Sport V3 PR Editor] '
            . $exception->getMessage()
    );

    $abort(500, 'ไม่สามารถเปิดหน้าจัดการข่าวได้');
} catch (Throwable $exception) {

    error_log(
        '[Sport V3 PR Editor] '
            . $exception->getMessage()
    );

    $abort(
        500,
        'ไม่สามารถดำเนินการกับข่าวสารได้'
    );
}
