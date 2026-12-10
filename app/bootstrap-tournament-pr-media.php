<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\TournamentPrMediaRepository;
use App\Repositories\TournamentPrRepository;
use App\Services\MediaUploadService;
use App\Services\TournamentPrMediaService;

$auth = require __DIR__ . '/bootstrap-auth.php';
$pdo = Database::connection();
$storageRoot = 'C:/xampp/sport_v3_storage';

return new TournamentPrMediaService(
    $pdo,
    $auth,
    new TournamentPrRepository($pdo),
    new TournamentPrMediaRepository($pdo),
    new MediaUploadService($storageRoot),
    $storageRoot
);
