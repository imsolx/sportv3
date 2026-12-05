<?php

declare(strict_types=1);

/**
 * ทางเข้าเว็บสำหรับเข้าสู่ระบบ
 * ตรวจ Session เดิม หรือรับแบบฟอร์มผ่านระบบ Rate Limit
 * แล้วส่งผู้ใช้ไปพื้นที่ระบบกลางหรือหน้าเลือกโครงการ
 */

use App\Controllers\LoginController;
use App\Services\AuthService;
use App\Services\LoginRateLimitService;

header('Cache-Control: no-store');

// รับเฉพาะการเปิดหน้าและการส่งแบบฟอร์ม
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Method not allowed');
}

// เลือกหน้าปลายทางจากระดับบัญชีที่อ่านจากฐานข้อมูล
$redirectToAccountArea = static function (
    array $user,
    int $statusCode = 302
): void {
    $destination = match ($user['scope'] ?? null) {
        'SYSTEM' => 'system-dashboard.php',
        'TOURNAMENT' => 'tournaments.php',
        default => throw new RuntimeException(
            'Unsupported account scope.'
        ),
    };

    header('Location: ' . $destination, true, $statusCode);
    exit;
};

$bufferLevel = ob_get_level();

try {
    // ตรวจว่ามี Session ที่ยังใช้งานได้หรือไม่
    $auth = require dirname(__DIR__)
        . '/app/bootstrap-auth.php';

    if (!$auth instanceof AuthService) {
        throw new RuntimeException(
            'bootstrap-auth.php must return AuthService.'
        );
    }

    $user = $auth->currentUser();

    if ($user !== null) {
        $redirectToAccountArea($user);
    }

    // เตรียมระบบ Login ที่ตรวจการระงับก่อนตรวจรหัสผ่าน
    $loginService = require BASE_PATH
        . '/app/bootstrap-login.php';

    if (!$loginService instanceof LoginRateLimitService) {
        throw new RuntimeException(
            'bootstrap-login.php must return LoginRateLimitService.'
        );
    }

    $controller = new LoginController($loginService);
    $data = $controller->handle();

    // หลัง Login สำเร็จ ยืนยัน Session ก่อนส่งต่อ
    if ($data['success']) {
        $user = $auth->currentUser();

        if ($user === null) {
            throw new RuntimeException(
                'Authenticated session could not be verified.'
            );
        }

        $redirectToAccountArea($user, 303);
    }

    // แสดงแบบฟอร์มผ่าน View และ Layout เดิม
    ob_start();

    require BASE_PATH . '/app/Views/auth/login.php';

    $content = (string) ob_get_clean();

    require BASE_PATH . '/app/Views/layouts/guest.php';
} catch (Throwable $exception) {
    while (ob_get_level() > $bufferLevel) {
        ob_end_clean();
    }

    error_log(
        '[Sport V3 Login] ' . $exception->getMessage()
    );

    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');

    exit('เปิดหน้าเข้าสู่ระบบไม่สำเร็จ '
        . 'กรุณาตรวจ Apache error.log');
}
