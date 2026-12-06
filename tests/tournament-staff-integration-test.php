<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = realpath(dirname(__DIR__));
if (str_replace('\\', '/', $root ?: '') !== 'C:/xampp/htdocs/sport_v3_lab') {
    fwrite(STDERR, "Run this fixture only from the Sport V3 LAB worktree.\n");
    exit(1);
}

require $root . '/app/bootstrap.php';
$pdo = App\Core\Database::connection();
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== 'sportv3_lab') {
    fwrite(STDERR, "Unexpected database for staff integration test.\n");
    exit(1);
}

final class StaffTestClient
{
    private string $cookie = '';
    private const BASE = 'http://localhost/sport_v3_lab/public/';

    public function request(string $path, ?array $post = null): array
    {
        $headers = $this->cookie === '' ? [] : ['Cookie: ' . $this->cookie];
        if ($post !== null) {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        }
        $body = file_get_contents(self::BASE . $path, false, stream_context_create([
            'http' => [
                'method' => $post === null ? 'GET' : 'POST',
                'header' => $headers,
                'content' => $post === null ? '' : http_build_query($post),
                'ignore_errors' => true,
                'follow_location' => 0,
                'timeout' => 10,
            ],
        ]));
        if ($body === false || preg_match('/^HTTP\/\S+ (\d{3})/', $http_response_header[0] ?? '', $status) !== 1) {
            throw new RuntimeException('LAB HTTP request failed: ' . $path);
        }

        $location = '';
        foreach ($http_response_header as $header) {
            if (preg_match('/^Set-Cookie:\s*(sport_v3_lab=[^;]*)/i', $header, $cookie) === 1) {
                $this->cookie = $cookie[1];
            }
            if (str_starts_with(strtolower($header), 'location:')) {
                $location = trim(substr($header, 9));
            }
        }
        return [(int) $status[1], $body, $location];
    }

    public function login(string $email, string $password): void
    {
        [$code, $html] = $this->request('login.php');
        if ($code !== 200) {
            throw new RuntimeException("Login page returned $code");
        }
        [$code, , $location] = $this->request('login.php', [
            'email' => $email,
            'password' => $password,
            'csrf_token' => self::token($html),
        ]);
        if ($code !== 303 || $location !== 'tournaments.php') {
            throw new RuntimeException("Fixture login failed with status $code");
        }
    }

    public static function token(string $body): string
    {
        if (preg_match('/name="csrf_token"\s+value="([a-f0-9]+)"/', $body, $token) !== 1) {
            throw new RuntimeException('CSRF input missing from rendered form');
        }
        return $token[1];
    }
}

function run(PDO $pdo, string $sql, array $parameters = []): PDOStatement
{
    $statement = $pdo->prepare($sql);
    $statement->execute($parameters);
    return $statement;
}

function check(string $label, bool $result): void
{
    if (!$result) {
        throw new RuntimeException($label);
    }
    echo "[PASS] $label\n";
}

function sidebarCurrent(string $html, string $page, string $id): bool
{
    $pattern = '/<a\s+href="' . preg_quote($page . '?tournament_id=' . $id, '/')
        . '"[^>]*\baria-current="page"/s';
    return preg_match($pattern, $html) === 1;
}

$tag = bin2hex(random_bytes(5));
$password = bin2hex(random_bytes(20));
$passwordHash = password_hash($password, PASSWORD_DEFAULT);
$users = [];
$emails = [];

