<?php

/**
 * หน้าที่: กำหนดโครงสร้างหน้าจอกลางสำหรับ Guest View
 * การทำงาน:
 * - ใช้ Design Token กลางควบคุมความกว้าง
 * - จัดวางเนื้อหาไว้กึ่งกลางหน้าจอ
 * - โหลด Local Font, Tailwind CSS และ JavaScript
 * - รองรับ Cache Busting และ Responsive Layout
 *
 * @var array $data
 * @var string $content
 */

declare(strict_types=1);

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

// กำหนดเวอร์ชัน CSS จากเวลาแก้ไขไฟล์ล่าสุด
$cssPath = BASE_PATH . '/public/assets/css/styles.css';

$cssVersion = is_file($cssPath)
    ? filemtime($cssPath)
    : false;

$cssUrl = 'assets/css/styles.css';

if ($cssVersion !== false) {
    $cssUrl .= '?v=' . $cssVersion;
}

// กำหนดเวอร์ชัน JavaScript
$jsPath = BASE_PATH . '/public/assets/js/auth.js';

$jsVersion = is_file($jsPath)
    ? filemtime($jsPath)
    : false;

$jsUrl = 'assets/js/auth.js';

if ($jsVersion !== false) {
    $jsUrl .= '?v=' . $jsVersion;
}

?>

<!DOCTYPE html>
<html lang="th">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>
        <?= e($data['title'] ?? 'เข้าสู่ระบบ') ?> — Sport V3
    </title>

    <!-- Local Font -->
    <link
        rel="preload"
        href="assets/fonts/prompt/prompt-thai-400.woff2"
        as="font"
        type="font/woff2"
        crossorigin>

    <!-- Font Awesome -->
    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css">

    <!-- Tailwind CSS พร้อม Cache Busting -->
    <link
        rel="stylesheet"
        href="<?= e($cssUrl) ?>">

    <!-- Authentication JavaScript -->
    <script
        src="<?= e($jsUrl) ?>"
        defer>
    </script>

    <?php require dirname(__DIR__) . '/components/scroll-indicator-script.php'; ?>
</head>

<body class="min-h-dvh w-full
             bg-background font-sans
             text-foreground antialiased">

    <!-- Guest Layout: ใช้ความกว้างมาตรฐานกลาง -->
    <main
        id="main-content"

        class="mx-auto flex min-h-dvh
               w-full max-w-app
               items-center justify-center
               px-4 py-6
               sm:px-6 sm:py-12
               lg:px-8">

        <!-- Guest Card: จำกัดความกว้างเฉพาะเนื้อหา -->
        <section
            class="w-full max-w-auth
                   rounded-panel
                   border border-border
                   bg-surface p-6
                   shadow-sm sm:p-8">

            <?php if (isset($data['user']) || isset($_SESSION['role_preview'])): ?>
                <?php require dirname(__DIR__) . '/components/role-preview.php'; ?>
            <?php endif; ?>

            <?= $content ?>

        </section>

    </main>

</body>

</html>
