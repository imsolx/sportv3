<?php

declare(strict_types=1);

/** @var array $data */
/** @var string $formUrl */

/** @var string $viewMode */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

$isAdmin = $data['role_code'] === 'OPERATION_ADMIN';

$showMaster = $isAdmin && $viewMode === 'master';
$showMatrix = $viewMode === 'matrix';
$showEntries = $viewMode === 'entries';

$canMaster = $showMaster
    && $data['can_manage_teams'];

$canEntry = $showEntries
    && $data['can_manage_entries'];

$canMatrix = $showMatrix
    && $data['tournament_status'] === 'DRAFT';

$csrf = ($canMaster || $canEntry || $canMatrix)
    ? csrf_token()
    : '';

$tid = (string) $data['tournament']['tournament_id'];

$sportGroups = [];

foreach ($data['sports'] as $sport) {

    $masterId = (string) $sport['sport_id'];

    if (!isset($sportGroups[$masterId])) {

        $sportGroups[$masterId] = [
            'name' => readable_text($sport['sport_name_th']),
            'events' => [],
        ];
    }

    $sportGroups[$masterId]['events'][] = $sport;
}

$selectedMaster = (string) (
    $data['sport']['sport_id'] ?? ''
);

$tabUrl = static function (
    string $mode
) use ($tid, $data): string {

    return 'tournament-teams.php?'
        . http_build_query([
            'tournament_id' => $tid,
            'tournament_sport_id' =>
            $data['selected_sport_id'],
            'view' => $mode,
        ]);
};

$input = 'min-h-control w-full min-w-0 rounded-control border border-border bg-surface px-3 py-2 text-menu focus-visible:outline-2 focus-visible:outline-primary';

$primary = 'min-h-control rounded-control bg-primary px-4 py-2 text-menu font-medium text-white hover:bg-primary-hover';

$secondary = 'min-h-control rounded-control border border-border px-3 py-2 text-menu hover:bg-nav-hover';

$statusLabels = [
    'REGISTERED' => 'รอยืนยัน',
    'CONFIRMED' => 'พร้อมแข่งขัน',
    'WITHDRAWN' => 'ถอนทีมแล้ว',
    'DISQUALIFIED' => 'ถูกตัดสิทธิ์',
];

$activeTeams = array_filter(
    $data['teams'],
    static fn(array $team): bool =>
    (int) $team['is_active'] === 1
);

// Helper สำหรับ Hidden Input
$hidden = static function (array $fields) use ($csrf): void {

    foreach ($fields + ['csrf_token' => $csrf] as $key => $value) {
?>
        <input type="hidden"
            name="<?= e($key) ?>"
            value="<?= e((string) $value) ?>">
    <?php
    }
};

// ฟอร์มข้อมูลทีมหลัก ใช้ร่วมกันทั้ง Create และ Update

/**
 * ฟอร์มข้อมูลทีมหลัก
 * รองรับตำแหน่งสัญลักษณ์และโลโก้ในอนาคต
 */