try {
    foreach (['admin', 'guest', 'candidate', 'outside', 'suspended', 'system'] as $kind) {
        $emails[$kind] = "$tag-$kind@example.test";
        run($pdo, 'INSERT INTO users (scope, email, password_hash, display_name, status) VALUES (?, ?, ?, ?, ?)', [
            $kind === 'system' ? 'SYSTEM' : 'TOURNAMENT',
            $emails[$kind],
            $passwordHash,
            "Staff QA $kind $tag",
            $kind === 'suspended' ? 'SUSPENDED' : 'ACTIVE',
        ]);
        $users[$kind] = $pdo->lastInsertId();
    }

    $insertTournament = 'INSERT INTO tournaments (slug, name, owner_user_id) VALUES (?, ?, ?)';
    run($pdo, $insertTournament, ["staff-qa-$tag", "Staff QA $tag", $users['admin']]);
    $first = $pdo->lastInsertId();
    run($pdo, $insertTournament, ["staff-qa-$tag-other", "Staff QA Other $tag", $users['admin']]);
    $other = $pdo->lastInsertId();

    $insertMember = 'INSERT INTO tournament_staff (tournament_id, user_id, role_code) VALUES (?, ?, ?)';
    run($pdo, $insertMember, [$first, $users['admin'], 'OPERATION_ADMIN']);
    $owner = $pdo->lastInsertId();
    run($pdo, $insertMember, [$first, $users['guest'], 'SPORT_MANAGER']);
    run($pdo, $insertMember, [$other, $users['admin'], 'OPERATION_ADMIN']);
    run($pdo, $insertMember, [$other, $users['outside'], 'PUBLIC_RELATION']);
    $outside = $pdo->lastInsertId();

    $staffUrl = "tournament-staff.php?tournament_id=$first";
    $overview = "tournament-dashboard.php?tournament_id=$first";
    $admin = new StaffTestClient();
    [$code, , $location] = $admin->request($staffUrl);
    check('Anonymous requests are redirected to login', $code === 302 && $location === 'login.php');

    $admin->login($emails['admin'], $password);
    [$code, $html] = $admin->request($staffUrl);
    check('Operation Admin opens Staff Management', $code === 200 && str_contains($html, 'id="staff-heading"'));
    check('List is scoped to the current tournament', str_contains($html, $emails['guest']) && !str_contains($html, $emails['outside']));
    check('Staff sidebar menu is active', sidebarCurrent($html, 'tournament-staff.php', $first));

    [, $search] = $admin->request($staffUrl . '&q=' . rawurlencode("Staff QA guest $tag"));
    check('Search matches display name', str_contains($search, $emails['guest']) && !str_contains($search, 'data-staff-id="' . $owner . '"'));
    [, $search] = $admin->request($staffUrl . '&q=' . rawurlencode($emails['guest']) . '&role_filter=SPORT_MANAGER');
    check('Search matches email and combines with role filter', str_contains($search, $emails['guest']) && !str_contains($search, 'data-staff-id="' . $owner . '"'));
    [, $search] = $admin->request($staffUrl . '&role_filter=MATCH_OFFICIAL');
    check('Role filter renders an empty state when no members match', str_contains($search, 'ไม่พบสมาชิกตามเงื่อนไขที่ค้นหา'));

    $canWrite = new StaffTestClient();
    $canWrite->login($emails['guest'], $password);
    check('Member without staff.manage is denied', $canWrite->request($staffUrl)[0] === 403);

    $csrf = StaffTestClient::token($html);
    $post = static function (array $form, ?string $token = null) use ($admin, $staffUrl, $csrf): array {
        return $admin->request($staffUrl, $form + ['csrf_token' => $token ?? $csrf]);
    };
    $add = ['action' => 'add', 'email' => $emails['candidate'], 'role' => 'SPORT_MANAGER'];
    check('Invalid CSRF is denied', $post($add, 'incorrect')[0] === 403);
    check('Escalation to Operation Admin and System Admin is denied',
        $post(array_replace($add, ['role' => 'OPERATION_ADMIN']))[0] === 422
        && $post(array_replace($add, ['role' => 'SYSTEM_ADMIN']))[0] === 422);
    [$systemCode, $systemBody] = $post(array_replace($add, ['email' => $emails['system']]));
    [$suspendedCode, $suspendedBody] = $post(array_replace($add, ['email' => $emails['suspended']]));
    check('System and inactive accounts are rejected without exposing their identity',
        $systemCode === 422 && $suspendedCode === 422
        && !str_contains($systemBody, $emails['system']) && !str_contains($suspendedBody, $emails['suspended']));

    [$code, , $location] = $post($add);
    check('Existing account can be added through POST/redirect', $code === 303 && $location === $staffUrl);
    [, $notice] = $admin->request($staffUrl);
    check('Successful mutation renders a confirmation and new member', str_contains($notice, 'เพิ่มทีมงานแล้ว') && str_contains($notice, $emails['candidate']));
    check('Duplicate membership is rejected', $post($add)[0] === 409);
    $member = (string) run($pdo, 'SELECT staff_id FROM tournament_staff WHERE tournament_id = ? AND user_id = ?', [$first, $users['candidate']])->fetchColumn();
    check('Cross-tournament mutation is denied', $post(['action' => 'suspend', 'staff_id' => $outside])[0] === 404);
    check('Changing or suspending an Operation Admin is denied',
        $post(['action' => 'role', 'staff_id' => $owner, 'role' => 'PUBLIC_RELATION'])[0] === 403
        && $post(['action' => 'suspend', 'staff_id' => $owner])[0] === 403);

    run($pdo, 'INSERT INTO sports (code, name_th) VALUES (?, ?)', ["STAFF_QA_$tag", "Staff QA sport $tag"]);
    $sport = $pdo->lastInsertId();
    run($pdo, 'INSERT INTO tournament_sports (tournament_id, sport_id, event_code, display_name) VALUES (?, ?, ?, ?)', [$first, $sport, 'STAFF-QA', 'Staff QA event']);
    $event = $pdo->lastInsertId();
    $assignmentCreated = false;
    try {
        run($pdo, "INSERT INTO sport_staff_assignments (tournament_id, tournament_sport_id, staff_id, duty) VALUES (?, ?, ?, 'MANAGER')", [$first, $event, $member]);
        $assignmentCreated = true;
    } catch (PDOException $error) {
        if (!in_array((int) ($error->errorInfo[1] ?? 0), [1305, 1370], true)
            || !str_contains($error->getMessage(), 'assert_sport_active')) {
            throw $error;
        }
        echo "[SKIP] Sport assignment fixture requires the existing assert_sport_active routine.\n";
    }
    if ($assignmentCreated) {
        check('Current sport assignment blocks role changes and suspension',
            $post(['action' => 'role', 'staff_id' => $member, 'role' => 'PUBLIC_RELATION'])[0] === 409
            && $post(['action' => 'suspend', 'staff_id' => $member])[0] === 409);
        run($pdo, 'DELETE FROM sport_staff_assignments WHERE tournament_id = ? AND tournament_sport_id = ? AND staff_id = ?', [$first, $event, $member]);
    }

    check('Role can be changed to another allowed role',
        $post(['action' => 'role', 'staff_id' => $member, 'role' => 'PUBLIC_RELATION'])[0] === 303);
    run($pdo, "INSERT INTO pr_posts (tournament_id, author_staff_id, slug, post_type, title, body)
        VALUES (?, ?, ?, 'NEWS', 'Staff QA draft', 'Fixture')", [$first, $member, "staff-qa-$tag"]);
    $prPost = $pdo->lastInsertId();
    check('Unfinished PR work blocks role changes and suspension',
        $post(['action' => 'role', 'staff_id' => $member, 'role' => 'MATCH_OFFICIAL'])[0] === 409
        && $post(['action' => 'suspend', 'staff_id' => $member])[0] === 409);
    run($pdo, "UPDATE pr_posts SET status = 'ARCHIVED' WHERE post_id = ? AND tournament_id = ?", [$prPost, $first]);

    $candidate = new StaffTestClient();
    $candidate->login($emails['candidate'], $password);
    check('Active member can open the tournament dashboard', $candidate->request($overview)[0] === 200);
    check('Member can be suspended', $post(['action' => 'suspend', 'staff_id' => $member])[0] === 303);
    [$suspendedStatus] = $candidate->request($overview);
    check('Suspension removes tournament access from an existing session',
        in_array($suspendedStatus, [403, 404], true)
        && run($pdo, 'SELECT status FROM users WHERE user_id = ?', [$users['candidate']])->fetchColumn() === 'ACTIVE');
    check('Member can be enabled again', $post(['action' => 'enable', 'staff_id' => $member])[0] === 303
        && $candidate->request($overview)[0] === 200);

    $audit = run($pdo, "SELECT action_code, before_json, after_json FROM audit_logs
        WHERE tournament_id = ? AND actor_user_id = ? AND entity_table = 'tournament_staff' AND entity_key = ?
        ORDER BY audit_id", [$first, $users['admin'], $member])->fetchAll();
    check('Audit logs record only successful changes with before and after values',
        array_column($audit, 'action_code') === [
            'tournament.staff.added', 'tournament.staff.role_changed', 'tournament.staff.suspended', 'tournament.staff.enabled',
        ]
        && $audit[0]['before_json'] === null
        && json_decode($audit[1]['before_json'], true)['role_code'] === 'SPORT_MANAGER'
        && json_decode($audit[1]['after_json'], true)['role_code'] === 'PUBLIC_RELATION'
        && json_decode($audit[2]['after_json'], true)['status'] === 'SUSPENDED'
        && json_decode($audit[3]['before_json'], true)['status'] === 'SUSPENDED'
        && json_decode($audit[3]['after_json'], true)['status'] === 'ACTIVE');

    [$manageCode, $management] = $admin->request("tournament-management.php?tournament_id=$first");
    check('Tournament Management still renders and links to Staff',
        $manageCode === 200 && sidebarCurrent($management, 'tournament-management.php', $first)
        && str_contains($management, 'href="' . $staffUrl . '"'));

    run($pdo, "UPDATE tournaments SET status = 'CANCELLED' WHERE tournament_id = ?", [$first]);
    [$readCode, $readOnly] = $admin->request($staffUrl);
    check('Non-DRAFT tournament is readable but its POST is blocked',
        $readCode === 200 && !str_contains($readOnly, 'id="staff-add"')
        && $post(['action' => 'suspend', 'staff_id' => $member])[0] === 409);
    echo "Staff integration test completed for LAB fixture $tag.\n";
} catch (Throwable $error) {
    fwrite(STDERR, '[FAIL] ' . $error->getMessage() . "\n");
    $failed = true;
} finally {
    foreach ($users as $userId) {
        run($pdo, "UPDATE users SET status = 'ARCHIVED' WHERE user_id = ?", [$userId]);
    }
}

exit(empty($failed) ? 0 : 1);
