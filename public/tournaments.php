<?php

declare(strict_types=1);

/**
 * ทางเข้าเว็บสำหรับหน้าเลือกโครงการ
 * ตรวจบัญชีผ่าน TournamentService และ Controller
 * แล้วแสดงเฉพาะโครงการที่ผู้ใช้ได้รับมอบหมาย
 */

use App\Controllers\TournamentController;
use App\Services\TournamentService;

header('Cache-Control: no-store');
header('Content-Type: text/html; charset=UTF-8');

// หน้านี้ใช้แสดงรายการ จึงรับเฉพาะ GET
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit('Method not allowed');
}

$bufferLevel = ob_get_level();

try {
    // โหลด Service ที่เชื่อมระบบบัญชีกับ Repository แล้ว
    $service = require dirname(__DIR__)
        . '/app/bootstrap-tournaments.php';

    if (!$service instanceof TournamentService) {
        throw new RuntimeException(
            'bootstrap-tournaments.php must return TournamentService.'
        );
    }

    // ให้ Controller เตรียมรายการโครงการและผลตรวจบัญชี
    $controller = new TournamentController($service);
    $data = $controller->handle();

    // ยังไม่ได้เข้าสู่ระบบ หรือ Session ใช้งานไม่ได้
    if ($data['requires_login']) {
        header('Location: login.php', true, 302);
        exit;
    }

    // เก็บเนื้อหาจาก View เพื่อนำไปแสดงใน Layout
    ob_start();

    require BASE_PATH
        . '/app/Views/tournaments/index.php';

    $content = (string) ob_get_clean();

    require BASE_PATH
        . '/app/Views/layouts/guest.php';
} catch (Throwable $exception) {
    // ไม่ส่ง HTML ที่แสดงค้างเมื่อเกิดข้อผิดพลาด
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
