<?php

declare(strict_types=1);

/** @var array $data */

/**
 * Phase 3.8.1 — Result Entry View
 *
 * หน้าที่:
 * - แสดงข้อมูลแมตช์และทีมที่เข้าร่วมแข่งขัน
 * - แสดงคะแนนและ Revision ล่าสุด
 * - แสดงกติกาและสถานะผลการแข่งขัน
 * - เตรียม UI สำหรับบันทึกคะแนน SCORE
 *
 * รับข้อมูลจาก TournamentResultService
 * ผ่าน public/tournament-results.php
 *
 * Phase นี้ยังไม่ส่งข้อมูลลงฐานข้อมูล
 */

if (!defined('BASE_PATH')) {

    http_response_code(404);

    exit;
}


// ==========================================
// 1. Prepare View Data
// ==========================================

$context = $data['context'];

$participants = $data['participants'];

$latestResult = $data['latest_result'];

$resultLines = $data['result_lines'];

$messages = $data['score_blocker_messages'];

$canPreview = $data['can_preview_score_form'];

$isDemo = $data['is_demo_context'];


// ==========================================
// 2. Status Labels
// ==========================================

$matchStatuses = [

    'DRAFT' => 'รอจัดตาราง',

    'SCHEDULED' => 'จัดตารางแล้ว',

    'LIVE' => 'กำลังแข่งขัน',

    'FINISHED' => 'แข่งขันเสร็จสิ้น',

    'POSTPONED' => 'เลื่อนการแข่งขัน',

    'CANCELLED' => 'ยกเลิกการแข่งขัน',

];

$resultStatuses = [

    'DRAFT' => 'บันทึกร่าง',

    'SUBMITTED' => 'รอตรวจสอบ',

    'APPROVED' => 'อนุมัติแล้ว',

    'REJECTED' => 'ส่งกลับแก้ไข',

    'VOID' => 'ยกเลิกผล',

];

$scoringLabels = [

    'SCORE' => 'คะแนนสะสม',

    'SET' => 'คะแนนเป็นเซต',

    'ROUND' => 'คะแนนเป็นรอบ',

    'TIME' => 'จับเวลา',

    'DISTANCE' => 'วัดระยะทาง',

    'HEIGHT' => 'วัดความสูง',

];

$outcomeLabels = [

    'WIN' => 'ชนะ',

    'DRAW' => 'เสมอ',

    'LOSS' => 'แพ้',

    'PLACED' => 'จัดอันดับ',

    'DNS' => 'ไม่เริ่มแข่งขัน',

    'DNF' => 'แข่งขันไม่จบ',

    'DQ' => 'ถูกตัดสิทธิ์',

];

$resultStatus = $latestResult['status'] ?? null;

$resultStatusText = $resultStatuses[$resultStatus ?? '']
    ?? 'ยังไม่มีผลการแข่งขัน';

$resultStatusClass = match ($resultStatus) {

    'APPROVED' => 'bg-success-soft text-success',

    'SUBMITTED' => 'bg-info-soft text-info',

    'REJECTED', 'VOID' => 'bg-danger-soft text-danger',

    default => 'bg-background text-muted',
};


// ==========================================
// 3. Prepare Existing Scores
// ==========================================

// เชื่อมคะแนนกับ Participant ID
// ไม่อ้างอิงคะแนนด้วยลำดับของ Array

$linesByParticipant = [];

foreach ($resultLines as $line) {

    $linesByParticipant[(string) $line['participant_id']] = $line;
}


// แสดงคะแนนโดยตัดเลขศูนย์หลังทศนิยม
// ไม่แปลง DECIMAL เป็น float

$formatScore = static function ($value): string {

    if ($value === null) {

        return '';
    }

    $value = (string) $value;

    return str_contains($value, '.')

        ? rtrim(rtrim($value, '0'), '.')

        : $value;
};


// ==========================================
// 4. Date and Time
// ==========================================

