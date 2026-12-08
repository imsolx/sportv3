<?php

declare(strict_types=1);

use App\Services\TournamentCompetitionService;

/** @var array $data */
/** @var string $formUrl */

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
foreach ($data['dependencies'] ?? [] as $dependency) {
    $dependencies[$dependency['target_match_id']][(int) $dependency['target_slot']] = $dependency;
}
$officialsByMatch = [];
foreach ($data['officials'] ?? [] as $official) {
    $officialsByMatch[$official['match_id']][] = $official;
}
$zone = new DateTimeZone($data['tournament']['timezone_name'] ?? 'Asia/Bangkok');
$localDate = static fn (?string $date): string => $date === null ? '' :
    (new DateTimeImmutable($date, new DateTimeZone('UTC')))->setTimezone($zone)->format('Y-m-d\TH:i');
$allMatches = [];
foreach ($stageMatches as $items) {
    $allMatches += $items;
}
$unscheduled = count(array_filter($allMatches, static fn (array $item): bool => $item['match']['status'] === 'DRAFT'));
?>

<section class="min-w-0 space-y-5">

    <header class="flex flex-wrap items-center justify-between gap-3">

        <h1 class="text-page-title font-semibold">
            จัดการการแข่งขัน
        </h1>

        <?php if ($canCreate): ?>

            <button type="button"
                data-dialog-open
                aria-haspopup="dialog"
                aria-controls="stage-create"
                class="<?= e($primary) ?>">

                <i class="fa-solid fa-plus" aria-hidden="true"></i>

                สร้างการแข่งขัน

            </button>

        <?php endif; ?>

    </header>

    <?php if ($data['notice'] !== ''): ?>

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

    <!-- เลือกรายการแข่งขัน -->

    <form method="get"
        action="tournament-competitions.php"
        class="flex flex-wrap items-end gap-3">

        <input type="hidden"
            name="tournament_id"
            value="<?= e((string) $data['tournament']['tournament_id']) ?>">

        <label class="grid w-full max-w-sm gap-2 text-menu">

            รายการแข่งขัน

            <select name="tournament_sport_id"
                required
                onchange="this.form.requestSubmit()"
                <?= $groups === [] ? 'disabled' : '' ?>
                class="<?= e($input) ?>">

                <?php if ($groups === []): ?>

                    <option value="">ยังไม่มีรายการกีฬา</option>

                <?php endif; ?>

                <?php foreach ($groups as $group => $events): ?>

                    <optgroup label="<?= e($group) ?>">

                        <?php foreach ($events as $event): ?>

                            <?php $id = (string) $event['tournament_sport_id']; ?>

                            <option value="<?= e($id) ?>"
                                <?= $data['selected_sport_id'] === $id
                                    ? 'selected' : '' ?>>

                                <?= e($event['display_name']) ?>

                            </option>

                        <?php endforeach; ?>

                    </optgroup>

                <?php endforeach; ?>

            </select>

        </label>

        <noscript>
            <button type="submit"
                class="<?= e($secondary) ?>">
                แสดงข้อมูล
            </button>
        </noscript>

    </form>

    <?php if ($data['sport'] !== null): ?>

        <!-- ข้อมูลสรุปของกีฬาที่เลือก -->

        <?php

        $matchCount = array_sum(
            array_column($data['stages'], 'match_count')
        );

        $stats = [
            'ทีมที่ยืนยันแล้ว' => count($data['entries']),
            'รอบแข่งขัน' => count($data['stages']),
            'แมตช์ทั้งหมด' => $matchCount,
        ];

        ?>

        <div class="grid grid-cols-3 gap-3">

            <?php foreach ($stats as $label => $value): ?>

                <div class="rounded-card border border-border p-4">

                    <p class="text-caption text-muted">
                        <?= e($label) ?>
                    </p>

                    <p class="mt-1 text-2xl font-semibold tabular-nums">
                        <?= (int) $value ?>
                    </p>

                </div>

            <?php endforeach; ?>

        </div>

        <div class="flex flex-wrap items-center justify-between gap-2">

            <p class="text-menu text-muted">

                <?php if ($data['rule'] !== null): ?>

                    กติกา Version
                    <?= e((string) $data['rule']['version_no']) ?>
                    · <?= e($data['rule']['scoring_mode']) ?>

                <?php else: ?>

                    <span class="text-warning">
                        ยังไม่ได้กำหนดกติกาการแข่งขัน
                    </span>

                <?php endif; ?>

            </p>

            <a href="<?= e(
                            'tournament-teams.php?' . http_build_query([
                                'tournament_id' =>
                                $data['tournament']['tournament_id'],
                                'tournament_sport_id' =>
                                $data['selected_sport_id'],
                                'view' => 'entries',
                            ])
                        ) ?>" class="text-menu text-primary">

                ดูทีมที่เข้าร่วม

            </a>

        </div>

    <?php endif; ?>

    <!-- รอบแข่งขัน -->

    <h2 class="text-section-title font-semibold">
        รอบการแข่งขัน
    </h2>

    <?php if ($data['stages'] === []): ?>

        <div class="rounded-card border border-border px-4 py-14 text-center">

            <i class="fa-solid fa-calendar-days mb-3 text-2xl text-muted"
                aria-hidden="true"></i>

            <p class="font-medium">ยังไม่มีรอบการแข่งขัน</p>

            <p class="mt-1 text-caption text-muted">

                <?= $data['sport'] === null
                    ? 'เพิ่มรายการกีฬาก่อนจัดการแข่งขัน'
                    : (
                        count($data['entries']) < 2
                        ? 'ต้องมีทีมที่ยืนยันแล้วอย่างน้อย 2 ทีม'
                        : 'สร้างรอบแข่งขันเพื่อเริ่มจัดคู่'
                    ) ?>

            </p>

        </div>

    <?php endif; ?>

    <?php if ($data['sport'] !== null): ?>
        <section class="flex flex-wrap items-start justify-between gap-4 rounded-card border border-border p-4" aria-label="ตารางและเจ้าหน้าที่">
            <div>
                <h2 class="font-semibold">ตารางและเจ้าหน้าที่</h2>
                <p class="text-menu text-muted" data-schedule-count><?= $unscheduled ?> แมตช์รอจัดตาราง · เวลา <?= e($zone->getName()) ?></p>
            </div>
            <label class="flex items-center gap-2 text-menu"><input type="checkbox" data-unscheduled-only> แสดงเฉพาะแมตช์รอจัดตาราง</label>
            <?php if ($canEdit && $data['role_code'] === 'OPERATION_ADMIN'): ?>
                <button type="button" data-dialog-open aria-haspopup="dialog" aria-controls="venue-create" class="<?= e($secondary) ?>">เพิ่มสนาม</button>
            <?php endif; ?>
        </section>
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
        <details open id="competition-stage-<?= e($stageId) ?>"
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
                                    รอบ
                                </th>
                                <th scope="col" class="p-3">
                                    ผู้เข้าแข่งขัน
                                </th>
                                <th scope="col" class="p-3">
                                    สถานะ
                                </th>
                                <th scope="col" class="p-3">ตารางและเจ้าหน้าที่</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($matches as $mid => $item): ?>
                                <?php $match = $item['match']; ?>
                                <tr class="border-t border-border" data-competition-match="<?= e($match['status']) ?>">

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
                                        <?= e([
                                            'DRAFT' => 'ร่าง',
                                            'SCHEDULED' => 'จัดตารางแล้ว',
                                            'LIVE' => 'กำลังแข่งขัน',
                                            'FINISHED' => 'เสร็จสิ้น',
                                            'POSTPONED' => 'เลื่อนแข่งขัน',
                                            'CANCELLED' => 'ยกเลิก',
                                        ][$match['status']] ?? '') ?>
                                    </td>

                                    <td class="space-y-1 p-3 text-caption text-muted">
                                        <?php $staff = $officialsByMatch[$mid] ?? []; ?>
                                        <p><?= e($match['starts_at'] === null ? 'รอจัดตาราง' : str_replace('T', ' ', $localDate($match['starts_at'])) . ' – ' . str_replace('T', ' ', $localDate($match['ends_at']))) ?></p>
                                        <?php if ($match['venue_name'] !== null): ?><p><?= e($match['venue_name']) ?></p><?php endif; ?>
                                        <?php if ($staff !== []): ?><p><?= e(implode(', ', array_column($staff, 'display_name'))) ?></p><?php endif; ?>
                                        <?php if ($canEdit && !$match['has_results'] && $match['purpose'] === 'COMPETITION' && in_array($match['status'], ['DRAFT', 'SCHEDULED'], true)): ?>
                                            <button type="button" data-dialog-open aria-haspopup="dialog" aria-controls="match-operations"
                                                class="<?= e($secondary) ?>"
                                                data-match-operations="<?= e(json_encode([
                                                    'id' => (string) $mid, 'title' => $stage['name'] . ' · รอบ ' . $match['round_no'],
                                                    'version' => $match['updated_at'], 'venue' => (string) $match['venue_id'],
                                                    'start' => $localDate($match['starts_at']), 'end' => $localDate($match['ends_at']),
                                                    'staff' => $staff, 'pending' => count($item['teams'] ?? []) < 2 && isset($dependencies[$mid]),
                                                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) ?>">จัดตารางและเจ้าหน้าที่</button>
                                        <?php endif; ?>
                                    </td>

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

    foreach ($data['stages'] as $stage) {
        $stageId = (string) $stage['stage_id'];
        $stageName = $stage['name'];
        $safeDraft = !$stage['has_protected_matches'];
        $stageFields = static function (string $action) use ($stageId, $stageName, $csrf): void {
            ?>
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="<?= e($action) ?>">
            <input type="hidden" name="stage_id" value="<?= e($stageId) ?>">
            <input type="hidden" name="expected_name" value="<?= e(hash('sha256', $stageName)) ?>">
            <?php
        };
        $dialog = [
            'id' => 'stage-manage-' . $stageId,
            'title' => 'จัดการรอบการแข่งขัน',
            'description' => $stageName,
            'size' => 'sm',
            'render' => static function () use ($stageId, $stageName, $stageFields, $formUrl, $canCreate, $safeDraft): void {
                ?>
                <div class="space-y-2">
                    <button type="button" data-dialog-open aria-haspopup="dialog"
                        aria-controls="stage-rename-<?= e($stageId) ?>"
                        class="min-h-control w-full rounded-control px-3 py-2 text-left text-menu hover:bg-nav-hover">
                        แก้ชื่อรอบการแข่งขัน
                    </button>
                    <?php if ($safeDraft && $canCreate): ?>
                        <button type="button" data-dialog-open aria-haspopup="dialog" aria-controls="stage-create"
                            data-replace-stage="<?= e($stageId) ?>" data-replace-name="<?= e(hash('sha256', $stageName)) ?>"
                            data-stage-title="<?= e($stageName) ?>"
                            class="min-h-control w-full rounded-control px-3 py-2 text-left text-menu hover:bg-nav-hover">
                            จัดรอบฉบับร่างใหม่
                        </button>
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

    require BASE_PATH . '/app/Views/tournaments/competition-operations.php';
    require BASE_PATH . '/app/Views/components/confirm-dialog.php';

?>

    <script src="assets/js/dialog.js?v=<?= (int) filemtime(
                                            BASE_PATH . '/public/assets/js/dialog.js'
                                        ) ?>" defer></script>

<?php endif; ?>

<script src="assets/js/competition-operations.js?v=<?= (int) filemtime(BASE_PATH . '/public/assets/js/competition-operations.js') ?>" defer></script>

<?php if ($canCreate): ?>

    <script
        src="assets/js/competition-wizard.js?v=<?= (int) filemtime(
                                                    BASE_PATH . '/public/assets/js/competition-wizard.js'
                                                ) ?>"
        defer>
    </script>

<?php endif; ?>
