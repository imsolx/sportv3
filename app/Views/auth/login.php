<?php

// หน้าที่: แสดงแบบฟอร์มเข้าสู่ระบบ
// การทำงาน: แสดงช่องอีเมล รหัสผ่าน และข้อความผลการเข้าสู่ระบบ

/** @var array $data */
?>

<p class="text-sm font-medium text-blue-600">
    Sport V3
</p>

<h1 class="mt-2 text-2xl font-semibold">
    เข้าสู่ระบบ
</h1>

<p class="mt-2 text-sm text-slate-500">
    ระบบประชาสัมพันธ์และรายงานผลการแข่งขันกีฬา
</p>

<?php if ($data['error'] !== ''): ?>
    <div
        role="alert"
        class="mt-5 rounded-lg bg-red-50 p-4 text-sm text-red-700">
        <?= e($data['error']) ?>
    </div>
<?php endif; ?>

<form method="post" action="login.php" class="mt-6 space-y-5">
    <input
        type="hidden"
        name="csrf_token"
        value="<?= e(csrf_token()) ?>">

    <?php
    $fields = [
        [
            'name' => 'email',
            'label' => 'อีเมล',
            'type' => 'email',
            'value' => $data['email'],
            'maxlength' => 254,
            'autocomplete' => 'username',
        ],
        [
            'name' => 'password',
            'label' => 'รหัสผ่าน',
            'type' => 'password',
            'value' => '',
            'maxlength' => 72,
            'autocomplete' => 'current-password',
        ],
    ];
    ?>

    <?php foreach ($fields as $field): ?>
        <?php
        require __DIR__ . '/../components/form-input.php';
        ?>
    <?php endforeach; ?>

    <button
        type="submit"
        class="w-full rounded-lg bg-blue-600 px-4 py-3 font-medium text-white transition hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 cursor-pointer">
        เข้าสู่ระบบ
    </button>
</form>