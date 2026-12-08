<?php

/**
 * หน้าที่: แสดง Header สำหรับหน้า Workspace
 * การทำงาน:
 * - ใช้ Full-bleed Background
 * - จำกัดความกว้างด้วย Design Token กลาง
 * - แสดงข้อมูลบัญชีและเมนูออกจากระบบ
 *
 * @var array $data
 */

declare(strict_types=1);

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

// รับข้อมูลบัญชีจาก Backend
$workspaceUser = $data['workspace_user'] ?? [];

$displayName = trim(
    (string) ($workspaceUser['display_name'] ?? '')
);

$email = (string) ($workspaceUser['email'] ?? '');

if ($displayName === '') {
    $displayName = 'บัญชีของฉัน';
}

?>

<header class="relative z-30 w-full shrink-0
               border-b border-border bg-white">

    <!-- Header Content: ใช้มาตรฐานความกว้างกลาง -->
    <div class="mx-auto flex min-h-16
                w-full max-w-app
                items-center justify-between
                gap-4 px-4 py-3
                sm:px-6 lg:px-8">

        <!-- System Branding -->
        <a
            href="tournaments.php"

            class="flex min-w-0 items-center
                   gap-3 rounded-control
                   focus-visible:outline-2
                   focus-visible:outline-offset-2
                   focus-visible:outline-primary">

            <!-- System Logo -->
            <div class="flex size-10 shrink-0
                        items-center justify-center
                        rounded-control bg-primary
                        text-white">

                <i class="fa-solid fa-trophy"
                    aria-hidden="true"></i>

            </div>

            <!-- System Name -->
            <div class="min-w-0">

                <p class="truncate text-card-title
                          font-semibold text-foreground">

                    Sport V3

                </p>

                <p class="text-caption text-muted">

                    Workspace

                </p>

            </div>

        </a>

        <!-- Account Dropdown -->
        <div class="flex shrink-0 items-center gap-2">
        <?php require BASE_PATH . '/app/Views/components/notifications-menu.php'; ?>
        <details
            id="workspace-account"
            data-account-dropdown

            class="group relative shrink-0">

            <summary
                aria-label="เมนูบัญชีผู้ใช้"

                class="flex min-h-11 cursor-pointer
                       list-none items-center gap-3
                       rounded-control px-2 py-1
                       transition-colors
                       hover:bg-background
                       focus-visible:outline-2
                       focus-visible:outline-primary
                       [&::-webkit-details-marker]:hidden">

                <!-- User Avatar -->
                <div class="flex size-10 shrink-0
                            items-center justify-center
                            rounded-full bg-primary-soft
                            text-primary">

                    <i class="fa-solid fa-user"
                        aria-hidden="true"></i>

                </div>

                <!-- Account Name -->
                <span
                    class="hidden max-w-40 truncate
                           text-body font-medium
                           sm:block lg:max-w-56"

                    title="<?= e($displayName) ?>">

                    <?= e($displayName) ?>

                </span>

                <i class="fa-solid fa-chevron-down
                          text-caption text-muted
                          transition-transform
                          group-open:rotate-180"

                    aria-hidden="true"></i>

            </summary>

            <!-- Dropdown Panel -->
            <div class="absolute right-0 top-full
                        mt-2 w-64
                        max-w-[calc(100vw-2rem)]
                        overflow-hidden rounded-card
                        border border-border
                        bg-surface shadow-lg">

                <!-- Account Information -->
                <div class="p-4">

                    <p class="break-words text-body
                              font-medium text-foreground">

                        <?= e($displayName) ?>

                    </p>

                    <?php if ($email !== ''): ?>

                        <p class="mt-1 break-all
                                  text-caption text-muted">

                            <?= e($email) ?>

                        </p>

                    <?php endif; ?>

                </div>

                <!-- Logout: POST พร้อม CSRF Protection -->
                <form
                    method="post"
                    action="logout.php"
                    class="border-t border-border p-2">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e(csrf_token()) ?>">

                    <button
                        type="submit"

                        class="flex min-h-11 w-full
                               cursor-pointer items-center
                               gap-3 rounded-control
                               px-3 py-2 text-left
                               text-body text-danger
                               transition-colors
                               hover:bg-danger-soft
                               focus-visible:outline-2
                               focus-visible:outline-danger">

                        <i class="fa-solid
                                  fa-right-from-bracket"

                            aria-hidden="true"></i>

                        <span>ออกจากระบบ</span>

                    </button>

                </form>

            </div>

        </details>
        </div>

    </div>

</header>