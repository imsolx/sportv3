<?php

/**
 * หน้าที่: กำหนดโครงสร้างหน้าจอกลางสำหรับ Workspace
 * การทำงาน:
 * - Full-bleed Background และ Constrained Content
 * - ใช้ Design Token กลางควบคุมความกว้าง
 * - จัดวาง Header, Main Content และ Footer
 *
 * @var array $data
 * @var string $content
 */

declare(strict_types=1);

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

// กำหนดเวอร์ชัน CSS เพื่อป้องกัน Cache เก่า
$cssPath = BASE_PATH . '/public/assets/css/styles.css';

$cssVersion = is_file($cssPath)
    ? filemtime($cssPath)
    : false;

$cssUrl = 'assets/css/styles.css';

if ($cssVersion !== false) {
    $cssUrl .= '?v=' . $cssVersion;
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
        <?= e($data['title'] ?? 'Workspace') ?> — Sport V3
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

    <?php require dirname(__DIR__) . '/components/scroll-indicator-script.php'; ?>
</head>

<body class="flex min-h-dvh w-full flex-col
             bg-white font-sans
             text-foreground antialiased">

    <!-- Accessibility: ข้ามไปยังเนื้อหาหลัก -->
    <a
        href="#main-content"
        class="sr-only z-50
               focus:not-sr-only
               focus:fixed focus:left-4 focus:top-4
               focus:rounded-control
               focus:bg-primary
               focus:px-4 focus:py-3
               focus:text-white">

        ข้ามไปยังเนื้อหาหลัก

    </a>

    <!-- Workspace Header -->
    <?php if (!empty($data['workspace_header_enabled'])): ?>

        <?php
        require __DIR__
            . '/../components/workspace-header.php';
        ?>

    <?php endif; ?>

    <!-- Main Content -->
    <main
        id="main-content"
        tabindex="-1"

        class="mx-auto w-full max-w-app
               min-w-0 flex-1
               px-4 py-6
               sm:px-6 sm:py-8
               lg:px-8">

        <?php require dirname(__DIR__) . '/components/role-preview.php'; ?>

        <?= $content ?>

    </main>

    <!-- Footer: Full-width Background -->
    <footer class="w-full shrink-0
                   border-t border-border
                   bg-surface">

        <!-- Footer Content -->
        <div class="mx-auto w-full max-w-app
                    px-4 py-4
                    text-center text-caption
                    text-muted
                    sm:px-6 lg:px-8">

            Sport V3 — ระบบประชาสัมพันธ์และรายงานผลการแข่งขันกีฬา

        </div>

    </footer>

</body>

</html>
