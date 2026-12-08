<?php

declare(strict_types=1);

/** @var array $data */

/**
 * Phase 3.8.1 — Assigned Match Integration
 *
 * หน้าที่:
 * - แสดงรายการแมตช์ที่ได้รับมอบหมาย
 * - จัดกลุ่มผู้เข้าแข่งขันตาม Match ID
 * - แสดงสถานะ วัน เวลา และสนาม
 * - เชื่อมไปยังหน้าบันทึกผลการแข่งขัน
 *
 * การอนุญาตเข้าถึงผลจริง
 * ตรวจสอบซ้ำโดย Result Repository
 */

if (!defined('BASE_PATH')) {

    http_response_code(404);

    exit;
}


// ==========================================
// 1. Group Matches
// ==========================================

$matches = [];

foreach ($data['assigned_matches'] as $row) {

    $matchId = (string) $row['match_id'];

    $matches[$matchId]['match'] = $row;

    if ($row['team_name'] !== null) {

        $matches[$matchId]['teams'][(int) $row['slot_no']] = $row['team_name'];
    }
}


// ==========================================
// 2. Date and Time
// ==========================================

$zone = new DateTimeZone(
    $data['tournament']['timezone_name']
);

$localDate = static function (
    ?string $date
) use ($zone): string {

    if ($date === null) {

        return 'ยังไม่จัดตาราง';
    }

    return (new DateTimeImmutable(
        $date,
        new DateTimeZone('UTC')
    ))
        ->setTimezone($zone)
        ->format('d/m/Y H:i');
};


// ==========================================
// 3. Match Status Labels
// ==========================================

$statusLabels = [

    'DRAFT' => 'รอจัดตาราง',

    'SCHEDULED' => 'จัดตารางแล้ว',

    'LIVE' => 'กำลังแข่งขัน',

    'FINISHED' => 'แข่งขันเสร็จสิ้น',

    'POSTPONED' => 'เลื่อนการแข่งขัน',

    'CANCELLED' => 'ยกเลิกการแข่งขัน',

];


$statusClasses = [

    'DRAFT' =>
    'bg-background text-muted',

    'SCHEDULED' =>
    'bg-info-soft text-info',

    'LIVE' =>
    'bg-success-soft text-success',

    'FINISHED' =>
    'bg-background text-body',

    'POSTPONED' =>
    'bg-warning-soft text-warning',

    'CANCELLED' =>
    'bg-danger-soft text-danger',

];


// ==========================================
// 4. Scoring Mode Labels
// ==========================================

$scoringLabels = [

    'SCORE' => 'คะแนนสะสม',

    'SET' => 'คะแนนเป็นเซต',

    'ROUND' => 'คะแนนเป็นรอบ',

    'TIME' => 'จับเวลา',

    'DISTANCE' => 'วัดระยะทาง',

    'HEIGHT' => 'วัดความสูง',

];

?>

