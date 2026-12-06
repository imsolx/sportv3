<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\TournamentStatusRepository;
use App\Services\TournamentStatusPolicy;

/**
 * Integration test: Tournament Status Repository (CLI only).
 * Mutates exactly one DRAFT tournament named TEST - Status Repository.
 * Successful run cancels and archives that test tournament permanently.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

$pdo = Database::connection();
$repository = new TournamentStatusRepository(
    $pdo,
    new TournamentStatusPolicy()
);

$projects = $pdo->query(
    "SELECT * FROM tournaments
     WHERE name = 'TEST - Status Repository' AND status = 'DRAFT'"
)->fetchAll(PDO::FETCH_ASSOC);

if (count($projects) !== 1) {
    fwrite(STDERR, "Exactly one DRAFT test tournament is required.\n");
    exit(1);
}
$project = $projects[0];
$id = (string) $project['tournament_id'];
$owner = (string) $project['owner_user_id'];
$revision = (string) $project['status_revision'];

if (in_array($id, ['7', '8'], true)) {
    fwrite(STDERR, "Refusing to modify protected test tournament 7 or 8.\n");
    exit(1);
}

$systemUser = $pdo->query(
    "SELECT user_id FROM users
     WHERE scope = 'SYSTEM' AND status = 'ACTIVE' LIMIT 1"
)->fetchColumn();
if ($systemUser === false) {
    fwrite(STDERR, "System test account not found.\n");
    exit(1);
}

$read = static function () use ($pdo, $id): array {
    $statement = $pdo->prepare('SELECT * FROM tournaments WHERE tournament_id = :id');
    $statement->execute(['id' => $id]);
    $row = $statement->fetch(PDO::FETCH_ASSOC);
    if ($row === false) {
        throw new RuntimeException('Test tournament not found.');
    }
    return $row;
};

$auditCount = static function () use ($pdo, $id): int {
    $statement = $pdo->prepare(
        "SELECT COUNT(*)
         FROM audit_logs
         WHERE tournament_id = :id AND action_code = 'tournament.status.updated'"
    );
    $statement->execute(['id' => $id]);
    return (int) $statement->fetchColumn();
};

$expectError = static function (callable $callback, int $expected): bool {
    try {
        $callback();
        return false;
    } catch (DomainException $exception) {
        $actual = $exception->getCode();
        if ($actual !== $expected) {
            fwrite(
                STDERR,
                "Expected $expected, got $actual: " . $exception->getMessage() . PHP_EOL
            );
        }
        return $actual === $expected;
    }
};
$tests = [];
$report = static function (bool $complete = false) use (&$tests): void {
    $passed = count(array_filter($tests, static fn ($ok): bool => $ok === true));
    echo PHP_EOL . "Passed: $passed/22" . PHP_EOL;
    if (!$complete) {
        echo "Stopped early; " . count($tests) . " of 22 tests executed.\n";
    }
};

// Stop on first failure to avoid later state changes after a failed check.
$check = static function (string $name, bool $ok) use (&$tests, $report): void {
    $tests[$name] = $ok;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
    if (!$ok) {
        $report();
        exit(1);
    }
};

try {
    echo "Test tournament ID: $id\n";
    $initialAudit = $auditCount();

    $check(
        'Invalid revision rejected',
        $expectError(fn () => $repository->updateStatus($id, $owner, '0', 'CANCELLED', 'Test'), 422)
    );
    $check(
        'Unauthorized account denied',
        $expectError(
            fn () => $repository->updateStatus($id, (string) $systemUser, $revision, 'CANCELLED', 'Test'),
            403
        )
    );
    $check(
        'Unknown status rejected',
        $expectError(fn () => $repository->updateStatus($id, $owner, $revision, 'UNKNOWN'), 422)
    );
    $check(
        'Skipped transition rejected',
        $expectError(fn () => $repository->updateStatus($id, $owner, $revision, 'COMPLETED'), 409)
    );
    $check(
        'Publishing blocked until ready',
        $expectError(fn () => $repository->updateStatus($id, $owner, $revision, 'PUBLISHED'), 409)
    );
    $check(
        'Missing reason rejected',
        $expectError(fn () => $repository->updateStatus($id, $owner, $revision, 'CANCELLED'), 422)
    );
    $check(
        'Blank reason rejected',
        $expectError(fn () => $repository->updateStatus($id, $owner, $revision, 'CANCELLED', '   '), 422)
    );
    $check(
        'Long reason rejected',
        $expectError(
            fn () => $repository->updateStatus($id, $owner, $revision, 'CANCELLED', str_repeat('A', 501)),
            422
        )
    );
    $check(
        'Rejected requests change nothing',
        $read() === $project && $auditCount() === $initialAudit && !$pdo->inTransaction()
    );

    // Mutation tests: only the dedicated test project is changed.
    $reason = 'Repository cancellation test';
    $check(
        'Cancellation succeeds',
        $repository->updateStatus($id, $owner, $revision, 'CANCELLED', $reason) === true
    );
    $cancelled = $read();
    $check('Status becomes CANCELLED', $cancelled['status'] === 'CANCELLED');
    $check('Status revision incremented', (int) $cancelled['status_revision'] === (int) $revision + 1);
    $check(
        'Other revisions preserved',
        $cancelled['general_revision'] === $project['general_revision']
            && $cancelled['branding_revision'] === $project['branding_revision']
    );
    $check('Cancellation audit created', $auditCount() === $initialAudit + 1);

    $statement = $pdo->prepare(
        "SELECT before_json, after_json
         FROM audit_logs
         WHERE tournament_id = :id AND action_code = 'tournament.status.updated'"
    );
    $statement->execute(['id' => $id]);
    $auditCorrect = false;
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $log) {
        $before = json_decode($log['before_json'], true, 512, JSON_THROW_ON_ERROR);
        $after = json_decode($log['after_json'], true, 512, JSON_THROW_ON_ERROR);
        if (
            ($before['status'] ?? null) === 'DRAFT'
            && ($before['status_revision'] ?? null) === $revision
            && ($after['status'] ?? null) === 'CANCELLED'
            && ($after['status_revision'] ?? null) === (string) $cancelled['status_revision']
            && ($after['reason'] ?? null) === $reason
        ) {
            $auditCorrect = true;
            break;
        }
    }
    $check('Audit contains transition and reason', $auditCorrect);

    $cancelledRevision = (string) $cancelled['status_revision'];
    $check(
        'Stale revision rejected',
        $expectError(fn () => $repository->updateStatus($id, $owner, $revision, 'ARCHIVED'), 409)
    );
    $check(
        'Reverse transition rejected',
        $expectError(fn () => $repository->updateStatus($id, $owner, $cancelledRevision, 'DRAFT'), 409)
    );
    $check(
        'Conflict preserves current data',
        $read() === $cancelled && $auditCount() === $initialAudit + 1
    );
    $check(
        'Archiving succeeds',
        $repository->updateStatus($id, $owner, $cancelledRevision, 'ARCHIVED') === true
    );

    $archived = $read();
    $archivedRevision = (string) $archived['status_revision'];
    $check(
        'Archived state and revision correct',
        $archived['status'] === 'ARCHIVED'
            && (int) $archivedRevision === (int) $revision + 2
            && $archived['general_revision'] === $project['general_revision']
            && $archived['branding_revision'] === $project['branding_revision']
    );
    $check(
        'Archived tournament cannot reopen',
        $expectError(fn () => $repository->updateStatus($id, $owner, $archivedRevision, 'DRAFT'), 409)
    );
    $check(
        'Transaction and audit correct',
        !$pdo->inTransaction() && $auditCount() === $initialAudit + 2 && $read() === $archived
    );

    echo 'Final status: ' . $archived['status'] . PHP_EOL;
    echo 'Status revision: ' . $archived['status_revision'] . PHP_EOL;
    $report(true);
    exit(0);
} catch (Throwable $exception) {
    fwrite(STDERR, '[ERROR] ' . $exception->getMessage() . PHP_EOL);
    $report();
    exit(1);
}
