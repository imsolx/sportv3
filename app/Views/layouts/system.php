<?php

declare(strict_types=1);

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

ob_start();
require BASE_PATH . '/app/Views/components/system-header.php';
$dashboardHeader = (string) ob_get_clean();

ob_start();
require BASE_PATH . '/app/Views/components/system-sidebar.php';
$dashboardSidebar = (string) ob_get_clean();

$dashboardSidebarTitle = 'เมนูระบบส่วนกลาง';
$dashboardSidebarStorageKey = 'sportv3.system.sidebar.collapsed';
$dashboardSystemIcons = true;
$dashboardPageScripts = $data['page_scripts'] ?? [];

require BASE_PATH . '/app/Views/layouts/dashboard.php';
