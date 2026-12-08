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
// Competition Lifecycle Readiness

$readiness = $data['readiness'] ?? [];

$blockedReasons = $data['blocked_reasons'] ?? [];

$isPreview = ($data['is_role_preview'] ?? false) === true;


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


// ==========================================
// 5. Form Permission
// ==========================================

$showForm = $hasTournament

    && !$conflict

    && !$isPreview

    && $revisionValid

    && ($data['can_edit'] ?? false) === true

    && in_array(
        $httpStatus,
        [200, 422],
        true
    );

// รองรับเฉพาะ Action ที่เปิดใช้งานแล้ว
// และต้องได้รับอนุญาตจาก Controller

$allowed = $showForm

    ? array_values(array_intersect(
        [
            'PUBLISHED',
            'ONGOING',
            'CANCELLED',
            'ARCHIVED',
        ],

        $data['allowed_targets'] ?? []
    ))

    : [];

// แสดง Action ที่ถูกปิดพร้อมเหตุผล

$blocked = $hasTournament

    ? array_values(array_intersect(
        array_keys($actions),
        $data['blocked_targets'] ?? []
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

    <h2 class="wrap-break-word text-base font-semibold text-foreground">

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


    <!-- Competition Lifecycle Readiness -->

    <?php foreach ($readiness as $target => $report): ?>

        <?php

        if (
            !in_array($target, ['PUBLISHED', 'ONGOING'], true)
            || !is_array($report)
            || $conflict
        ) {
            continue;
        }

        $ready = ($report['ready'] ?? false) === true;

        $blockers = $report['blockers'] ?? [];

        $sportCount = (int) (
            $report['active_sport_count'] ?? 0
        );

        $heading = $target === 'PUBLISHED'

            ? 'ความพร้อมก่อนเผยแพร่'

            : 'ความพร้อมก่อนเริ่มการแข่งขัน';

        ?>

        <section
            data-lifecycle-readiness="<?= e($target) ?>"
            class="mt-4 space-y-3 border-t border-border pt-4">

            <h3 class="text-menu font-semibold text-foreground">

                <?= e($heading) ?>

            </h3>

            <!-- Readiness Summary -->

            <div class="flex items-start gap-3
                    rounded-control border p-3
                    <?= $ready
                        ? 'border-success/20 bg-success-soft'
                        : 'border-warning/20 bg-warning-soft' ?>">

                <i class="fa-solid
                      <?= $ready
                            ? 'fa-circle-check text-success'
                            : 'fa-circle-exclamation text-warning' ?>
                      mt-1 text-icon-md"
                    aria-hidden="true"></i>

                <div class="min-w-0 flex-1 space-y-1">

                    <p class="text-menu font-medium
                          <?= $ready
                                ? 'text-success'
                                : 'text-warning' ?>">

                        <?= $ready
                            ? 'ข้อมูลการแข่งขันพร้อมแล้ว'
                            : 'ข้อมูลการแข่งขันยังไม่พร้อม' ?>

                    </p>

                    <p class="text-caption text-muted">

                        ตรวจสอบกีฬา <?= $sportCount ?> รายการ

                        <?php if (!$ready): ?>

                            · พบ <?= count($blockers) ?> ปัญหา

                        <?php endif; ?>

                    </p>

                </div>

            </div>


            <!-- Readiness Blockers -->

            <?php if (!$ready && $blockers !== []): ?>

                <div class="overflow-hidden rounded-card
                        border border-border">

                    <div class="border-b border-border
                            bg-background px-4 py-3">

                        <h4 class="text-menu font-medium">

                            สิ่งที่ต้องดำเนินการ

                        </h4>

                    </div>

                    <ul class="divide-y divide-border">

                        <?php foreach ($blockers as $blocker): ?>

                            <li class="flex items-start gap-3
                                   px-4 py-3 text-menu">

                                <i class="fa-solid fa-circle-exclamation
                                      mt-1 shrink-0 text-warning"
                                    aria-hidden="true"></i>

                                <p class="min-w-0 wrap-break-word">

                                    <?= e(
                                        (string) (
                                            $blocker['message']
                                            ?? 'ข้อมูลการแข่งขันยังไม่พร้อม'
                                        )
                                    ) ?>

                                </p>

                            </li>

                        <?php endforeach; ?>

                    </ul>

                </div>

            <?php endif; ?>


            <?php if (!$ready): ?>

                <a href="<?= e($statusUrl) ?>"
                    class="<?= e($buttonClass) ?>
                       border-border text-foreground">

                    <i class="fa-solid fa-arrows-rotate"
                        aria-hidden="true"></i>

                    ตรวจสอบความพร้อมอีกครั้ง

                </a>

            <?php endif; ?>

        </section>

    <?php endforeach; ?>


    <!-- Local Role Preview Protection -->

    <?php if ($isPreview): ?>

        <div class="mt-4 flex items-start gap-3
                rounded-control bg-background
                p-3 text-menu text-muted">

            <i class="fa-solid fa-lock mt-1"
                aria-hidden="true"></i>

            <p>
                โหมดทดสอบบทบาทอนุญาตให้อ่านข้อมูลเท่านั้น
                กรุณาเข้าสู่ระบบด้วยบัญชีจริงเพื่อเปลี่ยนสถานะ
            </p>

        </div>

    <?php endif; ?>


    <!-- 9. Available Actions -->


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

                        <?= e(
                            (string) (
                                $blockedReasons[$target]
                                ?? 'ยังไม่สามารถดำเนินการได้ในขณะนี้'
                            )
                        ) ?>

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
                $confirmButtonClass = $cancel
                    ? 'border-red-600 bg-red-600 text-white'
                    : 'border-primary bg-primary text-white';

                $isLifecycleAction = in_array(
                    $target,
                    ['PUBLISHED', 'ONGOING'],
                    true
                );

                $actionIcon = match ($target) {

                    'PUBLISHED' => 'fa-globe',

                    'ONGOING' => 'fa-play',

                    'CANCELLED' => 'fa-circle-xmark',

                    'ARCHIVED' => 'fa-box-archive',

                    default => 'fa-gear',
                };

                $actionClass = match (true) {

                    $cancel =>
                    'border-danger/20 text-danger hover:bg-danger-soft',

                    $isLifecycleAction =>
                    'border-primary bg-primary text-white hover:bg-primary-hover',

                    default =>
                    'border-border text-foreground hover:bg-nav-hover',
                };

                ?>


                <!-- Action Button -->


                <summary class="<?= e($buttonClass) ?>
                <?= e($actionClass) ?>
                w-fit cursor-pointer list-none">

                    <i class="fa-solid <?= e($actionIcon) ?>"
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


                    <!-- Lifecycle Transition Impact -->

                    <?php if ($target === 'PUBLISHED'): ?>

                        <div class="flex items-start gap-3
                rounded-control border border-warning/20
                bg-warning-soft p-3 text-menu text-warning">

                            <i class="fa-solid fa-circle-info mt-1"
                                aria-hidden="true"></i>

                            <div class="min-w-0 space-y-2">

                                <p class="font-medium">
                                    ผลของการเผยแพร่ทัวร์นาเมนท์
                                </p>

                                <ul class="list-disc space-y-1 pl-4">

                                    <li>
                                        สถานะทัวร์นาเมนท์จะเปลี่ยนเป็นเผยแพร่แล้ว
                                    </li>

                                    <li>
                                        กีฬาที่เปิดใช้งานจะเปลี่ยนเป็นจัดตารางแล้ว
                                    </li>

                                    <li>
                                        ไม่สามารถกลับมาแก้ไขข้อมูลฉบับร่าง
                                        ผ่านระบบจัดการเดิมได้
                                    </li>

                                </ul>

                            </div>

                        </div>

                    <?php elseif ($target === 'ONGOING'): ?>

                        <div class="flex items-start gap-3
                rounded-control border border-info/20
                bg-info-soft p-3 text-menu text-info">

                            <i class="fa-solid fa-circle-info mt-1"
                                aria-hidden="true"></i>

                            <div class="min-w-0 space-y-2">

                                <p class="font-medium">
                                    ผลของการเริ่มการแข่งขัน
                                </p>

                                <ul class="list-disc space-y-1 pl-4">

                                    <li>
                                        ทัวร์นาเมนท์จะเข้าสู่สถานะกำลังแข่งขัน
                                    </li>

                                    <li>
                                        กีฬาที่เปิดใช้งานจะเข้าสู่สถานะกำลังแข่งขัน
                                    </li>

                                    <li>
                                        สถานะของแมตช์จะยังคงเดิม
                                    </li>

                                    <li>
                                        ระบบจะผ่านเงื่อนไขสถานะสำหรับการบันทึกผล
                                        แต่ต้องรอการเปิดใช้งานระบบบันทึกคะแนนจริง
                                    </li>

                                </ul>

                            </div>

                        </div>

                    <?php endif; ?>


                    <!-- Cancellation Reason -->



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
                            class="<?= e($buttonClass . ' ' . $confirmButtonClass) ?>">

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