$teamFields = static function (
    array $team = []
) use ($input): void {

    $currentColor = strtoupper(
        (string) ($team['color_hex'] ?? '')
    );

    if (!preg_match(
        '/\A#[0-9A-F]{6}\z/',
        $currentColor
    )) {
        $currentColor = '';
    }

    $colors = [
        '#2563EB' => 'น้ำเงิน',
        '#DC2626' => 'แดง',
        '#16A34A' => 'เขียว',
        '#EAB308' => 'เหลือง',
        '#F97316' => 'ส้ม',
        '#9333EA' => 'ม่วง',
        '#DB2777' => 'ชมพู',
        '#334155' => 'เทาเข้ม',
    ];

    // รองรับสีเดิมที่อยู่นอกชุดสีมาตรฐาน
    if (
        $currentColor !== ''
        && !isset($colors[$currentColor])
    ) {
        $colors[$currentColor] = 'สีเดิมของทีม';
    }

    ?>

    <div class="space-y-5">

        <!-- Team Identity / Future Logo -->

        <div class="flex items-center gap-4">

            <div class="flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-card bg-background text-muted">

                <i class="fa-solid fa-shield-halved text-3xl"
                    aria-hidden="true"></i>

            </div>

            <div class="min-w-0">

                <p class="text-menu font-medium">
                    สัญลักษณ์ประจำทีม
                </p>

                <p class="mt-1 text-caption text-muted">
                    ใช้สัญลักษณ์เริ่มต้นเมื่อไม่มีโลโก้
                </p>

            </div>

        </div>


        <!-- Required Information -->

        <label class="grid gap-2 text-menu">

            <span class="font-medium">
                ชื่อทีม
                <span class="text-danger">*</span>
            </span>

            <input
                type="text"
                name="name"
                required
                maxlength="160"
                autofocus
                autocomplete="off"
                placeholder="เช่น วิศวกรรมคอมพิวเตอร์"
                value="<?= e($team['name'] ?? '') ?>"
                class="<?= e($input) ?>">

        </label>


        <!-- Optional Information -->

        <label class="grid gap-2 text-menu">

            <span>
                ชื่อย่อ
                <span class="text-muted">(ไม่บังคับ)</span>
            </span>

            <input
                type="text"
                name="short_name"
                maxlength="40"
                autocomplete="off"
                placeholder="เช่น CPE"
                value="<?= e($team['short_name'] ?? '') ?>"
                class="<?= e($input) ?>">

        </label>


        <!-- Team Color Selection -->

        <fieldset class="space-y-3">

            <legend class="text-menu">

                สีประจำทีม
                <span class="text-muted">(ไม่บังคับ)</span>

            </legend>

            <div class="flex flex-wrap items-center gap-2">

                <!-- ไม่กำหนดสี -->

                <label
                    title="ไม่กำหนดสี"
                    class="inline-flex cursor-pointer">

                    <input
                        type="radio"
                        name="color_hex"
                        value=""
                        <?= $currentColor === ''
                            ? 'checked' : '' ?>
                        class="peer sr-only">

                    <span class="flex h-11 w-11 items-center justify-center rounded-control border border-border peer-checked:ring-2 peer-checked:ring-primary peer-focus-visible:outline-2 peer-focus-visible:outline-primary">

                        <i class="fa-solid fa-ban text-muted"
                            aria-hidden="true"></i>

                    </span>

                    <span class="sr-only">ไม่กำหนดสี</span>

                </label>


                <!-- ชุดสีมาตรฐาน -->

                <?php foreach ($colors as $hex => $label): ?>

                    <label
                        title="<?= e($label) ?>"
                        class="inline-flex cursor-pointer">

                        <input
                            type="radio"
                            name="color_hex"
                            value="<?= e($hex) ?>"
                            <?= $currentColor === $hex
                                ? 'checked' : '' ?>
                            class="peer sr-only">

                        <span class="flex h-11 w-11 items-center justify-center rounded-control border border-transparent peer-checked:ring-2 peer-checked:ring-primary peer-focus-visible:outline-2 peer-focus-visible:outline-primary">

                            <span
                                style="background-color: <?= e($hex) ?>"
                                class="h-8 w-8 rounded-full">
                            </span>

                        </span>

                        <span class="sr-only">
                            <?= e($label) ?>
                        </span>

                    </label>

                <?php endforeach; ?>

            </div>

            <p class="text-caption text-muted">
                ใช้แสดงสีของทีมในรายการแข่งขัน
            </p>

        </fieldset>

    </div>

<?php
};



// ฟอร์มทีมที่เข้าร่วมกีฬา
// ==========================================
// ชื่อทีมสำหรับแสดงผล
// ==========================================

$entryCounts = [];

foreach ($data['entries'] as $entry) {

    $teamId = (string) $entry['team_id'];

    $entryCounts[$teamId] =
        ($entryCounts[$teamId] ?? 0) + 1;
}

$defaultEntryName = static function (
    array $entry
) use ($entryCounts): string {

    $teamId = (string) $entry['team_id'];

    $name = $entry['team_name'];

    // แสดงรหัสต่อท้ายเฉพาะเมื่อมีหลายทีมย่อย
    if (($entryCounts[$teamId] ?? 0) > 1) {

        $name .= ' ' . $entry['entry_code'];
    }

    return $name;
};

$getEntryName = static function (
    array $entry
) use ($defaultEntryName): string {

    $custom = trim(
        (string) ($entry['display_name'] ?? '')
    );

    return $custom !== ''
        ? $custom
        : $defaultEntryName($entry);
};
?>

