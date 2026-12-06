<?php

declare(strict_types=1);

/**
 * หน้าที่: ประกอบบริการจัดการภาพลักษณ์ทัวร์นาเมนท์
 *
 * การทำงาน:
 * - โหลด Authentication Service
 * - โหลด Management Service
 * - เชื่อม Branding Repository
 * - เชื่อม Media Upload Service
 * - ส่งกลับ TournamentBrandingService
 */

use App\Core\Database;

use App\Repositories\TournamentBrandingRepository;

use App\Services\AuthService;
use App\Services\TournamentManagementService;
use App\Services\TournamentBrandingService;
use App\Services\MediaUploadService;


// ==========================================
// 1. โหลด Authentication Service
// ==========================================

$auth = require __DIR__
    . '/bootstrap-auth.php';

if (!$auth instanceof AuthService) {

    throw new RuntimeException(
        'Invalid authentication service.'
    );
}


// ==========================================
// 2. โหลด Management Service
// ==========================================

$management = require __DIR__
    . '/bootstrap-tournament-management.php';

if (
    !$management instanceof
        TournamentManagementService
) {

    throw new RuntimeException(
        'Invalid tournament management service.'
    );
}


// ==========================================
// 3. เชื่อมต่อฐานข้อมูลส่วนกลาง
// ==========================================

$pdo = Database::connection();


// ==========================================
// 4. เตรียม Branding Repository
// ==========================================

$branding = new TournamentBrandingRepository(
    $pdo
);


// ==========================================
// 5. เตรียม Media Upload Service
// ==========================================

// ใช้ Storage เดียวกับระบบสร้างทัวร์นาเมนท์
// โดยจัดเก็บไฟล์ไว้นอก Public Directory

$mediaUploads = new MediaUploadService(
    'C:/xampp/sport_v3_storage'
);


// ==========================================
// 6. ประกอบ Branding Service
// ==========================================

return new TournamentBrandingService(

    $auth,

    $management,

    $branding,

    $mediaUploads

);
