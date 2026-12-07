<?php

declare(strict_types=1);

/** @var array $data */
/** @var string $formUrl */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

$isAdmin = $data['role_code'] === 'OPERATION_ADMIN';

$canMaster = $data['can_manage_teams'];
$canEntry = $data['can_manage_entries'];

$csrf = ($canMaster || $canEntry) ? csrf_token() : '';

$input = 'min-h-control w-full min-w-0 rounded-control border border-border bg-surface px-3 py-2 text-menu focus-visible:outline-2 focus-visible:outline-primary';

$primary = 'min-h-control rounded-control bg-primary px-4 py-2 text-menu font-medium text-white hover:bg-primary-hover';

$secondary = 'min-h-control rounded-control border border-border px-3 py-2 text-menu hover:bg-nav-hover';

$statusLabels = [
    'REGISTERED' => 'รอยืนยัน',
    'CONFIRMED' => 'ยืนยันแล้ว',
    'WITHDRAWN' => 'ถอนทีม',
    'DISQUALIFIED' => 'ตัดสิทธิ์',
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
$teamFields = static function (
    array $team = []
) use ($input): void {
    ?>

    <div class="grid gap-3 sm:grid-cols-2">

        <label class="grid gap-2 text-menu">
            รหัสทีม
            <input name="code"
                required
                maxlength="40"
                placeholder="CPE"
                value="<?= e($team['code'] ?? '') ?>"
                class="<?= e($input) ?>">
        </label>

        <label class="grid gap-2 text-menu">
            ชื่อทีม
            <input name="name"
                required
                maxlength="160"
                value="<?= e($team['name'] ?? '') ?>"
                class="<?= e($input) ?>">
        </label>

        <label class="grid gap-2 text-menu">
            ชื่อย่อ (ไม่บังคับ)
            <input name="short_name"
                maxlength="40"
                value="<?= e($team['short_name'] ?? '') ?>"
                class="<?= e($input) ?>">
        </label>

        <label class="grid gap-2 text-menu">
            สีประจำทีม (ไม่บังคับ)
            <input name="color_hex"
                maxlength="7"
                placeholder="#2563EB"
                value="<?= e($team['color_hex'] ?? '') ?>"
                class="<?= e($input) ?>">
        </label>

    </div>

<?php
};

// ฟอร์มทีมที่เข้าร่วมกีฬา
$entryFields = static function (
    array $entry = []
) use ($input): void {
?>

    <div class="grid gap-3 sm:grid-cols-2">

        <label class="grid gap-2 text-menu">
            รหัสทีมย่อย

            <input name="entry_code"
                maxlength="40"
                required
                value="<?= e($entry['entry_code'] ?? 'A') ?>"
                class="<?= e($input) ?>">
        </label>

        <label class="grid gap-2 text-menu">
            ชื่อที่ใช้แข่งขัน (ไม่บังคับ)

            <input name="display_name"
                maxlength="160"
                value="<?= e($entry['display_name'] ?? '') ?>"
                class="<?= e($input) ?>">
        </label>

        <label class="grid gap-2 text-menu">
            หมายเลขทีมวาง (ไม่บังคับ)

            <input type="number"
                name="seed_no"
                min="1"
                max="999999"
                value="<?= e((string) ($entry['seed_no'] ?? '')) ?>"
                class="<?= e($input) ?>">
        </label>

    </div>

<?php
};
?>

<section class="min-w-0 space-y-5">

    <header>
        <h1 class="text-page-title font-semibold">
            <?= e($data['title']) ?>
        </h1>
    </header>

    <?php if ($data['notice'] !== ''): ?>

        <p role="status"
            class="rounded-control bg-success-soft p-3 text-success">
            <?= e($data['notice']) ?>
        </p>

    <?php endif; ?>

    <?php if ($data['error'] !== ''): ?>

        <p role="alert"
            class="rounded-control bg-warning-soft p-3 text-warning">
            <?= e($data['error']) ?>
        </p>

    <?php endif; ?>


    <!-- =====================================
         1. ทีมหลัก — Operation Admin
    ====================================== -->

    <?php if ($isAdmin): ?>

        <details class="rounded-card border border-border bg-surface p-4">

            <summary class="cursor-pointer font-semibold">

                ทีมหลักภายในโครงการ
                <span class="ml-2 text-menu font-normal text-muted">
                    <?= count($data['teams']) ?> ทีม
                </span>

            </summary>

            <div class="mt-4 space-y-4">

                <?php if ($canMaster): ?>

                    <button type="button"
                        data-dialog-open
                        aria-haspopup="dialog"
                        aria-controls="team-create"
                        class="<?= e($primary) ?>">
                        เพิ่มทีมหลัก
                    </button>

                <?php endif; ?>

                <?php if ($data['teams'] === []): ?>

                    <p class="py-4 text-menu text-muted">
                        ยังไม่มีทีมหลัก
                    </p>

                <?php endif; ?>

                <?php foreach ($data['teams'] as $team): ?>

                    <?php
                    $teamId = (string) $team['team_id'];
                    $active = (int) $team['is_active'] === 1;
                    ?>

                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-border py-3">

                        <div class="min-w-0">

                            <p class="break-words font-medium">
                                <?= e($team['name']) ?>
                            </p>

                            <p class="text-caption text-muted">
                                <?= e($team['code']) ?>
                                · <?= $active ? 'เปิดใช้งาน' : 'ปิดใช้งาน' ?>
                            </p>

                        </div>

                        <?php if ($canMaster): ?>

                            <div class="flex flex-wrap gap-2">

                                <button type="button"
                                    data-dialog-open
                                    aria-haspopup="dialog"
                                    aria-controls="team-edit-<?= e($teamId) ?>"
                                    class="<?= e($secondary) ?>">
                                    แก้ไข
                                </button>

                                <form method="post"
                                    action="<?= e($formUrl) ?>"
                                    data-confirm-title="เปลี่ยนสถานะทีมหลัก"
                                    data-confirm-message="<?= e($team['name']) ?>"
                                    data-confirm-label="ยืนยัน"
                                    data-confirm-tone="primary">

                                    <?php $hidden([
                                        'action' => 'set_team_active',
                                        'team_id' => $teamId,
                                        'expected_updated_at' => $team['updated_at'],
                                        'is_active' => $active ? '0' : '1',
                                    ]); ?>

                                    <button type="submit"
                                        class="<?= e($secondary) ?>">
                                        <?= $active ? 'ปิดใช้งาน' : 'เปิดใช้งาน' ?>
                                    </button>

                                </form>

                            </div>

                        <?php endif; ?>

                    </div>

                <?php endforeach; ?>

            </div>

        </details>

    <?php endif; ?>


    <!-- =====================================
         2. เลือกกีฬา
    ====================================== -->

    <form method="get"
        action="tournament-teams.php"
        class="flex flex-wrap items-end gap-3">

        <input type="hidden"
            name="tournament_id"
            value="<?= e((string) $data['tournament']['tournament_id']) ?>">

        <label class="grid w-full max-w-sm gap-2 text-menu">

            รายการกีฬา

            <select name="tournament_sport_id"
                required
                class="<?= e($input) ?>">

                <?php if ($data['sports'] === []): ?>
                    <option value="">ยังไม่มีรายการกีฬา</option>
                <?php endif; ?>

                <?php foreach ($data['sports'] as $sport): ?>

                    <?php $id = (string) $sport['tournament_sport_id']; ?>

                    <option value="<?= e($id) ?>"
                        <?= $data['selected_sport_id'] === $id ? 'selected' : '' ?>>

                        <?= e($sport['display_name']) ?>
                        <?= (int) $sport['is_active'] === 0 ? ' (ปิดใช้งาน)' : '' ?>

                    </option>

                <?php endforeach; ?>

            </select>

        </label>

        <?php if ($data['sports'] !== []): ?>

            <button type="submit" class="<?= e($secondary) ?>">
                แสดงทีม
            </button>

        <?php endif; ?>

    </form>


    <!-- =====================================
         3. ทีมที่เข้าร่วมกีฬา
    ====================================== -->

    <section class="space-y-4">

        <div class="flex flex-wrap items-center justify-between gap-3">

            <div>
                <h2 class="text-section-title font-semibold">

                    <?= e(
                        $data['sport']['display_name']
                            ?? 'ทีมที่เข้าร่วมกีฬา'
                    ) ?>

                </h2>

                <p class="text-caption text-muted">
                    <?= count($data['entries']) ?> รายการ
                </p>
            </div>

            <?php if ($canEntry && $activeTeams !== []): ?>

                <button type="button"
                    data-dialog-open
                    aria-haspopup="dialog"
                    aria-controls="entry-create"
                    class="<?= e($primary) ?>">
                    เพิ่มทีมเข้าร่วมกีฬา
                </button>

            <?php endif; ?>

        </div>

        <?php if (!$canEntry): ?>

            <p class="text-menu text-muted">
                ไม่สามารถแก้ไขทีมในสถานะปัจจุบัน
            </p>

        <?php elseif ($activeTeams === []): ?>

            <p class="text-menu text-muted">
                ยังไม่มีทีมหลักที่เปิดใช้งาน
            </p>

        <?php endif; ?>

        <div class="overflow-x-auto rounded-card border border-border"
            tabindex="0"
            aria-label="ทีมที่เข้าร่วมกีฬา">

            <table class="w-full min-w-[36rem] text-left text-menu">

                <thead class="bg-background text-muted">

                    <tr>
                        <th scope="col" class="p-3">ชื่อทีม</th>
                        <th scope="col" class="p-3">รหัส</th>
                        <th scope="col" class="p-3">ทีมวาง</th>
                        <th scope="col" class="p-3">สถานะ</th>

                        <?php if ($canEntry): ?>
                            <th scope="col" class="p-3 text-right">จัดการ</th>
                        <?php endif; ?>
                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($data['entries'] as $entry): ?>

                        <?php
                        $entryId = (string) $entry['entry_id'];
                        $entryName = $entry['display_name']
                            ?? $entry['team_name'];

                        $editable = $canEntry
                            && (int) $entry['in_stage'] === 0
                            && $entry['status'] !== 'DISQUALIFIED';
                        ?>

                        <tr class="border-t border-border">

                            <td class="p-3">
                                <p class="font-medium">
                                    <?= e($entryName) ?>
                                </p>

                                <p class="text-caption text-muted">
                                    <?= e($entry['team_name']) ?>
                                </p>
                            </td>

                            <td class="p-3">
                                <?= e($entry['entry_code']) ?>
                            </td>

                            <td class="p-3">
                                <?= e((string) ($entry['seed_no'] ?? '-')) ?>
                            </td>

                            <td class="p-3">

                                <span class="rounded-control px-2 py-1
                                    <?= $entry['status'] === 'CONFIRMED'
                                        ? 'bg-success-soft text-success'
                                        : 'bg-background text-muted' ?>">

                                    <?= e($statusLabels[$entry['status']]) ?>

                                </span>

                            </td>

                            <?php if ($canEntry): ?>

                                <td class="p-3 text-right">

                                    <?php if ($editable): ?>

                                        <button type="button"
                                            data-dialog-open
                                            aria-haspopup="dialog"
                                            aria-controls="entry-manage-<?= e($entryId) ?>"
                                            class="<?= e($secondary) ?>">

                                            <i class="fa-solid fa-ellipsis"
                                                aria-hidden="true"></i>

                                            <span class="sr-only">
                                                จัดการ <?= e($entryName) ?>
                                            </span>

                                        </button>

                                    <?php else: ?>

                                        <span class="text-caption text-muted">
                                            ล็อกข้อมูล
                                        </span>

                                    <?php endif; ?>

                                </td>

                            <?php endif; ?>

                        </tr>

                    <?php endforeach; ?>

                    <?php if ($data['entries'] === []): ?>

                        <tr>
                            <td colspan="<?= $canEntry ? 5 : 4 ?>"
                                class="p-10 text-center text-muted">
                                ยังไม่มีทีมเข้าร่วมกีฬานี้
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</section>

<?php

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
            'size' => 'lg',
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
                        บันทึก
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
// 5. Dialog เพิ่มทีมเข้าร่วมกีฬา
// ==========================================

if ($canEntry && $activeTeams !== []) {

    $dialog = [
        'id' => 'entry-create',
        'title' => 'เพิ่มทีมเข้าร่วมกีฬา',
        'size' => 'lg',
        'show_close' => false,

        'render' => static function () use (
            $activeTeams,
            $formUrl,
            $hidden,
            $entryFields,
            $input,
            $secondary,
            $primary
        ): void {
        ?>

        <form method="post"
            action="<?= e($formUrl) ?>"
            class="space-y-4">

            <?php $hidden(['action' => 'add_entry']); ?>

            <label class="grid gap-2 text-menu">

                ทีมหลัก

                <select name="team_id"
                    required
                    class="<?= e($input) ?>">

                    <option value="">เลือกทีม</option>

                    <?php foreach ($activeTeams as $team): ?>

                        <option value="<?= e((string) $team['team_id']) ?>">
                            <?= e($team['name']) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </label>

            <?php $entryFields(); ?>

            <div class="flex justify-end gap-2">

                <button type="button"
                    data-dialog-close
                    class="<?= e($secondary) ?>">
                    ยกเลิก
                </button>

                <button type="submit" class="<?= e($primary) ?>">
                    เพิ่มทีม
                </button>

            </div>

        </form>

        <?php
        },
    ];

    require BASE_PATH . '/app/Views/components/dialog.php';
}

// ==========================================
// 6. Dialog จัดการรายการทีมในกีฬา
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

        $dialog = [
            'id' => 'entry-manage-' . $entryId,
            'title' => $entry['display_name'] ?? $entry['team_name'],
            'size' => 'lg',
            'show_close' => true,

            'render' => static function () use (
                $entry,
                $entryId,
                $hidden,
                $entryFields,
                $isAdmin,
                $formUrl,
                $primary,
                $secondary
            ): void {
        ?>

            <div class="space-y-4">

                <?php if (in_array(
                    $entry['status'],
                    ['REGISTERED', 'CONFIRMED'],
                    true
                )): ?>

                    <form method="post"
                        action="<?= e($formUrl) ?>"
                        class="space-y-4">

                        <?php $hidden([
                            'action' => 'update_entry',
                            'entry_id' => $entryId,
                            'expected_updated_at' =>
                            $entry['updated_at'],
                        ]); ?>

                        <?php $entryFields($entry); ?>

                        <div class="flex justify-end">
                            <button type="submit"
                                class="<?= e($primary) ?>">
                                บันทึกรายละเอียด
                            </button>
                        </div>

                    </form>

                <?php endif; ?>

                <div class="grid gap-2">

                    <?php

                    $targets = match ($entry['status']) {

                        'REGISTERED' => [
                            'CONFIRMED' => 'ยืนยันทีม',
                            'WITHDRAWN' => 'ถอนทีม',
                        ],

                        'CONFIRMED' => [
                            'REGISTERED' => 'กลับเป็นรอยืนยัน',
                            'WITHDRAWN' => 'ถอนทีม',
                        ],

                        'WITHDRAWN' => [
                            'REGISTERED' => 'นำทีมกลับเข้าร่วม',
                        ],

                        default => [],
                    };

                    if (
                        $isAdmin
                        && in_array(
                            $entry['status'],
                            ['REGISTERED', 'CONFIRMED'],
                            true
                        )
                    ) {
                        $targets['DISQUALIFIED'] = 'ตัดสิทธิ์ทีม';
                    }

                    foreach ($targets as $target => $label):

                    ?>

                        <form method="post"
                            action="<?= e($formUrl) ?>"
                            data-confirm-title="<?= e($label) ?>"
                            data-confirm-message="ยืนยันการเปลี่ยนสถานะทีมนี้หรือไม่"
                            data-confirm-label="ยืนยัน"
                            data-confirm-tone="<?= in_array(
                                                    $target,
                                                    ['WITHDRAWN', 'DISQUALIFIED'],
                                                    true
                                                ) ? 'danger' : 'primary' ?>">

                            <?php $hidden([
                                'action' => 'set_entry_status',
                                'entry_id' => $entryId,
                                'expected_updated_at' =>
                                $entry['updated_at'],
                                'status' => $target,
                            ]); ?>

                            <button type="submit"
                                class="w-full <?= e($secondary) ?>">
                                <?= e($label) ?>
                            </button>

                        </form>

                    <?php endforeach; ?>

                </div>

            </div>

    <?php
            },
        ];

        require BASE_PATH . '/app/Views/components/dialog.php';
    }
}

if ($canMaster || $canEntry):

    require BASE_PATH . '/app/Views/components/confirm-dialog.php';

    ?>

    <script src="assets/js/dialog.js?v=<?= (int) filemtime(
                                            BASE_PATH . '/public/assets/js/dialog.js'
                                        ) ?>" defer></script>

<?php endif; ?>