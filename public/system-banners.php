<?php

declare(strict_types=1);

$bufferLevel = ob_get_level();
try {
    $controller = require dirname(__DIR__) . '/app/bootstrap-cms-banners.php';
    $controller->manage();
} catch (Throwable $error) {
    while (ob_get_level() > $bufferLevel) {
        ob_end_clean();
    }
    error_log('[Sport V3 CMS Banner] ' . $error->getMessage());
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'เปิดหน้าจัดการแบนเนอร์ไม่สำเร็จ';
}
