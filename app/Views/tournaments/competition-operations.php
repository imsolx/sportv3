<?php

declare(strict_types=1);

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

$matchFields = static function (string $action) use ($csrf): void {
    ?>
    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
    <input type="hidden" name="action" value="<?= e($action) ?>">
    <input type="hidden" name="match_id" value="">
    <input type="hidden" name="expected_version" value="">
    <?php
};
$duties = ['MANAGER' => 'ผู้จัดการ', 'REFEREE' => 'กรรมการ', 'SCORER' => 'ผู้บันทึกคะแนน', 'REVIEWER' => 'ผู้ตรวจสอบ', 'PR' => 'ประชาสัมพันธ์'];
$canAddVenue = $data['role_code'] === 'OPERATION_ADMIN';
$defaultDuration = (string) ($data['sport']['default_match_duration_minutes'] ?? '');
$defaultBreak = (string) ($data['sport']['default_match_break_minutes'] ?? 0);
$sportSettingsUrl = $canAddVenue && in_array('sports', array_column($data['dashboard_menus'], 'key'), true)
    ? 'tournament-sport-settings.php?' . http_build_query([
        'tournament_id' => $tournamentId, 'tournament_sport_id' => $data['selected_sport_id'],
    ]) . '#scheduling-defaults'
    : null;
$startsOn = $data['tournament']['starts_on'];
$endsOn = $data['tournament']['ends_on'];
$filteredDay = $data['schedule_filters']['date'];
$suggestedDay = $filteredDay ?? (new DateTimeImmutable('today', $zone))->format('Y-m-d');
if ($startsOn !== null && $suggestedDay < $startsOn) {
    $suggestedDay = $startsOn;
}
if ($endsOn !== null && $suggestedDay > $endsOn) {
    $suggestedDay = $endsOn;
}
$dateLimits = static function () use ($startsOn, $endsOn): void {
    if ($startsOn !== null) {
        echo ' min="' . e($startsOn) . '"';
    }
    if ($endsOn !== null) {
        echo ' max="' . e($endsOn) . '"';
    }
};
$dateRange = match (true) {
    $startsOn !== null && $endsOn !== null => $startsOn . ' ถึง ' . $endsOn,
    $startsOn !== null => 'ตั้งแต่ ' . $startsOn,
    $endsOn !== null => 'ถึง ' . $endsOn,
    default => 'ยังไม่ได้กำหนด',
};
$editDatesUrl = $canEdit && $data['can_manage_lifecycle'] && $data['tournament_status'] === 'DRAFT'
    ? 'tournament-management.php?' . http_build_query(['tournament_id' => $tournamentId, 'edit' => '1'])
    : null;
