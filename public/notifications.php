<?php

declare(strict_types=1);

header('Cache-Control: no-store');
header('Content-Type: text/plain; charset=UTF-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}

try {
    $auth = require dirname(__DIR__) . '/app/bootstrap-auth.php';
    $user = $auth->signedInUser();
    if ($user === null) {
        header('Location: login.php', true, 303);
        exit;
    }

    $csrf = $_POST['csrf_token'] ?? null;
    if (isset($_SESSION['role_preview']) || $user['scope'] !== 'TOURNAMENT'
        || !is_string($csrf) || !csrf_valid($csrf)) {
        throw new DomainException('ไม่สามารถดำเนินการกับการแจ้งเตือนนี้ได้', 403);
    }

    $notifications = require BASE_PATH . '/app/bootstrap-notifications.php';
    $userId = (string) $user['user_id'];
    $action = $_POST['action'] ?? null;
    if ($action === 'read_all') {
        $notifications->markAllRead($userId);
        $returnTo = $_POST['return_tournament_id'] ?? '';
        $location = is_string($returnTo) && preg_match('/\A[1-9][0-9]{0,19}\z/', $returnTo) === 1
            ? 'tournament-dashboard.php?tournament_id=' . rawurlencode($returnTo)
            : 'tournaments.php';
        header('Location: ' . $location, true, 303);
        exit;
    }

    $id = $_POST['notification_id'] ?? null;
    if ($action !== 'open' || !is_string($id) || preg_match('/\A[1-9][0-9]{0,19}\z/', $id) !== 1
        || (strlen($id) === 20 && strcmp($id, '18446744073709551615') > 0)) {
        throw new DomainException('คำขอไม่ถูกต้อง', 422);
    }

    $tournamentId = $notifications->open($userId, $id);
    header('Location: tournament-dashboard.php?tournament_id=' . rawurlencode($tournamentId), true, 303);
} catch (DomainException $exception) {
    http_response_code($exception->getCode());
    echo $exception->getMessage();
} catch (Throwable $exception) {
    error_log('[Sport V3 Notifications] ' . get_class($exception) . ' (' . $exception->getCode() . ')');
    http_response_code(500);
    echo 'ไม่สามารถดำเนินการกับการแจ้งเตือนได้ กรุณาลองใหม่';
}
