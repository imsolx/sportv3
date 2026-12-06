<?php

declare(strict_types=1);

/**
 * หน้าที่: แสดงโลโก้และภาพปกของทัวร์นาเมนท์
 * การทำงาน:
 * - ตรวจสอบ Session และสิทธิ์สมาชิก
 * - ป้องกันการเข้าถึงไฟล์ข้ามโครงการ
 * - ตรวจสอบ Storage Key และตำแหน่งไฟล์
 * - ส่งรูปภาพจาก Private Storage
 */

use App\Core\Database;
use App\Repositories\MediaRepository;
use App\Services\AuthService;


// ==========================================
// 1. HTTP Security Headers
// ==========================================

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Cross-Origin-Resource-Policy: same-origin');

$method = $_SERVER['REQUEST_METHOD'] ?? '';

if (!in_array($method, ['GET', 'HEAD'], true)) {

    header('Allow: GET, HEAD');

    http_response_code(405);

    exit;
}


// ==========================================
// 2. ฟังก์ชันตอบกลับเมื่อไม่พบรูปภาพ
// ==========================================

$notFound = static function (): void {

    http_response_code(404);

    exit;
};


// ==========================================
// 3. ตรวจสอบ Request
// ==========================================

$tournamentId = $_GET['tournament_id'] ?? '';

$kind = $_GET['kind'] ?? '';

if (
    !is_string($tournamentId)
    || !ctype_digit($tournamentId)
    || ltrim($tournamentId, '0') === ''
    || !is_string($kind)
    || !in_array($kind, ['logo', 'cover'], true)
) {

    $notFound();
}


try {

    // ======================================
    // 4. ตรวจสอบบัญชีจาก Session
    // ======================================

    $auth = require dirname(__DIR__)
        . '/app/bootstrap-auth.php';

    if (!$auth instanceof AuthService) {

        throw new RuntimeException(
            'Invalid authentication service.'
        );
    }

    $user = $auth->currentUser();

    if (
        $user === null
        || $user['scope'] !== 'TOURNAMENT'
    ) {

        $notFound();
    }


    // ======================================
    // 5. ตรวจสอบสิทธิ์เข้าถึงรูปภาพ
    // ======================================

    $repository = new MediaRepository(
        Database::connection()
    );

    $asset = $repository->findTournamentImageForUser(

        $tournamentId,

        (string) $user['user_id'],

        $kind

    );

    if ($asset === null) {

        $notFound();
    }


    // ======================================
    // 6. ตรวจสอบ MIME Type
    // ======================================

    $mimeType = (string) $asset['mime_type'];

    $extension = match ($mimeType) {

        'image/jpeg' => 'jpg',

        'image/png' => 'png',

        'image/webp' => 'webp',

        default => null,
    };

    if ($extension === null) {

        $notFound();
    }


    // ======================================
    // 7. ตรวจสอบ Storage Key
    // ======================================

    $storageKey = (string) $asset['storage_key'];

    $pattern = '/\Atournaments\/'
        . $kind
        . '-[a-f0-9]{32}\.'
        . $extension
        . '\z/';

    if (
        preg_match(
            $pattern,
            $storageKey
        ) !== 1
    ) {

        $notFound();
    }


    // ======================================
    // 8. ตรวจสอบตำแหน่งไฟล์จริง
    // ======================================

    // ต้องตรงกับ Storage Root ใน Bootstrap
    $storageRoot = realpath(
        'C:/xampp/sport_v3_storage'
    );

    if ($storageRoot === false) {

        $notFound();
    }

    $expectedPath = $storageRoot
        . DIRECTORY_SEPARATOR
        . str_replace(
            '/',
            DIRECTORY_SEPARATOR,
            $storageKey
        );

    $filePath = realpath($expectedPath);

    if ($filePath === false) {

        $notFound();
    }

    // รองรับการเปรียบเทียบ Path บน Windows
    $normalizePath = static function (
        string $path
    ): string {

        $path = str_replace('\\', '/', $path);

        return PHP_OS_FAMILY === 'Windows'
            ? strtolower($path)
            : $path;
    };

    // ป้องกันการอ้างอิงไฟล์นอกตำแหน่งที่อนุญาต
    if (
        $normalizePath($filePath)
        !== $normalizePath($expectedPath)
        || !is_file($filePath)
        || !is_readable($filePath)
    ) {

        $notFound();
    }


    // ======================================
    // 9. ตรวจสอบข้อมูลรูปภาพจริง
    // ======================================

    $imageInfo = @getimagesize($filePath);

    if (
        $imageInfo === false
        || ($imageInfo['mime'] ?? '') !== $mimeType
    ) {

        $notFound();
    }

    $stream = @fopen($filePath, 'rb');

    if ($stream === false) {

        $notFound();
    }

    try {

        // ตรวจสอบขนาดจาก File Handle
        $fileInfo = fstat($stream);

        $fileSize = $fileInfo['size'] ?? 0;

        $maxBytes = $kind === 'logo'
            ? 2 * 1024 * 1024
            : 5 * 1024 * 1024;

        if (
            $fileSize <= 0
            || $fileSize > $maxBytes
            || (string) $fileSize
            !== (string) $asset['byte_size']
        ) {

            $notFound();
        }


        // ==================================
        // 10. ปลด Session Lock
        // ==================================

        if (
            session_status() === PHP_SESSION_ACTIVE
        ) {

            session_write_close();
        }


        // ==================================
        // 11. ส่งรูปภาพกลับไปยัง Browser
        // ==================================

        http_response_code(200);

        header('Content-Type: ' . $mimeType);

        header(
            'Content-Length: ' . $fileSize
        );

        header('Content-Disposition: inline');

        // HEAD ส่งเฉพาะ HTTP Headers
        if ($method === 'GET') {

            if (fpassthru($stream) === false) {

                error_log(
                    '[Sport V3 Tournament Media] '
                        . 'Unable to stream image.'
                );
            }
        }
    } finally {

        fclose($stream);
    }
} catch (Throwable $exception) {

    error_log(
        '[Sport V3 Tournament Media] '
            . $exception->getMessage()
    );

    if (!headers_sent()) {

        http_response_code(500);

        header_remove('Content-Length');
        header_remove('Content-Disposition');
    }

    exit;
}
