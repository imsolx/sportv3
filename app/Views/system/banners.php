<?php

declare(strict_types=1);

use App\Services\CmsBannerService;
use App\Services\MediaUploadService;

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

$token = e(csrf_token());
$statuses = [
    'INACTIVE' => ['ปิดเผยแพร่', 'bg-nav-hover text-muted'],
    'SCHEDULED' => ['ตั้งเวลา', 'bg-blue-50 text-blue-800'],
    'PUBLISHED' => ['เผยแพร่แล้ว', 'bg-green-50 text-green-800'],
    'EXPIRED' => ['หมดเวลา', 'bg-amber-50 text-amber-900'],
];
$buttonClass = 'inline-flex min-h-10 items-center justify-center rounded-control px-4 py-2 text-sm font-medium focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
$primaryClass = $buttonClass . ' bg-primary text-white hover:opacity-90';
$fieldClass = 'mt-1 block w-full min-w-0 rounded-control border border-border bg-surface px-3 py-2 text-foreground focus-visible:outline-2 focus-visible:outline-primary';
$formatTime = static fn (?string $value): string => $value === null ? 'ไม่กำหนด' : str_replace('T', ' ', CmsBannerService::localTime($value));
$json = static fn (array $value): string => e(json_encode($value, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
?>
<div class="flex flex-wrap items-center justify-between gap-4">
    <div>
        <h1 class="text-2xl font-semibold sm:text-3xl">จัดการแบนเนอร์</h1>
        <p class="mt-1 text-sm text-muted">แบนเนอร์หน้าแรกจะแสดงสูงสุด 8 รายการตามลำดับที่กำหนด</p>
    </div>
    <button type="button" class="<?= $primaryClass ?>" aria-haspopup="dialog" aria-controls="banner-editor"
        data-dialog-open data-banner-editor data-banner-values="<?= $json(['action' => 'create', 'sort_order' => '0']) ?>">
        เพิ่มแบนเนอร์
    </button>
</div>

<?php if (is_string($notice)): ?>
    <p role="status" class="mt-5 rounded-control bg-green-50 px-4 py-3 text-green-800"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($error !== null): ?>
    <p role="alert" class="mt-5 rounded-control bg-red-50 px-4 py-3 text-red-800"><?= e($error) ?></p>
<?php endif; ?>

<section class="mt-6 rounded-panel border border-border bg-surface" aria-label="รายการแบนเนอร์">
    <?php if ($banners === []): ?>
        <div class="px-4 py-12 text-center">
            <p class="font-medium">ยังไม่มีแบนเนอร์</p>
            <p class="mt-1 text-sm text-muted">เมื่อเพิ่มภาพแล้ว แบนเนอร์จะแสดงในรายการนี้</p>
        </div>
    <?php else: ?>
        <div class="hidden grid-cols-[minmax(0,2fr)_5rem_8rem_minmax(0,1.4fr)_3rem] gap-4 border-b border-border px-5 py-3 text-sm text-muted md:grid" aria-hidden="true">
            <span>แบนเนอร์</span><span>ลำดับ</span><span>สถานะ</span><span>เวลาเผยแพร่ (กรุงเทพฯ)</span><span></span>
        </div>
        <ul class="divide-y divide-border">
            <?php foreach ($banners as $banner): ?>
                <?php
                $id = (string) $banner['banner_id'];
                $revision = (string) $banner['revision'];
                $active = (bool) $banner['is_active'];
                $status = $banner['publication_status'];
                [$statusLabel, $statusClass] = $statuses[$status];
                $preview = 'system-banner-preview.php?id=' . $id . '&v=' . $revision;
                $edit = [
                    'action' => 'edit', 'banner_id' => $id, 'revision' => $revision,
                    'title' => $banner['title'], 'alt_text' => $banner['display_alt'] ?? '',
                    'target_url' => $banner['target_url'] ?? '', 'sort_order' => (string) $banner['sort_order'],
                    'starts_at' => CmsBannerService::localTime($banner['starts_at']),
                    'ends_at' => CmsBannerService::localTime($banner['ends_at']),
                ];
                ?>
                <li class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-2 px-4 py-4 md:grid-cols-[minmax(0,2fr)_5rem_8rem_minmax(0,1.4fr)_3rem] md:px-5">
                    <div class="flex min-w-0 items-center gap-3">
                        <div class="aspect-video w-20 shrink-0 overflow-hidden rounded-control bg-nav-hover">
                            <img src="<?= e($preview) ?>" alt="" loading="lazy" class="h-full w-full object-cover" data-banner-image>
                        </div>
                        <p class="min-w-0 wrap-break-word font-medium"><?= e($banner['title']) ?></p>
                    </div>
                    <p class="col-start-1 row-start-2 text-sm md:col-start-2 md:row-start-1"><span class="md:sr-only">ลำดับ </span><?= e((string) $banner['sort_order']) ?></p>
                    <p class="col-start-1 row-start-3 md:col-start-3 md:row-start-1">
                        <span class="inline-flex rounded-full px-2 py-1 text-xs <?= $statusClass ?>" title="<?= e($status) ?>"><?= e($statusLabel) ?><span class="sr-only"> <?= e($status) ?></span></span>
                    </p>
                    <div class="col-start-1 row-start-4 wrap-break-word text-xs leading-5 text-muted md:col-start-4 md:row-start-1">
                        <p>เริ่ม <?= e($formatTime($banner['starts_at'])) ?></p>
                        <p>สิ้นสุด <?= e($formatTime($banner['ends_at'])) ?></p>
                    </div>
                    <details class="relative col-start-2 row-start-1 md:col-start-5" data-banner-menu>
                        <summary class="flex h-10 w-10 cursor-pointer list-none items-center justify-center rounded-control text-xl hover:bg-nav-hover focus-visible:outline-2 focus-visible:outline-primary"
                            aria-label="ตัวเลือกสำหรับ <?= e($banner['title']) ?>"><span aria-hidden="true">⋯</span></summary>
                        <div class="absolute end-0 z-10 mt-1 grid w-44 rounded-control border border-border bg-surface p-1 text-sm shadow">
                            <a href="<?= e($preview) ?>" class="rounded-control px-3 py-2 hover:bg-nav-hover">ดูภาพเต็ม</a>
                            <button type="button" class="rounded-control px-3 py-2 text-left hover:bg-nav-hover" aria-haspopup="dialog" aria-controls="banner-editor"
                                data-dialog-open data-banner-editor data-banner-values="<?= $json($edit) ?>">แก้ไขแบนเนอร์</button>
                            <form method="post" data-confirm-message="<?= $active ? 'ปิดเผยแพร่แบนเนอร์นี้หรือไม่' : 'เปิดเผยแพร่แบนเนอร์นี้ตามช่วงเวลาที่กำหนดหรือไม่' ?>">
                                <input type="hidden" name="csrf_token" value="<?= $token ?>">
                                <input type="hidden" name="action" value="visibility">
                                <input type="hidden" name="banner_id" value="<?= e($id) ?>">
                                <input type="hidden" name="revision" value="<?= e($revision) ?>">
                                <input type="hidden" name="is_active" value="<?= $active ? '0' : '1' ?>">
                                <button type="submit" class="w-full rounded-control px-3 py-2 text-left hover:bg-nav-hover"><?= $active ? 'ปิดเผยแพร่' : 'เปิดเผยแพร่' ?></button>
                            </form>
                        </div>
                    </details>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<?php
$dialog = [
    'id' => 'banner-editor', 'title' => 'เพิ่มแบนเนอร์', 'size' => 'lg', 'show_close' => false,
    'render' => static function () use ($token, $fieldClass, $primaryClass, $buttonClass, $retry, $json, $error): void {
        ?>
        <form method="post" enctype="multipart/form-data" class="grid gap-4" data-banner-form
            data-image-width="<?= MediaUploadService::BANNER_WIDTH ?>" data-image-height="<?= MediaUploadService::BANNER_HEIGHT ?>"
            <?php if ($retry !== null): ?> data-banner-retry="<?= $json($retry) ?>"<?php endif; ?>>
            <input type="hidden" name="csrf_token" value="<?= $token ?>">
            <input type="hidden" name="action">
            <input type="hidden" name="banner_id">
            <input type="hidden" name="revision">
            <input type="hidden" name="image_acknowledged" value="0">
            <?php if ($retry !== null): ?>
                <p data-banner-form-error class="rounded-control bg-red-50 px-3 py-2 text-sm text-red-800"><?= e($error) ?> หากเลือกภาพไว้ กรุณาเลือกอีกครั้ง</p>
            <?php endif; ?>
            <label class="block text-sm font-medium">หัวข้อ
                <input class="<?= $fieldClass ?>" name="title" maxlength="160" required autofocus>
            </label>
            <label class="block text-sm font-medium">คำอธิบายภาพ (Alt Text)
                <input class="<?= $fieldClass ?>" name="alt_text" maxlength="255" required>
            </label>
            <label class="block text-sm font-medium">ลิงก์ปลายทาง (ไม่บังคับ)
                <input class="<?= $fieldClass ?>" name="target_url" maxlength="2048" placeholder="https://…" spellcheck="false">
            </label>
            <label class="block text-sm font-medium">ลำดับการแสดงผล
                <input class="<?= $fieldClass ?>" type="number" name="sort_order" min="0" max="4294967295" step="1" required>
            </label>
            <fieldset>
                <legend class="text-sm font-medium">ช่วงเผยแพร่ (เวลา Asia/Bangkok)</legend>
                <div class="mt-2 grid gap-3 sm:grid-cols-2">
                    <label class="text-sm">เริ่มเผยแพร่ <input class="<?= $fieldClass ?>" type="datetime-local" name="starts_at" step="1"></label>
                    <label class="text-sm">สิ้นสุดเผยแพร่ <input class="<?= $fieldClass ?>" type="datetime-local" name="ends_at" step="1"></label>
                </div>
            </fieldset>
            <label class="block text-sm font-medium">ภาพแบนเนอร์
                <input class="<?= $fieldClass ?>" type="file" name="image" accept="image/jpeg,image/png,image/webp" aria-describedby="banner-image-help">
            </label>
            <p id="banner-image-help" class="text-xs text-muted">JPG, PNG หรือ WebP สูงสุด 5 MB แนะนำ <?= MediaUploadService::BANNER_WIDTH ?> × <?= MediaUploadService::BANNER_HEIGHT ?> พิกเซล ตัวอย่างแสดงภาพที่ครอปเต็มกรอบ 16:9 เหมือนหน้าแรก</p>
            <img alt="ภาพตัวอย่างแบนเนอร์ในกรอบ 16:9" class="aspect-video w-full max-w-xs rounded-control bg-nav-hover object-cover" data-banner-preview data-banner-image hidden>
            <div class="flex justify-end gap-2">
                <button type="button" class="<?= $buttonClass ?> border border-border" data-dialog-close>ยกเลิก</button>
                <button type="submit" class="<?= $primaryClass ?>">บันทึกแบนเนอร์</button>
            </div>
        </form>
        <?php
    },
];
require BASE_PATH . '/app/Views/components/dialog.php';

$dialog = [
    'id' => 'banner-image-confirm',
    'title' => 'ใช้ภาพขนาดนี้ไหม?',
    'description' => 'กรอบ 16:9 อาจตัดขอบภาพหรือทำให้ความคมชัดลดลง',
    'size' => 'sm',
    'show_close' => false,
    'render' => static function () use ($buttonClass, $primaryClass): void {
        ?>
        <div class="flex flex-wrap justify-end gap-2">
            <button type="button" class="<?= $buttonClass ?> border border-border" data-dialog-close autofocus>กลับไปแก้ไข</button>
            <button type="button" class="<?= $primaryClass ?>" data-banner-confirm-image>ยอมรับและบันทึก</button>
        </div>
        <?php
    },
];
require BASE_PATH . '/app/Views/components/dialog.php';
require BASE_PATH . '/app/Views/components/confirm-dialog.php';
