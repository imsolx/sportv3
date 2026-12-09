<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

$data = [
    'title' => 'หน้าแรก',
    'description' => 'ระบบประชาสัมพันธ์และรายงานผลการแข่งขันกีฬา คณะครุศาสตร์อุตสาหกรรม มทร.ธัญบุรี',
    'active_menu' => 'home',
];

try {
    $website = require BASE_PATH . '/app/bootstrap-public.php';
    $data += $website->getHomePage();
} catch (Throwable $exception) {
    error_log('[Sport V3 Public Home] ' . $exception->getMessage());
    http_response_code(503);
    $data['unavailable'] = true;
}

ob_start();
require BASE_PATH . '/app/Views/components/public-header.php';
$headerContent = ob_get_clean();

ob_start();
require BASE_PATH . '/app/Views/public/home.php';
$content = ob_get_clean();

ob_start();
require BASE_PATH . '/app/Views/components/public-footer.php';
$footerContent = ob_get_clean();

require BASE_PATH . '/app/Views/layouts/public.php';
