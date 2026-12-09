<?php

declare(strict_types=1);

try {
    $controller = require dirname(__DIR__) . '/app/bootstrap-cms-banners.php';
    $controller->preview();
} catch (Throwable $error) {
    error_log('[Sport V3 CMS Banner Preview] ' . $error->getMessage());
    http_response_code(500);
}
