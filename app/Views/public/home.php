<?php

declare(strict_types=1);

/**
 * หน้าที่: แสดงหน้าแรกของ Public Website
 * การทำงาน:
 * - แสดงข้อมูลจริงจาก PublicWebsiteService
 * - แสดงรูปผ่าน Public Media Endpoint
 * - รองรับ Scroll Reveal และ Responsive Layout
 * - รองรับกรณีไม่มีข้อมูล
 */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

$plain = static fn($value): string =>
trim(strip_tags((string) $value));

$about = $data['about'] ?? null;
$heritage = $data['heritage'] ?? null;
$banner = $data['banners'][0] ?? null;

?>

<?php if (!empty($data['unavailable'])): ?>

    <section class="public-section public-container">

        <h1 class="text-page-title font-semibold">
            TECHED SPORT
        </h1>

        <p class="mt-4 text-muted" role="status">
            ไม่สามารถโหลดข้อมูลได้ในขณะนี้
            กรุณาลองใหม่ภายหลัง
        </p>

    </section>

<?php else: ?>


    <!-- =====================================
         01. FEATURED CONTENT
    ====================================== -->

    <section class="public-section">

        <div class="public-container" data-reveal>

            <?php if ($banner !== null): ?>

                <div class="overflow-hidden rounded-panel">

                    <img
                        src="public-media.php?kind=banner&amp;id=<?= e((string) $banner['banner_id']) ?>"
                        alt="<?= e((string) ($banner['alt_text'] ?? $banner['title'])) ?>"
                        class="aspect-video w-full object-cover"
                        decoding="async"
                        fetchpriority="high">

                </div>

                <h1 class="mt-4 text-center text-xl font-semibold">

                    <?= e((string) $banner['title']) ?>

                </h1>

            <?php else: ?>

                <div class="rounded-panel bg-background
                            px-6 py-16 text-center sm:py-24">

                    <p class="text-sm font-medium text-primary">
                        TECHED SPORT
                    </p>

                    <h1 class="mt-4 text-2xl font-semibold
                               sm:text-4xl">

                        ระบบประชาสัมพันธ์และรายงานผลการแข่งขันกีฬา

                    </h1>

                    <p class="mt-4 text-body">

                        คณะครุศาสตร์อุตสาหกรรม
                        มหาวิทยาลัยเทคโนโลยีราชมงคลธัญบุรี

                    </p>

                </div>

            <?php endif; ?>

        </div>

    </section>


    <!-- =====================================
         02. INTRODUCTION
    ====================================== -->

    <section class="public-section">

        <div class="public-container text-center" data-reveal>

            <div class="public-section-heading">

                <h2>

                    <?= e($plain(
                        $about['title']
                            ?? 'มากกว่าการแข่งขัน คือความภาคภูมิใจ'
                    )) ?>

                </h2>

                <p class="mx-auto max-w-2xl whitespace-pre-line">

                    <?= e($plain(
                        $about['body']
                            ?? 'ศูนย์กลางการประชาสัมพันธ์และติดตามการแข่งขันกีฬา ส่งเสริมความสามัคคีและประสบการณ์ผ่านกิจกรรมกีฬาของคณะครุศาสตร์อุตสาหกรรม'
                    )) ?>

                </p>

            </div>

        </div>

    </section>


    <!-- =====================================
         03. SPORTS EXPLORER
    ====================================== -->

    <section class="public-section" id="sports">

        <div class="public-container">

            <div class="public-section-heading" data-reveal>

                <h2>กีฬาที่กำลังจัดแข่งขัน</h2>

                <p>เลือกประเภทกีฬาที่คุณสนใจ</p>

            </div>

            <?php if (empty($data['sports'])): ?>

                <p class="text-muted">

                    ยังไม่มีกีฬาที่กำลังจัดแข่งขัน

                </p>

            <?php else: ?>

                <div class="public-grid">

                    <?php foreach ($data['sports'] as $i => $sport): ?>

                        <article
                            class="public-col-3
                                   overflow-hidden rounded-card
                                   border border-border bg-surface p-4"
                            data-reveal
                            data-reveal-delay="<?= min($i * 80, 240) ?>">

                            <!-- Sport Image -->

                            <div class="mb-4 flex aspect-video w-full
                                        items-center justify-center
                                        overflow-hidden rounded-control
                                        bg-background">

                                <?php if (!empty($sport['icon_asset_id'])): ?>

                                    <img
                                        src="public-media.php?kind=sport-icon&amp;id=<?= e((string) $sport['sport_id']) ?>"
                                        alt="<?= e((string) $sport['name_th']) ?>"
                                        class="h-full w-full object-contain p-5"
                                        loading="lazy"
                                        decoding="async">

                                <?php else: ?>

                                    <i
                                        class="fa-solid fa-trophy
                                               text-4xl text-muted"
                                        aria-hidden="true">
                                    </i>

                                <?php endif; ?>

                            </div>

                            <!-- Sport Information -->

                            <h3 class="text-lg font-semibold">

                                <?= e((string) $sport['name_th']) ?>

                            </h3>

                            <p class="mt-2 text-sm text-muted">

                                <?= e((string) $sport['tournament_count']) ?>
                                ทัวร์นาเมนต์

                            </p>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </div>

    </section>


    <!-- =====================================
         04. ACTIVE TOURNAMENTS
    ====================================== -->

    <section
        class="public-section public-section--muted"
        id="tournaments">

        <div class="public-container">

            <div class="public-section-heading" data-reveal>

                <h2>ทัวร์นาเมนต์ที่กำลังแข่งขัน</h2>

                <p>ติดตามการแข่งขันที่กำลังดำเนินการ</p>

            </div>

            <?php if (empty($data['tournaments'])): ?>

                <p class="text-muted">

                    ยังไม่มีทัวร์นาเมนต์ที่กำลังแข่งขัน

                </p>

            <?php else: ?>

                <div class="public-grid">

                    <?php foreach ($data['tournaments'] as $i => $tournament): ?>

                        <article
                            class="public-col-4
                                   overflow-hidden rounded-card
                                   border border-border bg-surface p-4"
                            data-reveal
                            data-reveal-delay="<?= min($i * 80, 240) ?>">

                            <!-- Tournament Cover -->

                            <div class="mb-4 flex aspect-video w-full
                                        items-center justify-center
                                        overflow-hidden rounded-control
                                        bg-background">

                                <?php if (!empty($tournament['cover_asset_id'])): ?>

                                    <img
                                        src="public-media.php?kind=tournament-cover&amp;id=<?= e((string) $tournament['tournament_id']) ?>"
                                        alt="<?= e((string) $tournament['name']) ?>"
                                        class="h-full w-full object-cover"
                                        loading="lazy"
                                        decoding="async">

                                <?php else: ?>

                                    <i
                                        class="fa-solid fa-trophy
                                               text-4xl text-muted"
                                        aria-hidden="true">
                                    </i>

                                <?php endif; ?>

                            </div>

                            <!-- Tournament Information -->

                            <div class="flex items-center gap-2">

                                <span
                                    class="size-2 rounded-full bg-success"
                                    aria-hidden="true">
                                </span>

                                <p class="text-sm text-success">
                                    กำลังแข่งขัน
                                </p>

                            </div>

                            <h3 class="mt-3 text-lg font-semibold">

                                <?= e((string) $tournament['name']) ?>

                            </h3>

                            <?php if (!empty($tournament['location_text'])): ?>

                                <p class="mt-2 text-sm text-muted">

                                    <i
                                        class="fa-solid fa-location-dot mr-1"
                                        aria-hidden="true">
                                    </i>

                                    <?= e((string) $tournament['location_text']) ?>

                                </p>

                            <?php endif; ?>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </div>

    </section>


    <!-- =====================================
         05. HIGHLIGHTS & NEWS
    ====================================== -->

    <section class="public-section" id="news">

        <div class="public-container">

            <div class="public-section-heading" data-reveal>

                <h2>ไฮไลท์การแข่งขันและข่าวสาร</h2>

                <p>ติดตามเรื่องราวและข่าวประชาสัมพันธ์ล่าสุด</p>

            </div>

            <?php if (empty($data['posts'])): ?>

                <p class="text-muted">

                    ยังไม่มีข่าวที่เผยแพร่

                </p>

            <?php else: ?>

                <div class="public-grid">

                    <?php foreach ($data['posts'] as $i => $post): ?>

                        <article
                            class="public-col-4
                                   overflow-hidden rounded-card
                                   border border-border bg-surface p-4"
                            data-reveal
                            data-reveal-delay="<?= min($i * 80, 240) ?>">

                            <!-- News Cover -->

                            <div class="mb-4 flex aspect-video w-full
                                        items-center justify-center
                                        overflow-hidden rounded-control
                                        bg-background">

                                <?php if (!empty($post['cover_asset_id'])): ?>

                                    <img
                                        src="public-media.php?kind=post-cover&amp;id=<?= e((string) $post['post_id']) ?>"
                                        alt="<?= e((string) $post['title']) ?>"
                                        class="h-full w-full object-cover"
                                        loading="lazy"
                                        decoding="async">

                                <?php else: ?>

                                    <i
                                        class="fa-solid fa-image
                                               text-4xl text-muted"
                                        aria-hidden="true">
                                    </i>

                                <?php endif; ?>

                            </div>

                            <!-- News Information -->

                            <p class="text-sm text-muted">

                                <?= e((string) $post['tournament_name']) ?>

                            </p>

                            <h3 class="mt-2 text-lg font-semibold">

                                <?= e((string) $post['title']) ?>

                            </h3>

                            <?php if (!empty($post['excerpt'])): ?>

                                <p class="mt-2 line-clamp-3
                                          text-sm text-body">

                                    <?= e($plain($post['excerpt'])) ?>

                                </p>

                            <?php endif; ?>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </div>

    </section>


    <!-- =====================================
         06. HERITAGE
    ====================================== -->

    <?php if ($heritage !== null): ?>

        <section class="public-section public-section--muted">

            <div class="public-container text-center" data-reveal>

                <div class="public-section-heading">

                    <h2>

                        <?= e($plain($heritage['title'])) ?>

                    </h2>

                    <p class="mx-auto max-w-2xl whitespace-pre-line">

                        <?= e($plain($heritage['body'])) ?>

                    </p>

                </div>

            </div>

        </section>

    <?php endif; ?>


<?php endif; ?>