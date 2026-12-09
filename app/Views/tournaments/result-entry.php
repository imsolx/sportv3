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

// Review Feedback จาก Repository (File 06)
$reviewFeedback = is_array($data['review_feedback'] ?? null)
    ? $data['review_feedback']
    : null;

$messages = $data['score_blocker_messages'];

$shortMessages = [
    'แมตช์ยังไม่อยู่ในสถานะที่พร้อมบันทึกผล' => 'แมตช์ยังไม่พร้อมบันทึกผล',
    'โครงการอยู่ระหว่างจัดเตรียม สามารถดูตัวอย่างหน้าบันทึกผลได้เท่านั้น' => 'โครงการยังจัดเตรียมอยู่ · ดูอย่างเดียว',
];
if ($context['stage_format'] === 'KNOCKOUT') {
    $shortMessages['กำลังรอผลการแข่งขันจากแมตช์ก่อนหน้า'] =
        'ยังยืนยันทีมที่ผ่านเข้ารอบจากผลอนุมัติต้นทางไม่ได้';
}
$messages = array_unique(array_map(
    static fn(string $message): string => $shortMessages[$message] ?? $message,
    $messages
));


$isDemo = ($data['is_demo_context'] ?? false) === true;

$notice = (string) ($data['notice'] ?? '');

$error = (string) ($data['error'] ?? '');

$httpStatus = (int) ($data['http_status'] ?? 200);

$conflict = ($data['conflict'] ?? false) === true;

$formInput = is_array($data['form_input'] ?? null)

    ? $data['form_input']

    : null;

$writeVersions = $data['write_versions'] ?? [];

$csrfToken = (string) ($data['csrf_token'] ?? '');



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
// Review Feedback Presentation
// ==========================================

$reviewDecisionLabels = [
    'APPROVE' => 'อนุมัติผลการแข่งขัน',
    'REJECT' => 'ไม่อนุมัติผลการแข่งขัน',
    'REQUEST_CHANGES' => 'ส่งกลับแก้ไข',
];

$reviewDecision = (string) (
    $reviewFeedback['decision'] ?? ''
);

$reviewedResultId = (string) (
    $reviewFeedback['result_id'] ?? ''
);

$currentResultId = (string) (
    $latestResult['result_id'] ?? ''
);

$reviewedResultStatus = (string) (
    $reviewFeedback['result_status'] ?? ''
);

$hasReviewFeedback =
    $reviewFeedback !== null
    && $latestResult !== null
    && $reviewedResultId !== ''
    && $currentResultId !== ''
    && isset($reviewDecisionLabels[$reviewDecision]);


// แยกคำตัดสินของ Revision ปัจจุบัน
// ออกจากคำตัดสินของ Revision ก่อนหน้า

$isCurrentReview =
    $hasReviewFeedback
    && $reviewedResultId === $currentResultId;

$isHistoricalReview =
    $hasReviewFeedback
    && !$isCurrentReview;


// แยก REJECT และ REQUEST_CHANGES
// เฉพาะการแสดงผล ไม่เปลี่ยนสถานะในฐานข้อมูล

if (
    $isCurrentReview
    && $resultStatus === 'REJECTED'
) {
    $resultStatusText = match ($reviewDecision) {
        'REJECT' => 'ไม่อนุมัติ',
        'REQUEST_CHANGES' => 'ส่งกลับแก้ไข',
        default => 'ไม่ผ่านการตรวจสอบ',
    };
}


// กำหนดรูปแบบกล่อง Feedback

$reviewTitle = $reviewDecisionLabels[$reviewDecision]
    ?? 'ความคิดเห็นจากผู้ตรวจสอบ';

$reviewPanelClass = 'border-border bg-surface';
$reviewAccentClass = 'text-muted';
$reviewIcon = 'fa-solid fa-comment-dots';

if (
    $isCurrentReview
    && $reviewedResultStatus === 'APPROVED'
    && $reviewDecision === 'APPROVE'
) {

    $reviewPanelClass = 'border-border bg-success-soft';
    $reviewAccentClass = 'text-success';
    $reviewIcon = 'fa-solid fa-circle-check';
} elseif (
    $isCurrentReview
    && $reviewedResultStatus === 'REJECTED'
    && $reviewDecision === 'REQUEST_CHANGES'
) {

    $reviewPanelClass = 'border-border bg-warning-soft';
    $reviewAccentClass = 'text-warning';
    $reviewIcon = 'fa-solid fa-circle-exclamation';
} elseif (
    $isCurrentReview
    && $reviewedResultStatus === 'REJECTED'
    && $reviewDecision === 'REJECT'
) {

    $reviewPanelClass = 'border-border bg-danger-soft';
    $reviewAccentClass = 'text-danger';
    $reviewIcon = 'fa-solid fa-circle-xmark';
}


