<?php

declare(strict_types=1);

/**
 * หน้าที่: Component กลางสำหรับอัปโหลดรูปภาพ
 * การทำงาน:
 * - แสดง Compact Preview แบบ Object Cover
 * - รักษาความสมดุลระหว่าง Logo และ Cover
 * - รองรับ Validation และ User Confirmation
 *
 * @var array $imageUpload
 */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

(static function (array $config): void {

    // ==========================================
    // 1. Image Standards
    // ==========================================

    $standards = [

        'logo' => [
            'label' => 'โลโก้',
            'width' => 512,
            'height' => 512,
            'ratio' => '1:1',
            'max_size' => 2,
        ],

        'cover' => [
            'label' => 'ภาพปก',
            'width' => 1600,
            'height' => 900,
            'ratio' => '16:9',
            'max_size' => 5,
        ],

    ];

    $kind = $config['kind'] ?? '';

    if (
        !is_string($kind)
        || !isset($standards[$kind])
    ) {
        throw new InvalidArgumentException(
            'Invalid image upload kind.'
        );
    }

    $standard = $standards[$kind];

    $name = $config['name'] ?? $kind;

    if (
        !is_string($name)
        || preg_match(
            '/\A[a-z][a-z0-9_]*\z/',
            $name
        ) !== 1
    ) {
        throw new InvalidArgumentException(
            'Invalid image field name.'
        );
    }

    $label = (string) (
        $config['label'] ?? $standard['label']
    );

    $inputId = 'image-' . $name;

    $helpId = $inputId . '-help';

    $messageId = $inputId . '-message';

    $acknowledgementId =
        $inputId . '-acknowledged';

    $acknowledgementName =
        $name . '_acknowledged';


    // ==========================================
    // 2. Compact Preview Layout
    // ==========================================

    // กำหนดความสูงเท่ากันทั้งสองประเภท
    // Logo: 96 x 96 px
    // Cover: ประมาณ 171 x 96 px

    $previewClass = $kind === 'logo'
        ? 'h-24 aspect-square'
        : 'h-24 aspect-video';

    // ==========================================
    // Single Image Preview Configuration
    // ==========================================

    $mode = ($config['mode'] ?? 'create') === 'edit'
        ? 'edit'
        : 'create';

    $currentTournamentId = (string) ($config['current_tournament_id'] ?? '');
    $currentAssetId = (string) ($config['current_asset_id'] ?? '');

    $hasCurrentImage = $mode === 'edit'
        && preg_match('/\A[1-9][0-9]{0,19}\z/', $currentTournamentId) === 1
        && preg_match('/\A[1-9][0-9]{0,19}\z/', $currentAssetId) === 1;

    $currentImageUrl = $hasCurrentImage
        ? 'tournament-media.php?tournament_id='
            . rawurlencode($currentTournamentId)
            . '&kind='
            . rawurlencode($kind)
        : '';

?>


    <!-- ======================================
         3. Image Upload Component
    ======================================= -->

    <div
        data-image-upload
        data-image-kind="<?= e($kind) ?>"
        data-image-state="empty"
        data-image-mode="<?= e($mode) ?>"
        data-image-current-src="<?= e($currentImageUrl) ?>"
        data-image-has-current="<?= $hasCurrentImage ? '1' : '0' ?>"
        class="group/upload grid min-w-0 grid-cols-[minmax(0,1fr)]
               <?= $mode === 'edit' ? 'row-span-4 grid-rows-subgrid' : '' ?>">


        <!-- Field Label -->

        <div class="row-start-1 min-w-0 space-y-3">

            <label
                for="<?= e($inputId) ?>"
                class="block text-menu font-semibold
                       text-foreground">

                <?= e($label) ?>
                <span class="ml-1 whitespace-nowrap text-caption font-normal text-muted">
                    (ไม่บังคับ)
                </span>

            </label>



        <!-- ==================================
             4. Compact Image Preview
        =================================== -->

        <div class="flex h-24
                    items-center justify-start">

            <div class="relative isolate
                        max-w-full overflow-hidden
                        rounded-control
                        border border-border
                        bg-background
                        <?= e($previewClass) ?>">

                <!-- Empty Preview -->

                <div
                    data-image-placeholder

                    class="absolute inset-0
                           flex flex-col
                           items-center
                           justify-center gap-1.5
                           text-muted
                           [&[hidden]]:hidden">

                    <i class="fa-regular fa-image
                              text-2xl"
                        aria-hidden="true">
                    </i>

                    <span class="whitespace-nowrap
                                 text-caption">

                        ยังไม่มีรูป

                    </span>

                </div>


                <!-- Selected Image -->

                <img
                    data-image-preview
                    hidden

                    alt="<?= e('ตัวอย่าง' . $label) ?>"

                    class="absolute inset-0
                           h-full w-full
                           object-cover object-center
                           [&[hidden]]:hidden">

            </div>

        </div>


        <!-- ==================================
             5. File Selection
        =================================== -->

        <div class="min-w-0 space-y-2">

            <input
                id="<?= e($inputId) ?>"
                name="<?= e($name) ?>"
                type="file"

                accept="image/jpeg,image/png,image/webp"

                data-image-input

                aria-describedby="<?= e(
                                        $helpId . ' ' . $messageId
                                    ) ?>"

                class="block min-h-9
                w-full max-w-64 min-w-0
                rounded-control
                border border-border
                bg-surface
                text-caption text-foreground

                file:mr-2
                file:min-h-9
                file:cursor-pointer
                file:border-0
                file:border-r
                file:border-border
                file:bg-primary-soft
                file:px-3
                file:font-medium
                file:text-primary

                hover:file:bg-nav-active

                focus-visible:outline-2
                focus-visible:outline-offset-2
                focus-visible:outline-primary">

            <button
                type="button"
                data-image-remove
                hidden

                class="inline-flex min-h-control
                       cursor-pointer items-center
                       justify-center gap-2
                       rounded-control
                       px-3 py-2
                       text-menu font-medium
                       text-danger
                       hover:bg-danger-soft
                       focus-visible:outline-2
                       focus-visible:outline-danger
                       [&[hidden]]:hidden">

                <i class="fa-solid fa-trash-can
                          shrink-0"
                    aria-hidden="true">
                </i>

                นำรูปภาพออก

            </button>

        </div>


        <!-- ====================================
             Single Image Preview Actions
             ==================================== -->

        <div
            data-image-actions
            hidden
            class="flex flex-wrap items-center
                   gap-2 [&[hidden]]:hidden">

            <button
                type="button"
                data-image-pick
                class="inline-flex min-h-9
                       items-center gap-2
                       rounded-control
                       border border-border
                       bg-surface px-3 py-2
                       text-menu font-medium
                       text-foreground
                       hover:bg-background">

                <i class="fa-solid fa-upload" aria-hidden="true"></i>
                <span data-image-pick-label>เลือกรูปภาพ</span>

            </button>

            <button
                type="button"
                data-image-remove-current
                hidden
                class="inline-flex min-h-9
                       items-center gap-2
                       rounded-control px-3 py-2
                       text-menu font-medium
                       text-danger hover:bg-danger-soft
                       [&[hidden]]:hidden">

                <i class="fa-solid fa-trash-can" aria-hidden="true"></i>
                นำรูปออก

            </button>

            <button
                type="button"
                data-image-restore
                hidden
                class="inline-flex min-h-9
                       items-center gap-2
                       rounded-control px-3 py-2
                       text-menu font-medium
                       text-muted hover:bg-background
                       [&[hidden]]:hidden">

                <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
                คืนค่าเดิม

            </button>

        </div>

        <!-- Remove Command for Backend -->
        <?php if ($mode === 'edit'): ?>
            <input
                type="hidden"
                name="remove_<?= e($name) ?>"
                value="1"
                data-image-remove-current-field
                disabled>
        <?php endif; ?>

        <!-- ==================================
             6. Image Requirements
        =================================== -->

        <div
            id="<?= e($helpId) ?>"
            class="space-y-1
                   text-caption leading-relaxed
                   text-muted">

            <p>
                แนะนำ
                <?= $standard['width'] ?>
                ×
                <?= $standard['height'] ?>
                px
                (<?= e($standard['ratio']) ?>)
            </p>

            <p>
                JPG, PNG, WebP
                · ไม่เกิน
                <?= $standard['max_size'] ?> MiB
            </p>

        </div>


        </div>

        <!-- Selected File Details -->

        <p
            data-image-details
            hidden

            class="row-start-2 mt-3 wrap-anywhere
                   text-caption text-foreground">
        </p>


        <!-- ==================================
             7. Validation Feedback
        =================================== -->

        <div aria-live="polite" class="row-start-3">

            <p
                id="<?= e($messageId) ?>"
                data-image-message
                hidden

                class="mt-3 break-words
                       rounded-control
                       border border-border
                       bg-background p-3
                       text-menu leading-relaxed
                       text-muted

                       group-data-[image-state=ready]/upload:border-success/20
                       group-data-[image-state=ready]/upload:bg-success-soft
                       group-data-[image-state=ready]/upload:text-success

                       group-data-[image-state=warning]/upload:border-warning/20
                       group-data-[image-state=warning]/upload:bg-warning-soft
                       group-data-[image-state=warning]/upload:text-warning

                       group-data-[image-state=error]/upload:border-danger/20
                       group-data-[image-state=error]/upload:bg-danger-soft
                       group-data-[image-state=error]/upload:text-danger">

            </p>

        </div>


        <!-- ==================================
             8. User Confirmation
        =================================== -->

        <div
            data-image-confirmation
            hidden

            class="row-start-4 mt-3 rounded-control
                   border border-warning/20
                   bg-warning-soft p-3">

            <label
                for="<?= e($acknowledgementId) ?>"

                class="flex cursor-pointer
                       items-center gap-2">

                <input
                    id="<?= e($acknowledgementId) ?>"
                    name="<?= e($acknowledgementName) ?>"
                    type="checkbox"
                    value="1"

                    data-image-acknowledgement
                    disabled

                    class="size-4 shrink-0
                           cursor-pointer
                           accent-primary
                           focus-visible:outline-2
                           focus-visible:outline-primary">

                <span class="text-menu
                             leading-relaxed
                             text-foreground">

                    ยืนยันการใช้รูปนี้

                </span>

            </label>

        </div>

    </div>

<?php

})($imageUpload ?? []);
