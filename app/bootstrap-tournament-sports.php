<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\TournamentRepository;
use App\Repositories\PermissionRepository;
use App\Repositories\TournamentSportRepository;
use App\Services\AuthService;
use App\Services\TournamentSportService;

// ประกอบ Dependency ของโมดูลจัดการกีฬา
$auth = require __DIR__ . '/bootstrap-auth.php';

if (!$auth instanceof AuthService) {
    throw new RuntimeException('Invalid Auth Service.');
}

$pdo = Database::connection();

return new TournamentSportService(
    $auth,
    new TournamentRepository($pdo),
    new PermissionRepository($pdo),
    new TournamentSportRepository($pdo)
);
