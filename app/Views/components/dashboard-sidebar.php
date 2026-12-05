<?php

/**
 * หน้าที่: แสดงเมนูด้านซ้ายของ Tournament Dashboard
 * การทำงาน: แสดงข้อมูลโครงการและจัดกลุ่มเมนูตามบทบาท
 * โดยใช้ข้อมูลที่ผ่านการตรวจสอบจาก Backend แล้ว
 *
 * @var array $data
 */

declare(strict_types=1);

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

// รับข้อมูลโครงการที่ผ่านการตรวจสอบสิทธิ์แล้ว
$sidebarTournament = $data['tournament'] ?? null;

if (
    !is_array($sidebarTournament)
    || ($data['error'] ?? '') !== ''
) {
    return;
}

$sidebarTournamentId =
    (string) $sidebarTournament['tournament_id'];

$sidebarProjectName =
    (string) $sidebarTournament['name'];

$sidebarRoleCode =
    (string) $sidebarTournament['role_code'];

$sidebarRoleName =
    (string) $sidebarTournament['role_name'];

// URL ของหน้าภาพรวมโครงการ
$overviewUrl = 'tournament-dashboard.php?tournament_id='
    . rawurlencode($sidebarTournamentId);

// โครงสร้างเมนูที่วางแผนพัฒนาตามบทบาท
// ยังไม่ใช่การอนุญาตสิทธิ์ และยังไม่เปิดใช้งานลิงก์
$plannedMenusByRole = [

    'OPERATION_ADMIN' => [

        [
            'label' => 'จัดการทัวร์นาเมนท์',
            'icon' => 'fa-solid fa-trophy',
        ],
        [
            'label' => 'จัดการทีมงาน',
            'icon' => 'fa-solid fa-users',
        ],
        [
            'label' => 'จัดการกีฬา',
            'icon' => 'fa-solid fa-volleyball',
        ],
        [
            'label' => 'จัดการทีมที่เข้าร่วมแข่งขัน',
            'icon' => 'fa-solid fa-shield-halved',
        ],
        [
            'label' => 'จัดการการแข่งขัน',
            'icon' => 'fa-solid fa-calendar-days',
        ],
        [
            'label' => 'ตรวจสอบผลการแข่งขัน',
            'icon' => 'fa-solid fa-clipboard-check',
        ],

    ],

    'SPORT_MANAGER' => [

        [
            'label' => 'กีฬาที่รับผิดชอบ',
            'icon' => 'fa-solid fa-volleyball',
        ],
        [
            'label' => 'จัดการทีม',
            'icon' => 'fa-solid fa-shield-halved',
        ],
        [
            'label' => 'จัดการการแข่งขัน',
            'icon' => 'fa-solid fa-calendar-days',
        ],
        [
            'label' => 'มอบหมายงาน',
            'icon' => 'fa-solid fa-user-check',
        ],
        [
            'label' => 'บันทึกผลการแข่งขัน',
            'icon' => 'fa-solid fa-clipboard-list',
        ],

    ],

    'MATCH_OFFICIAL' => [

        [
            'label' => 'การแข่งขันที่ได้รับมอบหมาย',
            'icon' => 'fa-solid fa-calendar-days',
        ],
        [
            'label' => 'บันทึกผลการแข่งขัน',
            'icon' => 'fa-solid fa-clipboard-list',
        ],

    ],

    'PUBLIC_RELATION' => [

        [
            'label' => 'ข่าวประชาสัมพันธ์',
            'icon' => 'fa-solid fa-newspaper',
        ],
        [
            'label' => 'ประกาศ',
            'icon' => 'fa-solid fa-bullhorn',
        ],
        [
            'label' => 'สื่อประชาสัมพันธ์',
            'icon' => 'fa-solid fa-images',
        ],

    ],

];

// หากไม่รู้จักบทบาท จะไม่แสดงเมนูจัดการ
$plannedMenus =
    $plannedMenusByRole[$sidebarRoleCode] ?? [];

?>

<div class="flex min-w-0 flex-col gap-5 p-4">

    <!-- กลับไปยัง Workspace -->
    <a
        href="tournaments.php"
        class="flex min-h-11 items-center gap-3
               rounded-control px-3 py-2
               text-body text-muted
               transition-colors
               hover:bg-background
               hover:text-foreground
               focus-visible:outline-2
               focus-visible:outline-primary">

        <i class="fa-solid fa-arrow-left
                  w-5 shrink-0 text-center"
            aria-hidden="true"></i>

        <span>กลับรายการโครงการ</span>

    </a>

    <!-- ข้อมูลโครงการปัจจุบัน -->
    <section class="border-y border-border
                    px-3 py-4">

        <p class="text-caption text-muted">
            โครงการปัจจุบัน
        </p>

        <p class="mt-2 break-words
                  text-card-title font-semibold
                  leading-relaxed">

            <?= e($sidebarProjectName) ?>

        </p>

        <div class="mt-2 flex items-start gap-2
                    text-caption text-muted">

            <i class="fa-solid fa-shield-halved
                      mt-0.5 shrink-0"
                aria-hidden="true"></i>

            <span class="min-w-0 break-words">
                <?= e($sidebarRoleName) ?>
            </span>

        </div>

    </section>

    <!-- เมนูภายในโครงการ -->
    <nav aria-label="เมนูจัดการโครงการ">

        <ul class="space-y-1">

            <!-- หน้าที่เปิดใช้งานแล้ว -->
            <li>

                <a
                    href="<?= e($overviewUrl) ?>"
                    aria-current="page"

                    class="flex min-h-11 items-center
                           gap-3 rounded-control
                           bg-primary-soft px-3 py-2.5
                           text-body font-medium
                           text-primary
                           transition-colors
                           hover:bg-blue-100
                           focus-visible:outline-2
                           focus-visible:outline-primary">

                    <i class="fa-solid fa-table-columns
                              w-5 shrink-0 text-center"
                        aria-hidden="true"></i>

                    <span>ภาพรวมโครงการ</span>

                </a>

            </li>

        </ul>

        <?php if ($plannedMenus !== []): ?>

            <!-- เมนูที่ยังไม่ได้เปิดใช้งาน -->
            <p class="mb-2 mt-5 px-3
                      text-caption text-muted">

                กำลังพัฒนา

            </p>

            <ul class="space-y-1">

                <?php foreach ($plannedMenus as $menu): ?>

                    <li>

                        <span
                            aria-disabled="true"
                            class="flex min-h-11
                                   items-center gap-3
                                   rounded-control
                                   px-3 py-2.5
                                   text-body text-muted
                                   cursor-default">

                            <i
                                class="<?= e($menu['icon']) ?>
                                       w-5 shrink-0 text-center
                                       text-slate-400"
                                aria-hidden="true">
                            </i>

                            <span class="min-w-0 break-words
                                         leading-relaxed">

                                <?= e($menu['label']) ?>

                            </span>

                        </span>

                    </li>

                <?php endforeach; ?>

            </ul>

        <?php endif; ?>

    </nav>

</div>