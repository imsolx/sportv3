<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\TournamentBrandingService;
use DomainException;
use Throwable;

/**
 * หน้าที่: ควบคุมคำขอจัดการภาพลักษณ์ทัวร์นาเมนท์
 *
 * การทำงาน:
 * - รองรับ GET และ POST
 * - ตรวจสอบสิทธิ์และ CSRF Token
 * - ตรวจสอบขนาด HTTP Request
 * - ส่งข้อมูลและไฟล์ไปยัง Branding Service
 * - จัดการ Validation และ Revision Conflict
 * - Redirect หลังบันทึกสำเร็จ
 */

final class TournamentBrandingController
{
    public function __construct(
        private TournamentBrandingService $branding
    ) {}


    // ==========================================
    // 1. ควบคุม HTTP Request
    // ==========================================

    public function handle(
        string $tournamentId
    ): array {

        $data = [
            'title' => 'แก้ไขภาพลักษณ์ทัวร์นาเมนท์',
            'tournament' => null,
            'form' => [],
            'error' => '',
            'can_edit' => false,
            'conflict' => false,
            'files_must_be_reselected' => false,
            'requires_login' => false,
            'http_status' => 200,
            'redirect' => null,
        ];

        $method =
            $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if (
            !in_array($method, ['GET', 'POST'], true)
        ) {

            $data['http_status'] = 405;

            $data['error'] =
                'ไม่รองรับวิธีการส่งคำขอนี้';

            return $data;
        }

        try {


            // ==================================
            // 2. อ่านข้อมูลและตรวจสอบสิทธิ์
            // ==================================

            $tournament = $this->branding
                ->getForCurrentUser($tournamentId);

            $id = (string) $tournament['tournament_id'];

            $data['tournament'] = $tournament;

            $data['can_edit'] =
                $tournament['status'] === 'DRAFT';

            $data['form'] = [

                'branding_revision' =>
                (string) (
                    $tournament['branding_revision'] ?? ''
                ),

                'remove_logo' => '',

                'remove_cover' => '',

            ];


            // ==================================
            // 3. จัดการ GET Request
            // ==================================

            if ($method === 'GET') {

                return $data;
            }


            // ==================================
            // 4. ตรวจสอบขนาด HTTP Request
            // ==================================

            if ($this->isPostTooLarge()) {

                $data['http_status'] = 413;

                $data['error'] =
                    'ขนาดข้อมูลที่ส่งมาเกินกำหนด '
                    . 'กรุณาเลือกไฟล์ที่มีขนาดเล็กลง';

                $data['files_must_be_reselected'] = true;

                return $data;
            }


            // ==================================
            // 5. ตรวจสอบ CSRF Token
            // ==================================

            if (
                !\csrf_valid(
                    \post_string('csrf_token')
                )
            ) {

                $data['http_status'] = 403;

                $data['error'] =
                    'แบบฟอร์มหมดอายุ '
                    . 'กรุณาโหลดหน้าใหม่แล้วลองอีกครั้ง';

                $data['can_edit'] = false;

                return $data;
            }


            // ==================================
            // 6. เก็บข้อมูลจากฟอร์ม
            // ==================================

            $data['form'] =
                $this->extractForm($_POST);


            // ==================================
            // 7. ส่งข้อมูลและไฟล์ไปยัง Service
            // ==================================

            $changed = $this->branding
                ->updateBrandingForCurrentUser(

                    $id,

                    $_POST,

                    $_FILES

                );


            // ==================================
            // 8. Flash Message และ Redirect
            // ==================================

            $_SESSION['tournament_management_notice'] = [

                'tournament_id' => $id,

                'message' => $changed

                    ? 'บันทึกภาพลักษณ์ทัวร์นาเมนท์สำเร็จ'

                    : 'ไม่มีข้อมูลภาพลักษณ์ที่เปลี่ยนแปลง',

            ];

            $data['http_status'] = 303;

            $data['redirect'] =
                'tournament-management.php'
                . '?tournament_id='
                . rawurlencode($id);

            return $data;
        } catch (DomainException $exception) {


            // ==================================
            // 9. จัดการข้อผิดพลาดจาก Service
            // ==================================

            $code = $exception->getCode();

            if (
                in_array(
                    $code,
                    [401, 403, 404, 409, 413, 422],
                    true
                )
            ) {

                $data['http_status'] = $code;

                $data['error'] =
                    $exception->getMessage();

                if ($code === 401) {

                    $data['requires_login'] = true;
                }

                // ไม่เปิดเผยข้อมูลเมื่อไม่มีสิทธิ์
                if (
                    in_array(
                        $code,
                        [401, 403, 404],
                        true
                    )
                ) {

                    $data['tournament'] = null;

                    $data['form'] = [];

                    $data['can_edit'] = false;
                }

                // ระงับการส่งฟอร์มเก่าซ้ำ
                if ($code === 409) {

                    $data['conflict'] = true;

                    $data['can_edit'] = false;
                }

                // เบราว์เซอร์ไม่คืนค่า File Input
                if (
                    $method === 'POST'
                    && in_array(
                        $code,
                        [409, 413, 422],
                        true
                    )
                ) {

                    $data['files_must_be_reselected'] = true;
                }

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
    // 10. เก็บค่าฟอร์มสำหรับแสดงผลอีกครั้ง
    // ==========================================

    private function extractForm(
        array $input
    ): array {

        $revision =
            $input['branding_revision'] ?? '';

        if (
            !is_string($revision)

            || strlen($revision) > 20

            || preg_match('//u', $revision) !== 1
        ) {

            $revision = '';
        }

        return [

            'branding_revision' => $revision,

            'remove_logo' => ($input['remove_logo'] ?? null) === '1'
                ? '1'
                : '',

            'remove_cover' => ($input['remove_cover'] ?? null) === '1'
                ? '1'
                : '',

        ];

        // ไม่เก็บค่าการยืนยันรูปภาพเดิม
        // เพราะผู้ใช้ต้องเลือกและยืนยันไฟล์ใหม่
    }


    // ==========================================
    // 11. ตรวจสอบ POST Request Size
    // ==========================================

    private function isPostTooLarge(): bool
    {

        $contentLength = (string) (
            $_SERVER['CONTENT_LENGTH'] ?? ''
        );

        if (!ctype_digit($contentLength)) {

            return false;
        }

        $postMaxSize = trim(
            (string) ini_get('post_max_size')
        );

        // รองรับค่าจาก php.ini เช่น 8M, 16M, 1G
        if (
            preg_match(
                '/\A([0-9]+)([KMG]?)\z/i',
                $postMaxSize,
                $matches
            ) !== 1
        ) {

            return false;
        }

        $multiplier = match (strtoupper($matches[2])) {

            'K' => 1024,

            'M' => 1024 ** 2,

            'G' => 1024 ** 3,

            default => 1,
        };

        $maxBytes =
            (float) $matches[1] * $multiplier;

        // ค่า 0 หมายถึงไม่จำกัด POST Size
        if ($maxBytes <= 0) {

            return false;
        }

        return (float) $contentLength > $maxBytes;
    }


    // ==========================================
    // 12. Internal Error Handling
    // ==========================================

    private function internalError(
        array $data,
        Throwable $exception
    ): array {

        error_log(

            '[Sport V3 Tournament Branding] '

                . $exception->getMessage()

        );

        $data['http_status'] = 500;

        $data['error'] =
            'ไม่สามารถจัดการภาพลักษณ์ได้ '
            . 'กรุณาลองใหม่ภายหลัง';

        $data['tournament'] = null;

        $data['form'] = [];

        $data['can_edit'] = false;

        $data['redirect'] = null;

        return $data;
    }
}
