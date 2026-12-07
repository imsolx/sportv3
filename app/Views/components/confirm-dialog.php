<?php

declare(strict_types=1);

/**
 * หน้าที่: Shared Confirmation Component
 * แสดงหน้าต่างยืนยันคำสั่งตามมาตรฐาน UI กลาง
 *
 * รองรับ:
 * - Primary Action
 * - Warning Action
 * - Danger Action
 *
 * JavaScript เป็นผู้ควบคุมข้อความและคำสั่ง
 * Component นี้ไม่แก้ไขฐานข้อมูลโดยตรง
 */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

(static function (): void {

    $dialog = [

        'id' => 'shared-confirm-dialog',

        'title' => 'ยืนยันการดำเนินการ',

        'size' => 'sm',

        'show_close' => false,

        'render' => static function (): void {

?>

        <!-- Confirmation Content -->
        <div class="space-y-dialog-gap"
            data-confirm-content>

            <!-- Confirmation Message -->
            <div>
                <p
                    id="shared-confirm-message"
                    data-confirm-message
                    class="wrap-break-word text-menu
           leading-relaxed text-foreground">
                    คุณต้องการดำเนินการต่อหรือไม่
                </p>
                <p id="shared-confirm-detail" data-confirm-detail hidden
                    class="mt-1 wrap-break-word text-caption leading-relaxed text-muted"></p>
            </div>

            <!-- Action Buttons -->
            <div class="flex flex-wrap justify-end
            gap-dialog-action pt-1">

                <!-- Cancel Button -->
                <button
                    type="button"
                    data-dialog-close
                    autofocus

                    class="inline-flex min-h-control
                               items-center justify-center
                               rounded-control
                               border border-border
                               bg-surface px-4 py-2
                               text-menu font-medium
                               text-foreground
                               hover:bg-nav-hover
                               focus-visible:outline-2
                               focus-visible:outline-primary">
                    ยกเลิก
                </button>

                <!-- Confirm Button -->
                <button
                    type="button"
                    data-confirm-submit
                    data-tone="primary"
                    aria-describedby="shared-confirm-message shared-confirm-detail"

                    class="inline-flex min-h-control
                               items-center justify-center
                               rounded-control px-4 py-2
                               text-menu font-medium
                               text-white transition-colors

                               data-[tone=primary]:bg-primary
                               data-[tone=primary]:hover:bg-primary-hover

                               data-[tone=warning]:bg-warning
                               data-[tone=warning]:hover:bg-warning/90

                               data-[tone=danger]:bg-danger
                               data-[tone=danger]:hover:bg-danger/90

                               focus-visible:outline-2
                               focus-visible:outline-offset-2
                               focus-visible:outline-primary

                               disabled:cursor-not-allowed
                               disabled:opacity-50">
                    ยืนยัน
                </button>

            </div>

        </div>

<?php

        },

    ];

    require BASE_PATH . '/app/Views/components/dialog.php';
})();
