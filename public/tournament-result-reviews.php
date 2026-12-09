<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\PermissionRepository;
use App\Repositories\TournamentRepository;
use App\Repositories\TournamentResultReviewRepository;
use App\Services\NavigationService;
use App\Services\TournamentResultReviewService;

/**
 * Result Review Management — HTTP Endpoint
 *
 * - GET: อ่านรายการและรายละเอียดผลการแข่งขัน
 * - POST: APPROVE / REJECT / REQUEST_CHANGES
 * - ตรวจ Session และ CSRF
 * - รองรับ Pagination, Flash Message และ PRG
 * - รักษา Result Version และ Dashboard Layout
 */


// ==========================================
// 1. HTTP Security Headers
// ==========================================

header('Cache-Control: private, no-store');

header('X-Content-Type-Options: nosniff');

header('Content-Type: text/html; charset=UTF-8');


// ==========================================
// 2. Request Method
// ==========================================

$method = $_SERVER['REQUEST_METHOD'] ?? '';

if (!in_array($method, ['GET', 'POST'], true)) {

    header('Allow: GET, POST');

    http_response_code(405);

    exit('ไม่รองรับคำขอประเภทนี้');
}


// ==========================================
// 3. Request Parameters
// ==========================================

$tid = $_GET['tournament_id'] ?? null;

$resultId = $_GET['result_id'] ?? null;

$pageInput = $_GET['page'] ?? '1';


// ตรวจสอบ BIGINT UNSIGNED

$validId = static function (mixed $value): bool {

    return is_string($value)

        && preg_match(
            '/\A[1-9][0-9]{0,19}\z/',
            $value
        ) === 1

        && (
            strlen($value) < 20

            || strcmp(
                $value,
                '18446744073709551615'
            ) <= 0
        );
};


if (
    !$validId($tid)

    || (
        $resultId !== null
        && !$validId($resultId)
    )
) {

    http_response_code(404);

    exit('ไม่พบข้อมูลที่ต้องการ');
}


// POST ต้องระบุผลการแข่งขัน

if ($method === 'POST' && $resultId === null) {

    http_response_code(422);

    exit('กรุณาเลือกผลการแข่งขัน');
}


// ตรวจ Pagination ก่อนดำเนินการ POST

if (
    !is_string($pageInput)

    || preg_match(
        '/\A[1-9][0-9]{0,5}\z/',
        $pageInput
    ) !== 1

    || (int) $pageInput > 100000
) {

    http_response_code(422);

    exit('หมายเลขหน้าไม่ถูกต้อง');
}

$page = (int) $pageInput;


// ==========================================
// 4. URL Builder
// ==========================================

$makeUrl = static function (
    ?string $selectedId = null,
    int $selectedPage = 1
) use ($tid): string {

    $params = [

        'tournament_id' => $tid,

        'page' => $selectedPage,
    ];

    if ($selectedId !== null) {

        $params['result_id'] = $selectedId;
    }

    return 'tournament-result-reviews.php?'

        . http_build_query($params);
};

$currentUrl = $makeUrl(
    $resultId,
    $page
);


