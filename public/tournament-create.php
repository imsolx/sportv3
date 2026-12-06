<?php

declare(strict_types=1);

/**
 * หน้าที่: ทางเข้าเว็บสำหรับสร้างทัวร์นาเมนท์
 * การทำงาน:
 * - รับ GET และ POST Request
 * - เชื่อม Controller และ Service
 * - จัดการ HTTP Response และ Redirect
 * - แสดงฟอร์มผ่าน Workspace Layout
 */

use App\Controllers\TournamentCreateController;
use App\Services\AuthService;
use App\Services\TournamentService;


// ==========================================
// 1. กำหนด HTTP Response Headers
// ==========================================

header('Cache-Control: no-store');
header('Content-Type: text/html; charset=UTF-8');

$method = $_SERVER['REQUEST_METHOD'] ?? '';

if (!in_array($method, ['GET', 'POST'], true)) {

    header('Allow: GET, POST');

    http_response_code(405);

    exit('Method not allowed');
}


// ==========================================
// 2. เตรียม Output Buffer
// ==========================================

$bufferLevel = ob_get_level();

try {

    // ======================================
    // 3. โหลด Tournament Service
    // ======================================

    $service = require dirname(__DIR__)
        . '/app/bootstrap-tournaments.php';

    if (!$service instanceof TournamentService) {

        throw new RuntimeException(
            'bootstrap-tournaments.php must return TournamentService.'
        );
    }


    // ======================================
    // 4. ประมวลผล Request ผ่าน Controller
    // ======================================

    $controller = new TournamentCreateController(
        $service
    );

    $data = $controller->handle();


    // ======================================
    // 5. Redirect เมื่อยังไม่เข้าสู่ระบบ
    // ======================================

    if ($data['requires_login']) {

        session_write_close();

        header(
            'Location: login.php',
            true,
            $method === 'POST' ? 303 : 302
        );

        exit;
    }


    // ======================================
    // 6. Redirect เมื่อสร้างโครงการสำเร็จ
    // ======================================

    if ($data['success']) {

        $tournamentId =
            (string) $data['tournament_id'];

        if (
            !ctype_digit($tournamentId)
            || ltrim($tournamentId, '0') === ''
        ) {

            throw new RuntimeException(
                'Invalid tournament ID returned.'
            );
        }

        session_write_close();

        // Post/Redirect/Get
        header(
            'Location: tournament-dashboard.php'
                . '?tournament_id='
                . rawurlencode($tournamentId),
            true,
            303
        );

        exit;
    }


    // ======================================
    // 7. เตรียมข้อมูล Workspace Layout
    // ======================================

    $data['workspace_user'] = [];

    $data['workspace_header_enabled'] = false;

    $layout = 'guest.php';

    // ไม่เรียกฐานข้อมูลซ้ำเมื่อระบบขัดข้อง
    if ($data['http_status'] !== 500) {

        $auth = require BASE_PATH
            . '/app/bootstrap-auth.php';

        if (!$auth instanceof AuthService) {

            throw new RuntimeException(
                'bootstrap-auth.php must return AuthService.'
            );
        }

        $user = $auth->currentUser();

        if ($user === null) {

            session_write_close();

            header(
                'Location: login.php',
                true,
                $method === 'POST' ? 303 : 302
            );

            exit;
        }

        // เปิด Workspace เฉพาะบัญชีระดับโครงการ
        if ($user['scope'] === 'TOURNAMENT') {

            $data['workspace_user'] = [

                'display_name' =>
                (string) $user['display_name'],

                'email' =>
                (string) $user['email'],

            ];

            $data['workspace_header_enabled'] = true;

            $layout = 'workspace.php';
        } else {

            $data['http_status'] = 403;

            $data['can_create'] = false;

            $data['show_form'] = false;

            $data['error'] =
                'บัญชีนี้ไม่มีสิทธิ์สร้างทัวร์นาเมนท์';
        }
    }


    // ======================================
    // 8. กำหนด HTTP Status
    // ======================================

    http_response_code(
        (int) $data['http_status']
    );


    // ======================================
    // 9. Render Tournament Create View
    // ======================================

    ob_start();

    require BASE_PATH
        . '/app/Views/tournaments/create.php';

    $content = (string) ob_get_clean();


    // ======================================
    // 10. Render Layout
    // ======================================

    ob_start();

    require BASE_PATH
        . '/app/Views/layouts/' . $layout;

    $html = (string) ob_get_clean();

    echo $html;
} catch (Throwable $exception) {

    // ล้าง Output ที่ค้างอยู่
    while (ob_get_level() > $bufferLevel) {

        ob_end_clean();
    }

    // บันทึกรายละเอียดไว้ใน Server Log
    error_log(
        '[Sport V3 Tournament Create Page] '
            . $exception->getMessage()
    );

    http_response_code(500);

    header(
        'Content-Type: text/plain; charset=UTF-8'
    );

    exit('ไม่สามารถยืนยันผลการสร้างทัวร์นาเมนท์ได้ '
        . 'กรุณาตรวจสอบรายการโครงการก่อนลองใหม่');
}
