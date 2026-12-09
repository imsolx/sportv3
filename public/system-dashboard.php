<?php

// หน้าที่: หน้า Dashboard สำหรับผู้มีสิทธิ์ระดับระบบ
// การทำงาน: ตรวจสิทธิ์ก่อนโหลด View และ layout

declare(strict_types=1);

use App\Core\Database;
use App\Middleware\PermissionMiddleware;
use App\Repositories\PermissionRepository;
use App\Services\CmsBannerService;

header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit('Method not allowed');
}

$bufferLevel = ob_get_level();

try {
    $permissions = require dirname(__DIR__)
        . '/app/bootstrap-permissions.php';

    if (!$permissions instanceof PermissionMiddleware) {
        throw new RuntimeException(
            'bootstrap-permissions.php must return PermissionMiddleware.'
        );
    }

    // ตรวจสิทธิ์ก่อนเตรียมและแสดงหน้า Dashboard
    $user = $permissions->requireSystemPermission(
        'system.audit.read'
    );

    $data = [
        'title' => 'ระบบส่วนกลาง',
        'user' => $user,
        'can_manage_banners' => (new PermissionRepository(Database::connection()))
            ->hasSystemPermission((string) $user['user_id'], CmsBannerService::PERMISSION),
    ];

    // เก็บ HTML จาก View ก่อนส่งให้ Layout
    ob_start();

    require BASE_PATH
        . '/app/Views/system/dashboard.php';

    $content = (string) ob_get_clean();

    require BASE_PATH
        . '/app/Views/layouts/system.php';
} catch (Throwable $exception) {
    // ล้าง HTML ที่อาจแสดงค้างเมื่อเกิดข้อผิดพลาด
    while (ob_get_level() > $bufferLevel) {
        ob_end_clean();
    }

    error_log(
        '[Sport V3 System Dashboard] '
            . $exception->getMessage()
    );

    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');

    exit('เปิดหน้าระบบส่วนกลางไม่สำเร็จ '
        . 'กรุณาตรวจ Apache error.log');
}
