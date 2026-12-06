<?php

declare(strict_types=1);

/**
 * หน้าที่: แสดงฟอร์มสร้างทัวร์นาเมนท์
 * การทำงาน:
 * - แสดงข้อมูลทั่วไป กำหนดการ และ Branding
 * - นำ Form Input Component กลับมาใช้ซ้ำ
 * - แสดงข้อความผิดพลาดและข้อมูลเดิม
 * - รองรับ Responsive Layout และ CSRF
 *
 * @var array $data
 */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

// ==========================================
// 1. เตรียมข้อมูลสำหรับ View
// ==========================================

$form = $data['form'] ?? [];

$error = (string) ($data['error'] ?? '');

$showForm = ($data['show_form'] ?? false) === true;

// อ่านเฉพาะค่าที่เป็นข้อความ
$formValue = static function (
    string $key
) use ($form): string {

    $value = $form[$key] ?? '';

    return is_string($value) ? $value : '';
};

// เรียกใช้ Form Input Component เดิม
$renderInput = static function (
    array $field
): void {

    require BASE_PATH
        . '/app/Views/components/form-input.php';
};

?>

<div class="mx-auto w-full max-w-4xl">

    <!-- ======================================
         2. Page Heading
    ======================================= -->

    <div class="space-y-4">

        <a
            href="tournaments.php"
            class="inline-flex min-h-11 items-center
                   gap-2 rounded-control px-2
                   text-menu font-medium text-muted
                   hover:bg-background
                   hover:text-foreground
                   focus-visible:outline-2
                   focus-visible:outline-primary">

            <i class="fa-solid fa-arrow-left"
                aria-hidden="true"></i>

            <span>โครงการของคุณ</span>

        </a>

        <div class="space-y-2">

            <h1 class="text-page-title
                       font-semibold text-foreground">

                สร้างทัวร์นาเมนท์

            </h1>

            <p class="text-menu leading-relaxed text-muted">

                กำหนดข้อมูลพื้นฐานของทัวร์นาเมนท์ใหม่

            </p>

        </div>

    </div>


    <!-- ======================================
         3. Error State
    ======================================= -->

    <?php if ($error !== ''): ?>

        <div
            id="tournament-create-error"
            role="alert"
            class="mt-6 flex items-start gap-3
                   rounded-card border border-danger/20
                   bg-danger-soft p-4
                   text-menu text-danger">

            <i class="fa-solid fa-circle-exclamation
                      mt-0.5 shrink-0 text-icon-md"
                aria-hidden="true"></i>

            <div class="min-w-0 space-y-1">

                <p class="font-medium break-words">
                    <?= e($error) ?>
                </p>

                <?php if ($showForm): ?>

                    <p class="text-caption leading-relaxed">
                        หากเคยเลือกไฟล์รูปภาพ
                        กรุณาเลือกไฟล์ใหม่ก่อนส่งแบบฟอร์ม
                    </p>

                <?php endif; ?>

            </div>

        </div>

    <?php endif; ?>


    <?php if ($showForm): ?>

        <!-- ==================================
             4. Tournament Create Form
        =================================== -->

        <form
            id="tournament-create-form"
            method="post"
            action="tournament-create.php"
            enctype="multipart/form-data"
            class="mt-6"
            <?php if ($error !== ''): ?>
            aria-describedby="tournament-create-error"
            <?php endif; ?>>

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrf_token()) ?>">

            <p class="mb-4 text-caption text-muted">

                ช่องที่มีเครื่องหมาย
                <span class="font-medium text-danger">*</span>
                จำเป็นต้องกรอก

            </p>

            <div class="divide-y divide-border
                        rounded-panel border border-border
                        bg-surface">


                <!-- ==========================
                     4.1 ข้อมูลทั่วไป
                =========================== -->

                <section
                    aria-labelledby="general-heading"
                    class="space-y-5 p-5 sm:p-6">

                    <h2
                        id="general-heading"
                        class="flex items-center gap-3
                               text-section-title
                               font-semibold text-foreground">

                        <i class="fa-solid fa-file-lines
                                  shrink-0 text-icon-md"
                            aria-hidden="true"></i>

                        ข้อมูลทั่วไป

                    </h2>

                    <?php

                    $renderInput([
                        'name' => 'name',
                        'id' => 'tournament-name',
                        'label' => 'ชื่อทัวร์นาเมนท์',
                        'value' => $formValue('name'),
                        'placeholder' => 'ระบุชื่อทัวร์นาเมนท์',
                        'maxlength' => 255,
                        'required' => true,
                    ]);

                    ?>

                    <div class="grid min-w-0 gap-5
                                sm:grid-cols-2">

                        <?php

                        $renderInput([
                            'name' => 'short_name',
                            'id' => 'tournament-short-name',
                            'label' => 'ชื่อย่อ',
                            'value' => $formValue('short_name'),
                            'placeholder' => 'เช่น TECHED GAMES',
                            'maxlength' => 40,
                            'required' => false,
                        ]);

                        $renderInput([
                            'name' => 'organizer_name',
                            'id' => 'tournament-organizer',
                            'label' => 'หน่วยงานผู้จัด',
                            'value' => $formValue('organizer_name'),
                            'placeholder' => 'ระบุหน่วยงานผู้จัด',
                            'maxlength' => 255,
                            'required' => false,
                        ]);

                        ?>

                    </div>

                    <!-- รายละเอียดโครงการ -->

                    <div class="space-y-2">

                        <label
                            for="tournament-description"
                            class="block text-menu
                                   font-medium text-foreground">

                            รายละเอียดทัวร์นาเมนท์

                        </label>

                        <textarea
                            id="tournament-description"
                            name="description"
                            rows="4"
                            maxlength="5000"
                            placeholder="รายละเอียดเพิ่มเติม"
                            aria-describedby="description-hint"
                            class="block w-full resize-y
                                   rounded-control border
                                   border-muted bg-surface
                                   px-3 py-2.5
                                   font-sans text-base
                                   text-foreground
                                   placeholder:text-muted
                                   sm:text-menu
                                   focus:border-primary
                                   focus-visible:outline-2
                                   focus-visible:outline-offset-2
                                   focus-visible:outline-primary"><?= e($formValue('description')) ?></textarea>

                        <p
                            id="description-hint"
                            class="text-caption text-muted">

                            ไม่เกิน 5,000 ตัวอักษร

                        </p>

                    </div>

                </section>


                <!-- ==========================
                     4.2 กำหนดการและสถานที่
                =========================== -->

                <section
                    aria-labelledby="schedule-heading"
                    class="space-y-5 p-5 sm:p-6">

                    <h2
                        id="schedule-heading"
                        class="flex items-center gap-3
                               text-section-title
                               font-semibold text-foreground">

                        <i class="fa-solid fa-calendar-days
                                  shrink-0 text-icon-md"
                            aria-hidden="true"></i>

                        กำหนดการและสถานที่

                    </h2>

                    <div class="grid min-w-0 gap-5
                                sm:grid-cols-2">

                        <?php

                        $renderInput([
                            'name' => 'starts_on',
                            'id' => 'tournament-starts-on',
                            'label' => 'วันเริ่มต้น',
                            'type' => 'date',
                            'value' => $formValue('starts_on'),
                            'required' => false,
                        ]);

                        $renderInput([
                            'name' => 'ends_on',
                            'id' => 'tournament-ends-on',
                            'label' => 'วันสิ้นสุด',
                            'type' => 'date',
                            'value' => $formValue('ends_on'),
                            'required' => false,
                        ]);

                        ?>

                    </div>

                    <?php

                    $renderInput([
                        'name' => 'location_text',
                        'id' => 'tournament-location',
                        'label' => 'สถานที่จัดการแข่งขัน',
                        'value' => $formValue('location_text'),
                        'placeholder' => 'ระบุสถานที่จัดการแข่งขัน',
                        'maxlength' => 255,
                        'required' => false,
                    ]);

                    ?>

                </section>


                <!-- ==========================
                     4.3 ภาพลักษณ์ทัวร์นาเมนท์
                =========================== -->

                <section
                    aria-labelledby="branding-heading"
                    class="space-y-5 p-5 sm:p-6">

                    <h2
                        id="branding-heading"
                        class="flex items-center gap-3
                               text-section-title
                               font-semibold text-foreground">

                        <i class="fa-solid fa-images
                                  shrink-0 text-icon-md"
                            aria-hidden="true"></i>

                        ภาพลักษณ์ทัวร์นาเมนท์

                    </h2>


                    <!-- Tournament Image Upload -->

                    <div class="grid min-w-0 grid-cols-1
                                items-start gap-6 md:grid-cols-2">

                        <?php

                        // โลโก้ทัวร์นาเมนท์
                        $imageUpload = [
                            'kind' => 'logo',
                            'name' => 'logo',
                            'label' => 'โลโก้ทัวร์นาเมนท์',
                        ];

                        require __DIR__
                            . '/../components/image-upload.php';


                        // ภาพปกทัวร์นาเมนท์
                        $imageUpload = [
                            'kind' => 'cover',
                            'name' => 'cover',
                            'label' => 'ภาพปกทัวร์นาเมนท์',
                        ];

                        require __DIR__
                            . '/../components/image-upload.php';

                        unset($imageUpload);

                        ?>

                    </div>


                </section>


                <!-- ==========================
                     4.4 Form Actions
                =========================== -->

                <div class="flex flex-col gap-4
                            bg-background p-5
                            rounded-b-panel
                            sm:flex-row sm:items-center
                            sm:justify-between sm:p-6">

                    <p class="text-caption leading-relaxed
                              text-muted">

                        ทัวร์นาเมนท์จะถูกสร้างเป็นฉบับร่าง
                        และยังไม่เผยแพร่สู่สาธารณะ

                    </p>

                    <div class="flex shrink-0 flex-wrap
                                items-center justify-end gap-3">

                        <a
                            href="tournaments.php"
                            class="inline-flex min-h-11
                                   items-center justify-center
                                   rounded-control border
                                   border-border bg-surface
                                   px-4 py-2 text-menu
                                   font-medium text-foreground
                                   hover:bg-background
                                   focus-visible:outline-2
                                   focus-visible:outline-primary">

                            ยกเลิก

                        </a>

                        <button
                            type="submit"
                            class="inline-flex min-h-11
                                   cursor-pointer items-center
                                   justify-center gap-2
                                   rounded-control bg-primary
                                   px-5 py-2 text-menu
                                   font-semibold text-white
                                   transition-colors
                                   hover:bg-primary-hover
                                   focus-visible:outline-2
                                   focus-visible:outline-offset-2
                                   focus-visible:outline-primary">

                            <i class="fa-solid fa-plus"
                                aria-hidden="true"></i>

                            สร้างทัวร์นาเมนท์

                        </button>

                    </div>

                </div>

            </div>

        </form>

        <!-- Image Upload Component Script -->
        <script
            src="assets/js/image-upload.js"
            defer>
        </script>

    <?php endif; ?>

</div>
