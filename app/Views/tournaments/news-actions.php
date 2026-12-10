<?php

declare(strict_types=1);

use App\Services\TournamentPrPublicationService;

/**
 * หน้าที่: แสดงเมนูจัดการการเผยแพร่ข่าว
 *
 * - แสดงคำสั่งตามสถานะข่าวและโครงการ
 * - ส่ง POST ไปยัง Publication Endpoint
 * - ใช้ Shared Confirmation Dialog
 *
 * @var array $tournament
 * @var array $post
 */

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

$tournament = $tournament ?? null;
$post = $post ?? null;
if ($tournament === null || $post === null) {
    return;
}


// ==========================================
// 1. Available Actions
// ==========================================

$publicationActions =
    TournamentPrPublicationService::availableActions(

        (string) $tournament['status'],

        (string) $post['status'],

        (int) $post['pinned']
    );

if ($publicationActions === []) {

    echo '<span class="text-muted">—</span>';

    return;
}


// ==========================================
// 2. Action Configuration
// ==========================================

$publicationConfig = [

    'publish' => [
        'label' => $post['status'] === 'SCHEDULED'
            ? 'เผยแพร่ทันที'
            : 'เผยแพร่ข่าว',

        'icon' => 'fa-paper-plane',

        'tone' => 'primary',

        'message' =>
        'ต้องการเผยแพร่ข่าวนี้บนเว็บไซต์สาธารณะหรือไม่?',
    ],

    'unpublish' => [
        'label' => 'ถอนการเผยแพร่',

        'icon' => 'fa-eye-slash',

        'tone' => 'warning',

        'message' =>
        'ข่าวนี้จะถูกนำออกจากเว็บไซต์และกลับเป็นฉบับร่าง',
    ],

    'cancel_schedule' => [
        'label' => 'ยกเลิกตั้งเวลา',

        'icon' => 'fa-clock',

        'tone' => 'warning',

        'message' =>
        'ต้องการยกเลิกการตั้งเวลาและนำข่าวกลับเป็นฉบับร่างหรือไม่?',
    ],

    'archive' => [
        'label' => 'เก็บเข้าคลัง',

        'icon' => 'fa-box-archive',

        'tone' => 'danger',

        'message' =>
        'ข่าวนี้จะถูกเก็บเข้าคลังและไม่แสดงบนเว็บไซต์สาธารณะ',
    ],

    'restore' => [
        'label' => 'กู้คืนเป็นฉบับร่าง',

        'icon' => 'fa-rotate-left',

        'tone' => 'primary',

        'message' =>
        'ข่าวจะกลับเป็นฉบับร่างและยังไม่เผยแพร่',
    ],

    'pin' => [
        'label' => 'ปักหมุดข่าว',

        'icon' => 'fa-thumbtack',

        'tone' => 'primary',

        'message' =>
        'ต้องการปักหมุดข่าวนี้หรือไม่?',
    ],

    'unpin' => [
        'label' => 'ถอนปักหมุด',

        'icon' => 'fa-thumbtack',

        'tone' => 'primary',

        'message' =>
        'ต้องการถอนปักหมุดข่าวนี้หรือไม่?',
    ],

];


// ==========================================
// 3. Publication Context
// ==========================================

$publicationPostId = (string) $post['post_id'];

$publicationVersion = (string) $post['updated_at'];

$publicationMenuId = 'news-actions-'
    . $publicationPostId;

$publicationTriggerId = $publicationMenuId
    . '-trigger';

$publicationUrl = 'tournament-news-publication.php'

    . '?tournament_id='
    . rawurlencode((string) $tournament['tournament_id'])

    . '&post_id='
    . rawurlencode($publicationPostId);

?>


<!-- Publication Action Trigger -->

<button
    type="button"
    id="<?= e($publicationTriggerId) ?>"
    popovertarget="<?= e($publicationMenuId) ?>"
    aria-controls="<?= e($publicationMenuId) ?>"
    aria-expanded="false"
    aria-label="จัดการข่าว <?= e((string) $post['title']) ?>"
    data-news-menu-trigger
    disabled

    class="inline-flex size-9
           items-center justify-center
           rounded-control
           text-muted
           hover:bg-nav-hover
           hover:text-foreground
           focus-visible:outline-2
           focus-visible:outline-primary
           disabled:opacity-40">

    <i
        class="fa-solid fa-ellipsis"
        aria-hidden="true">
    </i>

