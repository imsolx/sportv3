<?php

// หน้าที่: ควบคุมหน้าสร้างผู้ดูแลระบบครั้งแรก
// การทำงาน: ตรวจข้อมูลฟอร์มและส่งผลการสร้างบัญชีให้ View

declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\SystemAdminRepository;
use App\Services\SystemAdminSetupService;
use DomainException;
use Throwable;

final class SetupAdminController
{
    public function __construct(
        private SystemAdminRepository $admins,
        private SystemAdminSetupService $service
    ) {}

    public function handle(): array
    {
        $data = [
            'title' => 'สร้าง System Admin',
            'error' => '',
            'success' => false,
            'blocked' => $this->admins->exists(),
            'old' => [
                'display_name' => trim(
                    \post_string('display_name')
                ),
                'email' => strtolower(trim(
                    \post_string('email')
                )),
            ],
        ];

        if ($data['blocked']) {
            http_response_code(403);
            return $data;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return $data;
        }

        if (!\csrf_valid(\post_string('csrf_token'))) {
            http_response_code(403);
            $data['error'] =
                'แบบฟอร์มหมดอายุ กรุณาโหลดหน้าใหม่';

            return $data;
        }

        try {
            $this->service->create(
                $data['old']['display_name'],
                $data['old']['email'],
                \post_string('password'),
                \post_string('password_confirmation')
            );

            $data['success'] = true;
            unset($_SESSION['csrf_token']);
        } catch (DomainException $exception) {
            http_response_code(422);
            $data['error'] = $exception->getMessage();
        } catch (Throwable $exception) {
            error_log(
                '[Sport V3 Setup] '
                    . $exception->getMessage()
            );

            http_response_code(500);
            $data['error'] =
                'สร้างบัญชีไม่สำเร็จ กรุณาตรวจ Apache error.log';
        }

        return $data;
    }
}
