<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\TournamentBrandingService;
use DomainException;
use Throwable;

/**
 * หน้าที่: ควบคุมหน้าจัดการทัวร์นาเมนท์
 * การทำงาน:
 * - รองรับ GET และ POST
 * - ตรวจสอบ CSRF Token
 * - จัดการ Validation Error
 * - จัดการ Revision Conflict
 * - เตรียมข้อมูลให้ View
 * - Redirect หลังบันทึกสำเร็จ
 */

final class TournamentManagementController
{
    private const FIELDS = [
        'name',
        'short_name',
        'description',
        'organizer_name',
        'location_text',
        'starts_on',
        'ends_on',
        'general_revision',
        'branding_revision',
    ];

    public function __construct(
        private TournamentBrandingService $management
    ) {}


    // ==========================================
    // 1. ควบคุม HTTP Request
    // ==========================================

    public function handle(
        string $tournamentId
    ): array {

        $data = [
            'title' => 'จัดการทัวร์นาเมนท์',
            'tournament' => null,
            'form' => [],
            'error' => '',
            'notice' => '',
            'can_edit' => false,
            'files_must_be_reselected' => false,
            'conflict' => false,
            'requires_login' => false,
            'http_status' => 200,
            'redirect' => null,
        ];

        $method =
            $_SERVER['REQUEST_METHOD'] ?? 'GET';

        // รองรับเฉพาะ GET และ POST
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

            $tournament = $this->management
                ->getForCurrentUser($tournamentId);

            $id = (string) $tournament['tournament_id'];

            $data['tournament'] = $tournament;

            $data['form'] =
                $this->extractForm($tournament);

            $data['can_edit'] =
                $tournament['status'] === 'DRAFT';


            // ==================================
            // 3. จัดการ GET Request
            // ==================================

            if ($method === 'GET') {

                $data['notice'] =
                    $this->consumeNotice($id);

                return $data;
            }


            if (\post_body_too_large()) {
                $data['http_status'] = 413;
                $data['error'] = 'ไฟล์ที่ส่งรวมกันเกินขนาดที่กำหนด กรุณาเลือกไฟล์ที่เล็กลง';
                $data['files_must_be_reselected'] = true;
                return $data;
            }

            // ==================================
            // 4. ตรวจสอบ CSRF Token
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
            // 5. เก็บข้อมูลที่ผู้ใช้กรอก
            // ==================================

            if (\post_string('action') === 'delete_tournament') {
                $data['form'] = [];
                $data['can_edit'] = false;
                $this->management->deleteForCurrentUser($id, $_POST);

                $_SESSION['tournament_list_notice'] = 'ลบทัวร์นาเมนท์เรียบร้อยแล้ว';
                $data['http_status'] = 303;
                $data['redirect'] = 'tournaments.php';

                return $data;
            }

            $data['form'] =
                $this->extractForm($_POST);


            // ==================================
            // 6. ส่งข้อมูลไปยัง Service
            // ==================================

            $changed = $this->management
                ->updateTournamentForCurrentUser(
                    $id,
                    $_POST,
                    $_FILES
                );


            // ==================================
            // 7. Flash Message และ Redirect
            // ==================================

            $_SESSION['tournament_management_notice'] = [

                'tournament_id' => $id,

                'message' => $changed

                    ? 'บันทึกข้อมูลทัวร์นาเมนท์สำเร็จ'

                    : 'ไม่มีข้อมูลที่เปลี่ยนแปลง',

            ];

            $data['http_status'] = 303;

            $data['redirect'] =
                'tournament-management.php'
                . '?tournament_id='
                . rawurlencode($id);

            return $data;
        } catch (DomainException $exception) {


            // ==================================
            // 8. จัดการข้อผิดพลาดจาก Service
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

                // ป้องกันการส่งฟอร์มเวอร์ชันเก่าซ้ำ
                if ($code === 409) {

                    $data['conflict'] = true;

                    $data['can_edit'] = false;
                }

                if ($method === 'POST' && in_array($code, [409, 413, 422], true)) {
                    foreach (['logo', 'cover'] as $kind) {
                        if (($_FILES[$kind]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                            $data['files_must_be_reselected'] = true;
                            break;
                        }
                    }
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
    // 9. เตรียมข้อมูลสำหรับแสดงในฟอร์ม
    // ==========================================

    private function extractForm(
        array $source
    ): array {

        $form = [];

        foreach (self::FIELDS as $field) {

            $value = $source[$field] ?? '';

            // Revision จาก PDO อาจเป็น Integer
            if (
                in_array($field, ['general_revision', 'branding_revision'], true)
                && is_int($value)
            ) {

                $value = (string) $value;
            }

            // ป้องกัน Array และข้อความ UTF-8 ผิดรูปแบบ
            $form[$field] =

                is_string($value)

                && preg_match('//u', $value) === 1

                ? $value

                : '';
        }

        return $form;
    }


    // ==========================================
    // 10. อ่าน Flash Message เพียงครั้งเดียว
    // ==========================================

    private function consumeNotice(
        string $tournamentId
    ): string {

        $notice =
            $_SESSION['tournament_management_notice']
            ?? null;

        if (
            !is_array($notice)
            || ($notice['tournament_id'] ?? '')
            !== $tournamentId
        ) {

            return '';
        }

        unset(
            $_SESSION['tournament_management_notice']
        );

        return is_string($notice['message'] ?? null)
            ? $notice['message']
            : '';
    }


    // ==========================================
    // 11. จัดการข้อผิดพลาดภายในระบบ
    // ==========================================

    private function internalError(
        array $data,
        Throwable $exception
    ): array {

        error_log(
            '[Sport V3 Tournament Management] '
                . $exception->getMessage()
        );

        $data['http_status'] = 500;

        $data['error'] =
            'ไม่สามารถดำเนินการได้ '
            . 'กรุณาลองใหม่ภายหลัง';

        $data['tournament'] = null;

        $data['form'] = [];

        $data['can_edit'] = false;

        $data['redirect'] = null;

        return $data;
    }
}
