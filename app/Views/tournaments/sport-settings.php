<?php

declare(strict_types=1);

use App\Services\TournamentSportSetupService;

/** @var array $data */
/** @var string $url */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

$sport = $data['sport'];
$rules = $data['rules'];
$latest = $rules[0] ?? [];

$canEdit = $data['can_edit'];
$canAdd = $canEdit && (int) $sport['is_active'] === 1;

$csrf = $canEdit ? csrf_token() : '';

$backUrl = 'tournament-sports.php?tournament_id='
    . rawurlencode((string) $sport['tournament_id']);

$input = 'min-h-control w-full rounded-control border border-border bg-surface px-3 py-2 text-menu focus-visible:outline-2 focus-visible:outline-primary';

$primary = 'min-h-control rounded-control bg-primary px-4 py-2 text-menu font-medium text-white hover:bg-primary-hover';

$secondary = 'min-h-control rounded-control border border-border px-3 py-2 text-menu hover:bg-nav-hover';

$modes = TournamentSportSetupService::MODES;
?>

<section class="mx-auto max-w-content min-w-0 space-y-5">

    <a href="<?= e($backUrl) ?>"
        class="inline-flex items-center gap-2 text-menu text-muted">
        <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
        กลับรายการกีฬา
    </a>

    <header>
        <h1 class="text-page-title font-semibold">
            <?= e($sport['display_name']) ?>
        </h1>
        <p class="text-menu text-muted">ตั้งค่ากติกาและผู้รับผิดชอบกีฬา</p>
    </header>

    <?php if ($data['notice'] !== ''): ?>
        <p role="status" class="rounded-control bg-success-soft p-3 text-success">
            <?= e($data['notice']) ?>
        </p>
    <?php endif; ?>

    <?php if ($data['error'] !== ''): ?>
        <p role="alert" class="rounded-control bg-warning-soft p-3 text-warning">
            <?= e($data['error']) ?>
        </p>
    <?php endif; ?>

    <?php if (!$canEdit): ?>
        <p class="text-menu text-muted">แสดงข้อมูลในโหมดอ่านอย่างเดียว</p>
    <?php elseif (!$canAdd): ?>
        <p class="text-menu text-warning">
            เปิดใช้งานกีฬาก่อนเพิ่มผู้รับผิดชอบหรือกติกา
        </p>
    <?php endif; ?>

    <section id="scheduling-defaults" class="space-y-3 rounded-card border border-border bg-surface p-4 sm:p-5">
        <h2 class="text-section-title font-semibold">ค่าเริ่มต้นการจัดตาราง</h2>
        <?php if ($canAdd): ?>
            <form action="<?= e($url) ?>" method="post" class="space-y-3">
                <input type="hidden" name="action" value="save_scheduling_defaults">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="expected_sport_version" value="<?= e($sport['updated_at']) ?>">
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="grid gap-1 text-menu">
                        ระยะเวลาจองต่อแมตช์ (นาที)
                        <input type="number" min="1" max="1440" name="default_match_duration_minutes"
                            value="<?= e((string) ($sport['default_match_duration_minutes'] ?? '')) ?>"
                            placeholder="กรอกตอนจัดตาราง" class="<?= e($input) ?>">
                    </label>
                    <label class="grid gap-1 text-menu">
                        เวลาพักระหว่างแมตช์ (นาที)
                        <input type="number" min="0" max="1440" name="default_match_break_minutes"
                            value="<?= e((string) ($sport['default_match_break_minutes'] ?? '')) ?>"
                            placeholder="0" class="<?= e($input) ?>">
                    </label>
                </div>
                <button type="submit" class="<?= e($primary) ?>">บันทึกค่าเริ่มต้นการจัดตาราง</button>
            </form>
        <?php else: ?>
            <p class="text-menu">ระยะเวลาต่อแมตช์ <?= $sport['default_match_duration_minutes'] === null
                ? 'ยังไม่ได้ตั้ง' : e((string) $sport['default_match_duration_minutes']) . ' นาที' ?>
                · พัก <?= e((string) ($sport['default_match_break_minutes'] ?? 0)) ?> นาที</p>
        <?php endif; ?>
    </section>

    <!-- ผู้รับผิดชอบกีฬา -->

    <section class="space-y-4 rounded-card border border-border bg-surface p-4 sm:p-5">

        <h2 class="text-section-title font-semibold">ผู้รับผิดชอบกีฬา</h2>

        <?php if ($canAdd && $data['managers'] !== []): ?>

            <form method="post" action="<?= e($url) ?>"
                class="flex flex-wrap items-end gap-3">

                <input type="hidden" name="action" value="assign_manager">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">

                <label class="grid flex-1 gap-2 text-menu">
                    เลือกผู้จัดการกีฬา

                    <select name="staff_id" required class="<?= e($input) ?>">

                        <option value="">เลือกทีมงาน</option>

                        <?php foreach ($data['managers'] as $manager): ?>

                            <option value="<?= e((string) $manager['staff_id']) ?>">
                                <?= e($manager['display_name'] . ' — ' . $manager['email']) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>
                </label>

                <button type="submit" class="<?= e($primary) ?>">
                    มอบหมาย
                </button>
            </form>

        <?php endif; ?>

        <?php if ($data['assignments'] === []): ?>

            <p class="py-3 text-menu text-muted">ยังไม่มีผู้รับผิดชอบกีฬา</p>

        <?php endif; ?>

        <?php foreach ($data['assignments'] as $staff): ?>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-border py-3">

                <div class="min-w-0">

                    <p class="wrap-break-word font-medium">
                        <?= e($staff['display_name']) ?>
                    </p>

                    <p class="break-all text-caption text-muted">
                        <?= e($staff['email']) ?>
                    </p>

                </div>

                <?php if ($canEdit): ?>

                    <form method="post"
                        action="<?= e($url) ?>"
                        data-confirm-title="ถอนการมอบหมาย"
                        data-confirm-message="<?= e('ถอน ' . $staff['display_name'] . ' จากกีฬานี้หรือไม่') ?>"
                        data-confirm-label="ถอนการมอบหมาย"
                        data-confirm-tone="danger">

                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                        <input type="hidden" name="action" value="remove_manager">
                        <input type="hidden" name="staff_id"
                            value="<?= e((string) $staff['staff_id']) ?>">

                        <button type="submit"
                            class="min-h-control rounded-control px-3 text-menu text-danger hover:bg-danger-soft">
                            ถอนการมอบหมาย
                        </button>
                    </form>

                <?php endif; ?>

            </div>

        <?php endforeach; ?>

    </section>

    <!-- กติกาการแข่งขัน -->

    <section class="space-y-4 rounded-card border border-border bg-surface p-4 sm:p-5">

        <div class="flex items-center justify-between gap-3">
            <h2 class="text-section-title font-semibold">กติกาการแข่งขัน</h2>

            <?php if ($latest !== []): ?>
                <span class="rounded-control bg-primary-soft px-3 py-1 text-caption text-primary">
                    Version <?= e((string) $latest['version_no']) ?>
                </span>
            <?php endif; ?>
        </div>

        <?php if ($canAdd): ?>

            <form method="post" action="<?= e($url) ?>" class="space-y-4">

                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="create_rule">
                <input type="hidden" name="expected_version"
                    value="<?= e((string) ($latest['version_no'] ?? 0)) ?>">

                <div class="grid gap-4 sm:grid-cols-2">

                    <label class="grid gap-2 text-menu">
                        รูปแบบการนับคะแนน

                        <select name="scoring_mode" class="<?= e($input) ?>">

                            <?php foreach ($modes as $code => $label): ?>

                                <option value="<?= e($code) ?>"
                                    <?= ($latest['scoring_mode'] ?? 'SCORE') === $code ? 'selected' : '' ?>>
                                    <?= e($label . ' (' . $code . ')') ?>
                                </option>

                            <?php endforeach; ?>

                        </select>
                    </label>

                    <label class="grid gap-2 text-menu">
                        หน่วยวัด

                        <input name="measurement_unit"
                            maxlength="24"
                            placeholder="คะแนน / วินาที / เมตร"
                            value="<?= e($latest['measurement_unit'] ?? '') ?>"
                            class="<?= e($input) ?>">
                    </label>

                    <label class="grid gap-2 text-menu">
                        เงื่อนไขการชนะ

                        <select name="lower_is_better" class="<?= e($input) ?>">
                            <option value="0"
                                <?= (int) ($latest['lower_is_better'] ?? 0) === 0 ? 'selected' : '' ?>>
                                ค่ามากกว่าชนะ
                            </option>
                            <option value="1"
                                <?= (int) ($latest['lower_is_better'] ?? 0) === 1 ? 'selected' : '' ?>>
                                ค่าน้อยกว่าชนะ
                            </option>
                        </select>
                    </label>

                    <label class="grid gap-2 text-menu">
                        อนุญาตผลเสมอ

                        <select name="allow_draw" class="<?= e($input) ?>">
                            <option value="0"
                                <?= (int) ($latest['allow_draw'] ?? 0) === 0 ? 'selected' : '' ?>>
                                ไม่อนุญาต
                            </option>
                            <option value="1"
                                <?= (int) ($latest['allow_draw'] ?? 0) === 1 ? 'selected' : '' ?>>
                                อนุญาต
                            </option>
                        </select>
                    </label>

                </div>

                <div class="grid grid-cols-3 gap-3">

                    <?php foreach (
                        [
                            'win_points' => ['ชนะ', '3'],
                            'draw_points' => ['เสมอ', '1'],
                            'loss_points' => ['แพ้', '0'],
                        ] as $field => [$label, $default]
                    ): ?>

                        <label class="grid gap-2 text-menu">

                            แต้ม<?= e($label) ?>

                            <input type="number"
                                name="<?= e($field) ?>"
                                min="0"
                                max="999999999.999"
                                step="0.001"
                                required
                                value="<?= e((string) ($latest[$field] ?? $default)) ?>"
                                class="<?= e($input) ?>">

                        </label>

                    <?php endforeach; ?>

                </div>

                <label class="grid gap-2 text-menu">
                    คะแนนรวมตามอันดับ (ไม่บังคับ)

                    <input name="rank_points"
                        maxlength="500"
                        placeholder="1:10, 2:7, 3:5"
                        value="<?= e($latest['rank_points'] ?? '') ?>"
                        class="<?= e($input) ?>">

                    <span class="text-caption text-muted">
                        รูปแบบ อันดับ:คะแนน เช่น 1:10 หมายถึงอันดับหนึ่งได้รับ 10 คะแนน
                    </span>

                </label>

                <label class="grid gap-2 text-menu">
                    รายละเอียดกติกา

                    <textarea name="rules_text"
                        rows="5"
                        maxlength="4000"
                        class="<?= e($input) ?>"><?= e($latest['rules_text'] ?? '') ?></textarea>
                </label>

                <div class="flex flex-wrap items-center justify-end gap-3">
                    <p class="text-caption text-muted">
                        ระบบจะสร้างเวอร์ชันใหม่โดยเก็บกติกาเดิมไว้
                    </p>
                    <button type="submit" class="<?= e($primary) ?>">
                        บันทึกกติกา
                    </button>
                </div>

            </form>

        <?php elseif ($latest !== []): ?>

            <p><?= e($modes[$latest['scoring_mode']] ?? $latest['scoring_mode']) ?></p>

            <p class="whitespace-pre-wrap text-menu">
                <?= e($latest['rules_text'] ?? '') ?>
            </p>

        <?php else: ?>

            <p class="text-menu text-muted">ยังไม่ได้กำหนดกติกา</p>

        <?php endif; ?>

    </section>

    <!-- ประวัติกติกา -->

    <section class="space-y-3 rounded-card border border-border bg-surface p-4 sm:p-5">

        <h2 class="text-section-title font-semibold">ประวัติกติกา</h2>

        <?php if ($rules === []): ?>

            <p class="text-menu text-muted">ยังไม่มีประวัติกติกา</p>

        <?php endif; ?>

        <?php foreach ($rules as $rule): ?>

            <details class="rounded-control border border-border p-3">

                <summary class="cursor-pointer text-menu font-medium">
                    Version <?= e((string) $rule['version_no']) ?>
                    — <?= e($rule['scoring_mode']) ?>
                </summary>

                <div class="mt-3 space-y-2 text-menu">

                    <p>
                        ชนะ <?= e((string) $rule['win_points']) ?>
                        / เสมอ <?= e((string) $rule['draw_points']) ?>
                        / แพ้ <?= e((string) $rule['loss_points']) ?>
                    </p>

                    <p>
                        <?= (int) $rule['lower_is_better'] === 1
                            ? 'ค่าน้อยกว่าชนะ' : 'ค่ามากกว่าชนะ' ?>
                    </p>

                    <p>
                        <?= (int) $rule['allow_draw'] === 1
                            ? 'อนุญาตผลเสมอ' : 'ไม่อนุญาตผลเสมอ' ?>
                    </p>

                    <p>หน่วยวัด: <?= e($rule['measurement_unit'] ?? '-') ?></p>

                    <p>คะแนนอันดับ: <?= e($rule['rank_points'] ?? '-') ?></p>

                    <p class="whitespace-pre-wrap wrap-break-word">
                        <?= e($rule['rules_text'] ?? '') ?>
                    </p>

                </div>

            </details>

        <?php endforeach; ?>

    </section>

</section>

<?php if ($canEdit): ?>

    <?php require BASE_PATH . '/app/Views/components/confirm-dialog.php'; ?>

    <script src="assets/js/dialog.js?v=<?= (int) filemtime(
                                            BASE_PATH . '/public/assets/js/dialog.js'
                                        ) ?>" defer></script>

<?php endif; ?>
