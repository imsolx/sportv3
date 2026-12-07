<?php

// หน้าที่: หน้าเริ่มต้นของระบบกีฬา
// การทำงาน: ทดสอบการเชื่อมต่อฐานข้อมูลแล้วแสดงสถานะบนหน้าเว็บ

declare(strict_types=1);

$connected = false;

try {
    $pdo = require dirname(__DIR__) . '/config/database.php';

    $pdo->query('SELECT 1');
    $connected = true;
} catch (Throwable $error) {
    error_log('[Sport V3] ' . $error->getMessage());
    http_response_code(500);
}
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="preload" href="assets/fonts/prompt/prompt-thai-400.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css">
    <link rel="stylesheet" href="assets/css/styles.css">
    <title>ระบบกีฬา V3</title>
    <?php require dirname(__DIR__) . '/app/Views/components/scroll-indicator-script.php'; ?>
</head>

<body class="min-h-screen bg-slate-50 p-6 text-slate-900">
    <main class="mx-auto max-w-4xl rounded-xl bg-white p-8 shadow-sm">
    <h1 class="text-3xl font-bold text-blue-700">ระบบประชาสัมพันธ์และรายงานผลการแข่งขันกีฬา V3</h1>

    <?php if ($connected): ?>
        <p>✅ เว็บไซต์ทำงานและเชื่อมต่อฐานข้อมูลสำเร็จ</p>
    <?php else: ?>
        <p>❌ เชื่อมต่อฐานข้อมูลไม่สำเร็จ กรุณาตรวจการตั้งค่า</p>
    <?php endif; ?>


    </main>
</body>

</html>