<section class="min-w-0 space-y-4">

    <header>

        <h1 class="text-page-title font-semibold">
            จัดการทีมแข่งขัน
        </h1>

    </header>

    <?php if ($data['notice'] !== ''): ?>

        <p role="status"
            class="rounded-control bg-success-soft px-4 py-3 text-menu text-success">

            <?= e($data['notice']) ?>

        </p>

    <?php endif; ?>

    <?php if ($data['error'] !== ''): ?>

        <p role="alert"
            class="rounded-control bg-warning-soft px-4 py-3 text-menu text-warning">

            <?= e($data['error']) ?>

        </p>

    <?php endif; ?>


    <!-- ==================================
         1. Page Tabs
    =================================== -->

    <?php

    $tabs = [
        'master' => ['ทีมหลัก', 'fa-users'],
        'matrix' => ['จัดทีมเข้ากีฬา', 'fa-table-cells'],
        'entries' => ['ทีมแยกตามกีฬา', 'fa-list'],
    ];

    ?>

    <nav aria-label="จัดการทีม"
        class="flex gap-1 overflow-x-auto border-b border-border">

        <?php foreach ($tabs as $mode => [$label, $icon]): ?>

            <?php if ($mode === 'master' && !$isAdmin) {
                continue;
            } ?>

            <a href="<?= e($tabUrl($mode)) ?>"
                <?= $mode === $viewMode ? 'aria-current="page"' : '' ?>
                class="inline-flex min-h-control shrink-0 items-center gap-2 whitespace-nowrap border-b-2 px-4 py-3 text-menu transition-colors
               <?= $mode === $viewMode
                    ? 'border-primary bg-primary-soft font-medium text-primary'
                    : 'border-transparent text-muted hover:text-foreground' ?>">

                <i class="fa-solid <?= e($icon) ?>"
                    aria-hidden="true"></i>

                <?= e($label) ?>

            </a>

        <?php endforeach; ?>

    </nav>


    <!-- ==================================
         2. Master Teams
    =================================== -->

    <?php if ($showMaster): ?>

        <div class="flex flex-wrap items-center justify-between gap-3">

            <p class="text-menu text-muted">
                ทั้งหมด <?= count($data['teams']) ?> ทีม
            </p>

            <?php if ($canMaster): ?>

                <button type="button"
                    data-dialog-open
                    aria-haspopup="dialog"
                    aria-controls="team-create"
                    class="<?= e($primary) ?> inline-flex items-center gap-2">

                    <i class="fa-solid fa-plus" aria-hidden="true"></i>

                    เพิ่มทีมหลัก

                </button>

            <?php endif; ?>

        </div>

        <div class="overflow-x-auto rounded-card border border-border bg-surface"
            tabindex="0"
            aria-label="รายชื่อทีมหลัก">

            <table class="w-full min-w-120 table-fixed text-left text-menu">

                <thead class="bg-background text-muted">

                    <tr>

                        <th scope="col" class="px-4 py-3">ชื่อทีม</th>



                        <th scope="col"
                            class="w-[22%] px-3 py-3">
                            สถานะ
                        </th>

                        <?php if ($canMaster): ?>
                            <th scope="col"
                                class="w-20 px-3 py-3 text-right">
                                จัดการ
                            </th>
                        <?php endif; ?>

                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($data['teams'] as $team): ?>

                        <?php

                        $teamId = (string) $team['team_id'];
                        $active = (int) $team['is_active'] === 1;
                        $teamColor = (string) ($team['color_hex'] ?? '');

                        if (preg_match('/\A#[0-9A-Fa-f]{6}\z/', $teamColor) !== 1) {
                            $teamColor = '#64748B';
                        }

                        ?>

                        <tr class="border-t border-border hover:bg-background/60">

                            <td class="px-4 py-3">

                                <div class="flex items-center gap-3">

                                    <div
                                        style="background-color: <?= e($teamColor) ?>"
                                        class="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-control text-white">

                                        <i class="fa-solid fa-shield-halved"
                                            aria-hidden="true"></i>

                                    </div>

                                    <div class="min-w-0">

                                        <p class="wrap-break-word font-medium">
                                            <?= e($team['name']) ?>
                                        </p>

                                        <?php if (
                                            !empty($team['short_name'])
                                            && $team['short_name'] !== $team['name']
                                        ): ?>

                                            <p class="text-caption text-muted">
                                                <?= e($team['short_name']) ?>
                                            </p>

                                        <?php endif; ?>

                                    </div>

                                </div>

                            </td>



                            <td class="px-3 py-3">

                                <span class="inline-flex rounded-control px-2 py-1 text-caption
                                    <?= $active
                                        ? 'bg-success-soft text-success'
                                        : 'bg-background text-muted' ?>">

                                    <?= $active
                                        ? 'เปิดใช้งาน'
                                        : 'ปิดใช้งาน' ?>

                                </span>

                            </td>

                            <?php if ($canMaster): ?>

                                <td class="px-3 py-3 text-right">

                                    <button type="button"
                                        data-dialog-open
                                        aria-haspopup="dialog"
                                        aria-controls="team-actions-<?= e($teamId) ?>"
                                        aria-label="<?= e('จัดการ ' . $team['name']) ?>"
                                        class="inline-flex h-11 w-11 items-center justify-center rounded-control hover:bg-nav-hover">

                                        <i class="fa-solid fa-ellipsis"
                                            aria-hidden="true"></i>

                                    </button>

                                </td>

                            <?php endif; ?>

                        </tr>

                    <?php endforeach; ?>

                    <?php if ($data['teams'] === []): ?>

                        <tr>
                            <td colspan="<?= $canMaster ? 3 : 2 ?>"
                                class="py-14 text-center">

                                <i class="fa-solid fa-users mb-3 text-2xl text-muted"
                                    aria-hidden="true"></i>

                                <p class="font-medium">
                                    ยังไม่มีทีมหลัก
                                </p>

                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    <?php else: ?>


        <!-- ==================================
             3. Sport Filters
        =================================== -->

        <div class="flex flex-wrap items-end gap-3">

            <form method="get"
                action="tournament-teams.php"
                class="w-full sm:w-64">

                <input type="hidden"
                    name="tournament_id"
                    value="<?= e($tid) ?>">

                <input type="hidden"
                    name="view"
                    value="<?= e($viewMode) ?>">

                <label class="grid gap-1.5 text-menu">

                    ชนิดกีฬา

                    <select name="tournament_sport_id"
                        onchange="this.form.requestSubmit()"
                        <?= $sportGroups === [] ? 'disabled' : '' ?>
                        class="<?= e($input) ?>">

                        <?php if ($sportGroups === []): ?>
                            <option value="">ไม่พบรายการกีฬา</option>
                        <?php endif; ?>

                        <?php foreach ($sportGroups as $id => $group): ?>

                            <option
                                value="<?= e((string) $group['events'][0]['tournament_sport_id']) ?>"
                                <?= $selectedMaster === (string) $id ? 'selected' : '' ?>>

                                <?= e($group['name']) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </label>

                <noscript>
                    <button type="submit"
                        class="<?= e($secondary) ?> mt-2">
                        แสดงข้อมูล
                    </button>
                </noscript>

            </form>


            <?php if ($showEntries && $data['matrix_sports'] !== []): ?>

                <form method="get"
                    action="tournament-teams.php"
                    class="w-full sm:w-64">

                    <input type="hidden"
                        name="tournament_id"
                        value="<?= e($tid) ?>">

                    <input type="hidden"
                        name="view"
                        value="entries">

                    <label class="grid gap-1.5 text-menu">

                        รายการแข่งขัน

                        <select name="tournament_sport_id"
                            onchange="this.form.requestSubmit()"
                            class="<?= e($input) ?>">

                            <?php foreach ($data['matrix_sports'] as $sport): ?>

                                <?php $sid = (string) $sport['tournament_sport_id']; ?>

                                <option value="<?= e($sid) ?>"
                                    <?= $data['selected_sport_id'] === $sid
                                        ? 'selected' : '' ?>>

                                    <?= e($sport['display_name']) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </label>

                    <noscript>
                        <button type="submit"
                            class="<?= e($secondary) ?> mt-2">
                            แสดงทีม
                        </button>
                    </noscript>

                </form>

            <?php endif; ?>


            <?php if ($showMatrix): ?>

                <label class="grid w-full gap-1.5 text-menu sm:max-w-xs">

                    ค้นหาทีม

                    <input type="search"
                        id="matrix-search"
                        placeholder="ชื่อทีมหรือชื่อย่อ"
                        class="<?= e($input) ?>">

                </label>

            <?php endif; ?>

            <?php if ($canEntry && $activeTeams !== []): ?>

                <a href="<?= e($tabUrl('matrix')) ?>"
                    class="<?= e($primary) ?> ml-auto inline-flex items-center gap-2">

                    <i class="fa-solid fa-plus" aria-hidden="true"></i>

                    จัดทีมเข้ากีฬา

                </a>

            <?php endif; ?>

        </div>


        <!-- ==================================
             4. Team Assignment Matrix
        =================================== -->

        <?php if ($showMatrix): ?>

            <?php require BASE_PATH
                . '/app/Views/tournaments/team-matrix.php'; ?>

        <?php endif; ?>


        <!-- ==================================
             5. Teams by Sport Event
        =================================== -->

        <?php if ($showEntries): ?>

            <div class="flex flex-wrap items-center gap-2 text-menu">

                <span class="font-medium">
                    ทั้งหมด <?= count($data['entries']) ?> รายการ
                </span>

                <span class="text-muted">·</span>

                <span class="text-success">

                    พร้อมแข่งขัน <?= count(array_filter(
                                        $data['entries'],
                                        static fn(array $entry): bool =>
                                        $entry['status'] === 'CONFIRMED'
                                    )) ?>

                </span>

            </div>

            <?php if (!$canEntry && $data['sport'] !== null): ?>

                <p class="text-caption text-muted">
                    แสดงข้อมูลในโหมดอ่านอย่างเดียว
                </p>

            <?php endif; ?>

            <div class="overflow-x-auto rounded-card border border-border"
                tabindex="0"
                aria-label="ทีมที่เข้าร่วมกีฬา">

                <table class="w-full min-w-136 table-fixed text-left text-menu">

                    <thead class="bg-background text-muted">

                        <tr>

                            <th scope="col" class="px-4 py-3">
                                ชื่อทีม
                            </th>



                            <th scope="col" class="w-[22%] px-3 py-3">
                                สถานะ
                            </th>

                            <?php if ($canEntry): ?>

                                <th scope="col"
                                    class="w-20 px-3 py-3 text-right">
                                    จัดการ
                                </th>

                            <?php endif; ?>

                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($data['entries'] as $entry): ?>

                            <?php

                            $entryId = (string) $entry['entry_id'];

                            $entryName = $getEntryName($entry);

                            $entryColor = (string) ($entry['color_hex'] ?? '');

                            if (!preg_match('/\A#[0-9A-Fa-f]{6}\z/', $entryColor)) {
                                $entryColor = '#64748B';
                            }

                            $editable = $canEntry
                                && (int) $entry['in_stage'] === 0
                                && $entry['status'] !== 'DISQUALIFIED';

                            $statusClass = match ($entry['status']) {
                                'CONFIRMED' =>
                                'bg-success-soft text-success',
                                'REGISTERED' =>
                                'bg-warning-soft text-warning',
                                'DISQUALIFIED' =>
                                'bg-danger-soft text-danger',
                                default =>
                                'bg-background text-muted',
                            };

                            ?>

                            <tr class="border-t border-border hover:bg-background/60">

                                <td class="px-4 py-3">

                                    <div class="flex items-center gap-3">

                                        <!-- รองรับตำแหน่งโลโก้ทีมในอนาคต -->

                                        <div
                                            style="background-color: <?= e($entryColor) ?>"
                                            class="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-control text-white">

                                            <i class="fa-solid fa-shield-halved"
                                                aria-hidden="true"></i>

                                        </div>

                                        <div class="min-w-0">

                                            <p class="wrap-break-word font-medium">
                                                <?= e($entryName) ?>
                                            </p>

                                            <?php if (
                                                $entryName !== $defaultEntryName($entry)
                                            ): ?>

                                                <p class="wrap-break-word text-caption text-muted">
                                                    <?= e($entry['team_name']) ?>
                                                </p>

                                            <?php endif; ?>

                                        </div>

                                    </div>

                                </td>



                                <td class="px-3 py-3">

                                    <span class="inline-flex rounded-control px-2 py-1 text-caption <?= e($statusClass) ?>">

                                        <?= e($statusLabels[$entry['status']]) ?>

                                    </span>

                                </td>

                                <?php if ($canEntry): ?>

                                    <td class="px-3 py-3 text-right">

                                        <?php if ($editable): ?>

                                            <button type="button"
                                                data-dialog-open
                                                aria-haspopup="dialog"
                                                aria-controls="entry-manage-<?= e($entryId) ?>"
                                                aria-label="<?= e('จัดการ ' . $entryName) ?>"
                                                class="inline-flex h-11 w-11 items-center justify-center rounded-control hover:bg-nav-hover">

                                                <i class="fa-solid fa-ellipsis"
                                                    aria-hidden="true"></i>

                                            </button>

                                        <?php else: ?>

                                            <i class="fa-solid fa-lock text-muted"
                                                aria-label="ล็อกข้อมูล"></i>

                                        <?php endif; ?>

                                    </td>

                                <?php endif; ?>

                            </tr>

                        <?php endforeach; ?>

                        <?php if ($data['entries'] === []): ?>

                            <tr>
                                <td colspan="<?= $canEntry ? 3 : 2 ?>"
                                    class="py-14 text-center text-menu text-muted">

                                    ยังไม่มีทีมเข้าร่วมรายการนี้

                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

    <?php endif; ?>

