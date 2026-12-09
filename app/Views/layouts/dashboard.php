<?php

declare(strict_types=1);

/**
 * หน้าที่: กำหนด Layout กลางของ Dashboard
 * การทำงาน:
 * - Full-bleed Background และ Constrained Content
 * - รองรับ Desktop Collapsible Sidebar
 * - เตรียมโครงสร้าง Mobile Drawer
 * - โหลด CSS และ JavaScript พร้อม Cache Busting
 *
 * @var array $data
 * @var string $content
 * @var string $dashboardHeader
 * @var string $dashboardSidebar
 */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

// CSS Cache Busting
$cssPath = BASE_PATH . '/public/assets/css/styles.css';

$cssVersion = is_file($cssPath)
    ? filemtime($cssPath)
    : false;

$cssUrl = 'assets/css/styles.css';

if ($cssVersion !== false) {
    $cssUrl .= '?v=' . $cssVersion;
}

// JavaScript Cache Busting
$jsPath = BASE_PATH . '/public/assets/js/dashboard.js';

$hasDashboardScript = is_file($jsPath);

$jsVersion = $hasDashboardScript
    ? filemtime($jsPath)
    : false;

$jsUrl = 'assets/js/dashboard.js';

if ($jsVersion !== false) {
    $jsUrl .= '?v=' . $jsVersion;
}

// รับ HTML จาก Component
$dashboardHeader = $dashboardHeader ?? '';
$dashboardSidebar = $dashboardSidebar ?? '';

$hasSidebar = trim($dashboardSidebar) !== '';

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

    <!-- Local Font -->
    <link
        rel="preload"
        href="assets/fonts/prompt/prompt-thai-400.woff2"
        as="font"
        type="font/woff2"
        crossorigin>

    <!-- Font Awesome -->
    <?php if (!empty($dashboardSystemIcons)): ?>
        <link rel="stylesheet" href="assets/css/system-icons.css?v=<?= filemtime(BASE_PATH . '/public/assets/css/system-icons.css') ?>">
    <?php else: ?>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css">
    <?php endif; ?>

    <!-- Tailwind CSS -->
    <link
        rel="stylesheet"
        href="<?= e($cssUrl) ?>">

    <!-- Dashboard JavaScript -->
    <?php if ($hasDashboardScript): ?>

        <script
            src="<?= e($jsUrl) ?>"
            defer>
        </script>

    <?php endif; ?>

    <?php foreach ($dashboardPageScripts ?? [] as $script): ?>
        <?php $scriptVersion = filemtime(BASE_PATH . '/public/' . $script); ?>
        <script src="<?= e($script . '?v=' . $scriptVersion) ?>" defer></script>
    <?php endforeach; ?>

    <?php require dirname(__DIR__) . '/components/scroll-indicator-script.php'; ?>
</head>

