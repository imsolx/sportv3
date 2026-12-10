<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\TournamentRepository;
use App\Repositories\TournamentPrRepository;
use App\Services\AuthService;
use App\Services\TournamentPrService;

/**
 * หน้าที่: ประกอบ Dependency
 * สำหรับโมดูลประชาสัมพันธ์
 *
 * คืนค่า TournamentPrService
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
// 2. Shared Database Connection
// ==========================================

$pdo = Database::connection();


// ==========================================
// 3. Repository Dependencies
// ==========================================

$tournaments = new TournamentRepository(
    $pdo
);

$posts = new TournamentPrRepository(
    $pdo
);


// ==========================================
// 4. Tournament PR Service
// ==========================================

return new TournamentPrService(

    $auth,

    $tournaments,

    $posts

);
