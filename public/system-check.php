<?php

// หน้าที่: จุดตรวจสิทธิ์ระดับระบบแบบ JSON
// การทำงาน: ตรวจสิทธิ์ system.audit.read แล้วส่งผลการตรวจกลับ

declare(strict_types=1);

use App\Middleware\PermissionMiddleware;

header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit('Method not allowed');
}

try {
    $permissions = require dirname(__DIR__)
        . '/app/bootstrap-permissions.php';

    if (!$permissions instanceof PermissionMiddleware) {
        throw new RuntimeException(
            'bootstrap-permissions.php must return PermissionMiddleware.'
        );
    }

    // ต้องมีสิทธิ์ดูประวัติระดับระบบจึงผ่าน
    $user = $permissions->requireSystemPermission(
        'system.audit.read'
    );

    header('Content-Type: application/json; charset=UTF-8');

    echo json_encode(
        [
            'success' => true,
            'message' => 'ผ่านการตรวจสิทธิ์ระดับระบบ',
            'user' => [
                'display_name' => $user['display_name'],
                'scope' => $user['scope'],
            ],
            'permission' => 'system.audit.read',
        ],
        JSON_UNESCAPED_UNICODE
            | JSON_PRETTY_PRINT
            | JSON_THROW_ON_ERROR
    );
} catch (Throwable $exception) {
    error_log(
        '[Sport V3 Permission Check] '
            . $exception->getMessage()
    );

    http_response_code(500);
    header('Content-Type: application/json; charset=UTF-8');

    echo json_encode(
        [
            'success' => false,
            'message' => 'ตรวจสิทธิ์ไม่สำเร็จ กรุณาตรวจ Apache error.log',
        ],
        JSON_UNESCAPED_UNICODE
    );
}
