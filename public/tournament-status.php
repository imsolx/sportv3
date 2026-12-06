<?php

declare(strict_types=1);

use App\Controllers\TournamentStatusController;
use App\Services\TournamentStatusPolicy;

/** Tournament status HTTP endpoint. Temporary diagnostic view. */

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

$sendHeaders = static function (): void {
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: text/html; charset=UTF-8');
};

$sendHeaders();

if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Method not allowed.');
}

$id = $_GET['tournament_id'] ?? null;

if (!is_string($id) || preg_match('/\A[1-9][0-9]{0,19}\z/', $id) !== 1
    || (strlen($id) === 20 && strcmp($id, '18446744073709551615') > 0)) {
    http_response_code(404);
    exit('Tournament not found.');
}

$bufferLevel = ob_get_level();
ob_start();

try {
    $service = require dirname(__DIR__) . '/app/bootstrap-tournament-status.php';

    $controller = new TournamentStatusController(
        $service,
        new TournamentStatusPolicy()
    );

    $data = $controller->handle($id);

    $code = $data['http_status'] ?? 500;

    if (!in_array($code, [200, 303, 401, 403, 404, 405, 409, 422, 500], true)) {
        throw new RuntimeException('Unexpected controller status.');
    }

    // Only produce a CSRF token for an authorized editable GET response.

    $token = '';

    if ($method === 'GET' && $code === 200 && !empty($data['can_edit'])) {
        $token = csrf_token();
    }

    while (ob_get_level() > $bufferLevel) {
        ob_end_clean();
    }

    $sendHeaders();

    // Authentication redirect

    if ($code === 401 && !empty($data['requires_login'])) {
        header('Location: login.php', true, $method === 'POST' ? 303 : 302);
        exit;
    }

    // Successful status update: Post/Redirect/Get

    if ($code === 303) {
        $destination = 'tournament-management.php?tournament_id=' . rawurlencode($id);

        if ($method !== 'POST' || ($data['redirect'] ?? null) !== $destination) {
            throw new RuntimeException('Invalid status redirect.');
        }

        header('Location: ' . $destination, true, 303);
        exit;
    }

    if ($code === 405) {
        header('Allow: GET, POST');
    }

    http_response_code($code);
