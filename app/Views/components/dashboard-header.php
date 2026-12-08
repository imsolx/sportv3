<?php

declare(strict_types=1);

/**
 * หน้าที่: แสดง Header กลางสำหรับ Dashboard
 * การทำงาน:
 * - แสดงชื่อระบบและโครงการปัจจุบัน
 * - รองรับ Desktop Sidebar Toggle
 * - เตรียม Mobile Drawer Toggle
 * - แสดงข้อมูลบัญชีและ Logout
 *
 * @var array $data
 */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

// รับข้อมูลจาก Backend
$dashboardTournament = $data['tournament'] ?? null;
$dashboardUser = $data['dashboard_user'] ?? [];

if (
    !is_array($dashboardTournament)
    || ($data['error'] ?? '') !== ''
) {
    return;
}

$projectName = (string) $dashboardTournament['name'];
$roleName = (string) $dashboardTournament['role_name'];

$displayName = trim(
    (string) ($dashboardUser['display_name'] ?? '')
);

$email = (string) ($dashboardUser['email'] ?? '');

if ($displayName === '') {
    $displayName = 'บัญชีของฉัน';
}

// ใช้รูปแบบปุ่ม Navigation ร่วมกัน
$navigationButtonClass = '
    flex min-h-control min-w-control
    shrink-0 cursor-pointer
    items-center justify-center
    rounded-control bg-nav-hover
    text-icon-md text-nav-icon
    transition-colors
    hover:bg-nav-active
    hover:text-nav-active-text
    focus-visible:outline-2
    focus-visible:outline-offset-2
    focus-visible:outline-primary
    [&[hidden]]:hidden
';


// ==========================================
// Tournament Branding
// ==========================================

$projectId = (string) (
    $dashboardTournament['tournament_id'] ?? ''
);

$logoAssetId = (string) (
    $dashboardTournament['logo_asset_id'] ?? ''
);

$hasProjectLogo =
    ctype_digit($projectId)
    && ltrim($projectId, '0') !== ''
    && ctype_digit($logoAssetId)
    && ltrim($logoAssetId, '0') !== '';

$projectLogoUrl = 'tournament-media.php?tournament_id='
    . rawurlencode($projectId)
    . '&kind=logo';


?>

