<?php

// หน้าที่: กำหนดโครงสร้างหน้าจอกลางสำหรับผู้ใช้งานทั่วไป
// การทำงาน: โหลด Theme กลาง จัดวางเนื้อหา และรองรับ Responsive Layout

/**
 * @var array $data
 * @var string $content
 */
?>

<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($data['title']) ?> — Sport V3</title>

    <!-- โหลด Tailwind CSS และ Design Tokens กลาง -->
    <link rel="preload" href="assets/fonts/prompt/prompt-thai-400.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="assets/css/styles.css">
</head>

<body class="min-h-screen bg-background font-sans text-foreground antialiased">

    <!-- จัดตำแหน่งเนื้อหาให้อยู่กึ่งกลางหน้าจอ -->
    <main class="flex min-h-dvh items-center justify-center px-4 py-6 sm:py-12">

        <!-- กล่องเนื้อหาหลักสำหรับ Guest View -->
        <section class="w-full max-w-[420px] rounded-panel border border-border bg-surface p-6 shadow-sm sm:p-8">

            <?= $content ?>

        </section>

    </main>

</body>

</html>
