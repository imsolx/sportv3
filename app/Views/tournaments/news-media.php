<?php

declare(strict_types=1);

/**
 * หน้าที่: แสดงส่วนจัดการรูปภาพประกอบข่าว
 * ใช้ข้อมูลจาก PR Read Service และ Media Endpoint
 *
 * @var array $data
 */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

$mediaData = $data ?? [];
if ($mediaData === []) {
    return;
}

$mediaIsEdit = $mediaData['editor_mode'] === 'edit';
$mediaTournamentId = (string) $mediaData['tournament']['tournament_id'];
$mediaPostId = (string) $mediaData['editor_post_id'];

$mediaItems = $mediaData['media'] ?? [];

$mediaNotice = $mediaData['media_notice'] ?? '';

$mediaCanManage = ($mediaData['can_manage_media'] ?? false) === true;

$mediaMax = \App\Repositories\TournamentPrMediaRepository::MAX_IMAGES;

$mediaCount = count($mediaItems);

$mediaIds = array_map(
    static fn(array $item): string =>
    (string) $item['asset_id'],
    $mediaItems
);

$mediaUrl = 'tournament-news-media.php?tournament_id='
    . rawurlencode($mediaTournamentId)
    . '&post_id='
    . rawurlencode($mediaPostId);

$mediaVersion = (string) (
    $mediaData['post']['updated_at'] ?? ''
);


// ฟิลด์กลางสำหรับทุก Media Mutation

$mediaFields = static function () use (
    $mediaPostId,
    $mediaVersion
): void {
?>

    <input
        type="hidden"
        name="csrf_token"
        value="<?= e(csrf_token()) ?>">

    <input
        type="hidden"
        name="post_id"
        value="<?= e($mediaPostId) ?>">

    <input
        type="hidden"
        name="expected_updated_at"
        value="<?= e($mediaVersion) ?>">

<?php
};

$mediaButtonClass = '
    inline-flex size-control
    items-center justify-center
    rounded-control border border-border
    bg-surface text-muted
    hover:bg-nav-hover hover:text-foreground
    focus-visible:outline-2
    focus-visible:outline-primary
    disabled:cursor-not-allowed
    disabled:opacity-40
';

?>

