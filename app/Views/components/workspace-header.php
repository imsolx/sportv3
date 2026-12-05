<?php

/**
 * หน้าที่: แสดงแถบเมนูด้านบนของ Workspace
 * การทำงาน: แสดงชื่อระบบ ข้อมูลบัญชี และเมนูออกจากระบบ
 * รองรับ Responsive Layout และ Keyboard Navigation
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

<header class="relative z-20 border-b border-border bg-surface">

    <div class="mx-auto flex min-h-18 max-w-7xl
                items-center justify-between gap-4
                px-4 sm:px-6 lg:px-8">

        <!-- ชื่อและสัญลักษณ์ของระบบ -->
        <a
            href="tournaments.php"
            class="flex min-w-0 items-center gap-3
                   rounded-control
                   focus-visible:outline-2
                   focus-visible:outline-offset-2
                   focus-visible:outline-primary">

            <div class="flex size-10 shrink-0 items-center
                        justify-center rounded-control
                        bg-primary text-white">

                <i class="fa-solid fa-trophy"
                    aria-hidden="true"></i>

            </div>

            <div class="min-w-0">

                <p class="truncate text-card-title font-semibold">
                    Sport V3
                </p>

                <p class="text-caption text-muted">
                    Workspace
                </p>

            </div>

        </a>

        <!-- เมนูบัญชีผู้ใช้ -->
        <details class="group relative shrink-0">

            <summary
                class="flex min-h-11 cursor-pointer
                       list-none items-center gap-2
                       rounded-control px-2 py-1
                       transition-colors
                       hover:bg-background
                       focus-visible:outline-2
                       focus-visible:outline-primary
                       [&::-webkit-details-marker]:hidden">

                <!-- Avatar เริ่มต้น -->
                <div class="flex size-9 shrink-0
                            items-center justify-center
                            rounded-full bg-primary-soft
                            text-primary">

                    <i class="fa-solid fa-user"
                        aria-hidden="true"></i>

                </div>

                <span class="hidden max-w-40 truncate
                             text-body font-medium sm:block">

                    <?= e($displayName) ?>

                </span>

                <span class="text-body sm:hidden">
                    บัญชี
                </span>

                <i class="fa-solid fa-chevron-down
                          text-caption text-muted
                          transition-transform
                          group-open:rotate-180"
                    aria-hidden="true"></i>

            </summary>

            <!-- Account Dropdown -->
            <div class="absolute right-0 top-full mt-2 w-64
                        overflow-hidden rounded-card
                        border border-border bg-surface
                        shadow-lg">

                <!-- ข้อมูลบัญชี -->
                <div class="border-b border-border p-4">

                    <p class="break-words text-body font-medium">
                        <?= e($displayName) ?>
                    </p>

                    <?php if ($email !== ''): ?>

                        <p class="mt-1 break-all
                                  text-caption text-muted">

                            <?= e($email) ?>

                        </p>

                    <?php endif; ?>

                </div>

                <!-- ออกจากระบบผ่าน POST และ CSRF -->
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

</header>