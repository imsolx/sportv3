<?php

declare(strict_types=1);

use App\Services\TournamentStaffService;

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');

function staffSearchResponse(
    int $status,
    array $data
): never {

    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE
            | JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {

    header('Allow: POST');

    staffSearchResponse(405, [
        'error' => 'Method not allowed',
    ]);
}

$tournamentId = $_GET['tournament_id'] ?? null;

if (
    !is_string($tournamentId)
    || preg_match(
        '/\A[1-9][0-9]{0,19}\z/',
        $tournamentId
    ) !== 1
    || (
        strlen($tournamentId) === 20
        && strcmp(
            $tournamentId,
            '18446744073709551615'
        ) > 0
    )
) {

    staffSearchResponse(404, [
        'error' => 'ไม่พบโครงการ',
    ]);
}

try {

    $service = require dirname(__DIR__)
        . '/app/bootstrap-tournament-staff.php';

    if (!$service instanceof TournamentStaffService) {
        throw new RuntimeException(
            'Invalid staff service'
        );
    }

    if (post_body_too_large()) {
        staffSearchResponse(413, [
            'error' => 'ข้อมูลเกินกำหนด',
        ]);
    }

    $csrf = $_POST['csrf_token'] ?? null;

    if (!is_string($csrf) || !csrf_valid($csrf)) {

        staffSearchResponse(403, [
            'error' => 'กรุณาโหลดหน้าใหม่',
        ]);
    }

    $users = $service->searchForCurrentUser(
        $tournamentId,
        $_POST['q'] ?? null
    );

    staffSearchResponse(200, [
        'users' => $users,
    ]);
} catch (DomainException $e) {

    $code = $e->getCode();

    if (!in_array(
        $code,
        [401, 403, 404, 409, 422],
        true
    )) {
        staffSearchResponse(500, [
            'error' => 'ไม่สามารถค้นหาบัญชีได้',
        ]);
    }

    staffSearchResponse($code, [
        'error' => $e->getMessage(),
    ]);
} catch (Throwable $e) {

    error_log(
        '[Staff Search] ' . get_class($e)
            . ' Code: ' . $e->getCode()
    );

    staffSearchResponse(500, [
        'error' => 'เกิดข้อผิดพลาดในการค้นหา',
    ]);
}