</section>

<?php


if ($canMaster) {

    foreach ($data['teams'] as $team) {

        $teamId = (string) $team['team_id'];
        $active = (int) $team['is_active'] === 1;

        $teamColor = (string) ($team['color_hex'] ?? '');

        if (!preg_match('/\A#[0-9A-Fa-f]{6}\z/', $teamColor)) {
            $teamColor = '#64748B';
        }

        $dialog = [
            'id' => 'team-actions-' . $teamId,
            'title' => $team['name'],
            'size' => 'sm',
            'show_close' => true,
            'backdrop_close' => true,

            'render' => static function () use (
                $team,
                $teamId,
                $active,
                $formUrl,
                $hidden,
                $secondary
            ): void {
?>

            <div class="grid gap-2">

                <button type="button"
                    data-dialog-open
                    aria-controls="team-edit-<?= e($teamId) ?>"
                    class="<?= e($secondary) ?> flex items-center gap-3 text-left">

                    <i class="fa-solid fa-pen"
                        aria-hidden="true"></i>

                    แก้ไขข้อมูลทีม

                </button>

                <form method="post"
                    action="<?= e($formUrl) ?>"
                    data-confirm-title="เปลี่ยนสถานะทีม"
                    data-confirm-message="<?= e($team['name']) ?>"
                    data-confirm-label="ยืนยัน"
                    data-confirm-tone="primary">

                    <?php $hidden([
                        'action' => 'set_team_active',
                        'team_id' => $teamId,
                        'expected_updated_at' =>
                        $team['updated_at'],
                        'is_active' => $active ? '0' : '1',
                    ]); ?>

                    <button type="submit"
                        class="<?= e($secondary) ?> flex w-full items-center gap-3 text-left">

                        <i class="fa-solid <?= $active
                                                ? 'fa-ban' : 'fa-check' ?>"
                            aria-hidden="true"></i>

                        <?= $active
                            ? 'ปิดใช้งาน'
                            : 'เปิดใช้งาน' ?>

                    </button>

                </form>

            </div>

        <?php
            },
        ];

        require BASE_PATH
            . '/app/Views/components/dialog.php';
    }
}


