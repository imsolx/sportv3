<?php

declare(strict_types=1);

/**
 * หน้าที่: แสดงหน้าจัดการทัวร์นาเมนท์
 *
 * การทำงาน:
 * - แสดงข้อมูลทั่วไปและกำหนดการ
 * - รองรับ View Mode และ Edit Mode
 * - แสดง Validation Error และ Revision Conflict
 * - ส่งข้อมูลพร้อม CSRF Token และ Revision
 *
 * @var array $data
 */

/** @var array $data */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}


// ==========================================
// 1. เตรียมข้อมูลสำหรับ View
// ==========================================

$tournament = $data['tournament'] ?? null;

$form = $data['form'] ?? [];

$error = (string) ($data['error'] ?? '');

$notice = (string) ($data['notice'] ?? '');

$canEdit = ($data['can_edit'] ?? false) === true;

$conflict = ($data['conflict'] ?? false) === true;

$noticeClass = $conflict
    ? 'border-warning/20 bg-warning-soft text-warning'
    : 'border-danger/20 bg-danger-soft text-danger';

$httpStatus = (int) ($data['http_status'] ?? 200);

$hasTournament = is_array($tournament);

$tournamentId = $hasTournament
    ? (string) $tournament['tournament_id']
    : '';

$managementUrl =
    'tournament-management.php?tournament_id='
    . rawurlencode($tournamentId);

$editUrl = $managementUrl . '&edit=1';

$revision = (string) ($form['general_revision'] ?? '');
$brandingRevision = (string) ($form['branding_revision'] ?? '');
$brandingImages = [
    ['kind' => 'logo', 'label' => 'โลโก้ทัวร์นาเมนท์', 'asset_field' => 'logo_asset_id', 'preview_class' => 'h-24 aspect-square'],
    ['kind' => 'cover', 'label' => 'ภาพปกทัวร์นาเมนท์', 'asset_field' => 'cover_asset_id', 'preview_class' => 'h-24 aspect-video'],
];

$validRevision = static fn(string $value): bool =>
preg_match(
    '/\A[1-9][0-9]{0,19}\z/',
    $value
) === 1
    && (
        strlen($value) < 20
        || strcmp(
            $value,
            '18446744073709551615'
        ) <= 0
    );

$revisionValid = $validRevision($revision) && $validRevision($brandingRevision);

// เปิดโหมดแก้ไขเมื่อได้รับ edit=1
// หรือเมื่อฟอร์มมี Validation Error
$isEditing =
    $hasTournament
    && $canEdit
    && !$conflict
    && $revisionValid
    && (
        ($_GET['edit'] ?? '') === '1'
        || in_array($httpStatus, [413, 422], true)
    );

$canDelete = $hasTournament
    && $tournament['role_code'] === 'OPERATION_ADMIN'
    && !$isEditing
    && $httpStatus === 200;


// ==========================================
// 2. ฟังก์ชันช่วยแสดงข้อมูล
// ==========================================

$formValue = static function (
    string $field
) use ($form): string {

    $value = $form[$field] ?? '';

    return is_string($value) ? $value : '';
};

$displayValue = static function (
    mixed $value
): string {

    $text = (string) ($value ?? '');

    return trim($text) !== ''
        ? $text
        : '—';
};

$generalFields = [

    [
        'name' => 'name',
        'label' => 'ชื่อทัวร์นาเมนท์',
        'max' => 255,
        'required' => true,
        'class' => 'sm:col-span-2',
    ],

    [
        'name' => 'short_name',
        'label' => 'ชื่อย่อ',
        'max' => 40,
        'required' => false,
        'class' => '',
    ],

    [
        'name' => 'organizer_name',
        'label' => 'หน่วยงานผู้จัด',
        'max' => 255,
        'required' => false,
        'class' => '',
    ],

];

$dateFields = [

    'starts_on' => 'วันเริ่มต้น',

    'ends_on' => 'วันสิ้นสุด',

];

$inputClass =
    'block min-h-control w-full min-w-0 '
    . 'rounded-control border border-border '
    . 'bg-surface px-3 py-2 '
    . 'text-menu text-foreground '
    . 'placeholder:text-muted '
    . 'focus:border-primary '
    . 'focus:outline-none focus:ring-2 '
    . 'focus:ring-primary/20';

$labelClass =
    'block text-menu font-medium text-foreground';

