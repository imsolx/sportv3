<?php

// หน้าที่: รวมฟังก์ชันช่วยที่ใช้หลายหน้า
// การทำงาน: แปลงข้อความปลอดภัย อ่านค่า POST และจัดการ CSRF token

declare(strict_types=1);

function e(string $value): string
{
    return htmlspecialchars(
        $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}


// Restore Thai text affected by UTF-8 being decoded as ISO-8859-11.
// This is for display only: keep stored values and form concurrency tokens raw.
function readable_text(string $value): string
{
    if (!function_exists('iconv')) {
        return $value;
    }

    // A mixed label may contain both valid Thai and damaged Thai words.
    return preg_replace_callback('/[^\s]+/u', static function (array $match): string {
        $word = $match[0];

        // Leave characters outside the legacy Thai encoding (emoji, etc.) intact.
        if (preg_match('/[^\x{0000}-\x{00A0}\x{0E01}-\x{0E3A}\x{0E3F}-\x{0E5B}]/u', $word) === 1) {
            return $word;
        }
        $decoded = @iconv('UTF-8', 'ISO-8859-11', $word);

        return $decoded !== false
            && preg_match('//u', $decoded) === 1
            && preg_match('/[\x{0E00}-\x{0E7F}]/u', $decoded) === 1
            ? $decoded
            : $word;
    }, $value) ?? $value;
}

function post_string(string $key): string
{
    $value = $_POST[$key] ?? '';

    return is_string($value) ? $value : '';
}

function valid_unsigned_bigint_id(mixed $id): bool
{
    return is_string($id)
        && preg_match('/\A[1-9][0-9]{0,19}\z/', $id) === 1
        && (strlen($id) < 20 || strcmp($id, '18446744073709551615') <= 0);
}

function post_body_too_large(): bool
{
    $contentLength = (string) ($_SERVER['CONTENT_LENGTH'] ?? '');
    $limit = trim((string) ini_get('post_max_size'));
    if (!ctype_digit($contentLength) || preg_match('/\A([0-9]+)([KMG]?)\z/i', $limit, $matches) !== 1) {
        return false;
    }

    $multiplier = match (strtoupper($matches[2])) {
        'K' => 1024,
        'M' => 1024 ** 2,
        'G' => 1024 ** 3,
        default => 1,
    };
    $maxBytes = (float) $matches[1] * $multiplier;

    return $maxBytes > 0 && (float) $contentLength > $maxBytes;
}

function csrf_token(): string
{
    if (
        !isset($_SESSION['csrf_token'])
        || !is_string($_SESSION['csrf_token'])
    ) {
        $_SESSION['csrf_token'] = bin2hex(
            random_bytes(32)
        );
    }

    return $_SESSION['csrf_token'];
}

function csrf_valid(string $token): bool
{
    $storedToken = $_SESSION['csrf_token'] ?? null;

    return is_string($storedToken)
        && $storedToken !== ''
        && hash_equals($storedToken, $token);
}
