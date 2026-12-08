<?php

// หน้าที่: ประกอบบริการยืนยันตัวตน
// การทำงาน: โหลดระบบพื้นฐานและเชื่อม AuthService กับฐานข้อมูล

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\AuthRepository;
use App\Services\AuthService;
use App\Services\RolePreview;

require_once __DIR__ . '/bootstrap.php';

return new AuthService(
    new AuthRepository(
        Database::connection()
    ),
    new RolePreview(Database::connection())
);
