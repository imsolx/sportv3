<?php

declare(strict_types=1);

/**
 * Staff Assignment Management — View
 *
 * หน้าที่:
 * - แสดงรายการกีฬาตามสิทธิ์
 * - แยกการมอบหมายตามหน้าที่
 * - ส่ง POST สำหรับมอบหมายและถอนงาน
 * - แสดงสถานะและข้อจำกัดของการมอบหมาย
 *
 * @var array $data
 */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

// ==========================================
// 1. ตรวจสอบ View Context
// ==========================================

$httpStatus = (int) ($data['http_status'] ?? 500);
$tournament = $data['tournament'] ?? null;

if (
    !in_array($httpStatus, [200, 409, 422], true)
    || !is_array($tournament)
) {
?>
    <section class="min-w-0 space-y-4">
        <h1 class="text-page-title font-semibold">
            มอบหมายงาน
        </h1>

        <p role="alert"
            class="rounded-control bg-danger-soft p-3 text-menu text-danger">
            ไม่สามารถเปิดข้อมูลการมอบหมายงานได้
        </p>
    </section>
<?php
    return;
}

$tournamentId = (string) $tournament['tournament_id'];

$sports = $data['sports'];
$sport = $data['sport'];
$staff = $data['staff'];
$assignments = $data['assignments'];

$selectedSportId = $data['selected_sport_id'];

$formUrl = $data['form_url'];
$pageUrl = $data['page_url'];

$notice = (string) ($data['notice'] ?? '');
$error = (string) ($data['error'] ?? '');

$isPreview = $data['is_role_preview'] === true;

$isAdmin = $data['role_code'] === 'OPERATION_ADMIN';

$canEdit = $data['can_edit'] === true
    && !$isPreview
    && $sport !== null;

$csrf = $canEdit ? $data['csrf_token'] : '';


// ==========================================
// 2. Labels และ Design System
// ==========================================

$dutyLabels = $data['duty_labels'];

$roleLabels = [
    'SPORT_MANAGER' => 'ผู้จัดการกีฬา',
    'MATCH_OFFICIAL' => 'เจ้าหน้าที่การแข่งขัน',
    'PUBLIC_RELATION' => 'เจ้าหน้าที่ประชาสัมพันธ์',
    'OPERATION_ADMIN' => 'ผู้จัดการโครงการ',
];

$statusLabels = [
    'PREPARING' => 'อยู่ระหว่างจัดเตรียม',
    'ONGOING' => 'กำลังแข่งขัน',
    'COMPLETED' => 'แข่งขันเสร็จสิ้น',
    'CANCELLED' => 'ยกเลิกการแข่งขัน',
];

$staffStatusLabels = [
    'ACTIVE' => 'ใช้งาน',
    'SUSPENDED' => 'ระงับ',
    'REMOVED' => 'นำออกแล้ว',
];

$sections = [
    'MANAGER' => [
        'title' => 'ผู้จัดการกีฬา',
        'icon' => 'fa-solid fa-user-tie',
        'placeholder' => 'เลือกผู้จัดการกีฬา',
        'empty' => 'ยังไม่มีผู้จัดการกีฬา',
    ],
    'REFEREE' => [
        'title' => 'กรรมการ',
        'icon' => 'fa-solid fa-user-check',
        'placeholder' => 'เลือกกรรมการ',
        'empty' => 'ยังไม่มีกรรมการที่ได้รับมอบหมาย',
    ],
    'SCORER' => [
        'title' => 'ผู้บันทึกคะแนน',
        'icon' => 'fa-solid fa-clipboard-list',
        'placeholder' => 'เลือกผู้บันทึกคะแนน',
        'empty' => 'ยังไม่มีผู้บันทึกคะแนน',
    ],
];

$inputClass = 'block min-h-control w-full min-w-0
    rounded-control border border-border bg-surface
    px-3 py-2 text-menu text-foreground
    focus-visible:outline-2 focus-visible:outline-primary';

