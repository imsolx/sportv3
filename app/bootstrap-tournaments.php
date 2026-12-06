<?php

declare(strict_types=1);

/**
 * หน้าที่: ประกอบ Dependency สำหรับระบบทัวร์นาเมนท์
 * การทำงาน:
 * - เชื่อม Authentication และ Permission
 * - เตรียม Repository ด้วย PDO ส่วนกลาง
 * - กำหนดพื้นที่จัดเก็บรูปภาพ
 * - คืน TournamentService ที่พร้อมใช้งาน
 */

use App\Core\Database;
use App\Repositories\PermissionRepository;
use App\Repositories\TournamentRepository;
use App\Services\AuthService;
use App\Services\MediaUploadService;
use App\Services\TournamentService;


// ==========================================
// 1. เตรียมระบบ Authentication
// ==========================================

$auth = require __DIR__ . '/bootstrap-auth.php';

if (!$auth instanceof AuthService) {

    throw new RuntimeException(
        'bootstrap-auth.php must return AuthService.'
    );
}


// ==========================================
// 2. ใช้ Database Connection ส่วนกลาง
// ==========================================

$pdo = Database::connection();


// ==========================================
// 3. เตรียม Repository
// ==========================================

$tournamentRepository = new TournamentRepository(
    $pdo
);

$permissionRepository = new PermissionRepository(
    $pdo
);


// ==========================================
// 4. กำหนดพื้นที่จัดเก็บรูปภาพ
// ==========================================

// จัดเก็บไฟล์ภายนอก Web Root ของ Apache
$storageRoot = 'C:/xampp/sport_v3_storage';

$mediaUploadService = new MediaUploadService(
    $storageRoot
);


// ==========================================
// 5. ประกอบ Tournament Service
// ==========================================

return new TournamentService(

    $auth,

    $tournamentRepository,

    $permissionRepository,

    $mediaUploadService

);
