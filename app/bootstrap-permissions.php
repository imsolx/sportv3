<?php

// หน้าที่: ประกอบตัวตรวจสิทธิ์
// การทำงาน: เชื่อมข้อมูลผู้ใช้กับสิทธิ์ก่อนเข้าใช้งานส่วนที่ป้องกัน

declare(strict_types=1);

use App\Core\Database;
use App\Middleware\PermissionMiddleware;
use App\Repositories\PermissionRepository;
use App\Services\AuthService;

$auth = require __DIR__ . '/bootstrap-auth.php';

if (!$auth instanceof AuthService) {
    throw new RuntimeException(
        'bootstrap-auth.php must return AuthService.'
    );
}

$permissions = new PermissionRepository(
    Database::connection()
);

return new PermissionMiddleware(
    $auth,
    $permissions,
    '/sport_v3/public/login.php'
);
