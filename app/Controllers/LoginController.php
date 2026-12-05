<?php

// หน้าที่: ควบคุมคำขอของหน้าเข้าสู่ระบบ
// การทำงาน: รับข้อมูลฟอร์ม เรียกบริการล็อกอิน และเตรียมผลให้ View

declare(strict_types=1);

namespace App\Controllers;

use App\Services\LoginRateLimitService;
use DomainException;
use Throwable;

final class LoginController
{
    public function __construct(
        private LoginRateLimitService $loginService
    ) {}

    public function handle(): array
    {
        $data = [
            'title' => 'เข้าสู่ระบบ',
            'email' => strtolower(trim(
                \post_string('email')
            )),
            'error' => '',
            'success' => false,
        ];

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return $data;
        }

        // ตรวจแบบฟอร์มก่อนนับการลอง Login
        if (!\csrf_valid(\post_string('csrf_token'))) {
            http_response_code(403);

            $data['error'] =
                'แบบฟอร์มหมดอายุ กรุณาโหลดหน้าใหม่';

            return $data;
        }

        try {
            $this->loginService->login(
                $data['email'],
                \post_string('password'),
                (string) ($_SERVER['REMOTE_ADDR'] ?? '')
            );

            $data['success'] = true;
        } catch (DomainException $exception) {
            http_response_code(401);

            $data['error'] = $exception->getMessage();
        } catch (Throwable $exception) {
            error_log(
                '[Sport V3 Login] '
                    . $exception->getMessage()
            );

            http_response_code(500);

            $data['error'] =
                'เข้าสู่ระบบไม่สำเร็จ กรุณาลองใหม่ภายหลัง';
        }

        return $data;
    }
}
