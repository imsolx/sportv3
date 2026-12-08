<?php

declare(strict_types=1);

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

$rounds = [];
$labels = [];
foreach ($matches as $bracketId => $bracketItem) {
    $rounds[(int) $bracketItem['match']['round_no']][$bracketId] = $bracketItem;
    $labels[$bracketId] = str_ends_with($bracketItem['match']['match_code'], '_THIRD')
        ? 'ชิงอันดับ 3' : 'คู่ ' . (count($labels) + 1);
}
$lastRound = max(array_keys($rounds));
?>
<div class="overflow-x-auto border-t border-border p-4" tabindex="0" aria-label="สายการแข่งขัน">
    <?php if (!empty($bracketByes[$stageId])): ?>
        <p class="mb-3 text-menu text-muted">ได้ BYE: <?= e(implode(', ', $bracketByes[$stageId])) ?></p>
    <?php endif; ?>
    <div class="flex w-max min-w-full gap-6">
        <?php foreach ($rounds as $round => $roundMatches): ?>
            <section class="w-56 space-y-3">
                <h3 class="font-semibold"><?= e(match ($lastRound - $round) {
                    0 => 'รอบชิงชนะเลิศ', 1 => 'รอบรองชนะเลิศ', 2 => 'รอบ 8 ทีม', 3 => 'รอบ 16 ทีม', default => 'รอบ ' . $round,
                }) ?></h3>
                <?php foreach ($roundMatches as $bracketId => $bracketItem): ?>
                    <div id="bracket-match-<?= e((string) $bracketId) ?>" class="relative rounded-card border border-border p-3 text-menu <?= $round < $lastRound ? 'after:absolute after:left-full after:top-1/2 after:w-6 after:border-t after:border-border' : '' ?>">
                        <p class="mb-1 font-semibold"><?= e($labels[$bracketId]) ?></p>
                        <?php for ($slot = 1; $slot <= 2; $slot++): ?>
                            <?php $source = $dependencies[$bracketId][$slot] ?? null; ?>
                            <p class="border-t border-border py-1">
                                <?php if (isset($bracketItem['teams'][$slot])): ?>
                                    <?php $color = $bracketItem['colors'][$slot] ?? ''; ?>
                                    <i class="fa-solid fa-shield-halved mr-1 text-muted" aria-hidden="true"
                                        <?= preg_match('/\A#[a-f0-9]{6}\z/i', $color) ? 'style="color: ' . e($color) . '"' : '' ?>></i>
                                    <?= e($bracketItem['teams'][$slot]) ?>
                                <?php elseif ($source !== null && isset($labels[$source['source_match_id']])): ?>
                                    <a class="text-primary hover:underline" href="#bracket-match-<?= e((string) $source['source_match_id']) ?>"><?= e(($source['source_outcome'] === 'LOSER' ? 'รอผู้แพ้จาก' : 'รอผู้ชนะจาก') . $labels[$source['source_match_id']]) ?></a>
                                <?php else: ?>
                                    <span class="text-muted">รอทีมแข่งขัน</span>
                                <?php endif; ?>
                            </p>
                        <?php endfor; ?>
                    </div>
                <?php endforeach; ?>
            </section>
        <?php endforeach; ?>
    </div>
</div>