$scheduleWindow = static function (string $id) use ($dateRange, $editDatesUrl, $zone): void {
    ?>
    <p id="<?= e($id) ?>" class="flex flex-wrap gap-x-3 gap-y-1 text-caption text-muted">
        <span>ช่วงวันที่โครงการ <?= e($dateRange) ?> · เวลา <?= e($zone->getName()) ?></span>
        <?php if ($editDatesUrl !== null): ?>
            <a href="<?= e($editDatesUrl) ?>" class="font-medium text-primary hover:underline">แก้ไขช่วงวันที่โครงการ</a>
        <?php endif; ?>
    </p>
    <?php
};
$dialog = [
    'id' => 'match-operations', 'title' => 'จัดตารางและเจ้าหน้าที่', 'size' => 'lg',
    'show_close' => false, 'backdrop_close' => false,
    'render' => static function () use (
        $data, $formUrl, $matchFields, $input, $primary, $secondary, $duties, $canAddVenue, $assignmentsUrl,
        $suggestedDay, $dateLimits, $scheduleWindow, $defaultDuration, $sportSettingsUrl, $zone
    ): void {
        ?>
        <div class="space-y-4">
            <p data-match-title class="text-menu font-medium"></p>
            <p data-match-pending hidden class="rounded-control bg-warning-soft p-3 text-menu text-warning">ยังทราบผู้เข้าแข่งขันไม่ครบ ต้องตรวจตารางซ้ำเมื่อทราบทีมทั้งสองฝั่ง</p>
            <h3 class="font-semibold">ตารางแข่งขัน</h3>
                <form action="<?= e($formUrl) ?>" method="post" class="space-y-3"
                    data-match-schedule-form data-timezone="<?= e($zone->getName()) ?>">
                    <?php $matchFields('preview_match_schedule'); ?>
                    <?php $scheduleWindow('match-schedule-window'); ?>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <label class="grid gap-1 text-menu">
                            วันที่แข่งขัน
                            <input name="schedule_date" type="date" required value="<?= e($suggestedDay) ?>"
                                aria-describedby="match-schedule-window" class="<?= e($input) ?>"<?php $dateLimits(); ?>>
                        </label>
                        <label class="grid gap-1 text-menu">
                            เวลาเริ่ม (24 ชั่วโมง)
                            <input name="schedule_time" type="text" required maxlength="5" pattern="([01][0-9]|2[0-3]):[0-5][0-9]"
                                value="09:00" placeholder="HH:mm" class="<?= e($input) ?>">
                        </label>
                        <label class="grid gap-1 text-menu">
                            ระยะเวลาจอง (นาที)
                            <input name="duration" type="number" min="1" max="1440" step="1"
                                value="<?= e($defaultDuration) ?>" placeholder="ระบุนาที" class="<?= e($input) ?>">
                        </label>
                    </div>
                    <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1 text-menu">
                        <span>สิ้นสุด <output class="font-medium" data-schedule-end>—</output></span>
                        <?php if ($sportSettingsUrl !== null): ?>
                            <a href="<?= e($sportSettingsUrl) ?>" class="text-caption text-primary hover:underline">ตั้งค่าเริ่มต้นของกีฬา</a>
                        <?php endif; ?>
                    </div>
                    <label class="grid gap-1 text-menu">สนามแข่งขัน
                        <select name="venue_id" data-schedule-venue required class="<?= e($input) ?>">
                            <option value=""><?= $data['venues'] === [] ? 'ยังไม่มีสนามที่เปิดใช้งาน' : 'เลือกสนาม' ?></option>
                            <?php foreach ($data['venues'] as $venue): ?>
                                <option value="<?= e((string) $venue['venue_id']) ?>"><?= e($venue['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <p data-venue-empty class="text-caption text-muted" <?= $data['venues'] !== [] ? 'hidden' : '' ?>>
                        <?= $canAddVenue ? 'เพิ่มสนามเพื่อจัดตารางแมตช์นี้' : 'ให้ผู้จัดการโครงการเพิ่มสนามก่อนจัดตาราง' ?>
                    </p>
                    <p data-schedule-error role="alert" class="text-menu text-danger" hidden></p>
                    <div data-schedule-review role="status" class="space-y-1 rounded-control border border-border bg-background p-3 text-menu" hidden>
                        <p data-schedule-before class="text-muted"></p>
                        <p data-schedule-after class="font-medium"></p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <?php if ($canAddVenue): ?>
                            <button type="button" data-dialog-open data-add-schedule-venue aria-haspopup="dialog" aria-controls="venue-create"
                                class="<?= e($secondary) ?>">เพิ่มสนาม</button>
                        <?php endif; ?>
                        <button class="<?= e($secondary) ?>" type="submit" data-schedule-preview>ตรวจตาราง</button>
                        <button class="<?= e($primary) ?> disabled:opacity-50" type="button" data-schedule-save disabled>ยืนยันบันทึกตาราง</button>
                    </div>
                </form>
            <form action="<?= e($formUrl) ?>" method="post" data-unschedule hidden
                data-confirm-title="ยกเลิกตาราง" data-confirm-message="ยกเลิกวัน เวลา และสนามของแมตช์นี้หรือไม่?" data-confirm-label="ยกเลิกตาราง">
                <?php $matchFields('unschedule_match'); ?>
                <button type="submit" class="<?= e($secondary) ?>">ยกเลิกตาราง</button>
            </form>
            <h3 class="border-t border-border pt-3 font-semibold">เจ้าหน้าที่ประจำแมตช์</h3>
            <ul data-assigned-officials class="space-y-1 text-menu"></ul>
            <?php if (($data['eligible_officials'] ?? []) !== []): ?>
                <form action="<?= e($formUrl) ?>" method="post" class="space-y-3">
                    <?php $matchFields('assign_official'); ?>
                    <label class="grid gap-1 text-menu">การมอบหมายที่ต้องการเปลี่ยน
                        <select name="old_official" class="<?= e($input) ?>"><option value="">เพิ่มการมอบหมายใหม่</option></select>
                    </label>
                    <label class="grid gap-1 text-menu">เจ้าหน้าที่และหน้าที่
                        <select name="official" required class="<?= e($input) ?>">
                            <option value="">เลือกเจ้าหน้าที่</option>
                            <?php foreach ($data['eligible_officials'] as $person): ?>
                                <option value="<?= e($person['staff_id'] . ':' . $person['duty']) ?>"><?= e($person['display_name'] . ' · ' . ($duties[$person['duty']] ?? $person['duty'])) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <button class="<?= e($primary) ?>" type="submit">บันทึกการมอบหมาย</button>
                </form>
            <?php else: ?>
                <p class="text-menu text-muted">
                    เพิ่มเจ้าหน้าที่ในรายการกีฬาก่อน แล้วจึงเลือกผู้รับผิดชอบแมตช์
                    <a class="text-primary hover:underline" href="<?= e($assignmentsUrl) ?>">ไปที่มอบหมายงานระดับกีฬา</a>
                </p>
            <?php endif; ?>
            <form action="<?= e($formUrl) ?>" method="post" data-remove-official hidden class="space-y-3"
                data-confirm-title="นำเจ้าหน้าที่ออก" data-confirm-message="นำการมอบหมายนี้ออกจากแมตช์หรือไม่?" data-confirm-label="นำออก" data-confirm-tone="danger">
                <?php $matchFields('remove_official'); ?>
                <label class="grid gap-1 text-menu">การมอบหมายที่ต้องการนำออก
                    <select name="old_official" required class="<?= e($input) ?>"></select>
                </label>
                <button type="submit" class="<?= e($secondary) ?>">นำการมอบหมายออก</button>
            </form>
            <div class="flex justify-end border-t border-border pt-3">
                <button type="button" data-dialog-close class="<?= e($secondary) ?>">ปิด</button>
            </div>
        </div>
        <?php
    },
];
require BASE_PATH . '/app/Views/components/dialog.php';

if ($showBatch) {
    require BASE_PATH . '/app/Views/tournaments/competition-match-batch.php';
}

if ($canAddVenue) {
    $dialog = [
        'id' => 'venue-create', 'title' => 'เพิ่มสนามแข่งขัน', 'size' => 'sm', 'show_close' => false,
        'render' => static function () use ($formUrl, $csrf, $input, $primary, $secondary): void {
            ?>
            <form action="<?= e($formUrl) ?>" method="post" class="space-y-4" data-create-schedule-venue>
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="create_venue">
                <label class="grid gap-1 text-menu">ชื่อสนาม<input name="name" required maxlength="160" class="<?= e($input) ?>"></label>
                <p data-venue-error role="alert" class="text-menu text-danger" hidden></p>
                <div class="flex justify-end gap-2">
                    <button type="button" data-dialog-close class="<?= e($secondary) ?>">ยกเลิก</button>
                    <button type="submit" class="<?= e($primary) ?>">เพิ่มสนาม</button>
                </div>
            </form>
            <?php
        },
    ];
    require BASE_PATH . '/app/Views/components/dialog.php';
}
