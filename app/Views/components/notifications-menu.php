<?php

declare(strict_types=1);

// Role Preview never exposes the inbox of the account being previewed.
if (isset($_SESSION['role_preview'])) {
    return;
}

$notificationAuth = require BASE_PATH . '/app/bootstrap-auth.php';
$notificationUser = $notificationAuth->signedInUser();
if (($notificationUser['scope'] ?? null) !== 'TOURNAMENT') {
    return;
}

$notificationService = require BASE_PATH . '/app/bootstrap-notifications.php';
try {
    $inbox = $notificationService->inbox((string) $notificationUser['user_id']);
} catch (PDOException $exception) {
    error_log('[Sport V3 Notifications Menu] ' . $exception->getCode());
    return;
}

$unreadCount = $inbox['unread_count'];
$notificationCsrf = csrf_token();
$notificationTimezone = new DateTimeZone('Asia/Bangkok');
$notificationUtc = new DateTimeZone('UTC');
?>
<details class="relative shrink-0">
    <summary aria-label="การแจ้งเตือน<?= $unreadCount ? ' ยังไม่ได้อ่าน ' . $unreadCount . ' รายการ' : '' ?>"
        class="relative flex size-11 cursor-pointer list-none items-center justify-center rounded-control text-foreground hover:bg-background focus-visible:outline-2 focus-visible:outline-primary [&::-webkit-details-marker]:hidden">
        <i class="fa-regular fa-bell" aria-hidden="true"></i>
        <?php if ($unreadCount > 0): ?>
            <span aria-hidden="true" class="absolute top-0 right-0 rounded-full bg-primary px-1.5 text-caption text-white">
                <?= $unreadCount > 99 ? '99+' : $unreadCount ?>
            </span>
        <?php endif; ?>
    </summary>

    <div class="absolute -right-12 z-40 mt-2 w-80 max-w-[calc(100vw-2rem)] overflow-hidden rounded-card border border-border bg-white shadow-lg sm:right-0">
        <div class="flex items-center justify-between gap-2 border-b border-border px-4 py-3">
            <p class="text-menu font-semibold">การแจ้งเตือน</p>
            <?php if ($unreadCount > 0): ?>
                <form method="post" action="notifications.php">
                    <input type="hidden" name="csrf_token" value="<?= e($notificationCsrf) ?>">
                    <input type="hidden" name="action" value="read_all">
                    <?php if (isset($dashboardTournament['tournament_id'])): ?>
                        <input type="hidden" name="return_tournament_id" value="<?= e((string) $dashboardTournament['tournament_id']) ?>">
                    <?php endif; ?>
                    <button class="rounded-control px-2 py-1 text-caption font-medium text-primary hover:bg-primary-soft">
                        อ่านทั้งหมด
                    </button>
                </form>
            <?php endif; ?>
        </div>
        <?php if ($inbox['notifications'] === []): ?>
            <p class="px-4 py-5 text-menu text-muted">ยังไม่มีการแจ้งเตือน</p>
        <?php else: ?>
            <ul class="max-h-80 overflow-y-auto">
                <?php foreach ($inbox['notifications'] as $notification): ?>
                    <?php
                    $receivedAt = (new DateTimeImmutable($notification['created_at'], $notificationUtc))
                        ->setTimezone($notificationTimezone);
                    ?>
                    <li class="border-b border-border last:border-b-0">
                        <form method="post" action="notifications.php">
                            <input type="hidden" name="csrf_token" value="<?= e($notificationCsrf) ?>">
                            <input type="hidden" name="action" value="open">
                            <input type="hidden" name="notification_id" value="<?= e((string) $notification['notification_id']) ?>">
                            <button class="grid w-full gap-1 px-4 py-3 text-left hover:bg-background focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary">
                                <span class="flex items-center gap-2 text-menu font-medium">
                                    <?php if ($notification['read_at'] === null): ?>
                                        <span class="size-2 shrink-0 rounded-full bg-primary" aria-label="ยังไม่ได้อ่าน"></span>
                                    <?php endif; ?>
                                    <?= e($notification['title']) ?>
                                </span>
                                <span class="wrap-break-word text-menu"><?= e($notification['tournament_name']) ?></span>
                                <span class="text-caption text-muted">บทบาท <?= e($notification['role_name']) ?></span>
                                <time class="text-caption text-muted" datetime="<?= e($receivedAt->format(DATE_ATOM)) ?>">
                                    <?= e($receivedAt->format('d/m/Y H:i')) ?>
                                </time>
                            </button>
                        </form>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</details>
