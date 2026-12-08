<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\NotificationRepository;
use App\Repositories\TournamentRepository;
use App\Services\NotificationService;

require_once __DIR__ . '/bootstrap.php';

$pdo = Database::connection();

return new NotificationService(new NotificationRepository($pdo), new TournamentRepository($pdo));
