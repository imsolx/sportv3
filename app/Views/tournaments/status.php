<?php

declare(strict_types=1);

/**
 * Tournament Status Management View
 *
 * หน้าที่:
 * - แสดงสถานะปัจจุบันของทัวร์นาเมนท์
 * - แสดงคำสั่งเปลี่ยนสถานะที่ได้รับอนุญาต
 * - แสดงฟอร์มยืนยันการเปลี่ยนสถานะ
 * - จัดการการแสดงผล Validation และ Conflict
 */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}


// ==========================================
// 1. Prepare View Data
// ==========================================

$tournament = $data['tournament'] ?? null;
$form = $data['form'] ?? [];
$error = (string) ($data['error'] ?? '');
$httpStatus = (int) ($data['http_status'] ?? 500);
$conflict = ($data['conflict'] ?? false) === true;


// ==========================================
// 2. Status Action Labels
// ==========================================

$labels = [
    'DRAFT' => 'ฉบับร่าง',
    'PUBLISHED' => 'เผยแพร่แล้ว',
    'ONGOING' => 'กำลังแข่งขัน',
    'COMPLETED' => 'เสร็จสิ้น',
    'CANCELLED' => 'ยกเลิก',
    'ARCHIVED' => 'เก็บประวัติ',
];

$actions = [
    'PUBLISHED' => 'เผยแพร่ทัวร์นาเมนท์',
    'ONGOING' => 'เริ่มการแข่งขัน',
    'COMPLETED' => 'สิ้นสุดการแข่งขัน',
    'CANCELLED' => 'ยกเลิกทัวร์นาเมนท์',
    'ARCHIVED' => 'เก็บประวัติทัวร์นาเมนท์',
];


// ==========================================
// 3. Tournament Context
// ==========================================

$hasTournament = is_array($tournament)
    && in_array($httpStatus, [200, 409, 422], true);

$id = $hasTournament
    ? (string) $tournament['tournament_id']
    : '';

$current = $hasTournament
    ? (string) $tournament['status']
    : '';

$statusPresentation =
    \App\Presenters\TournamentStatusPresenter::forStatus(
        $current
    );


// ==========================================
// 4. Status Revision Validation
// ==========================================

$revision = $form['status_revision'] ?? '';

$revisionValid = is_string($revision)

    && preg_match(
        '/\A[1-9][0-9]{0,19}\z/',
        $revision
    ) === 1

    && (
        strlen($revision) < 20

        || strcmp(
            $revision,
            '18446744073709551615'
        ) <= 0
    )

    && $revision === (
        $tournament['status_revision'] ?? null
    );


// ==========================================
// 5. Form Permission
// ==========================================

$showForm = $hasTournament

    && !$conflict

    && $revisionValid

    && ($data['can_edit'] ?? false) === true

    && in_array(
        $httpStatus,
        [200, 422],
        true
    );

$allowed = $showForm

    ? array_values(array_intersect(
        ['CANCELLED', 'ARCHIVED'],
        $data['allowed_targets'] ?? []
    ))

    : [];

$blocked = $hasTournament

    ? array_values(array_intersect(
        ['PUBLISHED', 'ONGOING', 'COMPLETED'],
        $data['blocked_targets'] ?? []
    ))

    : [];


// ==========================================
// 6. URLs & UI Configuration
// ==========================================

$managementUrl =
    'tournament-management.php?tournament_id='
    . rawurlencode($id);

$statusUrl =
    'tournament-status.php?tournament_id='
    . rawurlencode($id);

$buttonClass =
    'inline-flex min-h-10 items-center '
    . 'justify-center gap-2 rounded-control '
    . 'border px-3 text-menu font-medium '
    . 'focus-visible:outline-2 '
    . 'focus-visible:outline-primary';

$selected = $form['target_status'] ?? '';

$reason = is_string($form['reason'] ?? null)
    ? $form['reason']
    : '';

?>

<!-- 7. Page Container -->

<div class="mx-auto w-full max-w-3xl space-y-4">

    <!-- Back Navigation -->

    <a href="<?= e($hasTournament ? $managementUrl : 'tournaments.php') ?>"
        class="inline-flex items-center gap-2 text-menu font-medium text-muted hover:text-foreground">

        <i class="fa-solid fa-arrow-left"
            aria-hidden="true"></i>

        <?= $hasTournament
            ? 'จัดการทัวร์นาเมนท์'
            : 'โครงการของคุณ' ?>

    </a>


    <!-- Page Heading -->

    <h1 class="text-page-title font-semibold text-foreground">
        จัดการสถานะทัวร์นาเมนท์
    </h1>


    <!-- Error Message -->

    <?php if ($error !== ''): ?>

        <div role="alert"
            class="rounded-control border border-red-300 bg-red-50 p-3 text-menu text-red-800">

            <?= e($error) ?>

        </div>

    <?php endif; ?>


    <!-- Access Protection -->

    <?php if (!$hasTournament): ?>

        <p class="text-menu text-muted">
            ไม่สามารถแสดงข้อมูลโครงการได้
        </p>

</div>

<?php return; ?>

<?php endif; ?>


<!-- 8. Tournament Status Card -->

