<?php

declare(strict_types=1);

/**
 * หน้าที่: แสดงหน้าจัดการภาพลักษณ์ทัวร์นาเมนท์
 *
 * การทำงาน:
 * - แสดงโลโก้และภาพปกปัจจุบัน
 * - รองรับการเปลี่ยนและนำรูปภาพออก
 * - นำ Image Upload Component เดิมมาใช้
 * - รองรับ CSRF และ Branding Revision
 * - จัดการ Validation Error และ Conflict
 *
 * @var array $data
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

$canEdit = ($data['can_edit'] ?? false) === true;

$conflict = ($data['conflict'] ?? false) === true;

$reselectFiles =
    ($data['files_must_be_reselected'] ?? false)
    === true;

$httpStatus = (int) ($data['http_status'] ?? 200);

$hasTournament = is_array($tournament);

$tournamentId = $hasTournament
    ? (string) $tournament['tournament_id']
    : '';

$managementUrl = $hasTournament

    ? 'tournament-management.php?tournament_id='
    . rawurlencode($tournamentId)

    : 'tournaments.php';

$brandingUrl =
    'tournament-branding.php?tournament_id='
    . rawurlencode($tournamentId);


// ==========================================
// 2. Revision & Form Protection
// ==========================================

$revision = (string) (
    $form['branding_revision'] ?? ''
);

$revisionValid =

    preg_match(
        '/\A[1-9][0-9]{0,19}\z/',
        $revision
    ) === 1

    && (
        strlen($revision) < 20
        || strcmp(
            $revision,
            '18446744073709551615'
        ) <= 0
    );

$showForm =

    $hasTournament

    && $canEdit

    && !$conflict

    && $revisionValid

    && in_array(
        $httpStatus,
        [200, 422],
        true
    );


// ==========================================
// 3. Image Configuration
// ==========================================

$imageGroups = [

    [
        'kind' => 'logo',
        'label' => 'โลโก้ทัวร์นาเมนท์',
        'new_label' => 'โลโก้ใหม่',
        'asset_field' => 'logo_asset_id',
        'remove_field' => 'remove_logo',
        'preview_class' => 'h-24 aspect-square',
        'icon' => 'fa-solid fa-image',
    ],

    [
        'kind' => 'cover',
        'label' => 'ภาพปกทัวร์นาเมนท์',
        'new_label' => 'ภาพปกใหม่',
        'asset_field' => 'cover_asset_id',
        'remove_field' => 'remove_cover',
        'preview_class' => 'h-24 aspect-video',
        'icon' => 'fa-solid fa-images',
    ],

];


// ==========================================
// 4. Shared Button Classes
// ==========================================

$secondaryButtonClass =
    'inline-flex min-h-control items-center '
    . 'justify-center gap-2 rounded-control '
    . 'border border-border bg-surface '
    . 'px-4 py-2 text-menu font-medium '
    . 'text-foreground hover:bg-background '
    . 'focus-visible:outline-2 '
    . 'focus-visible:outline-offset-2 '
    . 'focus-visible:outline-primary';

$primaryButtonClass =
    'inline-flex min-h-control items-center '
    . 'justify-center gap-2 rounded-control '
    . 'bg-primary px-4 py-2 text-menu '
    . 'font-medium text-white '
    . 'hover:bg-primary-hover '
    . 'focus-visible:outline-2 '
    . 'focus-visible:outline-offset-2 '
    . 'focus-visible:outline-primary';

?>

<div class="w-full min-w-0
            max-w-3xl space-y-4">

    <!-- ====================================
         5. Page Heading
         ==================================== -->

    <header>

        <h1 class="text-page-title font-semibold
                   leading-tight text-foreground">

            แก้ไขภาพลักษณ์ทัวร์นาเมนท์

        </h1>

        <p class="mt-1 text-menu text-muted">

            จัดการโลโก้และภาพปกของโครงการ

        </p>

    </header>


    <!-- ====================================
         6. Error & Conflict Notice
         ==================================== -->

    <?php if ($error !== ''): ?>

        <div
            role="alert"
            class="rounded-control border p-3
                   <?= $conflict
                        ? 'border-warning/20 bg-warning-soft text-warning'
                        : 'border-danger/20 bg-danger-soft text-danger' ?>">

            <div class="flex items-start gap-2">

                <i class="fa-solid
                          fa-circle-exclamation mt-1"
                    aria-hidden="true"></i>

                <div class="min-w-0 flex-1">

                    <p class="text-menu font-medium
                              leading-5">

                        <?= e($error) ?>

                    </p>

                    <?php if ($reselectFiles): ?>

                        <p class="mt-1 text-caption
                                  leading-5">

                            กรุณาเลือกรูปภาพ
                            และตรวจสอบคำสั่งนำรูปออกใหม่

                        </p>

                    <?php endif; ?>

                </div>

            </div>

            <?php if (
                $hasTournament && !$showForm
            ): ?>

                <div class="mt-3">

                    <a
                        href="<?= e($brandingUrl) ?>"
                        class="<?= e(
                                    $secondaryButtonClass
                                ) ?>">

                        <i class="fa-solid fa-rotate-right"
                            aria-hidden="true"></i>

                        โหลดข้อมูลล่าสุด

                    </a>

                </div>

            <?php endif; ?>

        </div>

    <?php endif; ?>


    <!-- Access Denied -->

    <?php if (!$hasTournament): ?>

        <a
            href="tournaments.php"
            class="<?= e($secondaryButtonClass) ?>">

            <i class="fa-solid fa-arrow-left"
                aria-hidden="true"></i>

            กลับรายการโครงการ

        </a>

        <?php return; ?>

    <?php endif; ?>


    <!-- Invalid Revision -->

    <?php if ($canEdit && !$revisionValid): ?>

        <div
            role="alert"
            class="rounded-control
                   bg-warning-soft p-3
                   text-menu text-warning">

            <p>

                ไม่สามารถระบุเวอร์ชันข้อมูลภาพลักษณ์ได้

            </p>

            <a
                href="<?= e($brandingUrl) ?>"
                class="mt-1 inline-block
                       font-medium underline">

                โหลดข้อมูลล่าสุด

            </a>

        </div>

    <?php endif; ?>


    <!-- ====================================
         7. Branding Card
         ==================================== -->

    <section class="min-w-0 rounded-card
                    border border-border
                    bg-surface p-4 sm:p-5">

        <h2 class="break-words text-section-title
                   font-semibold text-foreground">

            <?= e((string) $tournament['name']) ?>

        </h2>

        <p class="mt-1 text-caption text-muted">

            หากไม่เลือกรูปใหม่ ระบบจะใช้รูปเดิม

        </p>

        <?php if (!$showForm): ?>

            <p class="mt-3 text-menu text-muted">

                ขณะนี้ไม่สามารถแก้ไขภาพลักษณ์ได้

            </p>

        <?php endif; ?>


        <!-- =================================
             8. Open Branding Form
             ================================= -->

        <?php if ($showForm): ?>

            <form
                id="tournament-branding-form"
                method="POST"
                enctype="multipart/form-data"
                action="<?= e($brandingUrl) ?>"
                class="mt-4 min-w-0">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrf_token()) ?>">

                <input
                    type="hidden"
                    name="branding_revision"
                    value="<?= e($revision) ?>">

            <?php else: ?>

                <div class="mt-4">

                <?php endif; ?>



                <!-- =================================
     9. Single Image Preview Layout
     ================================= -->

                <div class="min-w-0">

                    <h3 class="flex items-center gap-2
               text-section-title
               font-semibold leading-tight
               text-foreground">

                        <i class="fa-solid fa-images text-icon-md"
                            aria-hidden="true"></i>

                        ภาพลักษณ์ทัวร์นาเมนท์

                    </h3>

                    <!-- Horizontal Image Groups -->

                    <div class="mt-3 min-w-0 gap-x-6
                                <?= $showForm
                                    ? 'grid max-w-[33.5rem] grid-cols-[repeat(auto-fit,minmax(min(100%,16rem),1fr))]'
                                    : 'flex flex-wrap items-start gap-y-4' ?>">

                        <?php foreach ($imageGroups as $group): ?>

                            <?php

                            $assetId = (string) (
                                $tournament[$group['asset_field']]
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
                                . rawurlencode($group['kind']);

                            ?>

                            <div class="min-w-0 <?= $showForm
                                ? 'row-span-4 mb-4 grid grid-rows-subgrid'
                                : 'w-64 max-w-full' ?>">

                                <?php if ($showForm): ?>

                                    <!-- Single Preview Component -->

                                    <?php

                                    $imageUpload = [

                                        'kind' => $group['kind'],

                                        'name' => $group['kind'],

                                        'label' => $group['label'],

                                        'mode' => 'edit',

                                        'current_tournament_id' =>
                                        $tournamentId,

                                        'current_asset_id' =>
                                        $assetId,

                                    ];

                                    require BASE_PATH
                                        . '/app/Views/components/image-upload.php';

                                    unset($imageUpload);

                                    ?>

                                <?php else: ?>

                                    <!-- Read-only Preview -->

                                    <p class="text-menu font-medium
                              text-foreground">

                                        <?= e($group['label']) ?>

                                    </p>

                                    <div class="relative isolate mt-2
                                max-w-full overflow-hidden
                                rounded-control
                                border border-border
                                bg-background
                                <?= e(
                                        $group['preview_class']
                                    ) ?>">

                                        <!-- Image Fallback -->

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

                                        <?php if ($hasImage): ?>

                                            <img
                                                src="<?= e($imageUrl) ?>"

                                                alt="<?= e(
                                                            $group['label']
                                                        ) ?>"

                                                class="absolute inset-0
                                       h-full w-full
                                       bg-surface
                                       object-cover
                                       object-center"

                                                onerror="this.remove()">

                                        <?php endif; ?>

                                    </div>

                                <?php endif; ?>

                            </div>

                        <?php endforeach; ?>

                    </div>

                </div>



                <!-- =================================
             10. Form Actions
             ================================= -->

                <div class="mt-4 flex flex-wrap
                    items-center justify-end
                    gap-3 border-t
                    border-border pt-4">

                    <a
                        href="<?= e($managementUrl) ?>"
                        class="<?= e($secondaryButtonClass) ?>">

                        <?= $showForm
                            ? 'ยกเลิก'
                            : 'กลับหน้าจัดการ' ?>

                    </a>

                    <?php if ($showForm): ?>

                        <button
                            type="submit"
                            class="<?= e($primaryButtonClass) ?>">

                            <i class="fa-solid fa-check"
                                aria-hidden="true"></i>

                            บันทึกรูปภาพ

                        </button>

                    <?php endif; ?>

                </div>


                <!-- Close Form -->

                <?php if ($showForm): ?>

            </form>

        <?php else: ?>

</div>

<?php endif; ?>

</section>

</div>


<!-- ========================================
     11. Image Upload Interaction
     ======================================== -->

<?php if ($showForm): ?>

    <script
        src="assets/js/image-upload.js"
        defer></script>

<?php endif; ?>
