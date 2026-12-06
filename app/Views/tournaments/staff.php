<?php

declare(strict_types=1);

/**
 * หน้าที่: แสดงรายชื่อทีมงานและฟอร์มจัดการสมาชิกใน Dashboard เดิม
 * การทำงาน: แสดงรายการเป็นงานหลัก และเปิด Dialog เพิ่มทีมงานเมื่อผู้ใช้สั่งเท่านั้น
 * โดยใช้ข้อมูล สิทธิ์ เงื่อนไข และคำสั่ง POST/CSRF ที่ Backend กำหนดไว้เดิม
 *
 * @var array $data
 */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

// เตรียมข้อมูลและรูปแบบ Controls โดยไม่เปลี่ยนเงื่อนไขสิทธิ์หรือ URL
$roles = $data['assignable_roles'];
$canEdit = $data['can_edit'];
$csrf = csrf_token();
$inputClass = 'block min-h-control w-full min-w-0 rounded-control border border-border bg-surface px-3 py-2 text-menu text-foreground focus-visible:outline-2 focus-visible:outline-primary';
$primaryClass = 'inline-flex min-h-control items-center justify-center rounded-control bg-primary px-4 py-2 text-menu font-medium text-white hover:bg-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
$secondaryClass = 'inline-flex min-h-control items-center justify-center rounded-control border border-border bg-surface px-4 py-2 text-menu font-medium text-foreground hover:bg-nav-hover focus-visible:outline-2 focus-visible:outline-primary';
$dangerClass = 'inline-flex min-h-control items-center justify-center rounded-control border border-danger/20 bg-danger-soft px-4 py-2 text-menu font-medium text-danger hover:bg-danger/10 focus-visible:outline-2 focus-visible:outline-danger';
$filterQuery = array_filter(['q' => $data['search'], 'role_filter' => $data['role_filter']], static fn (string $value): bool => $value !== '');
$formUrl = $staffUrl . ($filterQuery ? '&' . http_build_query($filterQuery) : '');
$addFormHasError = $data['form_error'] !== '' && ($_POST['action'] ?? '') === 'add';
$statusLabels = ['ACTIVE' => 'ใช้งาน', 'SUSPENDED' => 'ระงับ', 'REMOVED' => 'นำออกแล้ว'];
?>
<section class="min-w-0 space-y-4" aria-labelledby="staff-heading">
    <!-- 1. หัวข้อหน้าและคำสั่งหลัก -->
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 id="staff-heading" class="text-page-title font-semibold text-foreground">จัดการทีมงาน</h1>
        <?php if ($canEdit): ?>
            <button type="button" class="<?= e($primaryClass) ?> shrink-0" data-staff-add-open aria-haspopup="dialog" aria-controls="staff-add">เพิ่มทีมงาน</button>
        <?php endif; ?>
    </div>

    <?php if ($data['notice'] !== ''): ?>
        <p role="status" class="rounded-control border border-success/20 bg-success-soft p-3 text-body text-success break-words"><?= e($data['notice']) ?></p>
    <?php endif; ?>
    <?php if ($data['form_error'] !== '' && !$addFormHasError): ?>
        <p role="alert" class="rounded-control border border-danger/20 bg-danger-soft p-3 text-body text-danger break-words"><?= e($data['form_error']) ?></p>
    <?php endif; ?>
    <?php if (!$canEdit): ?>
        <p class="rounded-control border border-border bg-surface p-3 text-menu text-muted">แก้ไขทีมงานได้เฉพาะทัวร์นาเมนท์ฉบับร่าง</p>
    <?php endif; ?>

    <!-- 2. Search และ Role Filter ใช้ขอบเดียวกับหัวข้อและตาราง -->
    <section class="min-w-0 space-y-4" aria-labelledby="staff-list-heading">
        <h2 id="staff-list-heading" class="sr-only">รายชื่อทีมงาน</h2>
        <form action="tournament-staff.php" method="get" class="flex min-w-0 max-w-3xl flex-wrap items-end gap-3">
            <input type="hidden" name="tournament_id" value="<?= e($id) ?>">
            <label class="grid w-full min-w-0 gap-2 text-menu font-medium text-foreground sm:w-auto sm:flex-1">
                ค้นหาชื่อหรืออีเมล
                <input type="search" name="q" value="<?= e($data['search']) ?>" maxlength="254" class="<?= e($inputClass) ?>">
            </label>
            <label class="grid min-w-0 flex-1 gap-2 text-menu font-medium text-foreground sm:flex-none">
                บทบาท
                <select name="role_filter" class="<?= e($inputClass) ?>">
                    <option value="">ทุกบทบาท</option>
                    <?php foreach ($data['roles'] as $code => $label): ?>
                        <option value="<?= e($code) ?>" <?= $data['role_filter'] === $code ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button class="<?= e($secondaryClass) ?>" type="submit">ค้นหา</button>
            <?php if ($filterQuery): ?>
                <a class="<?= e($secondaryClass) ?>" href="<?= e($staffUrl) ?>">ล้างตัวกรอง</a>
            <?php endif; ?>
        </form>

        <!-- 3. ตารางเลื่อนแนวนอนได้ภายในกรอบ โดยไม่ทำให้ทั้งหน้าล้น -->
        <?php if ($data['members'] === []): ?>
            <p class="rounded-card border border-border p-4 text-center text-body sm:p-5 text-muted">
                <?= $filterQuery ? 'ไม่พบสมาชิกตามเงื่อนไขที่ค้นหา' : 'ยังไม่มีสมาชิกในทัวร์นาเมนท์นี้' ?>
            </p>
        <?php else: ?>
            <div class="min-w-0 overflow-x-auto rounded-card border border-border" role="region" aria-label="รายชื่อทีมงาน เลื่อนแนวนอนเพื่อดูทุกคอลัมน์" tabindex="0">
                <table class="w-full min-w-[48rem] table-fixed text-left text-body text-foreground">
                    <thead class="border-b border-border bg-background text-menu text-muted">
                        <tr>
                            <th scope="col" class="w-2/5 px-4 py-3 font-medium">ชื่อ / อีเมล</th>
                            <th scope="col" class="w-1/5 px-4 py-3 font-medium">บทบาท</th>
                            <th scope="col" class="w-1/6 px-4 py-3 font-medium">สถานะ</th>
                            <?php if ($canEdit): ?><th scope="col" class="px-4 py-3 text-right font-medium">จัดการ</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <?php foreach ($data['members'] as $member): ?>
                            <?php
                            $memberId = (string) $member['staff_id'];
                            $editable = $canEdit && isset($roles[$member['role_code']])
                                && in_array($member['status'], ['ACTIVE', 'SUSPENDED'], true);
                            $isActive = $member['status'] === 'ACTIVE';
                            ?>
                            <tr data-staff-id="<?= e($memberId) ?>">
                                <th scope="row" class="px-4 py-3 align-middle font-medium">
                                    <div class="break-words [overflow-wrap:anywhere]"><?= e($member['display_name']) ?></div>
                                    <div class="break-all text-caption font-normal text-muted"><?= e($member['email']) ?></div>
                                </th>
                                <td class="break-words px-4 py-3 align-middle [overflow-wrap:anywhere]"><?= e($member['role_name']) ?></td>
                                <td class="whitespace-nowrap px-4 py-3 align-middle"><?= e($statusLabels[$member['status']] ?? $member['status']) ?></td>
                                <?php if ($canEdit): ?>
                                    <td class="px-4 py-3 align-middle text-right">
                                        <?php if ($editable): ?>
                                            <details class="min-w-0">
                                                <summary class="inline-flex min-h-control cursor-pointer list-none items-center justify-center gap-2 rounded-control px-3 py-2 text-menu font-medium text-primary hover:bg-primary-soft focus-visible:outline-2 focus-visible:outline-primary [&::-webkit-details-marker]:hidden">จัดการ <i class="fa-solid fa-chevron-down text-caption" aria-hidden="true"></i></summary>
                                                <div class="mt-3 space-y-3 text-left">
                                                    <form action="<?= e($formUrl) ?>" method="post" class="grid min-w-0 gap-3" data-staff-confirm="ยืนยันการเปลี่ยนบทบาทสมาชิกคนนี้หรือไม่">
                                                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                                        <input type="hidden" name="staff_id" value="<?= e($memberId) ?>">
                                                        <input type="hidden" name="action" value="role">
                                                        <select name="role" aria-label="บทบาทใหม่ของ <?= e($member['display_name']) ?>" required class="<?= e($inputClass) ?>">
                                                            <?php foreach ($roles as $code => $label): ?>
                                                                <option value="<?= e($code) ?>" <?= $member['role_code'] === $code ? 'selected' : '' ?>><?= e($label) ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                        <button class="<?= e($secondaryClass) ?>" type="submit">เปลี่ยนบทบาท</button>
                                                    </form>
                                                    <?php if ($isActive || $member['account_status'] === 'ACTIVE'): ?>
                                                        <form action="<?= e($formUrl) ?>" method="post" data-staff-confirm="<?= $isActive ? 'ยืนยันการระงับสมาชิกคนนี้หรือไม่' : 'ยืนยันการเปิดใช้งานสมาชิกคนนี้หรือไม่' ?>">
                                                            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                                            <input type="hidden" name="staff_id" value="<?= e($memberId) ?>">
                                                            <input type="hidden" name="action" value="<?= $isActive ? 'suspend' : 'enable' ?>">
                                                            <button class="<?= e($isActive ? $dangerClass : $secondaryClass) ?> w-full" type="submit"><?= $isActive ? 'ระงับสมาชิก' : 'เปิดใช้งาน' ?></button>
                                                        </form>
                                                    <?php endif; ?>
                                                </div>
                                            </details>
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

    <!-- ฟอร์มเพิ่มทีมงานแสดงเมื่อเรียกใช้เท่านั้น ไม่แย่งพื้นที่จากรายการ -->
    <?php if ($canEdit): ?>
        <dialog id="staff-add" data-staff-add-dialog data-open-on-load="<?= $addFormHasError ? 'true' : 'false' ?>" class="m-auto max-h-[calc(100dvh_-_2rem)] w-[calc(100%_-_2rem)] max-w-lg overflow-y-auto rounded-panel border border-border bg-surface p-4 text-foreground backdrop:bg-foreground/40 sm:p-5" aria-labelledby="staff-add-heading">
            <h2 id="staff-add-heading" class="text-section-title font-semibold text-foreground">เพิ่มทีมงาน</h2>
            <?php if ($addFormHasError): ?>
                <p role="alert" class="mt-4 break-words rounded-control border border-danger/20 bg-danger-soft p-3 text-body text-danger"><?= e($data['form_error']) ?></p>
            <?php endif; ?>
            <form action="<?= e($formUrl) ?>" method="post" class="mt-4 space-y-4">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="add">
                <label class="grid min-w-0 gap-2 text-menu font-medium text-foreground">
                    อีเมลบัญชี
                    <input type="email" name="email" maxlength="254" required autofocus class="<?= e($inputClass) ?>">
                </label>
                <label class="grid min-w-0 gap-2 text-menu font-medium text-foreground">
                    บทบาท
                    <select name="role" required class="<?= e($inputClass) ?>">
                        <option value="">เลือกบทบาท</option>
                        <?php foreach ($roles as $code => $label): ?>
                            <option value="<?= e($code) ?>"><?= e($label) ?></option>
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
<?php if ($canEdit): ?>
    <script src="assets/js/tournament-staff.js" defer></script>
<?php endif; ?>
