<?php

declare(strict_types=1);

/**
 * CLI integration test for status revision read integration.
 * Reads only a dedicated TEST - tournament; creates and revokes a temporary
 * authentication session. Does not update tournaments or audit logs directly.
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

$read = static function () use ($pdo, $id): array {
    $stmt = $pdo->prepare(
        'SELECT t.*, CAST(t.status_revision AS CHAR) AS expected_status_revision,
         CAST(t.general_revision AS CHAR) AS expected_general_revision,
         CAST(t.branding_revision AS CHAR) AS expected_branding_revision
         FROM tournaments AS t WHERE t.tournament_id = :id'
    );
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row === false || !str_starts_with((string) $row['name'], 'TEST - ')) {
        throw new RuntimeException('Use an existing tournament named TEST - ... only.');
    }
    return $row;
};
$auditCount = static function () use ($pdo, $id): int {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM audit_logs
        WHERE tournament_id = :id AND action_code = 'tournament.status.updated'");
    $stmt->execute(['id' => $id]);
    return (int) $stmt->fetchColumn();
};

$passed = 0;
$total = 10;
$check = static function (string $label, bool $ok) use (&$passed): void {
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    if (!$ok) {
        throw new RuntimeException('Test failed: ' . $label);
    }
    $passed++;
};
$sessionId = null;
$tokenHash = null;
$failed = false;

try {
    $before = $read();
    $initialAudit = $auditCount();
    $_SESSION = [];
    $guestDenied = false;
    try {
        $service->getForCurrentUser($id);
    } catch (DomainException $e) {
        $guestDenied = $e->getCode() === 401;
    }
    $check('Guest read denied', $guestDenied);

    // Same temporary-session contract as the previous status service test.
    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token, true);
    $sessionId = $authRepository->createSession(
        (string) $before['owner_user_id'],
        $tokenHash,
        gmdate('Y-m-d H:i:s', time() + 600)
    );
    $_SESSION = ['auth' => ['session_id' => $sessionId, 'token' => $token]];

    $current = $service->getForCurrentUser($id);
    $check('Authorized tournament read', (string) ($current['tournament_id'] ?? '') === $id);
    $check('Current status matches database', ($current['status'] ?? null) === $before['status']);
    $check('Status revision field exists', array_key_exists('status_revision', $current));
    $check('Status revision is a string', is_string($current['status_revision']));
    $check('Status revision matches database', $current['status_revision'] === $before['expected_status_revision']);
    $check('General revision preserved', ($current['general_revision'] ?? null) === $before['expected_general_revision']);
    $check('Branding revision preserved', ($current['branding_revision'] ?? null) === $before['expected_branding_revision']);
    $managementData = $management->getForCurrentUser($id);
    $check('Management and status read agree', ($managementData['status_revision'] ?? null) === $current['status_revision']
        && ($managementData['status'] ?? null) === $current['status']);
    $check('Tournament and status audit unchanged', $read() === $before && $auditCount() === $initialAudit && !$pdo->inTransaction());

    echo 'Tournament ID: ' . $id . PHP_EOL;
    echo 'Status: ' . $current['status'] . PHP_EOL;
    echo 'Status revision: ' . $current['status_revision'] . PHP_EOL;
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
echo "Passed: $passed/$total\n";
exit(!$failed && $passed === $total ? 0 : 1);
