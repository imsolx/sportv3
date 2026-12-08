<?php

declare(strict_types=1);

use App\Core\Database;
use App\Services\RolePreview;

header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}

$auth = require dirname(__DIR__) . '/app/bootstrap-auth.php';

if (!RolePreview::isLocal()) {
    http_response_code(404);
    exit;
}

$account = $auth->signedInUser();
if ($account === null) {
    header('Location: login.php', true, 303);
    exit;
}

if (!csrf_valid(post_string('csrf_token'))) {
    http_response_code(403);
    exit('แบบฟอร์มหมดอายุ กรุณาโหลดหน้าใหม่');
}

if (post_string('restore_role') === '1') {
    $destination = $account['scope'] === 'SYSTEM' ? 'system-dashboard.php' : 'tournaments.php';
    unset($_SESSION['role_preview']);
} else {
    $options = (new RolePreview(Database::connection()))->options($account);
    $choice = post_string('role_preview');
    $option = $options[$choice] ?? null;
    if ($option === null) {
        http_response_code(403);
        exit('บัญชีนี้ไม่สามารถเปิดมุมมองทดสอบที่เลือกได้');
    }

    $_SESSION['role_preview'] = $choice;
    $destination = 'tournament-dashboard.php?tournament_id=' . $option['tournament_id'];
}

unset($_SESSION['csrf_token']);
session_write_close();
header('Location: ' . $destination, true, 303);
