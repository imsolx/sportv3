<?php

declare(strict_types=1);

/**
 * หน้าที่: แสดงภาพรวมงานประชาสัมพันธ์
 * ภายในทัวร์นาเมนท์ที่ผู้ใช้รับผิดชอบ
 *
 * รับข้อมูลจาก TournamentPrController
 * ไม่เชื่อมฐานข้อมูลโดยตรง
 */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

$tournament = $data['tournament'];

$tournamentId = (string)
$tournament['tournament_id'];

$overview = $data['pr_overview'] ?? null;

$newsUrl = 'tournament-news.php?tournament_id='
    . rawurlencode($tournamentId);

$projectStatus =
    \App\Presenters\TournamentStatusPresenter::forStatus(
        (string) $tournament['status']
    );


// ==========================================
// 1. Display Configuration
// ==========================================

$metrics = [

    'total' => [
        'label' => 'ข่าวทั้งหมด',
        'icon' => 'fa-newspaper',
        'status' => '',
    ],

    'draft' => [
        'label' => 'ฉบับร่าง',
        'icon' => 'fa-file-pen',
        'status' => 'DRAFT',
    ],

    'scheduled' => [
        'label' => 'ตั้งเวลาเผยแพร่',
        'icon' => 'fa-clock',
        'status' => 'SCHEDULED',
    ],

    'published' => [
        'label' => 'เผยแพร่แล้ว',
        'icon' => 'fa-globe',
        'status' => 'PUBLISHED',
    ],

];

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

$utc = new DateTimeZone('UTC');
$bangkok = new DateTimeZone('Asia/Bangkok');

?>

