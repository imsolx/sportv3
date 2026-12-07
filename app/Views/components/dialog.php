<?php

declare(strict_types=1);

/**
 * หน้าที่: Shared Dialog Component
 * ใช้สร้างหน้าต่าง Modal มาตรฐานร่วมกันทุกโมดูล
 *
 * รองรับ:
 * - ขนาด Small, Medium และ Large
 * - Responsive Layout
 * - SVG Close Button
 * - Accessibility
 * - เนื้อหาและฟอร์มเฉพาะของแต่ละโมดูล
 *
 * @var array $dialog
 */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

// ==========================================
// 1. เตรียมข้อมูล Dialog
// ==========================================

(static function (array $config): void {

    $id = (string) ($config['id'] ?? '');
    $title = (string) ($config['title'] ?? '');
    $description = (string) ($config['description'] ?? '');
    $size = (string) ($config['size'] ?? 'md');
    $renderBody = $config['render'] ?? null;
    $openOnLoad = ($config['open_on_load'] ?? false) === true;

    // แสดงปุ่มกากบาทเฉพาะหน้าต่างที่จำเป็น
    $showClose = ($config['show_close'] ?? true) === true;

    // อนุญาตให้คลิกภายนอกเพื่อปิดเฉพาะหน้าต่างที่กำหนด
    $backdropClose = ($config['backdrop_close'] ?? false) === true;

    // ตรวจสอบข้อมูลที่จำเป็น
    if (
        preg_match('/\A[A-Za-z][A-Za-z0-9_-]*\z/', $id) !== 1
        || trim($title) === ''
        || !is_callable($renderBody)
    ) {
        throw new InvalidArgumentException(
            'Invalid dialog configuration.'
        );
    }

    // ==========================================
    // 2. กำหนดขนาดตาม Design Tokens
    // ==========================================

    $sizeClass = match ($size) {
        'sm' => 'max-w-dialog-sm',
        'md' => 'max-w-dialog-md',
        'lg' => 'max-w-dialog-lg',
        'workspace' => 'max-w-[64rem]',
        default => 'max-w-dialog-md',
    };

?>

    <!-- Shared Native Dialog -->
    <dialog
        id="<?= e($id) ?>"
        data-dialog
        data-dialog-open-on-load="<?= $openOnLoad ? 'true' : 'false' ?>"
        data-dialog-backdrop-close="<?= $backdropClose ? 'true' : 'false' ?>"
        aria-labelledby="<?= e($id) ?>-heading"

        <?php if ($description !== ''): ?>
        aria-describedby="<?= e($id) ?>-description"
        <?php endif; ?>

        class="m-auto
               w-[calc(100%-2rem)]
               max-h-[calc(100dvh-2rem)]
               overflow-y-auto
               rounded-panel
               border border-border
               bg-surface
               p-dialog-mobile
               sm:p-dialog-desktop
               text-left text-foreground
               backdrop:bg-foreground/40
               <?= e($sizeClass) ?>">

        <!-- Dialog Header -->
        <header class="flex items-center justify-between gap-dialog-action">

            <h2
                id="<?= e($id) ?>-heading"
                class="min-w-0 flex-1 wrap-break-word
               text-section-title font-semibold">
                <?= e($title) ?>
            </h2>

            <!-- แสดงปุ่มปิดเมื่อจำเป็น -->
            <?php if ($showClose): ?>

                <button
                    type="button"
                    data-dialog-close
                    aria-label="ปิดหน้าต่าง"

                    class="inline-flex
                   h-10 w-10 shrink-0
                   items-center justify-center
                   rounded-control
                   text-muted
                   transition-colors
                   hover:bg-nav-hover
                   hover:text-foreground
                   focus-visible:outline-2
                   focus-visible:outline-primary">

                    <svg
                        xmlns="http://www.w3.org/2000/svg"
                        width="20"
                        height="20"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        stroke-linecap="round"
                        aria-hidden="true">
                        <path d="M18 6L6 18M6 6l12 12" />
                    </svg>

                </button>

            <?php endif; ?>

        </header>

        <!-- Dialog Description -->
        <?php if ($description !== ''): ?>

            <p
                id="<?= e($id) ?>-description"
                class="mt-2 wrap-break-word text-menu leading-relaxed text-muted">
                <?= e($description) ?>
            </p>

        <?php endif; ?>

        <!-- Dialog Body -->
        <div class="mt-dialog-gap min-w-0">

            <?php $renderBody(); ?>

        </div>

    </dialog>

<?php

})($dialog);
