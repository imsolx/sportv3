<?php

declare(strict_types=1);

use App\Core\Database;
use App\Services\RolePreview;

if (!RolePreview::isLocal() || !isset($_SESSION['auth'])) {
    return;
}

$previewAuth = require BASE_PATH . '/app/bootstrap-auth.php';
$previewAccount = $previewAuth->signedInUser();
if ($previewAccount === null) {
    return;
}

$previewOptions = (new RolePreview(Database::connection()))->options($previewAccount);
$previewKey = $_SESSION['role_preview'] ?? null;
$activePreview = $previewOptions[$previewKey] ?? null;
if ($previewOptions === [] && $previewKey === null) {
    return;
}

?>

<section aria-label="ทดสอบมุมมองตามบทบาท"
         class="mb-4 min-w-0 rounded-control border border-border bg-surface p-3 text-sm">
    <?php if ($previewKey !== null): ?>
        <p class="mb-2 break-words text-foreground" role="status">
            <?php if ($activePreview !== null): ?>
                กำลังดูในบทบาท <strong><?= e(readable_text($activePreview['role_name'])) ?></strong>
                · <?= e(readable_text($activePreview['tournament_name'])) ?> · อ่านอย่างเดียว
            <?php else: ?>
                มุมมองทดสอบนี้สิ้นสุดแล้ว
            <?php endif; ?>
        </p>
    <?php endif; ?>

    <form action="role-preview.php" method="post" class="flex flex-wrap items-end gap-2">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <?php if ($previewOptions !== []): ?>
            <label class="block w-full min-w-0 font-medium text-foreground sm:w-64">
                <span class="mb-1 block">ทดสอบมุมมองตามบทบาท</span>
                <select name="role_preview" required
                        class="block min-h-control w-full rounded-control border border-border bg-white px-2 text-foreground">
                    <option value="" disabled <?= $activePreview === null ? 'selected' : '' ?>>เลือกบทบาททดสอบ</option>
                    <?php foreach ($previewOptions as $key => $option): ?>
                        <option value="<?= e($key) ?>" <?= $previewKey === $key ? 'selected' : '' ?>>
                            <?= e(readable_text($option['role_name'])) ?> · <?= e(readable_text($option['tournament_name'])) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button type="submit"
                    class="min-h-control rounded-control bg-primary px-3 font-medium text-white hover:bg-primary-hover">
                สลับบทบาท
            </button>
        <?php endif; ?>
        <?php if ($previewKey !== null): ?>
            <button type="submit" name="restore_role" value="1" formnovalidate
                    class="min-h-control rounded-control border border-border px-3 font-medium text-foreground hover:bg-background">
                <?= $previewAccount['scope'] === 'SYSTEM' ? 'กลับสู่ผู้ดูแลระบบส่วนกลาง' : 'กลับสู่บทบาทเดิม' ?>
            </button>
        <?php endif; ?>
    </form>
</section>
