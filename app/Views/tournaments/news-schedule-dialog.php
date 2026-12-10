<?php

declare(strict_types=1);

/**
 * หน้าที่: แสดงหน้าต่างตั้งเวลาเผยแพร่ข่าว
 *
 * - ใช้ Shared Dialog Component
 * - รับข้อมูลข่าวจาก JavaScript
 * - ส่งเวลาท้องถิ่นไปยัง Publication Endpoint
 */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}


// ==========================================
// 1. Minimum Publication Time
// ==========================================

$minimumScheduleTime =
    (new DateTimeImmutable(
        'now',
        new DateTimeZone('Asia/Bangkok')
    ))
    ->modify('+1 minute')
    ->format('Y-m-d\TH:i');


// ==========================================
// 2. Shared Dialog Configuration
// ==========================================

$dialog = [

    'id' => 'news-schedule-dialog',

    'title' => 'ตั้งเวลาเผยแพร่ข่าว',

    'size' => 'sm',

    'show_close' => false,

    'backdrop_close' => false,

    'render' => static function () use (
        $minimumScheduleTime
    ): void {

?>

    <form
        id="news-schedule-form"
        method="post"
        action="tournament-news-publication.php"
        class="space-y-dialog-gap">

        <!-- Security Fields -->

        <input
            type="hidden"
            name="csrf_token"
            value="<?= e(csrf_token()) ?>">

        <input
            type="hidden"
            name="action"
            value="schedule">

        <input
            type="hidden"
            name="post_id"
            value="">

        <input
            type="hidden"
            name="expected_updated_at"
            value="">


        <!-- Selected News -->

        <div class="space-y-1">

            <p class="text-caption text-muted">

                ข่าวที่ต้องการตั้งเวลา

            </p>

            <p
                data-schedule-post-title
                class="wrap-break-word
                           text-body font-medium">

            </p>

        </div>


        <!-- Publication Date & Time -->

        <div class="space-y-2">

            <label
                for="news-publish-at"
                class="text-body font-medium">

                วันและเวลาเผยแพร่

            </label>

            <input
                id="news-publish-at"
                type="datetime-local"
                name="publish_at_local"

                min="<?= e($minimumScheduleTime) ?>"

                step="60"

                required

                autofocus

                class="min-h-control w-full
                           rounded-control
                           border border-border
                           bg-surface px-3 py-2
                           text-(length:--text-body) text-foreground
                           focus-visible:outline-2
                           focus-visible:outline-primary">

            <p class="text-caption text-muted">

                ระบุวันและเวลาตามเวลาไทย

            </p>

        </div>


        <!-- Publication Information -->

        <div class="flex items-start gap-2
                        rounded-control
                        bg-primary-soft p-3
                        text-caption text-primary">

            <i
                class="fa-solid fa-circle-info mt-1"
                aria-hidden="true">
            </i>

            <p class="leading-relaxed">

                ข่าวจะปรากฏบนเว็บไซต์เมื่อถึง
                วันและเวลาที่กำหนด
                และโครงการอยู่ในสถานะที่เผยแพร่ได้

            </p>

        </div>


        <!-- Dialog Actions -->

        <div class="flex flex-wrap justify-end
                        gap-dialog-action pt-2">

            <button
                type="button"
                data-dialog-close

                class="inline-flex min-h-control
                           items-center justify-center
                           rounded-control
                           border border-border
                           bg-surface px-4 py-2
                           text-body font-medium
                           hover:bg-nav-hover">

                ยกเลิก

            </button>

            <button
                type="submit"
                data-schedule-submit
                disabled

                class="inline-flex min-h-control
                           items-center justify-center
                           gap-2 rounded-control
                           bg-primary px-4 py-2
                           text-(length:--text-body) font-medium
                           text-white
                           hover:bg-primary-hover
                           disabled:cursor-not-allowed
                           disabled:opacity-50">

                บันทึกกำหนดเวลา

            </button>

        </div>

    </form>

<?php
    },

];

require BASE_PATH
    . '/app/Views/components/dialog.php';