$primaryButtonClass =
    'inline-flex min-h-control items-center '
    . 'justify-center gap-2 rounded-control '
    . 'bg-primary px-4 py-2 text-menu '
    . 'font-medium text-white '
    . 'hover:bg-primary-hover '
    . 'focus-visible:outline-2 '
    . 'focus-visible:outline-offset-2 '
    . 'focus-visible:outline-primary';

$secondaryButtonClass =
    'inline-flex min-h-control items-center '
    . 'justify-center gap-2 rounded-control '
    . 'border border-border bg-surface '
    . 'px-4 py-2 text-menu font-medium '
    . 'text-foreground hover:bg-background '
    . 'focus-visible:outline-2 '
    . 'focus-visible:outline-offset-2 '
    . 'focus-visible:outline-primary';

?>

<div class="w-full min-w-0 max-w-3xl space-y-4">

    <!-- ====================================
         3. Page Heading
         ==================================== -->

    <header>

        <h1 class="text-page-title font-semibold
                   text-foreground">

            จัดการทัวร์นาเมนท์

        </h1>

        <p class="mt-1 text-menu text-muted">

            จัดการข้อมูลและการตั้งค่าของโครงการ

        </p>

    </header>


    <!-- ====================================
         4. Success Notice
         ==================================== -->

    <?php if ($notice !== ''): ?>

        <div
            role="status"
            class="flex items-start gap-3
                   rounded-control border
                   border-success/20
                   bg-success-soft p-3
                   text-menu text-success">

            <i class="fa-solid fa-circle-check mt-0.5"
                aria-hidden="true"></i>

            <p class="min-w-0 wrap-break-word">

                <?= e($notice) ?>

            </p>

        </div>

    <?php endif; ?>


    <!-- ====================================
         5. Error / Conflict Notice
         ==================================== -->

    <?php if ($error !== ''): ?>

        <div
            role="alert"
            class="rounded-control border p-4
                   <?= e($noticeClass) ?>">

            <div class="flex items-start gap-3">

                <i class="fa-solid
                          fa-circle-exclamation mt-1"
                    aria-hidden="true"></i>

                <div class="min-w-0 flex-1">

                    <p class="text-menu font-medium">

                        <?= e($error) ?>

                    </p>

                    <?php if ($data['files_must_be_reselected'] ?? false): ?>
                        <p class="mt-1 text-menu">กรุณาเลือกรูปอีกครั้งก่อนบันทึก</p>
                    <?php endif; ?>

                    <?php if ($conflict): ?>

                        <p class="mt-1 text-caption">

                            ข้อมูลที่คุณส่งมายังไม่ได้รับการบันทึก

                        </p>

                    <?php endif; ?>

                </div>

            </div>

            <?php if (
                $hasTournament
                && !$canEdit
            ): ?>

                <div class="mt-3 flex justify-end">

                    <a
                        href="<?= e($managementUrl) ?>"
                        class="<?= e($secondaryButtonClass) ?>">

                        <i class="fa-solid fa-rotate-right"
                            aria-hidden="true"></i>

                        โหลดข้อมูลล่าสุด

                    </a>

                </div>

            <?php endif; ?>

        </div>

    <?php endif; ?>


    <!-- ====================================
         6. Access Denied
         ==================================== -->

    <?php if (!$hasTournament): ?>

        <a
            href="tournaments.php"
            class="<?= e($secondaryButtonClass) ?>">

            <i class="fa-solid fa-arrow-left"
                aria-hidden="true"></i>

            กลับหน้ารายการโครงการ

        </a>

        <?php return; ?>

    <?php endif; ?>


    <!-- Revision หายหรือไม่ถูกต้อง -->

    <?php if ($canEdit && !$revisionValid): ?>

        <div
            role="alert"
            class="rounded-control border
                   border-warning/20
                   bg-warning-soft p-4
                   text-menu text-warning">

            <p>

                ไม่สามารถระบุเวอร์ชันของข้อมูลได้
                กรุณาโหลดข้อมูลใหม่

            </p>

            <a
                href="<?= e($managementUrl) ?>"
                class="mt-2 inline-flex font-medium
                       underline">

                โหลดข้อมูลล่าสุด

            </a>

        </div>

    <?php endif; ?>


    <!-- ====================================
         7. General Information Card
         ==================================== -->

    <section
        class="min-w-0 rounded-card
           border border-border
           bg-surface p-4 sm:p-5">

        <div class="flex flex-wrap items-center
                    justify-between gap-3">

            <h2 class="flex items-center gap-2
                       text-section-title
                       font-semibold text-foreground">

                <i class="fa-solid fa-clipboard-list
                          text-icon-md"
                    aria-hidden="true"></i>

                ข้อมูลทั่วไป

            </h2>

            <?php if (
                $canEdit
                && !$isEditing
                && $revisionValid
                && !$conflict
            ): ?>

                <a
                    href="<?= e($editUrl) ?>"
                    class="<?= e($secondaryButtonClass) ?>">

                    <i class="fa-solid fa-pen"
                        aria-hidden="true"></i>

                    แก้ไขข้อมูล

                </a>

            <?php endif; ?>

        </div>

        <?php if (
            !$canEdit
            && !$conflict
            && $error === ''
        ): ?>

            <p class="mt-3 text-caption text-muted">

                ขณะนี้สามารถดูข้อมูลได้เท่านั้น
                การแก้ไขรองรับเฉพาะโครงการฉบับร่าง

            </p>

        <?php endif; ?>


        <!-- =================================
             8. Edit Mode
             ================================= -->

        <?php if ($isEditing): ?>

            <form
                id="tournament-management-form"
                method="POST"
                enctype="multipart/form-data"
                action="<?= e($editUrl) ?>"
                class="mt-5 min-w-0 space-y-5">

                <!-- CSRF และ Optimistic Locking -->

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrf_token()) ?>">

                <input
                    type="hidden"
                    name="general_revision"
                    value="<?= e($revision) ?>">

                <input
                    type="hidden"
                    name="branding_revision"
                    value="<?= e($brandingRevision) ?>">

                <!-- General Information -->

                <div class="grid min-w-0
                            grid-cols-1 gap-4
                            sm:grid-cols-2">

                    <?php foreach (
                        $generalFields as $field
                    ): ?>

                        <div class="min-w-0 <?= e(
                                                $field['class']
                                            ) ?>">

                            <label
                                for="management-<?= e(
                                                    $field['name']
                                                ) ?>"
                                class="<?= e($labelClass) ?>">

                                <?= e($field['label']) ?>

                                <?php if ($field['required']): ?>

                                    <span class="text-danger">
                                        *
                                    </span>

                                <?php endif; ?>

                            </label>

                            <input
                                type="text"

                                id="management-<?= e(
                                                    $field['name']
                                                ) ?>"

                                name="<?= e(
                                            $field['name']
                                        ) ?>"

                                value="<?= e(
                                            $formValue($field['name'])
                                        ) ?>"

                                maxlength="<?= (int) $field['max'] ?>"

                                class="mt-2 <?= e($inputClass) ?>"

                                <?= $field['required']
                                    ? 'required'
                                    : '' ?>>

                        </div>

                    <?php endforeach; ?>

                </div>

                <!-- Description -->

                <div>

                    <label
                        for="management-description"
                        class="<?= e($labelClass) ?>">

                        รายละเอียดทัวร์นาเมนท์

                    </label>

                    <textarea
                        id="management-description"
                        name="description"
                        rows="4"
                        maxlength="5000"
                        class="mt-2 resize-y <?= e(
                                                    $inputClass
                                                ) ?>"><?= e(
                                                            $formValue('description')
                                                        ) ?></textarea>

                </div>


                <!-- Schedule & Location -->

                <div class="border-t border-border pt-5">

                    <h3 class="flex items-center gap-2
                               text-section-title
                               font-semibold">

                        <i class="fa-solid fa-calendar-days
                                  text-icon-md"
                            aria-hidden="true"></i>

                        กำหนดการและสถานที่

                    </h3>

                    <div class="mt-4 grid min-w-0
                                grid-cols-1 gap-4
                                sm:grid-cols-2">

                        <?php foreach (
                            $dateFields as $field => $label
                        ): ?>

                            <div class="min-w-0">

                                <label
                                    for="management-<?= e($field) ?>"
                                    class="<?= e($labelClass) ?>">

                                    <?= e($label) ?>

                                </label>

                                <input
                                    type="date"
                                    id="management-<?= e($field) ?>"
                                    name="<?= e($field) ?>"
                                    value="<?= e($formValue($field)) ?>"
                                    min="1000-01-01"
                                    max="9999-12-31"
                                    class="mt-2 <?= e($inputClass) ?>">

                            </div>

                        <?php endforeach; ?>

                        <div class="min-w-0 sm:col-span-2">

                            <label
                                for="management-location"
                                class="<?= e($labelClass) ?>">

                                สถานที่จัดการแข่งขัน

                            </label>

                            <input
                                type="text"
                                id="management-location"
                                name="location_text"
                                maxlength="255"
                                value="<?= e(
                                            $formValue('location_text')
                                        ) ?>"
                                class="mt-2 <?= e($inputClass) ?>">

                        </div>

                    </div>

                </div>


                <section class="border-t border-border pt-4" aria-labelledby="management-branding-heading">
                    <h3 id="management-branding-heading" class="flex items-center gap-2 text-section-title font-semibold">
                        <i class="fa-solid fa-images text-icon-md" aria-hidden="true"></i>
                        ภาพลักษณ์ทัวร์นาเมนท์
                    </h3>

                    <div class="mt-3 grid min-w-0 max-w-134 grid-cols-[repeat(auto-fit,minmax(min(100%,16rem),1fr))] gap-x-6">
                        <?php foreach ($brandingImages as $image): ?>
                            <div class="row-span-4 mb-4 grid min-w-0 grid-rows-subgrid">
                                <?php
                                $imageUpload = [
                                    'kind' => $image['kind'],
                                    'label' => $image['label'],
                                    'mode' => 'edit',
                                    'current_tournament_id' => $tournamentId,
                                    'current_asset_id' => $tournament[$image['asset_field']] ?? '',
                                ];
                                require __DIR__ . '/../components/image-upload.php';
                                unset($imageUpload);
                                ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>

                <!-- Form Actions -->

                <div class="flex flex-wrap
                            items-center justify-end
                            gap-3 border-t
                            border-border pt-4">

                    <a
                        href="<?= e($managementUrl) ?>"
                        class="<?= e($secondaryButtonClass) ?>">

                        ยกเลิก

                    </a>

                    <button
                        type="submit"
                        class="<?= e($primaryButtonClass) ?>">

                        <i class="fa-solid fa-check"
                            aria-hidden="true"></i>

                        บันทึกข้อมูล

                    </button>

                </div>

            </form>

            <script src="assets/js/image-upload.js" defer></script>


            <!-- =================================
             9. View Mode
             ================================= -->

        <?php else: ?>

            <dl class="mt-4 flex min-w-0
           flex-col gap-3">

                <!-- General Information -->

                <?php foreach ($generalFields as $field): ?>

                    <div class="min-w-0">

                        <dt class="text-caption
                       leading-tight text-muted">

                            <?= e($field['label']) ?>

                        </dt>

                        <dd class="mt-0.5 wrap-break-word
                       text-menu font-medium
                       leading-5 text-foreground">

                            <?= e($displayValue(
                                $tournament[$field['name']]
                                    ?? null
                            )) ?>

                        </dd>

                    </div>

                <?php endforeach; ?>


                <!-- Tournament Description -->

                <div class="min-w-0">

                    <dt class="text-caption
                   leading-tight text-muted">

                        รายละเอียดทัวร์นาเมนท์

                    </dt>

                    <dd class="mt-0.5 whitespace-pre-wrap
                   wrap-break-word text-menu
                   leading-5 text-foreground"><?= e(
                                                    $displayValue(
                                                        $tournament['description'] ?? null
                                                    )
                                                ) ?></dd>

                </div>

            </dl>


            <!-- Schedule & Location -->

            <div class="mt-4 border-t
            border-border pt-4">

                <h3 class="flex items-center gap-2
               text-section-title
               font-semibold leading-tight">

                    <i class="fa-solid fa-calendar-days
                  text-icon-md"
                        aria-hidden="true"></i>

                    กำหนดการและสถานที่

                </h3>

                <dl class="mt-3 flex min-w-0
               flex-col gap-3">

                    <!-- Date Group -->

                    <div class="flex flex-wrap
                    items-start
                    gap-x-8 gap-y-3">

                        <?php foreach (
                            $dateFields as $field => $label
                        ): ?>

                            <div class="min-w-28">

                                <dt class="text-caption
                               leading-tight text-muted">

                                    <?= e($label) ?>

                                </dt>

                                <dd class="mt-0.5 text-menu
                               font-medium leading-5
                               text-foreground">

                                    <?= e($displayValue(
                                        $tournament[$field] ?? null
                                    )) ?>

                                </dd>

                            </div>

                        <?php endforeach; ?>

                    </div>


                    <!-- Location -->

                    <div class="min-w-0">

                        <dt class="text-caption
                       leading-tight text-muted">

                            สถานที่จัดการแข่งขัน

                        </dt>

                        <dd class="mt-0.5 wrap-break-word
                       text-menu leading-5
                       text-foreground">

                            <?= e($displayValue(
                                $tournament['location_text']
                                    ?? null
                            )) ?>

                        </dd>

                    </div>

                </dl>

            </div>


            <div
                id="tournament-branding-section"
                class="mt-4 min-w-0 border-t
           border-border pt-4">

                <!-- Section Heading -->

                <div class="flex flex-wrap items-center
                justify-between gap-3">

                    <h3 class="flex items-center gap-2
                   text-section-title font-semibold
                   leading-tight text-foreground">

                        <i class="fa-solid fa-images text-icon-md"
                            aria-hidden="true"></i>

                        ภาพลักษณ์ทัวร์นาเมนท์

                    </h3>


                </div>


                <!-- Horizontal Image Layout -->

                <div class="mt-3 flex min-w-0 flex-wrap
                items-start gap-x-6 gap-y-3">

                    <?php foreach ($brandingImages as $image): ?>

                        <?php

                        $assetId = (string) (
                            $tournament[$image['asset_field']]
                            ?? ''
                        );

                        $hasImage = preg_match(
                            '/\A[1-9][0-9]{0,19}\z/',
                            $assetId
                        ) === 1;

                        $imageUrl =
                            'tournament-media.php?tournament_id='
                            . rawurlencode($tournamentId)
                            . '&kind='
                            . rawurlencode($image['kind']);

                        ?>

                        <div class="min-w-0 max-w-full">

                            <!-- Image Label -->

                            <p class="text-caption
                          leading-tight text-muted">

                                <?= e($image['label']) ?>

                            </p>


                            <!-- Image Preview -->

                            <div
                                data-branding-preview="<?= e(
                                                            $image['kind']
                                                        ) ?>"
                                class="relative isolate mt-1
                           max-w-full overflow-hidden
                           rounded-control
                           border border-border
                           bg-background
                           <?= e(
                                $image['preview_class']
                            ) ?>">

                                <!-- Image Placeholder -->

                                <div class="absolute inset-0
                                flex flex-col
                                items-center
                                justify-center
                                gap-1 text-muted">

                                    <i class="fa-solid fa-image
                                  text-icon-lg"
                                        aria-hidden="true"></i>

                                    <span class="text-caption">

                                        <?= $hasImage

                                            ? 'ไม่สามารถแสดงรูป'

                                            : 'ยังไม่มีรูป' ?>

                                    </span>

                                </div>


                                <!-- Current Image -->

                                <?php if ($hasImage): ?>

                                    <img
                                        src="<?= e($imageUrl) ?>"

                                        alt="<?= e(
                                                    $image['label']
                                                ) ?>"

                                        class="absolute inset-0
                                   h-full w-full
                                   bg-surface
                                   object-cover
                                   object-center"

                                        onerror="this.remove()">

                                <?php endif; ?>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            </div>