<section class="min-w-0 rounded-xl border border-border bg-surface p-4 sm:p-5">

    <h2 class="break-words text-base font-semibold text-foreground">

        <?= e((string) $tournament['name']) ?>

    </h2>


    <!-- Current Status -->

    <div class="mt-3 space-y-1">

        <p class="text-caption text-muted">

            สถานะปัจจุบัน

        </p>

        <div class="flex items-center gap-2
                text-menu font-semibold
                text-foreground">

            <span
                data-status-indicator

                class="h-2 w-2 shrink-0 rounded-full
                   <?= e(
                        $statusPresentation['dot_class']
                    ) ?>"

                aria-hidden="true">

            </span>

            <span data-current-status="<?= e($current) ?>">

                <?= e($statusPresentation['label']) ?>

            </span>

        </div>

    </div>

    <!-- 9. Available Actions -->

    <div class="mt-4 space-y-3 border-t border-border pt-4">

        <h3 class="flex items-center gap-2 text-menu font-semibold text-foreground">

            <i class="fa-solid fa-list-check"
                aria-hidden="true"></i>

            การดำเนินการ

        </h3>


        <!-- Conflict Protection -->

        <?php if (
            $conflict
            || ($httpStatus === 422 && !$showForm)
        ): ?>

            <p class="text-menu text-muted">

                กรุณาโหลดข้อมูลล่าสุดก่อนดำเนินการอีกครั้ง

            </p>

            <a data-status-reload
                href="<?= e($statusUrl) ?>"
                class="<?= e($buttonClass) ?> border-border text-foreground">

                โหลดข้อมูลล่าสุด

            </a>

        <?php else: ?>


            <!-- Blocked Actions -->

            <?php foreach ($blocked as $target): ?>

                <div class="space-y-1">

                    <button type="button"
                        disabled
                        data-blocked-target="<?= e($target) ?>"
                        class="<?= e($buttonClass) ?> cursor-not-allowed border-border text-muted opacity-60">

                        <?= e($actions[$target]) ?>

                        <i class="fa-solid fa-lock"
                            aria-hidden="true"></i>

                    </button>

                    <p class="text-caption text-muted">

                        ยังไม่สามารถตรวจสอบความพร้อมของโครงการได้

                    </p>

                </div>

            <?php endforeach; ?>


            <!-- Read-only Status -->

            <?php if (
                $allowed === []
                && $blocked === []
            ): ?>

                <p class="text-menu text-muted"
                    data-status-readonly>

                    ไม่มีคำสั่งเปลี่ยนสถานะที่สามารถดำเนินการได้

                </p>

            <?php endif; ?>


            <!-- 10. Status Transition Forms -->

            <?php foreach ($allowed as $target): ?>

                <?php
                $cancel = $target === 'CANCELLED';
                ?>

                <details class="min-w-0"
                    <?= $httpStatus === 422
                        && $selected === $target
                        ? 'open'
                        : '' ?>>

                    <!-- Action Button -->

                    <summary class="<?= e($buttonClass) ?> w-fit cursor-pointer list-none <?= $cancel ? 'border-red-300 text-red-600' : 'border-border text-foreground' ?>">

                        <i class="fa-solid <?= $cancel ? 'fa-circle-xmark' : 'fa-box-archive' ?>"
                            aria-hidden="true"></i>

                        <?= e($actions[$target]) ?>

                    </summary>


                    <!-- Confirmation Form -->

                    <form method="post"
                        action="<?= e($statusUrl) ?>"
                        data-status-form="<?= e($target) ?>"
                        class="mt-3 space-y-3 rounded-control border border-border p-3">


                        <!-- Security Fields -->

                        <input type="hidden"
                            name="csrf_token"
                            value="<?= e(csrf_token()) ?>">

                        <input type="hidden"
                            name="status_revision"
                            value="<?= e($revision) ?>">

                        <input type="hidden"
                            name="target_status"
                            value="<?= e($target) ?>">


                        <!-- Confirmation Heading -->

                        <h4 class="text-menu font-semibold text-foreground">

                            ยืนยันการเปลี่ยนสถานะ

                        </h4>

                        <p class="text-menu text-foreground"
                            data-status-transition-preview>

                            <?= e(
                                \App\Presenters\TournamentStatusPresenter::label(
                                    $current
                                )
                            ) ?>

                            &rarr;

                            <?= e(
                                \App\Presenters\TournamentStatusPresenter::label(
                                    $target
                                )
                            ) ?>

                        </p>


                        <!-- Cancellation Reason -->

                        <?php if ($cancel): ?>

                            <label for="status-reason"
                                class="block text-menu font-medium text-foreground">

                                เหตุผลในการยกเลิก *

                            </label>

                            <textarea id="status-reason"
                                name="reason"
                                required
                                maxlength="500"
                                rows="3"
                                class="block w-full rounded-control border border-border bg-background p-2 text-menu text-foreground focus-visible:outline-2 focus-visible:outline-primary"><?= e($selected === $target ? $reason : '') ?></textarea>

                        <?php endif; ?>


                        <!-- Confirmation Acknowledgement -->

                        <label class="flex items-start gap-2 text-menu text-foreground">

                            <input type="checkbox"
                                required
                                class="mt-1 accent-primary">

                            <span>

                                รับทราบว่าไม่สามารถย้อนกลับเป็นสถานะเดิมได้

                            </span>

                        </label>


                        <!-- Form Actions -->

                        <div class="flex flex-wrap justify-end gap-2">

                            <a href="<?= e($statusUrl) ?>"
                                class="<?= e($buttonClass) ?> border-border text-foreground">

                                กลับ

                            </a>

                            <button type="submit"
                                class="<?= e($buttonClass) ?> <?= $cancel ? 'border-red-600 bg-red-600 text-white' : 'border-primary bg-primary text-white' ?>">

                                ยืนยัน

                            </button>

                        </div>

                    </form>

                </details>

            <?php endforeach; ?>

        <?php endif; ?>

    </div>

</section>

</div>