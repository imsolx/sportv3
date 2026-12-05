<?php

/**
 * หน้าที่: กำหนดโครงสร้างหน้าจอกลางสำหรับ Dashboard
 * การทำงาน: โหลด Font และ Tailwind CSS
 * จัดวาง Header, Sidebar และ Main Content
 * รองรับการแสดงผลตามขนาดหน้าจอ
 *
 * @var array $data
 * @var string $content
 * @var string $dashboardHeader
 * @var string $dashboardSidebar
 */

declare(strict_types=1);

// ป้องกันการเรียก Layout โดยไม่ผ่านระบบหลัก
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

// รับ HTML จาก Component ที่ระบบสร้างไว้
$dashboardHeader = $dashboardHeader ?? '';
$dashboardSidebar = $dashboardSidebar ?? '';

$hasSidebar = $dashboardSidebar !== '';

?>

<!DOCTYPE html>
<html lang="th">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>
        <?= e($data['title'] ?? 'Dashboard') ?> — Sport V3
    </title>

    <!-- โหลด Local Font ล่วงหน้า -->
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

</head>

<body class="flex min-h-dvh flex-col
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

    <!-- Dashboard Header -->
    <?php if ($dashboardHeader !== ''): ?>

        <?= $dashboardHeader ?>

    <?php endif; ?>

    <!-- Dashboard Body -->
    <div class="flex min-w-0 flex-1
                flex-col lg:flex-row">

        <!-- Dashboard Sidebar -->
        <?php if ($hasSidebar): ?>

            <aside
                id="dashboard-sidebar"
                class="w-full shrink-0
                       border-b border-border
                       bg-surface
                       lg:w-64 lg:border-b-0
                       lg:border-r">

                <?= $dashboardSidebar ?>

            </aside>

        <?php endif; ?>

        <!-- Main Content -->
        <main
            id="main-content"
            tabindex="-1"
            class="min-w-0 flex-1
                   bg-white px-4 py-6
                   sm:px-6
                   lg:px-8 lg:py-8">

            <div class="mx-auto w-full
                        max-w-7xl">

                <?= $content ?>

            </div>

        </main>

    </div>

</body>

</html>