<!-- ==========================================
     Tournament Status Section
     ใช้มาตรฐานสถานะจาก Shared Presenter
=========================================== -->

<?php

// 1. อ่านสถานะปัจจุบัน
$currentTournamentStatus =
    (string) ($tournament['status'] ?? '');

// 2. เตรียมรูปแบบการแสดงสถานะ
$statusPresentation =
    \App\Presenters\TournamentStatusPresenter::forStatus(
        $currentTournamentStatus
    );

// 3. URL สำหรับจัดการสถานะ
$statusManagementUrl =
    'tournament-status.php?tournament_id='
    . rawurlencode($tournamentId);

// 4. ตรวจสอบว่าสถานะเป็นค่าที่ระบบรองรับ
$statusPolicy = new \App\Services\TournamentStatusPolicy();

// 5. ควบคุมการแสดงปุ่มนำทาง
$canAccessStatusManagement =
    $hasTournament
    && !$isEditing
    && !$conflict
    && $httpStatus === 200
    && $statusPolicy->isKnownStatus($currentTournamentStatus);

?>

<div id="tournament-status-section"
     class="mt-4 min-w-0 border-t
            border-border pt-4">

    <!-- Section Heading -->
    <div class="flex flex-wrap items-center
                justify-between gap-2">

        <h3 class="flex items-center gap-2
                   text-menu font-semibold
                   text-foreground">

            <i class="fa-solid fa-chart-line"
               aria-hidden="true"></i>

            สถานะทัวร์นาเมนท์
        </h3>

        <!-- Status Management Navigation -->
        <?php if ($canAccessStatusManagement): ?>

            <a href="<?= e($statusManagementUrl) ?>"
               data-status-management-link
               class="<?= e($secondaryButtonClass) ?>
                      whitespace-nowrap">

                <i class="fa-solid <?=
                    $currentTournamentStatus === 'ARCHIVED'
                        ? 'fa-eye'
                        : 'fa-gear'
                ?>" aria-hidden="true"></i>

                <?= $currentTournamentStatus === 'ARCHIVED'
                    ? 'ดูสถานะ'
                    : 'จัดการสถานะ' ?>
            </a>

        <?php endif; ?>
    </div>

    <!-- Current Tournament Status -->
    <div class="mt-3 space-y-1">

        <p class="text-caption leading-tight text-muted">
            สถานะปัจจุบัน
        </p>

        <div class="flex items-center gap-2">

            <!-- Shared Status Indicator -->
            <span
                data-management-status-dot
                class="h-2 w-2 shrink-0 rounded-full
                       <?= e($statusPresentation['dot_class']) ?>"
                aria-hidden="true">
            </span>

            <!-- Shared Status Label -->
            <span
                data-management-current-status="<?= e($currentTournamentStatus) ?>"
                class="text-menu font-medium text-foreground">
                <?= e($statusPresentation['label']) ?>
            </span>
        </div>
    </div>
