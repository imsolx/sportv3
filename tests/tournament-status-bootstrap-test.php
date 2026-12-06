<?php

declare(strict_types=1);

/**
 * CLI integration test for Tournament Status Bootstrap.
 * Creates and revokes a temporary authentication session.
 * No successful status update is attempted.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

$id = $argv[1] ?? '8';
if (
    preg_match('/\A[1-9][0-9]{0,19}\z/', $id) !== 1
    || (strlen($id) === 20 && strcmp($id, '18446744073709551615') > 0)
) {
    fwrite(STDERR, "Invalid tournament ID.\n");
    exit(1);
}

$root = dirname(__DIR__);
$passed = 0;
$total = 10;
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
$expectError = static function (callable $callback, int $code): bool {
    try {
        $callback();
        return false;
    } catch (DomainException $e) {
        return $e->getCode() === $code;
    }
};

try {
    // Load the real bootstrap under test, rather than manually wiring dependencies.
    $service = require $root . '/app/bootstrap-tournament-status.php';
    $check('Bootstrap returns TournamentStatusService', $service instanceof App\Services\TournamentStatusService);

    $pdo = App\Core\Database::connection();
    $check('Database connection ready', $pdo instanceof PDO && (int) $pdo->query('SELECT 1')->fetchColumn() === 1);
    $authRepository = new App\Repositories\AuthRepository($pdo);

    $read = static function () use ($pdo, $id): array {
        $stmt = $pdo->prepare('SELECT t.*, CAST(t.status_revision AS CHAR) AS expected_status_revision FROM tournaments AS t WHERE t.tournament_id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false || !str_starts_with((string) $row['name'], 'TEST - ')) {
            throw new RuntimeException('Use an existing tournament named TEST - ... only.');
        }
        return $row;
    };
    $auditCount = static function () use ($pdo, $id): int {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM audit_logs WHERE tournament_id = :id AND action_code = 'tournament.status.updated'");
        $stmt->execute(['id' => $id]);
        return (int) $stmt->fetchColumn();
    };
    $before = $read();
    $auditBefore = $auditCount();
    $_SESSION = [];

    $check('Guest read denied', $expectError(fn() => $service->getForCurrentUser($id), 401));
    // Empty payload ensures no valid mutation is requested even if authorization fails.
    $check('Guest update denied', $expectError(fn() => $service->updateStatusForCurrentUser($id, []), 401));

    // Same temporary authentication contract as the passed revision read test.
    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token, true);
    $sessionId = $authRepository->createSession(
        (string) $before['owner_user_id'],
        $tokenHash,
        gmdate('Y-m-d H:i:s', time() + 600)
    );
    $_SESSION = ['auth' => ['session_id' => $sessionId, 'token' => $token]];

    $current = $service->getForCurrentUser($id);
    $check('Authorized read succeeds', (string) ($current['tournament_id'] ?? '') === $id);
    $check('Status matches database', ($current['status'] ?? null) === $before['status']);
    $check('Revision is current string', ($current['status_revision'] ?? null) === $before['expected_status_revision'] && is_string($current['status_revision']));
    $check('Missing revision rejected', $expectError(fn() => $service->updateStatusForCurrentUser($id, []), 422));
    $check('Unknown target rejected', $expectError(fn() => $service->updateStatusForCurrentUser($id, [
        'status_revision' => $current['status_revision'],
        'target_status' => 'UNKNOWN',
    ]), 422));
    $check('Tournament and audit unchanged', $read() === $before && $auditCount() === $auditBefore && !$pdo->inTransaction());
} catch (Throwable $e) {
    $failed = true;
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
} finally {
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