<section
    id="news-media"
    data-pr-media-section
    aria-labelledby="news-media-heading"
    class="space-y-5 rounded-panel
           border border-border bg-surface
           p-4 sm:p-card">

    <!-- Media Heading -->

    <header class="flex flex-wrap items-center
                   justify-between gap-3">

        <div>

            <h2
                id="news-media-heading"
                class="text-section-title font-semibold">

                รูปภาพประกอบข่าว

            </h2>

            <p class="mt-1 text-caption text-muted">
                รูปแรกจะถูกใช้เป็นภาพปกข่าว
            </p>

        </div>

        <?php if ($mediaIsEdit): ?>

            <span class="text-(length:--text-body) text-muted">

                <?= $mediaCount ?> / <?= $mediaMax ?> ภาพ

            </span>

        <?php endif; ?>

    </header>


    <!-- Create Mode -->

    <?php if (!$mediaIsEdit): ?>

        <div class="rounded-card border border-dashed
                    border-border bg-background
                    px-4 py-8 text-center">

            <i
                class="fa-regular fa-image
                       mb-3 text-3xl text-muted"
                aria-hidden="true">
            </i>

            <p class="text-body font-medium">
                บันทึกฉบับร่างก่อนเพิ่มรูปภาพ
            </p>

            <p class="mt-1 text-caption text-muted">
                จากนั้นเปิดแก้ไขข่าวเพื่อจัดการภาพ
            </p>

        </div>

    <?php else: ?>


        <!-- Success Feedback -->

        <?php if ($mediaNotice !== ''): ?>

            <div
                role="status"
                class="rounded-control border border-success
                       bg-success-soft p-3
                       text-(length:--text-body) text-success">

                <?= e($mediaNotice) ?>

            </div>

        <?php endif; ?>


        <!-- Unsaved Content Guard -->

        <p
            data-pr-media-dirty-message
            role="status"
            hidden
            class="rounded-control border border-warning
                   bg-warning-soft p-3
                   text-(length:--text-body) text-warning">

            กรุณาบันทึกเนื้อหาข่าวก่อนจัดการรูปภาพ

        </p>

        <?php if (!$mediaCanManage): ?>

            <p class="rounded-control bg-background p-3
                      text-(length:--text-body) text-muted">

                กรุณาบันทึกหรือโหลดข้อมูลข่าวล่าสุด
                ก่อนจัดการรูปภาพ

            </p>

        <?php endif; ?>


        <!-- Existing Media -->

        <?php if ($mediaCount > 0): ?>

            <div class="grid grid-cols-1 gap-4
                        sm:grid-cols-2 lg:grid-cols-3">

                <?php foreach ($mediaItems as $index => $item): ?>

                    <?php

                    $assetId = (string) $item['asset_id'];

                    $previewUrl =
                        'tournament-news-media-preview.php'
                        . '?tournament_id='
                        . rawurlencode($mediaTournamentId)
                        . '&post_id='
                        . rawurlencode($mediaPostId)
                        . '&asset_id='
                        . rawurlencode($assetId);

                    $imageAlt = trim(
                        (string) ($item['alt_text'] ?? '')
                    );

                    if ($imageAlt === '') {
                        $imageAlt = 'รูปภาพประกอบข่าว '
                            . ($index + 1);
                    }

                    ?>

                    <article class="min-w-0 overflow-hidden
                                    rounded-card
                                    border border-border">

                        <!-- Image Preview -->

                        <div class="relative aspect-video
                                    overflow-hidden bg-background">

                            <a
                                href="<?= e($previewUrl) ?>"
                                target="_blank"
                                rel="noopener noreferrer"
                                aria-label="เปิดดูรูปภาพขนาดเต็ม">

                                <img
                                    src="<?= e($previewUrl) ?>"
                                    alt="<?= e($imageAlt) ?>"
                                    loading="lazy"
                                    class="h-full w-full object-cover">

                            </a>

                            <?php if ($index === 0): ?>

                                <span class="absolute left-2 top-2
                                             rounded-control
                                             bg-primary px-2 py-1
                                             text-caption text-white">

                                    ภาพปก

                                </span>

                            <?php endif; ?>

                        </div>


                        <!-- Image Information -->

                        <div class="space-y-3 p-3">

                            <p
                                class="truncate text-body font-medium"
                                title="<?= e((string) $item['original_name']) ?>">

                                <?= e((string) $item['original_name']) ?>

                            </p>

                            <?php if (!empty($item['caption'])): ?>

                                <p class="wrap-break-word text-caption
                                          text-muted">

                                    <?= e((string) $item['caption']) ?>

                                </p>

                            <?php endif; ?>

                            <p class="text-caption text-muted">

                                <?= number_format(
                                    (int) $item['byte_size'] / 1024,
                                    1
                                ) ?> KB

                            </p>


                            <!-- Media Actions -->

                            <?php if ($mediaCanManage): ?>

                                <div class="flex items-center gap-2
                                            border-t border-border pt-3">

                                    <?php foreach ([-1, 1] as $offset): ?>

                                        <?php

                                        $target = $index + $offset;

                                        if (
                                            $target < 0
                                            || $target >= $mediaCount
                                        ) {
                                            continue;
                                        }

                                        $newOrder = $mediaIds;

                                        [
                                            $newOrder[$index],
                                            $newOrder[$target]
                                        ] = [
                                            $newOrder[$target],
                                            $newOrder[$index]
                                        ];

                                        $moveLabel = $offset < 0
                                            ? 'เลื่อนรูปขึ้น'
                                            : 'เลื่อนรูปลง';

                                        ?>

                                        <form
                                            method="post"
                                            action="<?= e($mediaUrl) ?>"
                                            data-pr-media-form>

                                            <?php $mediaFields(); ?>

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="reorder_images">

                                            <?php foreach ($newOrder as $id): ?>

                                                <input
                                                    type="hidden"
                                                    name="asset_ids[]"
                                                    value="<?= e($id) ?>">

                                            <?php endforeach; ?>

                                            <fieldset
                                                disabled
                                                data-pr-media-controls>

                                                <button
                                                    type="submit"
                                                    title="<?= e($moveLabel) ?>"
                                                    aria-label="<?= e($moveLabel) ?>"
                                                    class="<?= e($mediaButtonClass) ?>">

                                                    <i
                                                        class="fa-solid <?= $offset < 0
                                                                            ? 'fa-arrow-up'
                                                                            : 'fa-arrow-down' ?>"
                                                        aria-hidden="true">
                                                    </i>

                                                </button>

                                            </fieldset>

                                        </form>

                                    <?php endforeach; ?>


                                    <!-- Remove Image -->

                                    <form
                                        method="post"
                                        action="<?= e($mediaUrl) ?>"
                                        data-pr-media-form
                                        data-pr-media-remove
                                        class="ml-auto">

                                        <?php $mediaFields(); ?>

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="remove_image">

                                        <input
                                            type="hidden"
                                            name="asset_id"
                                            value="<?= e($assetId) ?>">

                                        <fieldset
                                            disabled
                                            data-pr-media-controls>

                                            <button
                                                type="submit"
                                                title="นำรูปภาพออก"
                                                aria-label="นำรูปภาพออก"
                                                class="<?= e($mediaButtonClass) ?>
                                                       hover:bg-danger-soft
                                                       hover:text-danger">

                                                <i
                                                    class="fa-regular fa-trash-can"
                                                    aria-hidden="true">
                                                </i>

                                            </button>

                                        </fieldset>

                                    </form>

                                </div>

                            <?php endif; ?>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="rounded-card bg-background
                        px-4 py-8 text-center">

                <i
                    class="fa-regular fa-images
                           mb-3 text-3xl text-muted"
                    aria-hidden="true">
                </i>

                <p class="text-(length:--text-body) text-muted">
                    ยังไม่มีรูปภาพประกอบข่าว
                </p>

            </div>

        <?php endif; ?>


        <!-- Upload Image -->

        <?php if ($mediaCanManage && $mediaCount < $mediaMax): ?>

            <form
                method="post"
                enctype="multipart/form-data"
                action="<?= e($mediaUrl) ?>"
                data-pr-media-form
                class="border-t border-border pt-5">

                <?php $mediaFields(); ?>

                <input
                    type="hidden"
                    name="action"
                    value="upload_image">

                <fieldset
                    disabled
                    data-pr-media-controls
                    class="min-w-0 space-y-4">

                    <div class="space-y-2">

                        <label
                            for="news-image"
                            class="text-body font-medium">

                            เลือกรูปภาพ

                        </label>

                        <input
                            id="news-image"
                            type="file"
                            name="image"
                            accept="image/jpeg,image/png,image/webp"
                            required
                            class="block w-full rounded-control
                                   border border-border
                                   p-3 text-body
                                   file:mr-3 file:rounded-control
                                   file:border-0
                                   file:bg-primary-soft
                                   file:px-3 file:py-2
                                   file:text-primary">

                        <p class="text-caption text-muted">

                            JPG, PNG และ WebP ไม่เกิน 5 MB ต่อภาพ

                        </p>

                    </div>


                    <div class="grid gap-4 sm:grid-cols-2">

                        <div class="space-y-2">

                            <label
                                for="image-caption"
                                class="text-body font-medium">

                                คำบรรยายภาพ

                            </label>

                            <input
                                id="image-caption"
                                type="text"
                                name="caption"
                                maxlength="255"
                                placeholder="ไม่บังคับ"
                                class="<?= e($inputClass) ?>">

                        </div>

                        <div class="space-y-2">

                            <label
                                for="image-alt-text"
                                class="text-body font-medium">

                                ข้อความอธิบายภาพ (Alt Text)

                            </label>

                            <input
                                id="image-alt-text"
                                type="text"
                                name="alt_text"
                                maxlength="255"
                                placeholder="อธิบายสิ่งที่อยู่ในภาพ"
                                class="<?= e($inputClass) ?>">

                        </div>

                    </div>

                    <div class="flex justify-end">

                        <button
                            type="submit"
                            class="inline-flex min-h-control
                                   items-center gap-2
                                   rounded-control bg-primary
                                   px-5 text-(length:--text-body) font-medium
                                   text-white hover:bg-primary-hover
                                   disabled:cursor-not-allowed
                                   disabled:opacity-50">

                            <i
                                class="fa-solid fa-upload"
                                aria-hidden="true">
                            </i>

                            เพิ่มรูปภาพ

                        </button>

                    </div>

                </fieldset>

            </form>

        <?php elseif ($mediaCount >= $mediaMax): ?>

            <p class="text-caption text-muted">

                เพิ่มรูปภาพครบจำนวนสูงสุดแล้ว

            </p>

        <?php endif; ?>

        <noscript>

            <p class="text-(length:--text-body) text-warning">
                กรุณาเปิด JavaScript เพื่อจัดการรูปภาพ
            </p>

        </noscript>

    <?php endif; ?>

</section>
