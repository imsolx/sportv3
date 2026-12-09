<?php

declare(strict_types=1);

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

$user = $data['user'];
$buttonClass = 'flex size-control shrink-0 items-center justify-center rounded-control bg-nav-hover text-icon-md text-nav-icon hover:bg-nav-active focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary [&[hidden]]:hidden';
?>
<header class="bg-surface">
    <div class="flex min-h-18 items-center gap-3 px-page-mobile py-3 sm:px-page-tablet lg:px-page-desktop">
        <button type="button" data-sidebar-toggle hidden class="<?= $buttonClass ?> max-lg:hidden"
            aria-controls="dashboard-sidebar" aria-expanded="true" aria-label="ย่อแถบเมนู">
            <i class="system-icon fa-bars" aria-hidden="true"></i>
        </button>
        <button type="button" data-mobile-sidebar-toggle data-mobile-sidebar-label="เมนูระบบส่วนกลาง" hidden class="<?= $buttonClass ?> lg:hidden"
            aria-controls="dashboard-sidebar" aria-expanded="false" aria-label="เปิดเมนูระบบส่วนกลาง">
            <i class="system-icon fa-bars" aria-hidden="true"></i>
        </button>

        <div class="flex min-w-0 items-center gap-3">
            <span class="grid size-10 shrink-0 place-items-center rounded-control bg-primary text-icon-md text-white" aria-hidden="true">
                <i class="system-icon fa-layer-group"></i>
            </span>
            <div class="min-w-0">
                <p class="truncate text-card-title font-semibold">Sport V3</p>
                <p class="truncate text-caption text-muted">ระบบส่วนกลาง</p>
            </div>
        </div>

        <details class="group relative ml-auto min-w-0 max-w-52 shrink" data-account-dropdown>
            <summary class="flex min-h-control cursor-pointer list-none items-center gap-2 rounded-control px-2 py-1 text-menu hover:bg-nav-hover focus-visible:outline-2 focus-visible:outline-primary [&::-webkit-details-marker]:hidden">
                <span class="grid size-8 shrink-0 place-items-center rounded-full bg-nav-active text-nav-active-text" aria-hidden="true">
                    <i class="system-icon fa-user"></i>
                </span>
                <span class="sr-only">บัญชี</span>
                <span class="hidden truncate font-medium sm:block"><?= e((string) $user['display_name']) ?></span>
                <span class="shrink-0 text-caption text-muted" aria-hidden="true">▾</span>
            </summary>
            <div class="absolute end-0 z-40 mt-2 w-60 max-w-[calc(100vw-2rem)] rounded-panel border border-border bg-surface p-2 shadow-lg">
                <div class="border-b border-border px-3 py-2">
                    <p class="wrap-break-word text-menu font-semibold"><?= e((string) $user['display_name']) ?></p>
                    <p class="mt-1 wrap-break-word text-caption text-muted"><?= e((string) $user['email']) ?></p>
                </div>
                <a href="auth-status.php" class="mt-1 block rounded-control px-3 py-2 text-menu hover:bg-nav-hover">สถานะการเข้าสู่ระบบ</a>
                <form method="post" action="logout.php">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <button type="submit" class="w-full rounded-control px-3 py-2 text-start text-menu hover:bg-nav-hover">ออกจากระบบ</button>
                </form>
            </div>
        </details>
    </div>
</header>
