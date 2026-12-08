<?php

declare(strict_types=1);

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

$steps = [
    ['มีแมตช์แข่งขัน', $progress['matches'] > 0, $progress['matches'] . ' แมตช์',
        'ไปที่คู่แข่งขัน', $workspaceUrl('pairs')],
    ['จัดตาราง', $progress['matches'] > 0 && $progress['scheduled'] === $progress['matches'],
        $progress['scheduled'] . ' / ' . $progress['matches'] . ' แมตช์',
        'ไปจัดตาราง', $workspaceUrl('schedule', array_replace($clearedFilters, ['unscheduled' => '1']))],
    ['เลือกสนามที่เปิดใช้งาน', $progress['matches'] > 0 && $progress['venues'] === $progress['matches'],
        $progress['venues'] . ' / ' . $progress['matches'] . ' แมตช์',
        'ไปดูสนาม', $workspaceUrl('schedule', $clearedFilters)],
    ['มอบหมายผู้บันทึกผลประจำแมตช์', $progress['matches'] > 0 && $progress['staffed'] === $progress['matches'],
        $progress['staffed'] . ' / ' . $progress['matches'] . ' แมตช์',
        'ไปมอบหมายประจำแมตช์', $workspaceUrl('schedule', array_replace($clearedFilters, ['unstaffed' => '1']))],
];
?>

<?php require BASE_PATH . '/app/Views/tournaments/competition-lifecycle.php'; ?>

<section class="space-y-4" aria-labelledby="competition-readiness-heading">
    <div>
        <h2 id="competition-readiness-heading" class="text-section-title font-semibold">ความพร้อมของรายการกีฬา</h2>
        <p class="text-caption text-muted">สรุปจากตาราง สนาม และเจ้าหน้าที่ เฉพาะแมตช์แข่งขันที่ยังไม่ถูกยกเลิก</p>
    </div>

    <?php if ($data['sport'] === null): ?>
        <p class="rounded-card border border-border bg-surface p-6 text-menu text-muted">เลือกรายการกีฬาเพื่อดูความพร้อม</p>
    <?php else: ?>
        <ul class="divide-y divide-border rounded-card border border-border bg-surface">
            <?php foreach ($steps as [$label, $complete, $count, $action, $link]): ?>
                <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                    <div class="flex min-w-0 items-center gap-3">
                        <i class="fa-solid <?= $complete ? 'fa-circle-check text-success' : 'fa-circle-exclamation text-warning' ?>" aria-hidden="true"></i>
                        <div>
                            <p class="text-menu font-medium"><?= e($label) ?></p>
                            <p class="text-caption text-muted"><?= e($count) ?> · <?= $complete ? 'ครบ' : 'ยังไม่ครบ' ?></p>
                        </div>
                    </div>
                    <?php if (!$complete): ?>
                        <a href="<?= e($link) ?>" class="<?= e($secondary) ?>"><?= e($action) ?></a>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if ($canEdit && $progress['staffed'] < $progress['matches']): ?>
            <p class="text-menu text-muted">
                เพิ่มเจ้าหน้าที่เข้ารายชื่อของกีฬาก่อน แล้วเลือกเจ้าหน้าที่ประจำแมตช์จากแท็บตารางแข่งขัน
                <a class="text-primary hover:underline" href="<?= e($assignmentsUrl) ?>">ไปที่มอบหมายงานระดับกีฬา</a>
            </p>
        <?php endif; ?>
    <?php endif; ?>
</section>
