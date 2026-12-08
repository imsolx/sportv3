<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\PermissionRepository;
use App\Repositories\TournamentRepository;
use App\Repositories\TournamentResultRepository;
use App\Services\NavigationService;
use App\Services\TournamentResultService;

/**
 * Phase 3.8.1 — Result Management
 *
 * หน้าที่:
 * - รับ HTTP Request สำหรับหน้าบันทึกผล
 * - ประกอบ Service และ Repository
 * - ตรวจสอบสิทธิ์ผ่าน Result Service
 * - เตรียม Navigation และ Dashboard Layout
 * - จัดการ HTTP Error
 *
 * Phase นี้รองรับ GET เท่านั้น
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

if ($method !== 'GET') {

    header('Allow: GET');

    http_response_code(405);

    exit('ไม่รองรับคำขอประเภทนี้');
}


// ==========================================
// 3. Request Parameters
// ==========================================

$tid = $_GET['tournament_id'] ?? null;

$sid = $_GET['tournament_sport_id'] ?? null;

$mid = $_GET['match_id'] ?? null;


// ==========================================
// 4. Output Buffer
// ==========================================

$level = ob_get_level();

ob_start();

$clearOutput = static function () use ($level): void {

    while (ob_get_level() > $level) {

        ob_end_clean();
    }
};


// ==========================================
// 5. Application Bootstrap
// ==========================================

try {

    $auth = require dirname(__DIR__)
        . '/app/bootstrap-auth.php';

    $pdo = Database::connection();


    // ======================================
    // 6. Dependency Assembly
    // ======================================

    $service = new TournamentResultService(

        $auth,

        new TournamentRepository($pdo),

        new TournamentResultRepository($pdo)
    );


    // ======================================
    // 7. Read Result Entry Context
    // ======================================

    $data = $service->get(
        $tid,
        $sid,
        $mid
    );


    // ======================================
    // 8. Prepare Dashboard Data
    // ======================================

    $data['title'] = 'บันทึกผลการแข่งขัน';

    $data['notice'] = '';

    $data['error'] = '';

    $data['http_status'] = 200;

    $data['dashboard_navigation_enabled'] = true;


    // ใช้เมนูเดิมจนกว่า Result Navigation
    // จะพร้อมใช้งาน

    $data['active_menu'] =

        $data['role_code'] === 'MATCH_OFFICIAL'

        ? 'assigned-matches'

        : 'competitions';


    // ข้อมูลผู้ใช้งานสำหรับ Header

    $data['dashboard_user'] = [

        'display_name' =>
        $data['user']['display_name'],

        'email' =>
        $data['user']['email'],

    ];


    // ======================================
    // 9. Permission-based Navigation
    // ======================================

    $config = require BASE_PATH
        . '/config/navigation.php';

    $navigation = new NavigationService(

        new PermissionRepository($pdo)
    );

    $data['dashboard_menus'] =

        $navigation->getTournamentMenus(

            (string) $data['user']['user_id'],

            (string) $data['tournament']['tournament_id'],

            $config[$data['role_code']] ?? []

        );


    // ======================================
    // 10. Prepare Page URLs
    // ======================================

    $formUrl = 'tournament-results.php?'

        . http_build_query([

            'tournament_id' =>
            $data['tournament']['tournament_id'],

            'tournament_sport_id' =>
            $data['selected_sport_id'],

            'match_id' =>
            $data['selected_match_id'],

        ]);


    $backUrl = 'tournament-competitions.php?'

        . http_build_query([

            'tournament_id' =>
            $data['tournament']['tournament_id'],

            'tournament_sport_id' =>
            $data['selected_sport_id'],

        ]);


    $data['form_url'] = $formUrl;

    $data['back_url'] = $backUrl;


    // ======================================
    // 11. Render Dashboard Header
    // ======================================

    ob_start();

    require BASE_PATH
        . '/app/Views/components/dashboard-header.php';

    $dashboardHeader = (string) ob_get_clean();


    // ======================================
    // 12. Render Dashboard Sidebar
    // ======================================

    ob_start();

    require BASE_PATH
        . '/app/Views/components/dashboard-sidebar.php';

    $dashboardSidebar = (string) ob_get_clean();


    // ======================================
    // 13. Render Result Entry View
    // ======================================

    $viewPath = BASE_PATH
        . '/app/Views/tournaments/result-entry.php';

    ob_start();

    if (is_file($viewPath)) {

        if (!is_readable($viewPath)) {

            throw new RuntimeException(
                'Result entry view unavailable.'
            );
        }

        require $viewPath;
    } else {

        // Temporary View
        // ใช้ตรวจสอบ Endpoint ก่อนสร้าง File 04

?>

        <section class="min-w-0 space-y-4">

            <a
                href="<?= e($backUrl) ?>"
                class="inline-flex items-center gap-2
                       text-menu text-muted">

                <i class="fa-solid fa-arrow-left"
                    aria-hidden="true"></i>

                กลับหน้าการแข่งขัน

            </a>

            <h1 class="text-page-title font-semibold">

                บันทึกผลการแข่งขัน

            </h1>

            <div class="space-y-2 rounded-card
                        border border-border p-4">

                <h2 class="text-card-title font-semibold">

                    <?= e($data['context']['sport_name']) ?>

                </h2>

                <p class="text-menu">

                    แมตช์:
                    <?= e($data['context']['match_code']) ?>

                </p>

                <p class="text-menu text-muted">

                    เชื่อมต่อ Result Management สำเร็จ
                    อยู่ระหว่างพัฒนาหน้าบันทึกผลการแข่งขัน

                </p>

            </div>

        </section>

<?php
    }

    $content = (string) ob_get_clean();


    // ======================================
    // 14. Render Main Dashboard Layout
    // ======================================

    $clearOutput();

    ob_start();

    require BASE_PATH
        . '/app/Views/layouts/dashboard.php';

    $html = (string) ob_get_clean();

    http_response_code(200);

    echo $html;


    // ==========================================
    // 15. Domain Error Handling
    // ==========================================

} catch (DomainException $e) {

    $clearOutput();


    // Session หมดอายุหรือยังไม่ Login

    if ($e->getCode() === 401) {

        header('Location: login.php', true, 303);

        exit;
    }


    // รองรับเฉพาะ HTTP Error ที่กำหนด

    $code = in_array(

        $e->getCode(),

        [403, 404, 409, 422],

        true

    ) ? $e->getCode() : 500;


    http_response_code($code);

    if ($code === 500) {

        error_log(
            '[TournamentResult] DomainException'
        );

        echo 'เกิดข้อผิดพลาดภายในระบบ';
    } else {

        echo htmlspecialchars(

            $e->getMessage(),

            ENT_QUOTES | ENT_SUBSTITUTE,

            'UTF-8'

        );
    }


    // ==========================================
    // 16. Unexpected Error Handling
    // ==========================================

} catch (Throwable $e) {

    $clearOutput();

    error_log(

        '[TournamentResult] '

            . get_class($e)

            . ' Code: '

            . $e->getCode()
    );

    http_response_code(500);

    echo 'ไม่สามารถเปิดหน้าบันทึกผลการแข่งขันได้';
}
