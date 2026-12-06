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

function post_string(string $key): string
{
    $value = $_POST[$key] ?? '';

    return is_string($value) ? $value : '';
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
