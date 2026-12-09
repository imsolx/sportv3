<?php

declare(strict_types=1);

use App\Presenters\TournamentStatusPresenter;
use App\Services\TournamentCompetitionService;

/** @var array $data */
/** @var string $formUrl */
/** @var \Closure $workspaceUrl */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

$canEdit = $data['can_edit'];
$canCreate = $canEdit
    && count(array_unique(array_column($data['entries'], 'team_id'))) >= 2
    && $data['rule'] !== null;

$csrf = $canEdit ? csrf_token() : '';

$formats = TournamentCompetitionService::FORMATS;

$primary = 'inline-flex min-h-control items-center justify-center gap-2 rounded-control bg-primary px-4 py-2 text-menu font-medium text-white hover:bg-primary-hover';

$secondary = 'inline-flex min-h-control items-center justify-center rounded-control border border-border px-3 py-2 text-menu hover:bg-nav-hover';

$input = 'min-h-control w-full rounded-control border border-border bg-surface px-3 py-2 text-menu focus-visible:outline-2 focus-visible:outline-primary';

$groups = [];

foreach ($data['sports'] as $sport) {

    $groups[readable_text($sport['sport_name_th'])][] = $sport;
}

// จัดกลุ่มแมตช์ตาม Stage และ Round

// จัดกลุ่มข้อมูลสำหรับแสดงผล

$getEntryName = static function (
    array $entry
): string {

    $name = (string) ($entry['team_name'] ?? '');

    $code = $entry['entry_code'] ?? 'A';
    if ((int) ($entry['team_entry_count'] ?? 0) > 1 || $code !== 'A') {
        $name .= ' (ข้อมูลเดิม ' . $code . ')';
    }

    return $name;
};

$stageGroups = [];

foreach ($data['groups'] as $row) {

    $stageId = (string) $row['stage_id'];
    $groupId = (string) $row['group_id'];

    if (!isset($stageGroups[$stageId][$groupId])) {

        $stageGroups[$stageId][$groupId] = [
            'name' => $row['group_name'],
            'teams' => [],
        ];
    }

    if ($row['entry_id'] !== null) {

        $stageGroups[$stageId][$groupId]['teams'][] =
            $getEntryName($row);
    }
}

$stageMatches = [];
$stageTeamNames = [];

foreach ($data['matches'] as $row) {

    $stageId = (string) $row['stage_id'];
    $matchId = (string) $row['match_id'];

    $stageMatches[$stageId][$matchId]['match'] = $row;

    if ($row['slot_no'] !== null) {

        $name = $getEntryName($row);
        $stageMatches[$stageId][$matchId]['teams'][(int) $row['slot_no']] = $row['lane_label'] === null
            ? $name : 'ช่อง ' . $row['lane_label'] . ' · ' . $name;
        $stageMatches[$stageId][$matchId]['colors'][(int) $row['slot_no']] = $row['color_hex'];
        $stageMatches[$stageId][$matchId]['scores'][(int) $row['slot_no']] = [
            'value' => $row['bracket_score'] ?? null,
            'outcome' => $row['bracket_outcome'] ?? null,
        ];
        if ($row['lane_label'] !== null) {
            $stageMatches[$stageId][$matchId]['has_lanes'] = true;
        }
        $stageTeamNames[$stageId][$row['entry_id']] = $name;
    }
}
$bracketByes = [];
foreach ($data['bracket_metadata'] ?? [] as $metadata) {
    $plan = json_decode($metadata['after_json'] ?? '', true);
    foreach ($plan['byes'] ?? [] as $bye) {
        $name = $stageTeamNames[$metadata['stage_id']][$bye['entry'] ?? ''] ?? null;
        if ($name !== null) {
            $bracketByes[$metadata['stage_id']][] = $name;
        }
    }
}

$dependencies = [];
$linkedMatches = [];
foreach ($data['dependencies'] ?? [] as $dependency) {
    $dependencies[$dependency['target_match_id']][(int) $dependency['target_slot']] = $dependency;
    $linkedMatches[$dependency['source_match_id']] = true;
    $linkedMatches[$dependency['target_match_id']] = true;
}
$stageEntries = [];
foreach ($data['stage_entries'] as $entry) {
    $stageEntries[$entry['stage_id']][] = (string) $entry['entry_id'];
}
$officialsByMatch = [];
foreach ($data['officials'] ?? [] as $official) {
    $officialsByMatch[$official['match_id']][] = $official;
}
$zone = new DateTimeZone($data['tournament']['timezone_name'] ?? 'Asia/Bangkok');
$localDate = static fn (?string $date): string => $date === null ? '' :
    (new DateTimeImmutable($date, new DateTimeZone('UTC')))->setTimezone($zone)->format('Y-m-d\TH:i');
