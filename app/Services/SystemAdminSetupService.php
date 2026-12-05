<?php

// หน้าที่: สร้างบัญชีผู้ดูแลระบบเริ่มต้น
// การทำงาน: ตรวจข้อมูลและส่งต่อให้ repository บันทึกบัญชี

declare(strict_types=1);

namespace App\Services;

use App\Repositories\SystemAdminRepository;
use DomainException;

final class SystemAdminSetupService
{
    public function __construct(
        private SystemAdminRepository $admins
    ) {}

    public function create(
        string $name,
        string $email,
        string $password,
        string $confirmation
    ): void {
        $nameLength = preg_match_all('/./us', $name);

        if (
            $nameLength === false
            || $nameLength < 1
            || $nameLength > 160
        ) {
            throw new DomainException(
                'กรุณากรอกชื่อแสดงผล 1–160 ตัวอักษร'
            );
        }

        if (
            !filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($email) > 254
        ) {
            throw new DomainException(
                'กรุณากรอกอีเมลให้ถูกต้อง'
            );
        }

        if (
            strlen($password) < 12
            || strlen($password) > 72
            || str_contains($password, "\0")
        ) {
            throw new DomainException(
                'รหัสผ่านต้องยาว 12–72 ไบต์ '
                    . 'แนะนำใช้อักษรอังกฤษร่วมกับตัวเลข'
            );
        }

        if ($password !== $confirmation) {
            throw new DomainException(
                'รหัสผ่านทั้งสองช่องไม่ตรงกัน'
            );
        }

        $this->admins->create(
            $name,
            $email,
            password_hash($password, PASSWORD_DEFAULT)
        );
    }
}
