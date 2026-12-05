<?php

/**
 * หน้าที่: แสดงรายการโครงการที่ผู้ใช้มีสิทธิ์เข้าถึง
 * การทำงาน: ค้นหาโครงการ จัดวาง Responsive Grid
 * และเรียกใช้ Tournament Card Component
 *
 * @var array $data
 */

declare(strict_types=1);

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

// รับรายการโครงการที่ผ่านการตรวจสอบสิทธิ์แล้ว
$tournaments = $data['tournaments'];
$totalCount = count($tournaments);

// รับคำค้นหาจาก GET Request
$search = $_GET['q'] ?? '';
$search = is_string($search) ? trim($search) : '';

// กรองเฉพาะรายการโครงการที่ได้รับอนุญาต
$filteredTournaments = $tournaments;

if ($search !== '') {
    $filteredTournaments = array_filter(
        $tournaments,
        static function (array $item) use ($search): bool {
            $name = (string) $item['name'];

            if (function_exists('mb_stripos')) {
                return mb_stripos(
                    $name,
                    $search,
                    0,
                    'UTF-8'
                ) !== false;
            }

            return stripos($name, $search) !== false;
        }
    );
}

$filteredCount = count($filteredTournaments);

?>

<!-- Page Heading -->
<div class="space-y-2">

    <h1 class="text-page-title font-semibold">
        โครงการของคุณ
    </h1>

    <p class="text-body leading-relaxed text-muted">
        เลือกโครงการที่ต้องการเข้าใช้งาน
    </p>

</div>

<?php if ($data['error'] !== ''): ?>

    <!-- Error State -->
    <div
        role="alert"
        class="mt-6 flex items-start gap-2
               text-body text-danger">

        <i class="fa-solid fa-circle-exclamation
                  mt-0.5 shrink-0"
            aria-hidden="true"></i>

        <span><?= e($data['error']) ?></span>

    </div>

<?php elseif ($totalCount === 0): ?>

    <!-- Empty State: ยังไม่มีโครงการ -->
    <section class="mt-8 rounded-panel border
                    border-border bg-surface
                    px-6 py-16 text-center">

        <div class="mx-auto flex size-16 items-center
                    justify-center rounded-full
                    bg-primary-soft text-primary">

            <i class="fa-solid fa-folder-open text-2xl"
                aria-hidden="true"></i>

        </div>

        <h2 class="mt-5 text-section-title font-semibold">
            ยังไม่มีโครงการ
        </h2>

        <p class="mx-auto mt-2 max-w-sm text-body
                  leading-relaxed text-muted">

            เมื่อคุณได้รับมอบหมายให้เป็นทีมงาน
            โครงการจะแสดงในหน้านี้

        </p>

    </section>

<?php else: ?>

    <!-- Search และจำนวนโครงการ -->
    <div class="mt-8 flex flex-wrap items-center
                justify-between gap-4">

        <form
            method="get"
            action="tournaments.php"
            role="search"
            class="flex w-full max-w-md flex-wrap
                   items-center gap-2">

            <div class="relative min-w-0 flex-1">

                <label
                    for="tournament-search"
                    class="sr-only">
                    ค้นหาชื่อโครงการ
                </label>

                <i class="fa-solid fa-magnifying-glass
                          pointer-events-none absolute
                          left-3 top-1/2 -translate-y-1/2
                          text-muted"
                    aria-hidden="true"></i>

                <input
                    id="tournament-search"
                    type="search"
                    name="q"
                    value="<?= e($search) ?>"
                    placeholder="ค้นหาชื่อโครงการ"
                    maxlength="100"

                    class="block min-h-11 w-full
                           rounded-control border
                           border-muted bg-surface
                           py-2.5 pl-10 pr-3
                           text-body
                           placeholder:text-muted
                           focus-visible:outline-2
                           focus-visible:outline-primary">

            </div>

            <button
                type="submit"
                class="min-h-11 cursor-pointer
                       rounded-control bg-primary
                       px-4 py-2 text-body
                       font-medium text-white
                       transition-colors
                       hover:bg-primary-hover
                       focus-visible:outline-2
                       focus-visible:outline-offset-2
                       focus-visible:outline-primary">

                ค้นหา

            </button>

            <?php if ($search !== ''): ?>

                <a
                    href="tournaments.php"
                    class="inline-flex min-h-11
                           items-center rounded-control
                           px-3 text-body text-muted
                           hover:bg-primary-soft
                           hover:text-primary
                           focus-visible:outline-2
                           focus-visible:outline-primary">

                    ล้างการค้นหา

                </a>

            <?php endif; ?>

        </form>

        <!-- จำนวนโครงการ -->
        <p class="text-body text-muted">

            <?php if ($search !== ''): ?>

                พบ <?= $filteredCount ?>
                จาก <?= $totalCount ?> โครงการ

            <?php else: ?>

                ทั้งหมด <?= $totalCount ?> โครงการ

            <?php endif; ?>

        </p>

    </div>

    <?php if ($filteredCount === 0): ?>

        <!-- Empty Search Result -->
        <section class="mt-6 rounded-panel border
                        border-border bg-surface
                        px-6 py-16 text-center">

            <div class="mx-auto flex size-16
                        items-center justify-center
                        rounded-full bg-background
                        text-muted">

                <i class="fa-solid fa-magnifying-glass text-2xl"
                    aria-hidden="true"></i>

            </div>

            <h2 class="mt-5 text-section-title font-semibold">
                ไม่พบโครงการที่ค้นหา
            </h2>

            <p class="mt-2 text-body text-muted">
                ลองใช้ชื่อโครงการหรือคำค้นหาอื่น
            </p>

            <a
                href="tournaments.php"
                class="mt-5 inline-flex min-h-11
                       items-center justify-center
                       rounded-control border border-border
                       px-4 py-2 text-body font-medium
                       hover:bg-background
                       focus-visible:outline-2
                       focus-visible:outline-primary">

                แสดงโครงการทั้งหมด

            </a>

        </section>

    <?php else: ?>

        <!-- Tournament Grid -->
        <section
            aria-label="รายการโครงการ"
            class="mt-6 grid gap-6
                   grid-cols-[repeat(auto-fill,minmax(min(100%,320px),1fr))]">

            <?php foreach ($filteredTournaments as $tournament): ?>

                <?php
                require __DIR__
                    . '/../components/tournament-card.php';
                ?>

            <?php endforeach; ?>

        </section>

    <?php endif; ?>

<?php endif; ?>

<!-- Logout ชั่วคราวก่อนเชื่อมต่อ Workspace Header -->
<?php if (empty($data['workspace_header_enabled'])): ?>

    <form method="post" action="logout.php" class="mt-8">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= e(csrf_token()) ?>">

        <button
            type="submit"
            class="flex min-h-11 w-full cursor-pointer
                   items-center justify-center gap-2
                   rounded-control border border-border
                   bg-surface px-4 py-2
                   text-body font-medium
                   hover:bg-background
                   focus-visible:outline-2
                   focus-visible:outline-primary">

            <i class="fa-solid fa-right-from-bracket"
                aria-hidden="true"></i>

            ออกจากระบบ

        </button>

    </form>

<?php endif; ?>