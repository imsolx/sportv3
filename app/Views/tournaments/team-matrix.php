<?php

declare(strict_types=1);

/**
 * Team Assignment Matrix
 *
 * แสดงทีมหลักในแนวตั้ง
 * แสดงประเภทการแข่งขันในแนวนอน
 * รองรับการเพิ่มทีมย่อยหลายรายการ
 */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

$matrixSports = $data['matrix_sports'];
$matrixEntries = $data['matrix_entries'];

$entryMap = [];

foreach ($matrixEntries as $entry) {

    $sid = (string) $entry['tournament_sport_id'];
    $teamId = (string) $entry['team_id'];

    $entryMap[$sid][$teamId][] = $entry;
}

if ($matrixSports === [] || $activeTeams === []) {
?>

    <div class="rounded-card border border-border px-4 py-14 text-center">

        <i class="fa-solid fa-table-cells mb-3 text-2xl text-muted"
            aria-hidden="true"></i>

        <p class="font-medium">

            <?= $matrixSports === []
                ? 'ยังไม่มีรายการกีฬาที่จัดทีมได้'
                : 'ยังไม่มีทีมหลักที่เปิดใช้งาน' ?>

        </p>

        <?php if (
            $isAdmin
            && $activeTeams === []
        ): ?>

            <a href="<?= e($tabUrl('master')) ?>"
                class="mt-3 inline-block text-menu text-primary">

                ไปยังทีมหลัก

            </a>

        <?php endif; ?>

    </div>

<?php
    return;
}

$editableSports = [];

foreach ($matrixSports as $sport) {

    $sid = (string) $sport['tournament_sport_id'];

    $editableSports[$sid] = $canMatrix
        && (int) $sport['is_active'] === 1
        && $sport['competition_status'] === 'PREPARING';
}

$hasEditable = in_array(true, $editableSports, true);
?>