$primaryClass = 'inline-flex min-h-control
    items-center justify-center gap-2 rounded-control
    bg-primary px-4 py-2 text-menu font-medium text-white
    hover:bg-primary-hover focus-visible:outline-2
    focus-visible:outline-offset-2
    focus-visible:outline-primary';

$secondaryClass = 'inline-flex min-h-control
    items-center justify-center gap-2 rounded-control
    border border-border bg-surface px-4 py-2
    text-menu font-medium text-foreground
    hover:bg-nav-hover focus-visible:outline-2
    focus-visible:outline-primary';

$dangerClass = 'inline-flex min-h-control
    items-center justify-center gap-2 rounded-control
    border border-danger/20 bg-danger-soft px-3 py-2
    text-menu font-medium text-danger
    hover:bg-danger/10 focus-visible:outline-2
    focus-visible:outline-danger';


// ==========================================
// 3. จัดกลุ่มการมอบหมาย
// ==========================================

$grouped = [];
$assignedKeys = [];

foreach ($assignments as $assignment) {

    $duty = $assignment['duty'];
    $staffId = (string) $assignment['staff_id'];

    $grouped[$duty][] = $assignment;

    // ป้องกันการแสดงตัวเลือกที่มอบหมายแล้ว
    $assignedKeys[$duty][$staffId] = true;
}

// รักษาการแสดงข้อมูลหน้าที่เดิม
// แม้ยังไม่รองรับการจัดการหน้าที่นั้นในโมดูลนี้
foreach ($grouped as $duty => $members) {

    if (!isset($sections[$duty])) {

        $sections[$duty] = [
            'title' => $dutyLabels[$duty] ?? $duty,
            'icon' => 'fa-solid fa-users',
            'placeholder' => '',
            'empty' => '',
        ];
    }
}


// ==========================================
// 4. เตรียมเจ้าหน้าที่ตามหน้าที่
// ==========================================

$availableByDuty = [];

foreach ($staff as $member) {

    $staffId = (string) $member['staff_id'];

    foreach ($member['allowed_duties'] as $duty => $label) {

        if (isset($assignedKeys[$duty][$staffId])) {
            continue;
        }

        $availableByDuty[$duty][] = $member;
    }
}

// จำนวนเจ้าหน้าที่ไม่ซ้ำ
$uniqueStaffCount = count(
    array_unique(array_column($assignments, 'staff_id'))
);

?>

