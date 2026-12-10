<?php

declare(strict_types=1);

/**
 * หน้าที่: แสดง Navigation ภายในโครงการ
 * การทำงาน:
 * - รับรายการเมนูที่ผ่านการคัดกรอง Permission
 * - ใช้มาตรฐาน Global Design System
 * - รองรับ Expanded และ Collapsed Sidebar
 *
 * @var array $data
 */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

// รับข้อมูลโครงการที่ผ่านการตรวจสอบจาก Backend
$sidebarTournament = $data['tournament'] ?? null;

if (
    !is_array($sidebarTournament)
    || ($data['error'] ?? '') !== ''
) {
    return;
}

$sidebarTournamentId =
    (string) $sidebarTournament['tournament_id'];

$activeMenu = $data['active_menu'] ?? 'overview';

// รับเฉพาะเมนูที่ผ่าน Navigation Service
$plannedMenus = $data['dashboard_menus'] ?? [];

if (!is_array($plannedMenus)) {
    $plannedMenus = [];
}

// ==========================================
// เปิดใช้งานเมนูจัดการทัวร์นาเมนท์
// ==========================================

$readyMenus = [];
$remainingPlannedMenus = [];


$readyPaths = [
    'tournament' => 'tournament-management.php',
    'staff' => 'tournament-staff.php',
    'sports' => 'tournament-sports.php',
    'staff-assignments' => 'tournament-assignments.php',
    'teams' => 'tournament-teams.php',
    'competitions' => 'tournament-competitions.php',
    'results-review' => 'tournament-result-reviews.php',
    'assigned-matches' => 'tournament-competitions.php',

    // Public Relation
    'news' => 'tournament-news.php',
];



foreach ($plannedMenus as $menu) {
    $key = $menu['key'] ?? '';
    if (isset($readyPaths[$key])) {
        $readyMenus[] = $menu + [
            'url' => $readyPaths[$key] . '?tournament_id=' . rawurlencode($sidebarTournamentId),
        ];
        continue;
    }
    $remainingPlannedMenus[] = $menu;
}


// URL หน้าภาพรวมโครงการ
$overviewUrl = 'tournament-dashboard.php?tournament_id='
    . rawurlencode($sidebarTournamentId);


// ==========================================
// 1. Shared Navigation Styles
// ==========================================

// โครงสร้างพื้นฐานของเมนู
$menuItemClass = '
    flex min-h-control w-full
    items-center gap-3
    rounded-control px-3 py-2.5
    text-menu
    lg:[[data-collapsed=true]_&]:justify-center
    lg:[[data-collapsed=true]_&]:gap-0
';

// ขนาดไอคอนตาม Design Token
$menuIconClass = '
    w-icon-md shrink-0
    text-center text-icon-md
    leading-none
';

// ข้อความเมนูหนึ่งบรรทัด
// ซ่อนข้อความเมื่อ Sidebar ถูกย่อ
$menuLabelClass = '
    min-w-0 truncate leading-relaxed
    lg:in-data-[collapsed=true]:sr-only
';

// เมนูปกติ
$normalMenuClass = '
    font-medium
    text-nav-text
    transition-colors
    hover:bg-nav-hover
    hover:text-nav-hover-text
';

// เมนูที่กำลังใช้งาน
$activeMenuClass = '
    bg-nav-active
    font-semibold
    text-nav-active-text
';

// เมนูที่ยังไม่เปิดใช้งาน
$disabledMenuClass = '
    cursor-default
    font-normal
    text-nav-disabled
';

// Keyboard Accessibility
$focusClass = '
    focus-visible:outline-2
    focus-visible:outline-offset-2
    focus-visible:outline-primary
';

?>

