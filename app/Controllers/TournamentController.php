<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\TournamentService;
use DomainException;
use Throwable;

/**
 * หน้าที่: ควบคุมหน้ารายการทัวร์นาเมนท์
 * การทำงาน:
 * - อ่านโครงการที่ผู้ใช้มีสิทธิ์เข้าถึง
 * - ตรวจสอบสิทธิ์สร้างทัวร์นาเมนท์
 * - เตรียมข้อมูลสำหรับ Workspace View
 */

final class TournamentController
{
    public function __construct(
        private TournamentService $tournaments
    ) {}

    // ==========================================
    // 1. เตรียมข้อมูลหน้า Workspace
    // ==========================================

    public function handle(): array
    {
        $data = [
            'title' => 'เลือกโครงการ',
            'tournaments' => [],
            'can_create_tournament' => false,
            'error' => '',
            'notice' => '',
            'requires_login' => false,
        ];

        try {

            // ==================================
            // 2. อ่านรายการโครงการตามสิทธิ์
            // ==================================

            $data['tournaments'] =
                $this->tournaments
                ->listForCurrentUser();


            // ==================================
            // 3. ตรวจสอบสิทธิ์สร้างโครงการ
            // ==================================

            $data['can_create_tournament'] =
                $this->tournaments
                ->canCreateForCurrentUser();

            $data['notice'] = (string) ($_SESSION['tournament_list_notice'] ?? '');
            unset($_SESSION['tournament_list_notice']);
        } catch (DomainException $exception) {

            // ป้องกันการแสดงข้อมูลและปุ่ม
            // เมื่อการตรวจสอบสิทธิ์ไม่สำเร็จ
            $data['tournaments'] = [];

            $data['can_create_tournament'] = false;

            $code = $exception->getCode();

            if ($code === 401) {

                $data['requires_login'] = true;

                return $data;
            }

            if ($code === 403) {

                http_response_code(403);

                $data['error'] =
                    $exception->getMessage();

                return $data;
            }

            return $this->internalError(
                $data,
                $exception
            );
        } catch (Throwable $exception) {

            return $this->internalError(
                $data,
                $exception
            );
        }

        return $data;
    }


    // ==========================================
    // 4. จัดการข้อผิดพลาดภายในระบบ
    // ==========================================

    private function internalError(
        array $data,
        Throwable $exception
    ): array {

        error_log(
            '[Sport V3 Tournaments] '
                . $exception->getMessage()
        );

        http_response_code(500);

        $data['tournaments'] = [];

        $data['can_create_tournament'] = false;

        $data['error'] =
            'โหลดรายการโครงการไม่สำเร็จ '
            . 'กรุณาลองใหม่ภายหลัง';

        return $data;
    }
}
