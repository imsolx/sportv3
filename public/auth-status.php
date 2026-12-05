<?php

// หน้าที่: หน้าสถานะการเข้าสู่ระบบ
// การทำงาน: ตรวจผู้ใช้ปัจจุบันแล้วแสดง View หรือส่งไปหน้า login

declare(strict_types=1);

header('Cache-Control: no-store');

$bufferLevel = ob_get_level();

try {
    $auth = require dirname(__DIR__)
        . '/app/bootstrap-auth.php';

    $user = $auth->currentUser();

    if ($user === null) {
        header('Location: login.php');
        exit;
    }

    $data = [
        'title' => 'สถานะการเข้าสู่ระบบ',
        'user' => $user,
    ];

    ob_start();
    require BASE_PATH . '/app/Views/auth/status.php';
    $content = (string) ob_get_clean();

    require BASE_PATH . '/app/Views/layouts/guest.php';
} catch (Throwable $exception) {
    while (ob_get_level() > $bufferLevel) {
        ob_end_clean();
    }

    error_log(
        '[Sport V3 Auth] ' . $exception->getMessage()
    );

    http_response_code(500);

    exit('ตรวจการเข้าสู่ระบบไม่สำเร็จ '
        . 'กรุณาตรวจ Apache error.log');
}