</div>
<?php endif; ?>

</section>

<?php if ($canDelete): ?>
    <section class="rounded-card border border-danger/20 bg-surface p-4">
        <form method="post" action="<?= e($managementUrl) ?>"
              class="flex flex-wrap items-center justify-between gap-3"
              data-confirm-title="ยืนยันการลบทัวร์นาเมนท์"
              data-confirm-message="ลบ <?= e((string) $tournament['name']) ?> ออกจากรายการและปิดการเข้าถึงหรือไม่"
              data-confirm-detail="ระบบจะเก็บผลการแข่งขันและประวัติไว้ในฐานข้อมูล"
              data-confirm-label="ยืนยันการลบ"
              data-confirm-tone="danger">
            <input type="hidden" name="action" value="delete_tournament">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="general_revision" value="<?= e((string) $tournament['general_revision']) ?>">
            <input type="hidden" name="status_revision" value="<?= e((string) $tournament['status_revision']) ?>">
            <p class="text-menu text-muted">นำทัวร์นาเมนท์ออกจากรายการและปิดการเข้าถึง</p>
            <button type="submit"
                    class="inline-flex min-h-control items-center justify-center rounded-control border border-danger/20 bg-danger-soft px-4 py-2 text-menu font-medium text-danger hover:bg-danger/10 focus-visible:outline-2 focus-visible:outline-danger">
                ลบทัวร์นาเมนท์
            </button>
        </form>
    </section>

    <?php require BASE_PATH . '/app/Views/components/confirm-dialog.php'; ?>
    <script src="assets/js/dialog.js?v=<?= (int) filemtime(BASE_PATH . '/public/assets/js/dialog.js') ?>" defer></script>
