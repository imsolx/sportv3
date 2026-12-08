<?php

declare(strict_types=1);

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

$matches = [];
foreach ($data['assigned_matches'] as $row) {
    $matches[$row['match_id']]['match'] = $row;
    if ($row['team_name'] !== null) {
        $matches[$row['match_id']]['teams'][] = $row['team_name'];
    }
}
$zone = new DateTimeZone($data['tournament']['timezone_name']);
$local = static fn (string $date): string => (new DateTimeImmutable($date, new DateTimeZone('UTC')))->setTimezone($zone)->format('d/m/Y H:i');
?>
<section class="min-w-0 space-y-4">
    <h1 class="text-page-title font-semibold">แมตช์ที่ได้รับมอบหมาย</h1>
    <?php if ($matches === []): ?>
        <p class="rounded-card border border-border p-4 text-menu text-muted">ยังไม่มีแมตช์ที่ได้รับมอบหมาย</p>
    <?php endif; ?>
    <?php foreach ($matches as $item): ?>
        <?php $match = $item['match']; ?>
        <article class="space-y-1 rounded-card border border-border p-4">
            <h2 class="font-semibold"><?= e($match['sport_name'] . ' · ' . $match['stage_name']) ?></h2>
            <p class="text-menu">รอบ <?= e((string) $match['round_no']) ?> · <?= e(implode(' · ', $item['teams'] ?? []) ?: 'รอผู้เข้าแข่งขัน') ?></p>
            <p class="text-caption text-muted"><?= e($match['starts_at'] === null ? 'ยังไม่จัดตาราง' : $local($match['starts_at']) . ' · ' . ($match['venue_name'] ?? 'ยังไม่ระบุสนาม')) ?></p>
        </article>
    <?php endforeach; ?>
</section>