<section class="w-full min-w-0 space-y-section"
    aria-labelledby="assignment-heading">

    <!-- 5. Page Header -->

    <header class="space-y-1">

        <h1 id="assignment-heading"
            class="text-page-title font-semibold text-foreground">
            มอบหมายงาน
        </h1>

        <p class="text-menu text-muted">
            กำหนดเจ้าหน้าที่รับผิดชอบในแต่ละรายการกีฬา
        </p>

    </header>


    <!-- 6. Feedback Messages -->

    <?php if ($notice !== ''): ?>

        <div role="status"
            class="flex items-start gap-3 rounded-control
                    border border-success/20
                    bg-success-soft p-3 text-menu text-success">

            <i class="fa-solid fa-circle-check mt-1"
                aria-hidden="true"></i>

            <p class="min-w-0 wrap-break-word">
                <?= e($notice) ?>
            </p>

        </div>

    <?php endif; ?>

    <?php if ($error !== ''): ?>

        <div role="alert"
            class="flex items-start gap-3 rounded-control
                    border border-danger/20
                    bg-danger-soft p-3 text-menu text-danger">

            <i class="fa-solid fa-circle-exclamation mt-1"
                aria-hidden="true"></i>

            <p class="min-w-0 wrap-break-word">
                <?= e($error) ?>
            </p>

        </div>

    <?php endif; ?>


    <!-- 7. Sport Selector -->

    <?php if ($sports !== []): ?>

        <form method="get"
            action="tournament-assignments.php"
            class="flex flex-wrap items-end gap-3">

            <input type="hidden"
                name="tournament_id"
                value="<?= e($tournamentId) ?>">

            <div class="min-w-0 flex-1 space-y-2 sm:max-w-md">

                <label for="assignment-sport"
                    class="text-menu font-medium">
                    รายการกีฬา
                </label>

                <select id="assignment-sport"
                    name="tournament_sport_id"
                    required
                    class="<?= e($inputClass) ?>">

                    <?php foreach ($sports as $item): ?>

                        <?php
                        $id = (string) $item['tournament_sport_id'];
                        $active = (int) $item['is_active'] === 1;
                        ?>

                        <option value="<?= e($id) ?>"
                            <?= $id === $selectedSportId
                                ? 'selected' : '' ?>>

                            <?= e($item['display_name']) ?>

                            <?= !$active ? ' (ปิดใช้งาน)' : '' ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <button type="submit"
                class="<?= e($secondaryClass) ?>">
                เลือกกีฬา
            </button>

        </form>

    <?php endif; ?>


    <!-- 8. Empty State -->

    <?php if ($sport === null): ?>

        <section class="flex flex-col items-center gap-3
                        rounded-panel border border-border
                        p-8 text-center">

            <div class="flex size-14 items-center
                        justify-center rounded-full
                        bg-background text-muted">

                <i class="fa-solid fa-volleyball text-icon-lg"
                    aria-hidden="true"></i>

            </div>

            <h2 class="text-card-title font-semibold">
                ยังไม่มีรายการกีฬาที่รับผิดชอบ
            </h2>

            <p class="text-menu text-muted">

                <?= $isAdmin
                    ? 'กรุณาเพิ่มรายการกีฬาในโครงการก่อน'
                    : 'กรุณาติดต่อผู้จัดการโครงการเพื่อรับมอบหมายกีฬา' ?>

            </p>

            <?php if ($isAdmin): ?>

                <a href="<?= e(
                                'tournament-sports.php?tournament_id='
                                    . rawurlencode($tournamentId)
                            ) ?>"
                    class="<?= e($secondaryClass) ?>">
                    ไปยังหน้าจัดการกีฬา
                </a>

            <?php endif; ?>

        </section>

    <?php else: ?>


        <!-- 9. Selected Sport Summary -->

        <?php

        $sportActive = (int) $sport['is_active'] === 1;

        $sportStatus = $sport['competition_status'];

        $statusText = $sportActive
            ? ($statusLabels[$sportStatus] ?? $sportStatus)
            : 'ปิดใช้งาน';

        ?>

        <div class="flex flex-wrap items-center
                    justify-between gap-3
                    border-y border-border py-4">

            <div class="flex min-w-0 items-center gap-3">

                <div class="flex size-11 shrink-0 items-center
                            justify-center rounded-control
                            bg-primary-soft text-primary">

                    <i class="fa-solid fa-volleyball text-icon-lg"
                        aria-hidden="true"></i>

                </div>

                <div class="min-w-0 space-y-1">

                    <h2 class="wrap-break-word text-section-title
                               font-semibold">
                        <?= e($sport['display_name']) ?>
                    </h2>

                    <p class="text-caption text-muted">
                        <?= e($sport['event_code']) ?>
                        · เจ้าหน้าที่ <?= $uniqueStaffCount ?> คน
                    </p>

                </div>

            </div>

            <span class="rounded-full bg-background
                         px-3 py-1.5 text-caption text-muted">

                <?= e($statusText) ?>

            </span>

        </div>


        <!-- 10. Read-only Notice -->

        <?php if (!$canEdit): ?>

            <div class="flex items-start gap-3
                        rounded-control bg-background
                        p-3 text-menu text-muted">

                <i class="fa-solid fa-lock mt-1"
                    aria-hidden="true"></i>

                <p>

                    <?php if ($isPreview): ?>

                        โหมดทดสอบบทบาทสามารถอ่านข้อมูลได้เท่านั้น

                    <?php elseif (!$sportActive): ?>

                        รายการกีฬานี้ถูกปิดใช้งาน

                    <?php else: ?>

                        ไม่สามารถแก้ไขการมอบหมาย
                        ในสถานะโครงการหรือกีฬาปัจจุบัน

                    <?php endif; ?>

                </p>

            </div>

        <?php endif; ?>


        <!-- 11. Assignment Sections -->

        <?php foreach ($sections as $duty => $section): ?>

            <?php

            $members = $grouped[$duty] ?? [];

            $available = $availableByDuty[$duty] ?? [];

            $canManageDuty = $canEdit
                && isset($data['allowed_duties'][$duty])
                && (
                    $duty !== 'MANAGER'
                    || $data['can_manage_managers']
                );

            $sectionId = 'assignment-duty-' . strtolower(
                preg_replace('/[^A-Z0-9_]/', '', $duty)
            );

            ?>

            <section class="overflow-hidden rounded-card
                            border border-border bg-surface"
                aria-labelledby="<?= e($sectionId) ?>">

                <!-- Section Header -->

                <header class="flex items-center justify-between
                               gap-3 border-b border-border
                               bg-background px-4 py-3">

                    <div class="flex min-w-0 items-center gap-3">

                        <i class="<?= e($section['icon']) ?> text-muted"
                            aria-hidden="true"></i>

                        <h2 id="<?= e($sectionId) ?>"
                            class="text-card-title font-semibold">

                            <?= e($section['title']) ?>

                        </h2>

                    </div>

                    <span class="shrink-0 text-caption text-muted">

                        <?= count($members) ?> คน

                    </span>

                </header>


                <!-- Assigned Staff List -->

                <?php if ($members === []): ?>

                    <p class="px-4 py-4 text-menu text-muted">

                        <?= e($section['empty']) ?>

                    </p>

                <?php else: ?>

                    <ul class="divide-y divide-border">

                        <?php foreach ($members as $member): ?>

                            <?php

                            $memberId = (string) $member['staff_id'];

                            $memberActive =
                                $member['staff_status'] === 'ACTIVE'
                                && $member['user_status'] === 'ACTIVE';

                            $canRemove = $canManageDuty
                                && $member['can_remove'] === true;

                            $hasMatches =
                                (int) $member['has_match_assignments'] === 1;

                            $hasPending =
                                (int) $member['has_pending_results'] === 1;

                            if ($hasMatches) {

                                $lockReason =
                                    'ยังมีแมตช์ที่ได้รับมอบหมาย';
                            } elseif ($hasPending) {

                                $lockReason =
                                    'มีผลการแข่งขันค้างดำเนินการ';
                            } elseif (!$canManageDuty) {

                                $lockReason =
                                    'อ่านอย่างเดียว';
                            } else {

                                $lockReason =
                                    'ไม่สามารถถอนงานได้';
                            }

                            ?>

                            <li class="flex flex-wrap items-center
                                       justify-between gap-3 px-4 py-4">

                                <div class="flex min-w-0 flex-1
                                            items-center gap-3">

                                    <div class="flex size-10 shrink-0
                                                items-center justify-center
                                                rounded-full
                                                bg-background text-muted">

                                        <i class="fa-solid fa-user"
                                            aria-hidden="true"></i>

                                    </div>

                                    <div class="min-w-0 space-y-1">

                                        <p class="wrap-break-word
                                                  text-menu font-medium">

                                            <?= e($member['display_name']) ?>

                                        </p>

                                        <p class="wrap-break-word
                                                  text-caption text-muted">

                                            <?= e($member['email']) ?>

                                        </p>

                                        <?php if (!$memberActive): ?>

                                            <span class="text-caption
                                                         text-warning">

                                                <?= e(
                                                    $member['staff_status'] !== 'ACTIVE'
                                                        ? ($staffStatusLabels[$member['staff_status']]
                                                            ?? $member['staff_status'])
                                                        : 'บัญชีไม่พร้อมใช้งาน'
                                                ) ?>

                                            </span>

                                        <?php endif; ?>

                                    </div>

                                </div>


                                <!-- Remove Assignment -->

                                <?php if ($canRemove): ?>

                                    <details class="shrink-0">

                                        <summary class="list-none
                                                        rounded-control
                                                        px-3 py-2
                                                        text-menu text-danger
                                                        hover:bg-danger-soft">

                                            ถอนงาน

                                        </summary>

                                        <form method="post"
                                            action="<?= e($formUrl) ?>"
                                            class="mt-2 space-y-2">

                                            <input type="hidden"
                                                name="csrf_token"
                                                value="<?= e($csrf) ?>">

                                            <input type="hidden"
                                                name="action"
                                                value="unassign">

                                            <input type="hidden"
                                                name="staff_id"
                                                value="<?= e($memberId) ?>">

                                            <input type="hidden"
                                                name="duty"
                                                value="<?= e($duty) ?>">

                                            <p class="text-caption text-muted">

                                                ยืนยันถอนการมอบหมาย?

                                            </p>

                                            <button type="submit"
                                                class="<?= e($dangerClass) ?>">

                                                ยืนยันถอนงาน

                                            </button>

                                        </form>

                                    </details>

                                <?php else: ?>

                                    <span class="inline-flex items-center
                                                 gap-2 text-caption text-muted">

                                        <i class="fa-solid fa-lock"
                                            aria-hidden="true"></i>

                                        <?= e($lockReason) ?>

                                    </span>

                                <?php endif; ?>

                            </li>

                        <?php endforeach; ?>

                    </ul>

                <?php endif; ?>


                <!-- 12. Add Assignment Form -->

                <?php if ($canManageDuty): ?>

                    <div class="border-t border-border p-4">

                        <?php if ($available === []): ?>

                            <p class="text-caption text-muted">

                                ไม่มีเจ้าหน้าที่เพิ่มเติม
                                ที่สามารถรับหน้าที่นี้ได้

                            </p>

                        <?php else: ?>

                            <form method="post"
                                action="<?= e($formUrl) ?>"
                                class="flex flex-wrap items-end gap-3">

                                <input type="hidden"
                                    name="csrf_token"
                                    value="<?= e($csrf) ?>">

                                <input type="hidden"
                                    name="action"
                                    value="assign">

                                <input type="hidden"
                                    name="duty"
                                    value="<?= e($duty) ?>">

                                <div class="min-w-0 flex-1 space-y-2">

                                    <label for="<?= e($sectionId . '-staff') ?>"
                                        class="text-menu font-medium">

                                        <?= e($section['placeholder']) ?>

                                    </label>

                                    <select
                                        id="<?= e($sectionId . '-staff') ?>"
                                        name="staff_id"
                                        required
                                        class="<?= e($inputClass) ?>">

                                        <option value="">
                                            <?= e($section['placeholder']) ?>
                                        </option>

                                        <?php foreach ($available as $person): ?>

                                            <option
                                                value="<?= e((string) $person['staff_id']) ?>">

                                                <?= e($person['display_name']) ?>

                                                · <?= e($person['email']) ?>

                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                </div>

                                <button type="submit"
                                    class="<?= e($primaryClass) ?>">

                                    <i class="fa-solid fa-plus"
                                        aria-hidden="true"></i>

                                    มอบหมาย

                                </button>

                            </form>

                        <?php endif; ?>

                    </div>

                <?php endif; ?>

            </section>

        <?php endforeach; ?>


        <!-- 13. Next Workflow -->

        <?php

        $menuKeys = array_column(
            $data['dashboard_menus'] ?? [],
            'key'
        );

        ?>

        <?php if (in_array('competitions', $menuKeys, true)): ?>

            <footer class="flex flex-wrap items-center
                           justify-between gap-3
                           border-t border-border pt-4">

                <p class="text-menu text-muted">

                    สามารถนำเจ้าหน้าที่ที่ได้รับมอบหมาย
                    ไปจัดสรรในแต่ละแมตช์ได้

                </p>

                <a href="<?= e(
                                'tournament-competitions.php?'
                                    . http_build_query([
                                        'tournament_id' => $tournamentId,
                                        'tournament_sport_id' => $selectedSportId,
                                    ])
                            ) ?>"
                    class="<?= e($secondaryClass) ?>">

                    จัดการการแข่งขัน

                    <i class="fa-solid fa-arrow-right"
                        aria-hidden="true"></i>

                </a>

            </footer>

        <?php endif; ?>

    <?php endif; ?>

</section>