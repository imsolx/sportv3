<?php

declare(strict_types=1);

/** CLI integration test: permanently cancels and archives a dedicated test tournament. */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

$root = dirname(__DIR__);
$passed = 0;
$total = 22;
$failed = false;
$sessionId = null;
$tokenHash = null;
$authRepository = null;

$check = static function (string $label, bool $ok) use (&$passed): void {
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    if (!$ok) {
        throw new RuntimeException('Test failed: ' . $label);
    }
    $passed++;
};

try {
    $service = require $root . '/app/bootstrap-tournament-status.php';
    $controller = new App\Controllers\TournamentStatusController(
        $service, new App\Services\TournamentStatusPolicy()
    );
    $pdo = App\Core\Database::connection();
    $authRepository = new App\Repositories\AuthRepository($pdo);

    $projects = $pdo->query("SELECT * FROM tournaments
        WHERE name = 'TEST - Status Controller' AND status = 'DRAFT'")
        ->fetchAll(PDO::FETCH_ASSOC);
    if (count($projects) !== 1) {
        throw new RuntimeException('Exactly one DRAFT tournament named TEST - Status Controller is required.');
    }
    $before = $projects[0];
    $id = (string) $before['tournament_id'];
    $revision = (string) $before['status_revision'];
    if (in_array($id, ['7', '8'], true) || $revision !== '1') {
        throw new RuntimeException('Use a fresh dedicated test tournament, not ID 7 or 8.');
    }

    $read = static function () use ($pdo, $id): array {
        $stmt = $pdo->prepare('SELECT * FROM tournaments WHERE tournament_id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new RuntimeException('Test tournament not found.');
        }
        return $row;
    };
    $auditCount = static function () use ($pdo, $id): int {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM audit_logs
            WHERE tournament_id = :id AND action_code = 'tournament.status.updated'");
        $stmt->execute(['id' => $id]);
        return (int) $stmt->fetchColumn();
    };
    $auditBefore = $auditCount();
    $request = static function (string $method, array $post = []) use ($controller, $id): array {
        $_SERVER['REQUEST_METHOD'] = $method;
        $_POST = $post;
        return $controller->handle($id);
    };
    $denied = static fn (array $data, int $code): bool =>
        $data['http_status'] === $code && $data['tournament'] === null
        && $data['form'] === [] && !$data['can_edit'] && $data['redirect'] === null;

    $_SESSION = [];
    $data = $request('GET');
    $check('Guest GET denied', $denied($data, 401) && $data['requires_login']);
    $data = $request('POST');
    $check('Guest POST denied', $denied($data, 401) && $data['requires_login']);
    $check('Unsupported method rejected', $denied($request('PUT'), 405));

    // Temporary authenticated session using the existing AuthRepository contract.
    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token, true);
    $sessionId = $authRepository->createSession(
        (string) $before['owner_user_id'], $tokenHash,
        gmdate('Y-m-d H:i:s', time() + 600)
    );
    $_SESSION = ['auth' => ['session_id' => $sessionId, 'token' => $token]];
    $csrf = csrf_token();
    $input = ['csrf_token' => $csrf, 'status_revision' => $revision,
        'target_status' => 'CANCELLED', 'reason' => 'Controller cancellation test'];
    $post = static fn (array $changes = []): array => $request('POST', array_replace($input, $changes));

    $data = $request('GET');
    $check('Authorized GET and current revision', $data['http_status'] === 200
        && $data['tournament']['status'] === 'DRAFT'
        && $data['form']['status_revision'] === $revision && $data['can_edit']);
    $check('Available and blocked targets', $data['allowed_targets'] === ['CANCELLED']
        && $data['blocked_targets'] === ['PUBLISHED']);
    $check('Invalid CSRF denied', $denied($post(['csrf_token' => 'invalid-token']), 403));
    $check('Array CSRF denied', $denied($post(['csrf_token' => ['invalid']]), 403));
    $data = $post(['status_revision' => null]);
    $check('Missing revision rejected without rebasing', $data['http_status'] === 422
        && !$data['can_edit'] && $data['form']['status_revision'] === '');
    $data = $post(['target_status' => ['CANCELLED']]);
    $check('Array target rejected', $data['http_status'] === 422 && $data['form']['target_status'] === '');
    $data = $post(['reason' => '']);
    $check('Missing reason allows safe retry', $data['http_status'] === 422
        && $data['can_edit'] && $data['form']['status_revision'] === $revision
        && $data['form']['target_status'] === 'CANCELLED');
    $data = $post(['reason' => ['invalid']]);
    $check('Array reason rejected', $data['http_status'] === 422 && $data['form']['reason'] === '');
    $data = $post(['status_revision' => '2']);
    $check('Stale revision blocks editing', $data['http_status'] === 409
        && $data['conflict'] && !$data['can_edit'] && $data['form']['status_revision'] === '2');
    $data = $post(['target_status' => 'PUBLISHED']);
    $check('Readiness protection on direct POST', $data['http_status'] === 409 && !$data['can_edit']);
    $check('Rejected requests preserve data', $read() === $before && $auditCount() === $auditBefore
        && !isset($_SESSION['tournament_management_notice']) && !$pdo->inTransaction());

    // Only mutate this dedicated fixture after all negative tests pass.
    $data = $post();
    $redirect = 'tournament-management.php?tournament_id=' . rawurlencode($id);
    $check('Cancellation returns 303 redirect', $data['http_status'] === 303
        && $data['redirect'] === $redirect && !$data['can_edit'] && $data['form'] === []);
    $notice = $_SESSION['tournament_management_notice'] ?? [];
    $check('Management flash message created', ($notice['tournament_id'] ?? null) === $id
        && is_string($notice['message'] ?? null) && $notice['message'] !== '');
    unset($_SESSION['tournament_management_notice']);
    $cancelled = $read();
    $check('Cancelled data and audit correct', $cancelled['status'] === 'CANCELLED'
        && (string) $cancelled['status_revision'] === '2' && $auditCount() === $auditBefore + 1);
    $data = $post(['target_status' => 'ARCHIVED', 'reason' => '']);
    $check('Old form cannot archive', $data['http_status'] === 409 && !$data['can_edit']
        && $read() === $cancelled && $auditCount() === $auditBefore + 1
        && !isset($_SESSION['tournament_management_notice']));
    $data = $request('GET');
    $check('Cancelled GET offers archive only', $data['http_status'] === 200
        && $data['allowed_targets'] === ['ARCHIVED'] && $data['form']['status_revision'] === '2');
    $data = $post(['status_revision' => '2', 'target_status' => 'ARCHIVED', 'reason' => '']);
    $check('Archiving returns 303 redirect', $data['http_status'] === 303 && $data['redirect'] === $redirect);
    $data = $request('GET');
    $check('Archived GET is read-only', $data['http_status'] === 200
        && $data['tournament']['status'] === 'ARCHIVED' && !$data['can_edit']
        && $data['allowed_targets'] === [] && $data['form']['status_revision'] === '3');
    $archived = $read();
    $check('Final revision isolation and audit', $archived['status'] === 'ARCHIVED'
        && (string) $archived['status_revision'] === '3'
        && $archived['general_revision'] === $before['general_revision']
        && $archived['branding_revision'] === $before['branding_revision']
        && $auditCount() === $auditBefore + 2 && !$pdo->inTransaction());
    echo "Tournament ID: $id\nFinal status: ARCHIVED\n";
} catch (Throwable $e) {
    $failed = true;
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
} finally {
    $_POST = [];
    $_SESSION = [];
    if ($sessionId !== null && $tokenHash !== null && $authRepository !== null) {
        try {
            $authRepository->revokeSession($sessionId, $tokenHash);
            echo "[SESSION] Revoked.\n";
        } catch (Throwable $e) {
            $failed = true;
            fwrite(STDERR, 'Session cleanup failed: ' . $e->getMessage() . PHP_EOL);
        }
    }
}
echo "Passed: $passed/$total\n";
exit(!$failed && $passed === $total ? 0 : 1);