// ==========================================
// 5. Output Buffer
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
    // 6. Application Bootstrap
    // ======================================

    $auth = require dirname(__DIR__)

        . '/app/bootstrap-auth.php';

    $pdo = Database::connection();

    $permissions = new PermissionRepository(
        $pdo
    );


    // ======================================
    // 7. Dependency Assembly
    // ======================================

    $service = new TournamentResultReviewService(

        $auth,

        new TournamentRepository($pdo),

        $permissions,

        new TournamentResultReviewRepository($pdo)
    );


    // ======================================
    // 8. Response State
    // ======================================

    $status = 200;

    $error = '';

    $conflict = false;

    $noticeKey = 'tournament_result_review_notice';


    // ======================================
    // 9. POST — Execute Result Review
    // ======================================

    if ($method === 'POST') {

        // 9.1 Authentication

        $user = $auth->currentUser();

        if ($user === null) {

            throw new DomainException(
                'กรุณาเข้าสู่ระบบ',
                401
            );
        }


        // 9.3 Request Size Protection

        if (post_body_too_large()) {

            throw new DomainException(
                'ข้อมูลมีขนาดเกินกำหนด',
                413
            );
        }


        // 9.4 CSRF Protection

        $token = $_POST['csrf_token'] ?? null;

        if (
            !is_string($token)

            || !csrf_valid($token)
        ) {

            throw new DomainException(
                'คำขอไม่ถูกต้อง กรุณาโหลดหน้าใหม่',
                403
            );
        }


        try {

            // 9.5 Execute Review Transaction
            // Service และ Repository ตรวจสิทธิ์ซ้ำ

            $result = $service->reviewForCurrentUser(

                $tid,

                $resultId,

                $_POST
            );
            $reviewedUrl = $makeUrl((string) $result['result_id'], $page);


            // 9.6 Flash Message
            // ผูกกับบัญชีและรายการผลที่ตรวจสอบ

            $_SESSION[$noticeKey] = [

                'user_id' =>
                (string) $user['user_id'],

                'url' => $reviewedUrl,

                'message' => $result['message'],
            ];


            // 9.7 Post / Redirect / Get

            $clearOutput();

            header(

                'Location: ' . $reviewedUrl,

                true,

                303
            );

            exit;
        } catch (DomainException $e) {

            if (
                !in_array(
                    $e->getCode(),
                    [409, 422],
                    true
                )
            ) {

                throw $e;
            }

            // แสดง Error ในหน้าเดิม

            $status = $e->getCode();

            $error = $e->getMessage();

            $conflict = $status === 409;
        }
    }


    // ======================================
    // 10. GET / Validation Error
    // ======================================

    // อ่านข้อมูลล่าสุดและตรวจสิทธิ์อีกครั้ง

    $data = $service->get(

        $tid,

        $resultId,

        $page
    );


    // ======================================
    // 11. Prepare Dashboard Context
    // ======================================

    $data['title'] = 'ตรวจสอบผลการแข่งขัน';

    $data['active_menu'] = 'results-review';

    $data['notice'] = '';

    // กำหนด Error หลัง Render Header / Sidebar

    $data['error'] = '';

    $data['http_status'] = $status;

    $data['conflict'] = $conflict;

    $data['csrf_token'] = csrf_token();

    $data['form_input'] = null;

    $data['dashboard_navigation_enabled'] = true;


    // ======================================
    // 12. Restore Validation Input
    // ======================================

    if (
        $method === 'POST'

        && in_array(
            $status,
            [409, 422],
            true
        )
    ) {

        $postedDecision =
            $_POST['decision'] ?? null;

        $postedComment =
            $_POST['comment'] ?? '';

        $postedVersion =
            $_POST['result_version'] ?? null;


        // คืนค่าเฉพาะข้อมูลที่ปลอดภัยต่อการแสดงผล
        // View ต้อง Escape ด้วย e() อีกครั้ง

        $safeDecision =

            is_string($postedDecision)

            && in_array(

                $postedDecision,

                [
                    'APPROVE',
                    'REJECT',
                    'REQUEST_CHANGES',
                    'CORRECT_AND_APPROVE',
                    'EMERGENCY_CORRECT_AND_APPROVE',
                ],

                true
            )

            ? $postedDecision

            : '';


        $safeComment =

            is_string($postedComment)

            && strlen($postedComment) <= 4000

            && preg_match(
                '//u',
                $postedComment
            ) === 1

            ? $postedComment

            : '';


        $safeVersion =

            is_string($postedVersion)

            && strlen($postedVersion) <= 32

            ? $postedVersion

            : '';


        $data['form_input'] = [

            'decision' => $safeDecision,

            'comment' => $safeComment,

            'result_version' => $safeVersion,
            'scores' => in_array($safeDecision, ['CORRECT_AND_APPROVE', 'EMERGENCY_CORRECT_AND_APPROVE'], true)
                && is_array($_POST['scores'] ?? null)
                ? $_POST['scores']
                : [],
        ];


        // ห้ามใช้ Version ล่าสุดแทน Version
        // ที่ผู้ตรวจสอบส่งมาจากฟอร์มเดิม

        $versionMatches =

            is_string($postedVersion)

            && $postedVersion === (
                $data['result_version'] ?? null
            );


        if (
            $status === 409
            || !$versionMatches
        ) {

            $data['conflict'] = true;

            $data['can_review'] = false;

            $data['can_approve'] = false;

            $data['can_reject'] = false;

            $data['can_request_changes'] = false;

            $data['allowed_decisions'] = [];


            // ปิด Permission ที่อยู่ใน Detail ด้วย

            if (
                is_array(
                    $data['selected_result'] ?? null
                )
            ) {

                $data['selected_result']['can_review'] =
                    false;

                $data['selected_result']['can_approve'] =
                    false;
            }
        }
    }


    // ======================================
    // 13. Consume Flash Message
    // ======================================

    $notice = $_SESSION[$noticeKey] ?? null;

    if (
        $method === 'GET'

        && is_array($notice)

        && ($notice['url'] ?? '') === $currentUrl

        && ($notice['user_id'] ?? '') ===
        (string) $data['user']['user_id']
    ) {

        $data['notice'] =
            (string) ($notice['message'] ?? '');

        unset($_SESSION[$noticeKey]);
    }


    // ======================================
    // 14. Prepare Page URLs
    // ======================================

    $data['page_url'] = $makeUrl();

    $data['list_url'] = $makeUrl(
        null,
        $page
    );

    $data['form_url'] = $currentUrl;

    $data['reload_url'] = $currentUrl;
    $revisionDetail = $data['selected_result'] ?? [];
    foreach (['source', 'replacement'] as $relatedRevision) {
        $relatedId = $revisionDetail[$relatedRevision . '_revision_id'] ?? null;
        $data[$relatedRevision . '_revision_url'] = $relatedId === null ? null : $makeUrl($relatedId, $page);
    }


    $data['previous_url'] = $page > 1

        ? $makeUrl(
            null,
            $page - 1
        )

        : null;


    $data['next_url'] =

        $data['has_more']

        && $page < 100000

        ? $makeUrl(
            null,
            $page + 1
        )

        : null;


    // URL ของผลการแข่งขันแต่ละรายการ

    foreach ($data['results'] as $index => $row) {

        $data['results'][$index]['detail_url'] =

            $makeUrl(

                (string) $row['result_id'],

                $page
            );
    }


    // ======================================
    // 15. Dashboard User
    // ======================================

    $data['dashboard_user'] = [

        'display_name' =>
        $data['user']['display_name'],

        'email' =>
        $data['user']['email'],
    ];


    // ======================================
    // 16. Permission-based Navigation
    // ======================================

    $config = require BASE_PATH

        . '/config/navigation.php';


    $navigation = new NavigationService(

        $permissions
    );


    $data['dashboard_menus'] =

        $navigation->getTournamentMenus(

            (string) $data['user']['user_id'],

            $tid,

            $config[$data['role_code']] ?? []
        );


    // ======================================
    // 17. Render Dashboard Header
    // ======================================

    ob_start();

    require BASE_PATH

        . '/app/Views/components/dashboard-header.php';

    $dashboardHeader =
        (string) ob_get_clean();


    // ======================================
    // 18. Render Dashboard Sidebar
    // ======================================

    ob_start();

    require BASE_PATH

        . '/app/Views/components/dashboard-sidebar.php';

    $dashboardSidebar =
        (string) ob_get_clean();


    // Header / Sidebar ต้อง Render ก่อน
    // กำหนด Form Error ตาม Architecture เดิม

    $data['error'] = $error;


    // ======================================
    // 19. Render Result Review View
    // ======================================

    $viewPath = BASE_PATH

        . '/app/Views/tournaments/result-reviews.php';

    ob_start();


    if (is_file($viewPath)) {

        if (!is_readable($viewPath)) {

            throw new RuntimeException(
                'Result review view unavailable.'
            );
        }

        require $viewPath;
    } else {

        // Temporary Read-only View
        // ใช้ตรวจการเชื่อมข้อมูลก่อนสร้าง File 04

?>

        <section class="min-w-0 space-y-4">

            <h1 class="text-page-title font-semibold">

                ตรวจสอบผลการแข่งขัน

            </h1>

            <?php if ($data['notice'] !== ''): ?>

                <p role="status"
                    class="rounded-card bg-success-soft
                           p-3 text-menu text-success">

                    <?= e($data['notice']) ?>

                </p>

            <?php endif; ?>


            <?php if ($data['error'] !== ''): ?>

                <div role="alert"
                    class="rounded-card bg-danger-soft
                           p-3 text-menu text-danger">

                    <p><?= e($data['error']) ?></p>

                    <?php if ($data['conflict']): ?>

                        <a href="<?= e($currentUrl) ?>"
                            class="underline">

                            โหลดข้อมูลล่าสุด

                        </a>

                    <?php endif; ?>

                </div>

            <?php endif; ?>


            <div class="rounded-card border
                        border-border p-4">

                <p class="text-menu text-muted">

                    เชื่อมต่อ Result Review สำเร็จ
                    อยู่ระหว่างพัฒนาหน้าตรวจสอบผล

                </p>

            </div>


            <div class="overflow-hidden rounded-card
                        border border-border">

                <?php if ($data['results'] === []): ?>

                    <p class="p-4 text-menu text-muted">

                        ยังไม่มีผลการแข่งขันในหน้านี้

                    </p>

                <?php else: ?>

                    <?php foreach (
                        $data['results'] as $row
                    ): ?>

                        <a href="<?= e(
                                        $row['detail_url']
                                    ) ?>"

                            class="flex items-center
                                   justify-between gap-3
                                   border-b border-border
                                   p-4 last:border-b-0
                                   hover:bg-background">

                            <div class="min-w-0">

                                <p class="font-medium">

                                    <?= e(
                                        $row['sport_name']
                                    ) ?>

                                </p>

                                <p class="text-caption text-muted">

                                    <?= e(
                                        $row['match_code']
                                    ) ?>

                                    · Revision

                                    <?= e(
                                        (string) $row['revision_no']
                                    ) ?>

                                </p>

                            </div>

                            <span class="text-caption">

                                <?= e($row['status']) ?>

                            </span>

                        </a>

                    <?php endforeach; ?>

                <?php endif; ?>

            </div>


            <div class="flex items-center
                        justify-between gap-3
                        text-menu">

                <div>

                    <?php if (
                        $data['previous_url'] !== null
                    ): ?>

                        <a href="<?= e(
                                        $data['previous_url']
                                    ) ?>">

                            หน้าก่อนหน้า

                        </a>

                    <?php endif; ?>

                </div>

                <span>หน้า <?= $page ?></span>

                <div>

                    <?php if (
                        $data['next_url'] !== null
                    ): ?>

                        <a href="<?= e(
                                        $data['next_url']
                                    ) ?>">

                            หน้าถัดไป

                        </a>

                    <?php endif; ?>

                </div>

            </div>


            <?php if (
                $data['selected_result'] !== null
            ): ?>

                <section class="space-y-2
                                rounded-card border
                                border-border p-4">

                    <h2 class="text-card-title
                               font-semibold">

                        รายละเอียดผลการแข่งขัน

                    </h2>

                    <p class="text-menu">

                        <?= e(
                            $data['selected_result']['context']['match_code']
                        ) ?>

                    </p>

                    <p class="text-caption text-muted">

                        <?= e(
                            $data['selected_result']['result']['status']
                        ) ?>

                    </p>

                    <p class="text-caption text-muted">

                        ส่วนอนุมัติและส่งกลับแก้ไข
                        จะเปิดใช้งานใน View ถัดไป

                    </p>

                </section>

            <?php endif; ?>

        </section>

<?php

    }


    $content = (string) ob_get_clean();


    // ======================================
    // 20. Render Dashboard Layout
    // ======================================

    $clearOutput();

    ob_start();

    require BASE_PATH

        . '/app/Views/layouts/dashboard.php';

    $html = (string) ob_get_clean();

    http_response_code($status);

    echo $html;


    // ======================================
    // 21. Domain Error Handling
    // ======================================

} catch (DomainException $e) {

    $clearOutput();

    if ($e->getCode() === 401) {

        header(
            'Location: login.php',
            true,
            303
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

        error_log(
            '[TournamentResultReview] DomainException'
        );

        echo 'เกิดข้อผิดพลาดภายในระบบ';
    } else {

        echo htmlspecialchars(

            $e->getMessage(),

            ENT_QUOTES | ENT_SUBSTITUTE,

            'UTF-8'
        );
    }


    // ======================================
    // 22. Unexpected Error Handling
    // ======================================

} catch (Throwable $e) {

    $clearOutput();

    error_log(

        '[TournamentResultReview] '

            . get_class($e)

            . ' Code: '

            . $e->getCode()
    );

    http_response_code(500);

    echo 'ไม่สามารถเปิดหน้าตรวจสอบผลการแข่งขันได้';
}
