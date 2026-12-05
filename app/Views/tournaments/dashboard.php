<?php

declare(strict_types=1);

/**
 * แสดงข้อมูลพื้นฐานของโครงการที่ผู้ใช้เข้าถึงได้
 * รับข้อมูลจาก TournamentDashboardController ผ่าน $data
 * และแสดงข้อความผิดพลาดเมื่อเปิดโครงการไม่ได้
 *
 * @var array $data
 */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

// เตรียมข้อมูลและชื่อสถานะสำหรับแสดงผล
$tournament = $data['tournament'] ?? null;

$statusLabels = [
    'DRAFT' => 'ฉบับร่าง',
    'PUBLISHED' => 'เผยแพร่แล้ว',
    'ONGOING' => 'กำลังดำเนินการ',
    'COMPLETED' => 'สิ้นสุดแล้ว',
    'CANCELLED' => 'ยกเลิก',
    'ARCHIVED' => 'เก็บถาวร',
];
?>

<p class="text-sm font-medium text-blue-600">
    พื้นที่โครงการ
</p>

<?php // แสดงข้อผิดพลาดแทนรายละเอียดโครงการ 
?>
<?php if ($data['error'] !== ''): ?>

    <h1 class="mt-2 text-2xl font-semibold">
        เปิดโครงการไม่ได้
    </h1>

    <div
        role="alert"
        class="mt-6 rounded-lg bg-red-50 p-4 text-sm text-red-700">
        <?= e($data['error']) ?>
    </div>

<?php elseif ($tournament !== null): ?>

    <?php
    $statusLabel = $statusLabels[$tournament['status']]
        ?? 'ไม่ทราบสถานะ';

    $description = trim(
        (string) ($tournament['description'] ?? '')
    );
    ?>

    <h1 class="mt-2 break-words text-2xl font-semibold">
        <?= e($tournament['name']) ?>
    </h1>

    <span class="mt-3 inline-flex rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-700">
        <?= e($statusLabel) ?>
    </span>

    <?php // บทบาทและช่วงเวลาของโครงการ 
    ?>
    <div class="mt-6 rounded-xl border border-slate-300 p-5">
        <h2 class="font-semibold">
            ข้อมูลโครงการ
        </h2>

        <dl class="mt-4 space-y-4 text-sm">
            <div>
                <dt class="text-slate-500">
                    บทบาทของคุณ
                </dt>
                <dd class="mt-1 font-medium text-blue-700">
                    <?= e($tournament['role_name']) ?>
                </dd>
            </div>

            <div>
                <dt class="text-slate-500">
                    วันเริ่มต้น
                </dt>
                <dd class="mt-1">
                    <?= e($tournament['starts_on'] ?? 'ยังไม่กำหนด') ?>
                </dd>
            </div>

            <div>
                <dt class="text-slate-500">
                    วันสิ้นสุด
                </dt>
                <dd class="mt-1">
                    <?= e($tournament['ends_on'] ?? 'ยังไม่กำหนด') ?>
                </dd>
            </div>

            <div>
                <dt class="text-slate-500">
                    เขตเวลา
                </dt>
                <dd class="mt-1">
                    <?= e($tournament['timezone_name']) ?>
                </dd>
            </div>
        </dl>
    </div>

    <?php // แสดงรายละเอียดเป็นข้อความ ไม่รัน HTML ที่อาจอยู่ในข้อมูล 
    ?>
    <div class="mt-4 rounded-xl border border-slate-300 p-5">
        <h2 class="font-semibold">
            รายละเอียด
        </h2>

        <p class="mt-3 whitespace-pre-line break-words text-sm leading-6 text-slate-600"><?= e(
                                                                                                $description !== ''
                                                                                                    ? $description
                                                                                                    : 'ยังไม่ระบุรายละเอียดโครงการ'
                                                                                            ) ?></p>
    </div>

<?php else: ?>

    <h1 class="mt-2 text-2xl font-semibold">
        ไม่พบข้อมูลโครงการ
    </h1>

    <p class="mt-4 text-sm text-slate-500">
        กรุณากลับไปเลือกรายการโครงการอีกครั้ง
    </p>

<?php endif; ?>

<?php // กลับไปยังรายการโครงการที่ได้รับมอบหมาย 
?>
<a
    href="tournaments.php"
    class="mt-6 block rounded-lg bg-blue-600 px-4 py-3 text-center font-medium text-white transition hover:bg-blue-700">
    กลับรายการโครงการ
</a>

<?php // ออกจากระบบด้วย POST พร้อมตรวจ CSRF ที่ปลายทาง 
?>
<form method="post" action="logout.php" class="mt-4">
    <input
        type="hidden"
        name="csrf_token"
        value="<?= e(csrf_token()) ?>">

    <button
        type="submit"
        class="w-full rounded-lg border border-slate-300 bg-white px-4 py-3 font-medium text-slate-700 transition hover:bg-slate-100">
        ออกจากระบบ
    </button>
</form>