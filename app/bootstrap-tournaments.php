<?php

declare(strict_types=1);

/**
 * ประกอบบริการสำหรับพื้นที่ทัวร์นาเมนท์
 * เชื่อมระบบตรวจบัญชีกับ Repository ที่อ่านโครงการ
 * และส่งกลับ TournamentService ให้ไฟล์ทางเข้าเรียกใช้
 */

use App\Core\Database;
use App\Repositories\TournamentRepository;
use App\Services\AuthService;
use App\Services\TournamentService;

// โหลดระบบตรวจบัญชีและ Session
$auth = require __DIR__ . '/bootstrap-auth.php';

if (!$auth instanceof AuthService) {
    throw new RuntimeException(
        'bootstrap-auth.php must return AuthService.'
    );
}

// เตรียมตัวอ่านโครงการด้วยการเชื่อมต่อส่วนกลาง
$repository = new TournamentRepository(
    Database::connection()
);

// ส่งกลับ Service ที่พร้อมใช้งาน
return new TournamentService(
    $auth,
    $repository
);
