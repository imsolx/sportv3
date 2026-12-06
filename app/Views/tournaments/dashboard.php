<?php

/**
 * หน้าที่: แสดงหน้าภาพรวมโครงการกีฬา
 * การทำงาน:
 * - แสดงสถานะและระยะเวลาดำเนินโครงการ
 * - ใช้ Global Design System
 * - จัดลำดับความสำคัญของข้อมูล
 * - รองรับ Error State และ Empty State
 *
 * @var array $data
 */

declare(strict_types=1);

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

// รับข้อมูลจาก Controller
$tournament = $data['tournament'] ?? null;
$error = (string) ($data['error'] ?? '');

$hasNavigation = !empty($data['dashboard_navigation_enabled']);

// กำหนดรูปแบบสถานะโครงการ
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

?>

<?php if ($error !== ''): ?>

    <!-- Error State -->
    <section class="space-y-4">

        <h1 class="text-page-title font-semibold">
            เปิดโครงการไม่ได้
        </h1>

        <div
            role="alert"
            class="flex items-start gap-3
                   text-body text-danger">

            <i
                class="fa-solid fa-circle-exclamation
                       mt-0.5 shrink-0 text-icon-md"
                aria-hidden="true">
            </i>

            <span><?= e($error) ?></span>

        </div>

    </section>

<?php elseif (is_array($tournament)): ?>

    <?php

    // เตรียมสถานะโครงการ
    $status = $statusOptions[$tournament['status'] ?? ''] ?? [
        'label' => 'ไม่ทราบสถานะ',
        'class' => 'bg-slate-100 text-slate-700',
    ];

    $description = trim(
        (string) ($tournament['description'] ?? '')
    );

    // แสดงเฉพาะข้อมูลที่จำเป็น
    $projectDetails = [

        [
            'label' => 'วันเริ่มต้น',
            'value' => $tournament['starts_on']
                ?? 'ยังไม่กำหนด',
            'icon' => 'fa-regular fa-calendar',
        ],

        [
            'label' => 'วันสิ้นสุด',
            'value' => $tournament['ends_on']
                ?? 'ยังไม่กำหนด',
            'icon' => 'fa-regular fa-calendar-check',
        ],

    ];

    // แสดงบทบาทสำรองกรณีไม่มี Header
    if (!$hasNavigation) {

        $projectDetails[] = [

            'label' => 'บทบาทของคุณ',
            'value' => $tournament['role_name']
                ?? 'ไม่ระบุ',
            'icon' => 'fa-solid fa-shield-halved',

        ];
    }

    ?>

    <!-- Overview Container -->
    <div class="space-y-section">

        <!-- Page Heading -->
        <div class="space-y-2">

            <h1 class="text-page-title
                       font-semibold text-foreground">

                ภาพรวมโครงการ

            </h1>

            <p class="text-body text-muted">

                ข้อมูลและสถานะของโครงการปัจจุบัน

            </p>

        </div>

        <!-- Project Information -->
        <section
            aria-labelledby="project-overview-title"

            class="rounded-panel
                   border border-border
                   bg-background
                   p-4 sm:p-card">

            <!-- Section Header -->
            <div class="flex flex-wrap
                        items-center justify-between
                        gap-3">

                <h2
                    id="project-overview-title"

                    class="text-section-title
                           font-semibold
                           text-foreground">

                    ข้อมูลโครงการ

                </h2>

                <!-- Project Status -->
                <span class="inline-flex shrink-0
                             items-center gap-1.5
                             rounded-full px-3 py-1.5
                             text-caption font-medium
                             <?= e($status['class']) ?>">

                    <span
                        class="size-1.5 rounded-full
                               bg-current"
                        aria-hidden="true">
                    </span>

                    <?= e($status['label']) ?>

                </span>

            </div>

            <!-- ชื่อโครงการสำรอง -->
            <?php if (!$hasNavigation): ?>

                <p class="mt-3 break-words
                          text-card-title font-medium">

                    <?= e((string) $tournament['name']) ?>

                </p>

            <?php endif; ?>

            <!-- Project Details -->
            <dl class="mt-4 grid grid-cols-1
                       gap-x-8 gap-y-5
                       border-t border-border
                       pt-4 sm:grid-cols-2">

                <?php foreach ($projectDetails as $detail): ?>

                    <!--
                        จัดไอคอนด้านซ้าย
                        และรักษาโครงสร้าง dt/dd
                    -->
                    <div class="relative min-h-control
                                min-w-0 pl-14">

                        <dt class="text-caption text-muted">

                            <!-- Detail Icon -->
                            <span
                                class="absolute left-0 top-0
                                       flex size-control
                                       items-center justify-center
                                       rounded-control
                                       bg-nav-active
                                       text-icon-md
                                       text-nav-active-text"

                                aria-hidden="true">

                                <i class="<?= e($detail['icon']) ?>">
                                </i>

                            </span>

                            <?= e($detail['label']) ?>

                        </dt>

                        <!-- Detail Value -->
                        <dd class="mt-1 break-words
                                   text-card-title
                                   font-semibold
                                   text-foreground">

                            <?= e((string) $detail['value']) ?>

                        </dd>

                    </div>

                <?php endforeach; ?>

            </dl>

        </section>

        <!-- Project Description -->
        <section
            aria-labelledby="project-description-title"
            class="space-y-3">

            <!-- Section Heading -->
            <div class="flex items-center gap-3">

                <i
                    class="fa-regular fa-file-lines
                           shrink-0 text-icon-md
                           text-nav-icon"

                    aria-hidden="true">
                </i>

                <h2
                    id="project-description-title"

                    class="text-section-title
                           font-semibold
                           text-foreground">

                    รายละเอียดโครงการ

                </h2>

            </div>

            <!-- Description Content -->
            <div class="rounded-card
                        border border-border
                        bg-surface
                        p-4 sm:p-card">

                <?php if ($description !== ''): ?>

                    <p class="whitespace-pre-line
                              break-words
                              text-body
                              leading-relaxed
                              text-body"><?= e($description) ?></p>

                <?php else: ?>

                    <p class="text-body text-muted">

                        ยังไม่ระบุรายละเอียดโครงการ

                    </p>

                <?php endif; ?>

            </div>

        </section>

    </div>