<?php endif; ?>


<!-- ====================================
         10. Preserve Conflicting Form Values
         ==================================== -->

<?php if ($conflict && $form !== []): ?>

    <details class="rounded-card border
                        border-border bg-surface p-4">

        <summary class="cursor-pointer
                            text-menu font-medium">

            ดูข้อมูลที่ยังไม่ได้บันทึก

        </summary>

        <dl class="mt-4 grid min-w-0
                       grid-cols-1 gap-4
                       sm:grid-cols-2">

            <?php foreach (
                [
                    'name' => 'ชื่อทัวร์นาเมนท์',
                    'short_name' => 'ชื่อย่อ',
                    'organizer_name' => 'หน่วยงานผู้จัด',
                    'description' => 'รายละเอียด',
                    'starts_on' => 'วันเริ่มต้น',
                    'ends_on' => 'วันสิ้นสุด',
                    'location_text' => 'สถานที่',
                ] as $field => $label
            ): ?>

                <div class="min-w-0">

                    <dt class="text-caption text-muted">

                        <?= e($label) ?>

                    </dt>

                    <dd class="mt-1 whitespace-pre-wrap
                                   wrap-break-word text-menu"><?= e(
                                                                $displayValue($formValue($field))
                                                            ) ?></dd>

                </div>

            <?php endforeach; ?>

        </dl>

    </details>

<?php endif; ?>

</div>
