<?php

declare(strict_types=1);

// แสดงรายการกีฬาและฟอร์มจัดการผ่าน Shared UI

/** @var array $data */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

if (
    !is_array($data['tournament'] ?? null)
    || !in_array($data['http_status'], [200, 409, 422], true)
) {
?>
    <p role="alert" class="p-4 text-body text-danger">
        <?= e($data['error'] ?: 'ไม่สามารถเปิดข้อมูลกีฬาได้') ?>
    </p>
<?php
    return;
}

$tournamentId = (string) $data['tournament']['tournament_id'];
$sports = $data['sports'];
$available = $data['available_sports'];
$form = $data['form'];

$url = 'tournament-sports.php?tournament_id='
    . rawurlencode($tournamentId);

$canEdit = $data['can_edit'] && !$data['reload_required'];

$canManage = $canEdit && $data['http_status'] === 200;

$canAdd = $canEdit && $available !== [];

$retry = in_array(
    $data['http_status'],
    [409, 422],
    true
) && in_array(
    $form['action'] ?? '',
    ['create_sport', 'create_sports'],
    true
);

$csrf = $canEdit ? csrf_token() : '';

$inputClass = 'block min-h-control w-full rounded-control border border-border bg-surface px-3 py-2 text-menu focus-visible:outline-2 focus-visible:outline-primary';

$primary = 'inline-flex min-h-control items-center justify-center rounded-control bg-primary px-4 py-2 text-menu font-medium text-white hover:bg-primary-hover';

$secondary = 'inline-flex min-h-control items-center justify-center rounded-control border border-border bg-surface px-3 py-2 text-menu hover:bg-nav-hover';

$danger = 'inline-flex min-h-control items-center justify-center rounded-control bg-danger-soft px-3 py-2 text-menu text-danger';

$statusLabels = [
    'PREPARING' => 'เตรียมการแข่งขัน',
    'SCHEDULED' => 'จัดตารางแล้ว',
    'ONGOING' => 'กำลังแข่งขัน',
    'COMPLETED' => 'เสร็จสิ้น',
    'CANCELLED' => 'ยกเลิก',
];

// ค้นหาเฉพาะข้อมูลที่ได้รับอนุญาตแล้ว
$q = is_string($_GET['q'] ?? null)
    ? trim($_GET['q'])
    : '';

if (
    strlen($q) > 640
    || preg_match('//u', $q) !== 1
) {
    $q = '';
}

$filtered = array_filter(
    $sports,
    static fn(array $sport): bool =>
    $q === ''
        || mb_stripos(
            $sport['display_name'],
            $q,
            0,
            'UTF-8'
        ) !== false
        || mb_stripos(
            $sport['sport_name_th'],
            $q,
            0,
            'UTF-8'
        ) !== false
        || mb_stripos(
            $sport['event_code'],
            $q,
            0,
            'UTF-8'
        ) !== false
        || mb_stripos(
            $sport['category_label'] ?? '',
            $q,
            0,
            'UTF-8'
        ) !== false
);

$groups = [];

foreach ($filtered as $sport) {

    $masterId = (string) $sport['sport_id'];

    if (!isset($groups[$masterId])) {

        $groups[$masterId] = [
            'name' => $sport['sport_name_th'],
            'events' => [],
        ];
    }

    $groups[$masterId]['events'][] = $sport;
}

uasort(
    $groups,
    static fn(array $a, array $b): int =>
    strcmp($a['name'], $b['name'])
);

?>

