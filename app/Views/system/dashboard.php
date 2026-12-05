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

<p class="text-sm font-medium text-blue-600">
    Sport V3
</p>

<h1 class="mt-2 text-2xl font-semibold">
    ระบบส่วนกลาง
</h1>

<p class="mt-2 text-sm leading-6 text-slate-500">
    ยินดีต้อนรับ <?= e($data['user']['display_name']) ?>
</p>

<div class="mt-6 rounded-xl border border-slate-300 p-5">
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
    class="mt-6 block rounded-lg bg-blue-600 px-4 py-3 text-center font-medium text-white transition hover:bg-blue-700">
    ดูสถานะการเข้าสู่ระบบ
</a>

<form
    method="post"
    action="logout.php"
    class="mt-4">
    <input
        type="hidden"
        name="csrf_token"
        value="<?= e(csrf_token()) ?>">

    <button
        type="submit"
        class="w-full rounded-lg border border-slate-300 bg-white px-4 py-3 font-medium text-slate-700 transition hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">
        ออกจากระบบ
    </button>
</form>