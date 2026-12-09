<?php

declare(strict_types=1);

// CLI เท่านั้น: ตรวจ Layout contract โดยไม่เชื่อม DB หรือแก้ข้อมูลจริง
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/app/Support/helpers.php';

$data = ['title' => 'Test <unsafe>', 'description' => 'Test "description"'];
$headerContent = '<header>Header fixture</header>';
$content = '<section data-reveal>Content fixture</section>';
$footerContent = '<footer>Footer fixture</footer>';
ob_start();
require BASE_PATH . '/app/Views/layouts/public.php';
$html = ob_get_clean();

$tests = [
    'HTML language' => str_contains($html, '<html lang="th"'),
    'Escaped title' => str_contains($html, 'Test &lt;unsafe&gt; — Sport V3') && !str_contains($html, 'Test <unsafe>'),
    'Escaped description' => str_contains($html, 'Test &quot;description&quot;'),
    'Header before main before footer' => str_contains($html, $headerContent) && str_contains($html, $content) && str_contains($html, $footerContent) && strpos($html, $headerContent) < strpos($html, $content) && strpos($html, $content) < strpos($html, $footerContent),
    'Accessible main and skip link' => str_contains($html, 'href="#main-content"') && str_contains($html, 'id="main-content"') && str_contains($html, 'tabindex="-1"'),
    'Existing compiled stylesheet linked' => str_contains($html, 'assets/css/styles.css'),
    'Public stylesheet exists and cache-busts' => is_file(BASE_PATH . '/public/assets/css/public-layout.css') && str_contains($html, 'assets/css/public-layout.css?v='),
    'Public motion script exists and cache-busts' => is_file(BASE_PATH . '/public/assets/js/public-motion.js') && str_contains($html, 'assets/js/public-motion.js?v='),
    'No authentication or dashboard scripts' => !str_contains($html, 'assets/js/auth.js') && !str_contains($html, 'assets/js/dashboard.js'),
];

$passed = 0;
foreach ($tests as $name => $ok) {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    if ($ok) ++$passed;
}
echo $passed . '/' . count($tests) . PHP_EOL;
exit($passed === count($tests) ? 0 : 1);