<body class="flex min-h-dvh w-full flex-col
             bg-surface font-sans
             text-foreground antialiased
             lg:h-dvh lg:overflow-hidden">

    <!-- Accessibility: Skip Navigation -->
    <a
        id="dashboard-skip-link"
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


    <!-- ======================================
         Dashboard Header
    ======================================= -->

    <?php if ($dashboardHeader !== ''): ?>

        <div
            id="dashboard-header-region"

            class="relative z-30 w-full
                   shrink-0 border-b
                   border-border bg-surface">

            <div class="mx-auto w-full max-w-app
                        [&>header]:border-b-0">

                <?= $dashboardHeader ?>

            </div>

        </div>

    <?php endif; ?>


    <!-- ======================================
         Mobile Drawer Backdrop
    ======================================= -->

    <?php if ($hasSidebar): ?>

        <div
            id="mobile-sidebar-backdrop"
            data-mobile-sidebar-backdrop
            hidden
            aria-hidden="true"

            class="fixed inset-0 z-40
                   bg-slate-950/40
                   lg:hidden">

        </div>

    <?php endif; ?>


    <!-- Dashboard Body -->
    <div class="flex min-w-0 flex-1
                lg:min-h-0">

        <!-- Left Gutter -->
        <div
            class="hidden flex-1 lg:block
                   <?= $hasSidebar
                        ? 'bg-nav-background'
                        : 'bg-surface' ?>"

            aria-hidden="true">

        </div>


        <!-- Dashboard Shell -->
        <div
            id="dashboard-shell"

            class="flex w-full max-w-app
                   min-w-0 shrink-0 flex-col
                   lg:min-h-0 lg:flex-row">


            <!-- ==================================
                 Shared Desktop / Mobile Sidebar
            =================================== -->

            <?php if ($hasSidebar): ?>

                <aside
                    id="dashboard-sidebar"
                    data-collapsed="false"
                    <?php if (isset($dashboardSidebarStorageKey)): ?>
                        data-sidebar-storage-key="<?= e($dashboardSidebarStorageKey) ?>"
                    <?php endif; ?>

                    class="w-full shrink-0
                           border-b border-border
                           bg-nav-background

                           lg:min-h-0
                           lg:w-sidebar
                           lg:overflow-y-auto
                           lg:border-b-0 lg:border-r
                           lg:data-[collapsed=true]:w-sidebar-collapsed

                           motion-safe:transition-[width]
                           motion-safe:duration-200
                           motion-safe:ease-in-out

                           max-lg:data-[mobile-open=false]:hidden
                           max-lg:data-[mobile-open=true]:fixed
                           max-lg:data-[mobile-open=true]:inset-y-0
                           max-lg:data-[mobile-open=true]:left-0
                           max-lg:data-[mobile-open=true]:z-50
                           max-lg:data-[mobile-open=true]:w-sidebar
                           max-lg:data-[mobile-open=true]:max-w-[85vw]
                           max-lg:data-[mobile-open=true]:overflow-y-auto
                           max-lg:data-[mobile-open=true]:overscroll-contain
                           max-lg:data-[mobile-open=true]:border-b-0
                           max-lg:data-[mobile-open=true]:border-r
                           max-lg:data-[mobile-open=true]:shadow-xl">


                    <!-- Mobile Drawer Header -->
                    <div
                        id="mobile-sidebar-heading"
                        hidden

                        class="border-b border-border
                               px-4 py-3 lg:hidden">

                        <div class="flex items-center
                                    justify-between gap-3">

                            <h2
                                id="mobile-sidebar-title"

                                class="text-card-title
                                       font-semibold
                                       text-foreground">

                                <?= e($dashboardSidebarTitle ?? 'เมนูโครงการ') ?>

                            </h2>

                            <!-- Mobile Close Button -->
                            <button
                                type="button"
                                data-mobile-sidebar-close

                                aria-label="ปิดเมนู"
                                title="ปิดเมนู"

                                class="flex min-h-control
                                       min-w-control
                                       shrink-0 cursor-pointer
                                       items-center justify-center
                                       rounded-control
                                       bg-nav-hover
                                       text-icon-md
                                       text-nav-icon
                                       transition-colors
                                       hover:bg-nav-active
                                       hover:text-nav-active-text
                                       focus-visible:outline-2
                                       focus-visible:outline-primary">

                                <?php if (!empty($dashboardSystemIcons)): ?>
                                    <i class="system-icon fa-xmark" aria-hidden="true"></i>
                                <?php else: ?>
                                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                                <?php endif; ?>

                            </button>

                        </div>

                    </div>

                    <!-- Shared Navigation Component -->
                    <?= $dashboardSidebar ?>

                </aside>

            <?php endif; ?>


            <!-- ==================================
                 Main Content
            =================================== -->

            <main
                id="main-content"
                tabindex="-1"

                class="min-w-0 flex-1
                       bg-surface
                       px-page-mobile py-section
                       sm:px-page-tablet
                       lg:min-h-0
                       lg:overflow-y-auto
                       lg:px-page-desktop
                       lg:py-page-desktop">

                <div class="mx-auto w-full max-w-content">

                    <?= $content ?>

                </div>

            </main>

        </div>


        <!-- Right Gutter -->
        <div
            class="hidden flex-1
                   bg-surface lg:block"

            aria-hidden="true">

        </div>

    </div>

</body>

</html>
