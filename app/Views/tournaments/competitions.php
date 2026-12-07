<?php

declare(strict_types=1);

use App\Services\TournamentCompetitionService;

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

$canEdit = $data['can_edit'];
$canCreate = $canEdit && count($data['entries']) >= 2;

$csrf = $canEdit ? csrf_token() : '';

$formats = TournamentCompetitionService::FORMATS;

$primary = 'inline-flex min-h-control items-center justify-center gap-2 rounded-control bg-primary px-4 py-2 text-menu font-medium text-white hover:bg-primary-hover';

$secondary = 'inline-flex min-h-control items-center justify-center rounded-control border border-border px-3 py-2 text-menu hover:bg-nav-hover';

$input = 'min-h-control w-full rounded-control border border-border bg-surface px-3 py-2 text-menu focus-visible:outline-2 focus-visible:outline-primary';

$groups = [];

foreach ($data['sports'] as $sport) {

    $groups[$sport['sport_name_th']][] = $sport;
}

// จัดกลุ่มแมตช์ตาม Stage และ Round

$stageMatches = [];

foreach ($data['matches'] as $row) {

    $stageId = (string) $row['stage_id'];
    $matchId = (string) $row['match_id'];

    $stageMatches[$stageId][$matchId]['match'] = $row;

    if ($row['slot_no'] !== null) {

        $name = $row['display_name']
            ?? (
                $row['team_name']
                . ' ' . $row['entry_code']
            );

        $stageMatches[$stageId][$matchId]['teams'][] = $name;
    }
}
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

                สร้างรอบแข่งขัน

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

    <?php foreach ($data['stages'] as $stage): ?>

        <?php

        $stageId = (string) $stage['stage_id'];
        $matches = $stageMatches[$stageId] ?? [];

        ?>

        <details open
            class="overflow-hidden rounded-card border border-border">

            <summary class="flex cursor-pointer items-center gap-3 bg-background px-4 py-3">

                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-control bg-primary-soft font-semibold text-primary">

                    <?= e((string) $stage['sort_order']) ?>

                </span>

                <div class="min-w-0 flex-1">

                    <p class="break-words font-semibold">
                        <?= e($stage['name']) ?>
                    </p>

                    <p class="text-caption text-muted">

                        <?= e($formats[$stage['format']]) ?>

                        · <?= (int) $stage['entry_count'] ?> ทีม

                        · <?= (int) $stage['match_count'] ?> แมตช์

                    </p>

                </div>

            </summary>

            <?php if (
                $canEdit
                && $stage['format'] === 'ROUND_ROBIN'
                && $matches === []
                && $data['rule'] !== null
            ): ?>

                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-border p-4">

                    <p class="text-menu text-muted">
                        สร้างคู่แข่งขันแบบพบกันหมดหนึ่งครั้ง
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

                <div class="overflow-x-auto"
                    tabindex="0"
                    aria-label="คู่แข่งขัน">

                    <table class="w-full min-w-[32rem] text-left text-menu">

                        <thead class="bg-background text-muted">

                            <tr>
                                <th scope="col" class="p-3">
                                    รอบ
                                </th>
                                <th scope="col" class="p-3">
                                    คู่แข่งขัน
                                </th>
                                <th scope="col" class="p-3">
                                    สถานะ
                                </th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($matches as $item): ?>

                                <tr class="border-t border-border">

                                    <td class="p-3">

                                        <?= e((string) $item['match']['round_no']) ?>

                                    </td>

                                    <td class="p-3 font-medium">

                                        <?= e(implode(
                                            '  VS  ',
                                            $item['teams'] ?? []
                                        )) ?>

                                    </td>

                                    <td class="p-3 text-caption text-muted">

                                        <?= e([
                                            'DRAFT' => 'ร่าง',
                                            'SCHEDULED' => 'จัดตารางแล้ว',
                                            'LIVE' => 'กำลังแข่งขัน',
                                            'FINISHED' => 'เสร็จสิ้น',
                                            'POSTPONED' => 'เลื่อนแข่งขัน',
                                            'CANCELLED' => 'ยกเลิก',
                                        ][$item['match']['status']] ?? '') ?>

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

    <?php endforeach; ?>

</section>

<?php

// Shared Dialog สำหรับสร้างรอบแข่งขัน

if ($canCreate) {

    $dialog = [
        'id' => 'stage-create',
        'title' => 'สร้างรอบแข่งขัน',
        'size' => 'lg',
        'show_close' => false,

        'render' => static function () use (
            $data,
            $formats,
            $formUrl,
            $csrf,
            $input,
            $primary,
            $secondary
        ): void {
?>

        <form method="post"
            action="<?= e($formUrl) ?>"
            class="space-y-4">

            <input type="hidden" name="csrf_token"
                value="<?= e($csrf) ?>">

            <input type="hidden" name="action"
                value="create_stage">

            <label class="grid gap-2 text-menu">

                ชื่อรอบแข่งขัน

                <input name="name"
                    required
                    maxlength="160"
                    placeholder="เช่น รอบแรก"
                    class="<?= e($input) ?>">

            </label>

            <label class="grid gap-2 text-menu">

                รูปแบบการแข่งขัน

                <select name="format"
                    required
                    class="<?= e($input) ?>">

                    <?php foreach ($formats as $code => $label): ?>

                        <option value="<?= e($code) ?>">
                            <?= e($label) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </label>

            <fieldset class="space-y-2">

                <legend class="text-menu font-medium">
                    เลือกทีมเข้ารอบแข่งขัน
                </legend>

                <p class="text-caption text-muted">
                    แสดงเฉพาะทีมที่ยืนยันแล้ว
                </p>

                <label class="flex items-center gap-2 py-2 text-menu">

                    <input type="checkbox"
                        class="h-4 w-4 accent-primary"
                        onchange="this.closest('fieldset').querySelectorAll('[name=\'entry_ids[]\']').forEach(c => c.checked = this.checked)">

                    เลือกทั้งหมด

                </label>

                <div class="max-h-64 overflow-auto rounded-control border border-border">

                    <?php foreach ($data['entries'] as $entry): ?>

                        <label class="flex items-center gap-3 border-b border-border px-3 py-3 text-menu last:border-b-0 hover:bg-background">

                            <input type="checkbox"
                                name="entry_ids[]"
                                value="<?= e((string) $entry['entry_id']) ?>"
                                class="h-5 w-5 accent-primary">

                            <span>

                                <?= e(
                                    $entry['display_name']
                                        ?? (
                                            $entry['team_name']
                                            . ' ' . $entry['entry_code']
                                        )
                                ) ?>

                            </span>

                        </label>

                    <?php endforeach; ?>

                </div>

            </fieldset>

            <div class="flex justify-end gap-2">

                <button type="button"
                    data-dialog-close
                    class="<?= e($secondary) ?>">
                    ยกเลิก
                </button>

                <button type="submit"
                    class="<?= e($primary) ?>">
                    สร้างรอบแข่งขัน
                </button>

            </div>

        </form>

    <?php
        },
    ];

    require BASE_PATH . '/app/Views/components/dialog.php';
}

if ($canEdit):

    require BASE_PATH . '/app/Views/components/confirm-dialog.php';

    ?>

    <script src="assets/js/dialog.js?v=<?= (int) filemtime(
                                            BASE_PATH . '/public/assets/js/dialog.js'
                                        ) ?>" defer></script>

<?php endif; ?>