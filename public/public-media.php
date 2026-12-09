<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\PublicMediaRepository;
use App\Services\PublicMediaService;

// Public read-only image endpoint
// ไม่ใช้สิทธิ์สมาชิกโครงการ

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Cross-Origin-Resource-Policy: same-origin');

// 1. อนุญาตเฉพาะ GET และ HEAD
$method = $_SERVER['REQUEST_METHOD'] ?? '';

if (!in_array($method, ['GET', 'HEAD'], true)) {

    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}

// 2. ตรวจสอบ Request
$kind = $_GET['kind'] ?? '';
$id = $_GET['id'] ?? '';

if (
    !is_string($kind)
    || !is_string($id)
    || !in_array($kind, [
        'tournament-logo',
        'tournament-cover',
        'sport-icon',
        'banner',
        'post-cover'
    ], true)
    || preg_match('/\A[1-9][0-9]{0,19}\z/', $id) !== 1
) {
    http_response_code(404);
    exit;
}

try {

    // 3. โหลด Bootstrap กลาง
    require_once dirname(__DIR__) . '/app/bootstrap.php';

    // ไม่ล็อก Session ระหว่างการโหลดรูป
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    // 4. ตรวจสอบ Publication Scope
    $repository = new PublicMediaRepository(
        Database::connection()
    );

    $asset = $repository->find($kind, $id);

    // 5. ตรวจสอบรูปภาพใน Storage เดิม
    $image = $asset === null
        ? null
        : (new PublicMediaService(
            'C:/xampp/sport_v3_storage'
        ))->read($kind, $asset);

    if ($image === null) {
        http_response_code(404);
        exit;
    }

    // 6. ส่งรูปภาพกลับไปยัง Browser
    header('Content-Type: ' . $image['mime_type']);

    header(
        'Content-Length: ' . strlen($image['bytes'])
    );

    header('Content-Disposition: inline');

    if ($method === 'GET') {
        echo $image['bytes'];
    }
} catch (Throwable $error) {

    error_log(
        '[Sport V3 Public Media] '
            . $error->getMessage()
    );

    http_response_code(500);
}
