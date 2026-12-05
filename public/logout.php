<?php

// หน้าที่: ทางออกจากระบบ
// การทำงาน: รับ POST ที่ผ่าน CSRF แล้วล้างการเข้าสู่ระบบและกลับหน้า login

declare(strict_types=1);

use App\Services\AuthService;

header('Cache-Control: no-store');
header('Content-Type: text/plain; charset=UTF-8');

// ออกจากระบบผ่านแบบฟอร์ม POST เท่านั้น
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed');
}

try {
    $auth = require dirname(__DIR__)
        . '/app/bootstrap-auth.php';

    if (!$auth instanceof AuthService) {
        throw new RuntimeException(
            'bootstrap-auth.php must return AuthService.'
        );
    }

    // ตรวจว่าแบบฟอร์มมาจาก Session ปัจจุบัน
    if (!csrf_valid(post_string('csrf_token'))) {
        http_response_code(403);

        exit('แบบฟอร์มหมดอายุ '
            . 'กรุณาโหลดหน้าบัญชีใหม่แล้วลองอีกครั้ง');
    }

    $auth->logout();

    // กลับหน้า Login ด้วย GET หลังออกจากระบบ
    header('Location: login.php', true, 303);
    exit;
} catch (Throwable $exception) {
    error_log(
        '[Sport V3 Logout] '
            . $exception->getMessage()
    );

    http_response_code(500);

    exit('ออกจากระบบไม่สมบูรณ์ '
        . 'กรุณาตรวจ Apache error.log');
}
