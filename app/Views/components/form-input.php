<?php

// หน้าที่: แสดงช่องกรอกข้อมูลที่ใช้ซ้ำในฟอร์ม
// การทำงาน: รับรายละเอียด field แล้วสร้าง label และ input

/** @var array $field */
?>
<div>
    <label
        for="<?= e($field['name']) ?>"
        class="mb-2 block text-sm font-medium text-slate-700">
        <?= e($field['label']) ?>
    </label>

    <input
        id="<?= e($field['name']) ?>"
        name="<?= e($field['name']) ?>"
        type="<?= e($field['type']) ?>"
        value="<?= e($field['value']) ?>"
        maxlength="<?= (int) $field['maxlength'] ?>"
        autocomplete="<?= e($field['autocomplete']) ?>"
        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
        required>
</div>