<header class="relative z-30 border-b
               border-border bg-surface">

    <div class="flex min-h-18 flex-wrap
                items-center gap-x-4 gap-y-3
                px-page-mobile py-3
                sm:px-page-tablet
                lg:px-page-desktop">


        <!-- ==================================
             1. Navigation Controls
        =================================== -->

        <div class="flex shrink-0 items-center gap-3">

            <!-- Desktop Sidebar Toggle -->
            <button
                type="button"
                id="sidebar-toggle"
                data-sidebar-toggle
                hidden

                aria-controls="dashboard-sidebar"
                aria-expanded="true"
                aria-label="ย่อแถบเมนู"
                title="ย่อแถบเมนู"

                class="<?= e($navigationButtonClass) ?>
                       max-lg:hidden">

                <i
                    class="fa-solid fa-bars"
                    aria-hidden="true">
                </i>

            </button>


            <!-- Mobile Drawer Toggle -->
            <button
                type="button"
                id="mobile-sidebar-toggle"
                data-mobile-sidebar-toggle
                hidden

                aria-controls="dashboard-sidebar"
                aria-expanded="false"
                aria-label="เปิดเมนูโครงการ"
                title="เปิดเมนูโครงการ"

                class="<?= e($navigationButtonClass) ?>
                       lg:hidden">

                <i
                    class="fa-solid fa-bars"
                    aria-hidden="true">
                </i>

            </button>


            <!-- ==================================
                 2. System Branding
            =================================== -->



            <!-- Tournament Logo / Default Icon -->
            <div class="relative flex size-10 shrink-0
            items-center justify-center
            overflow-hidden rounded-control
            bg-primary text-icon-md text-white">

                <!-- ไอคอนเริ่มต้น -->
                <i
                    class="fa-solid fa-trophy"
                    aria-hidden="true">
                </i>

                <!-- โลโก้เต็มกรอบโดยรักษาสัดส่วนภาพ -->
                <?php if ($hasProjectLogo): ?>

                    <img
                        src="<?= e($projectLogoUrl) ?>"
                        alt=""
                        width="40"
                        height="40"
                        decoding="async"
                        onerror="this.remove()"
                        class="absolute inset-0
                   h-full w-full
                   bg-surface
                   object-cover object-center">

                <?php endif; ?>

            </div>



            <div class="min-w-0">

                <p class="whitespace-nowrap
                          text-card-title
                          font-semibold">

                    Sport V3

                </p>

                <p class="text-caption text-muted">

                    Dashboard

                </p>

            </div>

        </div>


        <!-- Header Divider -->
        <div
            class="hidden h-9 w-px
                   shrink-0 bg-border sm:block"
            aria-hidden="true">
        </div>


        <!-- ==================================
             3. Current Tournament
        =================================== -->

        <div class="order-last min-w-0 basis-full
                    border-t border-border pt-3
                    sm:order-none sm:flex-1
                    sm:basis-0 sm:border-t-0
                    sm:pt-0">

            <p
                class="truncate text-card-title
                       font-semibold text-foreground"

                title="<?= e($projectName) ?>">

                <?= e($projectName) ?>

            </p>

            <p class="mt-0.5 text-caption text-muted">

                พื้นที่จัดการโครงการ

            </p>

        </div>


        <!-- ==================================
             4. Account Dropdown
        =================================== -->

        <div class="ml-auto flex shrink-0 items-center gap-2">
        <?php require BASE_PATH . '/app/Views/components/notifications-menu.php'; ?>
        <details
            id="dashboard-account"
            data-account-dropdown

            class="group relative shrink-0">

            <summary
                class="flex min-h-control
                       cursor-pointer list-none
                       items-center gap-3
                       rounded-control px-2 py-1
                       transition-colors
                       hover:bg-nav-hover
                       focus-visible:outline-2
                       focus-visible:outline-primary
                       [&::-webkit-details-marker]:hidden">


                <!-- Avatar -->
                <div class="flex size-10 shrink-0
                            items-center justify-center
                            rounded-full bg-primary-soft
                            text-icon-md text-primary">

                    <i
                        class="fa-solid fa-user"
                        aria-hidden="true">
                    </i>

                </div>


                <!-- User Name and Role -->
                <div class="hidden max-w-40
                            min-w-0 text-left lg:block">

                    <p class="truncate text-menu
                              font-semibold
                              text-foreground">

                        <?= e($displayName) ?>

                    </p>

                    <p class="truncate
                              text-caption text-muted">

                        <?= e($roleName) ?>

                    </p>

                </div>

                <span class="sr-only lg:hidden">

                    เมนูบัญชีผู้ใช้

                </span>

                <i
                    class="fa-solid fa-chevron-down
                           text-caption text-muted
                           transition-transform
                           group-open:rotate-180"

                    aria-hidden="true">
                </i>

            </summary>


            <!-- ==================================
                 5. Dropdown Content
            =================================== -->

            <div class="absolute right-0 top-full
                        z-30 mt-2 w-64
                        max-w-[calc(100vw-2rem)]
                        overflow-hidden
                        rounded-card border
                        border-border bg-surface
                        shadow-lg">

                <!-- Account Information -->
                <div class="border-b border-border p-4">

                    <p class="break-words
                              text-card-title
                              font-semibold
                              text-foreground">

                        <?= e($displayName) ?>

                    </p>

                    <?php if ($email !== ''): ?>

                        <p class="mt-1 break-all
                                  text-caption
                                  text-muted">

                            <?= e($email) ?>

                        </p>

                    <?php endif; ?>

                    <div class="mt-3 inline-flex
                                max-w-full items-center
                                gap-2 rounded-control
                                bg-primary-soft
                                px-2.5 py-1.5
                                text-caption text-primary">

                        <i
                            class="fa-solid fa-shield-halved
                                   shrink-0"

                            aria-hidden="true">
                        </i>

                        <span class="min-w-0 break-words">

                            <?= e($roleName) ?>

                        </span>

                    </div>

                </div>


                <!-- ==================================
                     6. Logout
                =================================== -->

                <form
                    method="post"
                    action="logout.php"
                    class="p-2">

                    <input
                        type="hidden"
                        name="csrf_token"

                        value="<?= e(csrf_token()) ?>">

                    <button
                        type="submit"

                        class="flex min-h-control
                               w-full cursor-pointer
                               items-center gap-3
                               rounded-control px-3 py-2
                               text-left text-menu
                               font-medium text-danger
                               transition-colors
                               hover:bg-danger-soft
                               focus-visible:outline-2
                               focus-visible:outline-danger">

                        <i
                            class="fa-solid fa-right-from-bracket
                                   w-icon-md shrink-0
                                   text-center text-icon-md"

                            aria-hidden="true">
                        </i>

                        <span>ออกจากระบบ</span>

                    </button>

                </form>

            </div>

        </details>
        </div>

    </div>

</header>