// ==========================================
// 4. Dialog เพิ่มและแก้ไขทีมหลัก
// ==========================================

if ($canMaster) {

    $teamForms = [
        [
            'id' => 'team-create',
            'title' => 'เพิ่มทีมหลัก',
            'action' => 'create_team',
            'team' => [],
        ],
    ];

    foreach ($data['teams'] as $team) {

        $teamForms[] = [
            'id' => 'team-edit-' . $team['team_id'],
            'title' => 'แก้ไขทีมหลัก',
            'action' => 'update_team',
            'team' => $team,
        ];
    }

    foreach ($teamForms as $item) {

        $dialog = [
            'id' => $item['id'],
            'title' => $item['title'],
            'size' => 'md',
            'show_close' => false,

            'render' => static function () use (
                $item,
                $hidden,
                $teamFields,
                $formUrl,
                $secondary,
                $primary
            ): void {
        ?>

            <form method="post"
                action="<?= e($formUrl) ?>"
                class="space-y-4">

                <?php

                $fields = ['action' => $item['action']];

                if ($item['team'] !== []) {
                    $fields += [
                        'team_id' => $item['team']['team_id'],
                        'expected_updated_at' =>
                        $item['team']['updated_at'],
                    ];
                }

                $hidden($fields);

                $teamFields($item['team']);

                ?>

                <div class="flex justify-end gap-2">

                    <button type="button"
                        data-dialog-close
                        class="<?= e($secondary) ?>">
                        ยกเลิก
                    </button>

                    <button type="submit" class="<?= e($primary) ?>">

                        <?= $item['action'] === 'create_team'
                            ? 'เพิ่มทีม'
                            : 'บันทึกการแก้ไข' ?>

                    </button>

                </div>

            </form>

        <?php
            },
        ];

        require BASE_PATH . '/app/Views/components/dialog.php';
    }
}


