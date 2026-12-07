<?php

declare(strict_types=1);

/** @var string $formUrl */
/** @var string $csrf */
/** @var array $data */
/** @var Closure(array): string $getEntryName */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

$steps = [
    'รูปแบบและทีม',
    'จัดการแข่งขัน',
    'ตรวจสอบแผน',
];
?>

<form id="competition-wizard"
    method="post"
    action="<?= e($formUrl) ?>"
    class="space-y-5">

    <input type="hidden"
        name="csrf_token"
        value="<?= e($csrf) ?>">

    <input type="hidden"
        name="action"
        value="create_competition_plan">

    <input type="hidden"
        name="expected_rule_id"
        value="<?= e((string) $data['rule']['rule_id']) ?>">

    <input type="hidden"
        name="plan_json"
        value=""
        data-plan-json>

    <input type="hidden"
        name="manual_matches_json"
        value=""
        data-manual-matches-json>

    <!-- Step Indicator -->

    <ol class="grid grid-cols-3 gap-2"
        aria-label="ขั้นตอนการสร้างการแข่งขัน">

        <?php foreach ($steps as $i => $label): ?>

            <li data-step-indicator="<?= $i ?>"
                <?= $i === 0 ? 'aria-current="step"' : '' ?>
                class="border-b-2 border-border pb-3 text-caption text-muted">

                <span class="block font-medium">

                    ขั้นตอน <?= $i + 1 ?>

                </span>

                <span><?= e($label) ?></span>

            </li>

        <?php endforeach; ?>

    </ol>

    <p data-wizard-error
        role="alert"
        tabindex="-1"
        hidden
        class="rounded-control bg-warning-soft p-3 text-menu text-warning">
    </p>

    <!-- ==============================
         STEP 1: Format and Teams
    =============================== -->

    <section data-step-panel="0" class="space-y-5">

        <label class="grid gap-2 text-menu">

            <span class="font-medium">
                ชื่อรอบแข่งขัน
            </span>

            <input name="name"
                required
                maxlength="160"
                placeholder="เช่น รอบแรก"
                class="<?= e($input) ?>">

        </label>

        <fieldset class="space-y-3">

            <legend class="text-menu font-medium">
                รูปแบบการแข่งขัน
            </legend>

            <div class="grid gap-3 sm:grid-cols-2">

                <label class="cursor-pointer">

                    <input type="radio"
                        name="mode"
                        value="LEAGUE"
                        checked
                        class="peer sr-only">

                    <span class="flex h-full gap-3 rounded-card border border-border p-4 peer-checked:border-primary peer-checked:bg-primary-soft peer-focus-visible:outline-2 peer-focus-visible:outline-primary">

                        <i class="fa-solid fa-repeat mt-1 text-primary"
                            aria-hidden="true"></i>

                        <span>

                            <span class="block font-medium">
                                พบกันหมด
                            </span>

                            <span class="mt-1 block text-caption text-muted">
                                ทุกทีมแข่งขันกันหนึ่งครั้ง
                            </span>

                        </span>

                    </span>

                </label>

                <label class="cursor-pointer">

                    <input type="radio"
                        name="mode"
                        value="GROUP"
                        class="peer sr-only">

                    <span class="flex h-full gap-3 rounded-card border border-border p-4 peer-checked:border-primary peer-checked:bg-primary-soft peer-focus-visible:outline-2 peer-focus-visible:outline-primary">

                        <i class="fa-solid fa-table-cells-large mt-1 text-primary"
                            aria-hidden="true"></i>

                        <span>

                            <span class="block font-medium">
                                แบ่งกลุ่ม
                            </span>

                            <span class="mt-1 block text-caption text-muted">
                                แข่งขันแบบพบกันหมดภายในกลุ่ม
                            </span>

                        </span>

                    </span>

                </label>

            </div>

        </fieldset>

        <!-- Team selection -->

        <fieldset class="space-y-3">

            <legend class="text-menu font-medium">
                เลือกทีมแข่งขัน
            </legend>

            <div class="flex flex-wrap items-center justify-between gap-2">

                <p data-team-count
                    class="text-caption text-muted"
                    aria-live="polite">
                    เลือกแล้ว 0 ทีม
                </p>

                <button type="button"
                    data-select-teams
                    class="min-h-10 text-menu font-medium text-primary">
                    เลือกทั้งหมด
                </button>

            </div>

            <div class="max-h-[32dvh] overflow-y-auto rounded-card border border-border">

                <?php foreach ($data['entries'] as $entry): ?>

                    <label class="flex min-h-control cursor-pointer items-center gap-3 border-b border-border px-4 py-3 text-menu last:border-b-0 hover:bg-background">

                        <input type="checkbox"
                            data-team-option
                            data-team-id="<?= e((string) $entry['team_id']) ?>"
                            data-team-name="<?= e($getEntryName($entry)) ?>"
                            value="<?= e((string) $entry['entry_id']) ?>"
                            class="h-5 w-5 shrink-0 accent-primary">

                        <span class="min-w-0 wrap-break-word">
                            <?= e($getEntryName($entry)) ?>
                        </span>

                    </label>

                <?php endforeach; ?>

            </div>

            <p class="text-caption text-muted">
                เลือกได้สูงสุด 32 ทีมต่อรอบ
            </p>

        </fieldset>

    </section>


    <!-- ==============================
         STEP 2: Draw Configuration
    =============================== -->

    <section data-step-panel="1"
        hidden
        class="space-y-4">

        <div class="grid gap-4 sm:grid-cols-2">

            <label data-group-control
                class="grid gap-2 text-menu">

                จำนวนกลุ่ม

                <select data-group-count
                    class="<?= e($input) ?>">
                </select>

            </label>

            <label class="grid gap-2 text-menu">

                วิธีจัดกลุ่มทีม

                <select data-draw-method
                    class="<?= e($input) ?>">

                    <option value="AUTO">
                        จัดอัตโนมัติ
                    </option>

                    <option value="RANDOM">
                        สุ่มจับฉลาก
                    </option>

                    <option value="MANUAL">
                        แบ่งกลุ่มด้วยตนเอง
                    </option>

                </select>

            </label>

        </div>

        <p data-method-description
            class="text-caption text-muted">
        </p>

        <button type="button"
            data-redraw
            hidden
            class="<?= e($secondary) ?> gap-2">

            <i class="fa-solid fa-shuffle"
                aria-hidden="true"></i>

            สุ่มใหม่

        </button>

        <div data-group-preview
            class="max-h-[42dvh] overflow-auto space-y-3">
        </div>

        <!-- Match Pairing Configuration -->

        <div class="space-y-4 border-t border-border pt-4">

            <label class="grid gap-2 text-menu">

                <span class="font-medium">
                    วิธีจัดคู่แข่งขัน
                </span>

                <select name="pairing_method"
                    data-pairing-method
                    class="<?= e($input) ?>">

                    <option value="AUTO">
                        จัดคู่แข่งขันอัตโนมัติ
                    </option>

                    <option value="MANUAL">
                        กำหนดคู่แข่งขันเอง
                    </option>

                </select>

            </label>

            <div data-manual-pairing
                hidden
                class="space-y-4">

                <div class="grid gap-3 sm:grid-cols-2">

                    <label class="grid gap-2 text-menu">

                        กลุ่มการแข่งขัน

                        <select data-pair-group
                            class="<?= e($input) ?>">
                        </select>

                    </label>

                    <label class="grid gap-2 text-menu">

                        รอบแข่งขัน

                        <input type="number"
                            data-pair-round
                            min="1"
                            value="1"
                            class="<?= e($input) ?>">

                    </label>

                </div>

                <div class="grid gap-3 sm:grid-cols-2">

                    <label class="grid gap-2 text-menu">

                        ทีมที่ 1

                        <select data-pair-a
                            class="<?= e($input) ?>">
                        </select>

                    </label>

                    <label class="grid gap-2 text-menu">

                        ทีมที่ 2

                        <select data-pair-b
                            class="<?= e($input) ?>">
                        </select>

                    </label>

                </div>

                <div class="flex flex-wrap justify-end gap-2">

                    <button type="button"
                        data-pair-fill
                        class="<?= e($secondary) ?>">
                        สร้างคู่ทั้งหมดอัตโนมัติ
                    </button>

                    <button type="button"
                        data-pair-add
                        class="<?= e($primary) ?>">

                        <i class="fa-solid fa-plus"
                            aria-hidden="true"></i>

                        เพิ่มคู่แข่งขัน

                    </button>

                </div>

                <p class="text-caption text-muted">
                    หากเปลี่ยนสมาชิกหรือลำดับทีมในกลุ่ม
                    คู่ที่กำหนดไว้จะถูกเริ่มใหม่
                </p>

                <div class="flex flex-wrap items-center justify-between gap-2">

                    <p data-pair-summary
                        aria-live="polite"
                        class="text-menu font-medium">
                    </p>

                    <button type="button"
                        data-pair-clear
                        class="text-menu text-danger">
                        ล้างคู่ในกลุ่มนี้
                    </button>

                </div>

                <div data-pair-list
                    class="max-h-64 overflow-auto rounded-card border border-border">
                </div>

            </div>

        </div>


    </section>


    <!-- ==============================
         STEP 3: Preview
    =============================== -->

    <section data-step-panel="2"
        hidden
        class="space-y-4">

        <div class="rounded-card border border-border p-4">

            <h3 data-preview-title
                class="text-section-title font-semibold">
            </h3>

            <p data-preview-summary
                class="mt-2 text-menu text-muted">
            </p>

            <p class="mt-1 text-caption text-muted">
                กติกา Version
                <?= e((string) $data['rule']['version_no']) ?>
                · <?= e($data['rule']['scoring_mode']) ?>
            </p>

        </div>

        <div class="max-h-[42dvh] overflow-auto rounded-card border border-border"
            tabindex="0"
            aria-label="ตัวอย่างคู่แข่งขัน">

            <table class="w-full min-w-120 text-left text-menu">

                <thead class="sticky top-0 bg-background text-muted">
                    <tr>
                        <th scope="col" class="p-3">กลุ่ม</th>
                        <th scope="col" class="p-3">รอบ</th>
                        <th scope="col" class="p-3">คู่แข่งขัน</th>
                    </tr>
                </thead>

                <tbody data-match-preview></tbody>

            </table>

        </div>

        <p class="text-caption text-muted">
            เมื่อยืนยัน ระบบจะสร้างรอบและคู่แข่งขันทั้งหมด
            โดยยังไม่กำหนดวันเวลาและสนามแข่งขัน
        </p>

    </section>


    <!-- Wizard Actions -->

    <footer class="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4">

        <button type="button"
            data-dialog-close
            data-wizard-cancel
            class="<?= e($secondary) ?>">
            ยกเลิก
        </button>

        <div class="ml-auto flex gap-2">

            <button type="button"
                data-wizard-back
                hidden
                class="<?= e($secondary) ?>">
                ย้อนกลับ
            </button>

            <button type="button"
                data-wizard-next
                disabled
                class="<?= e($primary) ?> disabled:opacity-40">
                ถัดไป
            </button>

            <button type="submit"
                data-wizard-save
                hidden
                disabled
                class="<?= e($primary) ?> disabled:opacity-40">
                ยืนยันสร้างการแข่งขัน
            </button>

        </div>

    </footer>

    <noscript>

        <p class="text-menu text-warning">
            กรุณาเปิด JavaScript เพื่อจัดการแข่งขัน
        </p>

    </noscript>

</form>