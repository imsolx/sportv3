<?php

declare(strict_types=1);

/**
 * หน้าที่: แสดงหน้าจัดการข่าวสารภายในโครงการ
 * Phase 03.4: Read-only News Management
 *
 * @var array $data
 */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

$data = $data ?? [];
$tournament = $data['tournament'] ?? null;
$error = $data['error'] ?? '';

if ($error !== '' || !is_array($tournament)):
?>
    <section
        class="rounded-panel border border-border
               bg-surface p-6">

        <h1 class="text-page-title font-semibold">
            เปิดหน้าจัดการข่าวสารไม่ได้
        </h1>

        <p class="mt-3 text-(length:--text-body) text-muted">
            <?= e($error ?: 'ไม่พบข้อมูลโครงการ') ?>
        </p>

        <a
            href="tournaments.php"
            class="mt-5 inline-flex rounded-control
                   border border-border px-4 py-2
                   text-body font-medium hover:bg-nav-hover">
            กลับรายการโครงการ
        </a>

    </section>
<?php
    return;
endif;

$tournamentId = (string) $tournament['tournament_id'];
// ตรวจสถานะโครงการสำหรับแสดงปุ่มสร้างและแก้ไข

$canEditNews = in_array(
    $tournament['status'],
    [
        'DRAFT',
        'PUBLISHED',
        'ONGOING',
        'COMPLETED',
    ],
    true
);

$editorUrl = 'tournament-news-editor.php?tournament_id='
    . rawurlencode($tournamentId);

$posts = $data['posts'] ?? [];
$summary = $data['summary'];
$filters = $data['filters'];
$pagination = $data['pagination'];


// ==========================================
// 1. Display Configuration
// ==========================================

$typeLabels = [
    'NEWS' => 'ข่าวประชาสัมพันธ์',
    'ANNOUNCEMENT' => 'ประกาศ',
    'HIGHLIGHT' => 'ไฮไลท์',
];

$statusLabels = [
    'DRAFT' => 'ฉบับร่าง',
    'SCHEDULED' => 'ตั้งเวลา',
    'PUBLISHED' => 'เผยแพร่แล้ว',
    'ARCHIVED' => 'เก็บถาวร',
];

$statusClasses = [
    'DRAFT' => 'text-muted',
    'SCHEDULED' => 'text-primary',
    'PUBLISHED' => 'text-green-700',
    'ARCHIVED' => 'text-muted',
];

$metrics = [
    'total' => [
        'label' => 'ข่าวทั้งหมด',
        'icon' => 'fa-newspaper',
    ],
    'draft' => [
        'label' => 'ฉบับร่าง',
        'icon' => 'fa-file-pen',
    ],
    'scheduled' => [
        'label' => 'ตั้งเวลา',
        'icon' => 'fa-clock',
    ],
    'published' => [
        'label' => 'เผยแพร่แล้ว',
        'icon' => 'fa-globe',
    ],
];


// ==========================================
// 2. Shared URL Builder
// ==========================================

$newsUrl = static function (
    array $changes = []
) use (
    $tournamentId,
    $filters
): string {

    $query = array_replace(
        [
            'tournament_id' => $tournamentId,
            'search' => $filters['search'],
            'type' => $filters['type'],
            'status' => $filters['status'],
            'page' => $filters['page'],
        ],
        $changes
    );

    $query['tournament_id'] = $tournamentId;

    $query = array_filter(
        $query,
        static fn($value): bool =>
        $value !== ''
            && $value !== null
    );

    return 'tournament-news.php?'
        . http_build_query(
            $query,
            '',
            '&',
            PHP_QUERY_RFC3986
        );
};

$tabs = [
    '' => 'ทั้งหมด',
] + $typeLabels;

$utc = new DateTimeZone('UTC');
$bangkok = new DateTimeZone('Asia/Bangkok');

$formatDate = static function (
    ?string $value
) use (
    $utc,
    $bangkok
): string {

    if ($value === null || $value === '') {
        return '—';
    }

    return (new DateTimeImmutable(
        $value,
        $utc
    ))
        ->setTimezone($bangkok)
        ->format('d/m/Y H:i');
};

?>

