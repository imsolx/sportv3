<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\TournamentPrRepository;
use App\Repositories\TournamentPrWriteRepository;
use App\Services\AuthService;
use App\Services\TournamentPrWriteService;

/**
 * หน้าที่: ประกอบ Dependency
 * สำหรับระบบบันทึกข่าวประชาสัมพันธ์
 *
 * คืนค่า TournamentPrWriteService
 */


// ==========================================
// 1. Authentication Service
// ==========================================

$auth = require __DIR__
    . '/bootstrap-auth.php';

if (!$auth instanceof AuthService) {

    throw new RuntimeException(
        'Invalid Auth Service.'
    );
}


// ==========================================
// 2. Shared PDO Connection
// ==========================================

$pdo = Database::connection();


// ==========================================
// 3. Repository Dependencies
// ==========================================

$posts = new TournamentPrRepository(
    $pdo
);

$writer = new TournamentPrWriteRepository(
    $pdo
);


// ==========================================
// 4. Write Service
// ==========================================

return new TournamentPrWriteService(

    $auth,

    $posts,

    $writer

);
