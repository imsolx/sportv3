<?php

declare(strict_types=1);

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}
$assetUrl = static fn (string $path): string => e($path . '?v=' . filemtime(BASE_PATH . '/public/' . $path));
?>
<!doctype html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($data['title']) ?> — Sport V3</title>
    <link rel="stylesheet" href="<?= $assetUrl('assets/css/styles.css') ?>">
    <?php if (!empty($bannersPage)): ?>
        <script src="<?= $assetUrl('assets/js/dialog.js') ?>" defer></script>
        <script src="<?= $assetUrl('assets/js/system-banners.js') ?>" defer></script>
    <?php endif; ?>
</head>
<body class="min-h-dvh bg-background font-sans text-foreground antialiased">
    <a href="#main-content" class="sr-only focus:not-sr-only">ข้ามไปยังเนื้อหา</a>
    <header class="border-b border-border bg-surface">
        <div class="mx-auto flex max-w-app flex-wrap items-center justify-between gap-3 px-4 py-4 sm:px-6 lg:px-8">
            <a href="system-dashboard.php" class="font-semibold text-primary">SPORT V3 · ระบบส่วนกลาง</a>
            <form method="post" action="logout.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <button type="submit" class="rounded-control border border-border px-3 py-2 text-sm hover:bg-nav-hover">ออกจากระบบ</button>
            </form>
        </div>
    </header>
    <main id="main-content" tabindex="-1" class="mx-auto max-w-app px-4 py-8 sm:px-6 lg:px-8">
        <?= $content ?>
    </main>
</body>
</html>
