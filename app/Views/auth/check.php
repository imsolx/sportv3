<?php

// หน้าที่: แสดงหน้าตรวจสอบการเชื่อมต่อและ session
// การทำงาน: แสดงผลฐานข้อมูล session และการตรวจ CSRF

/**
 * ข้อมูลที่รับจาก public/auth-check.php
 *
 * @var string $databaseName
 * @var string $sessionMarker
 * @var bool $submitted
 * @var bool $csrfPassed
 */
?>


<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>ตรวจระบบบัญชี — Sport V3</title>

    <link rel="preload" href="assets/fonts/prompt/prompt-thai-400.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css">
    <link rel="stylesheet" href="assets/css/styles.css">
    <?php require dirname(__DIR__) . '/components/scroll-indicator-script.php'; ?>
</head>

<body class="min-h-screen bg-slate-100 text-slate-900">
    <main class="mx-auto max-w-xl px-4 py-12">
        <section class="rounded-2xl bg-white p-6 shadow-sm sm:p-8">
            <p class="text-sm font-medium text-blue-600">
                Phase 2.1
            </p>

            <h1 class="mt-2 text-2xl font-semibold">
                ตรวจพื้นฐานระบบบัญชี
            </h1>

            <dl class="mt-6 space-y-4">
                <div>
                    <dt class="text-sm text-slate-500">
                        ฐานข้อมูล
                    </dt>
                    <dd class="mt-1 font-medium">
                        <?= e($databaseName) ?>
                    </dd>
                </div>

                <div>
                    <dt class="text-sm text-slate-500">
                        Session
                    </dt>
                    <dd class="mt-1 font-medium text-emerald-700">
                        เริ่มทำงานแล้ว
                    </dd>
                </div>

                <div>
                    <dt class="text-sm text-slate-500">
                        หมายเลขทดสอบ Session
                    </dt>
                    <dd class="mt-1 break-all font-mono text-sm">
                        <?= e($sessionMarker) ?>
                    </dd>
                </div>
            </dl>

            <?php if ($submitted): ?>
                <?php if ($csrfPassed): ?>
                    <p
                        role="status"
                        class="mt-6 rounded-lg bg-emerald-50 p-4 text-sm text-emerald-800">
                        ผ่านการตรวจ CSRF และส่งแบบฟอร์มสำเร็จ
                    </p>
                <?php else: ?>
                    <p
                        role="alert"
                        class="mt-6 rounded-lg bg-red-50 p-4 text-sm text-red-700">
                        Token ไม่ถูกต้อง กรุณาโหลดหน้าใหม่แล้วลองอีกครั้ง
                    </p>
                <?php endif; ?>
            <?php endif; ?>

            <form method="post" class="mt-6">
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrf_token()) ?>">

                <button
                    type="submit"
                    class="w-full rounded-lg bg-blue-600 px-4 py-3 font-medium text-white transition hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">
                    ทดสอบ Session และ CSRF
                </button>
            </form>
        </section>
    </main>
</body>

</html>