// กรณีผลถูก VOID ในอนาคต
// ห้ามแสดงคำอนุมัติเก่าเป็นสถานะที่ยังมีผล

if ($reviewedResultStatus === 'VOID') {

    $reviewTitle = 'คำตัดสินเดิม: ' . $reviewTitle;
    $reviewPanelClass = 'border-border bg-background';
    $reviewAccentClass = 'text-muted';
    $reviewIcon = 'fa-solid fa-clock-rotate-left';
}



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

// การแสดงผลไม่ใช่การอนุญาตให้เขียนข้อมูล
$isKnockoutScore = $context['scoring_mode'] === 'SCORE'
    && $context['purpose'] === 'COMPETITION'
    && $context['stage_format'] === 'KNOCKOUT';

$participantSlots = array_map(
    static fn(array $p): int => (int) $p['slot_no'],
    $participants
);
$hasTwoTeamSlots = count($participants) === 2
    && $participantSlots === [1, 2];

$knockoutRuleReady = $isKnockoutScore
    && array_key_exists('group_id', $context)
    && $context['group_id'] === null
    && in_array($context['allow_draw'] ?? null, [0, '0', false], true);

// Missing flag fails closed. The repository verifies the actual incoming outcomes.
$knockoutDependenciesReady =
    ($data['has_unresolved_dependencies'] ?? null) === false;

$missingSlots = array_values(array_diff([1, 2], $participantSlots));
$waitingForTeams = $knockoutRuleReady
    && $missingSlots !== []
    && count($participants) <= 2
    && count(array_unique($participantSlots)) === count($participantSlots)
    && array_diff($participantSlots, [1, 2]) === [];

$isTwoTeamScore = $context['scoring_mode'] === 'SCORE'
    && $context['purpose'] === 'COMPETITION'
    && in_array($context['stage_format'], ['ROUND_ROBIN', 'KNOCKOUT'], true)
    && $hasTwoTeamSlots;


// ==========================================
// Score Write Permission
// ==========================================

$versionsValid =

    is_string($writeVersions['match_version'] ?? null)

    && is_string($writeVersions['result_id'] ?? null)

    && is_string($writeVersions['result_version'] ?? null);


// ตรวจ Version เดิมเมื่อเกิด Validation Error

if ($httpStatus === 422 && $formInput !== null) {

    foreach (
        ['match_version', 'result_id', 'result_version']
        as $key
    ) {

        if (
            ($formInput['write_versions'][$key] ?? null)

            !== ($writeVersions[$key] ?? null)
        ) {

            $versionsValid = false;

            $conflict = true;
        }
    }
}


// อนุญาตให้กรอกคะแนนเฉพาะการแข่งขันจริง

$canEdit =

    $isTwoTeamScore

    && (!$isKnockoutScore || (
        $knockoutRuleReady && $knockoutDependenciesReady
    ))

    && !$isDemo

    && !$conflict

    && $versionsValid

    && $csrfToken !== ''

    && in_array($httpStatus, [200, 422], true)

    && ($data['can_edit'] ?? false) === true;


$canSave =

    $canEdit

    && ($data['can_save'] ?? false) === true;


$canSubmit =

    $canEdit

    && ($data['can_submit'] ?? false) === true;


$hasWriteForm = $canSave || $canSubmit;

$canEdit = $hasWriteForm;


// ==========================================
// Restore Validation Input
// ==========================================

// คืนค่าคะแนนเมื่อ Validation Error เท่านั้น
// ไม่ใช้คะแนนจาก Request เก่าทับ Snapshot ล่าสุด

$restoreInput =

    $httpStatus === 422

    && $canEdit

    && $formInput !== null;


$postedScores = $restoreInput

    ? ($formInput['scores'] ?? [])

    : [];


