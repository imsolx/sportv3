<?php

declare(strict_types=1);

use App\Controllers\TournamentPrMediaController;

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Content-Type: application/json; charset=UTF-8');

$respond = static function (int $status, array $body): void {
    $json = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    http_response_code($status);
    echo $json;
};

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    $respond(405, ['error' => 'Method not allowed.']);
    exit;
}

try {
    require_once dirname(__DIR__) . '/app/Support/helpers.php';

    $tournamentId = $_GET['tournament_id'] ?? null;
    $postId = $_GET['post_id'] ?? null;
    if (!valid_unsigned_bigint_id($tournamentId) || !valid_unsigned_bigint_id($postId)) {
        $respond(404, ['error' => 'ไม่พบข่าวสารที่ต้องการ']);
        exit;
    }

    if (post_body_too_large()) {
        $respond(413, ['error' => 'ข้อมูลมีขนาดเกินกำหนด']);
        exit;
    }

    require_once dirname(__DIR__) . '/app/bootstrap.php';
    if (!csrf_valid(post_string('csrf_token'))) {
        $respond(403, ['error' => 'คำขอไม่ถูกต้อง กรุณาโหลดหน้าใหม่']);
        exit;
    }

    $media = require BASE_PATH . '/app/bootstrap-tournament-pr-media.php';
    $controller = new TournamentPrMediaController($media);
    $result = $controller->handleMutation($tournamentId, $postId, $_POST, $_FILES['image'] ?? null);

    $respond(200, ['ok' => true] + $result);
} catch (Throwable $error) {
    if ($error instanceof DomainException && in_array($error->getCode(), [401, 403, 404, 409, 413, 422], true)) {
        $respond($error->getCode(), ['error' => $error->getMessage()]);
    } else {
        error_log('[Sport V3 PR Media] ' . $error->getMessage());
        $respond(500, ['error' => 'ไม่สามารถจัดการรูปภาพข่าวได้']);
    }
}