// ==========================================
// Team Entry Action Menu
// ==========================================

if ($canEntry) {

    foreach ($data['entries'] as $entry) {

        if (
            (int) $entry['in_stage'] === 1
            || $entry['status'] === 'DISQUALIFIED'
        ) {
            continue;
        }

        $entryId = (string) $entry['entry_id'];

        $entryName = $getEntryName($entry);

        $canRename = in_array(
            $entry['status'],
            ['REGISTERED', 'CONFIRMED'],
            true
        );

        $targets = match ($entry['status']) {

            'REGISTERED' => [
                'CONFIRMED' => [
                    'ยืนยันทีม',
                    'fa-check',
                    'primary',
                ],
                'WITHDRAWN' => [
                    'ถอนทีม',
                    'fa-right-from-bracket',
                    'danger',
                ],
            ],

            'CONFIRMED' => [
                'REGISTERED' => [
                    'กลับเป็นรอยืนยัน',
                    'fa-clock',
                    'primary',
                ],
                'WITHDRAWN' => [
                    'ถอนทีม',
                    'fa-right-from-bracket',
                    'danger',
                ],
            ],

            'WITHDRAWN' => [
                'REGISTERED' => [
                    'นำทีมกลับเข้าร่วม',
                    'fa-rotate-left',
                    'primary',
                ],
            ],

            default => [],
        };

        if ($isAdmin && $canRename) {

            $targets['DISQUALIFIED'] = [
                'ตัดสิทธิ์ทีม',
                'fa-ban',
                'danger',
            ];
        }

        // ==================================
        // 1. Action Menu
        // ==================================

        $dialog = [
            'id' => 'entry-manage-' . $entryId,

            'title' => $entryName,

            'description' =>
            $statusLabels[$entry['status']],

            'size' => 'sm',

            'show_close' => true,

            'backdrop_close' => true,

            'render' => static function () use (
                $entry,
                $entryId,
                $entryName,
                $canRename,
                $targets,
                $formUrl,
                $hidden
            ): void {
        ?>

            <div class="space-y-1">

                <?php if ($canRename): ?>

                    <button
                        type="button"
                        data-dialog-open
                        aria-haspopup="dialog"
                        aria-controls="entry-rename-<?= e($entryId) ?>"
                        class="flex min-h-control w-full items-center gap-3 rounded-control px-3 py-2 text-left text-menu hover:bg-nav-hover">

                        <i class="fa-solid fa-pen w-5 text-muted"
                            aria-hidden="true"></i>

                        แก้ไขชื่อทีม

                    </button>

                <?php endif; ?>

                <?php foreach (
                    $targets as $target => $option
                ): ?>

                    <?php

                    [$label, $icon, $tone] = $option;

                    $detail = match ($target) {

                        'WITHDRAWN' =>
                        'ทีมนี้จะไม่ถูกนำไปจัดการแข่งขันใหม่',

                        'DISQUALIFIED' =>
                        'ทีมจะถูกตัดสิทธิ์และไม่สามารถคืนสถานะผ่านเมนูนี้ได้',

                        'CONFIRMED' =>
                        'ทีมจะพร้อมสำหรับการจัดการแข่งขัน',

                        default =>
                        'ระบบจะปรับสถานะเป็นรอยืนยัน',
                    };

                    ?>

                    <form
                        method="post"
                        action="<?= e($formUrl) ?>"
                        data-confirm-title="<?= e($label) ?>"
                        data-confirm-message="<?= e($entryName) ?>"
                        data-confirm-detail="<?= e($detail) ?>"
                        data-confirm-label="<?= e($label) ?>"
                        data-confirm-tone="<?= e($tone) ?>">

                        <?php $hidden([
                            'action' =>
                            'set_entry_status',

                            'entry_id' =>
                            $entryId,

                            'expected_updated_at' =>
                            $entry['updated_at'],

                            'status' =>
                            $target,
                        ]); ?>

                        <button
                            type="submit"
                            class="flex min-h-control w-full items-center gap-3 rounded-control px-3 py-2 text-left text-menu
                                    <?= $tone === 'danger'
                                        ? 'text-danger hover:bg-danger-soft'
                                        : 'hover:bg-nav-hover' ?>">

                            <i class="fa-solid <?= e($icon) ?> w-5"
                                aria-hidden="true"></i>

                            <?= e($label) ?>

                        </button>

                    </form>

                <?php endforeach; ?>

            </div>

        <?php
            },
        ];

        require BASE_PATH
            . '/app/Views/components/dialog.php';


        // ==================================
        // 2. Rename Team Form
        // ==================================

        if (!$canRename) {
            continue;
        }

        $defaultName = $defaultEntryName($entry);

        $dialog = [
            'id' => 'entry-rename-' . $entryId,

            'title' => 'แก้ไขชื่อทีม',

            'description' =>
            $data['sport']['display_name'] ?? '',

            'size' => 'md',

            'show_close' => false,

            'backdrop_close' => false,

            'render' => static function () use (
                $entry,
                $entryId,
                $defaultName,
                $formUrl,
                $hidden,
                $input,
                $primary,
                $secondary
            ): void {
        ?>

            <form
                method="post"
                action="<?= e($formUrl) ?>"
                class="space-y-4">

                <?php $hidden([
                    'action' =>
                    'rename_entry',

                    'entry_id' =>
                    $entryId,

                    'expected_updated_at' =>
                    $entry['updated_at'],
                ]); ?>

                <div class="space-y-1">

                    <p class="text-caption text-muted">
                        ทีมหลัก
                    </p>

                    <p class="wrap-break-word text-menu font-medium">
                        <?= e($entry['team_name']) ?>
                    </p>

                </div>

                <label class="grid gap-2 text-menu">

                    <span class="font-medium">
                        ชื่อที่ใช้แข่งขัน
                    </span>

                    <input
                        type="text"
                        name="display_name"
                        maxlength="160"
                        autofocus
                        placeholder="<?= e($defaultName) ?>"
                        value="<?= e($entry['display_name'] ?? '') ?>"
                        class="<?= e($input) ?>">

                    <span class="text-caption text-muted">

                        เว้นว่างเพื่อใช้ชื่อ
                        <?= e($defaultName) ?>

                    </span>

                </label>

                <div class="flex justify-end gap-2">

                    <button
                        type="button"
                        data-dialog-close
                        class="<?= e($secondary) ?>">

                        ยกเลิก

                    </button>

                    <button
                        type="submit"
                        class="<?= e($primary) ?>">

                        บันทึกการแก้ไข

                    </button>

                </div>

            </form>

    <?php
            },
        ];

        require BASE_PATH
            . '/app/Views/components/dialog.php';
    }
}


if ($canMaster || $canEntry):

    require BASE_PATH . '/app/Views/components/confirm-dialog.php';

    ?>

    <script src="assets/js/dialog.js?v=<?= (int) filemtime(
                                            BASE_PATH . '/public/assets/js/dialog.js'
                                        ) ?>" defer></script>

<?php endif; ?>

<?php if ($showMatrix): ?>

    <script src="assets/js/team-matrix.js?v=<?= (int) filemtime(
                                                BASE_PATH . '/public/assets/js/team-matrix.js'
                                            ) ?>" defer></script>

<?php endif; ?>