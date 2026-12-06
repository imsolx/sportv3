<?php

declare(strict_types=1);

/**
 * หน้าที่: แสดงและจัดการทีมงานใน Dashboard เดิม (Phase 3.3.7)
 * การทำงาน: ใช้ข้อมูลจาก Controller เดิม, กรองรายการ และส่ง POST/CSRF
 * เฉพาะคำสั่งที่ Backend รองรับ ไม่อ่านฐานข้อมูลหรือเปลี่ยนสิทธิ์จาก View
 *
 * @var array $data
 */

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
        <p role="alert" class="rounded-control border border-danger/20 bg-danger-soft p-3 text-body text-danger">ไม่สามารถเปิดข้อมูลทีมงานได้</p>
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
$retryAdd = $httpStatus === 422 && ($form['action'] ?? '') === 'add_staff' && $allowed;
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
            <button type="button" class="<?= e($primaryClass) ?> shrink-0" data-staff-add-open aria-haspopup="dialog" aria-controls="staff-add">เพิ่มทีมงาน</button>
        <?php endif; ?>
    </div>

    <?php if ($notice !== ''): ?>
        <p role="status" class="break-words rounded-control border border-success/20 bg-success-soft p-3 text-body text-success"><?= e($notice) ?></p>
    <?php endif; ?>
    <?php if ($reloadRequired): ?>
        <div role="alert" class="space-y-3 rounded-control border border-warning/20 bg-warning-soft p-3 text-body text-warning">
            <p class="break-words"><?= e($error !== '' ? $error : 'ไม่สามารถบันทึกข้อมูลได้') ?></p>
            <p>กรุณาโหลดข้อมูลล่าสุดก่อนดำเนินการอีกครั้ง</p>
            <a class="<?= e($secondaryClass) ?>" href="<?= e($formUrl) ?>">โหลดข้อมูลใหม่</a>
        </div>
    <?php elseif ($error !== '' && !$retryAdd): ?>
        <p role="alert" class="break-words rounded-control border border-danger/20 bg-danger-soft p-3 text-body text-danger"><?= e($error) ?></p>
    <?php endif; ?>
    <?php if (!$isDraft): ?>
        <p class="rounded-control border border-border bg-surface p-3 text-menu text-muted">แก้ไขทีมงานได้เฉพาะทัวร์นาเมนท์ฉบับร่าง</p>
    <?php elseif (!$allowed): ?>
        <p class="rounded-control border border-border bg-surface p-3 text-menu text-muted">แสดงข้อมูลในโหมดอ่านอย่างเดียว</p>
    <?php endif; ?>

    <!-- ตัวกรองไม่เปลี่ยนข้อมูลในฐานข้อมูล -->
    <section class="min-w-0 space-y-4" aria-labelledby="staff-list-heading">
        <h2 id="staff-list-heading" class="sr-only">รายชื่อทีมงาน</h2>
        <form action="tournament-staff.php" method="get" class="flex min-w-0 flex-wrap items-end gap-3">
            <input type="hidden" name="tournament_id" value="<?= e($tournamentId) ?>">
            <label class="grid w-full min-w-0 gap-2 text-menu font-medium text-foreground sm:w-auto sm:flex-1">
                ค้นหาชื่อหรืออีเมล
                <input type="search" name="q" value="<?= e($search) ?>" maxlength="254" class="<?= e($inputClass) ?>">
            </label>
            <label class="grid min-w-0 flex-1 gap-2 text-menu font-medium text-foreground sm:flex-none">
                บทบาท
                <select name="role_filter" class="<?= e($inputClass) ?>">
                    <option value="">ทุกบทบาท</option>
                    <?php foreach ($allRoles as $code => $label): ?>
                        <option value="<?= e((string) $code) ?>" <?= $roleFilter === (string) $code ? 'selected' : '' ?>><?= e((string) $label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="grid min-w-0 flex-1 gap-2 text-menu font-medium text-foreground sm:flex-none">
                สถานะสมาชิก
                <select name="status_filter" class="<?= e($inputClass) ?>">
                    <option value="">ทุกสถานะ</option>
                    <?php foreach ($statusLabels as $code => $label): ?>
                        <option value="<?= e($code) ?>" <?= $statusFilter === $code ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button class="<?= e($secondaryClass) ?>" type="submit">ค้นหา</button>
            <?php if ($filterQuery): ?>
                <a class="<?= e($secondaryClass) ?>" href="<?= e($staffUrl) ?>">ล้างตัวกรอง</a>
            <?php endif; ?>
        </form>

        <?php if ($members === []): ?>
            <p class="rounded-card border border-border bg-surface p-5 text-center text-body text-muted"><?= $filterQuery ? 'ไม่พบสมาชิกตามเงื่อนไขที่ค้นหา' : 'ยังไม่มีสมาชิกในทัวร์นาเมนท์นี้' ?></p>
        <?php else: ?>
            <div class="min-w-0 overflow-x-auto rounded-card border border-border bg-surface" role="region" aria-label="รายชื่อทีมงาน เลื่อนแนวนอนเพื่อดูทุกคอลัมน์" tabindex="0">
                <table class="w-full min-w-[48rem] table-fixed text-left text-body text-foreground">
                    <thead class="border-b border-border bg-background text-menu text-muted">
                        <tr>
                            <th scope="col" class="w-2/5 px-4 py-3 font-medium">ชื่อ / อีเมล</th>
                            <th scope="col" class="w-1/5 px-4 py-3 font-medium">บทบาท</th>
                            <th scope="col" class="w-1/6 px-4 py-3 font-medium">สถานะ</th>
                            <?php if ($canManageRows): ?><th scope="col" class="px-4 py-3 text-right font-medium">จัดการ</th><?php endif; ?>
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
                            // ไม่แสดง mutation controls สำหรับบทบาทคุ้มครองหรือสมาชิกที่ถูกนำออก
                            $editable = $canManageRows && isset($roles[$memberRole]);
                            $canChangeRole = $editable && $isActive && $accountActive && count($roles) > 1;
                            $canSuspend = $editable && $isActive;
                            $canEnable = $editable && $isSuspended && $accountActive;
                            ?>
                            <tr data-staff-id="<?= e($memberId) ?>">
                                <th scope="row" class="px-4 py-3 align-middle font-medium">
                                    <div class="break-words [overflow-wrap:anywhere]"><?= e((string) $member['display_name']) ?></div>
                                    <div class="break-all text-caption font-normal text-muted"><?= e((string) $member['email']) ?></div>
                                </th>
                                <td class="break-words px-4 py-3 align-middle [overflow-wrap:anywhere]"><?= e((string) $member['role_name']) ?></td>
                                <td class="px-4 py-3 align-middle">
                                    <span class="inline-flex whitespace-nowrap rounded-control px-2 py-1 text-caption font-medium <?= e($statusClasses[$memberStatus] ?? 'bg-background text-muted') ?>"><?= e($statusLabels[$memberStatus] ?? $memberStatus) ?></span>
                                    <?php if (!$accountActive): ?><span class="mt-1 block text-caption text-muted">บัญชีไม่พร้อมใช้งาน</span><?php endif; ?>
                                </td>
                                <?php if ($canManageRows): ?>
                                    <td class="px-4 py-3 align-middle text-right">
                                        <?php if ($canChangeRole || $canSuspend || $canEnable): ?>
                                            <details class="min-w-0">
                                                <summary class="inline-flex min-h-control cursor-pointer list-none items-center justify-center gap-2 rounded-control px-3 py-2 text-menu font-medium text-primary hover:bg-primary-soft focus-visible:outline-2 focus-visible:outline-primary [&::-webkit-details-marker]:hidden">จัดการ <i class="fa-solid fa-chevron-down text-caption" aria-hidden="true"></i></summary>
                                                <div class="mt-3 space-y-3 text-left">
                                                    <?php if ($canChangeRole): ?>
                                                        <form action="<?= e($formUrl) ?>" method="post" class="grid min-w-0 gap-3" data-staff-confirm="ยืนยันการเปลี่ยนบทบาทสมาชิกคนนี้หรือไม่">
                                                            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                                            <input type="hidden" name="staff_id" value="<?= e($memberId) ?>">
                                                            <input type="hidden" name="expected_role" value="<?= e($memberRole) ?>">
                                                            <input type="hidden" name="action" value="change_role">
                                                            <select name="role_code" aria-label="บทบาทใหม่ของ <?= e((string) $member['display_name']) ?>" required class="<?= e($inputClass) ?>">
                                                                <option value="">เลือกบทบาทใหม่</option>
                                                                <?php foreach ($roles as $code => $label): ?>
                                                                    <?php if ((string) $code !== $memberRole): ?>
                                                                        <option value="<?= e((string) $code) ?>"><?= e((string) $label) ?></option>
                                                                    <?php endif; ?>
                                                                <?php endforeach; ?>
                                                            </select>
                                                            <button class="<?= e($secondaryClass) ?>" type="submit">เปลี่ยนบทบาท</button>
                                                        </form>
                                                    <?php endif; ?>
                                                    <?php if ($canSuspend || $canEnable): ?>
                                                        <form action="<?= e($formUrl) ?>" method="post" data-staff-confirm="<?= $canSuspend ? 'ยืนยันการระงับสมาชิกคนนี้หรือไม่' : 'ยืนยันการเปิดใช้งานสมาชิกคนนี้หรือไม่' ?>">
                                                            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                                            <input type="hidden" name="staff_id" value="<?= e($memberId) ?>">
                                                            <input type="hidden" name="expected_status" value="<?= e($memberStatus) ?>">
                                                            <input type="hidden" name="target_status" value="<?= $canSuspend ? 'SUSPENDED' : 'ACTIVE' ?>">
                                                            <input type="hidden" name="action" value="update_status">
                                                            <button class="<?= e($canSuspend ? $dangerClass : $secondaryClass) ?> w-full" type="submit"><?= $canSuspend ? 'ระงับสมาชิก' : 'เปิดใช้งาน' ?></button>
                                                        </form>
                                                    <?php endif; ?>
                                                </div>
                                            </details>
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

    <!-- Native Dialog และ confirmation ใช้ JavaScript เดิมของ Staff Management -->
    <?php if ($canAdd): ?>
        <dialog id="staff-add" data-staff-add-dialog data-open-on-load="<?= $retryAdd ? 'true' : 'false' ?>" class="m-auto max-h-[calc(100dvh_-_2rem)] w-[calc(100%_-_2rem)] max-w-lg overflow-y-auto rounded-panel border border-border bg-surface p-4 text-foreground backdrop:bg-foreground/40 sm:p-5" aria-labelledby="staff-add-heading">
            <h2 id="staff-add-heading" class="text-section-title font-semibold text-foreground">เพิ่มทีมงาน</h2>
            <p class="mt-2 text-menu text-muted">เพิ่มจากบัญชีผู้ใช้ที่มีอยู่และพร้อมใช้งานในระบบ</p>
            <?php if ($retryAdd && $error !== ''): ?>
                <p role="alert" class="mt-4 break-words rounded-control border border-danger/20 bg-danger-soft p-3 text-body text-danger"><?= e($error) ?></p>
            <?php endif; ?>
            <form action="<?= e($formUrl) ?>" method="post" class="mt-4 space-y-4">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="add_staff">
                <label class="grid min-w-0 gap-2 text-menu font-medium text-foreground">
                    อีเมลบัญชี
                    <input type="email" name="email" value="<?= e($retryEmail) ?>" maxlength="254" required autofocus class="<?= e($inputClass) ?>">
                </label>
                <label class="grid min-w-0 gap-2 text-menu font-medium text-foreground">
                    บทบาท
                    <select name="role_code" required class="<?= e($inputClass) ?>">
                        <option value="">เลือกบทบาท</option>
                        <?php foreach ($roles as $code => $label): ?>
                            <option value="<?= e((string) $code) ?>" <?= $retryRole === (string) $code ? 'selected' : '' ?>><?= e((string) $label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <div class="flex flex-wrap justify-end gap-3 border-t border-border pt-4">
                    <button class="<?= e($secondaryClass) ?>" type="button" data-staff-add-close>ยกเลิก</button>
                    <button class="<?= e($primaryClass) ?>" type="submit">บันทึก</button>
                </div>
            </form>
        </dialog>
    <?php endif; ?>
</section>
<?php if ($canAdd || $canManageRows): ?>
    <script src="assets/js/tournament-staff.js" defer></script>
<?php endif; ?>