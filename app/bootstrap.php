<?php

// หน้าที่: เตรียมส่วนพื้นฐานของแอป
// การทำงาน: กำหนด BASE_PATH โหลดคลาสและ helper แล้วเริ่ม session

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

spl_autoload_register(function (string $class): void {
    $prefix = 'App\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relativeClass = substr($class, strlen($prefix));

    $file = BASE_PATH . '/app/'
        . str_replace('\\', '/', $relativeClass)
        . '.php';

    if (!is_file($file)) {
        throw new RuntimeException(
            'Autoload file not found: ' . $file
        );
    }

    require_once $file;
});

require_once BASE_PATH . '/app/Support/helpers.php';

\App\Core\Session::start();

if (
    isset($_SESSION['role_preview'])
    && !in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)
    && !in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), ['role-preview.php', 'logout.php'], true)
) {
    http_response_code(403);
    header('Cache-Control: no-store');
    header('Content-Type: text/plain; charset=UTF-8');
    exit('โหมดทดสอบบทบาทเปิดให้อ่านข้อมูลเท่านั้น');
}
