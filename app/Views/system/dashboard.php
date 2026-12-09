<?php

// หน้าที่: แสดงหน้า Dashboard ของระบบส่วนกลาง
// การทำงาน: แสดงข้อมูลผู้ใช้ที่ผ่านการตรวจสิทธิ์

declare(strict_types=1);

/** @var array $data */

// View ต้องถูกเรียกผ่านไฟล์ทางเข้าของระบบ
if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}
?>

<h1 class="mt-2 text-2xl font-semibold">
    ระบบส่วนกลาง
</h1>

<p class="mt-2 text-sm leading-6 text-slate-500">
    ยินดีต้อนรับ <?= e($data['user']['display_name']) ?>
</p>

<?php if ($data['can_manage_banners']): ?>
    <a href="system-banners.php"
        class="mt-6 inline-flex rounded-control bg-primary px-4 py-3 font-medium text-white hover:opacity-90">
        จัดการแบนเนอร์
    </a>
<?php endif; ?>

<div class="mt-6 max-w-auth rounded-panel border border-border bg-surface p-5">
    <h2 class="font-semibold text-slate-900">
        ข้อมูลบัญชี
    </h2>

    <dl class="mt-4 space-y-4">
        <div>
            <dt class="text-sm text-slate-500">
                ชื่อแสดงผล
            </dt>

            <dd class="mt-1 font-medium">
                <?= e($data['user']['display_name']) ?>
            </dd>
        </div>

        <div>
            <dt class="text-sm text-slate-500">
                อีเมล
            </dt>

            <dd class="mt-1 break-all text-sm">
                <?= e($data['user']['email']) ?>
            </dd>
        </div>

        <div>
            <dt class="text-sm text-slate-500">
                ระดับบัญชี
            </dt>

            <dd class="mt-1 font-medium text-blue-700">
                <?= e($data['user']['scope']) ?>
            </dd>
        </div>
    </dl>
</div>

<a
    href="auth-status.php"
    class="mt-6 inline-flex rounded-control border border-border px-4 py-3 font-medium hover:bg-nav-hover">
    ดูสถานะการเข้าสู่ระบบ
</a>
