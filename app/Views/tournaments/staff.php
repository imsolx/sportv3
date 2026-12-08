<?php

declare(strict_types=1);

/**
 * หน้าที่: แสดงและจัดการทีมงานใน Dashboard เดิม (Phase 3.3.7)
 * การทำงาน: ใช้ข้อมูลจาก Controller เดิม, กรองรายการ และส่ง POST/CSRF
 * เฉพาะคำสั่งที่ Backend รองรับ ไม่อ่านฐานข้อมูลหรือเปลี่ยนสิทธิ์จาก View
 *
 * @var array $data
 */

/** @var array $data */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

$httpStatus = (int) ($data['http_status'] ?? 500);
$tournament = $data['tournament'] ?? null;
$tournamentId = is_array($tournament) ? (string) ($tournament['tournament_id'] ?? '') : '';

// ไม่แสดงข้อมูลที่ได้รับการป้องกันเมื่อบริบทไม่พร้อมหรือเข้าถึงไม่ได้
if (!in_array($httpStatus, [200, 409, 422], true) || $tournamentId === '') {
?>
    <section class="min-w-0 space-y-4" aria-labelledby="staff-heading">
        <h1 id="staff-heading" class="text-page-title font-semibold text-foreground">จัดการทีมงาน</h1>
        <p role="alert" class="rounded-control border border-danger/20 bg-danger-soft p-3 text-menu text-danger">ไม่สามารถเปิดข้อมูลทีมงานได้</p>
    </section>
<?php
    return;
}

$members = $data['staff'];
$roleLabels = array_column($members, 'role_name', 'role_code') + [
    'SPORT_MANAGER' => 'ผู้จัดการกีฬา',
    'MATCH_OFFICIAL' => 'เจ้าหน้าที่บันทึกผลการแข่งขัน',
    'PUBLIC_RELATION' => 'เจ้าหน้าที่ประชาสัมพันธ์',
];
$roles = array_intersect_key($roleLabels, array_flip($data['manageable_roles']));
$allRoles = array_column($members, 'role_name', 'role_code');
$search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
if (strlen($search) > 1016 || preg_match('/\A.{0,254}\z/us', $search) !== 1) {
    $search = '';
}
$roleFilter = is_string($_GET['role_filter'] ?? null) ? $_GET['role_filter'] : '';
$roleFilter = isset($allRoles[$roleFilter]) ? $roleFilter : '';
$error = (string) ($data['error'] ?? '');
$notice = (string) ($data['notice'] ?? '');
$isDraft = ($tournament['status'] ?? '') === 'DRAFT';
$allowed = $isDraft && ($data['can_edit'] ?? false) === true;
$form = $data['form'] ?? [];
$canCreateTestStaff = ($data['can_create_test_staff'] ?? false) === true;
$retryCreate = $canCreateTestStaff && ($form['action'] ?? '') === 'create_test_staff';
$retryAdd = $httpStatus === 422 && (($form['action'] ?? '') === 'add_staff' || $retryCreate) && $allowed;
$reloadRequired = ($data['reload_required'] ?? false) === true;
$canAdd = $allowed && !$reloadRequired && ($httpStatus === 200 || $retryAdd) && $roles !== [];
$canManageRows = $allowed && !$reloadRequired && $httpStatus === 200;
$csrf = ($canAdd || $canManageRows) ? csrf_token() : '';

// คงค่าฟอร์มเฉพาะการเพิ่มทีมงานที่ Backend ปฏิเสธด้วย 422
$retryEmail = $retryAdd ? $form['email'] : '';
$retryRole = $retryAdd ? $form['role_code'] : '';

$statusLabels = ['ACTIVE' => 'ใช้งาน', 'SUSPENDED' => 'ระงับ', 'REMOVED' => 'นำออกแล้ว'];
$statusClasses = [
    'ACTIVE' => 'bg-success-soft text-success',
    'SUSPENDED' => 'bg-warning-soft text-warning',
    'REMOVED' => 'bg-background text-muted',
];
$statusFilter = is_string($_GET['status_filter'] ?? null) ? $_GET['status_filter'] : '';
if (!isset($statusLabels[$statusFilter])) {
    $statusFilter = '';
}

// กรองเฉพาะรายการที่ Controller ตรวจสิทธิ์และส่งให้แล้ว
if ($search !== '' || $roleFilter !== '' || $statusFilter !== '') {
    $members = array_filter($members, static function (array $member) use ($search, $roleFilter, $statusFilter): bool {
        return ($roleFilter === '' || $member['role_code'] === $roleFilter)
            && ($statusFilter === '' || $member['staff_status'] === $statusFilter)
            && ($search === '' || mb_stripos($member['display_name'], $search, 0, 'UTF-8') !== false
                || mb_stripos($member['email'], $search, 0, 'UTF-8') !== false);
    });
}
$staffUrl = 'tournament-staff.php?tournament_id=' . rawurlencode($tournamentId);
$filterQuery = array_filter([
    'q' => $search,
    'role_filter' => $roleFilter,
    'status_filter' => $statusFilter,
], static fn(string $value): bool => $value !== '');
$formUrl = $staffUrl . ($filterQuery ? '&' . http_build_query($filterQuery, '', '&', PHP_QUERY_RFC3986) : '');

