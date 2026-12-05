<?php

// หน้าที่: หน้าทดสอบฐานข้อมูล session และ CSRF สำหรับเครื่อง local
// การทำงาน: อนุญาตเฉพาะ localhost แล้วส่งข้อมูลให้ View ตรวจสอบ

declare(strict_types=1);


use App\Core\Database;

$remoteAddress = $_SERVER['REMOTE_ADDR'] ?? '';

if (!in_array($remoteAddress, ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('เปิดหน้าทดสอบได้จากเครื่องที่รัน XAMPP เท่านั้น');
}

try {
    require dirname(__DIR__) . '/app/bootstrap.php';

    $pdo = Database::connection();

    $databaseName = (string) $pdo
        ->query('SELECT DATABASE()')
        ->fetchColumn();

    // เก็บเลขไว้เพื่อตรวจว่า Session ต่อเนื่องหลังส่งฟอร์ม
    if (!isset($_SESSION['auth_check_marker'])) {
        $_SESSION['auth_check_marker'] = bin2hex(
            random_bytes(8)
        );
    }

    $sessionMarker = $_SESSION['auth_check_marker'];
    $submitted = $_SERVER['REQUEST_METHOD'] === 'POST';
    $csrfPassed = false;

    if ($submitted) {
        $csrfPassed = csrf_valid(
            post_string('csrf_token')
        );

        if (!$csrfPassed) {
            http_response_code(403);
        }
    }

    require BASE_PATH . '/app/Views/auth/check.php';
} catch (Throwable $exception) {
    error_log(
        '[Sport V3 Auth Check] '
            . $exception->getMessage()
    );

    http_response_code(500);

    exit('ทดสอบไม่สำเร็จ กรุณาตรวจ Apache error.log');
}