$tab = $data['workspace_tab'];
$progress = $data['progress'];
$tournamentId = (string) $data['tournament']['tournament_id'];
$tournamentStatus = TournamentStatusPresenter::forStatus($data['tournament_status']);
$confirmedTeamCount = count(array_unique(array_column($data['entries'], 'team_id')));
$stageFormats = array_values(array_unique(array_map(
    static fn (array $stage): string => $formats[$stage['format']] ?? $stage['format'],
    $data['stages']
)));
$tabs = [
    'pairs' => ['คู่แข่งขัน', 'fa-list'],
    'schedule' => ['ตารางแข่งขัน', 'fa-calendar-days'],
    'standings' => ['ตารางอันดับ', 'fa-ranking-star'],
    'readiness' => ['ความพร้อม', 'fa-list-check'],
];

// URL ตารางอันดับจากบริบทกีฬาที่ผ่านการตรวจสอบแล้ว
$standingsUrl = 'tournament-standings.php?'
    . http_build_query([
        'tournament_id' => $tournamentId,
        'tournament_sport_id' => $data['selected_sport_id'],
    ], '', '&', PHP_QUERY_RFC3986);

$metrics = [
    'stages' => ['ช่วงการแข่งขัน', 'fa-layer-group'],
    'matches' => ['แมตช์', 'fa-futbol'],
    'scheduled' => ['จัดตารางแล้ว', 'fa-calendar-check'],
    'venues' => ['มีสนาม', 'fa-location-dot'],
    'staffed' => ['มีเจ้าหน้าที่', 'fa-user-check'],
    'incomplete' => ['รอเตรียม', 'fa-clock'],
];
$sportStatuses = [
    'PREPARING' => 'กำลังเตรียมการแข่งขัน',
    'SCHEDULED' => 'จัดตารางแล้ว',
    'ONGOING' => 'กำลังแข่งขัน',
    'COMPLETED' => 'เสร็จสิ้น',
    'CANCELLED' => 'ยกเลิก',
];
$matchStatuses = [
    'DRAFT' => 'ร่าง',
    'SCHEDULED' => 'จัดตารางแล้ว',
    'LIVE' => 'กำลังแข่งขัน',
    'FINISHED' => 'เสร็จสิ้น',
    'POSTPONED' => 'เลื่อนแข่งขัน',
    'CANCELLED' => 'ยกเลิก',
];
$clearedFilters = ['stage' => null, 'date' => null, 'unscheduled' => null, 'unstaffed' => null];
$teamsUrl = 'tournament-teams.php?' . http_build_query([
    'tournament_id' => $tournamentId,
    'tournament_sport_id' => $data['selected_sport_id'],
    'view' => 'entries',
]);
$assignmentsUrl = 'tournament-assignments.php?' . http_build_query([
    'tournament_id' => $tournamentId,
    'tournament_sport_id' => $data['selected_sport_id'],
]);
$statusAction = match ($data['lifecycle_target']) {
    'PUBLISHED' => 'ตรวจความพร้อมก่อนเผยแพร่',
    'ONGOING' => 'ตรวจความพร้อมก่อนเริ่มแข่ง',
    default => null,
};
?>

