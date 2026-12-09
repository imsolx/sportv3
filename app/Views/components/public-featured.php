<?php

declare(strict_types=1);

use App\Services\BannerTargetUrl;

/**
 * หน้าที่: Featured Slideshow สำหรับ Public Homepage
 * ใช้ Banner ที่ผ่าน Publication Policy จาก Service
 * รองรับ 0, 1 และหลาย Banner รวมถึงกรณีปิด JavaScript
 */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

$banners = array_values($data['banners'] ?? []);
$bannerCount = count($banners);

?>

<section class="public-section featured-hero">

    <div class="public-container">

        <?php if ($bannerCount === 0): ?>

            <!-- Empty State: ยังไม่มี Banner ที่เผยแพร่ -->

            <div class="featured-empty" data-reveal>

                <p class="text-sm font-medium text-primary">
                    TECHED SPORT
                </p>

                <h1 class="mt-4 text-2xl font-semibold sm:text-4xl">
                    ระบบประชาสัมพันธ์และรายงานผลการแข่งขันกีฬา
                </h1>

                <p class="mt-4 text-body">
                    คณะครุศาสตร์อุตสาหกรรม
                    มหาวิทยาลัยเทคโนโลยีราชมงคลธัญบุรี
                </p>

            </div>

        <?php else: ?>

            <h1 class="sr-only">
                ข่าวประชาสัมพันธ์และกิจกรรมกีฬา
            </h1>

            <div
                class="featured-carousel"
                data-featured-carousel
                role="region"
                aria-label="ประชาสัมพันธ์เด่น">

                <!-- Slide Stage -->

                <div class="featured-stage">

                    <?php foreach ($banners as $slideIndex => $slide): ?>

                        <?php
                        $slideTitle = (string) $slide['title'];

                        $slideAlt = trim(
                            (string) ($slide['alt_text'] ?? $slide['asset_alt_text'] ?? '')
                        );

                        $slideUrl = BannerTargetUrl::allowed(
                            trim((string) ($slide['target_url'] ?? ''))
                        );
                        ?>

                        <article
                            class="featured-slide"
                            data-featured-slide
                            aria-label="<?= $slideIndex + 1 ?> จาก <?= $bannerCount ?>">

                            <?php if ($slideUrl !== null): ?>

                                <a
                                    class="featured-slide-content"
                                    href="<?= e($slideUrl) ?>">

                                <?php else: ?>

                                    <div class="featured-slide-content">

                                    <?php endif; ?>

                                    <div class="featured-media">

                                        <!-- Fallback เมื่อโหลดรูปไม่ได้ -->

                                        <div
                                            class="featured-image-fallback"
                                            aria-hidden="true">

                                            <i class="fa-regular fa-image"></i>

                                            <span>TECHED SPORT</span>

                                        </div>

                                        <img
                                            src="public-media.php?kind=banner&amp;id=<?= e((string) $slide['banner_id']) ?>"
                                            alt="<?= e($slideAlt) ?>"
                                            decoding="async"
                                            loading="<?= $slideIndex === 0 ? 'eager' : 'lazy' ?>"
                                            fetchpriority="<?= $slideIndex === 0 ? 'high' : 'auto' ?>"
                                            data-featured-image>

                                    </div>

                                    <p class="featured-caption">

                                        <?= e($slideTitle) ?>

                                        <?php if ($slideUrl !== null): ?>

                                            <i
                                                class="fa-solid fa-arrow-up-right-from-square"
                                                aria-hidden="true">
                                            </i>

                                        <?php endif; ?>

                                    </p>

                                    <?php if ($slideUrl !== null): ?>

                                </a>

                            <?php else: ?>

                </div>

            <?php endif; ?>

            </article>

        <?php endforeach; ?>


        <!-- Arrow Controls -->

        <?php if ($bannerCount > 1): ?>

            <div
                class="featured-arrows"
                data-featured-arrows
                hidden>

                <button
                    type="button"
                    class="featured-arrow featured-arrow--prev"
                    data-featured-prev
                    aria-label="สไลด์ก่อนหน้า">

                    <span aria-hidden="true">‹</span>

                </button>

                <button
                    type="button"
                    class="featured-arrow featured-arrow--next"
                    data-featured-next
                    aria-label="สไลด์ถัดไป">

                    <span aria-hidden="true">›</span>

                </button>

            </div>

        <?php endif; ?>

            </div>


            <!-- Dots / Play-Pause -->

            <?php if ($bannerCount > 1): ?>

                <div
                    class="featured-controls"
                    data-featured-controls
                    hidden>

                    <div class="featured-dots">

                        <?php foreach ($banners as $slideIndex => $slide): ?>

                            <button
                                type="button"
                                class="featured-dot"
                                data-featured-dot="<?= $slideIndex ?>"
                                aria-label="แสดงสไลด์ที่ <?= $slideIndex + 1 ?>">

                                <span></span>

                            </button>

                        <?php endforeach; ?>

                    </div>

                    <button
                        type="button"
                        class="featured-playback"
                        data-featured-playback
                        aria-label="หยุดการเปลี่ยนสไลด์อัตโนมัติ">

                        <span aria-hidden="true">Ⅱ</span>

                    </button>

                </div>

            <?php endif; ?>

            <p
                class="sr-only"
                data-featured-status
                aria-live="polite">
            </p>

    </div>

<?php endif; ?>

</div>

</section>