$resultNote = $restoreInput

    ? (string) ($formInput['note'] ?? '')

    : (string) ($latestResult['note'] ?? '');




// ==========================================
// 6. Shared UI Classes
// ==========================================

$scoreInputClass = '

    w-full min-w-0 rounded-control

    border border-border bg-surface

    min-h-control px-3 py-2 text-center text-section-title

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

    <header class="flex flex-wrap-reverse items-center justify-between gap-x-4 gap-y-1">

        <h1 class="text-page-title font-semibold">บันทึกผลการแข่งขัน</h1>

        <a
            href="<?= e($data['back_url']) ?>"

            class="inline-flex min-h-control items-center gap-2
                   text-menu text-muted
                   hover:text-primary">

            <i
                class="fa-solid fa-arrow-left"
                aria-hidden="true">
            </i>

            กลับหน้าการแข่งขัน

        </a>

    </header>



    <!-- Result Flash Message -->

    <?php if ($notice !== ''): ?>

        <div role="status"
            data-result-notice

            class="flex items-start gap-3
               rounded-card bg-success-soft
               p-4 text-menu text-success">

            <i class="fa-solid fa-circle-check
                  mt-1 shrink-0"
                aria-hidden="true"></i>

            <p><?= e($notice) ?></p>

        </div>

    <?php endif; ?>


    <!-- Result Validation Error -->

    <?php if ($error !== ''): ?>

        <div role="alert"
            data-result-error

            class="flex items-start gap-3
               rounded-card bg-danger-soft
               p-4 text-menu text-danger">

            <i class="fa-solid fa-circle-exclamation
                  mt-1 shrink-0"
                aria-hidden="true"></i>

            <div class="min-w-0 space-y-2">

                <p><?= e($error) ?></p>

                <?php if ($conflict): ?>

                    <a href="<?= e($data['form_url']) ?>"

                        class="inline-flex items-center
                           gap-2 font-medium underline">

                        <i class="fa-solid fa-arrows-rotate"
                            aria-hidden="true"></i>

                        โหลดข้อมูลล่าสุด

                    </a>

                <?php endif; ?>

            </div>

        </div>

    <?php endif; ?>


    <!-- Optimistic Locking Conflict -->

    <?php if ($conflict && $formInput !== null): ?>

        <details class="rounded-card border
                    border-border p-4">

            <summary class="cursor-pointer
                        text-menu font-medium">

                ดูคะแนนที่ส่งมาก่อนเกิดข้อขัดแย้ง

            </summary>

            <div class="mt-3 space-y-2 text-menu">

                <p class="text-muted">

                    คะแนนนี้ยังไม่ได้บันทึก

                </p>

                <?php foreach ($participants as $participant): ?>

                    <?php

                    $id = (string) $participant['participant_id'];

                    $attemptedScore =
                        $formInput['scores'][$id] ?? '';

                    ?>

                    <div class="flex justify-between gap-3">

                        <span>
                            <?= e($participant['team_name']) ?>
                        </span>

                        <span class="font-medium break-all">

                            <?= e(
                                $attemptedScore === ''
                                    ? '–'
                                    : (string) $attemptedScore
                            ) ?>

                        </span>

                    </div>

                <?php endforeach; ?>

                <p class="whitespace-pre-wrap wrap-break-word">

                    <?= e((string) ($formInput['note'] ?? '')) ?>

                </p>

            </div>

        </details>

    <?php endif; ?>



    <!-- ==================================
         8. Match Information
    =================================== -->

    <section class="space-y-2">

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
                    px-4 py-3 text-menu text-warning">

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
         Result Review Feedback
    =================================== -->

        <?php if ($hasReviewFeedback): ?>

            <section
                data-review-feedback
                aria-labelledby="review-feedback-heading"
                class="min-w-0 space-y-3 rounded-card
                   border p-4 <?= e($reviewPanelClass) ?>">

                <!-- Review Heading -->

                <div class="flex items-start gap-3">

                    <i
                        class="<?= e($reviewIcon) ?>
                           <?= e($reviewAccentClass) ?>
                           mt-1 shrink-0 text-icon-md"
                        aria-hidden="true">
                    </i>

                    <div class="min-w-0 flex-1">

                        <h2
                            id="review-feedback-heading"
                            class="text-card-title font-semibold
                               <?= e($reviewAccentClass) ?>">

                            <?= e($reviewTitle) ?>

                        </h2>

                        <p class="mt-1 text-caption text-muted">

                            Revision
                            <?= e((string) (
                                $reviewFeedback['revision_no'] ?? '–'
                            )) ?>

                            <?php if ($isHistoricalReview): ?>

                                · คำตัดสินของผลฉบับก่อนหน้า

                            <?php endif; ?>

                        </p>

                    </div>

                </div>


                <!-- Reviewer Comment -->

                <div class="space-y-1">

                    <p class="text-caption text-muted">

                        ความคิดเห็นของผู้ตรวจสอบ

                    </p>

                    <p class="whitespace-pre-wrap
                          wrap-break-word text-menu text-body"><?=
                                                                e(
                                                                    trim((string) (
                                                                        $reviewFeedback['comment'] ?? ''
                                                                    )) !== ''

                                                                        ? (string) $reviewFeedback['comment']

                                                                        : 'ไม่มีความคิดเห็นเพิ่มเติม'
                                                                )
                                                                ?></p>

                </div>


                <!-- Reviewer Information -->

                <dl class="flex flex-wrap gap-x-5 gap-y-2
                       border-t border-border pt-3
                       text-caption text-muted">

                    <div class="flex items-center gap-2">

                        <dt>
                            <i class="fa-solid fa-user-check"
                                aria-hidden="true"></i>

                            ผู้ตรวจสอบ
                        </dt>

                        <dd class="font-medium text-foreground">

                            <?= e((string) (
                                $reviewFeedback['reviewer_name']
                                ?? '–'
                            )) ?>

                        </dd>

                    </div>

                    <div class="flex items-center gap-2">

                        <dt>
                            <i class="fa-regular fa-clock"
                                aria-hidden="true"></i>

                            วันที่ตรวจสอบ
                        </dt>

                        <dd class="font-medium text-foreground">

                            <?= !empty($reviewFeedback['created_at'])

                                ? e($localDate(
                                    (string) $reviewFeedback['created_at']
                                ))

                                : '–' ?>

                        </dd>

                    </div>

                </dl>


                <!-- Correction Guidance -->

                <?php if ($reviewedResultStatus === 'VOID'): ?>

                    <p class="text-caption text-muted">

                        ผลฉบับที่ได้รับคำตัดสินนี้ถูกยกเลิกแล้ว
                        แสดงเพื่ออ้างอิงประวัติเท่านั้น

                    </p>

                <?php elseif ($isHistoricalReview): ?>

                    <p class="text-caption text-muted">

                        ข้อมูลนี้เป็นคำตัดสินของ Revision ก่อนหน้า
                        ไม่ใช่คำตัดสินของ Revision
                        <?= e((string) $latestResult['revision_no']) ?>
                        ปัจจุบัน

                    </p>

                <?php elseif (
                    $resultStatus === 'REJECTED'
                    && $hasWriteForm
                ): ?>

                    <p class="text-menu
                          <?= e($reviewAccentClass) ?>">

                        สามารถแก้ไขคะแนนและส่งตรวจสอบใหม่ได้
                        ระบบจะสร้าง Revision ใหม่โดยรักษาประวัติเดิม

                    </p>

                <?php elseif (
                    $resultStatus === 'APPROVED'
                    && $reviewDecision === 'APPROVE'
                ): ?>

                    <p class="text-caption text-success">

                        ผลการแข่งขันฉบับนี้ได้รับการอนุมัติแล้ว

                    </p>

                <?php endif; ?>

            </section>

        <?php endif; ?>


    <?php if ($hasWriteForm): ?>
        <form method="post"
            action="<?= e($data['form_url']) ?>"
            id="score-entry-form"
            class="space-y-4">


        <!-- CSRF Protection -->

        <input type="hidden"

            name="csrf_token"

            value="<?= e($csrfToken) ?>">


        <!-- Optimistic Locking -->

        <input type="hidden"

            name="match_version"

            value="<?= e($writeVersions['match_version']) ?>">


        <input type="hidden"

            name="result_id"

            value="<?= e($writeVersions['result_id']) ?>">


        <input type="hidden"

            name="result_version"

            value="<?= e($writeVersions['result_version']) ?>">

    <?php endif; ?>



    <!-- ==================================
         10. Scoreboard
    =================================== -->

    <section class="overflow-hidden rounded-panel
                    border border-border bg-surface">

        <div class="flex flex-wrap items-center
                    justify-between gap-2
                    border-b border-border px-4 py-3">

            <h2 class="text-card-title font-semibold">

                คะแนนการแข่งขัน

            </h2>

            <span class="text-caption text-muted">

                <?= e(
                    $scoringLabels[$context['scoring_mode']]
                        ?? $context['scoring_mode']
                ) ?>
                <?php if ($isKnockoutScore): ?> · แพ้คัดออก<?php endif; ?>

            </span>

        </div>


        <?php if ($isTwoTeamScore): ?>

            <div class="grid grid-cols-2 gap-3 p-4 sm:gap-4">

                <?php foreach ($participants as $participant): ?>

                    <?php

                    $participantId = (string)
                    $participant['participant_id'];

                    $line = $linesByParticipant[$participantId] ?? null;


                    $score = $restoreInput

                        && array_key_exists(
                            $participantId,
                            $postedScores
                        )

                        ? (string) $postedScores[$participantId]

                        : $formatScore(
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

                    <div class="grid min-w-0 content-start gap-2 rounded-card border border-border p-3">

                        <div class="flex min-w-0 items-center gap-2">

                            <div class="flex size-9 shrink-0 items-center justify-center rounded-control bg-background">

                                <i class="fa-solid fa-shield-halved text-icon-md"
                                    style="color: <?= e($teamColor) ?>"
                                    aria-hidden="true"></i>
                            </div>

                            <h3 class="min-w-0 wrap-break-word text-card-title font-semibold"><?= e($teamName) ?></h3>
                        </div>


                        <!-- Score Input -->

                        <label
                            for="score-<?= e($participantId) ?>"

                            class="text-caption text-muted">

                            คะแนน

                        </label>

                        <input

                            id="score-<?= e($participantId) ?>"

                            name="scores[<?= e($participantId) ?>]"

                            type="text"

                            inputmode="decimal"

                            maxlength="19"

                            autocomplete="off"

                            value="<?= e($score) ?>"

                            placeholder="–"

                            <?php if ($isKnockoutScore): ?>
                            aria-describedby="knockout-score-rule"
                            <?php endif; ?>

                            aria-label="<?= e(
                                            'คะแนน ' . $teamName
                                        ) ?>"

                            <?php if ($canEdit): ?>
                            required
                            <?php else: ?>
                            readonly
                            <?php endif; ?>

                            class="<?= e($scoreInputClass) ?>">

                        <?php if ($line !== null): ?>

                            <p class="text-caption text-muted">

                                ผลล่าสุด:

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

            <div class="space-y-3 p-4">

                <p class="text-menu text-muted">
                    <?php if ($waitingForTeams): ?>
                        รอทีมเข้ารอบ · <?= count($participants) ?>/2 ทีม
                    <?php else: ?>
                        แมตช์นี้ยังใช้ฟอร์มคะแนนสองทีมไม่ได้
                    <?php endif; ?>
                </p>

                <?php foreach ($participants as $participant): ?>

                    <?php

                    $line = $linesByParticipant[(string) $participant['participant_id']] ?? null;

                    ?>

                    <div class="flex items-center
                                justify-between gap-3
                                border-b border-border pb-3">

                        <span class="min-w-0 text-menu">
                            <?php if ($waitingForTeams): ?>
                                <span class="text-caption text-muted">ตำแหน่ง <?= e((string) $participant['slot_no']) ?> · </span>
                            <?php endif; ?>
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

                <?php if ($waitingForTeams): ?>
                    <?php foreach ($missingSlots as $slot): ?>
                        <div class="flex items-center gap-2 rounded-control bg-background px-3 py-2 text-menu text-muted" data-waiting-slot="<?= $slot ?>">
                            <i class="fa-regular fa-clock shrink-0" aria-hidden="true"></i>
                            <span>ตำแหน่ง <?= $slot ?> · รอทีมเข้ารอบ</span>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>

            </div>

        <?php endif; ?>


        <div class="space-y-2 border-t border-border bg-background px-4 py-3 text-caption text-muted">
            <dl class="flex flex-wrap gap-x-5 gap-y-2">
                <div class="flex items-baseline gap-1.5">
                    <dt>กติกาเวอร์ชัน</dt>
                    <dd class="font-medium text-foreground"><?= e((string) $context['version_no']) ?></dd>
                </div>
                <div class="flex items-baseline gap-1.5">
                    <dt>การตัดสิน</dt>
                    <dd class="font-medium text-foreground">
                        <?= (int) $context['lower_is_better'] === 1 ? 'คะแนนต่ำกว่าชนะ' : 'คะแนนสูงกว่าชนะ' ?>
                    </dd>
                </div>
                <div class="flex items-baseline gap-1.5">
                    <dt>ผลเสมอ</dt>
                    <dd class="font-medium text-foreground">
                        <?= (int) $context['allow_draw'] === 1 ? 'อนุญาต' : 'ไม่อนุญาต' ?>
                    </dd>
                </div>
            </dl>
            <?php if ($isKnockoutScore): ?>
                <p id="knockout-score-rule">
                    รอบแพ้คัดออกต้องมีผู้ชนะ คะแนนทั้งสองทีมต้องไม่เท่ากัน
                </p>
                <?php if (!$knockoutRuleReady): ?>
                    <p class="text-warning">กติกาหรือรูปแบบรอบยังไม่รองรับ Knockout SCORE แบบไม่แบ่งกลุ่มและไม่อนุญาตผลเสมอ</p>
                <?php elseif ($hasTwoTeamSlots && !$knockoutDependenciesReady): ?>
                    <p class="text-warning">ยังยืนยันทีมที่ผ่านเข้ารอบไม่ได้ จึงยังบันทึกคะแนนไม่ได้</p>
                <?php endif; ?>
            <?php elseif ($context['stage_format'] === 'KNOCKOUT'): ?>
                <p>รอบแพ้คัดออกต้องมีผู้ชนะเพื่อเลื่อนรอบ</p>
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
            name="note"
            rows="2"
            maxlength="1000"
            placeholder="ระบุรายละเอียดเพิ่มเติม..."
            <?php if (!$canEdit): ?>
            readonly
            <?php endif; ?>
            class="min-h-control w-full resize-y rounded-control
                   border border-border bg-surface
                   p-3 text-body
                   placeholder:text-disabled
                   focus-visible:outline-2
                   focus-visible:outline-primary
                   read-only:bg-background"><?= e($resultNote) ?></textarea>

    </section>


    <?php if ($latestResult !== null): ?>
        <section class="flex flex-wrap items-baseline gap-x-4 gap-y-1 rounded-card border border-border px-4 py-3 text-caption text-muted">
            <h2 class="font-medium text-foreground">ผลล่าสุด</h2>
            <span>Revision <?= e((string) $latestResult['revision_no']) ?></span>
            <?php if ($latestResult['submitted_at'] !== null): ?>
                <span>ส่งตรวจสอบ <?= e($localDate($latestResult['submitted_at'])) ?></span>
            <?php endif; ?>
            <?php if ($latestResult['approved_at'] !== null): ?>
                <span>อนุมัติ <?= e($localDate($latestResult['approved_at'])) ?></span>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($hasWriteForm): ?>
        <footer class="flex flex-wrap items-center justify-end gap-x-4 gap-y-2 border-t border-border pt-4">
            <?php if ($canSubmit): ?>
                <p class="me-auto text-caption text-muted">เมื่อส่งตรวจสอบแล้วจะแก้ไขคะแนนไม่ได้</p>
            <?php endif; ?>
            <div class="flex flex-wrap items-center justify-end gap-2">
                <button type="submit" name="action" value="save_draft"
                    <?= $canSave ? '' : 'disabled' ?>
                    class="min-h-control rounded-control border border-border px-4 text-menu font-medium
                               enabled:cursor-pointer enabled:bg-surface enabled:text-foreground enabled:hover:bg-background
                               disabled:cursor-not-allowed disabled:bg-background disabled:text-disabled">
                    บันทึกร่าง
                </button>
                <button type="submit" name="action" value="submit"
                    <?= $canSubmit ? '' : 'disabled' ?>
                    class="min-h-control rounded-control bg-primary px-4 text-menu font-medium text-white
                               <?= $canSubmit ? 'cursor-pointer hover:bg-primary-hover' : 'cursor-not-allowed opacity-40' ?>">
                    ส่งตรวจสอบ
                </button>
            </div>
        </footer>
        </form>
    <?php endif; ?>
</section>