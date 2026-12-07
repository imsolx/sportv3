<?php

declare(strict_types=1);

// แสดงรายการกีฬาและฟอร์มจัดการผ่าน Shared UI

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

$retry = $data['http_status'] === 422
    && ($form['action'] ?? '') === 'create_sport';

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
        || mb_stripos($sport['display_name'], $q, 0, 'UTF-8') !== false
        || mb_stripos($sport['event_code'], $q, 0, 'UTF-8') !== false
);
?>

<section class="min-w-0 space-y-4">

    <div class="flex flex-wrap items-center justify-between gap-3">

        <h1 class="text-page-title font-semibold">
            <?= e($data['title']) ?>
        </h1>

        <?php if ($canAdd): ?>

            <button
                type="button"
                class="<?= e($primary) ?>"
                data-dialog-open
                aria-haspopup="dialog"
                aria-controls="sport-add">
                เพิ่มกีฬา
            </button>

        <?php endif; ?>

    </div>

    <?php if ($data['notice'] !== ''): ?>

        <p role="status"
            class="rounded-control bg-success-soft p-3 text-body text-success">
            <?= e($data['notice']) ?>
        </p>

    <?php endif; ?>

    <?php if ($data['error'] !== '' && !($retry && $canAdd)): ?>

        <div role="alert"
            class="space-y-3 rounded-control bg-warning-soft p-3 text-body text-warning">

            <p><?= e($data['error']) ?></p>

            <?php if ($data['reload_required']): ?>

                <a href="<?= e($url) ?>" class="<?= e($secondary) ?>">
                    โหลดข้อมูลใหม่
                </a>

            <?php endif; ?>

        </div>

    <?php endif; ?>

    <?php if (!$canEdit && !$data['reload_required']): ?>
        <p class="text-menu text-muted">แสดงข้อมูลในโหมดอ่านอย่างเดียว</p>
    <?php elseif ($canEdit && $available === []): ?>
        <p class="text-menu text-muted">ยังไม่มีกีฬาต้นแบบที่เปิดใช้งาน</p>
    <?php endif; ?>

    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">

        <?php
        $activeCount = count(array_filter(
            $sports,
            static fn(array $sport): bool =>
            (int) $sport['is_active'] === 1
        ));

        $stats = [
            'กีฬาทั้งหมด' => count($sports),
            'เปิดใช้งาน' => $activeCount,
            'ปิดใช้งาน' => count($sports) - $activeCount,
        ];
        ?>

        <?php foreach ($stats as $label => $value): ?>

            <div class="rounded-card border border-border bg-surface p-4">
                <p class="text-menu text-muted"><?= e($label) ?></p>
                <p class="mt-1 text-2xl font-semibold"><?= $value ?></p>
            </div>

        <?php endforeach; ?>

    </div>

    <form method="get"
        action="tournament-sports.php"
        class="flex flex-wrap items-end gap-2">

        <input type="hidden"
            name="tournament_id"
            value="<?= e($tournamentId) ?>">

        <label class="grid w-full max-w-sm gap-1 text-menu">

            ค้นหากีฬา

            <input type="search"
                name="q"
                maxlength="160"
                value="<?= e($q) ?>"
                placeholder="ชื่อหรือรหัสรายการกีฬา"
                class="<?= e($inputClass) ?>">
        </label>

        <button class="<?= e($secondary) ?>" type="submit">
            ค้นหา
        </button>

        <?php if ($q !== ''): ?>
            <a class="p-2 text-menu text-primary" href="<?= e($url) ?>">
                ล้างการค้นหา
            </a>
        <?php endif; ?>

    </form>

    <div class="overflow-x-auto rounded-card border border-border"
        tabindex="0"
        aria-label="รายการกีฬา">

        <table class="w-full min-w-[36rem] text-left text-menu">

            <thead class="bg-background text-muted">
                <tr>
                    <th scope="col" class="p-3">รายการกีฬา</th>
                    <th scope="col" class="p-3">การแข่งขัน</th>
                    <th scope="col" class="p-3">สถานะ</th>

                    <?php if ($canManage): ?>
                        <th scope="col" class="p-3 text-right">จัดการ</th>
                    <?php endif; ?>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($filtered as $sport): ?>

                    <?php
                    $id = (string) $sport['tournament_sport_id'];
                    $active = (int) $sport['is_active'] === 1;
                    $preparing = $sport['competition_status'] === 'PREPARING';
                    ?>

                    <tr class="border-t border-border">

                        <td class="p-3">
                            <p class="font-medium">
                                <?= e($sport['display_name']) ?>
                            </p>
                            <p class="text-caption text-muted">
                                <?= e($sport['event_code']) ?>
                            </p>
                        </td>

                        <td class="p-3">
                            <?= e(
                                $statusLabels[$sport['competition_status']]
                                    ?? $sport['competition_status']
                            ) ?>
                        </td>

                        <td class="p-3">

                            <span class="inline-flex rounded-control px-2 py-1
                                <?= $active
                                    ? 'bg-success-soft text-success'
                                    : 'bg-background text-muted' ?>">

                                <?= $active ? 'เปิดใช้งาน' : 'ปิดใช้งาน' ?>

                            </span>

                        </td>

                        <?php if ($canManage): ?>

                            <td class="p-3 text-right">

                                <button
                                    type="button"
                                    class="<?= e($secondary) ?>"
                                    data-dialog-open
                                    aria-haspopup="dialog"
                                    aria-controls="sport-manage-<?= e($id) ?>">
                                    <i class="fa-solid fa-ellipsis" aria-hidden="true"></i>
                                    <span class="sr-only">
                                        จัดการ <?= e($sport['display_name']) ?>
                                    </span>
                                </button>

                            </td>

                        <?php endif; ?>

                    </tr>

                <?php endforeach; ?>

                <?php if ($filtered === []): ?>

                    <tr>
                        <td colspan="<?= $canManage ? 4 : 3 ?>"
                            class="p-10 text-center text-muted">
                            ไม่พบรายการกีฬา
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>
        </table>
    </div>

