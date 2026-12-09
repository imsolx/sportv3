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
$resultLabels = [
    'DRAFT' => 'ร่างผล',
    'SUBMITTED' => 'รอตรวจสอบ',
    'APPROVED' => 'อนุมัติแล้ว',
    'REJECTED' => 'ส่งกลับแก้ไข',
    'VOID' => 'ยกเลิกผล',
];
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
                        <?php $resultStatus = $bracketItem['match']['bracket_result_status'] ?? ''; ?>
                        <div class="mb-1 flex items-baseline justify-between gap-2">
                            <p class="font-semibold"><?= e($labels[$bracketId]) ?></p>
                            <span class="text-caption <?= $resultStatus === 'APPROVED' ? 'text-success' : 'text-muted' ?>">
                                <?= e($resultLabels[$resultStatus] ?? 'ยังไม่มีผล') ?>
                            </span>
                        </div>
                        <?php for ($slot = 1; $slot <= 2; $slot++): ?>
                            <?php
                            $source = $dependencies[$bracketId][$slot] ?? null;
                            $score = $bracketItem['scores'][$slot]['value'] ?? null;
                            if ($score !== null && str_contains((string) $score, '.')) {
                                $score = rtrim(rtrim((string) $score, '0'), '.');
                            }
                            $outcome = $bracketItem['scores'][$slot]['outcome'] ?? null;
                            $sourceLabel = $source !== null && isset($labels[$source['source_match_id']])
                                ? ($source['source_outcome'] === 'LOSER' ? 'ผู้แพ้จาก' : 'ผู้ชนะจาก') . $labels[$source['source_match_id']]
                                : null;
                            ?>
                            <div class="border-t border-border py-1">
                                <?php if (isset($bracketItem['teams'][$slot])): ?>
                                    <?php $color = $bracketItem['colors'][$slot] ?? ''; ?>
                                    <p class="flex items-baseline justify-between gap-2">
                                        <span class="min-w-0 wrap-break-word">
                                            <i class="fa-solid fa-shield-halved mr-1 text-muted" aria-hidden="true"
                                                <?= preg_match('/\A#[a-f0-9]{6}\z/i', $color) ? 'style="color: ' . e($color) . '"' : '' ?>></i>
                                            <?= e($bracketItem['teams'][$slot]) ?>
                                        </span>
                                        <?php if ($score !== null): ?>
                                            <span class="shrink-0 font-semibold tabular-nums"><?= e((string) $score) ?></span>
                                        <?php endif; ?>
                                    </p>
                                    <?php if ($resultStatus === 'APPROVED' && in_array($outcome, ['WIN', 'LOSS'], true)): ?>
                                        <p class="text-caption <?= $outcome === 'WIN' ? 'text-success' : 'text-muted' ?>">
                                            <?= $outcome === 'WIN' ? 'ชนะ' : 'แพ้' ?>
                                        </p>
                                    <?php endif; ?>
                                <?php elseif ($sourceLabel === null): ?>
                                    <span class="text-muted">รอทีมแข่งขัน</span>
                                <?php endif; ?>
                                <?php if ($sourceLabel !== null): ?>
                                    <a class="text-caption text-primary hover:underline" href="#bracket-match-<?= e((string) $source['source_match_id']) ?>">
                                        <?= e((isset($bracketItem['teams'][$slot]) ? '' : 'รอ') . $sourceLabel) ?>
                                    </a>
                                <?php endif; ?>
                            </div>
                        <?php endfor; ?>
                    </div>
                <?php endforeach; ?>
            </section>
        <?php endforeach; ?>
    </div>
</div>
