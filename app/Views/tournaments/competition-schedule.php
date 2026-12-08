<?php

declare(strict_types=1);

use App\Services\CompetitionSchedule;

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

$filters = $data['schedule_filters'];
$scheduleRows = [];
foreach ($data['stages'] as $stage) {
    $stageId = (string) $stage['stage_id'];
    if ($filters['stage'] !== null && $filters['stage'] !== $stageId) {
        continue;
    }

    foreach ($stageMatches[$stageId] ?? [] as $mid => $item) {
        $match = $item['match'];
        $preparation = $data['match_preparation'][$mid];
        $start = $localDate($match['starts_at']);
        if (($filters['unscheduled'] !== null || $filters['unstaffed'] !== null)
            && ($match['status'] === 'CANCELLED' || $match['purpose'] !== 'COMPETITION')
        ) {
            continue;
        }
        if (($filters['date'] !== null && substr($start, 0, 10) !== $filters['date'])
            || ($filters['unscheduled'] !== null && $preparation['scheduled'])
            || ($filters['unstaffed'] !== null && $preparation['recorders'] !== [])
        ) {
            continue;
        }
        $scheduleRows[] = [$stage, $item, $preparation, $start];
    }
}
usort($scheduleRows, static fn (array $left, array $right): int =>
    ($left[3] ?: '9999') <=> ($right[3] ?: '9999'));
$hasFilters = in_array(true, array_map(static fn ($value): bool => $value !== null, $filters), true);
$showBatch = $canEdit && $scheduleRows !== [];
?>