<section class="min-w-0 space-y-3">

    <div class="flex flex-wrap items-center justify-between gap-2">

        <p class="text-menu text-muted">

            <?= count($activeTeams) ?> ทีมหลัก
            · <?= count($matrixSports) ?> รายการแข่งขัน

        </p>

        <div class="flex items-center gap-2 text-caption text-muted">

            <i class="fa-solid fa-circle-check text-success"
                aria-hidden="true"></i>

            มีทีมอยู่แล้ว

            <i class="fa-solid fa-square-check ml-2 text-primary"
                aria-hidden="true"></i>

            เลือกเพิ่ม

        </div>

    </div>

    <?php if (!$hasEditable): ?>

        <p class="text-menu text-muted">
            แสดงข้อมูลในโหมดอ่านอย่างเดียว
        </p>

    <?php endif; ?>

    <form id="team-matrix-form"
        method="post"
        action="<?= e($formUrl) ?>"
        class="space-y-3">

        <?php $hidden(['action' => 'bulk_add_entries']); ?>

        <input type="hidden"
            name="entries_json"
            value="[]"
            data-matrix-payload>

        <input type="hidden"
            name="entry_count"
            value="0"
            data-matrix-count>

        <!-- Matrix รองรับ Horizontal Scroll -->

        <div class="max-h-[65dvh] overflow-auto rounded-card border border-border bg-surface"
            tabindex="0"
            aria-label="ตารางจัดทีมเข้ากีฬา">

            <table class="w-full min-w-max border-separate border-spacing-0 text-menu">

                <thead class="sticky top-0 z-20">

                    <tr>

                        <th scope="col"
                            class="sticky left-0 z-30 min-w-52 border-b border-r border-border bg-background px-4 py-3 text-left sm:min-w-64">

                            ทีมหลัก

                        </th>

                        <?php foreach ($matrixSports as $sport): ?>

                            <?php

                            $sid = (string) $sport['tournament_sport_id'];

                            $eventCount = 0;

                            foreach ($entryMap[$sid] ?? [] as $items) {

                                foreach ($items as $item) {

                                    if (in_array(
                                        $item['status'],
                                        ['REGISTERED', 'CONFIRMED'],
                                        true
                                    )) {
                                        $eventCount++;
                                    }
                                }
                            }

                            ?>

                            <th scope="col"
                                class="w-44 min-w-44 max-w-52 border-b border-r border-border bg-background px-3 py-3 text-center align-top">

                                <p class="whitespace-normal break-words font-medium">

                                    <?= e(
                                        $sport['category_label']
                                            ?? $sport['display_name']
                                    ) ?>

                                </p>

                                <p class="mt-1 text-caption font-normal text-muted">

                                    <?= $eventCount ?> ทีม

                                </p>

                                <?php if ($editableSports[$sid]): ?>

                                    <label class="mt-2 inline-flex items-center gap-2 text-caption font-normal text-muted">

                                        <input type="checkbox"
                                            data-column-select="<?= e($sid) ?>"
                                            class="h-4 w-4 accent-primary">

                                        เลือกทีมที่แสดง

                                    </label>

                                <?php else: ?>

                                    <p class="mt-2 text-caption font-normal text-muted">

                                        <i class="fa-solid fa-lock"
                                            aria-hidden="true"></i>

                                        ล็อก

                                    </p>

                                <?php endif; ?>

                            </th>

                        <?php endforeach; ?>

                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($activeTeams as $team): ?>

                        <?php
                        $teamId = (string) $team['team_id'];

                        $color = (string) (
                            $team['color_hex'] ?? ''
                        );

                        if (!preg_match(
                            '/\A#[0-9A-Fa-f]{6}\z/',
                            $color
                        )) {
                            $color = '#2563eb';
                        }
                        ?>

                        <tr data-matrix-row
                            data-search="<?= e(
                                                $team['name'] . ' '
                                                    . $team['code'] . ' '
                                                    . ($team['short_name'] ?? '')
                                            ) ?>">

                            <th scope="row"
                                class="sticky left-0 z-10 w-52 max-w-64 border-b border-r border-border bg-surface px-4 py-3 text-left font-medium">

                                <div class="flex items-center gap-3">

                                    <div style="background-color: <?= e($color) ?>"
                                        class="flex h-8 w-8 shrink-0 items-center justify-center rounded-control text-white">

                                        <i class="fa-solid fa-shield-halved"
                                            aria-hidden="true"></i>

                                    </div>

                                    <div class="min-w-0">

                                        <p class="whitespace-normal break-words">
                                            <?= e($team['name']) ?>
                                        </p>

                                        <p class="text-caption font-normal text-muted">
                                            <?= e($team['code']) ?>
                                        </p>

                                    </div>

                                </div>

                            </th>

                            <?php foreach ($matrixSports as $sport): ?>

                                <?php

                                $sid = (string)
                                $sport['tournament_sport_id'];

                                $existing =
                                    $entryMap[$sid][$teamId] ?? [];

                                $usedCodes = array_map(
                                    'strtoupper',
                                    array_column(
                                        $existing,
                                        'entry_code'
                                    )
                                );

                                // รหัสของทีมที่เคยถอนหรือตัดสิทธิ์
                                // จะยังถูกสงวนไว้ ไม่ใช้ซ้ำ

                                $freeCodes = array_values(array_diff(
                                    range('A', 'Z'),
                                    $usedCodes
                                ));

                                $activeEntries = array_values(
                                    array_filter(
                                        $existing,
                                        static fn(array $entry): bool =>
                                        in_array(
                                            $entry['status'],
                                            ['REGISTERED', 'CONFIRMED'],
                                            true
                                        )
                                    )
                                );

                                $activeCodes = array_column(
                                    $activeEntries,
                                    'entry_code'
                                );

                                $historyCount =
                                    count($existing)
                                    - count($activeEntries);

                                $editable =
                                    $editableSports[$sid]
                                    && $freeCodes !== [];

                                $label = $team['name']
                                    . ' — '
                                    . $sport['display_name'];

                                ?>

                                <td class="border-b border-r border-border px-2 py-3 text-center align-middle">

                                    <div class="space-y-1.5">

                                        <?php if ($activeCodes !== []): ?>

                                            <div class="flex flex-wrap items-center justify-center gap-1 text-caption text-success">

                                                <i class="fa-solid fa-circle-check"
                                                    aria-hidden="true"></i>

                                                <?= e(implode(', ', $activeCodes)) ?>

                                            </div>

                                        <?php endif; ?>

                                        <?php if ($historyCount > 0): ?>

                                            <p class="text-caption text-muted">

                                                มีประวัติ <?= $historyCount ?> ทีม

                                            </p>

                                        <?php endif; ?>

                                        <?php if ($editable): ?>

                                            <div data-matrix-cell
                                                data-team="<?= e($teamId) ?>"
                                                data-event="<?= e($sid) ?>"
                                                data-free="<?= e(implode(',', $freeCodes)) ?>"
                                                data-empty="<?= $existing === [] ? '1' : '0' ?>"
                                                class="flex flex-col items-center gap-1">

                                                <div class="flex items-center justify-center gap-1">

                                                    <input type="checkbox"
                                                        data-pick
                                                        aria-label="<?= e('เพิ่มทีม ' . $label) ?>"
                                                        class="h-5 w-5 accent-primary">

                                                    <button type="button"
                                                        data-minus
                                                        disabled
                                                        aria-label="<?= e('ลดจำนวนทีม ' . $label) ?>"
                                                        class="inline-flex h-8 w-8 items-center justify-center rounded-control text-muted hover:bg-nav-hover disabled:opacity-25">

                                                        <i class="fa-solid fa-minus"
                                                            aria-hidden="true"></i>

                                                    </button>

                                                    <span data-quantity
                                                        class="min-w-5 tabular-nums text-caption text-primary">

                                                        0

                                                    </span>

                                                    <button type="button"
                                                        data-plus
                                                        aria-label="<?= e('เพิ่มจำนวนทีม ' . $label) ?>"
                                                        class="inline-flex h-8 w-8 items-center justify-center rounded-control text-primary hover:bg-primary-soft disabled:opacity-25">

                                                        <i class="fa-solid fa-plus"
                                                            aria-hidden="true"></i>

                                                    </button>

                                                </div>

                                                <span data-new-codes
                                                    class="text-caption text-primary"></span>

                                            </div>

                                        <?php elseif ($activeCodes === []): ?>

                                            <span class="text-muted">—</span>

                                        <?php endif; ?>

                                    </div>

                                </td>

                            <?php endforeach; ?>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>


        <!-- ==================================
             Matrix Footer
        =================================== -->

        <?php if ($hasEditable): ?>

            <p data-matrix-error
                role="alert"
                hidden
                class="rounded-control bg-warning-soft p-3 text-menu text-warning"></p>

            <div class="flex flex-wrap items-center justify-between gap-3">

                <div class="space-y-1">

                    <p class="text-menu font-medium"
                        data-matrix-total
                        aria-live="polite">

                        เลือกเพิ่ม 0 รายการ

                    </p>

                    <label class="inline-flex items-center gap-2 text-caption text-muted">

                        <input type="checkbox"
                            name="confirm_new"
                            value="1"
                            class="h-4 w-4 accent-primary">

                        ยืนยันทีมที่เพิ่มทันที

                    </label>

                </div>

                <div class="flex flex-wrap items-center gap-2">

                    <button type="button"
                        data-clear-matrix
                        class="<?= e($secondary) ?>">

                        ล้างที่เลือก

                    </button>

                    <button type="submit"
                        data-save-matrix
                        disabled
                        class="<?= e($primary) ?> disabled:cursor-not-allowed disabled:opacity-40">

                        บันทึกการจัดทีม

                    </button>

                </div>

            </div>

            <noscript>
                <p class="text-menu text-warning">
                    กรุณาเปิด JavaScript เพื่อใช้ Matrix
                </p>
            </noscript>

        <?php endif; ?>

    </form>

</section>