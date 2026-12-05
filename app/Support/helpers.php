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
