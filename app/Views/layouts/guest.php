<?php

// หน้าที่: กำหนดโครงสร้างหน้าจอกลางสำหรับ Guest View
// การทำงาน: โหลด Local Font และ Tailwind CSS พร้อม Cache Busting
// และจัดวางเนื้อหาให้รองรับหน้าจอทุกขนาด

/**
 * @var array $data
 * @var string $content
 */

// กำหนดเวอร์ชัน CSS จากเวลาแก้ไขไฟล์ล่าสุด
$cssPath = dirname(__DIR__, 3) . '/public/assets/css/styles.css';
$cssVersion = is_file($cssPath) ? filemtime($cssPath) : false;
$cssUrl = 'assets/css/styles.css';

if ($cssVersion !== false) {
    $cssUrl .= '?v=' . $cssVersion;
}

// JavaScript Cache Busting
$jsPath = dirname(__DIR__, 3) . '/public/assets/js/auth.js';
$jsVersion = is_file($jsPath) ? filemtime($jsPath) : false;
$jsUrl = 'assets/js/auth.js';

if ($jsVersion !== false) {
    $jsUrl .= '?v=' . $jsVersion;
}
?>

<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($data['title']) ?> — Sport V3</title>


    <link
        rel="preload"
        href="assets/fonts/prompt/prompt-thai-400.woff2"
        as="font"
        type="font/woff2"
        crossorigin>

    <!-- โหลด Tailwind CSS พร้อม Cache Busting -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css">
    <link rel="stylesheet" href="<?= e($cssUrl) ?>">
    <!-- โหลด JavaScript -->
    <script src="<?= e($jsUrl) ?>" defer></script>
</head>

<body class="min-h-screen bg-background font-sans text-foreground antialiased">

    <!-- จัดตำแหน่งเนื้อหากึ่งกลางหน้าจอ -->
    <main class="flex min-h-dvh items-center justify-center px-4 py-6 sm:py-12">

        <!-- กล่องเนื้อหาหลักสำหรับ Guest View -->
        <section class="w-full max-w-[420px] rounded-panel border border-border bg-surface p-6 shadow-sm sm:p-8">

            <?= $content ?>

        </section>

    </main>

</body>

</html>