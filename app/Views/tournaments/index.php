<?php

declare(strict_types=1);

/**
 * แสดงรายการโครงการที่ผู้ใช้ได้รับมอบหมาย
 * รับข้อมูลจาก TournamentController ผ่าน $data
 * พร้อมลิงก์เปิด Dashboard ของแต่ละโครงการ
 *
 * @var array $data
 */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

// กำหนดชื่อและสีสำหรับสถานะโครงการ
$statusOptions = [
    'DRAFT' => [
        'label' => 'ฉบับร่าง',
        'class' => 'bg-slate-100 text-slate-700',
    ],
    'PUBLISHED' => [
        'label' => 'เผยแพร่แล้ว',
        'class' => 'bg-blue-100 text-blue-700',
    ],
    'ONGOING' => [
        'label' => 'กำลังดำเนินการ',
        'class' => 'bg-emerald-50 text-emerald-800',
    ],
    'COMPLETED' => [
        'label' => 'สิ้นสุดแล้ว',
        'class' => 'bg-slate-100 text-slate-700',
    ],
    'CANCELLED' => [
        'label' => 'ยกเลิก',
        'class' => 'bg-red-50 text-red-700',
    ],
    'ARCHIVED' => [
        'label' => 'เก็บถาวร',
        'class' => 'bg-amber-50 text-amber-800',
    ],
];
?>

<p class="text-sm font-medium text-blue-600">
    Sport V3
</p>

<h1 class="mt-2 text-2xl font-semibold">
    โครงการของคุณ
</h1>

<p class="mt-2 text-sm leading-6 text-slate-500">
    รายการโครงการที่คุณได้รับมอบหมายให้ร่วมดำเนินงาน
</p>

<?php // แสดงข้อผิดพลาดก่อน หากมีจะไม่แสดงรายการโครงการ 
?>
<?php if ($data['error'] !== ''): ?>

    <div
        role="alert"
        class="mt-6 rounded-lg bg-red-50 p-4 text-sm text-red-700">
        <?= e($data['error']) ?>
    </div>

<?php elseif ($data['tournaments'] === []): ?>

    <div class="mt-6 rounded-xl border border-slate-300 p-5">
        <h2 class="font-medium">
            ยังไม่มีโครงการที่คุณเข้าถึงได้
        </h2>

        <p class="mt-2 text-sm leading-6 text-slate-500">
            เมื่อได้รับมอบหมายเป็นทีมงาน
            โครงการจะแสดงในหน้านี้
        </p>
    </div>

<?php else: ?>

    <p class="mt-6 text-sm text-slate-500">
        ทั้งหมด <?= count($data['tournaments']) ?> โครงการ
    </p>

    <div class="mt-4 space-y-4">
        <?php foreach ($data['tournaments'] as $tournament): ?>
            <?php
            // เตรียมสถานะสำหรับการ์ดโครงการปัจจุบัน
            $status = $statusOptions[$tournament['status']] ?? [
                'label' => 'ไม่ทราบสถานะ',
                'class' => 'bg-slate-100 text-slate-700',
            ];
            ?>

            <article class="rounded-xl border border-slate-300 p-5">
                <span
                    class="inline-flex rounded-full px-3 py-1 text-xs font-medium <?= e($status['class']) ?>">
                    <?= e($status['label']) ?>
                </span>

                <h2 class="mt-3 text-lg font-semibold">
                    <?= e($tournament['name']) ?>
                </h2>

                <dl class="mt-4 space-y-3 text-sm">
                    <div>
                        <dt class="text-slate-500">
                            บทบาทของคุณ
                        </dt>
                        <dd class="mt-1 font-medium">
                            <?= e($tournament['role_name']) ?>
                        </dd>
                    </div>

                    <div>
                        <dt class="text-slate-500">
                            วันเริ่มต้น
                        </dt>
                        <dd class="mt-1">
                            <?= e(
                                $tournament['starts_on']
                                    ?? 'ยังไม่กำหนด'
                            ) ?>
                        </dd>
                    </div>

                    <div>
                        <dt class="text-slate-500">
                            วันสิ้นสุด
                        </dt>
                        <dd class="mt-1">
                            <?= e(
                                $tournament['ends_on']
                                    ?? 'ยังไม่กำหนด'
                            ) ?>
                        </dd>
                    </div>
                </dl>

                <?php // ปุ่มอยู่ภายในการ์ดและส่งรหัสโครงการนี้เท่านั้น 
                ?>
                <a
                    href="tournament-dashboard.php?tournament_id=<?= e(
                                                                        rawurlencode(
                                                                            (string) $tournament['tournament_id']
                                                                        )
                                                                    ) ?>"
                    class="mt-5 block rounded-lg bg-blue-600 px-4 py-3 text-center font-medium text-white transition hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">
                    เข้าโครงการ
                </a>
            </article>

        <?php endforeach; ?>
    </div>

<?php endif; ?>

<?php // ส่งคำขอออกจากระบบแบบ POST พร้อม CSRF token 
?>
<form method="post" action="logout.php" class="mt-6">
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