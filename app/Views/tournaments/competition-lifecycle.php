<?php

declare(strict_types=1);

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

$target = $data['lifecycle_target'];
$report = $data['lifecycle_report'];
if ($data['tournament_status'] === 'ONGOING'): ?>
    <section class="rounded-card border border-border bg-success-soft p-4" aria-labelledby="competition-lifecycle-heading">
        <h2 id="competition-lifecycle-heading" class="text-section-title font-semibold text-success">เริ่มการแข่งขันแล้ว</h2>
        <p class="mt-1 text-menu">เจ้าหน้าที่ที่ได้รับมอบหมายบันทึกผลได้เมื่อผ่านเงื่อนไขของแมตช์</p>
    </section>
<?php return;
endif;
if ($target === null || !$data['can_manage_lifecycle']) {
    return;
}

$publishing = $target === 'PUBLISHED';
$heading = $publishing ? 'ความพร้อมก่อนเผยแพร่' : 'ความพร้อมก่อนเริ่มการแข่งขัน';
$actionLabel = $publishing ? 'เผยแพร่ทัวร์นาเมนท์' : 'เริ่มการแข่งขัน';
$publicationDetail = 'การเผยแพร่จะล็อกการจัดเตรียมกีฬา คู่แข่งขัน ตาราง และการมอบหมาย ระบบไม่รองรับการย้อนกลับเป็นฉบับร่าง';
$startDetail = 'เจ้าหน้าที่ที่ได้รับมอบหมายจะบันทึกผลได้เมื่อผ่านเงื่อนไขของแมตช์';
$readinessUrl = $workspaceUrl('readiness');
$categories = [
    'sports' => 'กีฬาและผู้จัดการกีฬา',
    'pairs' => 'รูปแบบ คู่แข่งขัน และทีม',
    'schedule' => 'วัน เวลา สนาม และเวลาชน',
    'officials' => 'ผู้บันทึกผลประจำแมตช์',
    'reviewer' => 'ผู้มีสิทธิ์ตรวจสอบผล',
];
$codeGroups = [
    'NO_ACTIVE_SPORTS' => 'sports',
    'INVALID_SPORT_STATUS' => 'sports',
    'NO_SPORT_MANAGER' => 'sports',
    'DEPENDENCIES_NOT_SUPPORTED' => 'pairs',
    'UNEXPECTED_RESULT_HISTORY' => 'pairs',
    'NO_MATCHES' => 'pairs',
    'UNSUPPORTED_MATCH_FORMAT' => 'pairs',
    'INVALID_PARTICIPANTS' => 'pairs',
    'DUPLICATE_TEAM' => 'pairs',
    'PARTICIPANT_NOT_READY' => 'pairs',
    'MATCH_NOT_SCHEDULED' => 'schedule',
    'INVALID_MATCH_SCHEDULE' => 'schedule',
    'MATCH_OUTSIDE_TOURNAMENT_DATES' => 'schedule',
    'INVALID_VENUE' => 'schedule',
    'SCHEDULE_CONFLICT' => 'schedule',
    'NO_MATCH_OFFICIAL' => 'officials',
    'NO_RESULT_REVIEWER' => 'reviewer',
];
$grouped = [];
$sportsWithoutMatches = [];
foreach ($report['blockers'] ?? [] as $blocker) {
    $grouped[$codeGroups[$blocker['code']] ?? 'other'][] = $blocker;
    if ($blocker['code'] === 'NO_MATCHES') {
        $sportsWithoutMatches[$blocker['tournament_sport_id']] = true;
    }
}
if (isset($grouped['other'])) {
    $categories['other'] = 'เงื่อนไขเพิ่มเติม';
}
$menuKeys = array_column($data['dashboard_menus'], 'key');
$fixLink = static function (array $blocker) use ($tournamentId, $makeUrl, $clearedFilters, $menuKeys, $publishing): ?array {
    $sid = $blocker['tournament_sport_id'];
    $mid = $blocker['match_id'];
    $params = ['tournament_id' => $tournamentId, 'tournament_sport_id' => $sid];
    $pairs = $makeUrl($sid, 'pairs', $clearedFilters) . ($mid === null ? '' : '#competition-pair-match-' . $mid);
    $schedule = $makeUrl($sid, 'schedule', $clearedFilters) . ($mid === null ? '' : '#competition-schedule-match-' . $mid);
    $hasMenu = static fn (string $name): bool => in_array($name, $menuKeys, true);

    return match ($blocker['code']) {
        'NO_ACTIVE_SPORTS' => $hasMenu('sports')
            ? ['ไปจัดการกีฬา', 'tournament-sports.php?' . http_build_query($params)] : null,
        'INVALID_SPORT_STATUS' => $hasMenu('sports')
            ? ['ดูการตั้งค่ากีฬา', 'tournament-sport-settings.php?' . http_build_query($params)] : null,
        'NO_SPORT_MANAGER' => $hasMenu('staff-assignments')
            ? ['ดูการมอบหมายระดับกีฬา', 'tournament-assignments.php?' . http_build_query($params)] : null,
        'NO_RESULT_REVIEWER' => $hasMenu('staff')
            ? ['ดูทีมงานโครงการ', 'tournament-staff.php?' . http_build_query($params)] : null,
        'PARTICIPANT_NOT_READY' => $hasMenu('teams')
            ? ['ดูทีมที่เข้าร่วม', 'tournament-teams.php?' . http_build_query($params + ['view' => 'entries'])]
            : ['ดูคู่แข่งขัน', $pairs],
        'NO_MATCHES', 'DEPENDENCIES_NOT_SUPPORTED', 'UNEXPECTED_RESULT_HISTORY',
        'UNSUPPORTED_MATCH_FORMAT', 'INVALID_PARTICIPANTS', 'DUPLICATE_TEAM' => ['ดูคู่แข่งขัน', $pairs],
        'MATCH_NOT_SCHEDULED', 'INVALID_MATCH_SCHEDULE', 'MATCH_OUTSIDE_TOURNAMENT_DATES',
        'INVALID_VENUE', 'SCHEDULE_CONFLICT' => [$publishing ? 'ไปจัดตาราง' : 'ดูตารางแข่งขัน', $schedule],
        'NO_MATCH_OFFICIAL' => [$publishing ? 'ไปมอบหมายประจำแมตช์' : 'ดูเจ้าหน้าที่ประจำแมตช์', $schedule],
        default => null,
    };
};
?>

