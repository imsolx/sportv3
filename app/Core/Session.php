<?php

// หน้าที่: จัดการ PHP session
// การทำงาน: เริ่ม session ด้วยค่าคุกกี้ที่เหมาะสมและเปลี่ยน session ID เมื่อจำเป็น

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        session_name('sport_v3');

        $started = session_start([
            'use_strict_mode' => true,
            'use_only_cookies' => true,
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'cookie_secure' => (
                isset($_SERVER['HTTPS'])
                && $_SERVER['HTTPS'] !== 'off'
            ),
        ]);

        if (!$started) {
            throw new RuntimeException(
                'Unable to start session.'
            );
        }
    }

    public static function regenerate(): void
    {
        if (!session_regenerate_id(true)) {
            throw new RuntimeException(
                'Unable to regenerate session.'
            );
        }
    }
}
