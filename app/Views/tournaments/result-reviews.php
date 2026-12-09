<?php

declare(strict_types=1);

/**
 * Result Review Management — View Layer
 *
 * - แสดงรายการผลการแข่งขันและรายละเอียดคะแนน
 * - รองรับ APPROVE / REJECT / REQUEST_CHANGES
 * - แสดงประวัติการตรวจสอบ
 * - รักษา CSRF และ Result Version
 *
 * ไม่เขียนฐานข้อมูลและไม่คำนวณผลการแข่งขันใน View
 */

$reviewViewData = $data ?? null;
if (!defined('BASE_PATH') || !is_array($reviewViewData)) {
    http_response_code(404);
    exit;
}

// แยก Scope ของ View ไม่ให้ตัวแปรเขียนทับ Endpoint
(static function (array $data): void {

    // ==========================================
    // 1. Prepare View Data
    // ==========================================

    $results = $data['results'] ?? [];
    $detail = $data['selected_result'] ?? null;

    $notice = (string) ($data['notice'] ?? '');
    $error = (string) ($data['error'] ?? '');

    $httpStatus = (int) ($data['http_status'] ?? 200);
    $conflict = ($data['conflict'] ?? false) === true;

    $page = (int) ($data['page'] ?? 1);

    $listUrl = (string) $data['list_url'];
    $formUrl = (string) $data['form_url'];
    $reloadUrl = (string) $data['reload_url'];

    $csrfToken = (string) ($data['csrf_token'] ?? '');
    $resultVersion = (string) ($data['result_version'] ?? '');

    $formInput = is_array($data['form_input'] ?? null)
        ? $data['form_input']
        : null;

    $messages = $data['review_messages'] ?? [];


    // ==========================================
    // 2. Status & Decision Labels
    // ==========================================

    $resultLabels = [
        'SUBMITTED' => 'รอตรวจสอบ',
        'APPROVED' => 'อนุมัติแล้ว',
        'REJECTED' => 'ไม่ผ่านการตรวจสอบ',
        'VOID' => 'ยกเลิกผล',
    ];

    $matchLabels = [
        'DRAFT' => 'รอจัดตาราง',
        'SCHEDULED' => 'จัดตารางแล้ว',
        'LIVE' => 'กำลังแข่งขัน',
        'FINISHED' => 'แข่งขันเสร็จสิ้น',
        'POSTPONED' => 'เลื่อนการแข่งขัน',
        'CANCELLED' => 'ยกเลิกการแข่งขัน',
    ];

    $decisionLabels = [
        'APPROVE' => 'อนุมัติผล',
        'REQUEST_CHANGES' => 'ส่งกลับแก้ไข',
        'REJECT' => 'ไม่อนุมัติ',
    ];

    $decisionDescriptions = [
        'APPROVE' =>
        'ยืนยันคะแนนและปิดสถานะแมตช์',

        'REQUEST_CHANGES' =>
        'ส่งให้ผู้บันทึกแก้ไขและส่งผลใหม่',

        'REJECT' =>
        'ไม่ยอมรับผลการแข่งขัน Revision นี้',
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

    $scoringLabels = [
        'SCORE' => 'คะแนนสะสม',
        'SET' => 'คะแนนเป็นเซต',
        'ROUND' => 'คะแนนเป็นรอบ',
        'TIME' => 'จับเวลา',
        'DISTANCE' => 'วัดระยะทาง',
        'HEIGHT' => 'วัดความสูง',
    ];

    $stageLabels = [
        'ROUND_ROBIN' => 'พบกันหมด',
        'KNOCKOUT' => 'แพ้คัดออก',
        'DOUBLE_ELIMINATION' => 'แพ้สองครั้งคัดออก',
        'HEATS' => 'แบ่งชุดการแข่งขัน',
        'FINAL_CLASSIFICATION' => 'จัดอันดับสุดท้าย',
    ];

    $statusClass = static function (string $status): string {
        return match ($status) {
            'SUBMITTED' => 'bg-warning-soft text-warning',
            'APPROVED' => 'bg-success-soft text-success',
            'REJECTED', 'VOID' => 'bg-danger-soft text-danger',
            default => 'bg-background text-muted',
        };
    };

    $outcomeClass = static function (string $outcome): string {
        return match ($outcome) {
            'WIN' => 'text-success',
            'LOSS', 'DQ' => 'text-danger',
            default => 'text-muted',
        };
    };


    // ==========================================
    // 3. Shared UI Helpers
    // ==========================================

    $formatScore = static function (mixed $value): string {
        if ($value === null || $value === '') {
            return '–';
        }

        $value = (string) $value;

        return str_contains($value, '.')
            ? rtrim(rtrim($value, '0'), '.')
            : $value;
    };

    $timezone = new DateTimeZone(
        (string) ($data['tournament']['timezone_name'] ?? 'Asia/Bangkok')
    );

    $utc = new DateTimeZone('UTC');

    $localDate = static function (
        mixed $value
    ) use ($timezone, $utc): string {

        if ($value === null || $value === '') {
            return '–';
        }

        return (new DateTimeImmutable((string) $value, $utc))
            ->setTimezone($timezone)
            ->format('d/m/Y H:i');
    };

    $cardClass = 'min-w-0 rounded-card border border-border bg-surface';

    $linkClass = '
        inline-flex min-h-control items-center justify-center
        gap-2 rounded-control px-3 text-menu font-medium
        text-primary hover:bg-primary-soft
        focus-visible:outline-2 focus-visible:outline-primary
    ';


    // ==========================================
    // 4. Resolve Detail & Review Permissions
    // ==========================================

    $context = $detail['context'] ?? [];
    $result = $detail['result'] ?? [];
    $participants = $detail['participants'] ?? [];
    $reviews = $detail['reviews'] ?? [];

    $resultStatus = (string) ($result['status'] ?? '');

    $linesByParticipant = [];

    foreach (($detail['result_lines'] ?? []) as $line) {
        $linesByParticipant[(string) $line['participant_id']] = $line;
    }

    $versionValid = preg_match(
        '/\A[0-9]{4}-[0-9]{2}-[0-9]{2}'
            . ' [0-9]{2}:[0-9]{2}:[0-9]{2}'
            . '\.[0-9]{6}\z/',
        $resultVersion
    ) === 1;

    // ไม่ใช้ Version ล่าสุดแทน Version เดิม
    // ในกรณีที่ Request เกิด Validation Error

    if ($httpStatus === 422 && $formInput !== null) {

        if (
            ($formInput['result_version'] ?? null)
            !== $resultVersion
        ) {
            $conflict = true;
        }
    }

    $canUseResultForm =
        $detail !== null
        && !$conflict
        && $versionValid
        && $csrfToken !== ''
        && in_array($httpStatus, [200, 422], true);

    $canReview = $canUseResultForm
        && $resultStatus === 'SUBMITTED'
        && ($data['can_review'] ?? false) === true
        && ($detail['can_review'] ?? false) === true;

    $serviceDecisions = $data['allowed_decisions'] ?? [];

    $permissionMap = [
        'APPROVE' => ($data['can_approve'] ?? false) === true
            && ($detail['can_approve'] ?? false) === true,

        'REQUEST_CHANGES' => ($data['can_request_changes'] ?? false) === true,

        'REJECT' => ($data['can_reject'] ?? false) === true,
    ];

    $allowedDecisions = [];

    if ($canReview) {

        foreach ($permissionMap as $decision => $allowed) {

            if (
                $allowed
                && in_array($decision, $serviceDecisions, true)
            ) {
                $allowedDecisions[] = $decision;
            }
        }
    }

    $hasReviewForm = $allowedDecisions !== [];
    $isEmergencyCorrection = $canUseResultForm && $resultStatus === 'APPROVED'
        && ($detail['can_correct_approved_score'] ?? false) === true;
    $canCorrectScore = $isEmergencyCorrection || ($canReview && ($detail['can_correct_score'] ?? false) === true);
    $correctionDecision = $isEmergencyCorrection ? 'EMERGENCY_CORRECT_AND_APPROVE' : 'CORRECT_AND_APPROVE';
    $restoreCorrection = $canCorrectScore && $httpStatus === 422
        && ($formInput['decision'] ?? '') === $correctionDecision;

    $restoreInput =
        $httpStatus === 422
        && $hasReviewForm
        && $formInput !== null
        && !$restoreCorrection
        && !$conflict;

    $selectedDecision = $restoreInput
        ? (string) ($formInput['decision'] ?? '')
        : '';

    if (!in_array($selectedDecision, $allowedDecisions, true)) {
        $selectedDecision = '';
    }

    $reviewComment = $restoreInput
        ? (string) ($formInput['comment'] ?? '')
        : '';

?>

    <section class="min-w-0 space-y-section"
        data-result-review>

        <!-- ======================================
         5. Page Header
    ======================================= -->

        <header class="flex flex-wrap items-center justify-between gap-3">

            <div class="min-w-0">

                <h1 class="text-page-title font-semibold">
                    ตรวจสอบผลการแข่งขัน
                </h1>

                <p class="mt-1 text-menu text-muted">
                    <?= $detail === null
                        ? 'ตรวจสอบและอนุมัติผลที่เจ้าหน้าที่ส่งเข้ามา'
                        : 'รายละเอียดผลการแข่งขันและคำตัดสิน' ?>
                </p>

            </div>

            <?php if ($detail !== null): ?>

                <a href="<?= e($listUrl) ?>"
                    class="<?= e($linkClass) ?>">

                    <i class="fa-solid fa-arrow-left"
                        aria-hidden="true"></i>

                    กลับหน้ารายการ

                </a>

            <?php endif; ?>

        </header>


        <!-- ======================================
         6. Feedback Messages
    ======================================= -->

        <?php if ($notice !== ''): ?>

            <div role="status"
                data-review-notice
                class="flex items-start gap-3 rounded-card
                    bg-success-soft p-4 text-menu text-success">

                <i class="fa-solid fa-circle-check mt-1"
                    aria-hidden="true"></i>

                <p><?= e($notice) ?></p>

            </div>

        <?php endif; ?>


        <?php if ($error !== '' || $conflict): ?>

            <div role="alert"
                data-review-error
                class="flex items-start gap-3 rounded-card
                    bg-danger-soft p-4 text-menu text-danger">

                <i class="fa-solid fa-circle-exclamation mt-1"
                    aria-hidden="true"></i>

                <div class="min-w-0 space-y-2">

                    <p>
                        <?= e(
                            $error !== ''
                                ? $error
                                : 'ข้อมูลผลการแข่งขันมีการเปลี่ยนแปลง'
                        ) ?>
                    </p>

                    <?php if ($conflict): ?>

                        <p>
                            กรุณาตรวจสอบข้อมูลล่าสุดก่อนยืนยันคำตัดสินอีกครั้ง
                        </p>

                        <a href="<?= e($reloadUrl) ?>"
                            class="inline-flex items-center gap-2
                              font-medium underline">

                            <i class="fa-solid fa-arrows-rotate"
                                aria-hidden="true"></i>

                            โหลดข้อมูลล่าสุด

                        </a>

                    <?php endif; ?>

                </div>

            </div>

        <?php endif; ?>


        <?php if ($detail === null): ?>

            <!-- ==================================
             7. Result Review List
        =================================== -->

            <section class="<?= e($cardClass) ?>"
                data-review-list>

                <div class="flex items-center justify-between gap-3
                        border-b border-border p-4">

                    <h2 class="text-section-title font-semibold">
                        รายการผลการแข่งขัน
                    </h2>

                    <span class="text-caption text-muted">
                        <?= count($results) ?> รายการในหน้านี้
                    </span>

                </div>

                <?php if ($results === []): ?>

                    <div class="grid justify-items-center gap-3
                            px-4 py-12 text-center">

                        <div class="flex size-14 items-center
                                justify-center rounded-card bg-background">

                            <i class="fa-solid fa-clipboard-check
                                  text-icon-lg text-muted"
                                aria-hidden="true"></i>

                        </div>

                        <h3 class="text-card-title font-medium">
                            ยังไม่มีผลการแข่งขันในหน้านี้
                        </h3>

                        <p class="max-w-sm text-menu text-muted">
                            ผลการแข่งขันจะปรากฏเมื่อเจ้าหน้าที่
                            ส่งผลเข้ามาเพื่อตรวจสอบ
                        </p>

                    </div>

                <?php else: ?>

                    <div class="overflow-x-auto">

                        <table class="w-full border-collapse text-left text-menu">

                            <thead class="bg-background text-caption text-muted">

                                <tr>
                                    <th scope="col" class="px-4 py-3 font-medium">
                                        รายการแข่งขัน
                                    </th>

                                    <th scope="col" class="px-4 py-3 font-medium">
                                        ผู้บันทึก
                                    </th>

                                    <th scope="col" class="px-4 py-3 font-medium">
                                        ส่งตรวจสอบเมื่อ
                                    </th>

                                    <th scope="col" class="px-4 py-3 font-medium">
                                        สถานะ
                                    </th>

                                    <th scope="col" class="px-4 py-3 text-right font-medium">
                                        จัดการ
                                    </th>
                                </tr>

                            </thead>

                            <tbody class="divide-y divide-border">

                                <?php foreach ($results as $row): ?>

                                    <?php
                                    $rowStatus = (string) $row['status'];
                                    ?>

                                    <tr class="hover:bg-background">

                                        <td class="min-w-44 px-4 py-4">

                                            <p class="font-medium text-foreground">
                                                <?= e((string) $row['sport_name']) ?>
                                            </p>

                                            <p class="mt-1 text-caption text-muted">

                                                <?= e((string) $row['match_code']) ?>

                                                · Revision
                                                <?= e((string) $row['revision_no']) ?>

                                            </p>

                                        </td>

                                        <td class="min-w-32 px-4 py-4">
                                            <?= e((string) $row['author_name']) ?>
                                        </td>

                                        <td class="whitespace-nowrap px-4 py-4">
                                            <?= e($localDate($row['submitted_at'])) ?>
                                        </td>

                                        <td class="whitespace-nowrap px-4 py-4">

                                            <span class="inline-flex rounded-control
                                                     px-2 py-1 text-caption font-medium
                                                     <?= e($statusClass($rowStatus)) ?>">

                                                <?= e($resultLabels[$rowStatus] ?? $rowStatus) ?>

                                            </span>

                                        </td>

                                        <td class="px-4 py-4 text-right">

                                            <a href="<?= e((string) $row['detail_url']) ?>"
                                                class="<?= e($linkClass) ?> whitespace-nowrap">

                                                <?= $rowStatus === 'SUBMITTED'
                                                    ? 'ตรวจสอบ'
                                                    : 'ดูรายละเอียด' ?>

                                                <i class="fa-solid fa-chevron-right
                                                      text-caption"
                                                    aria-hidden="true"></i>

                                            </a>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php endif; ?>


                <!-- Pagination -->

                <nav aria-label="หน้ารายการผลการแข่งขัน"
                    class="flex flex-wrap items-center justify-between
                        gap-3 border-t border-border p-3">

                    <div>

                        <?php if ($data['previous_url'] !== null): ?>

                            <a href="<?= e($data['previous_url']) ?>"
                                class="<?= e($linkClass) ?>">

                                <i class="fa-solid fa-chevron-left"
                                    aria-hidden="true"></i>

                                ก่อนหน้า

                            </a>

                        <?php endif; ?>

                    </div>

                    <span class="text-caption text-muted">
                        หน้า <?= $page ?>
                    </span>

                    <div>

                        <?php if ($data['next_url'] !== null): ?>

                            <a href="<?= e($data['next_url']) ?>"
                                class="<?= e($linkClass) ?>">

                                ถัดไป

                                <i class="fa-solid fa-chevron-right"
                                    aria-hidden="true"></i>

                            </a>

                        <?php endif; ?>

                    </div>

                </nav>

            </section>

        <?php else: ?>

            <!-- ==================================
             8. Match & Result Information
        =================================== -->

            <section class="<?= e($cardClass) ?> space-y-4 p-4">

                <div class="flex flex-wrap items-start justify-between gap-3">

                    <div class="min-w-0">

                        <h2 class="text-section-title font-semibold">
                            <?= e((string) $context['sport_name']) ?>
                        </h2>

                        <p class="mt-1 text-menu text-muted">

                            <?= e((string) $context['stage_name']) ?>

                            · <?= e((string) $context['match_code']) ?>

                        </p>

                    </div>

                    <span class="rounded-control px-3 py-1
                             text-caption font-medium
                             <?= e($statusClass($resultStatus)) ?>">

                        <?= e($resultLabels[$resultStatus] ?? $resultStatus) ?>

                    </span>

                </div>

                <dl class="grid grid-cols-2 gap-4 border-t
                       border-border pt-4 lg:grid-cols-4">

                    <div>

                        <dt class="text-caption text-muted">Revision</dt>

                        <dd class="mt-1 text-menu font-medium">
                            <?= e((string) $result['revision_no']) ?>
                        </dd>

                    </div>

                    <div>

                        <dt class="text-caption text-muted">สถานะแมตช์</dt>

                        <dd class="mt-1 text-menu">

                            <?= e(
                                $matchLabels[$context['match_status']]
                                    ?? (string) $context['match_status']
                            ) ?>

                        </dd>

                    </div>

                    <div>

                        <dt class="text-caption text-muted">เริ่มแข่งขันตามตาราง</dt>

                        <dd class="mt-1 text-menu">
                            <?= e($localDate($context['starts_at'])) ?>
                        </dd>

                    </div>

                    <div>

                        <dt class="text-caption text-muted">สิ้นสุดตามตาราง</dt>

                        <dd class="mt-1 text-menu">
                            <?= e($localDate($context['ends_at'])) ?>
                        </dd>

                    </div>

                </dl>

            </section>


            <!-- ==================================
             9. Submitted Scoreboard
        =================================== -->

            <section class="<?= e($cardClass) ?>">

                <div class="flex items-center justify-between
                        gap-3 border-b border-border p-4">

                    <h2 class="text-section-title font-semibold">
                        คะแนนการแข่งขัน
                    </h2>

                    <span class="text-caption text-muted">

                        <?= e(
                            $scoringLabels[$context['scoring_mode']]
                                ?? (string) $context['scoring_mode']
                        ) ?>

                    </span>

                </div>

                <?php if ($participants === []): ?>

                    <p class="p-4 text-menu text-muted">
                        ไม่พบข้อมูลผู้แข่งขัน
                    </p>

                <?php else: ?>

                    <div class="grid grid-cols-1 gap-3 p-4
                            sm:grid-cols-2">

                        <?php foreach ($participants as $participant): ?>

                            <?php

                            $participantId =
                                (string) $participant['participant_id'];

                            $line = $linesByParticipant[$participantId] ?? null;

                            $teamColor = (string) (
                                $participant['color_hex'] ?? '#64748b'
                            );

                            if (!preg_match('/\A#[0-9a-fA-F]{6}\z/', $teamColor)) {
                                $teamColor = '#64748b';
                            }

                            $outcome = (string) ($line['outcome'] ?? '');

                            ?>

                            <div class="min-w-0 space-y-3 rounded-card
                                    border border-border p-3">

                                <div class="flex min-w-0 items-center gap-2">

                                    <div class="flex size-9 shrink-0 items-center
                                            justify-center rounded-control bg-background">

                                        <i class="fa-solid fa-shield-halved text-icon-md"
                                            style="color: <?= e($teamColor) ?>"
                                            aria-hidden="true"></i>

                                    </div>

                                    <h3 class="min-w-0 wrap-break-word
                                           text-card-title font-semibold">

                                        <?= e((string) $participant['team_name']) ?>

                                    </h3>

                                </div>

                                <div class="flex min-h-control items-center
                                        justify-between gap-3 rounded-control
                                        bg-background px-3 py-2">

                                    <span class="text-caption text-muted">คะแนน</span>

                                    <span class="min-w-0 wrap-break-word
                                             text-section-title font-semibold
                                             tabular-nums">

                                        <?= e($formatScore($line['score_value'] ?? null)) ?>

                                    </span>

                                </div>

                                <div class="flex items-center justify-between gap-2">

                                    <span class="text-caption text-muted">
                                        ผลการแข่งขัน
                                    </span>

                                    <span class="text-menu font-medium
                                             <?= e($outcomeClass($outcome)) ?>">

                                        <?= e($outcomeLabels[$outcome] ?? 'ยังไม่มีผล') ?>

                                    </span>

                                </div>

                                <?php if (($line['placement'] ?? null) !== null): ?>

                                    <p class="text-caption text-muted">

                                        อันดับ <?= e((string) $line['placement']) ?>

                                    </p>

                                <?php endif; ?>

                            </div>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>


                <!-- Scoring Rules -->

                <div class="flex flex-wrap items-center gap-x-4
                        gap-y-2 border-t border-border px-4 py-3
                        text-caption text-muted">

                    <span>
                        กติกาเวอร์ชัน
                        <?= e((string) $context['version_no']) ?>
                    </span>

                    <span>
                        <?= e(
                            $stageLabels[$context['stage_format']]
                                ?? (string) $context['stage_format']
                        ) ?>
                    </span>

                    <span>
                        <?= (int) $context['lower_is_better'] === 1
                            ? 'คะแนนต่ำกว่าชนะ'
                            : 'คะแนนสูงกว่าชนะ' ?>
                    </span>

                    <span>
                        <?= (int) $context['allow_draw'] === 1
                            ? 'อนุญาตผลเสมอ'
                            : 'ไม่อนุญาตผลเสมอ' ?>
                    </span>

                </div>

            </section>


            <!-- ==================================
             10. Result Submission Information
        =================================== -->

            <section class="<?= e($cardClass) ?> space-y-4 p-4">

                <h2 class="text-card-title font-semibold">
                    ข้อมูลการส่งผล
                </h2>

                <dl class="grid gap-3 sm:grid-cols-2">

                    <div>

                        <dt class="text-caption text-muted">ผู้บันทึกผลเดิม</dt>

                        <dd class="mt-1 text-menu font-medium">
                            <?= e((string) $result['author_name']) ?>
                        </dd>

                    </div>

                    <?php if (($result['corrected_by_name'] ?? null) !== null): ?>
                        <div>
                            <dt class="text-caption text-muted">ผู้แก้คะแนน</dt>
                            <dd class="mt-1 text-menu font-medium"><?= e($result['corrected_by_name']) ?></dd>
                        </div>
                    <?php endif; ?>

                    <div>

                        <dt class="text-caption text-muted">เวลาส่งตรวจสอบ</dt>

                        <dd class="mt-1 text-menu">
                            <?= e($localDate($result['submitted_at'])) ?>
                        </dd>

                    </div>

                    <?php if ($result['approved_at'] !== null): ?>

                        <div>

                            <dt class="text-caption text-muted">เวลาอนุมัติ</dt>

                            <dd class="mt-1 text-menu">
                                <?= e($localDate($result['approved_at'])) ?>
                            </dd>

                        </div>

                    <?php endif; ?>

                </dl>

                <div class="border-t border-border pt-3">

                    <p class="text-caption text-muted">
                        หมายเหตุจากผู้บันทึก
                    </p>

                    <p class="mt-2 whitespace-pre-wrap wrap-break-word text-menu"><?=
                                                                                    e((string) ($result['note'] ?? '') !== ''
                                                                                        ? (string) $result['note']
                                                                                        : 'ไม่มีหมายเหตุ')
                                                                                    ?></p>

                </div>

            </section>


            <!-- ==================================
             11. Review Readiness
        =================================== -->

            <?php if ($resultStatus === 'SUBMITTED' && $messages !== []): ?>

                <div class="flex items-start gap-3 rounded-card
                        bg-warning-soft p-4 text-menu text-warning">

                    <i class="fa-solid fa-circle-exclamation mt-1"
                        aria-hidden="true"></i>

                    <div class="min-w-0 space-y-1">

                        <?php foreach ($messages as $message): ?>

                            <p><?= e((string) $message) ?></p>

                        <?php endforeach; ?>

                    </div>

                </div>

            <?php endif; ?>


            <!-- ==================================
             12. Review Decision Form
        =================================== -->

            <?php if (($data['source_revision_url'] ?? null) !== null || ($data['replacement_revision_url'] ?? null) !== null): ?>
                <div class="flex flex-wrap gap-2">
                    <?php if ($data['source_revision_url'] !== null): ?>
                        <a href="<?= e($data['source_revision_url']) ?>" class="<?= e($linkClass) ?>">ดูผลก่อนแก้คะแนน</a>
                    <?php endif; ?>
                    <?php if ($data['replacement_revision_url'] !== null): ?>
                        <a href="<?= e($data['replacement_revision_url']) ?>" class="<?= e($linkClass) ?>">ดูผลฉบับที่ใช้แทน</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if ($canCorrectScore): ?>
                <details class="<?= e($cardClass) ?> p-4" <?= $restoreCorrection ? 'open' : '' ?>>
                    <summary class="cursor-pointer text-menu font-semibold text-primary focus-visible:outline-2 focus-visible:outline-primary">
                        <?= $isEmergencyCorrection ? 'แก้คะแนนฉุกเฉิน' : 'แก้คะแนนและอนุมัติ' ?>
                    </summary>

                    <form method="post" action="<?= e($formUrl) ?>" class="mt-4 space-y-4" id="result-score-correction-form">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="result_version" value="<?= e($resultVersion) ?>">
                        <input type="hidden" name="decision" value="<?= e($correctionDecision) ?>">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <?php foreach ($participants as $participant): ?>
                                <?php
                                $id = (string) $participant['participant_id'];
                                $postedScore = $restoreCorrection ? ($formInput['scores'][$id] ?? null) : null;
                                $score = is_string($postedScore) && strlen($postedScore) <= 19 && preg_match('//u', $postedScore) === 1
                                    ? $postedScore
                                    : $formatScore($linesByParticipant[$id]['score_value'] ?? '');
                                ?>
                                <label class="grid gap-2 text-menu font-medium">
                                    คะแนน <?= e((string) $participant['team_name']) ?>
                                    <input name="scores[<?= e($id) ?>]" inputmode="decimal" maxlength="19" required
                                        value="<?= e($score === '–' ? '' : $score) ?>"
                                        class="min-h-control w-full rounded-control border border-border bg-surface px-3 focus-visible:outline-2 focus-visible:outline-primary">
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <label class="grid gap-2 text-menu font-medium">
                            เหตุผลที่แก้คะแนน
                            <textarea name="comment" rows="3" maxlength="1000" required
                                class="w-full rounded-control border border-border bg-surface p-3 focus-visible:outline-2 focus-visible:outline-primary"><?= e($restoreCorrection ? (string) ($formInput['comment'] ?? '') : '') ?></textarea>
                        </label>
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <p class="text-caption text-muted">
                                <?= $isEmergencyCorrection
                                    ? 'คะแนนฉบับใหม่จะใช้แทนผลเดิมและนำไปคำนวณตารางคะแนน'
                                    : 'ระบบจะอนุมัติคะแนนฉบับใหม่และเก็บคะแนนเดิมไว้ในประวัติ' ?>
                            </p>
                            <button type="submit" class="min-h-control rounded-control bg-primary px-4 text-menu font-medium text-white hover:bg-primary-hover focus-visible:outline-2 focus-visible:outline-primary">
                                <?= $isEmergencyCorrection ? 'อนุมัติผลฉบับแก้ไขฉุกเฉิน' : 'บันทึกคะแนนและอนุมัติ' ?>
                            </button>
                        </div>
                    </form>
                </details>
            <?php endif; ?>

            <?php if ($hasReviewForm): ?>

                <form method="post"
                    action="<?= e($formUrl) ?>"
                    id="result-review-form"
                    class="<?= e($cardClass) ?> space-y-4 p-4">

                    <input type="hidden"
                        name="csrf_token"
                        value="<?= e($csrfToken) ?>">

                    <input type="hidden"
                        name="result_version"
                        value="<?= e($resultVersion) ?>">


                    <h2 class="text-section-title font-semibold">
                        คำตัดสินผลการแข่งขัน
                    </h2>


                    <fieldset class="min-w-0 space-y-2">

                        <legend class="mb-2 text-menu text-muted">
                            เลือกการดำเนินการ
                        </legend>

                        <?php foreach ($decisionLabels as $decision => $label): ?>

                            <?php

                            $enabled = in_array(
                                $decision,
                                $allowedDecisions,
                                true
                            );

                            ?>

                            <label class="flex items-start gap-3
                                      rounded-control border border-border p-3
                                      <?= $enabled
                                            ? 'cursor-pointer hover:bg-background has-checked:border-primary has-checked:bg-primary-soft'
                                            : 'cursor-not-allowed bg-background text-disabled' ?>">

                                <input type="radio"
                                    name="decision"
                                    value="<?= e($decision) ?>"
                                    class="mt-1 size-4 shrink-0 accent-primary"
                                    <?= $enabled ? 'required' : 'disabled' ?>
                                    <?= $selectedDecision === $decision && $enabled
                                        ? 'checked'
                                        : '' ?>>

                                <span class="min-w-0">

                                    <span class="block text-menu font-medium">
                                        <?= e($label) ?>
                                    </span>

                                    <span class="mt-1 block text-caption text-muted">

                                        <?= e($decisionDescriptions[$decision]) ?>

                                    </span>

                                    <?php if (!$enabled): ?>

                                        <span class="mt-1 block text-caption text-warning">

                                            ยังไม่ผ่านเงื่อนไขสำหรับคำสั่งนี้

                                        </span>

                                    <?php endif; ?>

                                </span>

                            </label>

                        <?php endforeach; ?>

                    </fieldset>


                    <!-- Review Comment -->

                    <div class="space-y-2">

                        <label for="review-comment"
                            class="text-menu font-medium">

                            ความคิดเห็นของผู้ตรวจสอบ

                        </label>

                        <textarea id="review-comment"
                            name="comment"
                            rows="3"
                            maxlength="1000"
                            aria-describedby="review-comment-help"
                            placeholder="ระบุเหตุผลหรือรายละเอียดเพิ่มเติม..."
                            class="w-full resize-y rounded-control
                                     border border-border bg-surface
                                     p-3 text-menu
                                     placeholder:text-disabled
                                     focus-visible:outline-2
                                     focus-visible:outline-primary"><?= e($reviewComment) ?></textarea>

                        <p id="review-comment-help"
                            class="text-caption text-muted">

                            ต้องระบุเหตุผลเมื่อไม่อนุมัติหรือส่งกลับแก้ไข
                            ไม่เกิน 1,000 ตัวอักษร

                        </p>

                    </div>


                    <!-- Confirm Actions -->

                    <footer class="space-y-3 border-t border-border pt-4">

                        <p class="text-caption text-muted">

                            โปรดตรวจสอบคะแนนก่อนยืนยัน
                            ผลที่ตรวจสอบแล้วจะไม่สามารถเปลี่ยนคำตัดสิน
                            ผ่านหน้านี้ได้อีก

                        </p>

                        <div class="flex flex-wrap justify-end gap-2">

                            <a href="<?= e($listUrl) ?>"
                                class="inline-flex min-h-control items-center
                                  justify-center rounded-control
                                  border border-border px-4
                                  text-menu font-medium
                                  hover:bg-background">

                                ยกเลิก

                            </a>

                            <button type="submit"
                                class="inline-flex min-h-control
                                       cursor-pointer items-center
                                       justify-center gap-2 rounded-control
                                       bg-primary px-4 text-menu
                                       font-medium text-white
                                       hover:bg-primary-hover
                                       focus-visible:outline-2
                                       focus-visible:outline-primary">

                                <i class="fa-solid fa-check"
                                    aria-hidden="true"></i>

                                ยืนยันคำตัดสิน

                            </button>

                        </div>

                    </footer>

                </form>

            <?php elseif ($conflict && $formInput !== null): ?>

                <!-- Retain Attempted Input Without Resubmitting -->

                <details class="<?= e($cardClass) ?> p-4">

                    <summary class="cursor-pointer text-menu font-medium">
                        ดูคำตัดสินที่ยังไม่ได้บันทึก
                    </summary>

                    <div class="mt-3 space-y-2 text-menu">

                        <p class="text-caption text-muted">
                            ข้อมูลนี้ยังไม่ถูกบันทึก กรุณาโหลดผลล่าสุดก่อนดำเนินการ
                        </p>

                        <p>

                            <?= e(
                                $decisionLabels[$formInput['decision'] ?? '']
                                    ?? 'ไม่ได้เลือกคำตัดสิน'
                            ) ?>

                        </p>

                        <p class="whitespace-pre-wrap wrap-break-word">

                            <?= e((string) ($formInput['comment'] ?? '')) ?>

                        </p>

                    </div>

                </details>

            <?php elseif ($resultStatus === 'SUBMITTED'): ?>

                <div class="rounded-card bg-background p-4
                        text-menu text-muted">

                    ยังไม่สามารถดำเนินการตรวจสอบผลในสถานะปัจจุบัน

                </div>

            <?php endif; ?>


            <!-- ==================================
             13. Review History
        =================================== -->

            <?php if ($reviews !== []): ?>

                <section class="<?= e($cardClass) ?>"
                    data-review-history>

                    <h2 class="border-b border-border p-4
                           text-card-title font-semibold">

                        ประวัติการตรวจสอบ

                    </h2>

                    <div class="divide-y divide-border">

                        <?php foreach ($reviews as $review): ?>

                            <?php
                            $reviewDecision = (string) $review['decision'];
                            ?>

                            <article class="space-y-3 p-4">

                                <div class="flex flex-wrap items-start
                                        justify-between gap-3">

                                    <div>

                                        <p class="text-menu font-medium">
                                            <?= e((string) $review['reviewer_name']) ?>
                                        </p>

                                        <p class="mt-1 text-caption text-muted">
                                            <?= e($localDate($review['created_at'])) ?>
                                        </p>

                                    </div>

                                    <span class="rounded-control px-2 py-1
                                             text-caption font-medium
                                             <?= $reviewDecision === 'APPROVE'
                                                    ? 'bg-success-soft text-success'
                                                    : 'bg-danger-soft text-danger' ?>">

                                        <?= e(
                                            $decisionLabels[$reviewDecision]
                                                ?? $reviewDecision
                                        ) ?>

                                    </span>

                                </div>

                                <p class="whitespace-pre-wrap wrap-break-word
                                      text-menu text-body"><?=
                                                            e((string) ($review['comment'] ?? '') !== ''
                                                                ? (string) $review['comment']
                                                                : 'ไม่มีความคิดเห็นเพิ่มเติม')
                                                            ?></p>

                            </article>

                        <?php endforeach; ?>

                    </div>

                </section>

            <?php endif; ?>

        <?php endif; ?>

    </section>

<?php

})($reviewViewData);
