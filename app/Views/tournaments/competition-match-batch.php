<?php

declare(strict_types=1);

use App\Services\TournamentCompetitionService;

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

$dialog = [
    'id' => 'match-batch', 'title' => 'จัดการหลายแมตช์', 'size' => 'lg',
    'show_close' => false,
    'render' => static function () use (
        $data, $formUrl, $csrf, $input, $primary, $secondary, $canAddVenue, $duties,
        $suggestedDay, $dateLimits, $scheduleWindow, $defaultDuration, $defaultBreak, $sportSettingsUrl
    ): void {
        ?>
        <form method="post" action="<?= e($formUrl) ?>" data-match-batch-form
            data-batch-limit="<?= TournamentCompetitionService::MATCH_BATCH_LIMIT ?>" class="space-y-4">
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
            <p data-batch-summary class="text-menu text-muted"></p>
            <fieldset data-batch-fields="schedule" class="grid gap-3 sm:grid-cols-2">
                <div class="sm:col-span-2"><?php $scheduleWindow('batch-schedule-window'); ?></div>
                <label class="grid gap-1 text-menu">
                    วันที่เริ่มแมตช์แรก
                    <input type="date" name="schedule_date" required value="<?= e($suggestedDay) ?>"
                        aria-describedby="batch-schedule-window" class="<?= e($input) ?>"<?php $dateLimits(); ?>>
                </label>
                <label class="grid gap-1 text-menu">
                    เวลาเริ่มแมตช์แรก (24 ชั่วโมง)
                    <input type="text" name="schedule_time" required maxlength="5" pattern="([01][0-9]|2[0-3]):[0-5][0-9]"
                        value="09:00" placeholder="HH:mm" class="<?= e($input) ?>">
                </label>
                <div class="flex min-w-0 items-end gap-2 sm:col-span-2">
                    <label class="grid min-w-0 flex-1 gap-1 text-menu">
                        สนามแข่งขัน
                        <select name="venue_id" data-schedule-venue required class="<?= e($input) ?>">
                            <option value=""><?= $data['venues'] === [] ? 'ยังไม่มีสนามที่เปิดใช้งาน' : 'เลือกสนาม' ?></option>
                            <?php foreach ($data['venues'] as $venue): ?>
                                <option value="<?= e((string) $venue['venue_id']) ?>"><?= e($venue['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <?php if ($canAddVenue): ?>
                        <button type="button" data-dialog-open data-add-schedule-venue aria-haspopup="dialog" aria-controls="venue-create"
                            class="<?= e($secondary) ?> shrink-0">เพิ่มสนาม</button>
                    <?php endif; ?>
                </div>
                <label class="grid gap-1 text-menu">
                    ระยะเวลาต่อแมตช์ (นาที)
                    <input type="number" name="duration" value="<?= e($defaultDuration) ?>" min="1" max="1440" required
                        placeholder="ระบุนาที" class="<?= e($input) ?>">
                </label>
                <label class="grid gap-1 text-menu">
                    เวลาพักระหว่างแมตช์ (นาที)
                    <input type="number" name="break" value="<?= e($defaultBreak) ?>" min="0" max="1440" required class="<?= e($input) ?>">
                </label>
                <?php if ($sportSettingsUrl !== null): ?>
                    <a href="<?= e($sportSettingsUrl) ?>" class="text-caption text-primary hover:underline sm:col-span-2">ตั้งค่าเริ่มต้นของกีฬา</a>
                <?php endif; ?>
            </fieldset>
            <fieldset data-batch-fields="assignment" hidden disabled>
                <label class="grid gap-1 text-menu">
                    เจ้าหน้าที่และหน้าที่
                    <select name="official" required class="<?= e($input) ?>">
                        <option value="">เลือกจากเจ้าหน้าที่ประจำกีฬา</option>
                        <?php foreach ($data['eligible_officials'] as $person): ?>
                            <option value="<?= e($person['staff_id'] . ':' . $person['duty']) ?>">
                                <?= e($person['display_name'] . ' · ' . ($duties[$person['duty']] ?? $person['duty'])) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <p class="mt-2 text-caption text-muted">ระบบจะเพิ่มหน้าที่ประจำแมตช์จากรายชื่อเจ้าหน้าที่ที่ได้รับมอบหมายในกีฬานี้</p>
            </fieldset>
            <p data-batch-error role="alert" class="text-menu text-danger" hidden></p>
            <section data-batch-review aria-labelledby="match-batch-preview-heading" class="space-y-2" hidden>
                <h3 id="match-batch-preview-heading" class="font-semibold">ตรวจตัวอย่างก่อนบันทึก</h3>
                <p data-batch-review-summary role="status" class="text-menu text-muted"></p>
                <ol data-batch-results class="max-h-72 divide-y divide-border overflow-y-auto rounded-control border border-border text-menu"></ol>
            </section>
            <div class="flex flex-wrap justify-end gap-2 border-t border-border pt-3">
                <button type="button" data-dialog-close class="<?= e($secondary) ?>">ปิด</button>
                <button type="submit" data-batch-preview class="<?= e($secondary) ?>">ตรวจตัวอย่าง</button>
                <button type="button" data-batch-save disabled
                    class="<?= e($primary) ?> disabled:cursor-not-allowed disabled:opacity-50">ยืนยันและบันทึก</button>
            </div>
        </form>
        <?php
    },
];
require BASE_PATH . '/app/Views/components/dialog.php';
