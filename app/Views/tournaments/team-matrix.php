<?php

declare(strict_types=1);

/**
 * Team Assignment Matrix
 *
 * แสดงทีมหลักในแนวตั้ง
 * แสดงประเภทการแข่งขันในแนวนอน
 * รองรับการเพิ่มทีมย่อยหลายรายการ
 */

/** @var array $data */
/** @var array $activeTeams */
/** @var bool $isAdmin */
/** @var bool $canMatrix */
/** @var Closure(string): string $tabUrl */
/** @var string $formUrl */
/** @var Closure(array): void $hidden */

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

        <p class="text-caption text-muted">
            เลือกรายการแข่งขันที่แต่ละทีมต้องการเข้าร่วม
        </p>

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
                            class="sticky left-0 z-30 min-w-36 border-b border-r border-border bg-background px-4 py-2 text-left align-middle sm:min-w-52">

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
                                        break;
                                    }
                                }
                            }

                            ?>

                            <th scope="col"
                                class="w-52 min-w-52 max-w-72 border-b border-r border-border bg-background px-3 py-2 text-center align-middle sm:w-60 sm:min-w-60">

                                <div class="flex items-center justify-center gap-1">

                                    <?php if ($editableSports[$sid]): ?>
                                        <?php $selectLabel = 'เลือกทีมทั้งหมดในรายการ' . $sport['display_name']; ?>
                                        <label class="relative inline-grid size-9 shrink-0 cursor-pointer place-items-center has-disabled:cursor-not-allowed"
                                            title="<?= e($selectLabel) ?>">
                                            <input
                                                type="checkbox"
                                                data-column-select="<?= e($sid) ?>"
                                                aria-label="<?= e($selectLabel) ?>"
                                                disabled
                                                class="peer size-5 appearance-none rounded-full border border-border bg-surface checked:border-primary checked:bg-primary indeterminate:border-primary indeterminate:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:opacity-50">
                                            <i class="fa-solid fa-check pointer-events-none absolute hidden text-caption text-white peer-checked:block" aria-hidden="true"></i>
                                            <i class="fa-solid fa-minus pointer-events-none absolute hidden text-caption text-white peer-indeterminate:block" aria-hidden="true"></i>
                                        </label>
                                    <?php else: ?>
                                        <span class="inline-grid size-9 shrink-0 place-items-center text-caption text-muted" title="ล็อก">
                                            <i class="fa-solid fa-lock" aria-hidden="true"></i><span class="sr-only">ล็อก</span>
                                        </span>
                                    <?php endif; ?>

                                    <div class="min-w-0 max-w-40 text-left">
                                        <span class="block whitespace-normal wrap-break-word font-medium">
                                            <?= e($sport['display_name']) ?>
                                        </span>
                                        <span class="block whitespace-nowrap text-caption font-normal text-muted">
                                            <?= $eventCount ?> ทีม
                                        </span>
                                    </div>

                                </div>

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
                                class="sticky left-0 z-10 w-36 max-w-56 border-b border-r border-border bg-surface px-4 py-3 text-left font-medium sm:w-52">

                                <div class="flex items-center gap-3">

                                    <div style="background-color: <?= e($color) ?>"
                                        class="flex h-8 w-8 shrink-0 items-center justify-center rounded-control text-white">

                                        <i class="fa-solid fa-shield-halved"
                                            aria-hidden="true"></i>

                                    </div>

                                    <div class="min-w-0">

                                        <p class="whitespace-normal wrap-break-word">
                                            <?= e($team['name']) ?>
                                        </p>

                                        <?php if (
                                            !empty($team['short_name'])
                                            && $team['short_name'] !== $team['name']
                                        ): ?>

                                            <p class="text-caption font-normal text-muted">
                                                <?= e($team['short_name']) ?>
                                            </p>

                                        <?php endif; ?>

                                    </div>

                                </div>

                            </th>

                            <?php foreach ($matrixSports as $sport): ?>

                                <?php

                                $sid = (string)
                                $sport['tournament_sport_id'];

                                $existing = $entryMap[$sid][$teamId] ?? [];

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

                                // ทีมที่มีประวัติแล้วจะไม่สามารถเพิ่มซ้ำได้
                                $editable = $editableSports[$sid]
                                    && $existing === [];

                                $label = $team['name']
                                    . ' — '
                                    . $sport['display_name'];
                                ?>



                                <td class="border-b border-r border-border px-3 py-3 text-center align-middle">

                                    <?php if (count($existing) > 1): ?>

                                        <!-- ข้อมูลหลายทีมจากระบบรุ่นเดิม -->

                                        <div class="inline-flex items-center justify-center gap-2">

                                            <i class="fa-solid fa-circle-exclamation text-warning"
                                                aria-hidden="true"></i>

                                            <span class="text-caption text-warning">
                                                ข้อมูลเดิม <?= count($existing) ?> รายการ
                                            </span>

                                        </div>

                                    <?php elseif ($existing !== []): ?>

                                        <?php

                                        $entryStatus = $existing[0]['status'];

                                        [$icon, $statusLabel, $color] = match ($entryStatus) {

                                            'CONFIRMED' => [
                                                'fa-circle-check',
                                                'เข้าร่วมแล้ว',
                                                'text-success',
                                            ],

                                            'REGISTERED' => [
                                                'fa-clock',
                                                'รอยืนยัน',
                                                'text-warning',
                                            ],

                                            'WITHDRAWN' => [
                                                'fa-circle-minus',
                                                'ถอนทีมแล้ว',
                                                'text-muted',
                                            ],

                                            'DISQUALIFIED' => [
                                                'fa-ban',
                                                'ถูกตัดสิทธิ์',
                                                'text-danger',
                                            ],

                                            default => [
                                                'fa-circle-question',
                                                'ตรวจสอบข้อมูล',
                                                'text-muted',
                                            ],
                                        };

                                        ?>

                                        <div class="inline-flex items-center justify-center gap-2">

                                            <i class="fa-solid <?= e($icon) ?> text-lg <?= e($color) ?>"
                                                aria-hidden="true"></i>

                                            <span class="text-caption <?= e($color) ?>">
                                                <?= e($statusLabel) ?>
                                            </span>

                                        </div>

                                    <?php elseif ($editable): ?>

                                        <label class="inline-flex min-h-control w-full cursor-pointer items-center justify-center rounded-control hover:bg-primary-soft">

                                            <input
                                                type="checkbox"
                                                data-matrix-cell
                                                data-team="<?= e($teamId) ?>"
                                                data-event="<?= e($sid) ?>"
                                                aria-label="<?= e('เลือก ' . $label) ?>"
                                                disabled
                                                class="h-5 w-5 cursor-pointer accent-primary">

                                        </label>

                                    <?php else: ?>

                                        <span class="text-muted" aria-label="ไม่สามารถเพิ่มทีม">
                                            —
                                        </span>

                                    <?php endif; ?>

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

                        <input type="hidden"
                            name="confirm_new"
                            value="1">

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

