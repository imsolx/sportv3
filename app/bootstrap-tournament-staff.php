<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\PermissionRepository;
use App\Repositories\TournamentRepository;
use App\Repositories\TournamentStaffRepository;
use App\Services\TournamentStaffService;

$auth = require __DIR__ . '/bootstrap-auth.php';
$pdo = Database::connection();

return new TournamentStaffService(
    $auth,
    new TournamentRepository($pdo),
    new PermissionRepository($pdo),
    new TournamentStaffRepository($pdo)
);
