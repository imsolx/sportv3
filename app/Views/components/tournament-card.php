<?php

/**
 * หน้าที่: แสดงการ์ดโครงการกีฬาแบบ Liquid Glass
 * การทำงาน: แสดงภาพปกพร้อม Progressive Blur,
 * Glass Gradient และจัดองค์ประกอบแบบ Center Alignment
 *
 * @var array $tournament
 */

declare(strict_types=1);

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

// ข้อมูลโครงการ
$tournamentId = (string) $tournament['tournament_id'];
$tournamentName = (string) $tournament['name'];
$roleName = (string) $tournament['role_name'];

$startsOn = $tournament['starts_on'] ?? 'ยังไม่กำหนด';
$endsOn = $tournament['ends_on'] ?? 'ยังไม่กำหนด';

// รองรับรูปปกในอนาคตและรูปเริ่มต้น
$coverUrl = $tournament['cover_url']
    ?? 'assets/images/tournaments/default.webp';

// อนุญาตเฉพาะไฟล์ภาพภายในโฟลเดอร์รูปปก
$hasCover = is_string($coverUrl)
    && preg_match(
        '~\Aassets/images/tournaments/[a-zA-Z0-9_-]+\.(webp|jpg|jpeg|png|avif)\z~i',
        $coverUrl
    ) === 1
    && is_file(BASE_PATH . '/public/' . $coverUrl);

// สถานะโครงการ
$statusOptions = [
    'DRAFT' => [
        'label' => 'ฉบับร่าง',
        'class' => 'bg-slate-100 text-slate-700',
    ],
    'PUBLISHED' => [
        'label' => 'เผยแพร่แล้ว',
        'class' => 'bg-info-soft text-info',
    ],
    'ONGOING' => [
        'label' => 'กำลังดำเนินการ',
        'class' => 'bg-success-soft text-success',
    ],
    'COMPLETED' => [
        'label' => 'สิ้นสุดแล้ว',
        'class' => 'bg-slate-100 text-slate-700',
    ],
    'CANCELLED' => [
        'label' => 'ยกเลิก',
        'class' => 'bg-danger-soft text-danger',
    ],
    'ARCHIVED' => [
        'label' => 'เก็บถาวร',
        'class' => 'bg-warning-soft text-warning',
    ],
];

$status = $statusOptions[$tournament['status']] ?? [
    'label' => 'ไม่ทราบสถานะ',
    'class' => 'bg-slate-100 text-slate-700',
];

// URL สำหรับเข้าโครงการ
$dashboardUrl = 'tournament-dashboard.php?tournament_id='
    . rawurlencode($tournamentId);

?>