<?php

// Shared Dialog สำหรับเลือกจำนวนทีมใหม่

if ($hasEditable) {

    $dialog = [
        'id' => 'matrix-quantity-dialog',
        'title' => 'เพิ่มทีมเข้าร่วม',
        'size' => 'md',
        'show_close' => false,
        'backdrop_close' => false,

        'render' => static function () use (
            $input,
            $primary,
            $secondary
        ): void {
?>

        <div class="space-y-4">

            <div class="space-y-1">

                <p data-matrix-team-name
                    class="wrap-break-word font-medium">
                </p>

                <p data-matrix-event-name
                    class="text-menu text-muted">
                </p>

            </div>

            <div class="rounded-control bg-background p-3">

                <p class="text-menu text-muted">
                    ทีมที่เข้าร่วมอยู่แล้ว
                </p>

                <p data-matrix-existing-count
                    class="mt-1 text-section-title font-semibold">
                    0 ทีม
                </p>

            </div>

            <label class="grid gap-2 text-menu">

                จำนวนทีมที่จะเพิ่มใหม่

                <select data-matrix-quantity
                    class="<?= e($input) ?>">
                </select>

            </label>

            <p class="text-caption text-muted">
                ระบบสร้างชื่อและรหัสทีมย่อยภายในให้อัตโนมัติ
                โดยไม่เปลี่ยนแปลงทีมเดิม
            </p>

            <div class="flex justify-end gap-2">

                <button type="button"
                    data-matrix-cancel
                    class="<?= e($secondary) ?>">
                    ยกเลิก
                </button>

                <button type="button"
                    data-matrix-apply
                    class="<?= e($primary) ?>">
                    ตกลง
                </button>

            </div>

        </div>

<?php
        },
    ];

    require BASE_PATH
        . '/app/Views/components/dialog.php';
}
?>
