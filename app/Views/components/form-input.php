<?php

// หน้าที่: สร้างช่องกรอกข้อมูลมาตรฐานที่ใช้ซ้ำได้ทั้งระบบ
// การทำงาน: แสดง Input, Label, Hint, Error
// และรองรับปุ่มแสดงและซ่อนรหัสผ่าน

/** @var array $field */

// เตรียมข้อมูลของ Input
$name = $field['name'];
$id = $field['id'] ?? $name;
$label = $field['label'];
$type = $field['type'] ?? 'text';

$value = $type === 'password'
    ? ''
    : (string) ($field['value'] ?? '');

$placeholder = $field['placeholder'] ?? '';
$autocomplete = $field['autocomplete'] ?? '';
$maxlength = $field['maxlength'] ?? null;

$required = $field['required'] ?? true;
$disabled = $field['disabled'] ?? false;

$hint = $field['hint'] ?? '';
$error = $field['error'] ?? '';

// แสดงปุ่มรูปดวงตาเฉพาะช่องรหัสผ่านที่ใช้งานได้
$showPasswordToggle = $type === 'password' && !$disabled;

// เว้นพื้นที่ด้านขวาสำหรับปุ่มแสดงรหัสผ่าน
$paddingClasses = $showPasswordToggle
    ? 'pl-3 pr-12'
    : 'px-3';

// เชื่อมข้อความอธิบายกับ Input สำหรับ Screen Reader
$describedBy = [];

if ($hint !== '') {
    $describedBy[] = $id . '-hint';
}

if ($error !== '') {
    $describedBy[] = $id . '-error';
}

// กำหนดรูปแบบ Input ตามสถานะ
$stateClasses = $error !== ''
    ? 'border-danger focus-visible:outline-danger'
    : 'border-muted focus:border-primary focus-visible:outline-primary';

?>

<div class="space-y-2">

    <!-- Label -->
    <label
        for="<?= e($id) ?>"
        class="block text-body font-medium text-foreground">

        <?= e($label) ?>

        <?php if ($required): ?>
            <span class="text-danger" aria-hidden="true">*</span>
        <?php endif; ?>

    </label>

    <!-- Input Wrapper -->
    <div class="relative">

        <input
            id="<?= e($id) ?>"
            name="<?= e($name) ?>"
            type="<?= e($type) ?>"
            value="<?= e($value) ?>"

            <?php if ($placeholder !== ''): ?>
            placeholder="<?= e($placeholder) ?>"
            <?php endif; ?>

            <?php if ($autocomplete !== ''): ?>
            autocomplete="<?= e($autocomplete) ?>"
            <?php endif; ?>

            <?php if ($maxlength !== null): ?>
            maxlength="<?= (int) $maxlength ?>"
            <?php endif; ?>

            <?php if ($required): ?>
            required
            <?php endif; ?>

            <?php if ($disabled): ?>
            disabled
            <?php endif; ?>

            <?php if ($error !== ''): ?>
            aria-invalid="true"
            <?php endif; ?>

            <?php if ($describedBy !== []): ?>
            aria-describedby="<?= e(implode(' ', $describedBy)) ?>"
            <?php endif; ?>

            class="block min-h-11 w-full rounded-control
                   border bg-surface py-2.5
                   font-sans text-base text-foreground
                   placeholder:text-muted sm:text-body
                   transition-colors duration-150
                   focus-visible:outline-2
                   focus-visible:outline-offset-2
                   disabled:cursor-not-allowed
                   disabled:border-border
                   disabled:bg-slate-100
                   disabled:text-muted
                   <?= e($paddingClasses) ?>
                   <?= e($stateClasses) ?>">

        <!-- ปุ่มแสดงและซ่อนรหัสผ่าน -->
        <?php if ($showPasswordToggle): ?>

            <button
                type="button"
                data-password-toggle
                aria-controls="<?= e($id) ?>"
                aria-label="แสดงรหัสผ่าน"
                title="แสดงรหัสผ่าน"
                hidden

                class="absolute right-0 top-1/2
                       size-11 -translate-y-1/2
                       cursor-pointer rounded-control
                       text-muted text-center
                       transition-colors duration-150
                       hover:text-foreground
                       focus-visible:outline-2
                       focus-visible:outline-primary">

                <i
                    class="fa-solid fa-eye"
                    aria-hidden="true">
                </i>

            </button>

        <?php endif; ?>

    </div>

    <!-- ข้อความอธิบายเพิ่มเติม -->
    <?php if ($hint !== ''): ?>

        <p
            id="<?= e($id) ?>-hint"
            class="text-caption leading-relaxed text-muted">

            <?= e($hint) ?>

        </p>

    <?php endif; ?>

    <!-- ข้อความแจ้งข้อผิดพลาด -->
    <?php if ($error !== ''): ?>

        <p
            id="<?= e($id) ?>-error"
            class="text-caption font-medium text-danger">

            <?= e($error) ?>

        </p>

    <?php endif; ?>

</div>