$inputClass = 'block min-h-control w-full min-w-0 rounded-control border border-border bg-surface px-3 py-2 text-menu text-foreground focus-visible:outline-2 focus-visible:outline-primary';
$primaryClass = 'inline-flex min-h-control items-center justify-center rounded-control bg-primary px-4 py-2 text-menu font-medium text-white hover:bg-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
$secondaryClass = 'inline-flex min-h-control items-center justify-center rounded-control border border-border bg-surface px-4 py-2 text-menu font-medium text-foreground hover:bg-nav-hover focus-visible:outline-2 focus-visible:outline-primary';
$dangerClass = 'inline-flex min-h-control items-center justify-center rounded-control border border-danger/20 bg-danger-soft px-4 py-2 text-menu font-medium text-danger hover:bg-danger/10 focus-visible:outline-2 focus-visible:outline-danger';
?>
<section class="w-full min-w-0 space-y-4" aria-labelledby="staff-heading">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 id="staff-heading" class="text-page-title font-semibold text-foreground">จัดการทีมงาน</h1>
        <?php if ($canAdd): ?>
            <div class="flex flex-wrap items-center gap-2">
                <a href="<?= e('staff-invitations.php?tournament_id=' . rawurlencode($tournamentId)) ?>"
                    class="<?= e($secondaryClass) ?>">เชิญทีมงาน</a>
                <button type="button" data-dialog-open aria-haspopup="dialog" aria-controls="staff-add"
                    class="<?= e($primaryClass) ?>">เพิ่มทีมงาน</button>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($notice !== ''): ?>
        <p role="status" class="wrap-break-word rounded-control border border-success/20 bg-success-soft p-3 text-menu text-success"><?= e($notice) ?></p>
    <?php endif; ?>
    <?php if ($reloadRequired): ?>
        <div role="alert" class="space-y-3 rounded-control border border-warning/20 bg-warning-soft p-3 text-menu text-warning">
            <p class="wrap-break-word"><?= e($error !== '' ? $error : 'ไม่สามารถบันทึกข้อมูลได้') ?></p>
            <p>กรุณาโหลดข้อมูลล่าสุดก่อนดำเนินการอีกครั้ง</p>
            <a class="<?= e($secondaryClass) ?>" href="<?= e($formUrl) ?>">โหลดข้อมูลใหม่</a>
        </div>
    <?php elseif ($error !== '' && !$retryAdd): ?>
        <p role="alert" class="wrap-break-word rounded-control border border-danger/20 bg-danger-soft p-3 text-menu text-danger"><?= e($error) ?></p>
    <?php endif; ?>
    <?php if (!$isDraft): ?>
        <p class="rounded-control border border-border bg-surface p-3 text-menu text-muted">แก้ไขทีมงานได้เฉพาะทัวร์นาเมนท์ฉบับร่าง</p>
    <?php elseif (!$allowed): ?>
        <p class="rounded-control border border-border bg-surface p-3 text-menu text-muted">แสดงข้อมูลในโหมดอ่านอย่างเดียว</p>
    <?php endif; ?>

    <!-- ตัวกรองไม่เปลี่ยนข้อมูลในฐานข้อมูล -->
    <section class="min-w-0 space-y-4" aria-labelledby="staff-list-heading">
        <h2 id="staff-list-heading" class="sr-only">รายชื่อทีมงาน</h2>
        <!-- Staff Search & Filters -->
        <form
            action="tournament-staff.php"
            method="get"
            class="flex min-w-0 flex-wrap items-end gap-3">

            <input
                type="hidden"
                name="tournament_id"
                value="<?= e($tournamentId) ?>">

            <!-- ค้นหาทีมงาน -->
            <div class="grid w-full min-w-0 gap-2
                sm:w-auto sm:flex-[1_1_16rem]
                sm:max-w-sm">

                <label
                    for="staff-search"
                    class="text-menu font-medium text-foreground">
                    ค้นหาทีมงาน
                </label>

                <div class="relative">

                    <svg
                        width="18"
                        height="18"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        stroke-linecap="round"
                        class="pointer-events-none absolute
                       left-3 top-1/2 -translate-y-1/2
                       text-muted"
                        aria-hidden="true">
                        <circle cx="11" cy="11" r="7" />
                        <path d="m16 16 5 5" />
                    </svg>

                    <input
                        id="staff-search"
                        type="search"
                        name="q"
                        value="<?= e($search) ?>"
                        placeholder="ชื่อหรืออีเมล"
                        maxlength="254"

                        class="block min-h-control w-full
                       rounded-control border border-border
                       bg-surface py-2 pl-10 pr-3
                       text-menu text-foreground
                       placeholder:text-muted
                       focus-visible:outline-2
                       focus-visible:outline-primary">

                </div>

            </div>


            <!-- ตัวกรองบทบาท -->
            <div class="grid min-w-0 flex-[1_1_12rem] gap-2
                sm:max-w-60">

                <label
                    for="staff-role-filter"
                    class="text-menu font-medium text-foreground">
                    บทบาท
                </label>

                <select
                    id="staff-role-filter"
                    name="role_filter"
                    class="<?= e($inputClass) ?>">

                    <option value="">ทุกบทบาท</option>

                    <?php foreach ($allRoles as $code => $label): ?>

                        <option
                            value="<?= e((string) $code) ?>"
                            <?= $roleFilter === (string) $code
                                ? 'selected'
                                : '' ?>>
                            <?= e((string) $label) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <!-- ตัวกรองสถานะ -->
            <div class="grid min-w-0 flex-[1_1_9rem] gap-2
                sm:max-w-44">

                <label
                    for="staff-status-filter"
                    class="text-menu font-medium text-foreground">
                    สถานะ
                </label>

                <select
                    id="staff-status-filter"
                    name="status_filter"
                    class="<?= e($inputClass) ?>">

                    <option value="">ทุกสถานะ</option>

                    <?php foreach ($statusLabels as $code => $label): ?>

                        <option
                            value="<?= e($code) ?>"
                            <?= $statusFilter === $code
                                ? 'selected'
                                : '' ?>>
                            <?= e($label) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <!-- Search Actions -->
            <div class="flex min-w-0 flex-wrap items-center gap-3">

                <button
                    type="submit"
                    class="<?= e($secondaryClass) ?>">
                    ค้นหา
                </button>

                <?php if ($filterQuery): ?>

                    <a
                        href="<?= e($staffUrl) ?>"

                        class="inline-flex min-h-control
                       items-center rounded-control px-2
                       text-menu text-muted
                       transition-colors
                       hover:text-foreground
                       focus-visible:outline-2
                       focus-visible:outline-primary">
                        ล้างตัวกรอง
                    </a>

                <?php endif; ?>

            </div>

        </form>

        <?php if ($members === []): ?>
            <p class="rounded-card border border-border bg-surface p-5 text-center text-menu text-muted"><?= $filterQuery ? 'ไม่พบสมาชิกตามเงื่อนไขที่ค้นหา' : 'ยังไม่มีสมาชิกในทัวร์นาเมนท์นี้' ?></p>
        <?php else: ?>
            <div
                class="relative w-full min-w-0
                overflow-x-auto rounded-card
                border border-border bg-surface
                focus-visible:outline-2
                focus-visible:-outline-offset-2
                focus-visible:outline-primary"

                role="region"
                aria-label="รายชื่อทีมงาน เลื่อนแนวนอนเพื่อดูทุกคอลัมน์"
                tabindex="0">

                <table class="w-full min-w-xl
                  table-fixed text-left
                  text-menu text-foreground">

                    <thead class="border-b border-border bg-background
                    text-menu text-muted">

                        <tr>

                            <th scope="col"
                                class="px-3 py-3 font-medium sm:px-4">
                                ชื่อ / อีเมล
                            </th>

                            <th scope="col"
                                class="w-[30%] px-3 py-3 font-medium sm:px-4">
                                บทบาท
                            </th>

                            <th scope="col"
                                class="w-[18%] px-2 py-3 font-medium sm:px-3">
                                สถานะ
                            </th>

                            <?php if ($canManageRows): ?>

                                <th scope="col"
                                    class="sticky right-0 z-10
                       w-16 bg-background
                       px-2 py-3 text-center
                       font-medium sm:w-20">

                                    <span class="sr-only">จัดการ</span>

                                </th>

                            <?php endif; ?>

                        </tr>

                    </thead>
                    <tbody class="divide-y divide-border">
                        <?php foreach ($members as $member): ?>
                            <?php
                            $memberId = (string) $member['staff_id'];
                            $memberRole = (string) $member['role_code'];
                            $memberStatus = (string) $member['staff_status'];
                            $accountActive = $member['user_status'] === 'ACTIVE';
                            $isActive = $memberStatus === 'ACTIVE';
                            $isSuspended = $memberStatus === 'SUSPENDED';
                            $isRemoved = $memberStatus === 'REMOVED';

                            // กำหนดคำสั่งตามสถานะสมาชิก
                            $editable = $canManageRows && isset($roles[$memberRole]);

                            $canChangeRole = $editable && $isActive
                                && $accountActive && count($roles) > 1;

                            $canSuspend = $editable && $isActive;

                            $canEnable = $editable && $isSuspended && $accountActive;

                            $canRemove = $editable && ($isActive || $isSuspended);

                            // คืนเฉพาะสมาชิกที่ถูกถอนและบัญชียังพร้อมใช้งาน
                            $canRestore = $editable && $isRemoved && $accountActive;
                            ?>
                            <tr data-staff-id="<?= e($memberId) ?>">
                                <th scope="row"
                                    class="px-3 py-3 align-middle font-medium sm:px-4">
                                    <div class=" wrap-anywhere"><?= e((string) $member['display_name']) ?></div>
                                    <div class="break-all text-caption font-normal text-muted"><?= e((string) $member['email']) ?></div>
                                </th>

                                <td class=" px-3 py-3
                                    align-middle sm:px-4
                                    wrap-anywhere">

                                    <?= e((string) $member['role_name']) ?>

                                </td>
                                <td class="px-2 py-3 align-middle sm:px-3">

                                    <span class="inline-flex max-w-full
                 whitespace-normal wrap-break-word
                 rounded-control px-2 py-1
                 text-caption font-medium
                 <?= e($statusClasses[$memberStatus] ?? 'bg-background text-muted') ?>">

                                        <?= e($statusLabels[$memberStatus] ?? $memberStatus) ?>

                                    </span>

                                    <?php if (!$accountActive): ?>

                                        <span class="mt-1 block wrap-break-word
                                            text-caption text-muted">
                                            บัญชีไม่พร้อมใช้งาน
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <?php if ($canManageRows): ?>

                                    <td class="sticky right-0 z-10
                                        bg-surface px-2 py-3
                                        align-middle text-center">
                                        <?php if (
                                            $canChangeRole
                                            || $canSuspend
                                            || $canEnable
                                            || $canRemove
                                            || $canRestore
                                        ): ?>


                                            <!-- ปุ่มจัดการสมาชิกแบบ Ellipsis -->
                                            <button
                                                type="button"
                                                class="inline-flex size-control
                                                items-center justify-center
                                                rounded-control text-muted
                                                transition-colors
                                                hover:bg-nav-hover
                                                hover:text-foreground
                                                focus-visible:outline-2
                                                focus-visible:outline-primary"

                                                data-dialog-open
                                                aria-haspopup="dialog"
                                                aria-controls="staff-manage-<?= e($memberId) ?>"
                                                aria-label="จัดการ <?= e((string) $member['display_name']) ?>"
                                                title="จัดการสมาชิก">
                                                <svg
                                                    xmlns="http://www.w3.org/2000/svg"
                                                    width="20"
                                                    height="20"
                                                    viewBox="0 0 24 24"
                                                    fill="currentColor"
                                                    aria-hidden="true">
                                                    <circle cx="12" cy="5" r="1.8" />
                                                    <circle cx="12" cy="12" r="1.8" />
                                                    <circle cx="12" cy="19" r="1.8" />
                                                </svg>
                                            </button>

                                            <?php

                                            // ==========================================
                                            // Staff Management Dialog
                                            // ==========================================

                                            $manageDialogId = 'staff-manage-' . $memberId;
                                            $roleDialogId = 'staff-role-' . $memberId;
                                            $memberName = (string) $member['display_name'];

                                            $actionClass = 'flex min-h-control w-full min-w-0
                                                            items-center gap-3 rounded-control
                                                            px-3 py-2 text-left text-menu
                                                            font-medium transition-colors
                                                            focus-visible:outline-2
                                                            focus-visible:outline-primary';

                                            $dialog = [
                                                'id' => $manageDialogId,
                                                'title' => 'จัดการสมาชิก',
                                                'size' => 'sm',
                                                'show_close' => true,
                                                'backdrop_close' => true,

                                                'render' => static function () use (
                                                    $member,
                                                    $memberId,
                                                    $memberName,
                                                    $memberStatus,
                                                    $roleDialogId,
                                                    $canChangeRole,
                                                    $canSuspend,
                                                    $canEnable,
                                                    $canRemove,
                                                    $canRestore,
                                                    $formUrl,
                                                    $csrf,
                                                    $actionClass
                                                ): void {

                                            ?>

                                                <!-- ข้อมูลสมาชิก -->
                                                <div class="flex items-center gap-3
                                                                border-b border-border pb-4">

                                                    <div class="flex h-10 w-10 shrink-0
                                                                    items-center justify-center
                                                                    rounded-full bg-primary-soft
                                                                    text-primary">

                                                        <svg width="20" height="20"
                                                            viewBox="0 0 24 24"
                                                            fill="none"
                                                            stroke="currentColor"
                                                            stroke-width="1.8"
                                                            stroke-linecap="round"
                                                            aria-hidden="true">

                                                            <circle cx="12" cy="8" r="4" />
                                                            <path d="M4 21v-2a7 7 0 0 1 7-7h2a7 7 0 0 1 7 7v2" />

                                                        </svg>

                                                    </div>

                                                    <div class="min-w-0">

                                                        <p class="wrap-break-word text-body font-medium">
                                                            <?= e($memberName) ?>
                                                        </p>

                                                        <p class="break-all text-caption text-muted">
                                                            <?= e((string) $member['email']) ?>
                                                        </p>

                                                        <p class="mt-1 text-caption text-muted">
                                                            <?= e((string) $member['role_name']) ?>
                                                        </p>

                                                    </div>

                                                </div>

                                                <!-- รายการคำสั่ง -->
                                                <div class="mt-3 space-y-1">

                                                    <!-- เปลี่ยนบทบาท -->
                                                    <?php if ($canChangeRole): ?>

                                                        <button
                                                            type="button"
                                                            data-dialog-open
                                                            aria-haspopup="dialog"
                                                            aria-controls="<?= e($roleDialogId) ?>"
                                                            class="<?= e($actionClass) ?>
                                                                       text-foreground hover:bg-nav-hover">

                                                            <svg width="20" height="20"
                                                                viewBox="0 0 24 24"
                                                                fill="none"
                                                                stroke="currentColor"
                                                                stroke-width="1.8"
                                                                stroke-linecap="round"
                                                                stroke-linejoin="round"
                                                                class="shrink-0"
                                                                aria-hidden="true">

                                                                <path d="M15 5l4 4M4 20l4-1 12-12a2.8 2.8 0 0 0-4-4L4 15z" />

                                                            </svg>

                                                            <span class="flex-1">
                                                                เปลี่ยนบทบาท
                                                            </span>

                                                            <svg width="16" height="16"
                                                                viewBox="0 0 24 24"
                                                                fill="none"
                                                                stroke="currentColor"
                                                                stroke-width="1.8"
                                                                class="text-muted"
                                                                aria-hidden="true">

                                                                <path d="m9 18 6-6-6-6" />

                                                            </svg>

                                                        </button>

                                                    <?php endif; ?>


                                                    <!-- ระงับ เปิดใช้งาน หรือคืนสมาชิก -->
                                                    <?php if ($canSuspend || $canEnable || $canRestore): ?>

                                                        <?php

                                                        $statusActionTitle = match (true) {
                                                            $canSuspend => 'ระงับสมาชิก',
                                                            $canRestore => 'คืนสมาชิก',
                                                            default => 'เปิดใช้งานสมาชิก',
                                                        };

                                                        $statusActionDetail = match (true) {
                                                            $canSuspend => 'สมาชิกจะเข้าโครงการไม่ได้ชั่วคราว',
                                                            $canRestore => 'สมาชิกจะกลับเข้าสู่โครงการด้วยบทบาทเดิม',
                                                            default => 'สมาชิกจะเข้าโครงการได้อีกครั้ง',
                                                        };

                                                        $statusActionLabel = match (true) {
                                                            $canSuspend => 'ระงับสมาชิก',
                                                            $canRestore => 'คืนสมาชิก',
                                                            default => 'เปิดใช้งาน',
                                                        };

                                                        ?>

                                                        <form
                                                            action="<?= e($formUrl) ?>"
                                                            method="post"

                                                            data-confirm-title="<?= e($statusActionTitle) ?>"
                                                            data-confirm-message="<?= e($memberName) ?>"
                                                            data-confirm-detail="<?= e($statusActionDetail) ?>"
                                                            data-confirm-label="<?= e($statusActionLabel) ?>"

                                                            data-confirm-tone="<?= $canSuspend
                                                                                    ? 'warning'
                                                                                    : 'primary' ?>">

                                                            <input type="hidden" name="csrf_token"
                                                                value="<?= e($csrf) ?>">

                                                            <input type="hidden" name="staff_id"
                                                                value="<?= e($memberId) ?>">

                                                            <input type="hidden" name="expected_status"
                                                                value="<?= e($memberStatus) ?>">

                                                            <input type="hidden" name="target_status"
                                                                value="<?= $canSuspend
                                                                            ? 'SUSPENDED'
                                                                            : 'ACTIVE' ?>">

                                                            <input type="hidden" name="action"
                                                                value="update_status">

                                                            <button
                                                                type="submit"

                                                                class="<?= e($actionClass) ?>
                                                                           <?= $canSuspend
                                                                                ? 'text-warning hover:bg-warning-soft'
                                                                                : 'text-success hover:bg-success-soft' ?>">

                                                                <svg width="20" height="20"
                                                                    viewBox="0 0 24 24"
                                                                    fill="none"
                                                                    stroke="currentColor"
                                                                    stroke-width="1.8"
                                                                    stroke-linecap="round"
                                                                    stroke-linejoin="round"
                                                                    class="shrink-0"
                                                                    aria-hidden="true">

                                                                    <circle cx="12" cy="12" r="9" />

                                                                    <?php if ($canSuspend): ?>
                                                                        <path d="M10 9v6M14 9v6" />
                                                                    <?php else: ?>
                                                                        <path d="M10 8l6 4-6 4z" />
                                                                    <?php endif; ?>

                                                                </svg>

                                                                <span class="flex-1">
                                                                    <?= e($statusActionTitle) ?>
                                                                </span>

                                                                <svg width="16" height="16"
                                                                    viewBox="0 0 24 24"
                                                                    fill="none"
                                                                    stroke="currentColor"
                                                                    stroke-width="1.8"
                                                                    aria-hidden="true">

                                                                    <path d="m9 18 6-6-6-6" />

                                                                </svg>

                                                            </button>

                                                        </form>

                                                    <?php endif; ?>


                                                    <!-- ถอนสมาชิก -->
                                                    <?php if ($canRemove): ?>

                                                        <div class="mt-2 border-t border-border pt-2">

                                                            <form
                                                                action="<?= e($formUrl) ?>"
                                                                method="post"

                                                                data-confirm-title="ถอนสมาชิก"

                                                                data-confirm-message="<?= e($memberName) ?>"
                                                                data-confirm-detail="เข้าโครงการไม่ได้ แต่ประวัติเดิมยังอยู่"

                                                                data-confirm-label="ถอนสมาชิก"

                                                                data-confirm-tone="danger">

                                                                <input type="hidden" name="csrf_token"
                                                                    value="<?= e($csrf) ?>">

                                                                <input type="hidden" name="staff_id"
                                                                    value="<?= e($memberId) ?>">

                                                                <input type="hidden" name="expected_status"
                                                                    value="<?= e($memberStatus) ?>">

                                                                <input type="hidden" name="target_status"
                                                                    value="REMOVED">

                                                                <input type="hidden" name="action"
                                                                    value="update_status">

                                                                <button
                                                                    type="submit"
                                                                    class="<?= e($actionClass) ?>
                                                                               text-danger hover:bg-danger-soft">

                                                                    <svg width="20" height="20"
                                                                        viewBox="0 0 24 24"
                                                                        fill="none"
                                                                        stroke="currentColor"
                                                                        stroke-width="1.8"
                                                                        stroke-linecap="round"
                                                                        class="shrink-0"
                                                                        aria-hidden="true">

                                                                        <circle cx="9" cy="8" r="3" />
                                                                        <path d="M3 20v-2a6 6 0 0 1 12 0v2" />
                                                                        <path d="M17 10h5" />

                                                                    </svg>

                                                                    <span class="flex-1">
                                                                        ถอนสมาชิก
                                                                    </span>

                                                                    <svg width="16" height="16"
                                                                        viewBox="0 0 24 24"
                                                                        fill="none"
                                                                        stroke="currentColor"
                                                                        stroke-width="1.8"
                                                                        aria-hidden="true">

                                                                        <path d="m9 18 6-6-6-6" />

                                                                    </svg>

                                                                </button>

                                                            </form>

                                                        </div>

                                                    <?php endif; ?>

                                                </div>

                                                <?php
                                                },
                                            ];

                                            require BASE_PATH . '/app/Views/components/dialog.php';


                                            // ==========================================
                                            // Change Role Dialog
                                            // ==========================================

                                            if ($canChangeRole) {

                                                $dialog = [

                                                    'id' => $roleDialogId,
                                                    'title' => 'เปลี่ยนบทบาท',
                                                    'description' => $memberName,
                                                    'size' => 'sm',
                                                    'show_close' => false,
                                                    'backdrop_close' => false,

                                                    'render' => static function () use (
                                                        $member,
                                                        $memberId,
                                                        $memberRole,
                                                        $manageDialogId,
                                                        $roles,
                                                        $formUrl,
                                                        $csrf,
                                                        $inputClass,
                                                        $primaryClass,
                                                        $secondaryClass
                                                    ): void {

                                                ?>

                                                    <form
                                                        action="<?= e($formUrl) ?>"
                                                        method="post"
                                                        class="space-y-dialog-gap"

                                                        data-confirm-title="เปลี่ยนบทบาท"

                                                        data-confirm-message="<?= e((string) $member['display_name']) ?>"
                                                        data-confirm-detail="สิทธิ์จะเปลี่ยนตามบทบาทใหม่"

                                                        data-confirm-label="เปลี่ยนบทบาท"

                                                        data-confirm-tone="primary">

                                                        <input type="hidden" name="csrf_token"
                                                            value="<?= e($csrf) ?>">

                                                        <input type="hidden" name="staff_id"
                                                            value="<?= e($memberId) ?>">

                                                        <input type="hidden" name="expected_role"
                                                            value="<?= e($memberRole) ?>">

                                                        <input type="hidden" name="action"
                                                            value="change_role">

                                                        <!-- บทบาทปัจจุบัน -->
                                                        <div>

                                                            <p class="text-caption text-muted">
                                                                บทบาทปัจจุบัน
                                                            </p>

                                                            <p class="mt-1 text-body font-medium">
                                                                <?= e((string) $member['role_name']) ?>
                                                            </p>

                                                        </div>

                                                        <!-- เลือกบทบาทใหม่ -->
                                                        <label class="grid min-w-0 gap-2
                                                                          text-menu font-medium">

                                                            บทบาทใหม่

                                                            <select
                                                                name="role_code"
                                                                required
                                                                autofocus
                                                                class="<?= e($inputClass) ?>">

                                                                <option value="">
                                                                    เลือกบทบาทใหม่
                                                                </option>

                                                                <?php foreach ($roles as $code => $label): ?>

                                                                    <?php if ((string) $code !== $memberRole): ?>

                                                                        <option value="<?= e((string) $code) ?>">
                                                                            <?= e((string) $label) ?>
                                                                        </option>

                                                                    <?php endif; ?>

                                                                <?php endforeach; ?>

                                                            </select>

                                                        </label>

                                                        <!-- ปุ่มดำเนินการ -->
                                                        <div class="flex flex-wrap justify-end
                                                            gap-dialog-action pt-1">

                                                            <button
                                                                type="button"
                                                                data-dialog-open
                                                                aria-controls="<?= e($manageDialogId) ?>"
                                                                class="<?= e($secondaryClass) ?>">
                                                                ย้อนกลับ
                                                            </button>

                                                            <button
                                                                type="submit"
                                                                class="<?= e($primaryClass) ?>">
                                                                บันทึก
                                                            </button>

                                                        </div>

                                                    </form>

                                            <?php
                                                    },
                                                ];

                                                require BASE_PATH . '/app/Views/components/dialog.php';
                                            }

                                            ?>
                                        <?php else: ?>
                                            <span class="text-caption text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <?php
    // Add Staff Shared Dialog
    if ($canAdd) {
        $dialog = [
            'id' => 'staff-add',
            'title' => 'เพิ่มทีมงาน',
            'size' => 'md',
            'show_close' => false,
            'backdrop_close' => false,
            'open_on_load' => $retryAdd,

            'render' => static function () use (

                $retryAdd,
                $retryCreate,
                $canCreateTestStaff,
                $form,
                $error,
                $retryEmail,
                $tournamentId,
                $retryRole,
                $roles,
                $formUrl,
                $csrf,
                $inputClass,
                $secondaryClass,
                $primaryClass
            ): void {
    ?>
            <?php if ($retryAdd && $error !== ''): ?>
                <p role="alert" class="mb-4 wrap-break-word rounded-control border border-danger/20 bg-danger-soft p-3 text-menu text-danger">
                    <?= e($error) ?>
                </p>
            <?php endif; ?>

            <form
                id="staff-add-form"
                action="<?= e($formUrl) ?>"
                method="post"
                data-search-url="<?= e(
                                        'tournament-staff-search.php?tournament_id='
                                            . rawurlencode($tournamentId)
                                    ) ?>"
                class="space-y-dialog-gap">

                <input type="hidden"
                    name="csrf_token"
                    value="<?= e($csrf) ?>">

                <input type="hidden"
                    name="action"
                    value="<?= $retryCreate ? 'create_test_staff' : 'add_staff' ?>">

                <?php if ($canCreateTestStaff): ?>
                    <label class="grid gap-2 text-menu font-medium">
                        วิธีเพิ่มทีมงาน
                        <select data-staff-mode class="<?= e($inputClass) ?>">
                            <option value="add_staff">ค้นหาบัญชีเดิม</option>
                            <option value="create_test_staff" <?= $retryCreate ? 'selected' : '' ?>>สร้างบัญชีทดสอบ</option>
                        </select>
                    </label>
                    <fieldset data-new-account <?= $retryCreate ? '' : 'hidden disabled' ?> class="space-y-3">
                        <label class="grid gap-2 text-menu font-medium">
                            ชื่อผู้ใช้งาน
                            <input name="display_name" required maxlength="160" autocomplete="off"
                                value="<?= e($retryCreate ? $form['display_name'] : '') ?>" class="<?= e($inputClass) ?>">
                        </label>
                        <label class="grid gap-2 text-menu font-medium">
                            อีเมล
                            <input type="email" name="email" required maxlength="254" autocomplete="off"
                                value="<?= e($retryCreate ? $retryEmail : '') ?>" class="<?= e($inputClass) ?>">
                        </label>
                        <div class="grid gap-2 text-menu font-medium">
                            <label for="staff-test-password">รหัสผ่าน</label>
                            <div class="flex items-center gap-2">
                                <input id="staff-test-password" type="password" name="password" required minlength="15" maxlength="72"
                                    autocomplete="new-password" aria-describedby="staff-test-password-help" class="<?= e($inputClass) ?>">
                                <button type="button" data-toggle-staff-password aria-controls="staff-test-password"
                                    class="<?= e($secondaryClass) ?> shrink-0">แสดงรหัสผ่าน</button>
                            </div>
                            <p id="staff-test-password-help" class="text-caption text-muted">อย่างน้อย 15 ตัวอักษร และไม่เกิน 72 ไบต์</p>
                        </div>
                    </fieldset>
                <?php endif; ?>

                <fieldset data-existing-account <?= $retryCreate ? 'hidden disabled' : '' ?> class="space-y-3">
                <input type="hidden"
                    name="email"
                    value="<?= e($retryCreate ? '' : $retryEmail) ?>"
                    data-staff-email>

                <!-- Account Search -->

                <div data-search-block class="space-y-3">

                    <label class="grid gap-2 text-menu font-medium">

                        ค้นหาบัญชีผู้ใช้

                        <input type="search"
                            data-staff-search
                            maxlength="254"
                            autocomplete="off"
                            <?= $retryCreate ? '' : 'autofocus' ?>
                            placeholder="ค้นหาจากชื่อหรืออีเมล"
                            class="<?= e($inputClass) ?>">

                    </label>

                    <button type="button"
                        data-search-button
                        class="<?= e($secondaryClass) ?> w-full">

                        <i class="fa-solid fa-magnifying-glass"
                            aria-hidden="true"></i>

                        ค้นหาบัญชี

                    </button>

                    <p data-search-message
                        aria-live="polite"
                        class="text-caption text-muted">

                        ระบุชื่อหรืออีเมลอย่างน้อย 2 ตัวอักษร

                    </p>

                    <div data-search-results
                        hidden
                        class="max-h-60 overflow-auto rounded-card border border-border">
                    </div>

                </div>

                <!-- Selected Account -->

                <div data-selected-account
                    hidden
                    class="flex items-center gap-3 rounded-card border border-border p-3">

                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-primary-soft text-primary">

                        <i class="fa-solid fa-user"
                            aria-hidden="true"></i>

                    </div>

                    <div class="min-w-0 flex-1">

                        <p data-selected-name
                            class="wrap-break-word font-medium">
                        </p>

                        <p data-selected-email
                            class="wrap-break-word text-caption text-muted">
                        </p>

                        <p class="text-caption text-success">
                            เลือกบัญชีแล้ว
                        </p>

                    </div>

                    <button type="button"
                        data-change-account
                        class="text-menu font-medium text-primary">

                        เปลี่ยน

                    </button>

                </div>

                </fieldset>

                <!-- Role Selection -->

                <fieldset class="space-y-2">

                    <legend class="mb-2 text-menu font-medium">
                        บทบาทภายในโครงการ
                    </legend>

                    <?php

                    $descriptions = [
                        'SPORT_MANAGER' =>
                        'จัดการกีฬาและการแข่งขันที่รับผิดชอบ',

                        'MATCH_OFFICIAL' =>
                        'บันทึกผลแมตช์ที่ได้รับมอบหมาย',

                        'PUBLIC_RELATION' =>
                        'จัดการข่าวประชาสัมพันธ์',
                    ];

                    ?>

                    <?php foreach ($roles as $code => $label): ?>

                        <label class="flex cursor-pointer items-start gap-3 rounded-control border border-border p-3 hover:bg-background">

                            <input type="radio"
                                name="role_code"
                                required
                                value="<?= e((string) $code) ?>"
                                <?= $retryRole === $code
                                    ? 'checked' : '' ?>
                                class="mt-1 h-4 w-4 shrink-0 accent-primary">

                            <span class="min-w-0">

                                <span class="block text-menu font-medium">
                                    <?= e($label) ?>
                                </span>

                                <span class="mt-1 block text-caption text-muted">
                                    <?= e($descriptions[$code] ?? '') ?>
                                </span>

                            </span>

                        </label>

                    <?php endforeach; ?>

                </fieldset>

                <!-- Form Actions -->

                <div class="flex flex-wrap justify-end gap-dialog-action pt-1">

                    <button type="button"
                        data-dialog-close
                        class="<?= e($secondaryClass) ?>">

                        ยกเลิก

                    </button>

                    <button type="submit"
                        data-add-staff
                        disabled
                        class="<?= e($primaryClass) ?> disabled:cursor-not-allowed disabled:opacity-40">

                        <?= $retryCreate ? 'สร้างบัญชีและเพิ่มทีมงาน' : 'เพิ่มทีมงาน' ?>

                    </button>

                </div>

                <noscript>

                    <p class="text-menu text-warning">
                        กรุณาเปิด JavaScript เพื่อค้นหาบัญชี
                    </p>

                </noscript>

            </form>
    <?php
            },
        ];

        require BASE_PATH . '/app/Views/components/dialog.php';
    }


    // ==========================================
    // Shared Confirmation Dialog
    // โหลดเพียงครั้งเดียวต่อหน้า
    // ==========================================

    if ($canManageRows) {

        require BASE_PATH
            . '/app/Views/components/confirm-dialog.php';
    }

    ?>

</section>
<?php if ($canAdd || $canManageRows): ?>

    <?php

    // โหลด Shared Dialog Controller
    $dialogScriptUrl = 'assets/js/dialog.js';

    $dialogScriptPath = BASE_PATH
        . '/public/'
        . $dialogScriptUrl;

    $dialogScriptVersion = is_file($dialogScriptPath)
        ? filemtime($dialogScriptPath)
        : false;

    if ($dialogScriptVersion !== false) {
        $dialogScriptUrl .= '?v=' . $dialogScriptVersion;
    }

    ?>

    <script src="<?= e($dialogScriptUrl) ?>" defer></script>

<?php endif; ?>

<?php if ($canAdd): ?>

    <script
        src="assets/js/staff-search.js?v=<?= (int) filemtime(
                                                BASE_PATH . '/public/assets/js/staff-search.js'
                                            ) ?>"
        defer>
    </script>

<?php endif; ?>
