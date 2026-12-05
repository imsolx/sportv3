<?php

declare(strict_types=1);

/**
 * หน้าที่: ทางเข้าเว็บสำหรับหน้าเลือกโครงการ
 * การทำงาน: ตรวจสอบบัญชีและสิทธิ์เข้าถึงโครงการ
 * พร้อมส่งข้อมูลให้ Workspace Layout และ Header
 */

use App\Controllers\TournamentController;
use App\Services\AuthService;
use App\Services\TournamentService;

header('Cache-Control: no-store');
header('Content-Type: text/html; charset=UTF-8');

// รับเฉพาะ GET Request
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit('Method not allowed');
}

$bufferLevel = ob_get_level();

try {

    // โหลดบริการสำหรับพื้นที่โครงการ
    $service = require dirname(__DIR__)
        . '/app/bootstrap-tournaments.php';

    if (!$service instanceof TournamentService) {
        throw new RuntimeException(
            'bootstrap-tournaments.php must return TournamentService.'
        );
    }

    // ตรวจสอบสิทธิ์และอ่านรายการโครงการ
    $controller = new TournamentController($service);
    $data = $controller->handle();

    // Session ไม่ถูกต้องหรือยังไม่ได้เข้าสู่ระบบ
    if ($data['requires_login']) {
        header('Location: login.php', true, 302);
        exit;
    }

    // ค่าเริ่มต้นสำหรับกรณีที่ยังไม่ผ่านการตรวจสอบ
    $data['workspace_user'] = [];
    $data['workspace_header_enabled'] = false;

    $layout = 'guest.php';

    // เปิด Workspace เฉพาะเมื่อ Controller ไม่พบข้อผิดพลาด
    if ($data['error'] === '') {

        $auth = require BASE_PATH
            . '/app/bootstrap-auth.php';

        if (!$auth instanceof AuthService) {
            throw new RuntimeException(
                'bootstrap-auth.php must return AuthService.'
            );
        }

        // อ่านบัญชีจาก Session ที่ผ่านการตรวจสอบ
        $user = $auth->currentUser();

        if ($user === null) {
            header('Location: login.php', true, 302);
            exit;
        }

        // ตรวจสอบ Account Scope ก่อนเปิด Workspace
        if ($user['scope'] !== 'TOURNAMENT') {

            http_response_code(403);

            $data['tournaments'] = [];
            $data['error'] =
                'บัญชีนี้ไม่มีสิทธิ์เข้าพื้นที่โครงการ';
        } else {

            // ส่งเฉพาะข้อมูลที่ Header จำเป็นต้องใช้
            $data['workspace_user'] = [
                'display_name' => $user['display_name'],
                'email' => $user['email'],
            ];

            $data['workspace_header_enabled'] = true;

            $layout = 'workspace.php';
        }
    }

    // สร้างเนื้อหาจาก Tournament Index
    ob_start();

    require BASE_PATH
        . '/app/Views/tournaments/index.php';

    $content = (string) ob_get_clean();

    // แสดงผลผ่าน Layout ที่กำหนด
    require BASE_PATH
        . '/app/Views/layouts/' . $layout;
} catch (Throwable $exception) {

    // ล้าง Output ที่ค้างเมื่อเกิดข้อผิดพลาด
    while (ob_get_level() > $bufferLevel) {
        ob_end_clean();
    }

    error_log(
        '[Sport V3 Tournaments Page] '
            . $exception->getMessage()
    );

    http_response_code(500);

    header('Content-Type: text/plain; charset=UTF-8');

    exit('เปิดหน้าโครงการไม่สำเร็จ '
        . 'กรุณาตรวจ Apache error.log');
}