<section class="min-w-0 space-y-5">

    <header class="flex flex-wrap items-center justify-between gap-3">

        <h1 class="text-page-title font-semibold">
            <?= e($data['title']) ?>
        </h1>

        <?php if ($canAdd): ?>

            <button type="button"
                data-dialog-open
                aria-haspopup="dialog"
                aria-controls="sport-add"
                class="<?= e($primary) ?> gap-2">

                <i class="fa-solid fa-plus" aria-hidden="true"></i>

                เพิ่มกีฬา

            </button>

        <?php endif; ?>

    </header>

    <?php if ($data['notice'] !== ''): ?>

        <p role="status"
            class="rounded-control bg-success-soft p-3 text-menu text-success">

            <?= e($data['notice']) ?>

        </p>

    <?php endif; ?>

    <?php if ($data['error'] !== '' && !($retry && $canAdd)): ?>

        <div role="alert"
            class="space-y-3 rounded-control bg-warning-soft p-3 text-menu text-warning">

            <p><?= e($data['error']) ?></p>

            <?php if ($data['reload_required']): ?>

                <a href="<?= e($url) ?>"
                    class="<?= e($secondary) ?>">

                    โหลดข้อมูลใหม่

                </a>

            <?php endif; ?>

        </div>

    <?php endif; ?>


    <!-- สรุปข้อมูล -->

    <?php

    $stats = [
        'ชนิดกีฬา' => count(array_unique(
            array_column($sports, 'sport_id')
        )),

        'รายการแข่งขัน' => count($sports),

        'ทีมเข้าร่วม' => array_sum(
            array_column($sports, 'entry_count')
        ),
    ];

    ?>

    <div class="grid grid-cols-3 gap-3">

        <?php foreach ($stats as $label => $value): ?>

            <div class="rounded-card border border-border p-4">

                <p class="text-caption text-muted sm:text-menu">
                    <?= e($label) ?>
                </p>

                <p class="mt-1 text-2xl font-semibold tabular-nums">
                    <?= (int) $value ?>
                </p>

            </div>

        <?php endforeach; ?>

    </div>


    <!-- ค้นหาชนิดกีฬาและรายการแข่งขัน -->

    <form method="get"
        action="tournament-sports.php"
        class="flex flex-wrap items-center gap-2">

        <input type="hidden"
            name="tournament_id"
            value="<?= e($tournamentId) ?>">

        <label class="relative w-full max-w-sm">

            <span class="sr-only">ค้นหากีฬา</span>

            <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-muted"
                aria-hidden="true"></i>

            <input type="search"
                name="q"
                maxlength="160"
                value="<?= e($q) ?>"
                placeholder="ค้นหากีฬาหรือประเภทการแข่งขัน"
                class="<?= e($inputClass) ?> pl-9">

        </label>

        <button type="submit" class="<?= e($secondary) ?>">
            ค้นหา
        </button>

        <?php if ($q !== ''): ?>

            <a href="<?= e($url) ?>"
                class="text-menu text-primary">
                ล้างการค้นหา
            </a>

        <?php endif; ?>

    </form>

    <?php if (!$canEdit && !$data['reload_required']): ?>

        <p class="text-menu text-muted">
            แสดงข้อมูลในโหมดอ่านอย่างเดียว
        </p>

    <?php elseif ($canEdit && $available === []): ?>

        <p class="text-menu text-muted">
            ยังไม่มีกีฬาต้นแบบที่เปิดใช้งาน
        </p>

    <?php endif; ?>


    <!-- Grouped Sports -->

    <div class="space-y-3">

        <?php $groupIndex = 0; ?>

        <?php foreach ($groups as $group): ?>

            <?php

            $eventCount = count($group['events']);

            $teamCount = array_sum(
                array_column($group['events'], 'entry_count')
            );

            ?>

            <details class="group overflow-hidden rounded-card border border-border bg-surface"
                <?= $groupIndex++ === 0 || $q !== '' ? 'open' : '' ?>>

                <summary class="flex min-h-control cursor-pointer list-none items-center gap-3 p-4 hover:bg-background">

                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-control bg-primary-soft text-primary">

                        <i class="fa-solid fa-trophy"
                            aria-hidden="true"></i>

                    </div>

                    <div class="min-w-0 flex-1">

                        <p class="break-words font-semibold">
                            <?= e($group['name']) ?>
                        </p>

                        <p class="text-caption text-muted">

                            <?= $eventCount ?> รายการแข่งขัน
                            · <?= $teamCount ?> ทีมเข้าร่วม

                        </p>

                    </div>

                    <i class="fa-solid fa-chevron-down text-muted transition-transform group-open:rotate-180"
                        aria-hidden="true"></i>

                </summary>


                <div class="border-t border-border">

                    <?php foreach ($group['events'] as $sport): ?>

                        <?php

                        $id = (string) $sport['tournament_sport_id'];

                        $active = (int) $sport['is_active'] === 1;

                        ?>

                        <div class="grid min-w-0 grid-cols-[minmax(0,1fr)_auto] items-center gap-3 border-b border-border px-4 py-3 last:border-b-0 sm:grid-cols-[minmax(0,1fr)_7rem_8rem_3rem]">

                            <div class="min-w-0">

                                <p class="break-words text-menu font-medium">

                                    <?= e($sport['display_name']) ?>

                                </p>

                                <p class="mt-1 break-words text-caption text-muted">

                                    <?= e(
                                        $sport['category_label']
                                            ?? $sport['event_code']
                                    ) ?>

                                    <span class="sm:hidden">
                                        · <?= (int) $sport['entry_count'] ?> ทีม
                                    </span>

                                </p>

                            </div>

                            <div class="hidden text-menu text-body sm:block">

                                <?= (int) $sport['entry_count'] ?> ทีม

                                <p class="text-caption text-muted">

                                    <?= e(
                                        $statusLabels[$sport['competition_status']] ?? ''
                                    ) ?>

                                </p>

                            </div>

                            <div>

                                <span class="inline-flex rounded-control px-2 py-1 text-caption
                                    <?= $active
                                        ? 'bg-success-soft text-success'
                                        : 'bg-background text-muted' ?>">

                                    <?= $active
                                        ? 'เปิดใช้งาน'
                                        : 'ปิดใช้งาน' ?>

                                </span>

                            </div>

                            <?php if ($canManage): ?>

                                <button type="button"
                                    data-dialog-open
                                    aria-haspopup="dialog"
                                    aria-controls="sport-manage-<?= e($id) ?>"
                                    aria-label="<?= e('จัดการ ' . $sport['display_name']) ?>"
                                    class="col-start-2 row-start-2 inline-flex h-11 w-11 items-center justify-center justify-self-end rounded-control hover:bg-nav-hover sm:col-start-auto sm:row-start-auto">

                                    <i class="fa-solid fa-ellipsis"
                                        aria-hidden="true"></i>

                                </button>

                            <?php endif; ?>

                        </div>

                    <?php endforeach; ?>

                </div>

            </details>

        <?php endforeach; ?>

        <?php if ($groups === []): ?>

            <div class="rounded-card border border-border py-14 text-center">

                <i class="fa-solid fa-trophy mb-3 text-2xl text-muted"
                    aria-hidden="true"></i>

                <p class="font-medium">
                    ไม่พบรายการกีฬา
                </p>

                <p class="mt-1 text-caption text-muted">

                    <?= $q !== ''
                        ? 'ลองค้นหาด้วยคำอื่น'
                        : 'เพิ่มรายการกีฬาเพื่อเริ่มจัดการแข่งขัน' ?>

                </p>

            </div>

        <?php endif; ?>

    </div>

