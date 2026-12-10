<?php

declare(strict_types=1);

/**
 * หน้าที่: แสดงฟอร์มสร้างและแก้ไขข่าวฉบับร่าง
 * รับข้อมูลที่ผ่านการตรวจสอบจาก Endpoint
 *
 * @var array $data
 */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

$data = $data ?? [];
if ($data === []) {
    return;
}

$isEdit = $data['editor_mode'] === 'edit';

$form = $data['form'];
$error = $data['error'] ?? '';

$tournamentId = (string)
$data['tournament']['tournament_id'];

$postId = $data['editor_post_id'];

$canSubmit = $data['can_submit'] === true;

$newsUrl = 'tournament-news.php?tournament_id='
    . rawurlencode($tournamentId);

$editorUrl = 'tournament-news-editor.php?tournament_id='
    . rawurlencode($tournamentId);

if ($isEdit) {
    $editorUrl .= '&post_id=' . rawurlencode($postId);
}

$typeLabels = [
    'NEWS' => 'ข่าวประชาสัมพันธ์',
    'ANNOUNCEMENT' => 'ประกาศ',
    'HIGHLIGHT' => 'ไฮไลท์',
];

$inputClass = '
    w-full rounded-control
    border border-border bg-surface
    px-3 py-3 text-(length:--text-body)
    text-foreground
    focus-visible:outline-2
    focus-visible:outline-primary
';

?>

<div class="min-w-0 space-y-section">

    <!-- Page Heading -->

    <header class="space-y-3">

        <a
            href="<?= e($newsUrl) ?>"
            class="inline-flex items-center gap-2
                   text-caption text-muted
                   hover:text-primary">

            <i
                class="fa-solid fa-arrow-left"
                aria-hidden="true">
            </i>

            กลับรายการข่าวสาร

        </a>

        <h1 class="text-page-title font-semibold">

            <?= $isEdit ? 'แก้ไขข่าวสาร' : 'สร้างข่าวสาร' ?>

        </h1>

        <p class="text-(length:--text-body) text-muted">

            จัดเตรียมเนื้อหาก่อนเผยแพร่

        </p>

    </header>


    <!-- Validation / Conflict Feedback -->

    <?php if ($error !== ''): ?>

        <div
            role="alert"
            class="rounded-control border border-danger
                   bg-danger-soft p-4 text-(length:--text-body) text-danger">

            <?= e($error) ?>

            <?php if (!$canSubmit): ?>

                <a
                    href="<?= e($editorUrl) ?>"
                    class="mt-2 block font-medium underline">

                    โหลดข้อมูลล่าสุด

                </a>

            <?php endif; ?>

        </div>

    <?php endif; ?>


    <!-- News Editor -->

    <form
        id="news-content-form"
        method="post"
        action="<?= e($editorUrl) ?>"
        class="space-y-5">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= e(csrf_token()) ?>">

        <input
            type="hidden"
            name="action"
            value="<?= $isEdit
                        ? 'update_draft'
                        : 'create_draft' ?>">

        <?php if ($isEdit): ?>

            <input
                type="hidden"
                name="post_id"
                value="<?= e($postId) ?>">

            <input
                type="hidden"
                name="expected_updated_at"
                value="<?= e($form['expected_updated_at']) ?>">

        <?php endif; ?>


        <fieldset
            <?= !$canSubmit ? 'disabled' : '' ?>
            class="min-w-0 space-y-5 rounded-panel
                   border border-border bg-surface
                   p-4 sm:p-card">

            <!-- Post Type -->

            <div class="max-w-sm space-y-2">

                <label
                    for="post-type"
                    class="text-body font-medium">

                    ประเภทข่าว

                </label>

                <select
                    id="post-type"
                    name="post_type"
                    class="<?= e($inputClass) ?>"
                    required>

                    <?php foreach ($typeLabels as $code => $label): ?>

                        <option
                            value="<?= e($code) ?>"
                            <?= $form['post_type'] === $code
                                ? 'selected'
                                : '' ?>>

                            <?= e($label) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <!-- News Title -->

            <div class="space-y-2">

                <label
                    for="news-title"
                    class="text-body font-medium">

                    หัวข้อข่าว
                    <span class="text-danger">*</span>

                </label>

                <input
                    id="news-title"
                    name="title"
                    type="text"
                    maxlength="255"
                    value="<?= e($form['title']) ?>"
                    placeholder="ระบุหัวข้อข่าว"
                    class="<?= e($inputClass) ?>"
                    required>

                <p class="text-caption text-muted">

                    ไม่เกิน 255 ตัวอักษร

                </p>

            </div>


            <!-- Excerpt -->

            <div class="space-y-2">

                <label
                    for="news-excerpt"
                    class="text-body font-medium">

                    เนื้อหาย่อ

                </label>

                <textarea
                    id="news-excerpt"
                    name="excerpt"
                    rows="3"
                    maxlength="500"
                    placeholder="ข้อความสั้นสำหรับการ์ดข่าว"
                    class="<?= e($inputClass) ?> resize-y"><?= e($form['excerpt']) ?></textarea>

                <p class="text-caption text-muted">

                    ไม่เกิน 500 ตัวอักษร

                </p>

            </div>


            <!-- News Body -->

            <div class="space-y-2">

                <label
                    for="news-body"
                    class="text-body font-medium">

                    เนื้อหาข่าว
                    <span class="text-danger">*</span>

                </label>

                <textarea
                    id="news-body"
                    name="body"
                    rows="12"
                    maxlength="30000"
                    placeholder="เขียนรายละเอียดข่าวประชาสัมพันธ์"
                    class="<?= e($inputClass) ?> resize-y"
                    required><?= e($form['body']) ?></textarea>

                <p class="text-caption text-muted">

                    รองรับข้อความและการขึ้นบรรทัดใหม่

                </p>

            </div>

        </fieldset>


        <!-- Form Actions -->

        <footer
            class="flex flex-wrap items-center
                   justify-between gap-4">

            <p class="text-caption text-muted">

                บันทึกเป็นฉบับร่าง ยังไม่เผยแพร่

            </p>

            <div class="flex flex-wrap items-center gap-3">

                <a
                    href="<?= e($newsUrl) ?>"
                    class="inline-flex min-h-control
                           items-center rounded-control
                           border border-border bg-surface
                           px-5 text-body font-medium
                           hover:bg-nav-hover">

                    ยกเลิก

                </a>

                <button
                    type="submit"
                    <?= !$canSubmit ? 'disabled' : '' ?>
                    class="inline-flex min-h-control
                           items-center gap-2
                           rounded-control bg-primary
                           px-5 text-(length:--text-body) font-medium
                           text-white hover:bg-primary-hover
                           disabled:cursor-not-allowed
                           disabled:opacity-50">

                    <i
                        class="fa-solid fa-floppy-disk"
                        aria-hidden="true">
                    </i>

                    บันทึกฉบับร่าง

                </button>

            </div>

        </footer>

    </form>

    <?php require __DIR__ . '/news-media.php'; ?>

</div>
