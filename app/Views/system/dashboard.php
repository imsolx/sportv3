<?php

declare(strict_types=1);

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

$metrics = [
    'users' => ['label' => 'ผู้ใช้งานทั้งหมด', 'icon' => 'fa-users'],
    'tournaments' => ['label' => 'ทัวร์นาเมนต์', 'icon' => 'fa-trophy'],
    'sports' => ['label' => 'ประเภทกีฬาที่เปิดใช้งาน', 'icon' => 'fa-person-running'],
    'banners' => ['label' => 'แบนเนอร์ที่เผยแพร่', 'icon' => 'fa-images'],
];
$auditLabels = [
    'system.admin.bootstrap' => 'ตั้งค่าผู้ดูแลระบบ',
    'system.cms.banner.create' => 'เพิ่มแบนเนอร์',
    'system.cms.banner.edit' => 'แก้ไขแบนเนอร์',
    'system.cms.banner.visibility' => 'เปลี่ยนสถานะเผยแพร่แบนเนอร์',
];
$quickAccess = array_filter($data['system_menus'], static fn (array $menu): bool => isset($menu['quick_access_label'], $menu['url']));
$activity = $data['activity'];
$hasBothSections = $activity !== null && $quickAccess !== [];
$utc = new DateTimeZone('UTC');
$bangkok = new DateTimeZone('Asia/Bangkok');
?>
<div class="space-y-section">
    <h1 class="text-page-title font-semibold">ภาพรวมระบบ</h1>

    <dl class="grid grid-cols-2 gap-3 xl:grid-cols-4" aria-label="สถิติระบบ">
        <?php foreach ($metrics as $key => $metric): ?>
            <div class="flex min-w-0 flex-col items-start rounded-panel border border-border bg-background p-4">
                <span class="grid size-9 place-items-center rounded-control bg-nav-active text-nav-active-text" aria-hidden="true">
                    <i class="system-icon <?= e($metric['icon']) ?>"></i>
                </span>
                <dt class="mt-3 text-caption font-medium text-body"><?= e($metric['label']) ?></dt>
                <dd class="mt-1 text-2xl font-semibold tabular-nums text-foreground" data-system-count="<?= e($key) ?>">
                    <?= e(number_format((int) $data['counts'][$key])) ?>
                </dd>
            </div>
        <?php endforeach; ?>
    </dl>

    <?php if ($activity !== null || $quickAccess !== []): ?>
        <div class="grid items-start gap-section <?= $hasBothSections ? 'xl:grid-cols-[minmax(0,1fr)_17rem]' : '' ?>">
            <?php if ($activity !== null): ?>
                <section id="recent-activity" class="min-w-0 rounded-panel border border-border bg-surface" aria-labelledby="activity-title">
                    <div class="px-4 py-4 sm:px-card">
                        <h2 id="activity-title" class="text-section-title font-semibold">กิจกรรมล่าสุด</h2>
                        <p class="mt-1 text-caption text-muted">กิจกรรมระดับระบบ · เวลาไทย</p>
                    </div>
                    <?php if ($activity === []): ?>
                        <p class="border-t border-border px-4 py-6 text-body text-muted sm:px-card">ยังไม่มีกิจกรรมระดับระบบ</p>
                    <?php else: ?>
                        <ol class="divide-y divide-border border-t border-border">
                            <?php foreach ($activity as $event): ?>
                                <?php
                                $action = $auditLabels[$event['action_code']] ?? $event['action_code'];
                                $time = (new DateTimeImmutable($event['created_at'], $utc))->setTimezone($bangkok);
                                ?>
                                <li class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-4 py-3 sm:px-card">
                                    <div class="min-w-0">
                                        <p class="wrap-break-word text-body font-medium"><?= e($action) ?></p>
                                        <p class="mt-1 wrap-break-word text-caption text-muted"><?= e($event['actor_name'] ?? 'ระบบ') ?></p>
                                    </div>
                                    <time class="shrink-0 text-caption tabular-nums text-muted" datetime="<?= e($time->format(DATE_ATOM)) ?>">
                                        <?= e($time->format('d/m/Y H:i')) ?>
                                    </time>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if ($quickAccess !== []): ?>
                <section class="rounded-panel border border-border bg-surface p-4 sm:p-card" aria-labelledby="quick-access-title">
                    <h2 id="quick-access-title" class="text-section-title font-semibold">ทางลัด</h2>
                    <ul class="mt-3 space-y-1">
                        <?php foreach ($quickAccess as $menu): ?>
                            <li>
                                <a href="<?= e($menu['url']) ?>" class="flex min-h-control items-center gap-3 rounded-control bg-primary-soft px-3 py-2 text-menu font-medium text-primary hover:bg-nav-active focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                                    <i class="system-icon <?= e($menu['icon']) ?>" aria-hidden="true"></i>
                                    <span class="flex-1"><?= e($menu['quick_access_label']) ?></span>
                                    <span aria-hidden="true">›</span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
