<?php

declare(strict_types=1);

/** Standings View — read-only; consumes File 04 view data. */

$standingsViewData = $data ?? null;
if (!defined('BASE_PATH') || !is_array($standingsViewData)) {
    http_response_code(404);
    exit;
}


(static function (array $data): void {

    // ==========================================
    // Competition Workspace Navigation
    // ==========================================

    $workspaceTabs = [
        'pairs' => ['คู่แข่งขัน', 'fa-list'],
        'schedule' => ['ตารางแข่งขัน', 'fa-calendar-days'],
        'standings' => ['ตารางอันดับ', 'fa-ranking-star'],
        'readiness' => ['ความพร้อม', 'fa-list-check'],
    ];

    $workspaceUrl = static function (
        string $tab
    ) use ($data): string {

        if ($tab === 'standings') {
            return $data['current_url'];
        }

        return 'tournament-competitions.php?'

            . http_build_query([

                'tournament_id' =>
                (string) $data['tournament']['tournament_id'],

                'tournament_sport_id' =>
                $data['selected_sport_id'],

                'tab' =>
                $tab === 'pairs' ? null : $tab,

            ], '', '&', PHP_QUERY_RFC3986);
    };


    $rows = $data['standings']['rows'] ?? [];

    $context = $data['context'] ?? null;

    $total = (int) ($data['total_matches'] ?? 0);
    $approved = (int) ($data['approved_matches'] ?? 0);

    $state = (string) $data['standings_state'];


    // ==========================================
    // 1. Decimal Display
    // ==========================================

    $decimal = static function (string $value): string {

        return str_contains($value, '.')
            ? rtrim(rtrim($value, '0'), '.')
            : $value;
    };

    $difference = static function (
        string $value
    ) use ($decimal): string {

        $value = $decimal($value);

        if ($value === '0' || $value === '-0') {
            return '0';
        }

        return str_starts_with($value, '-')
            ? $value
            : '+' . $value;
    };


    // ==========================================
    // 2. View Configuration
    // ==========================================

    $selectors = [

        [
            'sport',
            'รายการกีฬา',
            $data['sports'],
            'tournament_sport_id',
            'display_name',
            $data['selected_sport_id'],
        ],

        [
            'stage',
            'รอบการแข่งขัน',
            $data['stages'],
            'stage_id',
            'stage_name',
            $data['selected_stage_id'],
        ],

        [
            'group',
            'กลุ่มการแข่งขัน',
            $data['groups'],
            'group_id',
            'group_name',
            $data['selected_group_id'],
        ],
    ];

    $columns = [
        'played' => 'แข่ง',
        'won' => 'ชนะ',
        'drawn' => 'เสมอ',
        'lost' => 'แพ้',
        'score_for' => 'ได้',
        'score_against' => 'เสีย',
        'score_difference' => '+/-',
        'points' => 'แต้ม',
    ];

    $control = 'flex min-h-control w-full items-center
                justify-between gap-2 rounded-control
                border border-border bg-surface
                px-3 py-2 text-menu';

    $emptyTitles = [
        'NO_SPORT' => 'ยังไม่มีรายการกีฬา',
        'NO_STAGE' => 'ยังไม่มีรอบการแข่งขันที่รองรับ',
        'NO_ENTRIES' => 'ยังไม่มีทีมเข้าร่วม',
    ];

?>

    <section class="min-w-0 space-y-4"
        data-standings-page
        data-standings-state="<?= e($state) ?>">

        <!-- ======================================
         3. Page Header
    ======================================= -->


        <header class="flex flex-wrap items-start justify-between gap-3">

            <div class="min-w-0 space-y-1">

                <h1 class="text-page-title font-semibold">

                    จัดการการแข่งขัน

                </h1>

                <p class="wrap-break-word text-menu text-muted">

                    <?= e((string) $data['tournament']['name']) ?>

                </p>

            </div>

        </header>



        <!-- ======================================
         4. Sport / Stage / Group Selection
    ======================================= -->

        <?php if ($data['sports'] !== []): ?>

            <section aria-label="เลือกขอบเขตตารางอันดับ"
                class="grid gap-3 sm:grid-cols-2
                        lg:grid-cols-3">

                <?php foreach (
                    $selectors as [
                        $key,
                        $label,
                        $items,
                        $idKey,
                        $nameKey,
                        $selected
                    ]
                ): ?>

                    <?php

                    if ($items === []) {
                        continue;
                    }

                    $selectedName = '';

                    foreach ($items as $item) {

                        if ((string) $item[$idKey] === $selected) {

                            $selectedName =
                                (string) $item[$nameKey];

                            break;
                        }
                    }

                    ?>

                    <div class="min-w-0 space-y-1">

                        <p id="standings-<?= e($key) ?>-label"
                            class="text-caption font-medium text-muted">

                            <?= e($label) ?>

                        </p>


                        <!-- แสดงข้อมูลโดยไม่สร้าง Dropdown
                         หากมีตัวเลือกเพียงรายการเดียว -->

                        <?php if (count($items) === 1): ?>

                            <div class="<?= e($control) ?>">

                                <span class="wrap-break-word">

                                    <?= e($selectedName) ?>

                                </span>

                            </div>

                        <?php else: ?>

                            <details class="relative min-w-0">

                                <summary
                                    class="<?= e($control) ?>
                                       cursor-pointer list-none
                                       focus-visible:outline-2
                                       focus-visible:outline-primary
                                       [&::-webkit-details-marker]:hidden"

                                    aria-labelledby="standings-<?= e($key) ?>-label standings-<?= e($key) ?>-value">

                                    <span
                                        id="standings-<?= e($key) ?>-value"
                                        class="min-w-0 wrap-break-word">

                                        <?= e($selectedName) ?>

                                    </span>

                                    <i class="fa-solid fa-chevron-down
                                          shrink-0 text-caption text-muted"
                                        aria-hidden="true"></i>

                                </summary>


                                <ul class="absolute inset-x-0 z-20 mt-1
                                       max-h-64 overflow-y-auto
                                       rounded-control border
                                       border-border bg-surface
                                       p-1 shadow-lg">

                                    <?php foreach ($items as $item): ?>

                                        <?php

                                        $current =
                                            (string) $item[$idKey]
                                            === $selected;

                                        ?>

                                        <li>

                                            <a href="<?= e($item['standings_url']) ?>"

                                                <?= $current
                                                    ? 'aria-current="page"'
                                                    : '' ?>

                                                class="flex items-center
                                                  justify-between gap-2
                                                  rounded-control px-3 py-2
                                                  text-menu
                                                  focus-visible:outline-2
                                                  focus-visible:outline-primary
                                                  <?= $current
                                                        ? 'bg-primary-soft text-primary font-medium'
                                                        : 'text-body hover:bg-background' ?>">

                                                <span class="min-w-0 wrap-break-word">

                                                    <?= e((string) $item[$nameKey]) ?>

                                                </span>

                                                <?php if ($current): ?>

                                                    <i class="fa-solid fa-check shrink-0"
                                                        aria-hidden="true"></i>

                                                <?php endif; ?>

                                            </a>

                                        </li>

                                    <?php endforeach; ?>

                                </ul>

                            </details>

                        <?php endif; ?>

                    </div>

                <?php endforeach; ?>

            </section>


        <?php endif; ?>


        <!-- ======================================
         Competition Workspace Navigation
    ======================================= -->

        <nav class="flex flex-wrap gap-x-4 border-b border-border"
            aria-label="มุมมองการจัดการแข่งขัน">

            <?php foreach (
                $workspaceTabs as $key => [$label, $icon]
            ): ?>

                <?php

                $isActive = $key === 'standings';

                ?>

                <a href="<?= e($workspaceUrl($key)) ?>"

                    <?= $isActive
                        ? 'aria-current="page"'
                        : '' ?>

                    class="inline-flex min-h-control
                      items-center gap-1.5 border-b-2
                      px-2 text-menu font-medium
                      focus-visible:outline-2
                      focus-visible:outline-primary

                      <?= $isActive
                            ? 'border-primary text-primary'
                            : 'border-transparent text-muted hover:text-primary' ?>">

                    <i class="fa-solid <?= e($icon) ?>"
                        aria-hidden="true"></i>

                    <?= e($label) ?>

                </a>

            <?php endforeach; ?>

        </nav>


        <!-- Empty State เดิม -->

        <?php if ($rows === []): ?>


            <section class="rounded-card border border-border
                        bg-surface px-4 py-10 text-center">

                <i class="fa-solid fa-ranking-star
                      text-icon-lg text-muted"
                    aria-hidden="true"></i>

                <h2 class="mt-3 text-card-title font-medium">

                    <?= e(
                        $emptyTitles[$state]
                            ?? 'ยังไม่มีข้อมูลตารางอันดับ'
                    ) ?>

                </h2>

                <p class="mt-1 text-menu text-muted">

                    <?= e($data['standings_message']) ?>

                </p>

            </section>

        <?php else: ?>


            <!-- ==================================
             6. Standings & Approved Progress
        =================================== -->

            <section class="min-w-0 overflow-hidden
                        rounded-card border
                        border-border bg-surface"

                aria-labelledby="standings-table-title">

                <header class="space-y-3 border-b
                           border-border p-4">

                    <div class="flex flex-wrap items-center
                            justify-between gap-3">

                        <div class="min-w-0">

                            <h2 id="standings-table-title"
                                class="wrap-break-word
                                   text-section-title font-semibold">

                                <?= e((string) (
                                    $context['group_name']
                                    ?? $context['stage_name']
                                )) ?>

                            </h2>

                            <p class="mt-1 text-caption text-muted">

                                <?= e((string) $context['sport_name']) ?>

                                <?php if ($context['group_name'] !== null): ?>

                                    · <?= e((string) $context['stage_name']) ?>

                                <?php endif; ?>

                                · พบกันหมด

                            </p>

                        </div>


                        <!-- Approved Match Count -->

                        <div class="text-right">

                            <p id="standings-progress-label"
                                class="text-caption text-muted">

                                อนุมัติผลแล้ว

                            </p>

                            <p class="text-section-title
                                  font-semibold tabular-nums">

                                <span class="text-primary">
                                    <?= $approved ?>
                                </span>

                                / <?= $total ?>

                            </p>

                        </div>

                    </div>


                    <?php if ($total > 0): ?>

                        <progress
                            aria-labelledby="standings-progress-label"

                            value="<?= $approved ?>"

                            max="<?= $total ?>"

                            class="block h-2 w-full accent-primary">

                        </progress>

                    <?php endif; ?>


                    <p class="text-caption text-muted">

                        <?= e($data['standings_message']) ?>

                    </p>

                </header>


                <!-- ==================================
                 7. Standings Table
            =================================== -->

                <div class="overflow-x-auto
                        focus-visible:outline-2
                        focus-visible:outline-primary"

                    tabindex="0"

                    role="region"

                    aria-label="ตารางอันดับคะแนน เลื่อนแนวนอนได้">

                    <table class="w-full min-w-2xl
                              border-collapse text-menu"

                        data-standings-table>

                        <caption class="sr-only">
                            อันดับเบื้องต้นจากผลการแข่งขันที่อนุมัติแล้ว
                        </caption>


                        <thead class="bg-background
                                  text-caption text-muted">

                            <tr>

                                <th scope="col"
                                    class="px-3 py-3 text-center
                                       font-medium">

                                    อันดับ

                                </th>

                                <th scope="col"
                                    class="min-w-36 px-3 py-3
                                       text-left font-medium">

                                    ทีม

                                </th>

                                <?php foreach (
                                    $columns as $key => $label
                                ): ?>

                                    <th scope="col"

                                        class="whitespace-nowrap
                                           px-2 py-3 text-center font-medium
                                           <?= $key === 'points'
                                                ? 'text-primary'
                                                : '' ?>">

                                        <?= e($label) ?>

                                    </th>

                                <?php endforeach; ?>

                            </tr>

                        </thead>


                        <tbody class="divide-y divide-border">

                            <?php foreach ($rows as $row): ?>

                                <?php

                                $color = (string) (
                                    $row['color_hex'] ?? ''
                                );

                                if (!preg_match(
                                    '/\A#[0-9a-fA-F]{6}\z/',
                                    $color
                                )) {

                                    $color = '#64748b';
                                }

                                ?>

                                <tr class="hover:bg-background"
                                    data-entry-id="<?= e((string) $row['entry_id']) ?>">


                                    <!-- Rank -->

                                    <td class="px-3 py-3
                                           text-center tabular-nums">

                                        <span class="font-medium">

                                            <?= e((string) $row['rank']) ?>

                                        </span>

                                        <?php if ($row['is_tied']): ?>

                                            <span class="block
                                                     text-caption
                                                     text-muted">

                                                ร่วม

                                            </span>

                                        <?php endif; ?>

                                    </td>


                                    <!-- Team -->

                                    <th scope="row"

                                        class="px-3 py-3 text-left
                                           font-medium">

                                        <span class="flex items-center gap-2">

                                            <i class="fa-solid fa-shield-halved shrink-0"

                                                style="color: <?= e($color) ?>"

                                                aria-hidden="true"></i>

                                            <span class="wrap-break-word">

                                                <?= e((string) $row['team_name']) ?>

                                            </span>

                                        </span>

                                    </th>


                                    <!-- Statistics & Points -->

                                    <?php foreach (
                                        $columns as $key => $label
                                    ): ?>

                                        <td class="whitespace-nowrap
                                               px-2 py-3 text-center
                                               tabular-nums
                                               <?= $key === 'points'
                                                    ? 'font-semibold text-primary'
                                                    : 'text-body' ?>">

                                            <?= e(
                                                $key === 'score_difference'

                                                    ? $difference(
                                                        (string) $row[$key]
                                                    )

                                                    : $decimal(
                                                        (string) $row[$key]
                                                    )
                                            ) ?>

                                        </td>

                                    <?php endforeach; ?>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>


                <!-- ==================================
                 8. Ranking Policy
            =================================== -->

                <footer class="flex items-start gap-2
                           border-t border-border
                           px-4 py-3 text-caption text-muted">

                    <i class="fa-solid fa-circle-info
                          mt-0.5 shrink-0"
                        aria-hidden="true"></i>

                    <p>

                        อันดับเบื้องต้น · นับเฉพาะผลที่อนุมัติแล้ว
                        · แต้มเท่ากันใช้อันดับร่วม
                        ผลต่างคะแนนยังไม่ใช้ตัดสินอันดับ

                    </p>

                </footer>

            </section>

        <?php endif; ?>

    </section>

<?php

})($standingsViewData);
