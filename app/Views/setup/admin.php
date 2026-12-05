<?php

// หน้าที่: แสดงหน้าสร้าง System Admin
// การทำงาน: แสดงแบบฟอร์ม ผลสำเร็จ หรือสถานะที่มีบัญชีแล้ว

/** @var array $data */
?>

<p class="text-sm font-medium text-blue-600">
    ตั้งค่าระบบครั้งแรก
</p>

<h1 class="mt-2 text-2xl font-semibold">
    สร้าง System Admin
</h1>

<?php if ($data['blocked']): ?>

    <p class="mt-6 rounded-lg bg-amber-50 p-4 text-sm text-amber-800">
        มีบัญชี System Admin แล้ว
        กรุณาลบไฟล์ public/setup-admin.php
    </p>

<?php elseif ($data['success']): ?>

    <p class="mt-6 rounded-lg bg-emerald-50 p-4 text-sm text-emerald-800">
        สร้างบัญชีสำเร็จแล้ว
    </p>

    <p class="mt-4 text-sm text-slate-600">
        อีเมล: <?= e($data['old']['email']) ?>
    </p>

    <p class="mt-3 text-sm text-slate-600">
        กรุณาลบไฟล์ public/setup-admin.php
        ขั้นตอนถัดไปคือสร้างหน้าเข้าสู่ระบบ
    </p>

<?php else: ?>

    <p class="mt-2 text-sm text-slate-500">
        บัญชีสำหรับดูแลระบบส่วนกลาง
    </p>

    <?php if ($data['error'] !== ''): ?>
        <div
            role="alert"
            class="mt-5 rounded-lg bg-red-50 p-4 text-sm text-red-700">
            <?= e($data['error']) ?>
        </div>
    <?php endif; ?>

    <form method="post" class="mt-6 space-y-5">
        <input
            type="hidden"
            name="csrf_token"
            value="<?= e(csrf_token()) ?>">

        <?php
        $fields = [
            [
                'name' => 'display_name',
                'label' => 'ชื่อแสดงผล',
                'type' => 'text',
                'value' => $data['old']['display_name'],
                'maxlength' => 160,
                'autocomplete' => 'name',
            ],
            [
                'name' => 'email',
                'label' => 'อีเมล',
                'type' => 'email',
                'value' => $data['old']['email'],
                'maxlength' => 254,
                'autocomplete' => 'username',
            ],
            [
                'name' => 'password',
                'label' => 'รหัสผ่าน',
                'type' => 'password',
                'value' => '',
                'maxlength' => 72,
                'autocomplete' => 'new-password',
            ],
            [
                'name' => 'password_confirmation',
                'label' => 'ยืนยันรหัสผ่าน',
                'type' => 'password',
                'value' => '',
                'maxlength' => 72,
                'autocomplete' => 'new-password',
            ],
        ];
        ?>

        <?php foreach ($fields as $field): ?>
            <?php
            require __DIR__ . '/../components/form-input.php';
            ?>
        <?php endforeach; ?>

        <p class="text-xs leading-5 text-slate-500">
            รหัสผ่าน 12–72 ไบต์
            แนะนำใช้อักษรอังกฤษร่วมกับตัวเลข
        </p>

        <button
            type="submit"
            class="w-full rounded-lg bg-blue-600 px-4 py-3 font-medium text-white transition hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">
            สร้างบัญชี
        </button>
    </form>

<?php endif; ?>