<?php

// หน้าที่: ควบคุมหน้ารายการโครงการกีฬา
// การทำงาน: ขอรายการที่ผู้ใช้เข้าถึงได้และเตรียมข้อมูลให้ View

// ==================================================
// ส่วนที่ 1: ตั้งค่าพื้นฐานและนำคลาสมาใช้
// ==================================================

declare(strict_types=1);

namespace App\Controllers;

use App\Services\TournamentService;
use DomainException;
use Throwable;


// ==================================================
// ส่วนที่ 2: ประกาศ Controller และรับ Service
// ==================================================

final class TournamentController
{
    /**
     * Controller เรียก Service เพื่ออ่านรายการโครงการ
     * ไม่เขียนคำสั่ง SQL เอง
     */
    public function __construct(
        private TournamentService $tournaments
    ) {}


    // ==================================================
    // ส่วนที่ 3: เตรียมข้อมูลสำหรับหน้าเลือกโครงการ
    // ==================================================

    public function handle(): array
    {
        // 3.1 กำหนดโครงสร้างข้อมูลให้ View
        // แม้เกิดข้อผิดพลาด View ก็ยังได้รับตัวแปรครบ
        $data = [
            'title' => 'เลือกโครงการ',
            'tournaments' => [],
            'error' => '',
            'requires_login' => false,
        ];

        try {
            // 3.2 Service อ่านผู้ใช้จาก Session
            // แล้วดึงเฉพาะโครงการที่ได้รับมอบหมาย
            $data['tournaments'] =
                $this->tournaments->listForCurrentUser();
        } catch (DomainException $exception) {
            // 3.3 จัดการข้อผิดพลาดจากกฎของระบบ
            $code = $exception->getCode();

            if ($code === 401) {
                // ให้ไฟล์ทางเข้าส่งผู้ใช้กลับหน้า Login
                $data['requires_login'] = true;

                return $data;
            }

            if ($code === 403) {
                // บัญชีเข้าสู่ระบบแล้ว แต่เข้าพื้นที่นี้ไม่ได้
                http_response_code(403);

                $data['error'] = $exception->getMessage();

                return $data;
            }

            // ข้อผิดพลาดจากกฎที่ยังไม่ได้กำหนดวิธีรองรับ
            // เก็บรายละเอียดใน log แทนการแสดงบนหน้าเว็บ
            error_log(
                '[Sport V3 Tournaments] '
                    . $exception->getMessage()
            );

            http_response_code(500);

            $data['error'] =
                'โหลดรายการโครงการไม่สำเร็จ '
                . 'กรุณาลองใหม่ภายหลัง';
        } catch (Throwable $exception) {
            // 3.4 จัดการข้อผิดพลาดภายใน
            // เช่น ติดต่อฐานข้อมูลไม่สำเร็จ
            error_log(
                '[Sport V3 Tournaments] '
                    . $exception->getMessage()
            );

            http_response_code(500);

            $data['error'] =
                'โหลดรายการโครงการไม่สำเร็จ '
                . 'กรุณาลองใหม่ภายหลัง';
        }

        // 3.5 ส่งข้อมูลกลับให้ไฟล์ทางเข้านำไปแสดง
        return $data;
    }
}
