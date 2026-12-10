<?php

declare(strict_types=1);

use App\Controllers\TournamentPrMediaController;

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Cross-Origin-Resource-Policy: same-origin');

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}

try {
    require_once dirname(__DIR__) . '/app/Support/helpers.php';

    $tournamentId = $_GET['tournament_id'] ?? null;
    $postId = $_GET['post_id'] ?? null;
    $assetId = $_GET['asset_id'] ?? null;

    if (!valid_unsigned_bigint_id($tournamentId) || !valid_unsigned_bigint_id($postId)
        || !valid_unsigned_bigint_id($assetId)) {
        http_response_code(404);
        exit;
    }

    $media = require dirname(__DIR__) . '/app/bootstrap-tournament-pr-media.php';
    $controller = new TournamentPrMediaController($media);
    $image = $controller->handlePreview($tournamentId, $postId, $assetId);

    if ($image === null) {
        http_response_code(404);
        exit;
    }

    header('Content-Type: ' . $image['mime_type']);
    header('Content-Length: ' . strlen($image['bytes']));
    header('Content-Disposition: inline');

    if ($method === 'GET') {
        echo $image['bytes'];
    }
} catch (Throwable $error) {
    error_log('[Sport V3 PR Media Preview] ' . $error->getMessage());
    http_response_code(500);
}
