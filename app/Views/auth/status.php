<?php

// หน้าที่: แสดงสถานะผู้ใช้หลังเข้าสู่ระบบ
// การทำงาน: แสดงข้อมูลบัญชีและทางเลือกในการออกจากระบบ

/** @var array $data */
?>

<p class="text-sm font-medium text-emerald-700">
    เข้าสู่ระบบสำเร็จ
</p>

<h1 class="mt-2 text-2xl font-semibold">
    ยินดีต้อนรับ
</h1>

<dl class="mt-6 space-y-4">
    <div>
        <dt class="text-sm text-slate-500">ชื่อ</dt>
        <dd class="mt-1 font-medium">
            <?= e($data['user']['display_name']) ?>
        </dd>
    </div>

    <div>
        <dt class="text-sm text-slate-500">อีเมล</dt>
        <dd class="mt-1 break-all">
            <?= e($data['user']['email']) ?>
        </dd>
    </div>

    <div>
        <dt class="text-sm text-slate-500">ระดับบัญชี</dt>
        <dd class="mt-1 font-medium">
            <?= e($data['user']['scope']) ?>
        </dd>
    </div>
</dl>

<p class="mt-6 rounded-lg bg-blue-100 p-4 text-sm text-slate-700">
    ระบบตรวจ Session กับฐานข้อมูลแล้ว
    ขั้นตอนต่อไปคือกำหนดสิทธิ์และแยกหน้าการทำงาน
</p>