<?php

// หน้าที่: ประกอบบริการเข้าสู่ระบบ
// การทำงาน: เชื่อมการยืนยันตัวตนกับระบบจำกัดความถี่การเข้าสู่ระบบ

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\LoginRateLimitRepository;
use App\Services\AuthService;
use App\Services\LoginRateLimitService;

$auth = require __DIR__ . '/bootstrap-auth.php';

if (!$auth instanceof AuthService) {
    throw new RuntimeException(
        'bootstrap-auth.php must return AuthService.'
    );
}

$rateLimitRepository = new LoginRateLimitRepository(
    Database::connection()
);

return new LoginRateLimitService(
    $rateLimitRepository,
    $auth
);