<!-- Sidebar Navigation Container -->
<div class="flex min-w-0 flex-col gap-4 p-4
            lg:in-data-[collapsed=true]:px-2">

    <!-- กลับรายการโครงการ -->
    <a
        href="tournaments.php"
        title="กลับรายการโครงการ"

        class="<?= e($menuItemClass) ?>
               <?= e($normalMenuClass) ?>
               <?= e($focusClass) ?>">

        <i
            class="fa-solid fa-arrow-left
                   <?= e($menuIconClass) ?>"
            aria-hidden="true">
        </i>

        <span class="<?= e($menuLabelClass) ?>">

            กลับรายการโครงการ

        </span>

    </a>

    <!-- Navigation Divider -->
    <div
        class="border-t border-border"
        aria-hidden="true">
    </div>

    <!-- เมนูภายในโครงการ -->
    <nav aria-label="เมนูจัดการโครงการ">

        <p class="mb-2 px-3
                  text-caption font-medium
                  text-muted
                  lg:in-data-[collapsed=true]:sr-only">

            การจัดการโครงการ

        </p>

        <!-- เมนูภาพรวมสำหรับสมาชิกโครงการ -->
        <ul class="space-y-1">

            <li>

                <a
                    href="<?= e($overviewUrl) ?>"
                    title="ภาพรวมโครงการ"

                    <?php if ($activeMenu === 'overview'): ?>

                    aria-current="page"

                    <?php endif; ?>

                    class="<?= e($menuItemClass) ?>

                           <?= e(
                                $activeMenu === 'overview'
                                    ? $activeMenuClass
                                    : $normalMenuClass
                            ) ?>

                           <?= e($focusClass) ?>">

                    <i
                        class="fa-solid fa-table-columns
                               <?= e($menuIconClass) ?>"
                        aria-hidden="true">
                    </i>

                    <span class="<?= e($menuLabelClass) ?>">

                        ภาพรวมโครงการ

                    </span>

                </a>

            </li>

            <?php foreach ($readyMenus as $menu): ?>
                <?php $isActive = $activeMenu === $menu['key']; ?>
                <!-- เมนูจัดการที่เปิดใช้งาน -->
                <li>
                    <a
                        href="<?= e($menu['url']) ?>"
                        title="<?= e($menu['label']) ?>"

                        <?php if ($isActive): ?>
                        aria-current="page"
                        <?php endif; ?>

                        class="<?= e($menuItemClass) ?>
                               <?= e(
                                    $isActive
                                        ? $activeMenuClass
                                        : $normalMenuClass
                                ) ?>
                               <?= e($focusClass) ?>">

                        <i
                            class="<?= e($menu['icon']) ?>
                                   <?= e($menuIconClass) ?>"
                            aria-hidden="true">
                        </i>

                        <span class="<?= e($menuLabelClass) ?>">
                            <?= e($menu['label']) ?>
                        </span>

                    </a>
                </li>
            <?php endforeach; ?>

        </ul>


        <!-- ==================================
             Permission-based Navigation
        =================================== -->

        <?php if ($remainingPlannedMenus !== []): ?>

            <div class="mt-4">

                <p class="mb-2 px-3
                          text-caption font-medium
                          text-muted
                          lg:in-data-[collapsed=true]:sr-only">

                    กำลังพัฒนา

                </p>

                <ul class="space-y-1">

                    <?php foreach ($remainingPlannedMenus as $menu): ?>

                        <li>

                            <!--
                                แสดงเฉพาะเมนูที่ผ่าน Permission
                                ยังไม่เปิดลิงก์จนกว่า Endpoint
                                ของโมดูลจะพร้อมใช้งาน
                            -->
                            <span
                                role="link"
                                aria-disabled="true"

                                title="<?= e(
                                            $menu['label']
                                                . ' (กำลังพัฒนา)'
                                        ) ?>"

                                class="<?= e($menuItemClass) ?>
                                       <?= e($disabledMenuClass) ?>">

                                <i
                                    class="<?= e($menu['icon']) ?>
                                           <?= e($menuIconClass) ?>
                                           text-nav-disabled-icon"

                                    aria-hidden="true">
                                </i>

                                <span class="<?= e($menuLabelClass) ?>">

                                    <?= e($menu['label']) ?>

                                </span>

                            </span>

                        </li>

                    <?php endforeach; ?>

                </ul>

            </div>

        <?php endif; ?>

    </nav>

</div>