<section class="min-w-0 space-y-section">


    <!-- ==================================
         5. Page Header
    =================================== -->

    <header class="space-y-1">

        <h1 class="text-page-title font-semibold">

            แมตช์ที่ได้รับมอบหมาย

        </h1>

        <p class="text-menu text-muted">

            รายการแข่งขันที่คุณรับผิดชอบ

        </p>

    </header>


    <!-- ==================================
         6. Match List Summary
    =================================== -->

    <div class="flex flex-wrap items-center
                justify-between gap-2">

        <h2 class="text-section-title font-semibold">

            รายการแมตช์

        </h2>

        <span class="text-menu text-muted">

            ทั้งหมด <?= e((string) count($matches)) ?> แมตช์

        </span>

    </div>


    <!-- ==================================
         7. Empty State
    =================================== -->

    <?php if ($matches === []): ?>

        <div class="flex flex-col items-center
                    gap-3 rounded-panel
                    border border-border p-8
                    text-center">

            <div class="flex size-14 items-center
                        justify-center rounded-full
                        bg-background text-muted">

                <i
                    class="fa-solid fa-calendar-days
                           text-icon-lg"
                    aria-hidden="true">
                </i>

            </div>

            <h2 class="text-card-title font-semibold">

                ยังไม่มีแมตช์ที่ได้รับมอบหมาย

            </h2>

            <p class="text-menu text-muted">

                เมื่อได้รับมอบหมายการแข่งขัน
                รายการจะแสดงที่หน้านี้

            </p>

        </div>

    <?php endif; ?>


    <!-- ==================================
         8. Match Cards
    =================================== -->

    <div class="space-y-4">

        <?php foreach ($matches as $item): ?>

            <?php

            $match = $item['match'];

            $teams = $item['teams'] ?? [];

            ksort($teams);


            // ตรวจสอบสิทธิ์สำหรับแสดงปุ่ม
            // ไม่ใช้แทน Authorization ฝั่ง Backend

            $canOpenResult =

                (int) (
                    $match['can_open_result'] ?? 0
                ) === 1;


            // สร้าง URL จากข้อมูลจริงของแมตช์

            $resultUrl = 'tournament-results.php?'

                . http_build_query([

                    'tournament_id' =>
                    $match['tournament_id'],

                    'tournament_sport_id' =>
                    $match['tournament_sport_id'],

                    'match_id' =>
                    $match['match_id'],

                ]);


            $matchStatus = $match['status'];

            $statusText = $statusLabels[$matchStatus]
                ?? $matchStatus;

            $statusClass = $statusClasses[$matchStatus]
                ?? 'bg-background text-muted';

            ?>


            <article class="overflow-hidden
                            rounded-panel
                            border border-border
                            bg-surface">


                <!-- Match Header -->

                <div class="flex flex-wrap items-start
                            justify-between gap-3 p-4">

                    <div class="min-w-0 space-y-1">

                        <h2 class="text-card-title
                                   font-semibold">

                            <?= e(
                                $match['sport_name']
                                    . ' · '
                                    . $match['stage_name']
                            ) ?>

                        </h2>

                        <p class="text-caption text-muted">

                            <?= e($match['match_code']) ?>

                            · รอบ

                            <?= e(
                                (string) $match['round_no']
                            ) ?>

                        </p>

                    </div>

                    <span class="shrink-0 rounded-full
                                 px-3 py-1.5
                                 text-caption font-medium
                                 <?= e($statusClass) ?>">

                        <?= e($statusText) ?>

                    </span>

                </div>


                <!-- Match Participants -->

                <div class="px-4 pb-5">

                    <?php if (
                        count($teams) === 2
                        && isset($teams[1], $teams[2])
                    ): ?>

                        <!-- Two Team Match -->

                        <div class="grid
                                    grid-cols-[1fr_auto_1fr]
                                    items-center gap-3
                                    rounded-card
                                    bg-background p-4">


                            <!-- Team 1 -->

                            <div class="flex min-w-0
                                        flex-col items-center
                                        gap-2 text-center">

                                <i
                                    class="fa-solid
                                           fa-shield-halved
                                           text-3xl
                                           text-primary"

                                    aria-hidden="true">
                                </i>

                                <p class="wrap-break-word
                                          text-menu
                                          font-medium">

                                    <?= e($teams[1]) ?>

                                </p>

                            </div>


                            <span class="text-caption
                                         font-semibold
                                         text-muted">

                                VS

                            </span>


                            <!-- Team 2 -->

                            <div class="flex min-w-0
                                        flex-col items-center
                                        gap-2 text-center">

                                <i
                                    class="fa-solid
                                           fa-shield-halved
                                           text-3xl
                                           text-muted"

                                    aria-hidden="true">
                                </i>

                                <p class="wrap-break-word
                                          text-menu
                                          font-medium">

                                    <?= e($teams[2]) ?>

                                </p>

                            </div>

                        </div>

                    <?php elseif ($teams !== []): ?>

                        <!-- Multi-team / Pending Match -->

                        <div class="space-y-2 rounded-card
                                    bg-background p-4">

                            <p class="text-caption text-muted">

                                ผู้เข้าแข่งขัน

                            </p>

                            <?php foreach (
                                $teams as $slot => $teamName
                            ): ?>

                                <div class="flex
                                            items-center
                                            gap-3 text-menu">

                                    <span class="text-muted">

                                        <?= e(
                                            (string) $slot
                                        ) ?>.

                                    </span>

                                    <span class="min-w-0
                                                 wrap-break-word">

                                        <?= e($teamName) ?>

                                    </span>

                                </div>

                            <?php endforeach; ?>

                            <?php if (count($teams) === 1): ?>

                                <p class="text-caption
                                          text-muted">

                                    ยังต้องตรวจสอบความพร้อม
                                    ของผู้เข้าแข่งขัน

                                </p>

                            <?php endif; ?>

                        </div>

                    <?php else: ?>

                        <!-- No Participants -->

                        <div class="rounded-card
                                    bg-background p-5
                                    text-center
                                    text-menu text-muted">

                            รอผู้เข้าแข่งขัน

                        </div>

                    <?php endif; ?>

                </div>


                <!-- Match Footer -->

                <div class="flex flex-wrap
                            items-center
                            justify-between gap-4
                            border-t border-border p-4">


                    <!-- Match Metadata -->

                    <div class="min-w-0 space-y-2">

                        <p class="flex items-center gap-2
                                  text-caption text-muted">

                            <i
                                class="fa-regular
                                       fa-calendar"

                                aria-hidden="true">
                            </i>

                            <?= e(
                                $localDate(
                                    $match['starts_at']
                                )
                            ) ?>

                        </p>

                        <p class="flex items-center gap-2
                                  text-caption text-muted">

                            <i
                                class="fa-solid
                                       fa-location-dot"

                                aria-hidden="true">
                            </i>

                            <?= e(
                                $match['venue_name']
                                    ?? 'ยังไม่ระบุสนาม'
                            ) ?>

                        </p>

                        <p class="flex items-center gap-2
                                  text-caption text-muted">

                            <i
                                class="fa-solid
                                       fa-clipboard-list"

                                aria-hidden="true">
                            </i>

                            <?= e(
                                $scoringLabels[$match['scoring_mode']]
                                    ?? $match['scoring_mode']
                            ) ?>

                        </p>

                    </div>


                    <!-- Result Entry Button -->

                    <?php if ($canOpenResult): ?>

                        <a

                            href="<?= e($resultUrl) ?>"

                            class="inline-flex min-h-control
                                   w-full items-center
                                   justify-center gap-2
                                   rounded-control
                                   bg-primary px-4
                                   text-menu font-medium
                                   text-white
                                   transition-colors
                                   hover:bg-primary-hover
                                   focus-visible:outline-2
                                   focus-visible:outline-offset-2
                                   focus-visible:outline-primary
                                   sm:w-auto">

                            <i
                                class="fa-solid
                                       fa-clipboard-list"

                                aria-hidden="true">
                            </i>

                            บันทึกผลการแข่งขัน

                        </a>

                    <?php else: ?>

                        <span class="inline-flex
                                     items-center gap-2
                                     text-caption
                                     text-muted">

                            <i
                                class="fa-solid fa-lock"
                                aria-hidden="true">
                            </i>

                            ไม่มีหน้าที่บันทึกผล

                        </span>

                    <?php endif; ?>

                </div>

            </article>

        <?php endforeach; ?>

    </div>

</section>
