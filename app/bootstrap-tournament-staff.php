<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\TournamentRepository;
use App\Repositories\PermissionRepository;
use App\Repositories\TournamentStaffRepository;
use App\Services\AuthService;
use App\Services\TournamentStaffService;

/**
 * หน้าที่: ประกอบ Dependency สำหรับ Staff Management
 *
 * การทำงาน:
 * - โหลด Authentication Service
 * - ใช้ Database Connection ส่วนกลาง
 * - สร้าง Repository ที่เกี่ยวข้อง
 * - ส่งกลับ TournamentStaffService
 */


// ==========================================
// 1. เตรียม Authentication Service
// ==========================================

$auth = require __DIR__ . '/bootstrap-auth.php';

if (!$auth instanceof AuthService) {

    throw new RuntimeException(
        'bootstrap-auth.php must return AuthService.'
    );
}


// ==========================================
// 2. เชื่อมต่อฐานข้อมูลส่วนกลาง
// ==========================================

$pdo = Database::connection();


// ==========================================
// 3. เตรียม Repository
// ==========================================

$tournamentRepository =
    new TournamentRepository($pdo);

$permissionRepository =
    new PermissionRepository($pdo);

$staffRepository =
    new TournamentStaffRepository($pdo);


// ==========================================
// 4. ประกอบ Staff Service
// ==========================================

return new TournamentStaffService(

    $auth,

    $tournamentRepository,

    $permissionRepository,

    $staffRepository,

    require BASE_PATH . '/config/staff-provisioning.php'

);
