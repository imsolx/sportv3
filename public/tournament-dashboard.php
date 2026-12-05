<?php

declare(strict_types=1);

/**
 * ทางเข้าเว็บสำหรับ Dashboard ของโครงการ
 * รับ tournament_id จาก URL แล้วให้ Controller ตรวจการเข้าถึง
 * ก่อนแสดงข้อมูลผ่าน View และ Layout
 */

use App\Controllers\TournamentDashboardController;
use App\Services\TournamentService;

header('Cache-Control: no-store');
header('Content-Type: text/html; charset=UTF-8');

// หน้านี้ใช้แสดงข้อมูล จึงรับเฉพาะ GET
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit('Method not allowed');
}

// รับเฉพาะค่าแบบข้อความ ส่วนรูปแบบรหัสจะตรวจใน Repository
$tournamentId = $_GET['tournament_id'] ?? '';

if (!is_string($tournamentId)) {
    $tournamentId = '';
}

$bufferLevel = ob_get_level();

try {
    // เตรียม Service สำหรับตรวจบัญชีและสมาชิกโครงการ
    $service = require dirname(__DIR__)
        . '/app/bootstrap-tournaments.php';

    if (!$service instanceof TournamentService) {
        throw new RuntimeException(
            'bootstrap-tournaments.php must return TournamentService.'
        );
    }

    // Controller ตรวจว่าผู้ใช้เข้าถึงโครงการนี้ได้หรือไม่
    $controller = new TournamentDashboardController(
        $service
    );

    $data = $controller->handle($tournamentId);

    // Session ใช้ไม่ได้ ให้กลับไปเข้าสู่ระบบ
    if ($data['requires_login']) {
        header('Location: login.php', true, 302);
        exit;
    }

    // View แสดงข้อมูล หรือข้อความผิดพลาดที่ Controller เตรียมไว้
    ob_start();

    require BASE_PATH
        . '/app/Views/tournaments/dashboard.php';

    $content = (string) ob_get_clean();

    require BASE_PATH
        . '/app/Views/layouts/guest.php';
} catch (Throwable $exception) {
    // ล้างเนื้อหาค้างก่อนแสดงข้อความผิดพลาด
    while (ob_get_level() > $bufferLevel) {
        ob_end_clean();
    }

    error_log(
        '[Sport V3 Tournament Dashboard] '
            . $exception->getMessage()
    );

    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');

    exit('เปิดหน้าโครงการไม่สำเร็จ '
        . 'กรุณาตรวจ Apache error.log');
}
