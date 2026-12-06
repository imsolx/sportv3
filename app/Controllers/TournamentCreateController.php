<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\TournamentService;
use DomainException;
use Throwable;

/**
 * หน้าที่: ควบคุมคำขอสร้างทัวร์นาเมนท์
 * การทำงาน:
 * - รองรับ GET และ POST
 * - ตรวจสอบบัญชี สิทธิ์ และ CSRF
 * - ส่งข้อมูลให้ TournamentService
 * - เตรียมผลลัพธ์สำหรับ View และ Redirect
 */

final class TournamentCreateController
{
    private const FORM_FIELDS = [
        'name',
        'short_name',
        'description',
        'organizer_name',
        'location_text',
        'starts_on',
        'ends_on',
    ];

    public function __construct(
        private TournamentService $tournaments
    ) {}

    // ==========================================
    // 1. ควบคุม Request
    // ==========================================

    public function handle(): array
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? '';

        // ข้อมูลเริ่มต้นสำหรับ View
        $data = [
            'title' => 'สร้างทัวร์นาเมนท์',
            'form' => array_fill_keys(
                self::FORM_FIELDS,
                ''
            ),
            'error' => '',
            'http_status' => 200,
            'requires_login' => false,
            'can_create' => false,
            'show_form' => false,
            'success' => false,
            'tournament_id' => null,
        ];

        if (!in_array($method, ['GET', 'POST'], true)) {

            $data['http_status'] = 405;
            $data['error'] = 'Method not allowed';

            return $data;
        }

        try {

            // ==================================
            // 2. ตรวจสอบบัญชีและสิทธิ์
            // ==================================

            if (
                !$this->tournaments
                    ->canCreateForCurrentUser()
            ) {

                $data['http_status'] = 403;

                $data['error'] =
                    'คุณไม่มีสิทธิ์สร้างทัวร์นาเมนท์';

                return $data;
            }

            $data['can_create'] = true;
            $data['show_form'] = true;


            // ==================================
            // 3. GET: เปิดแบบฟอร์ม
            // ==================================

            if ($method === 'GET') {

                return $data;
            }


            // ==================================
            // 4. POST: ตรวจสอบขนาด Request
            // ==================================

            if ($this->postBodyTooLarge()) {

                $data['http_status'] = 413;

                $data['error'] =
                    'ข้อมูลที่ส่งมีขนาดใหญ่เกินกำหนด '
                    . 'กรุณาลดขนาดรูปภาพแล้วลองใหม่';

                return $data;
            }


            // ==================================
            // 5. ตรวจสอบ CSRF Token
            // ==================================

            if (!\csrf_valid(
                \post_string('csrf_token')
            )) {

                $data['http_status'] = 403;

                $data['error'] =
                    'แบบฟอร์มหมดอายุ '
                    . 'กรุณาโหลดหน้าใหม่แล้วลองอีกครั้ง';

                return $data;
            }


            // ==================================
            // 6. เก็บข้อมูลสำหรับแสดงฟอร์มซ้ำ
            // ==================================

            $data['form'] = $this->formValues(
                $_POST
            );


            // ==================================
            // 7. เรียก Service เพื่อสร้างโครงการ
            // ==================================

            $tournamentId =
                $this->tournaments
                ->createForCurrentUser(
                    $_POST,
                    $_FILES
                );


            // ==================================
            // 8. สร้างสำเร็จ
            // ==================================

            $data['success'] = true;

            $data['show_form'] = false;

            $data['http_status'] = 303;

            $data['tournament_id'] = $tournamentId;

            return $data;
        } catch (DomainException $exception) {

            $code = $exception->getCode();

            // Session หมดอายุหรือยังไม่เข้าสู่ระบบ
            if ($code === 401) {

                $data['requires_login'] = true;
                $data['http_status'] = 401;
                $data['show_form'] = false;
                $data['can_create'] = false;

                return $data;
            }

            // ไม่มีสิทธิ์ หรือสิทธิ์ถูกถอน
            if ($code === 403) {

                $data['http_status'] = 403;
                $data['show_form'] = false;
                $data['can_create'] = false;

                $data['error'] =
                    'คุณไม่มีสิทธิ์สร้างทัวร์นาเมนท์';

                return $data;
            }

            // ข้อมูลที่กรอกไม่ถูกต้อง
            if ($code === 422) {

                $data['http_status'] = 422;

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
    }


    // ==========================================
    // 9. เก็บข้อมูลข้อความสำหรับ View
    // ==========================================

    private function formValues(
        array $input
    ): array {

        $values = [];

        foreach (self::FORM_FIELDS as $field) {

            $value = $input[$field] ?? '';

            // ไม่เก็บ Array หรือข้อความที่ผิดรูปแบบ
            $values[$field] = (
                is_string($value)
                && strlen($value) <= 20000
                && preg_match('//u', $value) === 1
            ) ? $value : '';
        }

        return $values;
    }


    // ==========================================
    // 10. ตรวจสอบขนาด POST Request
    // ==========================================

    private function postBodyTooLarge(): bool
    {
        $contentLength =
            (float) ($_SERVER['CONTENT_LENGTH'] ?? 0);

        $configuredLimit = trim(
            (string) ini_get('post_max_size')
        );

        // รองรับค่า PHP INI เช่น 8M, 16M, 1G
        if (
            preg_match(
                '/\A([0-9]+)\s*([KMG]?)\z/i',
                $configuredLimit,
                $matches
            ) !== 1
        ) {
            return false;
        }

        $multiplier = match (strtoupper($matches[2])) {
            'K' => 1024,
            'M' => 1024 * 1024,
            'G' => 1024 * 1024 * 1024,
            default => 1,
        };

        $limit = (float) $matches[1]
            * $multiplier;

        // post_max_size = 0 หมายถึงไม่จำกัด
        return $limit > 0
            && $contentLength > $limit;
    }


    // ==========================================
    // 11. จัดการข้อผิดพลาดภายในระบบ
    // ==========================================

    private function internalError(
        array $data,
        Throwable $exception
    ): array {

        error_log(
            '[Sport V3 Tournament Create] '
                . $exception->getMessage()
        );

        $data['http_status'] = 500;
        $data['show_form'] = false;

        $data['error'] =
            'ไม่สามารถยืนยันผลการสร้างทัวร์นาเมนท์ได้ '
            . 'กรุณาตรวจสอบรายการโครงการก่อนลองใหม่';

        return $data;
    }
}
