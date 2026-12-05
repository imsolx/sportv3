<?php

// หน้าที่: แสดงแบบฟอร์มเข้าสู่ระบบ
// การทำงาน: แสดงช่องอีเมล รหัสผ่าน และข้อความผลการเข้าสู่ระบบ

/** @var array $data */
?>

<p class="text-sm font-medium text-blue-600 flex justify-center">
    Sport V3
</p>

<h1 class="mt-2  text-2xl font-semibold flex justify-center">
    เข้าสู่ระบบ
</h1>

<p class="mt-2 text-sm text-slate-500 flex justify-center">
    ระบบประชาสัมพันธ์และรายงานผลการแข่งขันกีฬา
</p>

<?php if ($data['error'] !== ''): ?>
    <div
        role="alert"
        class="mt-5 flex items-center gap-1.5 text-body text-danger">

        <i class="fa-solid fa-circle-exclamation shrink-0"
            aria-hidden="true"></i>

        <span><?= e($data['error']) ?></span>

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
        class="mx-auto block w-fit whitespace-nowrap rounded-lg bg-blue-600 px-6 py-3 font-medium text-white transition hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 cursor-pointer">
        เข้าสู่ระบบ
    </button>
</form>