<div class="min-w-0 space-y-section">

    <!-- =====================================
         01. PAGE HEADER
    ====================================== -->

    <header
        class="flex flex-wrap items-start
           justify-between gap-4">

        <div>

            <h1 class="text-page-title font-semibold">

                จัดการข่าวสาร

            </h1>

            <p class="mt-1 text-(length:--text-body) text-muted">

                ข่าว ประกาศ และไฮไลท์การแข่งขัน

            </p>

        </div>

        <?php if ($canEditNews): ?>

            <a
                href="<?= e($editorUrl) ?>"
                class="inline-flex min-h-control
                   items-center justify-center gap-2
                   rounded-control bg-primary
                   px-4 py-2 text-(length:--text-body) font-medium
                   text-white hover:bg-primary-hover">

                <i
                    class="fa-solid fa-plus"
                    aria-hidden="true">
                </i>

                สร้างข่าว

            </a>

        <?php endif; ?>

    </header>


    <?php if (($data['notice'] ?? '') !== ''): ?>

        <div
            role="status"
            class="flex items-center gap-3
               rounded-control bg-success-soft
               p-4 text-(length:--text-body) text-success">

            <i
                class="fa-solid fa-circle-check"
                aria-hidden="true">
            </i>

            <?= e($data['notice']) ?>

        </div>

    <?php endif; ?>


    <!-- =====================================
         02. NEWS SUMMARY
    ====================================== -->

    <dl
        class="grid grid-cols-2 gap-3
               xl:grid-cols-4"
        aria-label="สถิติข่าวสาร">

        <?php foreach ($metrics as $key => $metric): ?>

            <div
                class="min-w-0 rounded-panel
                       border border-border
                       bg-surface p-4">

                <span
                    class="grid size-9 place-items-center
                           rounded-control bg-nav-active
                           text-nav-active-text"
                    aria-hidden="true">

                    <i class="fa-solid <?= e($metric['icon']) ?>"></i>

                </span>

                <dt class="mt-3 text-caption text-muted">

                    <?= e($metric['label']) ?>

                </dt>

                <dd
                    class="mt-1 text-2xl
                           font-semibold tabular-nums">

                    <?= e(number_format(
                        (int) ($summary[$key] ?? 0)
                    )) ?>

                </dd>

            </div>

        <?php endforeach; ?>

    </dl>


    <!-- =====================================
         03. NEWS MANAGEMENT
    ====================================== -->

    <section
        class="min-w-0"
        aria-label="รายการข่าวสาร">

        <!-- Content Type Navigation -->

        <nav
            class="flex gap-5 overflow-x-auto
                   border-b border-border"
            aria-label="ประเภทข่าวสาร">

            <?php foreach ($tabs as $type => $label): ?>

                <?php
                $active = $filters['type'] === $type;

                $tabClass = $active
                    ? 'border-primary text-primary font-semibold'
                    : 'border-transparent text-muted hover:text-foreground';
                ?>

                <a
                    href="<?= e($newsUrl([
                                'type' => $type,
                                'page' => 1,
                            ])) ?>"
                    <?= $active
                        ? 'aria-current="page"'
                        : '' ?>
                    class="shrink-0 whitespace-nowrap
                           border-b-2 px-1 py-3
                           text-(length:--text-body) <?= e($tabClass) ?>">

                    <?= e($label) ?>

                </a>

            <?php endforeach; ?>

        </nav>


        <!-- Search and Filters -->

        <form
            method="get"
            action="tournament-news.php"
            class="my-4 flex flex-wrap items-center gap-3">

            <input
                type="hidden"
                name="tournament_id"
                value="<?= e($tournamentId) ?>">

            <?php if ($filters['type'] !== ''): ?>

                <input
                    type="hidden"
                    name="type"
                    value="<?= e($filters['type']) ?>">

            <?php endif; ?>

            <div class="relative min-w-0 flex-1">

                <label for="news-search" class="sr-only">
                    ค้นหาข่าวสาร
                </label>

                <i
                    class="fa-solid fa-magnifying-glass
                           pointer-events-none absolute
                           left-3 top-1/2 -translate-y-1/2
                           text-muted"
                    aria-hidden="true">
                </i>

                <input
                    id="news-search"
                    type="search"
                    name="search"
                    maxlength="160"
                    value="<?= e($filters['search']) ?>"
                    placeholder="ค้นหาข่าวสาร"
                    class="min-h-control w-full
                           rounded-control border
                           border-border bg-surface
                           py-2 pl-10 pr-3 text-body">

            </div>

            <div>

                <label for="news-status" class="sr-only">
                    สถานะข่าว
                </label>

                <select
                    id="news-status"
                    name="status"
                    class="min-h-control rounded-control
                           border border-border
                           bg-surface px-3 text-body">

                    <option value="">ทุกสถานะ</option>

                    <?php foreach ($statusLabels as $statusCode => $label): ?>

                        <option
                            value="<?= e($statusCode) ?>"
                            <?= $filters['status'] === $statusCode
                                ? 'selected'
                                : '' ?>>

                            <?= e($label) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <button
                type="submit"
                class="min-h-control rounded-control
                       bg-primary px-4 text-(length:--text-body)
                       font-medium text-white
                       hover:opacity-90">

                ค้นหา

            </button>

            <?php if (
                $filters['search'] !== ''
                || $filters['status'] !== ''
            ): ?>

                <a
                    href="<?= e($newsUrl([
                                'search' => '',
                                'status' => '',
                                'page' => 1,
                            ])) ?>"
                    class="text-(length:--text-body) text-muted
                           hover:text-primary">

                    ล้างตัวกรอง

                </a>

            <?php endif; ?>

        </form>


        <!-- =================================
             04. EMPTY STATE
        ================================== -->

        <?php if ($posts === []): ?>

            <div
                class="rounded-panel border border-border
                       bg-surface px-6 py-12 text-center">

                <div
                    class="mx-auto grid size-12
                           place-items-center rounded-panel
                           bg-nav-hover text-muted">

                    <i
                        class="fa-regular fa-newspaper text-xl"
                        aria-hidden="true">
                    </i>

                </div>

                <h2 class="mt-4 text-section-title font-semibold">

                    <?= (int) $summary['total'] === 0
                        ? 'ยังไม่มีข่าวสาร'
                        : 'ไม่พบข่าวตามเงื่อนไข' ?>

                </h2>

                <p class="mt-2 text-caption text-muted">

                    <?= (int) $summary['total'] === 0
                        ? 'รายการข่าวของโครงการจะแสดงที่นี่'
                        : 'ลองเปลี่ยนคำค้นหาหรือตัวกรอง' ?>

                </p>

            </div>

        <?php else: ?>


            <!-- =============================
                 05. NEWS TABLE
            ============================== -->

            <div
                class="overflow-x-auto rounded-panel
                       border border-border bg-surface">

                <table
                    class="w-full min-w-dialog-lg
                           text-left text-body">

                    <thead
                        class="border-b border-border
                               bg-background text-caption
                               text-muted">

                        <tr>
                            <th scope="col" class="px-4 py-3">
                                หัวข้อข่าว
                            </th>

                            <th scope="col" class="px-4 py-3">
                                ประเภท
                            </th>

                            <th scope="col" class="px-4 py-3">
                                สถานะ
                            </th>

                            <th scope="col" class="px-4 py-3">
                                แก้ไขล่าสุด
                            </th>

                            <th
                                scope="col"
                                class="w-16 px-4 py-3 text-center">

                                <span class="sr-only">จัดการข่าว</span>

                            </th>
                        </tr>

                    </thead>

                    <tbody class="divide-y divide-border">

                        <?php foreach ($posts as $post): ?>

                            <?php
                            $status = (string) $post['status'];
                            $type = (string) $post['post_type'];
                            ?>

                            <tr class="hover:bg-nav-hover">

                                <td class="px-4 py-4">

                                    <div class="flex items-center gap-3">

                                        <span
                                            class="grid size-10 shrink-0
                                                   place-items-center
                                                   rounded-control
                                                   bg-nav-hover text-muted"
                                            aria-hidden="true">

                                            <i class="fa-regular fa-newspaper"></i>

                                        </span>

                                        <div class="min-w-0">

                                            <p class="font-medium">

                                                <?php if ((int) $post['pinned'] === 1): ?>

                                                    <i
                                                        class="fa-solid fa-thumbtack
                                                               mr-1 text-primary"
                                                        aria-label="ปักหมุด">
                                                    </i>

                                                <?php endif; ?>

                                                <?php if (
                                                    $canEditNews
                                                    && $post['status'] === 'DRAFT'
                                                ): ?>

                                                    <a
                                                        href="<?= e(
                                                                    $editorUrl
                                                                        . '&post_id='
                                                                        . rawurlencode((string) $post['post_id'])
                                                                ) ?>"
                                                        class="wrap-break-word hover:text-primary
                                                                hover:underline
                                                                focus-visible:outline-2
                                                                focus-visible:outline-primary">

                                                        <?= e((string) $post['title']) ?>

                                                    </a>

                                                <?php else: ?>

                                                    <?= e((string) $post['title']) ?>

                                                <?php endif; ?>

                                            </p>

                                            <p class="mt-1 text-caption text-muted">

                                                <?= e((string) $post['author_name']) ?>

                                            </p>

                                        </div>

                                    </div>

                                </td>

                                <td class="px-4 py-4 text-muted">

                                    <?= e(
                                        $typeLabels[$type] ?? $type
                                    ) ?>

                                </td>

                                <td class="px-4 py-4">

                                    <span
                                        class="inline-flex items-center
                                               gap-2 whitespace-nowrap
                                               text-caption font-medium
                                               <?= e(
                                                    $statusClasses[$status]
                                                        ?? 'text-muted'
                                                ) ?>">

                                        <span
                                            class="size-2 rounded-full
                                                   bg-current"
                                            aria-hidden="true">
                                        </span>

                                        <?= e(
                                            $statusLabels[$status]
                                                ?? $status
                                        ) ?>

                                    </span>

                                    <?php if (
                                        $status === 'SCHEDULED'
                                        && !empty($post['publish_at'])
                                    ): ?>

                                        <p class="mt-1 whitespace-nowrap
                                                  text-caption text-muted">

                                            <?= e($formatDate(
                                                $post['publish_at']
                                            )) ?>

                                        </p>

                                    <?php endif; ?>

                                </td>

                                <td
                                    class="whitespace-nowrap
                                           px-4 py-4
                                           text-caption text-muted">

                                    <?= e($formatDate(
                                        $post['updated_at']
                                    )) ?>

                                </td>

                                <td class="px-4 py-3 text-center">

                                    <?php require __DIR__ . '/news-actions.php'; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>


        <!-- =================================
             06. PAGINATION
        ================================== -->

        <?php if ($pagination['total'] > 0): ?>

            <footer
                class="mt-4 flex flex-wrap
                       items-center justify-between gap-3">

                <p class="text-caption text-muted">

                    แสดง
                    <?= (int) $pagination['from'] ?>
                    –
                    <?= (int) $pagination['to'] ?>
                    จาก
                    <?= (int) $pagination['total'] ?>
                    รายการ

                </p>

                <?php if ($pagination['total_pages'] > 1): ?>

                    <nav
                        class="flex items-center gap-2"
                        aria-label="หน้ารายการข่าว">

                        <?php if ($pagination['has_previous']): ?>

                            <a
                                href="<?= e($newsUrl([
                                            'page' => $pagination['page'] - 1,
                                        ])) ?>"
                                class="grid size-9 place-items-center
                                       rounded-control border
                                       border-border hover:bg-nav-hover"
                                aria-label="หน้าก่อนหน้า">

                                <i class="fa-solid fa-chevron-left"></i>

                            </a>

                        <?php endif; ?>

                        <span class="px-2 text-caption tabular-nums">

                            <?= (int) $pagination['page'] ?>
                            /
                            <?= (int) $pagination['total_pages'] ?>

                        </span>

                        <?php if ($pagination['has_next']): ?>

                            <a
                                href="<?= e($newsUrl([
                                            'page' => $pagination['page'] + 1,
                                        ])) ?>"
                                class="grid size-9 place-items-center
                                       rounded-control border
                                       border-border hover:bg-nav-hover"
                                aria-label="หน้าถัดไป">

                                <i class="fa-solid fa-chevron-right"></i>

                            </a>

                        <?php endif; ?>

                    </nav>

                <?php endif; ?>

            </footer>

        <?php endif; ?>

    </section>

    <?php if ($canEditNews && $posts !== []): ?>

        <?php require BASE_PATH
            . '/app/Views/components/confirm-dialog.php'; ?>

        <?php require __DIR__
            . '/news-schedule-dialog.php'; ?>

    <?php endif; ?>

</div>