</section>

<?php

// ==========================================
// Shared Create Dialog
// ==========================================

if ($canAdd) {

    $dialog = [
        'id' => 'sport-add',
        'title' => 'เพิ่มรายการกีฬา',
        'size' => 'md',
        'show_close' => false,
        'open_on_load' => $retry,
        'render' => static function () use (
            $available,
            $form,
            $data,
            $retry,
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

            <input type="hidden" name="action" value="create_sport">
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">

            <?php if ($retry): ?>
                <p role="alert" class="text-menu text-danger">
                    <?= e($data['error']) ?>
                </p>
            <?php endif; ?>

            <label class="grid gap-2 text-menu">
                กีฬาต้นแบบ

                <select name="sport_id"
                    required
                    class="<?= e($inputClass) ?>">

                    <option value="">เลือกชนิดกีฬา</option>

                    <?php foreach ($available as $master): ?>

                        <option
                            value="<?= e((string) $master['sport_id']) ?>"
                            <?= ($form['sport_id'] ?? '') === (string) $master['sport_id'] ? 'selected' : '' ?>>
                            <?= e($master['name_th']) ?>
                        </option>

                    <?php endforeach; ?>

                </select>
            </label>

            <label class="grid gap-2 text-menu">
                รหัสรายการกีฬา

                <input name="event_code"
                    required
                    maxlength="80"
                    value="<?= e($form['event_code'] ?? '') ?>"
                    placeholder="FOOTBALL_MALE"
                    class="<?= e($inputClass) ?>">
            </label>

            <label class="grid gap-2 text-menu">
                ชื่อรายการกีฬา

                <input name="display_name"
                    required
                    maxlength="160"
                    value="<?= e($form['display_name'] ?? '') ?>"
                    placeholder="ฟุตบอลชาย"
                    class="<?= e($inputClass) ?>">
            </label>

            <label class="grid gap-2 text-menu">
                ประเภทการแข่งขัน (ไม่บังคับ)

                <input name="category_label"
                    maxlength="100"
                    value="<?= e($form['category_label'] ?? '') ?>"
                    placeholder="ชาย / หญิง / ทั่วไป"
                    class="<?= e($inputClass) ?>">
            </label>

            <div class="flex justify-end gap-dialog-action pt-2">

                <button type="button"
                    data-dialog-close
                    class="<?= e($secondary) ?>">
                    ยกเลิก
                </button>

                <button type="submit" class="<?= e($primary) ?>">
                    เพิ่มกีฬา
                </button>

            </div>

        </form>

        <?php
        },
    ];

    require BASE_PATH . '/app/Views/components/dialog.php';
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