</section>

<?php


// ==========================================
// Bulk Create Dialog
// ==========================================

if ($canAdd) {

    $rows = $form['events'] ?? [];

    if ($rows === [] && $retry) {
        $rows = [$form];
    }

    if ($rows === []) {
        $rows = [[]];
    }

    // ใช้โครงสร้างแถวเดียวกันกับรายการที่เพิ่มด้วย JS

    $renderEventRow = static function (
        array $event,
        string $index
    ) use (
        $available,
        $inputClass
    ): void {
?>

        <div data-event-row
            class="space-y-3 rounded-card border border-border p-3">

            <div class="flex items-center justify-between gap-2">

                <p data-row-label class="text-caption font-medium text-muted">
                    รายการแข่งขัน
                </p>

                <button type="button"
                    data-remove-row
                    aria-label="นำรายการนี้ออก"
                    class="inline-flex h-9 w-9 items-center justify-center rounded-control text-danger hover:bg-danger-soft disabled:opacity-30">

                    <i class="fa-solid fa-trash-can"
                        aria-hidden="true"></i>

                </button>

            </div>

            <label class="grid gap-2 text-menu">

                ชนิดกีฬา

                <select name="events[<?= e($index) ?>][sport_id]"
                    data-field="sport_id"
                    required
                    class="<?= e($inputClass) ?>">

                    <option value="">เลือกชนิดกีฬา</option>

                    <?php foreach ($available as $master): ?>

                        <option
                            value="<?= e((string) $master['sport_id']) ?>"
                            data-sport-name="<?= e($master['name_th']) ?>"
                            <?= ($event['sport_id'] ?? '') === (string) $master['sport_id']
                                ? 'selected' : '' ?>>

                            <?= e($master['name_th']) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </label>

            <div class="grid gap-3 sm:grid-cols-2">

                <label class="grid gap-2 text-menu">

                    ประเภทการแข่งขัน

                    <input
                        name="events[<?= e($index) ?>][category_label]"
                        data-field="category_label"
                        maxlength="100"
                        placeholder="เช่น ชาย 7 คน"
                        value="<?= e($event['category_label'] ?? '') ?>"
                        class="<?= e($inputClass) ?>">

                </label>

                <label class="grid gap-2 text-menu">

                    ชื่อรายการแข่งขัน

                    <input
                        name="events[<?= e($index) ?>][display_name]"
                        data-field="display_name"
                        maxlength="160"
                        required
                        value="<?= e($event['display_name'] ?? '') ?>"
                        placeholder="เช่น ฟุตบอลชาย 7 คน"
                        class="<?= e($inputClass) ?>">

                </label>

            </div>

            <details>

                <summary class="cursor-pointer text-caption text-muted">

                    กำหนดรหัสรายการเอง

                </summary>

                <input
                    name="events[<?= e($index) ?>][event_code]"
                    data-field="event_code"
                    aria-label="รหัสรายการกีฬา"
                    maxlength="80"
                    placeholder="เว้นว่างเพื่อสร้างอัตโนมัติ"
                    value="<?= e($event['event_code'] ?? '') ?>"
                    class="<?= e($inputClass) ?> mt-2">

            </details>

        </div>

    <?php
    };

    $dialog = [
        'id' => 'sport-add',
        'title' => 'เพิ่มกีฬาเข้าทัวร์นาเมนท์',
        'size' => 'lg',
        'show_close' => false,
        'open_on_load' => $retry,

        'render' => static function () use (
            $rows,
            $renderEventRow,
            $url,
            $csrf,
            $data,
            $retry,
            $primary,
            $secondary
        ): void {
    ?>

        <form method="post"
            action="<?= e($url) ?>"
            id="sport-bulk-form"
            class="space-y-4">

            <input type="hidden"
                name="action"
                value="create_sports">

            <input type="hidden"
                name="csrf_token"
                value="<?= e($csrf) ?>">

            <input type="hidden"
                name="batch_count"
                value="<?= count($rows) ?>"
                data-batch-count>

            <?php if ($retry): ?>

                <p role="alert"
                    class="rounded-control bg-danger-soft p-3 text-menu text-danger">

                    <?= e($data['error']) ?>

                </p>

            <?php endif; ?>

            <div data-event-rows class="space-y-3">

                <?php foreach ($rows as $i => $event): ?>

                    <?php $renderEventRow(
                        $event,
                        (string) $i
                    ); ?>

                <?php endforeach; ?>

            </div>

            <template data-event-template>

                <?php $renderEventRow([], '__INDEX__'); ?>

            </template>

            <button type="button"
                data-add-row
                class="min-h-control w-full rounded-control border border-dashed border-border text-menu text-primary hover:bg-primary-soft">

                <i class="fa-solid fa-plus"
                    aria-hidden="true"></i>

                เพิ่มรายการแข่งขัน

            </button>

            <div class="flex flex-wrap items-center justify-between gap-3 pt-2">

                <p class="text-caption text-muted"
                    data-event-count
                    aria-live="polite">

                    <?= count($rows) ?> รายการแข่งขัน

                </p>

                <div class="flex gap-2">

                    <button type="button"
                        data-dialog-close
                        class="<?= e($secondary) ?>">

                        ยกเลิก

                    </button>

                    <button type="submit"
                        class="<?= e($primary) ?>">

                        เพิ่มกีฬา

                    </button>

                </div>

            </div>

        </form>

        <?php
        },
    ];

    require BASE_PATH
        . '/app/Views/components/dialog.php';
}


