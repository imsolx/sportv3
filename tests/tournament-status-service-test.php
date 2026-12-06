<?php

declare(strict_types=1);

/**
 * CLI integration test. Changes one dedicated test tournament to CANCELLED
 * then ARCHIVED. Do not run against a real tournament.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

$root = dirname(__DIR__);
$auth = require $root . '/app/bootstrap-auth.php';
$management = require $root . '/app/bootstrap-tournament-management.php';
$pdo = App\Core\Database::connection();
$authRepository = new App\Repositories\AuthRepository($pdo);
$policy = new App\Services\TournamentStatusPolicy();
$service = new App\Services\TournamentStatusService(
    $auth,
    $management,
    new App\Repositories\TournamentStatusRepository($pdo, $policy),
    $policy
);

$projects = $pdo->query(
    "SELECT * FROM tournaments
     WHERE name = 'TEST - Status Service' AND status = 'DRAFT'"
)->fetchAll(PDO::FETCH_ASSOC);

if (count($projects) !== 1) {
    fwrite(STDERR, "Exactly one DRAFT tournament named TEST - Status Service is required.\n");
    exit(1);
}

$project = $projects[0];
$id = (string) $project['tournament_id'];
$owner = (string) $project['owner_user_id'];
$revision = (string) $project['status_revision'];
if (in_array($id, ['7', '8'], true)) {
    fwrite(STDERR, "Refusing to modify protected tournament 7 or 8.\n");
    exit(1);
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
$expectError = static function (callable $fn, int $code): bool {
    try {
        $fn();
        return false;
    } catch (DomainException $e) {
        if ($e->getCode() !== $code) {
            fwrite(STDERR, "Expected $code, got " . $e->getCode() . ': ' . $e->getMessage() . PHP_EOL);
        }
        return $e->getCode() === $code;
    }
};
$passed = 0;
$executed = 0;
$total = 21;
$check = static function (string $label, bool $ok) use (&$passed, &$executed): void {
    $executed++;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    if (!$ok) {
        throw new RuntimeException('Test failed: ' . $label);
    }
    $passed++;
};

$input = ['status_revision' => $revision, 'target_status' => 'CANCELLED', 'reason' => 'Service cancellation test'];
$update = static fn (array $fields): bool => $service->updateStatusForCurrentUser($id, $fields);
$initialAudit = $auditCount();
$sessionId = null;
$tokenHash = null;
$failed = false;

try {
    $_SESSION = [];
    $check('Guest read denied', $expectError(fn () => $service->getForCurrentUser($id), 401));
    $check('Guest update denied', $expectError(fn () => $update($input), 401));

    // Use the same temporary-session contract as previous service tests.
    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token, true);
    $sessionId = $authRepository->createSession(
        $owner, $tokenHash, gmdate('Y-m-d H:i:s', time() + 600)
    );
    $_SESSION = ['auth' => ['session_id' => $sessionId, 'token' => $token]];

    $current = $service->getForCurrentUser($id);
    $check('Authorized read succeeds', (string) $current['tournament_id'] === $id && $current['status'] === 'DRAFT');
    $check('Missing revision rejected', $expectError(fn () => $update(['target_status' => 'CANCELLED']), 422));
    $check('Array revision rejected', $expectError(fn () => $update(array_replace($input, ['status_revision' => ['1']])), 422));
    $check('Zero revision rejected', $expectError(fn () => $update(array_replace($input, ['status_revision' => '0'])), 422));
    $check('Revision overflow rejected', $expectError(fn () => $update(array_replace($input, ['status_revision' => '18446744073709551616'])), 422));
    $check('Unknown target rejected', $expectError(fn () => $update(array_replace($input, ['target_status' => 'UNKNOWN'])), 422));
    $check('Array target rejected', $expectError(fn () => $update(array_replace($input, ['target_status' => ['CANCELLED']])), 422));
    $check('Array reason rejected', $expectError(fn () => $update(array_replace($input, ['reason' => ['test']])), 422));
    $check('Missing cancellation reason rejected', $expectError(fn () => $update(array_replace($input, ['reason' => null])), 422));
    $check('Publishing blocked until ready', $expectError(fn () => $update(array_replace($input, ['target_status' => 'PUBLISHED'])), 409));
    $stale = $revision === '1' ? '2' : '1';
    $check('Stale revision rejected', $expectError(fn () => $update(array_replace($input, ['status_revision' => $stale])), 409));
    $check('Rejected requests change nothing', $read() === $project && $auditCount() === $initialAudit && !$pdo->inTransaction());

    // Real mutations only after all negative tests pass.
    $check('Cancellation succeeds', $update($input + ['user_id' => '0', 'tournament_id' => '0']) === true);
    $cancelled = $read();
    $check('Cancelled status and revision correct', $cancelled['status'] === 'CANCELLED' && (int) $cancelled['status_revision'] === (int) $revision + 1);
    $check('Cancellation audit created', $auditCount() === $initialAudit + 1);
    $check('Old form rejected', $expectError(fn () => $update(['status_revision' => $revision, 'target_status' => 'ARCHIVED']), 409));
    $check('Archiving succeeds', $update(['status_revision' => (string) $cancelled['status_revision'], 'target_status' => 'ARCHIVED']) === true);
    $archived = $read();
    $check('Archived status and revisions correct', $archived['status'] === 'ARCHIVED'
        && (int) $archived['status_revision'] === (int) $revision + 2
        && $archived['general_revision'] === $project['general_revision']
        && $archived['branding_revision'] === $project['branding_revision']);
    $check('Terminal state and audit protected', $expectError(fn () => $update(['status_revision' => (string) $archived['status_revision'], 'target_status' => 'DRAFT']), 409)
        && $auditCount() === $initialAudit + 2 && $read() === $archived && !$pdo->inTransaction());
} catch (Throwable $e) {
    $failed = true;
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
} finally {
    $_SESSION = [];
    if ($sessionId !== null && $tokenHash !== null) {
        try {
            $authRepository->revokeSession($sessionId, $tokenHash);
            echo "[SESSION] Revoked.\n";
        } catch (Throwable $e) {
            $failed = true;
            fwrite(STDERR, 'Session cleanup failed: ' . $e->getMessage() . PHP_EOL);
        }
    }
}
echo "Tournament ID: $id\n";
echo "Passed: $passed/$total\n";
if ($executed !== $total) {
    echo "Stopped early; $executed of $total tests executed.\n";
}
exit(!$failed && $passed === $total ? 0 : 1);
