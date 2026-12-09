<?php

declare(strict_types=1);

// CLI only: render ของจริง ไม่แก้ schema หรือสร้างข้อมูลทดสอบในฐานจริง
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/app/Support/helpers.php';
$config = require BASE_PATH . '/config/public-website.php';
$data = ['title' => 'Public navigation test', 'active_menu' => 'home', 'tournament_id' => 25];
ob_start(); require BASE_PATH . '/app/Views/components/public-header.php'; $headerContent = ob_get_clean();
ob_start(); require BASE_PATH . '/app/Views/components/public-footer.php'; $footerContent = ob_get_clean();
$content = '<section class="public-section"><div class="public-container">Navigation test</div></section>';
ob_start(); require BASE_PATH . '/app/Views/layouts/public.php'; $html = ob_get_clean();
$tests = [
    'Header and footer render' => str_contains($html, 'class="public-topbar"') && str_contains($html, 'class="public-footer"'),
    'Home route' => str_contains($headerContent, 'href="index.php"'),
    'No admin login links' => !str_contains($html, 'login.php') && !str_contains($html, 'เข้าสู่ระบบ'),
    'Home active state' => str_contains($headerContent, 'href="index.php" aria-current="page"'),
    'Accessible mobile navigation' => str_contains($headerContent, '<details') && str_contains($headerContent, '<summary'),
    'No admin tournament links' => !str_contains($headerContent, 'href="tournament-'),
    'Faculty and address' => str_contains($footerContent, e($config['faculty_name'])) && str_contains($footerContent, e($config['address'])),
    'Contact and university links' => str_contains($footerContent, e($config['contact_url'])) && str_contains($footerContent, e($config['university_url'])),
    'Layout order' => strpos($html, 'class="public-topbar"') < strpos($html, 'id="main-content"') && strpos($html, 'id="main-content"') < strpos($html, 'class="public-footer"'),
    'CSS installed' => str_contains((string) file_get_contents(BASE_PATH . '/public/assets/css/public-layout.css'), '.public-layout .public-topbar-inner'),
];
foreach (['sports', 'fixtures', 'standings', 'news'] as $key) {
    $route = $config['navigation'][$key]['file'];
    $expected = $route . ($key === 'news' ? '' : '?tournament_id=25');
    $tests['Route readiness: ' . $key] = is_file(BASE_PATH . '/public/' . $route)
        ? str_contains($headerContent, 'href="' . e($expected) . '"')
        : !str_contains($headerContent, 'href="' . $route);
}
$passed = 0;
foreach ($tests as $name => $ok) { echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL; if ($ok) ++$passed; }
echo $passed . '/' . count($tests) . PHP_EOL;
exit($passed === count($tests) ? 0 : 1);