// ==========================================
// Shared Manage / Edit Dialogs
// ==========================================

if ($canManage) {

    foreach ($filtered as $sport) {

        $id = (string) $sport['tournament_sport_id'];
        $active = (int) $sport['is_active'] === 1;
        $preparing = $sport['competition_status'] === 'PREPARING';

        $dialog = [
            'id' => 'sport-manage-' . $id,
            'title' => $sport['display_name'],
            'size' => 'sm',
            'show_close' => true,
            'backdrop_close' => true,
            'render' => static function () use (
                $sport,
                $id,
                $active,
                $preparing,
                $url,
                $csrf,
                $secondary,
                $danger
            ): void {
        ?>

            <div class="grid gap-3">

                <a class="<?= e($secondary) ?>"
                    href="<?= e(
                                'tournament-sport-settings.php?'
                                    . http_build_query([
                                        'tournament_id' =>
                                        (string) $sport['tournament_id'],

                                        'tournament_sport_id' =>
                                        (string) $sport['tournament_sport_id'],
                                    ])
                            ) ?>">

                    ตั้งค่ากติกาและผู้รับผิดชอบ

                </a>

                <?php if ($preparing): ?>

                    <button type="button"
                        data-dialog-open
                        aria-controls="sport-edit-<?= e($id) ?>"
                        class="<?= e($secondary) ?>">

                        แก้ไขรายละเอียด

                    </button>

                <?php endif; ?>

                <form method="post"
                    action="<?= e($url) ?>"
                    data-confirm-title="ยืนยันการเปลี่ยนสถานะ"
                    data-confirm-message="<?= e(
                                                ($active ? 'ปิดใช้งาน ' : 'เปิดใช้งาน ')
                                                    . $sport['display_name']
                                            ) ?>"
                    data-confirm-detail="ข้อมูลการแข่งขันเดิมจะยังคงอยู่"
                    data-confirm-label="ยืนยัน"
                    data-confirm-tone="primary">

                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                    <input type="hidden" name="action" value="update_active_status">
                    <input type="hidden" name="tournament_sport_id" value="<?= e($id) ?>">
                    <input type="hidden" name="expected_active" value="<?= $active ? '1' : '0' ?>">
                    <input type="hidden" name="target_active" value="<?= $active ? '0' : '1' ?>">

                    <button type="submit"
                        class="w-full <?= e($secondary) ?>">
                        <?= $active ? 'ปิดใช้งานกีฬา' : 'เปิดใช้งานกีฬา' ?>
                    </button>

                </form>

                <?php if (!$active && $preparing): ?>

                    <form method="post"
                        action="<?= e($url) ?>"
                        data-confirm-title="นำกีฬาออกจากโครงการ"
                        data-confirm-message="<?= e(
                                                    'ลบ ' . $sport['display_name'] . ' หรือไม่'
                                                ) ?>"
                        data-confirm-detail="การลบรายการนี้ไม่สามารถย้อนกลับได้"
                        data-confirm-label="ลบกีฬา"
                        data-confirm-tone="danger">

                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                        <input type="hidden" name="action" value="remove_sport">
                        <input type="hidden" name="tournament_sport_id" value="<?= e($id) ?>">
                        <input type="hidden" name="expected_event_code"
                            value="<?= e($sport['event_code']) ?>">

                        <button type="submit"
                            class="w-full <?= e($danger) ?>">
                            นำกีฬาออก
                        </button>

                    </form>

                <?php endif; ?>

            </div>

        <?php
            },
        ];

        require BASE_PATH . '/app/Views/components/dialog.php';

        if (!$preparing) {
            continue;
        }

        $dialog = [
            'id' => 'sport-edit-' . $id,
            'title' => 'แก้ไขรายการกีฬา',
            'size' => 'md',
            'show_close' => false,
            'render' => static function () use (
                $id,
                $sport,
                $url,
                $csrf,
                $inputClass,
                $primary,
                $secondary
            ): void {
        ?>

            <form method="post"
                action="<?= e($url) ?>"
                class="space-y-dialog-gap">

                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="update_sport">
                <input type="hidden" name="tournament_sport_id" value="<?= e($id) ?>">

                <input type="hidden" name="expected_event_code"
                    value="<?= e($sport['event_code']) ?>">

                <input type="hidden" name="expected_display_name"
                    value="<?= e($sport['display_name']) ?>">

                <input type="hidden" name="expected_category_label"
                    value="<?= e($sport['category_label'] ?? '') ?>">

                <label class="grid gap-2 text-menu">
                    รหัสรายการกีฬา

                    <input name="event_code"
                        maxlength="80"
                        required
                        value="<?= e($sport['event_code']) ?>"
                        class="<?= e($inputClass) ?>">
                </label>

                <label class="grid gap-2 text-menu">
                    ชื่อรายการกีฬา

                    <input name="display_name"
                        maxlength="160"
                        required
                        value="<?= e($sport['display_name']) ?>"
                        class="<?= e($inputClass) ?>">
                </label>

                <label class="grid gap-2 text-menu">
                    ประเภทการแข่งขัน

                    <input name="category_label"
                        maxlength="100"
                        value="<?= e($sport['category_label'] ?? '') ?>"
                        class="<?= e($inputClass) ?>">
                </label>

                <div class="flex justify-end gap-dialog-action pt-2">

                    <button type="button"
                        data-dialog-open
                        aria-controls="sport-manage-<?= e($id) ?>"
                        class="<?= e($secondary) ?>">
                        ย้อนกลับ
                    </button>

                    <button type="submit"
                        class="<?= e($primary) ?>">
                        บันทึก
                    </button>

                </div>

            </form>

    <?php
            },
        ];

        require BASE_PATH . '/app/Views/components/dialog.php';
    }

    require BASE_PATH . '/app/Views/components/confirm-dialog.php';
}

if ($canAdd || $canManage):

    $version = filemtime(
        BASE_PATH . '/public/assets/js/dialog.js'
    );
    ?>

    <script src="assets/js/dialog.js?v=<?= (int) $version ?>" defer></script>

<?php endif; ?>

<?php if ($canAdd): ?>

    <script src="assets/js/sport-bulk.js?v=<?= (int) filemtime(
        BASE_PATH . '/public/assets/js/sport-bulk.js'
    ) ?>" defer></script>

<?php endif; ?>