<section class="min-w-0 space-y-5">

    <header class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0 space-y-1">
            <h1 class="text-page-title font-semibold">จัดการการแข่งขัน</h1>
            <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-menu text-muted">
                <span class="wrap-break-word"><?= e($data['tournament']['name']) ?></span>
                <span class="rounded-full px-2 py-0.5 text-caption font-medium <?= e($tournamentStatus['class']) ?>">
                    <?= e($tournamentStatus['label']) ?>
                </span>
            </div>
        </div>
        <?php if ($canCreate || ($data['can_manage_lifecycle'] && $statusAction !== null && $tab !== 'readiness')): ?>
            <div class="flex flex-wrap gap-2">
                <?php if ($data['can_manage_lifecycle'] && $statusAction !== null && $tab !== 'readiness'): ?>
                    <a href="<?= e($workspaceUrl('readiness')) ?>" class="<?= e($canCreate ? $secondary : $primary) ?>"><?= e($statusAction) ?></a>
                <?php endif; ?>
                <?php if ($canCreate): ?>
                    <button type="button" data-dialog-open aria-haspopup="dialog" aria-controls="stage-create" class="<?= e($primary) ?>">
                        <i class="fa-solid fa-plus" aria-hidden="true"></i> สร้างการแข่งขัน
                    </button>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </header>

    <?php if ($data['notice'] !== '' && ($data['notice_stage_id'] === null || empty($stageMatches[$data['notice_stage_id']]))): ?>

        <p role="status"
            class="rounded-control bg-success-soft p-3 text-menu text-success">

            <?= e($data['notice']) ?>

        </p>

    <?php endif; ?>

    <?php if ($data['error'] !== ''): ?>

        <p role="alert"
            class="rounded-control bg-warning-soft p-3 text-menu text-warning">

            <?= e($data['error']) ?>

        </p>

    <?php endif; ?>

    <section class="flex flex-wrap items-end gap-x-6 gap-y-3 rounded-card border border-border bg-surface p-4" aria-label="รายการกีฬาที่เลือก">
        <form method="get" action="tournament-competitions.php" class="flex min-w-0 flex-wrap items-end gap-2">
            <input type="hidden" name="tournament_id" value="<?= e($tournamentId) ?>">
            <?php if ($tab !== 'pairs'): ?>
                <input type="hidden" name="tab" value="<?= e($tab) ?>">
            <?php endif; ?>
            <label class="grid min-w-0 flex-1 gap-1 text-menu font-medium">
                รายการกีฬา
                <select name="tournament_sport_id" class="<?= e($input) ?>" required <?= $groups === [] ? 'disabled' : '' ?>>
                    <?php if ($groups === []): ?>
                        <option value="">ยังไม่มีรายการกีฬา</option>
                    <?php endif; ?>
                    <?php foreach ($groups as $group => $events): ?>
                        <optgroup label="<?= e((string) $group) ?>">
                            <?php foreach ($events as $event): ?>
                                <?php $id = (string) $event['tournament_sport_id']; ?>
                                <option value="<?= e($id) ?>" <?= $data['selected_sport_id'] === $id ? 'selected' : '' ?>>
                                    <?= e($event['display_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
            </label>
            <?php if ($groups !== []): ?>
                <button type="submit" class="<?= e($secondary) ?>">แสดงข้อมูล</button>
            <?php endif; ?>
        </form>

        <?php if ($data['sport'] !== null): ?>
            <div class="min-w-0 self-end space-y-1 py-1 text-menu">
                <p class="wrap-break-word font-medium"><?= e($data['sport']['display_name']) ?></p>
                <p class="text-caption text-muted">
                    <?= e($sportStatuses[$data['sport']['competition_status']] ?? $data['sport']['competition_status']) ?>
                    <?php if ($stageFormats !== []): ?> · <?= e(implode(' / ', $stageFormats)) ?><?php endif; ?>
                </p>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($data['sport'] !== null): ?>
        <dl class="grid grid-cols-2 gap-x-4 gap-y-3 rounded-card border border-border bg-surface p-4 sm:grid-cols-3 xl:grid-cols-6"
            aria-label="ความคืบหน้าของรายการกีฬาที่เลือก">
            <?php foreach ($metrics as $key => [$label, $icon]): ?>
                <div class="min-w-0">
                    <dt class="flex items-center gap-1.5 text-caption text-muted">
                        <i class="fa-solid <?= e($icon) ?>" aria-hidden="true"></i> <?= e($label) ?>
                    </dt>
                    <dd class="mt-1 text-section-title font-semibold tabular-nums <?= $key === 'incomplete' && $progress[$key] > 0 ? 'text-warning' : '' ?>">
                        <?= $progress[$key] ?>
                    </dd>
                </div>
            <?php endforeach; ?>
        </dl>
    <?php endif; ?>

<nav class="flex flex-wrap gap-x-4 border-b border-border"
     aria-label="มุมมองการจัดการแข่งขัน">

    <?php foreach ($tabs as $key => [$label, $icon]): ?>

        <?php

        // Standings ใช้ Read-only Endpoint แยก
        // แท็บอื่นรักษา Workspace URL เดิม

        $tabUrl = $key === 'standings'

            ? $standingsUrl

            : $workspaceUrl($key);

        ?>

        <a href="<?= e($tabUrl) ?>"

           <?= $tab === $key
               ? 'aria-current="page"'
               : '' ?>

           class="inline-flex min-h-control
                  items-center gap-1.5 border-b-2
                  px-2 text-menu font-medium
                  focus-visible:outline-2
                  focus-visible:outline-primary

                  <?= $tab === $key
                      ? 'border-primary text-primary'
                      : 'border-transparent text-muted hover:text-primary' ?>">

            <i class="fa-solid <?= e($icon) ?>"
               aria-hidden="true"></i>

            <?= e($label) ?>

        </a>

    <?php endforeach; ?>

</nav>


    <?php if ($tab === 'schedule'): ?>
        <?php require BASE_PATH . '/app/Views/tournaments/competition-schedule.php'; ?>
    <?php elseif ($tab === 'readiness'): ?>
        <?php require BASE_PATH . '/app/Views/tournaments/competition-preparation.php'; ?>
    <?php else: ?>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-section-title font-semibold">ช่วงการแข่งขัน</h2>
            <?php if ($data['sport'] !== null): ?>
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-menu">
                    <span class="text-muted">
                        <?php if ($data['rule'] !== null): ?>
                            กติกาเวอร์ชัน <?= e((string) $data['rule']['version_no']) ?> · <?= e($data['rule']['scoring_mode']) ?>
                        <?php else: ?>
                            ยังไม่ได้กำหนดกติกา
                        <?php endif; ?>
                    </span>
                    <a href="<?= e($teamsUrl) ?>" class="text-primary hover:underline">ดูทีมที่เข้าร่วม</a>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($data['stages'] === []): ?>
            <div class="space-y-2 rounded-card border border-border bg-surface p-6">
                <p class="font-medium">ยังไม่มีช่วงการแข่งขัน</p>
                <p class="text-menu text-muted">
                    <?php if ($data['sport'] === null): ?>
                        ยังไม่มีรายการกีฬาที่คุณจัดการได้
                    <?php elseif (!$canEdit): ?>
                        รายการกีฬานี้ยังไม่เปิดให้จัดเตรียม
                    <?php elseif ($confirmedTeamCount < 2): ?>
                        ยืนยันทีมที่เข้าร่วมอย่างน้อย 2 ทีมก่อนสร้างการแข่งขัน
                    <?php elseif ($data['rule'] === null): ?>
                        กำหนดกติกาของรายการกีฬาก่อนสร้างการแข่งขัน
                    <?php else: ?>
                        กดสร้างการแข่งขันเพื่อเลือกทีมและจัดคู่
                    <?php endif; ?>
                </p>
            </div>
        <?php endif; ?>

    <?php foreach ($data['stages'] as $stage): ?>

        <?php

        $stageId = (string) $stage['stage_id'];
        $matches = $stageMatches[$stageId] ?? [];
        $drawGroups = $stageGroups[$stageId] ?? [];

        $maxGroups = min(
            16,
            intdiv((int) $stage['entry_count'], 2)
        );

        ?>

        <div class="relative">
        <details <?= $data['notice_stage_id'] === null || $data['notice_stage_id'] === $stageId ? 'open' : '' ?> id="competition-stage-<?= e($stageId) ?>"
            class="overflow-hidden rounded-card border border-border">

            <summary class="flex list-none cursor-pointer items-center gap-3 bg-background py-3 pl-4 <?= $canEdit ? 'pr-24' : 'pr-5' ?>">

                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-control bg-primary-soft font-semibold text-primary">

                    <?= e((string) $stage['sort_order']) ?>

                </span>

                <div class="min-w-0 flex-1">

                    <p class="wrap-break-word font-semibold">
                        <?= e($stage['name']) ?>
                    </p>

                    <p class="text-caption text-muted">

                        <?= e($formats[$stage['format']] ?? $stage['format']) ?>

                        · <?= (int) $stage['entry_count'] ?> ทีม

                        · <?= (int) $stage['match_count'] ?> แมตช์

                    </p>

                </div>

                <i class="fa-solid fa-chevron-down absolute right-5 top-6 text-muted" aria-hidden="true"></i>
            </summary>

            <!-- ==================================
         Group Stage Setup
    =================================== -->

            <?php if (
                $canEdit
                && $stage['format'] === 'ROUND_ROBIN'
                && $matches === []
                && $drawGroups === []
                && $maxGroups >= 2
            ): ?>

                <div class="space-y-3 border-t border-border p-4">

                    <div>
                        <h3 class="text-menu font-semibold">
                            แบ่งกลุ่มการแข่งขัน
                        </h3>

                        <p class="mt-1 text-caption text-muted">
                            เลือกจำนวนกลุ่มที่ต้องการ
                            หรือสร้างคู่แข่งขันโดยไม่แบ่งกลุ่ม
                        </p>
                    </div>

                    <form method="post"
                        action="<?= e($formUrl) ?>"
                        class="flex flex-wrap items-end gap-3"
                        data-confirm-title="จับฉลากแบ่งกลุ่ม"
                        data-confirm-message="ยืนยันการสุ่มทีมเข้าสู่กลุ่มการแข่งขันหรือไม่"
                        data-confirm-detail="ระบบจะกระจายจำนวนทีมให้ใกล้เคียงกัน"
                        data-confirm-label="จับฉลาก"
                        data-confirm-tone="primary">

                        <input type="hidden"
                            name="csrf_token"
                            value="<?= e($csrf) ?>">

                        <input type="hidden"
                            name="action"
                            value="draw_groups">

                        <input type="hidden"
                            name="stage_id"
                            value="<?= e($stageId) ?>">

                        <label class="grid w-full gap-2 text-menu sm:w-48">

                            จำนวนกลุ่ม

                            <select name="group_count"
                                required
                                class="<?= e($input) ?>">

                                <?php for ($i = 2; $i <= $maxGroups; $i++): ?>

                                    <option value="<?= $i ?>">
                                        <?= $i ?> กลุ่ม
                                    </option>

                                <?php endfor; ?>

                            </select>

                        </label>

                        <button type="submit"
                            class="<?= e($secondary) ?> gap-2">

                            <i class="fa-solid fa-shuffle"
                                aria-hidden="true"></i>

                            จับฉลากแบ่งกลุ่ม

                        </button>

                    </form>

                </div>

            <?php endif; ?>


            <!-- ==================================
         Group Draw Results
    =================================== -->

            <?php if ($drawGroups !== []): ?>

                <?php

                $expectedMatches = 0;

                foreach ($drawGroups as $group) {

                    $n = count($group['teams']);

                    $expectedMatches += intdiv(
                        $n * ($n - 1),
                        2
                    );
                }

                ?>

                <section class="space-y-3 border-t border-border p-4">

                    <div class="flex flex-wrap items-center justify-between gap-2">

                        <h3 class="text-menu font-semibold">
                            ผลการแบ่งกลุ่ม
                        </h3>

                        <p class="text-caption text-muted">

                            <?= count($drawGroups) ?> กลุ่ม
                            · <?= $expectedMatches ?> แมตช์ตามแผน

                        </p>

                    </div>

                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">

                        <?php foreach ($drawGroups as $group): ?>

                            <div class="overflow-hidden rounded-card border border-border">

                                <header class="flex items-center justify-between gap-2 bg-background px-3 py-3">

                                    <h4 class="text-menu font-semibold">

                                        <?= e($group['name']) ?>

                                    </h4>

                                    <span class="text-caption text-muted">

                                        <?= count($group['teams']) ?> ทีม

                                    </span>

                                </header>

                                <div>

                                    <?php foreach ($group['teams'] as $team): ?>

                                        <div class="flex items-center gap-3 border-t border-border px-3 py-2.5">

                                            <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-control bg-primary-soft text-primary">

                                                <i class="fa-solid fa-shield-halved"
                                                    aria-hidden="true"></i>

                                            </div>

                                            <p class="min-w-0 wrap-break-word text-menu">

                                                <?= e($team) ?>

                                            </p>

                                        </div>

                                    <?php endforeach; ?>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>

                </section>

            <?php endif; ?>


            <?php if (
                $canEdit
                && $stage['format'] === 'ROUND_ROBIN'
                && $matches === []
                && $data['rule'] !== null
            ): ?>

                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-border p-4">

                    <p class="text-menu text-muted">

                        <?= $drawGroups !== []
                            ? 'สร้างคู่แข่งขันแบบพบกันหมดภายในแต่ละกลุ่ม'
                            : 'สร้างคู่แข่งขันแบบพบกันหมดทั้งรอบ' ?>

                    </p>

                    <form method="post"
                        action="<?= e($formUrl) ?>"
                        data-confirm-title="สร้างคู่แข่งขัน"
                        data-confirm-message="ยืนยันการสร้างคู่แข่งขันของรอบนี้หรือไม่"
                        data-confirm-label="สร้างคู่"
                        data-confirm-tone="primary">

                        <input type="hidden" name="csrf_token"
                            value="<?= e($csrf) ?>">

                        <input type="hidden" name="action"
                            value="generate_round_robin">

                        <input type="hidden" name="stage_id"
                            value="<?= e($stageId) ?>">

                        <button type="submit"
                            class="<?= e($primary) ?>">
                            สร้างคู่แข่งขัน
                        </button>

                    </form>

                </div>

            <?php endif; ?>

            <?php if ($matches !== []): ?>

                <?php $showSideActions = $canEdit && $stage['format'] === 'ROUND_ROBIN'; ?>
                <?php if ($stage['format'] === 'KNOCKOUT') {
                    require BASE_PATH . '/app/Views/tournaments/competition-bracket.php';
                } ?>

                <div class="overflow-x-auto"
                    tabindex="0"
                    aria-label="คู่แข่งขัน">

                    <table class="w-full min-w-lg text-left text-menu">

                        <thead class="bg-background text-muted">

                            <tr>
                                <?php if ($drawGroups !== []): ?>
                                    <th scope="col" class="p-3">กลุ่ม</th>
                                <?php endif; ?>
                                <th scope="col" class="p-3">
                                    รอบย่อย
                                </th>
                                <th scope="col" class="p-3">
                                    ผู้เข้าแข่งขัน
                                </th>
                                <th scope="col" class="p-3">
                                    สถานะ
                                </th>
                                <?php if ($showSideActions): ?>
                                    <th scope="col" class="p-3">จัดการคู่แข่งขัน</th>
                                <?php endif; ?>
                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($matches as $mid => $item): ?>
                                <?php
                                $match = $item['match'];
                                $swapBlock = match (true) {
                                    (bool) $match['has_results'] => 'มีประวัติผลการแข่งขัน',
                                    isset($linkedMatches[$mid]) => 'มีแมตช์เชื่อมโยง',
                                    $match['purpose'] !== 'COMPETITION' || !in_array($match['status'], ['DRAFT', 'SCHEDULED'], true)
                                        => 'สถานะแมตช์ไม่เปิดให้แก้ไข',
                                    array_keys($item['teams'] ?? []) !== [1, 2] || !empty($item['has_lanes'])
                                        => 'ต้องมีทีมครบทั้งสองฝั่งและไม่มีช่องแข่งขัน',
                                    default => '',
                                };
                                ?>
                                <tr id="competition-pair-match-<?= e((string) $mid) ?>" class="scroll-mt-24 border-t border-border"
                                    data-competition-match="<?= e($match['status']) ?>">

                                    <?php if ($drawGroups !== []): ?>

                                        <td class="p-3">

                                            <?= e(
                                                $drawGroups[(string) $item['match']['group_id']]['name'] ?? '-'
                                            ) ?>

                                        </td>

                                    <?php endif; ?>

                                    <td class="p-3">

                                        <?= e((string) $item['match']['round_no']) ?>

                                    </td>

                                    <td class="p-3 font-medium">

                                        <?= e(implode($stage['format'] === 'HEATS' ? ' · ' : ' VS ', $item['teams'] ?? [])) ?>
                                        <?php if (isset($dependencies[$mid])): ?>
                                            <span class="block text-caption text-muted">ดูตำแหน่งจากสายการแข่งขัน</span>
                                        <?php endif; ?>

                                    </td>

                                    <td class="p-3 text-caption text-muted">
                                        <?= e($matchStatuses[$match['status']] ?? $match['status']) ?>
                                    </td>

                                    <?php if ($showSideActions): ?>
                                        <td class="p-3">
                                            <?php if ($swapBlock === ''): ?>
                                                <form method="post" action="<?= e($formUrl) ?>"
                                                    data-confirm-title="สลับลำดับทีม"
                                                    data-confirm-message="<?= e(implode(' VS ', array_reverse($item['teams']))) ?>"
                                                    data-confirm-detail="วันเวลา สนาม และเจ้าหน้าที่ของคู่เดิมจะใช้ต่อ"
                                                    data-confirm-label="สลับลำดับทีม" data-confirm-tone="primary">
                                                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                                    <input type="hidden" name="action" value="swap_match_sides">
                                                    <input type="hidden" name="match_id" value="<?= e((string) $mid) ?>">
                                                    <input type="hidden" name="expected_version" value="<?= e($match['updated_at']) ?>">
                                                    <button type="submit" class="<?= e($secondary) ?>">สลับลำดับทีม</button>
                                                </form>
                                            <?php else: ?>
                                                <button type="button" disabled class="<?= e($secondary) ?> opacity-50">สลับลำดับทีม</button>
                                                <p class="mt-1 text-caption text-muted"><?= e($swapBlock) ?></p>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php elseif ($stage['format'] !== 'ROUND_ROBIN'): ?>

                <p class="border-t border-border p-4 text-menu text-muted">

                    สร้างรอบแล้ว — รอระบบจัดสายหรือแบ่งชุดแข่งขัน

                </p>

            <?php endif; ?>

            <?php if ($matches !== []): ?>
                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border px-4 py-3">
                    <?php if ($data['notice_stage_id'] === $stageId): ?>
                        <p role="status" class="text-menu text-success"><?= e($data['notice']) ?></p>
                    <?php endif; ?>
                    <a href="<?= e($workspaceUrl('schedule', array_replace($clearedFilters, ['stage' => $stageId]))) ?>"
                        class="<?= e($data['notice_stage_id'] === $stageId ? $primary : $secondary) ?>">
                        <i class="fa-solid fa-calendar-days" aria-hidden="true"></i> ไปจัดตาราง
                    </a>
                </div>
            <?php endif; ?>
        </details>
        <?php if ($canEdit): ?>
            <button type="button" data-dialog-open aria-haspopup="dialog"
                aria-controls="stage-manage-<?= e($stageId) ?>"
                aria-label="<?= e('จัดการรอบ ' . $stage['name']) ?>"
                class="absolute right-10 top-3 inline-flex h-10 w-10 items-center justify-center rounded-control hover:bg-nav-hover">
                <i class="fa-solid fa-ellipsis" aria-hidden="true"></i>
            </button>
        <?php endif; ?>
        </div>

    <?php endforeach; ?>
    <?php endif; ?>

</section>

<?php

/// Competition Setup Wizard

if ($canCreate) {

    $dialog = [
        'id' => 'stage-create',
        'title' => 'สร้างการแข่งขัน',
        'description' => $data['sport']['display_name'],
        'size' => 'workspace',
        'show_close' => false,
        'backdrop_close' => false,

        'render' => static function () use (
            $data,
            $formUrl,
            $csrf,
            $input,
            $primary,
            $secondary,
            $getEntryName
        ): void {

            require BASE_PATH
                . '/app/Views/tournaments/competition-wizard.php';
        },
    ];

    require BASE_PATH
        . '/app/Views/components/dialog.php';
}
if ($canEdit):

    foreach ($tab === 'pairs' ? $data['stages'] : [] as $stage) {
        $stageId = (string) $stage['stage_id'];
        $stageName = $stage['name'];
        $stageRevision = (string) $stage['revision'];
        $blockReasons = array_keys(array_filter([
            'มีประวัติผลการแข่งขัน' => $stage['has_stage_results'],
            'มีตารางหรือแมตช์ที่ไม่ใช่ฉบับร่าง' => $stage['has_locked_matches'],
            'มีการมอบหมายเจ้าหน้าที่' => $stage['has_stage_officials'],
            'มีแมตช์เชื่อมโยงกับรอบอื่น' => $stage['has_external_dependencies'],
        ]));
        $safeDraft = $blockReasons === [];
        $stageSchedule = $workspaceUrl('schedule', array_replace($clearedFilters, ['stage' => $stageId]));
        $stageFields = static function (string $action) use ($stageId, $stageName, $stageRevision, $csrf): void {
            ?>
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="<?= e($action) ?>">
            <input type="hidden" name="stage_id" value="<?= e($stageId) ?>">
            <input type="hidden" name="expected_name" value="<?= e(hash('sha256', $stageName)) ?>">
            <input type="hidden" name="expected_revision" value="<?= e($stageRevision) ?>">
            <?php
        };
        $dialog = [
            'id' => 'stage-manage-' . $stageId,
            'title' => 'จัดการรอบการแข่งขัน',
            'description' => $stageName,
            'size' => 'sm',
            'render' => static function () use (
                $stage, $stageId, $stageName, $stageRevision, $stageFields, $stageEntries, $stageSchedule, $formUrl,
                $canCreate, $safeDraft, $blockReasons, $stageGroups
            ): void {
                ?>
                <div class="space-y-2">
                    <button type="button" data-dialog-open aria-haspopup="dialog"
                        aria-controls="stage-rename-<?= e($stageId) ?>"
                        class="min-h-control w-full rounded-control px-3 py-2 text-left text-menu hover:bg-nav-hover">
                        แก้ชื่อรอบการแข่งขัน
                    </button>
                    <button type="button"
                        <?php if ($safeDraft && $canCreate): ?>
                            data-dialog-open aria-haspopup="dialog" aria-controls="stage-create"
                            data-replace-stage="<?= e($stageId) ?>" data-replace-revision="<?= e($stageRevision) ?>"
                            data-stage-title="<?= e($stageName) ?>" data-stage-format="<?= e($stage['format']) ?>"
                            data-stage-entries="<?= e(json_encode($stageEntries[$stageId] ?? [], JSON_THROW_ON_ERROR)) ?>"
                            data-stage-match-count="<?= e((string) $stage['match_count']) ?>"
                            data-stage-group-count="<?= count($stageGroups[$stageId] ?? []) ?>"
                        <?php else: ?>
                            disabled aria-describedby="stage-plan-reason-<?= e($stageId) ?>"
                        <?php endif; ?>
                        class="min-h-control w-full rounded-control px-3 py-2 text-left text-menu hover:bg-nav-hover disabled:opacity-50">
                        แก้ไขทีมและการจัดคู่
                    </button>
                    <?php if (!$safeDraft || !$canCreate): ?>
                        <p id="stage-plan-reason-<?= e($stageId) ?>" class="px-3 text-caption text-muted">
                            <?= !$safeDraft ? e(implode(' · ', $blockReasons)) : 'ต้องมีกติกาและทีมที่พร้อมแข่งขันอย่างน้อย 2 ทีม' ?>
                        </p>
                    <?php endif; ?>
                    <?php if ((int) $stage['match_count'] > 0): ?>
                        <a href="<?= e($stageSchedule) ?>" class="block min-h-control rounded-control px-3 py-2 text-menu hover:bg-nav-hover">
                            จัดตารางและมอบหมายเจ้าหน้าที่
                        </a>
                    <?php endif; ?>
                    <?php if ($safeDraft): ?>
                    <form action="<?= e($formUrl) ?>" method="post"
                        data-confirm-title="ลบรอบการแข่งขัน"
                        data-confirm-message="<?= e('ลบรอบ ' . $stageName . ' หรือไม่?') ?>"
                        data-confirm-detail="ลบได้เฉพาะรอบฉบับร่างที่ไม่มีผล ตารางแข่ง เจ้าหน้าที่ หรือความสัมพันธ์กับแมตช์นอกรอบ"
                        data-confirm-label="ลบรอบ" data-confirm-tone="danger">
                        <?php $stageFields('delete_stage'); ?>
                        <button type="submit"
                            class="min-h-control w-full rounded-control px-3 py-2 text-left text-menu text-danger hover:bg-danger-soft">
                            ลบรอบการแข่งขัน
                        </button>
                    </form>
                    <?php else: ?>
                        <button type="button" disabled aria-describedby="stage-plan-reason-<?= e($stageId) ?>"
                            class="min-h-control w-full rounded-control px-3 py-2 text-left text-menu text-danger opacity-50">
                            ลบรอบการแข่งขัน
                        </button>
                    <?php endif; ?>
                </div>
                <?php
            },
        ];
        require BASE_PATH . '/app/Views/components/dialog.php';

        $dialog = [
            'id' => 'stage-rename-' . $stageId,
            'title' => 'แก้ชื่อรอบการแข่งขัน',
            'size' => 'sm',
            'show_close' => false,
            'backdrop_close' => false,
            'render' => static function () use ($stageName, $stageFields, $formUrl, $input, $secondary, $primary): void {
                ?>
                <form action="<?= e($formUrl) ?>" method="post" class="space-y-4">
                    <?php $stageFields('rename_stage'); ?>
                    <label class="grid gap-2 text-menu">
                        ชื่อรอบการแข่งขัน
                        <input name="name" value="<?= e($stageName) ?>" maxlength="160" required autofocus
                            class="<?= e($input) ?>">
                    </label>
                    <div class="flex flex-wrap justify-end gap-2">
                        <button type="button" data-dialog-close class="<?= e($secondary) ?>">ยกเลิก</button>
                        <button type="submit" class="<?= e($primary) ?>">บันทึกชื่อรอบ</button>
                    </div>
                </form>
                <?php
            },
        ];
        require BASE_PATH . '/app/Views/components/dialog.php';
    }

    if ($tab === 'schedule') {
        require BASE_PATH . '/app/Views/tournaments/competition-operations.php';
    }
endif;

if ($canEdit || ($data['lifecycle_report']['can_transition'] ?? false)):
    require BASE_PATH . '/app/Views/components/confirm-dialog.php';

?>

    <script src="assets/js/dialog.js?v=<?= (int) filemtime(
                                            BASE_PATH . '/public/assets/js/dialog.js'
                                        ) ?>" defer></script>

<?php endif; ?>

<?php if ($canEdit && $tab === 'schedule'): ?>
    <script src="assets/js/competition-operations.js?v=<?= (int) filemtime(BASE_PATH . '/public/assets/js/competition-operations.js') ?>" defer></script>
<?php endif; ?>

<?php if ($canCreate): ?>

    <script
        src="assets/js/competition-wizard.js?v=<?= (int) filemtime(
                                                    BASE_PATH . '/public/assets/js/competition-wizard.js'
                                                ) ?>"
        defer>
    </script>

<?php endif; ?>