<div class="min-w-0 space-y-section">

    <!-- =====================================
         01. PAGE HEADER
    ====================================== -->

    <header
        class="flex flex-wrap items-start
               justify-between gap-4">

        <div class="min-w-0">

            <h1 class="text-page-title font-semibold">

                ภาพรวมงานประชาสัมพันธ์

            </h1>

            <p class="mt-1 text-body text-muted">

                ติดตามการเผยแพร่ข่าวสารของโครงการ

            </p>

        </div>

        <?php if (is_array($overview)): ?>

            <a
                href="<?= e($newsUrl) ?>"
                class="inline-flex min-h-control
                       items-center justify-center gap-2
                       rounded-control bg-primary
                       px-4 py-2 text-body font-medium
                       text-white hover:bg-primary-hover
                       focus-visible:outline-2
                       focus-visible:outline-offset-2
                       focus-visible:outline-primary">

                <i
                    class="fa-regular fa-newspaper"
                    aria-hidden="true">
                </i>

                จัดการข่าวสาร

            </a>

        <?php endif; ?>

    </header>


    <!-- =====================================
         02. TOURNAMENT CONTEXT
    ====================================== -->

    <div
        class="flex flex-wrap items-center
               justify-between gap-3
               border-b border-border pb-4">

        <p class="min-w-0 break-words
                  text-body font-medium">

            <?= e((string) $tournament['name']) ?>

        </p>

        <span
            data-dashboard-status="<?= e(
                                        (string) $tournament['status']
                                    ) ?>"
            class="inline-flex shrink-0
                   items-center gap-1.5 rounded-full
                   px-3 py-1.5 text-caption font-medium
                   <?= e($projectStatus['class']) ?>">

            <span
                class="size-1.5 rounded-full bg-current"
                aria-hidden="true">
            </span>

            <?= e($projectStatus['label']) ?>

        </span>

    </div>


    <!-- =====================================
         03. PERMISSION EMPTY STATE
    ====================================== -->

    <?php if (!is_array($overview)): ?>

        <section
            class="rounded-panel border border-border
                   bg-surface px-6 py-10 text-center">

            <i
                class="fa-solid fa-lock text-xl text-muted"
                aria-hidden="true">
            </i>

            <h2 class="mt-4 text-section-title font-semibold">

                ไม่มีสิทธิ์จัดการข่าวสาร

            </h2>

            <p class="mt-2 text-body text-muted">

                กรุณาติดต่อผู้ดูแลโครงการ
                หากต้องการเข้าถึงงานประชาสัมพันธ์

            </p>

        </section>

    <?php else: ?>

        <?php

        $summary = $overview['summary'];

        $recentPosts = $overview['recent_posts'];

        ?>


        <!-- =================================
             04. NEWS METRICS
        ================================== -->

        <dl
            class="grid grid-cols-2 gap-3 xl:grid-cols-4"
            aria-label="สถิติงานประชาสัมพันธ์">

            <?php foreach ($metrics as $key => $metric): ?>

                <?php

                $metricUrl = $newsUrl;

                if ($metric['status'] !== '') {

                    $metricUrl .= '&status='
                        . rawurlencode($metric['status']);
                }

                ?>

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

                        <a
                            href="<?= e($metricUrl) ?>"
                            class="hover:text-primary
                                   focus-visible:outline-2
                                   focus-visible:outline-primary">

                            <?= e($metric['label']) ?>

                        </a>

                    </dt>

                    <dd
                        data-pr-count="<?= e($key) ?>"
                        class="mt-1 text-2xl font-semibold
                               tabular-nums text-foreground">

                        <?= e(number_format(
                            (int) $summary[$key]
                        )) ?>

                    </dd>

                </div>

            <?php endforeach; ?>

        </dl>


        <!-- =================================
             05. ARCHIVED POSTS
        ================================== -->

        <?php if ((int) $summary['archived'] > 0): ?>

            <p class="text-caption text-muted">

                เก็บถาวร
                <a
                    href="<?= e(
                                $newsUrl . '&status=ARCHIVED'
                            ) ?>"
                    class="font-medium text-primary
                           hover:underline">

                    <?= e(number_format(
                        (int) $summary['archived']
                    )) ?>

                    รายการ

                </a>

            </p>

        <?php endif; ?>


        <!-- =================================
             06. RECENT NEWS
        ================================== -->

        <section
            class="min-w-0 space-y-3"
            aria-labelledby="pr-recent-title">

            <div>

                <h2
                    id="pr-recent-title"
                    class="text-section-title font-semibold">

                    ข่าวสารล่าสุด

                </h2>

                <p class="mt-1 text-caption text-muted">

                    รายการที่ได้รับการแก้ไขล่าสุด

                </p>

            </div>


            <?php if ($recentPosts === []): ?>

                <div
                    class="rounded-panel border border-border
                           bg-surface px-6 py-10 text-center">

                    <div
                        class="mx-auto grid size-12
                               place-items-center
                               rounded-panel bg-nav-hover
                               text-muted">

                        <i
                            class="fa-regular fa-newspaper text-xl"
                            aria-hidden="true">
                        </i>

                    </div>

                    <h3 class="mt-4 text-card-title font-medium">

                        ยังไม่มีข่าวสาร

                    </h3>

                    <p class="mt-2 text-caption text-muted">

                        ข่าวสารล่าสุดของโครงการจะแสดงที่นี่

                    </p>

                </div>


            <?php else: ?>

                <ul
                    class="divide-y divide-border
                           rounded-panel border border-border
                           bg-surface">

                    <?php foreach ($recentPosts as $post): ?>

                        <?php

                        $type = (string) $post['post_type'];

                        $status = (string) $post['status'];

                        $updated = (
                            new DateTimeImmutable(
                                (string) $post['updated_at'],
                                $utc
                            )
                        )->setTimezone($bangkok);

                        ?>

                        <li
                            class="flex flex-wrap items-center
                                   gap-3 px-4 py-4
                                   sm:flex-nowrap">

                            <span
                                class="grid size-11 shrink-0
                                       place-items-center
                                       rounded-control bg-nav-hover
                                       text-muted"
                                aria-hidden="true">

                                <i class="fa-regular fa-newspaper"></i>

                            </span>


                            <!-- News Title -->

                            <div class="min-w-0 flex-1">

                                <h3
                                    class="break-words
                                           text-body font-medium">

                                    <?php if ((int) $post['pinned'] === 1): ?>

                                        <i
                                            class="fa-solid fa-thumbtack
                                                   mr-1 text-primary"
                                            aria-label="ปักหมุด">
                                        </i>

                                    <?php endif; ?>

                                    <?= e((string) $post['title']) ?>

                                </h3>

                                <p class="mt-1 text-caption text-muted">

                                    <?= e(
                                        $typeLabels[$type] ?? $type
                                    ) ?>

                                    ·

                                    <?= e(
                                        (string) $post['author_name']
                                    ) ?>

                                </p>

                            </div>


                            <!-- Publication Status -->

                            <span
                                class="inline-flex shrink-0
                                       items-center gap-1.5
                                       text-caption font-medium
                                       <?= e(
                                            $statusClasses[$status]
                                                ?? 'text-muted'
                                        ) ?>">

                                <span
                                    class="size-2 rounded-full bg-current"
                                    aria-hidden="true">
                                </span>

                                <?= e(
                                    $statusLabels[$status] ?? $status
                                ) ?>

                            </span>


                            <!-- Last Updated -->

                            <time
                                datetime="<?= e(
                                                $updated->format(DATE_ATOM)
                                            ) ?>"
                                class="w-full shrink-0
                                       whitespace-nowrap
                                       text-caption text-muted
                                       sm:w-auto">

                                <?= e(
                                    $updated->format('d/m/Y H:i')
                                ) ?>

                            </time>

                        </li>

                    <?php endforeach; ?>

                </ul>

            <?php endif; ?>

        </section>

    <?php endif; ?>

</div>