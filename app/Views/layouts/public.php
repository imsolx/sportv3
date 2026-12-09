<?php

declare(strict_types=1);

/**
 * หน้าที่: Layout กลางของ Public Website (ไม่ใช่ Guest Auth หรือ Dashboard)
 * การทำงาน: โหลด Design System เดิมและ Motion เฉพาะ Public, จัดวาง Header/Main/Footer
 *
 * @var array $data ข้อมูล title, description จาก endpoint/service
 * @var string $content HTML ที่ render จาก View ภายในระบบ
 * @var string $headerContent HTML จาก component ภายในระบบ (optional)
 * @var string $footerContent HTML จาก component ภายในระบบ (optional)
 */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

// ใช้ relative URL เช่นเดียวกับ Guest/Workspace Layout เดิม (endpoint อยู่ใน public/)
$publicAssetUrl = static function (string $relativePath): string {
    $path = BASE_PATH . '/public/' . $relativePath;
    $version = is_file($path) ? filemtime($path) : false;
    return $relativePath . ($version === false ? '' : '?v=' . $version);
};

$publicTitle = $data['title'] ?? '';
$publicTitle = is_string($publicTitle) && trim($publicTitle) !== ''
    ? $publicTitle . ' — Sport V3'
    : 'Sport V3 — ระบบประชาสัมพันธ์และรายงานผลการแข่งขันกีฬา';
$publicDescription = $data['description'] ?? '';
$publicDescription = is_string($publicDescription) ? $publicDescription : '';
?>
<!DOCTYPE html>
<html lang="th" class="sport-public-document">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($publicTitle) ?></title>
    <?php if ($publicDescription !== ''): ?>
        <meta name="description" content="<?= e($publicDescription) ?>">
    <?php endif; ?>
    <link rel="preload" href="assets/fonts/prompt/prompt-thai-400.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css">
    <link rel="stylesheet" href="<?= e($publicAssetUrl('assets/css/styles.css')) ?>">
    <link rel="stylesheet" href="<?= e($publicAssetUrl('assets/css/public-layout.css')) ?>">
    <script src="<?= e($publicAssetUrl('assets/js/public-motion.js')) ?>" defer></script>

    <?php if (($data['active_menu'] ?? '') === 'home'): ?>

        <script
            src="<?= e($publicAssetUrl('assets/js/public-home.js')) ?>"
            defer>
        </script>

    <?php endif; ?>
</head>

<body class="public-layout">
    <a class="public-skip-link" href="#main-content">ข้ามไปยังเนื้อหาหลัก</a>
    <?php // HTML slots ต้องมาจาก View ที่ escape ข้อมูลแต่ละ field แล้วเท่านั้น
    ?>
    <?= $headerContent ?? '' ?>
    <main id="main-content" class="public-main" tabindex="-1">
        <?= $content ?? '' ?>
    </main>
    <?= $footerContent ?? '' ?>
</body>

</html>