<section class="space-y-3 rounded-card border border-border bg-surface p-4" aria-labelledby="competition-lifecycle-heading"
    data-competition-lifecycle="<?= e($target) ?>">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 id="competition-lifecycle-heading" class="text-section-title font-semibold"><?= e($heading) ?></h2>
            <p class="text-caption text-muted">ตรวจจากข้อมูลของทุกกีฬาที่เปิดใช้งานในทัวร์นาเมนท์</p>
        </div>
        <?php if (!($report['ready'] ?? false)): ?>
            <a href="<?= e($readinessUrl) ?>" class="<?= e($secondary) ?>">ตรวจสอบอีกครั้ง</a>
        <?php endif; ?>
    </div>

    <?php if ($report === null): ?>
        <p class="rounded-control bg-warning-soft p-3 text-menu text-warning"><?= e($data['lifecycle_error']) ?></p>
    <?php else: ?>
        <?php $sportCount = $report['active_sport_count']; ?>
        <div class="rounded-control p-3 text-menu <?= $report['ready'] ? 'bg-success-soft text-success' : 'bg-warning-soft text-warning' ?>">
            <strong><?= $report['ready'] ? 'ข้อมูลการแข่งขันพร้อมแล้ว' : 'ข้อมูลการแข่งขันยังไม่พร้อม' ?></strong>
            <span class="ml-2">ตรวจ <?= $sportCount ?> กีฬา<?= !$report['ready'] ? ' · พบ ' . count($report['blockers']) . ' ปัญหา' : '' ?></span>
        </div>

        <div class="divide-y divide-border rounded-control border border-border">
            <?php foreach ($categories as $key => $label): ?>
                <?php
                $issues = $grouped[$key] ?? [];
                $needsSports = $key === 'pairs' && $sportCount === 0;
                $needsMatches = in_array($key, ['schedule', 'officials'], true) && ($sportCount === 0 || $sportsWithoutMatches !== []);
                ?>
                <?php if ($issues === []): ?>
                    <div class="flex flex-wrap justify-between gap-2 px-3 py-2 text-menu">
                        <span><?= e($label) ?></span>
                        <?php if ($needsSports || $needsMatches): ?>
                            <span class="text-muted"><?= $needsSports ? 'รอเพิ่มกีฬา' : 'รอสร้างคู่ให้ครบ' ?></span>
                        <?php else: ?>
                            <span class="text-success">ผ่านการตรวจ</span>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <details data-lifecycle-check="<?= e($key) ?>">
                        <summary class="cursor-pointer px-3 py-2 text-menu font-medium focus-visible:outline-2 focus-visible:outline-primary">
                            <?= e($label) ?> <span class="ml-1 text-warning"><?= count($issues) ?> ปัญหา</span>
                        </summary>
                        <ul class="max-h-72 divide-y divide-border overflow-y-auto border-t border-border bg-background">
                            <?php foreach ($issues as $blocker): ?>
                                <?php $fix = $fixLink($blocker); ?>
                                <li class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 px-4 py-2 text-menu">
                                    <span class="min-w-0 wrap-break-word"><?= e($blocker['message']) ?></span>
                                    <?php if ($fix !== null): ?>
                                        <a class="font-medium text-primary hover:underline" href="<?= e($fix[1]) ?>"><?= e($fix[0]) ?></a>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </details>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>

        <p class="text-menu text-muted">
            <?= $publishing ? e($publicationDetail) : 'การจัดเตรียมข้อมูลถูกล็อกตั้งแต่เผยแพร่แล้ว' ?>
        </p>
        <?php if ($report['can_transition']): ?>
            <form action="<?= e($readinessUrl) ?>" method="post"
                data-confirm-title="<?= e($actionLabel) ?>"
                data-confirm-message="<?= e('ยืนยัน' . $actionLabel . 'หรือไม่?') ?>"
                data-confirm-detail="<?= e($publishing ? $publicationDetail : $startDetail) ?>"
                data-confirm-label="<?= e($actionLabel) ?>" data-confirm-tone="<?= $publishing ? 'warning' : 'primary' ?>">
                <input type="hidden" name="action" value="transition_competition">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="target_status" value="<?= e($report['target_status']) ?>">
                <input type="hidden" name="status_revision" value="<?= e($report['status_revision']) ?>">
                <button type="submit" class="<?= e($primary) ?>"><?= e($actionLabel) ?></button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</section>
