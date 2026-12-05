<?php

/**
 * หน้าที่: แสดง Header สำหรับพื้นที่จัดการโครงการ
 * การทำงาน: แสดงชื่อโครงการ ข้อมูลบัญชี บทบาท
 * และเมนูสำหรับกลับรายการโครงการหรือออกจากระบบ
 *
 * @var array $data
 */

declare(strict_types=1);

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

// รับข้อมูลโครงการและบัญชีที่ผ่านการตรวจสอบแล้ว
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

?>

<header class="relative z-30 border-b
               border-border bg-white">

    <div class="flex min-h-18 flex-wrap
                items-center gap-x-4 gap-y-3
                px-4 py-3 sm:px-6 lg:px-8">

        <!-- ชื่อและสัญลักษณ์ของระบบ -->
        <div class="flex shrink-0 items-center gap-3">

            <div class="flex size-10 shrink-0
                        items-center justify-center
                        rounded-control bg-primary
                        text-white">

                <i class="fa-solid fa-trophy"
                    aria-hidden="true"></i>

            </div>

            <div>

                <p class="text-card-title font-semibold">
                    Sport V3
                </p>

                <p class="text-caption text-muted">
                    Dashboard
                </p>

            </div>

        </div>

        <!-- เส้นแบ่งระหว่างชื่อระบบกับโครงการ -->
        <div
            class="hidden h-9 w-px
                   shrink-0 bg-border sm:block"
            aria-hidden="true">
        </div>

        <!-- ชื่อโครงการปัจจุบัน -->
        <div class="order-last min-w-0 basis-full
                    border-t border-border pt-3
                    sm:order-none sm:flex-1
                    sm:basis-0 sm:border-t-0
                    sm:pt-0">

            <p class="truncate text-body font-medium"
                title="<?= e($projectName) ?>">

                <?= e($projectName) ?>

            </p>

            <p class="mt-0.5 text-caption text-muted">
                พื้นที่จัดการโครงการ
            </p>

        </div>

        <!-- Account Dropdown -->
        <details class="group relative ml-auto shrink-0">

            <summary
                class="flex min-h-11 cursor-pointer
                       list-none items-center gap-3
                       rounded-control px-2 py-1
                       transition-colors
                       hover:bg-background
                       focus-visible:outline-2
                       focus-visible:outline-primary
                       [&::-webkit-details-marker]:hidden">

                <!-- Avatar -->
                <div class="flex size-10 shrink-0
                            items-center justify-center
                            rounded-full bg-primary-soft
                            text-primary">

                    <i class="fa-solid fa-user"
                        aria-hidden="true"></i>

                </div>

                <!-- ชื่อและบทบาทผู้ใช้งาน -->
                <div class="hidden max-w-40
                            min-w-0 text-left lg:block">

                    <p class="truncate text-body
                              font-medium">

                        <?= e($displayName) ?>

                    </p>

                    <p class="truncate text-caption
                              text-muted">

                        <?= e($roleName) ?>

                    </p>

                </div>

                <span class="sr-only lg:hidden">
                    เมนูบัญชีผู้ใช้
                </span>

                <i class="fa-solid fa-chevron-down
                          text-caption text-muted
                          transition-transform
                          group-open:rotate-180"
                    aria-hidden="true"></i>

            </summary>

            <!-- Dropdown Content -->
            <div class="absolute right-0 top-full
                        mt-2 w-64 max-w-[calc(100vw-2rem)]
                        overflow-hidden rounded-card
                        border border-border bg-surface
                        shadow-lg">

                <!-- ข้อมูลบัญชี -->
                <div class="border-b border-border p-4">

                    <p class="break-words text-body
                              font-medium">

                        <?= e($displayName) ?>

                    </p>

                    <?php if ($email !== ''): ?>

                        <p class="mt-1 break-all
                                  text-caption text-muted">

                            <?= e($email) ?>

                        </p>

                    <?php endif; ?>

                    <div class="mt-3 inline-flex
                                max-w-full items-center
                                gap-2 rounded-control
                                bg-primary-soft px-2.5
                                py-1.5 text-caption
                                text-primary">

                        <i class="fa-solid fa-shield-halved
                                  shrink-0"
                            aria-hidden="true"></i>

                        <span class="min-w-0 break-words">
                            <?= e($roleName) ?>
                        </span>

                    </div>

                </div>

                <!-- กลับไปเลือกโครงการ -->
                <div class="p-2">

                    <a
                        href="tournaments.php"
                        class="flex min-h-11 w-full
                               items-center gap-3
                               rounded-control px-3 py-2
                               text-body text-foreground
                               transition-colors
                               hover:bg-background
                               focus-visible:outline-2
                               focus-visible:outline-primary">

                        <i class="fa-solid fa-layer-group"
                            aria-hidden="true"></i>

                        <span>กลับรายการโครงการ</span>

                    </a>

                </div>

                <!-- ออกจากระบบด้วย POST และ CSRF -->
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

</header>