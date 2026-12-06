<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\TournamentStatusRepository;
use App\Services\TournamentStatusPolicy;
use App\Services\TournamentStatusService;

/**
 * หน้าที่: ประกอบ Dependency ของ Tournament Status Management
 * ใช้ Authentication และ Management Bootstrap เดิมของระบบ
 */

// 1. โหลด Service ที่มีอยู่แล้ว

$auth = require __DIR__
    . '/bootstrap-auth.php';

$management = require __DIR__
    . '/bootstrap-tournament-management.php';


// 2. สร้าง Policy และ Repository

$policy = new TournamentStatusPolicy();

$repository = new TournamentStatusRepository(
    Database::connection(),
    $policy
);


// 3. ส่ง Status Service ให้ผู้เรียกใช้งาน

return new TournamentStatusService(
    $auth,
    $management,
    $repository,
    $policy
);