<section class="space-y-4" aria-labelledby="competition-schedule-heading" data-schedule-workspace>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <h2 id="competition-schedule-heading" class="text-section-title font-semibold">ตารางแข่งขัน</h2>
            <p class="text-caption text-muted">เวลาท้องถิ่น <?= e($zone->getName()) ?></p>
        </div>
        <?php if ($canEdit && $data['role_code'] === 'OPERATION_ADMIN'): ?>
            <button type="button" data-dialog-open data-add-schedule-venue aria-haspopup="dialog" aria-controls="venue-create" class="<?= e($secondary) ?>">
                <i class="fa-solid fa-plus" aria-hidden="true"></i> เพิ่มสนาม
            </button>
        <?php endif; ?>
    </div>
    <p data-venue-notice role="status" class="text-menu text-success" hidden></p>

    <?php if ($data['stages'] !== []): ?>
        <form method="get" action="tournament-competitions.php" class="flex flex-wrap items-end gap-3">
            <input type="hidden" name="tournament_id" value="<?= e($tournamentId) ?>">
            <input type="hidden" name="tournament_sport_id" value="<?= e($data['selected_sport_id']) ?>">
            <input type="hidden" name="tab" value="schedule">
            <label class="grid min-w-0 gap-1 text-caption font-medium">
                ช่วงการแข่งขัน
                <select name="stage" class="<?= e($input) ?>">
                    <option value="">ทั้งหมด</option>
                    <?php foreach ($data['stages'] as $stage): ?>
                        <?php $filterStageId = (string) $stage['stage_id']; ?>
                        <option value="<?= e($filterStageId) ?>" <?= $filters['stage'] === $filterStageId ? 'selected' : '' ?>>
                            <?= e($stage['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="grid gap-1 text-caption font-medium">
                วันที่แข่งขัน
                <input type="date" name="date" value="<?= e($filters['date'] ?? '') ?>" class="<?= e($input) ?>">
            </label>
            <label class="inline-flex min-h-control items-center gap-2 text-menu">
                <input type="checkbox" name="unscheduled" value="1" <?= $filters['unscheduled'] ? 'checked' : '' ?>>
                ยังไม่จัดตาราง
            </label>
            <label class="inline-flex min-h-control items-center gap-2 text-menu">
                <input type="checkbox" name="unstaffed" value="1" <?= $filters['unstaffed'] ? 'checked' : '' ?>>
                ยังไม่มีผู้บันทึกผล
            </label>
            <button type="submit" class="<?= e($secondary) ?>">กรอง</button>
            <?php if ($hasFilters): ?>
                <a href="<?= e($workspaceUrl('schedule', $clearedFilters)) ?>" class="inline-flex min-h-control items-center text-menu text-primary hover:underline">ล้างตัวกรอง</a>
            <?php endif; ?>
        </form>
    <?php endif; ?>

    <?php if ($scheduleRows === []): ?>
        <div class="space-y-2 rounded-card border border-border bg-surface p-6">
            <p class="font-medium"><?= $hasFilters ? 'ไม่พบแมตช์ตามตัวกรอง' : 'ยังไม่มีแมตช์ให้จัดตาราง' ?></p>
            <?php if (!$hasFilters): ?>
                <a href="<?= e($workspaceUrl('pairs')) ?>" class="text-menu text-primary hover:underline">ไปที่คู่แข่งขัน</a>
            <?php elseif ($data['stages'] === []): ?>
                <a href="<?= e($workspaceUrl('schedule', $clearedFilters)) ?>" class="text-menu text-primary hover:underline">ล้างตัวกรอง</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <?php if ($showBatch): ?>
            <div data-batch-toolbar class="flex flex-wrap items-center gap-2" hidden>
                <span data-batch-count role="status" class="mr-1 text-menu text-muted">เลือก 0 แมตช์</span>
                <button type="button" data-batch-open="schedule" data-dialog-open aria-haspopup="dialog" aria-controls="match-batch"
                    class="<?= e($secondary) ?>" disabled>จัดตารางหลายแมตช์</button>
                <?php if ($data['eligible_officials'] !== []): ?>
                    <button type="button" data-batch-open="assignment" data-dialog-open aria-haspopup="dialog" aria-controls="match-batch"
                        class="<?= e($secondary) ?>" disabled>มอบหมายหลายแมตช์</button>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <div class="overflow-x-auto rounded-card border border-border bg-surface" tabindex="0" aria-label="รายการตารางแข่งขัน">
            <table class="w-full min-w-4xl text-left text-menu">
                <thead class="bg-background text-muted">
                    <tr>
                        <?php if ($showBatch): ?>
                            <th class="px-3 py-3" scope="col">
                                <input type="checkbox" data-batch-all aria-label="เลือกแมตช์ที่จัดการได้ทั้งหมดในตาราง" hidden>
                            </th>
                        <?php endif; ?>
                        <?php foreach (['ช่วง / รอบย่อย', 'คู่แข่งขัน', 'วันที่', 'เวลา', 'สนาม', 'ผู้บันทึกผล', 'ความพร้อม', 'จัดการ'] as $column): ?>
                            <th class="px-3 py-3 font-medium" scope="col"><?= e($column) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($scheduleRows as [$stage, $item, $preparation, $start]): ?>
                        <?php
                        $match = $item['match'];
                        $mid = (string) $match['match_id'];
                        $end = $localDate($match['ends_at']);
                        $startUtc = $start === '' ? null : CompetitionSchedule::utc($match['starts_at']);
                        $endUtc = $end === '' ? null : CompetitionSchedule::utc($match['ends_at']);
                        $durationMicros = $startUtc && $endUtc ? CompetitionSchedule::elapsedMicros($startUtc, $endUtc) : null;
                        $durationLabel = $durationMicros > 0
                            ? ($durationMicros % 60000000 === 0 ? '' : 'ประมาณ ')
                                . rtrim(rtrim(number_format($durationMicros / 60000000, 2, '.', ''), '0'), '.') . ' นาที'
                            : '';
                        $startDay = substr($start, 0, 10);
                        $endDay = substr($end, 0, 10);
                        $date = $start === '' ? '—' : $startDay . ($endDay !== '' && $endDay !== $startDay ? ' – ' . $endDay : '');
                        $time = $start === '' || $end === '' ? '—' : substr($start, 11) . ' – ' . substr($end, 11);
                        $teams = $item['teams'] ?? [];
                        $hasPendingSlots = isset($dependencies[$mid]) && count($teams) < 2;
                        $canManageMatch = $canEdit && !$match['has_results'] && $match['purpose'] === 'COMPETITION'
                            && in_array($match['status'], ['DRAFT', 'SCHEDULED'], true);
                        $canPrepare = $match['status'] !== 'CANCELLED' && $match['purpose'] === 'COMPETITION';
                        $ready = $preparation['scheduled'] && $preparation['venue'] && $preparation['recorders'] !== [];
                        $teamLabel = $teams === [] ? 'รอผู้เข้าแข่งขัน' : implode($stage['format'] === 'HEATS' ? ' · ' : ' VS ', $teams);
                        $matchLabel = $stage['name'] . ' · ' . $match['match_code'] . ' · ' . $teamLabel;
                        ?>
                        <tr id="competition-schedule-match-<?= e($mid) ?>" class="scroll-mt-24 border-t border-border align-top"
                            data-competition-match="<?= e($match['status']) ?>">
                            <?php if ($showBatch): ?>
                                <td class="px-3 py-3">
                                    <?php if ($canManageMatch): ?>
                                        <input type="checkbox" data-batch-match data-version="<?= e($match['updated_at']) ?>"
                                            data-match-label="<?= e($matchLabel) ?>"
                                            data-schedulable="<?= $match['status'] === 'DRAFT' && $start === '' && $end === '' ? '1' : '0' ?>"
                                            value="<?= e($mid) ?>" aria-label="<?= e('เลือก ' . $matchLabel) ?>" hidden>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                            <th class="px-3 py-3 font-medium" scope="row">
                                <?= e($stage['name']) ?>
                                <span class="block text-caption font-normal text-muted">รอบ <?= e((string) $match['round_no']) ?></span>
                            </th>
                            <td class="px-3 py-3">
                                <?= e($teamLabel) ?>
                                <?php if ($hasPendingSlots): ?>
                                    <span class="block text-caption text-muted">รอทีมจากรอบก่อน</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-3 py-3 whitespace-nowrap"><?= e($date) ?></td>
                            <td class="px-3 py-3 whitespace-nowrap">
                                <?= e($time) ?>
                                <?php if ($durationLabel !== ''): ?>
                                    <span class="block text-caption text-muted"><?= e($durationLabel) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="px-3 py-3">
                                <?= e($match['venue_name'] ?? '—') ?>
                                <?php if ($match['venue_name'] !== null && !$preparation['venue']): ?>
                                    <span class="block text-caption text-warning">สนามปิดใช้งาน</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-3 py-3"><?= e($preparation['recorders'] === [] ? '—' : implode(', ', $preparation['recorders'])) ?></td>
                            <td class="space-y-1 px-3 py-3 text-caption">
                                <p class="text-muted"><?= e($matchStatuses[$match['status']] ?? $match['status']) ?></p>
                                <?php if ($canPrepare): ?>
                                    <?php if ($ready): ?>
                                        <p class="font-medium text-success">ตารางและเจ้าหน้าที่ครบ</p>
                                    <?php else: ?>
                                        <ul class="text-warning">
                                            <?php if (!$preparation['scheduled']): ?><li>รอจัดตาราง</li><?php endif; ?>
                                            <?php if (!$preparation['venue']): ?><li>รอสนาม</li><?php endif; ?>
                                            <?php if ($preparation['recorders'] === []): ?><li>รอผู้บันทึกผล</li><?php endif; ?>
                                        </ul>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td class="px-3 py-3">
                                <?php if ($canManageMatch): ?>
                                    <button type="button" data-dialog-open aria-haspopup="dialog" aria-controls="match-operations"
                                        class="<?= e($secondary) ?>"
                                        data-match-operations="<?= e(json_encode([
                                            'id' => $mid, 'title' => $stage['name'] . ' · รอบ ' . $match['round_no'],
                                            'version' => $match['updated_at'], 'venue' => (string) $match['venue_id'],
                                            'start' => $start, 'end' => $end,
                                            'startUtc' => $startUtc?->format('Y-m-d\TH:i:s.v\Z'),
                                            'durationMicros' => $durationMicros,
                                            'staff' => $officialsByMatch[$mid] ?? [],
                                            'pending' => $hasPendingSlots,
                                        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) ?>">
                                        <?= $preparation['scheduled'] ? 'เลื่อนเวลา / เจ้าหน้าที่' : 'จัดตารางและเจ้าหน้าที่' ?>
                                    </button>
                                <?php else: ?>
                                    <span class="text-caption text-muted"><?= $match['has_results'] ? 'มีประวัติผลแล้ว' : 'ดูอย่างเดียว' ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
