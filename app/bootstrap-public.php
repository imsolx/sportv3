<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\PublicWebsiteRepository;
use App\Services\PublicWebsiteService;

require_once __DIR__ . '/bootstrap.php';

if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

return new PublicWebsiteService(new PublicWebsiteRepository(Database::connection()));
