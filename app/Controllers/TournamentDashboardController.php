<?php

declare(strict_types=1);

/**
 * เตรียมข้อมูลหน้า Dashboard ของโครงการที่ระบุ
 * ใช้ TournamentService ตรวจบัญชีและสมาชิกโครงการ
 * ก่อนส่งข้อมูลให้ View
 */

namespace App\Controllers;

use App\Services\TournamentService;
use DomainException;
use Throwable;

final class TournamentDashboardController
{
    public function __construct(
        private TournamentService $tournaments
    ) {}

    public function handle(string $tournamentId): array
    {
        // เตรียมข้อมูลเริ่มต้นสำหรับ View และไฟล์ทางเข้า
        $data = [
            'title' => 'ข้อมูลโครงการ',
            'tournament' => null,
            'error' => '',
            'requires_login' => false,
        ];

        try {
            // Service ใช้ผู้ใช้จาก Session ตรวจสิทธิ์สมาชิก
            $data['tournament'] =
                $this->tournaments->getForCurrentUser(
                    $tournamentId
                );

            $data['title'] = $data['tournament']['name'];
        } catch (DomainException $exception) {
            $code = $exception->getCode();

            // ให้ไฟล์ทางเข้าส่งกลับหน้า Login
            if ($code === 401) {
                $data['requires_login'] = true;

                return $data;
            }

            // ไม่มีสิทธิ์ หรือไม่พบโครงการที่เข้าถึงได้
            if (in_array($code, [403, 404], true)) {
                http_response_code($code);
                $data['error'] = $exception->getMessage();

                return $data;
            }

            // ข้อผิดพลาดที่ยังไม่ได้กำหนดวิธีรองรับ
            error_log(
                '[Sport V3 Tournament Dashboard] '
                    . $exception->getMessage()
            );

            http_response_code(500);
            $data['error'] = 'โหลดข้อมูลโครงการไม่สำเร็จ';
        } catch (Throwable $exception) {
            // เก็บรายละเอียดภายในไว้ใน log
            error_log(
                '[Sport V3 Tournament Dashboard] '
                    . $exception->getMessage()
            );

            http_response_code(500);
            $data['error'] = 'โหลดข้อมูลโครงการไม่สำเร็จ';
        }

        return $data;
    }
}
