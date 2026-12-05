<?php

/**
 * หน้าที่: แสดงหน้าภาพรวมโครงการกีฬา
 * การทำงาน: แสดงสถานะ ข้อมูลพื้นฐาน และรายละเอียด
 * ของโครงการที่ผู้ใช้ได้รับอนุญาตให้เข้าถึง
 *
 * @var array $data
 */

declare(strict_types=1);

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

// รับข้อมูลที่ผ่านการตรวจสอบจาก Controller
$tournament = $data['tournament'] ?? null;
$error = (string) ($data['error'] ?? '');

// กำหนดข้อความและสีตามสถานะโครงการ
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
            class="flex items-start gap-2
                   text-body text-danger">

            <i class="fa-solid fa-circle-exclamation
                      mt-0.5 shrink-0"
                aria-hidden="true"></i>

            <span><?= e($error) ?></span>

        </div>

    </section>

<?php elseif (is_array($tournament)): ?>

    <?php

    // เตรียมข้อมูลสำหรับแสดงผล
    $status = $statusOptions[$tournament['status']] ?? [
        'label' => 'ไม่ทราบสถานะ',
        'class' => 'bg-slate-100 text-slate-700',
    ];

    $description = trim(
        (string) ($tournament['description'] ?? '')
    );

    // จัดกลุ่มข้อมูลที่ใช้รูปแบบการแสดงผลเดียวกัน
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

        [
            'label' => 'เขตเวลา',
            'value' => $tournament['timezone_name'],
            'icon' => 'fa-regular fa-clock',
        ],

        [
            'label' => 'บทบาทของคุณ',
            'value' => $tournament['role_name'],
            'icon' => 'fa-solid fa-shield-halved',
        ],

    ];

    ?>

    <!-- Page Heading -->
    <div class="space-y-2">

        <h1 class="text-page-title font-semibold">
            ภาพรวมโครงการ
        </h1>

        <p class="text-body text-muted">
            ข้อมูลและสถานะของโครงการปัจจุบัน
        </p>

    </div>

    <!-- Project Overview -->
    <section
        aria-labelledby="project-overview-title"
        class="mt-8 rounded-panel
               border border-border
               bg-background p-5 sm:p-6">

        <!-- สถานะและชื่อโครงการ -->
        <div class="space-y-3">

            <span class="inline-flex items-center
                         gap-1.5 rounded-full
                         px-3 py-1.5
                         text-caption font-medium
                         <?= e($status['class']) ?>">

                <span
                    class="size-1.5 rounded-full
                           bg-current"
                    aria-hidden="true">
                </span>

                <?= e($status['label']) ?>

            </span>

            <h2
                id="project-overview-title"
                class="break-words
                       text-section-title
                       font-semibold leading-relaxed">

                <?= e((string) $tournament['name']) ?>

            </h2>

        </div>

        <!-- รายละเอียดพื้นฐานของโครงการ -->
        <dl class="mt-5 grid grid-cols-1
                   gap-x-8 gap-y-6
                   border-t border-border pt-5
                   sm:grid-cols-2">

            <?php foreach ($projectDetails as $detail): ?>

                <div class="flex min-w-0
                            items-start gap-3">

                    <!-- Detail Icon -->
                    <div class="flex size-10 shrink-0
                                items-center justify-center
                                rounded-control
                                border border-border
                                bg-surface text-muted"
                        aria-hidden="true">

                        <i class="<?= e($detail['icon']) ?>"></i>

                    </div>

                    <div class="min-w-0 flex-1">

                        <dt class="text-caption text-muted">

                            <?= e($detail['label']) ?>

                        </dt>

                        <dd class="mt-1 break-words
                                   text-body font-medium
                                   text-foreground">

                            <?= e((string) $detail['value']) ?>

                        </dd>

                    </div>

                </div>

            <?php endforeach; ?>

        </dl>

    </section>

    <!-- Project Description -->
    <section
        aria-labelledby="project-description-title"
        class="mt-8">

        <h2
            id="project-description-title"
            class="text-section-title font-semibold">

            รายละเอียดโครงการ

        </h2>

        <div class="mt-4 rounded-card
                    border border-border
                    bg-surface p-5 sm:p-6">

            <?php if ($description !== ''): ?>

                <p class="whitespace-pre-line
                          break-words text-body
                          leading-relaxed
                          text-foreground"><?= e($description) ?></p>

            <?php else: ?>

                <p class="text-body text-muted">
                    ยังไม่ระบุรายละเอียดโครงการ
                </p>

            <?php endif; ?>

        </div>

    </section>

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

<!-- Navigation สำรองก่อนเชื่อม Dashboard Layout -->
<?php if (empty($data['dashboard_navigation_enabled'])): ?>

    <div class="mt-8 space-y-3">

        <a
            href="tournaments.php"
            class="flex min-h-11 w-full
                   items-center justify-center
                   gap-2 rounded-control
                   bg-primary px-4 py-2
                   text-body font-medium
                   text-white
                   transition-colors
                   hover:bg-primary-hover
                   focus-visible:outline-2
                   focus-visible:outline-offset-2
                   focus-visible:outline-primary">

            <i class="fa-solid fa-arrow-left"
                aria-hidden="true"></i>

            <span>กลับรายการโครงการ</span>

        </a>

        <!-- ออกจากระบบผ่าน POST และ CSRF -->
        <form method="post" action="logout.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrf_token()) ?>">

            <button
                type="submit"
                class="flex min-h-11 w-full
                       cursor-pointer items-center
                       justify-center gap-2
                       rounded-control
                       border border-border
                       bg-surface px-4 py-2
                       text-body font-medium
                       transition-colors
                       hover:bg-background
                       focus-visible:outline-2
                       focus-visible:outline-primary">

                <i class="fa-solid fa-right-from-bracket"
                    aria-hidden="true"></i>

                <span>ออกจากระบบ</span>

            </button>

        </form>

    </div>

<?php endif; ?>