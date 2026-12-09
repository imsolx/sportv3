<?php

declare(strict_types=1);

use App\Controllers\CmsBannerController;
use App\Core\Database;
use App\Repositories\CmsBannerRepository;
use App\Repositories\MediaRepository;
use App\Services\CmsBannerService;
use App\Services\MediaUploadService;
use App\Services\PublicMediaService;

$permissions = require __DIR__ . '/bootstrap-permissions.php';
$pdo = Database::connection();
$storage = 'C:/xampp/sport_v3_storage';

return new CmsBannerController($permissions, new CmsBannerService(
    $pdo,
    new CmsBannerRepository($pdo),
    new MediaRepository($pdo),
    new MediaUploadService($storage),
    new PublicMediaService($storage)
));
