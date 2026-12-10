<?php

declare(strict_types=1);

use App\Core\Database;
use App\Controllers\TournamentPrPublicationController;
use App\Repositories\TournamentPrRepository;
use App\Services\AuthService;
use App\Services\TournamentPrPublicationService;

/**
 * หน้าที่: HTTP Endpoint สำหรับจัดการการเผยแพร่ข่าว
 *
 * - รับเฉพาะ POST Request
 * - ตรวจ Tournament ID และ Post ID
 * - เรียก Publication Controller
 * - จัดการ Flash Message
 * - Redirect กลับหน้าจัดการข่าว
 */


// ==========================================
// 1. HTTP Security Headers
// ==========================================

header('Cache-Control: private, no-store');

header('X-Content-Type-Options: nosniff');

header('Content-Type: text/html; charset=UTF-8');


// ==========================================
// 2. HTTP Method Guard
// ==========================================

$method = $_SERVER['REQUEST_METHOD'] ?? '';

if ($method !== 'POST') {

    header('Allow: POST');

    http_response_code(405);

    exit('Method not allowed.');
}


// ==========================================
// 3. Identifier Validation
// ==========================================

$validId = static function (mixed $id): bool {

    return is_string($id)

        && preg_match(
            '/\A[1-9][0-9]{0,19}\z/',
            $id
        ) === 1

        && (

            strlen($id) < 20

            || strcmp(
                $id,
                '18446744073709551615'
            ) <= 0
        );
};

$tournamentId = $_GET['tournament_id'] ?? null;

$postId = $_GET['post_id'] ?? null;

if (
    !$validId($tournamentId)
    || !$validId($postId)
) {

    http_response_code(404);

    exit('ไม่พบข่าวสารที่ต้องการ');
}


// ==========================================
// 4. Fixed Redirect Destination
// ==========================================

$newsUrl = 'tournament-news.php?tournament_id='

    . rawurlencode($tournamentId);


// ==========================================
// 5. Output Buffer
// ==========================================

$bufferLevel = ob_get_level();

ob_start();

$clearOutput = static function () use (
    $bufferLevel
): void {

    while (ob_get_level() > $bufferLevel) {

        ob_end_clean();
    }
};


// ==========================================
// 6. Error Response
// ==========================================

$respondError = static function (

    int $status,

    string $message

) use (

    $clearOutput,

    $newsUrl

): void {

    $clearOutput();

    http_response_code($status);

    $safeMessage = htmlspecialchars(

        $message,

        ENT_QUOTES | ENT_SUBSTITUTE,

        'UTF-8'
    );

    $safeUrl = htmlspecialchars(

        $newsUrl,

        ENT_QUOTES | ENT_SUBSTITUTE,

        'UTF-8'
    );

    echo '<!doctype html>'
        . '<html lang="th">'
        . '<head>'
        . '<meta charset="UTF-8">'
        . '<meta name="viewport" '
        . 'content="width=device-width, initial-scale=1">'
        . '<title>จัดการการเผยแพร่ข่าว</title>'
        . '</head>'
        . '<body>'
        . '<main>'
        . '<h1>ไม่สามารถดำเนินการได้</h1>'
        . '<p>' . $safeMessage . '</p>'
        . '<a href="' . $safeUrl . '">'
        . 'กลับหน้าจัดการข่าวสาร'
        . '</a>'
        . '</main>'
        . '</body>'
        . '</html>';

    exit;
};


// ==========================================
// 7. Bootstrap & Controller
// ==========================================

try {

    $service = require dirname(__DIR__)

        . '/app/bootstrap-tournament-pr-publication.php';

    if (!$service instanceof TournamentPrPublicationService) {

        throw new RuntimeException(
            'Invalid Publication Service.'
        );
    }

    $controller =
        new TournamentPrPublicationController(
            $service
        );

    $result = $controller->handle(

        $tournamentId,

        $postId
    );

    $status = $result['http_status'];



    // ======================================
    // 8. Successful Publication
    // ======================================

    if ($status === 303) {

        // ป้องกันการ Redirect ไป URL ภายนอก

        if (
            ($result['redirect'] ?? null)
            !== $newsUrl
        ) {

            throw new RuntimeException(
                'Invalid Publication redirect.'
            );
        }


        // ==================================
        // 8.1 Prepare Scoped Flash Message
        // ==================================

        // Publication ถูก Commit แล้ว
        // หากสร้าง Flash ไม่สำเร็จ
        // ต้องไม่รายงานว่าการบันทึกถูก Rollback

        try {

            $auth = require BASE_PATH

                . '/app/bootstrap-auth.php';

            if (!$auth instanceof AuthService) {

                throw new RuntimeException(
                    'Invalid Auth Service.'
                );
            }

            $user = $auth->currentUser();

            if (
                $user !== null

                && ($user['scope'] ?? null)
                === 'TOURNAMENT'
            ) {

                $posts = new TournamentPrRepository(
                    Database::connection()
                );

                $context = $posts->findContext(

                    $tournamentId,

                    (string) $user['user_id']
                );

                if ($context !== null) {

                    // ใช้ Session Key เดิมของหน้าข่าว

                    $_SESSION['tournament_pr_notice'] = [

                        'tournament_id' => $tournamentId,

                        'staff_id' =>
                        (string) $context['staff_id'],

                        'message' =>
                        (string) $result['notice'],

                    ];
                }
            }
        } catch (Throwable $flashError) {

            error_log(

                '[Sport V3 PR Publication Flash] '

                    . $flashError->getMessage()
            );
        }


        // ==================================
        // 8.2 Post / Redirect / Get
        // ==================================

        $clearOutput();

        if (
            session_status() === PHP_SESSION_ACTIVE
        ) {

            session_write_close();
        }

        header(

            'Location: ' . $newsUrl,

            true,

            303
        );

        exit;
    }



    // ======================================
    // 9. Authentication Failure
    // ======================================

    if ($status === 401) {

        $clearOutput();

        header(

            'Location: login.php',

            true,

            303
        );

        exit;
    }



    // ======================================
    // 10. Allowed Error Responses
    // ======================================

    if (in_array(

        $status,

        [403, 404, 405, 409, 413, 422],

        true

    )) {

        if ($status === 405) {

            header('Allow: POST');
        }

        $respondError(

            $status,

            (string) (
                $result['error']
                ?? 'ไม่สามารถดำเนินการได้'
            )
        );
    }


    // Unexpected Controller Response

    $respondError(

        500,

        'จัดการการเผยแพร่ข่าวไม่สำเร็จ '
            . 'กรุณาตรวจสอบข้อมูลล่าสุดก่อนลองอีกครั้ง'
    );
} catch (Throwable $exception) {

    error_log(

        '[Sport V3 PR Publication Endpoint] '

            . $exception->getMessage()
    );

    $respondError(

        500,

        'ไม่สามารถดำเนินการกับข่าวสารได้ '
            . 'กรุณาตรวจสอบสถานะข่าวล่าสุด'
    );
}
