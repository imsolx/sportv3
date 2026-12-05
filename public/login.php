<?php

declare(strict_types=1);

/**
 * หน้าที่: ทางเข้าเว็บสำหรับเข้าสู่ระบบ
 * การทำงาน: ตรวจสอบ Session และประมวลผล Login
 * รองรับ Post/Redirect/Get เพื่อป้องกันการส่งฟอร์มซ้ำ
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

// เลือกหน้าปลายทางตามระดับบัญชี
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

    // โหลด Authentication และเริ่ม Session
    $auth = require dirname(__DIR__)
        . '/app/bootstrap-auth.php';

    if (!$auth instanceof AuthService) {
        throw new RuntimeException(
            'bootstrap-auth.php must return AuthService.'
        );
    }

    // ตรวจสอบ Session เดิม
    $user = $auth->currentUser();

    if ($user !== null) {
        unset($_SESSION['login_flash']);

        $redirectToAccountArea(
            $user,
            $_SERVER['REQUEST_METHOD'] === 'POST' ? 303 : 302
        );
    }

    // โหลดระบบ Login และ Rate Limit
    $loginService = require BASE_PATH
        . '/app/bootstrap-login.php';

    if (!$loginService instanceof LoginRateLimitService) {
        throw new RuntimeException(
            'bootstrap-login.php must return LoginRateLimitService.'
        );
    }

    $controller = new LoginController($loginService);
    $data = $controller->handle();

    // เข้าสู่ระบบสำเร็จ
    if ($data['success']) {
        $user = $auth->currentUser();

        if ($user === null) {
            throw new RuntimeException(
                'Authenticated session could not be verified.'
            );
        }

        unset($_SESSION['login_flash']);

        $redirectToAccountArea($user, 303);
    }

    // PRG: เมื่อ Login ไม่สำเร็จ ให้ Redirect กลับหน้า Login
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        // เก็บเฉพาะข้อมูลที่จำเป็น ห้ามเก็บรหัสผ่าน
        $_SESSION['login_flash'] = [
            'email' => $data['email'],
            'error' => $data['error'],
        ];

        session_write_close();

        header('Location: login.php', true, 303);
        exit;
    }

    // GET: อ่าน Flash Message และลบหลังเรียกใช้งาน
    $flash = $_SESSION['login_flash'] ?? null;

    unset($_SESSION['login_flash']);

    if (is_array($flash)) {
        $data['email'] = $flash['email'] ?? '';
        $data['error'] = $flash['error'] ?? '';
    }

    // แสดงหน้า Login ผ่าน View และ Layout เดิม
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
