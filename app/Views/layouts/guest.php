<?php

// หน้าที่: โครงหน้า HTML สำหรับหน้าเข้าสู่ระบบและหน้าทั่วไป
// การทำงาน: วางส่วนหัว โหลด CSS และแสดงเนื้อหาจาก View

/**
 * @var array $data
 * @var string $content
 */
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title><?= e($data['title']) ?> — Sport V3</title>

    <link rel="stylesheet" href="assets/css/styles.css">
</head>

<body class="min-h-screen bg-slate-100 text-slate-900 antialiased">
    <main class="flex min-h-screen items-center justify-center px-4 py-12">
        <section class="w-full max-w-md rounded-2xl bg-white p-6 shadow-sm sm:p-8">
            <?= $content ?>
        </section>
    </main>
</body>

</html>
