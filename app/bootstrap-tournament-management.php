<?php

declare(strict_types=1);

/**
 * หน้าที่: ประกอบบริการสำหรับจัดการทัวร์นาเมนท์
 *
 * การทำงาน:
 * - โหลดระบบยืนยันตัวตน
 * - เชื่อมต่อฐานข้อมูลส่วนกลาง
 * - สร้าง Repository ที่เกี่ยวข้อง
 * - ส่งกลับ TournamentManagementService
 */

use App\Core\Database;

use App\Repositories\TournamentRepository;
use App\Repositories\PermissionRepository;
use App\Repositories\TournamentManagementRepository;

use App\Services\AuthService;
use App\Services\TournamentManagementService;


// ==========================================
// 1. โหลด Authentication Service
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

// อ่านข้อมูลทัวร์นาเมนท์
$tournaments = new TournamentRepository(
    $pdo
);

// ตรวจสอบสิทธิ์ระดับโครงการ
$permissions = new PermissionRepository(
    $pdo
);

// แก้ไขข้อมูลและบันทึก Audit Log
$management = new TournamentManagementRepository(
    $pdo
);


// ==========================================
// 4. ประกอบ Management Service
// ==========================================

return new TournamentManagementService(

    $auth,

    $tournaments,

    $permissions,

    $management

);