<?php else: ?>

    <!-- Empty State -->
    <section class="space-y-3">

        <h1 class="text-page-title font-semibold">

            ไม่พบข้อมูลโครงการ

        </h1>

        <p class="text-body text-muted">

            กรุณากลับไปเลือกรายการโครงการอีกครั้ง

        </p>

    </section>

<?php endif; ?>

<!-- Navigation สำรองเมื่อไม่มี Dashboard Layout -->
<?php if (!$hasNavigation): ?>

    <div class="mt-8 space-y-3">

        <a
            href="tournaments.php"

            class="flex min-h-control w-full
                   items-center justify-center
                   gap-2 rounded-control
                   bg-primary px-4 py-2
                   text-menu font-medium
                   text-white transition-colors
                   hover:bg-primary-hover
                   focus-visible:outline-2
                   focus-visible:outline-offset-2
                   focus-visible:outline-primary">

            <i
                class="fa-solid fa-arrow-left"
                aria-hidden="true">
            </i>

            <span>กลับรายการโครงการ</span>

        </a>

        <!-- Logout ผ่าน POST และ CSRF -->
        <form method="post" action="logout.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrf_token()) ?>">

            <button
                type="submit"

                class="flex min-h-control
                       w-full cursor-pointer
                       items-center justify-center
                       gap-2 rounded-control
                       border border-border
                       bg-surface px-4 py-2
                       text-menu font-medium
                       text-nav-text
                       transition-colors
                       hover:bg-nav-hover
                       focus-visible:outline-2
                       focus-visible:outline-primary">

                <i
                    class="fa-solid fa-right-from-bracket"
                    aria-hidden="true">
                </i>

                <span>ออกจากระบบ</span>

            </button>

        </form>

    </div>

<?php endif; ?>