</button>


<!-- Floating Action Menu -->

<div
    id="<?= e($publicationMenuId) ?>"
    popover="auto"
    data-news-action-menu
    aria-label="คำสั่งจัดการข่าว"
    hidden

    class="fixed inset-auto m-0
           w-52 max-w-[calc(100vw-1rem)]
           max-h-[calc(100dvh-1rem)]
           overflow-y-auto
           rounded-card
           border border-border
           bg-surface
           p-1 text-left shadow-lg">

    <?php foreach ($publicationActions as $publicationAction): ?>

        <?php if ($publicationAction === 'schedule'): ?>

            <?php

            $scheduleLocalValue = '';

            if (
                $post['status'] === 'SCHEDULED'
                && !empty($post['publish_at'])
            ) {

                $scheduleLocalValue =
                    (new DateTimeImmutable(
                        (string) $post['publish_at'],
                        new DateTimeZone('UTC')
                    ))
                    ->setTimezone(
                        new DateTimeZone('Asia/Bangkok')
                    )
                    ->format('Y-m-d\TH:i');
            }

            ?>

            <button
                type="button"
                data-news-schedule-open
                data-dialog-open
                aria-controls="news-schedule-dialog"

                data-publication-url="<?= e($publicationUrl) ?>"

                data-post-id="<?= e($publicationPostId) ?>"

                data-post-version="<?= e($publicationVersion) ?>"

                data-post-title="<?= e((string) $post['title']) ?>"

                data-publish-at="<?= e($scheduleLocalValue) ?>"

                disabled

                class="flex w-full min-h-control
                   items-center gap-3 rounded-control
                   px-3 py-2 text-left text-(length:--text-body)
                   text-foreground hover:bg-nav-hover
                   focus-visible:outline-2
                   focus-visible:outline-primary
                   disabled:opacity-40">

                <i
                    class="fa-solid fa-calendar-days
                       w-4 text-center"
                    aria-hidden="true">
                </i>

                <span>

                    <?= $post['status'] === 'SCHEDULED'

                        ? 'เปลี่ยนเวลาเผยแพร่'

                        : 'ตั้งเวลาเผยแพร่' ?>

                </span>

            </button>

            <?php continue; ?>

        <?php endif; ?>

        <?php

        $publicationOption =
            $publicationConfig[$publicationAction];

        $publicationDanger =
            $publicationOption['tone'] === 'danger';

        ?>

        <form
            method="post"
            action="<?= e($publicationUrl) ?>"
            data-news-publication-form

            data-confirm-title="<?= e(
                                    'ยืนยัน' . $publicationOption['label']
                                ) ?>"

            data-confirm-message="<?= e(
                                        $publicationOption['message']
                                    ) ?>"

            data-confirm-detail="<?= e(
                                        (string) $post['title']
                                    ) ?>"

            data-confirm-label="<?= e(
                                    $publicationOption['label']
                                ) ?>"

            data-confirm-tone="<?= e(
                                    $publicationOption['tone']
                                ) ?>">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrf_token()) ?>">

            <input
                type="hidden"
                name="post_id"
                value="<?= e($publicationPostId) ?>">

            <input
                type="hidden"
                name="expected_updated_at"
                value="<?= e($publicationVersion) ?>">

            <input
                type="hidden"
                name="action"
                value="<?= e($publicationAction) ?>">

            <button
                type="submit"
                data-news-publication-button
                disabled

                class="flex w-full
                       min-h-control items-center
                       gap-3 rounded-control
                       px-3 py-2
                       text-left text-(length:--text-body)
                       focus-visible:outline-2
                       focus-visible:outline-primary
                       <?= $publicationDanger
                            ? 'text-danger hover:bg-danger-soft'
                            : 'text-foreground hover:bg-nav-hover' ?>">

                <i
                    class="fa-solid <?= e(
                                        $publicationOption['icon']
                                    ) ?> w-4 text-center"

                    aria-hidden="true">
                </i>

                <span>

                    <?= e($publicationOption['label']) ?>

                </span>

            </button>

        </form>

    <?php endforeach; ?>

</div>
