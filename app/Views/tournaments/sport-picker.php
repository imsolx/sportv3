<?php

declare(strict_types=1);

/**
 * Sport Selection Workspace
 * เลือกหลายชนิดกีฬาและหลายรายการแข่งขัน
 */

/** @var array $available */
/** @var array $sports */
/** @var array $form */
/** @var bool $retry */
/** @var string $url */
/** @var string $csrf */
/** @var array $data */
/** @var string $inputClass */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

$presets = require BASE_PATH
    . '/config/sport-event-presets.php';

$catalog = [];

foreach ($available as $master) {

    $catalog[] = [
        'id' => (string) $master['sport_id'],
        'name' => readable_text((string) $master['name_th']),
        'presets' => $presets[$master['code']] ?? [],
    ];
}

// รายการที่มีอยู่แล้วในโครงการ
$existing = [];

foreach ($sports as $sport) {

    $existing[] = [
        'sport_id' => (string) $sport['sport_id'],
        'display_name' => $sport['display_name'],
        'category_label' => $sport['category_label'] ?? '',
    ];
}

// คืนข้อมูลที่ผู้ใช้เลือกไว้หากบันทึกไม่สำเร็จ
$initial = $form['events'] ?? [];

if ($initial === [] && $retry && !empty($form['sport_id'])) {
    $initial = [$form];
}

$json = static fn(array $value): string =>
json_encode(
    $value,
    JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
);

?>

<form
    id="sport-bulk-form"
    method="post"
    action="<?= e($url) ?>"
    data-catalog="<?= e($json($catalog)) ?>"
    data-existing="<?= e($json($existing)) ?>"
    data-initial="<?= e($json($initial)) ?>"
    class="space-y-4">

    <input type="hidden" name="action" value="create_sports">

    <input type="hidden" name="csrf_token"
        value="<?= e($csrf) ?>">

    <input type="hidden" name="batch_count"
        value="0" data-batch-count>

    <div data-payload></div>

    <?php if ($retry): ?>
        <p role="alert"
            class="rounded-control bg-warning-soft p-3 text-menu text-warning">
            <?= e($data['error']) ?>
        </p>
    <?php endif; ?>

    <p class="text-menu text-muted">
        เลือกชนิดกีฬา แล้วเลือกรายการแข่งขันที่ต้องการ
    </p>

    <!-- Workspace -->
    <div class="grid min-w-0 gap-4 sm:grid-cols-[14rem_minmax(0,1fr)]">

        <!-- ฝั่งซ้าย: คลังชนิดกีฬา -->
        <section class="min-w-0 space-y-2">

            <label class="grid gap-2 text-menu font-medium">

                ชนิดกีฬา

                <input type="search"
                    data-sport-search
                    placeholder="ค้นหากีฬา"
                    class="<?= e($inputClass) ?>">

            </label>

            <div data-sport-list
                class="max-h-[36dvh] space-y-1 overflow-auto"
                aria-label="ชนิดกีฬา">
            </div>

        </section>

        <!-- ฝั่งขวา: ประเภทการแข่งขัน -->
        <section class="min-w-0 space-y-3 sm:border-l sm:border-border sm:pl-4">

            <h3 data-sport-title
                class="text-section-title font-semibold">
                เลือกชนิดกีฬา
            </h3>

            <p class="text-caption text-muted">
                เลือกประเภทที่ต้องการจัดแข่งขัน
            </p>

            <div data-event-options
                class="max-h-[36dvh] space-y-1 overflow-auto">
            </div>

            <!-- ตัวเลือกเฉพาะเมื่อจำเป็น -->
            <details class="rounded-control border border-border p-3">

                <summary class="cursor-pointer text-menu font-medium text-primary">
                    เพิ่มประเภทกำหนดเอง
                </summary>

                <div class="mt-3 space-y-3">

                    <label class="grid gap-2 text-menu">

                        ประเภทการแข่งขัน

                        <input type="text"
                            data-custom-category
                            maxlength="100"
                            placeholder="เช่น ทีมอาวุโส"
                            class="<?= e($inputClass) ?>">

                    </label>

                    <label class="grid gap-2 text-menu">

                        ชื่อรายการเฉพาะ (ไม่บังคับ)

                        <input type="text"
                            data-custom-name
                            maxlength="160"
                            placeholder="ระบบสร้างชื่อให้โดยอัตโนมัติ"
                            class="<?= e($inputClass) ?>">

                    </label>

                    <button type="button"
                        data-add-custom
                        class="<?= e($secondary) ?>">

                        <i class="fa-solid fa-plus mr-2"
                            aria-hidden="true"></i>

                        เพิ่มรายการ

                    </button>

                </div>

            </details>

        </section>

    </div>

    <p data-picker-error
        role="alert"
        hidden
        class="rounded-control bg-warning-soft p-3 text-menu text-warning">
    </p>

    <!-- ตรวจสอบรายการทั้งหมดก่อนบันทึก -->
    <section class="space-y-2 border-t border-border pt-3">

        <h3 class="text-menu font-semibold">
            รายการแข่งขันที่เลือก
        </h3>

        <div data-selected-list
            class="max-h-40 overflow-auto space-y-1"
            aria-label="รายการที่เลือก">
        </div>

    </section>

    <!-- ปุ่มดำเนินการหลัก -->
    <footer class="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-3">

        <p data-event-count
            aria-live="polite"
            class="text-menu text-muted">
            ยังไม่ได้เลือกรายการ
        </p>

        <div class="flex gap-2">

            <button type="button"
                data-dialog-close
                class="<?= e($secondary) ?>">
                ยกเลิก
            </button>

            <button type="submit"
                data-save-sports
                disabled
                class="<?= e($primary) ?> disabled:opacity-40">
                เพิ่มกีฬา
            </button>

        </div>

    </footer>

    <noscript>
        <p class="text-menu text-warning">
            กรุณาเปิด JavaScript เพื่อใช้ตัวเลือกกีฬา
        </p>
    </noscript>

</form>