<article
    class="group relative isolate flex h-full
           min-w-0 flex-col overflow-hidden
           rounded-[24px] border border-slate-200/80
           bg-[#f5f9ff]
           shadow-[0_8px_24px_rgba(15,23,42,0.08)]
           transition-shadow duration-300
           hover:shadow-[0_12px_32px_rgba(37,99,235,0.15)]">

    <!-- Layer 1: Tournament Cover -->
    <div
        class="pointer-events-none absolute
               inset-x-0 top-0 h-72 overflow-hidden"
        aria-hidden="true">

        <?php if ($hasCover): ?>

            <img
                src="<?= e($coverUrl) ?>"
                alt=""
                loading="lazy"
                decoding="async"
                class="h-full w-full object-cover
                       object-center">

        <?php else: ?>

            <!-- Fallback เมื่อไม่มีรูปปก -->
            <div class="absolute inset-0
                        bg-linear-to-br
                        from-sky-300 via-blue-400
                        to-indigo-500">

                <div class="absolute -right-12 -top-20
                            size-64 rounded-full
                            border-[18px] border-white/20">
                </div>

                <div class="absolute -bottom-24 -left-12
                            size-56 rounded-full
                            bg-white/15">
                </div>

                <!-- จัดไอคอนให้อยู่กึ่งกลาง -->
                <i class="fa-solid fa-trophy
                          absolute left-1/2 top-8
                          -translate-x-1/2
                          text-7xl text-white/90
                          drop-shadow-lg"
                    aria-hidden="true">
                </i>

            </div>

        <?php endif; ?>

        <!-- Layer 2: Progressive Blur -->
        <div class="absolute inset-0
                    backdrop-blur-xl
                    [mask-image:linear-gradient(to_bottom,transparent_22%,black_65%)]">
        </div>

        <!-- Layer 3: Glass Gradient -->
        <div class="absolute inset-0
                    bg-[linear-gradient(to_bottom,transparent_20%,rgba(245,249,255,0.82)_57%,#f5f9ff_100%)]">
        </div>

    </div>

    <!-- Glass Edge Reflection -->
    <div
        class="pointer-events-none absolute
               inset-0 z-20 rounded-[inherit]
               shadow-[inset_0_1px_2px_rgba(255,255,255,0.95),inset_0_0_0_1px_rgba(255,255,255,0.55)]"
        aria-hidden="true">
    </div>

    <!-- เว้นพื้นที่สำหรับแสดงรูปปก -->
    <div class="h-36 shrink-0" aria-hidden="true"></div>

    <!-- Layer 4: Card Content -->
    <div class="relative z-10 flex flex-1
                flex-col gap-4 p-5 text-center">

        <!-- สถานะ -->
        <div class="flex justify-center">

            <span class="inline-flex items-center
                         gap-1.5 rounded-full
                         border border-white/80
                         px-3 py-1.5
                         text-caption font-medium
                         shadow-sm
                         <?= e($status['class']) ?>">

                <span
                    class="size-1.5 rounded-full bg-current"
                    aria-hidden="true">
                </span>

                <?= e($status['label']) ?>

            </span>

        </div>

        <!-- ชื่อโครงการ -->
        <h2 class="break-words text-section-title
                   font-semibold leading-snug
                   text-foreground">

            <?= e($tournamentName) ?>

        </h2>

        <!-- บทบาท -->
        <dl>

            <dt class="text-caption text-slate-600">
                บทบาทของคุณ
            </dt>

            <dd class="mt-1 flex items-center
                       justify-center gap-2
                       text-body font-medium
                       text-foreground">

                <i class="fa-solid fa-shield-halved
                          shrink-0 text-slate-600"
                    aria-hidden="true"></i>

                <span class="min-w-0 break-words">
                    <?= e($roleName) ?>
                </span>

            </dd>

        </dl>

        <!-- วันที่เริ่มต้นและสิ้นสุด -->
        <dl class="mt-auto grid grid-cols-2 gap-3
                   border-t border-slate-200/80 pt-4">

            <div class="min-w-0">

                <dt class="flex items-center
                           justify-center gap-1.5
                           text-caption text-slate-600">

                    <i class="fa-regular fa-calendar"
                        aria-hidden="true"></i>

                    วันเริ่มต้น

                </dt>

                <dd class="mt-1 break-words text-body
                           font-medium text-foreground">

                    <?= e((string) $startsOn) ?>

                </dd>

            </div>

            <div class="min-w-0">

                <dt class="flex items-center
                           justify-center gap-1.5
                           text-caption text-slate-600">

                    <i class="fa-regular fa-calendar-check"
                        aria-hidden="true"></i>

                    วันสิ้นสุด

                </dt>

                <dd class="mt-1 break-words text-body
                           font-medium text-foreground">

                    <?= e((string) $endsOn) ?>

                </dd>

            </div>

        </dl>

        <!-- Primary Action -->
        <a
            href="<?= e($dashboardUrl) ?>"
            aria-label="<?= e('เข้าโครงการ ' . $tournamentName) ?>"

            class="mx-auto flex min-h-11
                   w-fit max-w-full items-center
                   justify-center gap-2 rounded-xl
                   bg-primary px-8 py-3
                   text-center text-body
                   font-medium text-white
                   shadow-sm
                   transition-colors duration-200
                   hover:bg-primary-hover
                   focus-visible:outline-2
                   focus-visible:outline-offset-2
                   focus-visible:outline-primary">

            <span>เข้าโครงการ</span>

            <i class="fa-solid fa-arrow-right"
                aria-hidden="true"></i>

        </a>

    </div>

</article>