$zone = new DateTimeZone(
    $context['timezone_name']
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
// 5. Score Interface Readiness
// ==========================================

// MVP รองรับ SCORE แบบสองทีม

$isTwoTeamScore =

    $context['scoring_mode'] === 'SCORE'

    && $context['purpose'] === 'COMPETITION'

    && in_array(
        $context['stage_format'],
        ['ROUND_ROBIN', 'KNOCKOUT'],
        true
    )

    && count($participants) === 2

    && array_map(
        static fn(array $p): int =>
        (int) $p['slot_no'],
        $participants
    ) === [1, 2];


// ==========================================
// 6. Shared UI Classes
// ==========================================

$scoreInputClass = '

    w-full min-w-0 rounded-control

    border border-border bg-surface

    px-2 py-3 text-center text-3xl

    font-semibold tabular-nums

    text-foreground

    placeholder:text-disabled

    focus-visible:outline-2

    focus-visible:outline-primary

    read-only:bg-background

';

?>

<section class="min-w-0 space-y-section">


    <!-- ==================================
         7. Page Header
    =================================== -->

    <header class="space-y-3">

        <a
            href="<?= e($data['back_url']) ?>"

            class="inline-flex items-center gap-2
                   text-menu text-muted
                   hover:text-primary">

            <i
                class="fa-solid fa-arrow-left"
                aria-hidden="true">
            </i>

            กลับหน้าการแข่งขัน

        </a>

        <h1 class="text-page-title font-semibold">

            บันทึกผลการแข่งขัน

        </h1>

        <p class="text-menu text-muted">

            ระบุคะแนนและผลการแข่งขันของแต่ละทีม

        </p>

    </header>


    <!-- ==================================
         8. Match Information
    =================================== -->

    <section class="space-y-4">

        <div class="flex flex-wrap items-start
                    justify-between gap-3">

            <div class="min-w-0">

                <h2 class="text-section-title
                           font-semibold">

                    <?= e($context['sport_name']) ?>

                </h2>

                <p class="text-menu text-muted">

                    <?= e($context['stage_name']) ?>

                    · รอบ
                    <?= e((string) $context['round_no']) ?>

                    ·
                    <?= e($context['match_code']) ?>

                </p>

            </div>

            <span class="rounded-full px-3 py-1.5
                         text-caption font-medium
                         <?= e($resultStatusClass) ?>">

                <?= e($resultStatusText) ?>

            </span>

        </div>


        <!-- วัน เวลา และสนาม -->

        <div class="flex flex-wrap gap-x-5 gap-y-2
                    text-menu text-muted">

            <span class="inline-flex items-center gap-2">

                <i
                    class="fa-regular fa-calendar"
                    aria-hidden="true">
                </i>

                <?= e($localDate($context['starts_at'])) ?>

            </span>

            <span class="inline-flex items-center gap-2">

                <i
                    class="fa-solid fa-location-dot"
                    aria-hidden="true">
                </i>

                <?= e(
                    $context['venue_name']
                        ?? 'ยังไม่ระบุสนาม'
                ) ?>

            </span>

            <span class="inline-flex items-center gap-2">

                <i
                    class="fa-regular fa-clock"
                    aria-hidden="true">
                </i>

                <?= e(
                    $matchStatuses[$context['match_status']]
                        ?? $context['match_status']
                ) ?>

            </span>

        </div>

    </section>


    <!-- ==================================
         9. Readiness Messages
    =================================== -->

    <?php if ($messages !== []): ?>

        <div class="flex items-start gap-3
                    rounded-card bg-warning-soft
                    p-4 text-menu text-warning">

            <i
                class="fa-solid fa-circle-exclamation
                       mt-1 shrink-0"
                aria-hidden="true">
            </i>

            <div class="min-w-0 space-y-1">

                <?php foreach ($messages as $message): ?>

                    <p><?= e($message) ?></p>

                <?php endforeach; ?>

            </div>

        </div>

    <?php endif; ?>


    <!-- ==================================
         10. Scoreboard
    =================================== -->

    <section class="overflow-hidden rounded-panel
                    border border-border bg-surface">

        <div class="flex flex-wrap items-center
                    justify-between gap-2
                    border-b border-border px-5 py-4">

            <h2 class="text-card-title font-semibold">

                คะแนนการแข่งขัน

            </h2>

            <span class="text-caption text-muted">

                <?= e(
                    $scoringLabels[$context['scoring_mode']]
                        ?? $context['scoring_mode']
                ) ?>

            </span>

        </div>


        <?php if ($isTwoTeamScore): ?>

            <div class="grid grid-cols-2 gap-4
                        p-4 sm:gap-8 sm:p-8">

                <?php foreach ($participants as $participant): ?>

                    <?php

                    $participantId = (string)
                    $participant['participant_id'];

                    $line = $linesByParticipant[$participantId] ?? null;

                    $score = $formatScore(
                        $line['score_value'] ?? null
                    );

                    $teamName = (string)
                    $participant['team_name'];

                    $teamColor = (string) (
                        $participant['color_hex']
                        ?? '#64748b'
                    );

                    // จำกัดรูปแบบสีที่ใช้ใน CSS
                    if (!preg_match(
                        '/\A#[0-9a-fA-F]{6}\z/',
                        $teamColor
                    )) {

                        $teamColor = '#64748b';
                    }

                    ?>

                    <div class="flex min-w-0 flex-col
                                items-center gap-3">

                        <!-- Team Icon -->

                        <div class="flex size-20
                                    items-center justify-center
                                    rounded-panel bg-background">

                            <i
                                class="fa-solid
                                       fa-shield-halved
                                       text-4xl"

                                style="color: <?= e($teamColor) ?>"

                                aria-hidden="true">
                            </i>

                        </div>


                        <!-- Team Name -->

                        <div class="min-w-0 text-center">

                            <p class="text-caption text-muted">

                                ทีม
                                <?= e(
                                    (string) $participant['slot_no']
                                ) ?>

                            </p>

                            <h3 class="min-h-12 wrap-break-word
                                       text-card-title
                                       font-semibold">

                                <?= e($teamName) ?>

                            </h3>

                        </div>


                        <!-- Score Input: Preview Only -->

                        <label
                            for="score-<?= e($participantId) ?>"

                            class="text-caption text-muted">

                            คะแนน

                        </label>

                        <input

                            id="score-<?= e($participantId) ?>"

                            type="text"

                            inputmode="decimal"

                            maxlength="19"

                            autocomplete="off"

                            value="<?= e($score) ?>"

                            placeholder="–"

                            aria-label="<?= e(
                                            'คะแนน ' . $teamName
                                        ) ?>"

                            <?php if (!$canPreview): ?>

                            readonly

                            <?php endif; ?>

                            class="<?= e($scoreInputClass) ?>">

                        <?php if ($line !== null): ?>

                            <p class="text-caption text-muted">

                                ผลเดิม:

                                <?= e(
                                    $outcomeLabels[$line['outcome']]
                                        ?? $line['outcome']
                                ) ?>

                            </p>

                        <?php endif; ?>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <!-- Unsupported or incomplete match -->

            <div class="space-y-4 p-5">

                <p class="text-menu text-muted">

                    แมตช์นี้ยังไม่รองรับฟอร์มคะแนนแบบสองทีม
                    หรือมีผู้เข้าแข่งขันไม่ครบ

                </p>

                <?php foreach ($participants as $participant): ?>

                    <?php

                    $line = $linesByParticipant[(string) $participant['participant_id']] ?? null;

                    ?>

                    <div class="flex items-center
                                justify-between gap-3
                                border-b border-border pb-3">

                        <span class="min-w-0 text-menu">

                            <?= e($participant['team_name']) ?>

                        </span>

                        <span class="shrink-0 font-semibold">

                            <?= e(
                                $formatScore(
                                    $line['score_value'] ?? null
                                ) ?: (
                                    isset($line['score_value'])
                                    ? '0'
                                    : '–'
                                )
                            ) ?>

                        </span>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>


        <!-- Scoring Rules -->

        <div class="space-y-3 border-t
                    border-border bg-background p-5">

            <div class="flex flex-wrap items-center
                        justify-between gap-2 text-menu">

                <span class="text-muted">

                    กติกาเวอร์ชัน

                </span>

                <span class="font-medium">

                    <?= e((string) $context['version_no']) ?>

                </span>

            </div>

            <div class="flex flex-wrap items-center
                        justify-between gap-2 text-menu">

                <span class="text-muted">

                    การตัดสินคะแนน

                </span>

                <span class="font-medium">

                    <?= (int) $context['lower_is_better'] === 1

                        ? 'คะแนนต่ำกว่าได้เปรียบ'

                        : 'คะแนนสูงกว่าได้เปรียบ' ?>

                </span>

            </div>

            <div class="flex flex-wrap items-center
                        justify-between gap-2 text-menu">

                <span class="text-muted">

                    ผลเสมอตามกติกา

                </span>

                <span class="font-medium">

                    <?= (int) $context['allow_draw'] === 1

                        ? 'อนุญาต'

                        : 'ไม่อนุญาต' ?>

                </span>

            </div>

            <?php if ($context['stage_format'] === 'KNOCKOUT'): ?>

                <p class="text-caption text-muted">

                    การแข่งขันแบบแพ้คัดออก
                    ต้องมีผู้ชนะสำหรับการเลื่อนรอบ

                </p>

            <?php endif; ?>

        </div>

    </section>


    <!-- ==================================
         11. Result Note
    =================================== -->

    <section class="space-y-2">

        <label
            for="result-note"

            class="text-card-title font-semibold">

            หมายเหตุผลการแข่งขัน

        </label>

        <textarea

            id="result-note"

            rows="3"

            maxlength="1000"

            placeholder="ระบุรายละเอียดเพิ่มเติม..."

            <?php if (!$canPreview): ?>

            readonly

            <?php endif; ?>

            class="w-full resize-y rounded-control
                   border border-border bg-surface
                   p-3 text-body
                   placeholder:text-disabled
                   focus-visible:outline-2
                   focus-visible:outline-primary
                   read-only:bg-background"><?= e(
                                                (string) (
                                                    $latestResult['note'] ?? ''
                                                )
                                            ) ?></textarea>

    </section>


    <!-- ==================================
         12. Latest Result Revision
    =================================== -->

    <?php if ($latestResult !== null): ?>

        <section class="space-y-2 rounded-card
                        border border-border p-4">

            <h2 class="text-card-title font-semibold">

                ข้อมูลผลการแข่งขันล่าสุด

            </h2>

            <p class="text-menu text-muted">

                Revision
                <?= e(
                    (string) $latestResult['revision_no']
                ) ?>

                · <?= e($resultStatusText) ?>

            </p>

            <?php if ($latestResult['submitted_at'] !== null): ?>

                <p class="text-caption text-muted">

                    ส่งตรวจสอบ:

                    <?= e(
                        $localDate(
                            $latestResult['submitted_at']
                        )
                    ) ?>

                </p>

            <?php endif; ?>

            <?php if ($latestResult['approved_at'] !== null): ?>

                <p class="text-caption text-muted">

                    เวลาที่เคยอนุมัติ:

                    <?= e(
                        $localDate(
                            $latestResult['approved_at']
                        )
                    ) ?>

                </p>

            <?php endif; ?>

        </section>

    <?php endif; ?>


    <!-- ==================================
         13. Action Buttons
    =================================== -->

    <!-- ยังไม่มี Form POST ใน Phase นี้ -->

    <footer class="space-y-3 border-t
                   border-border pt-4">

        <div class="flex flex-wrap
                    items-center justify-end gap-3">

            <a

                href="<?= e($data['back_url']) ?>"

                class="inline-flex min-h-control
                       items-center justify-center
                       rounded-control border
                       border-border px-4
                       text-menu font-medium
                       hover:bg-background">

                กลับ

            </a>

            <button

                type="button"

                disabled

                class="min-h-control cursor-not-allowed
                       rounded-control border
                       border-border bg-background
                       px-4 text-menu font-medium
                       text-disabled">

                บันทึกร่าง

            </button>

            <button

                type="button"

                disabled

                class="min-h-control cursor-not-allowed
                       rounded-control bg-primary
                       px-4 text-menu font-medium
                       text-white opacity-40">

                ส่งตรวจสอบ

            </button>

        </div>

        <p class="text-right text-caption text-muted">

            โหมดตัวอย่างหน้าบันทึกผล
            ยังไม่สามารถบันทึกข้อมูลลงระบบได้

        </p>

    </footer>

</section>
