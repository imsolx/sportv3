<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\TournamentPrWriteService;
use DomainException;
use Throwable;

/**
 * หน้าที่: ควบคุมคำขอบันทึกข่าวประชาสัมพันธ์
 *
 * การทำงาน:
 * - ตรวจ HTTP Method
 * - ตรวจขนาด Request
 * - ตรวจ CSRF Token
 * - ตรวจ Action
 * - เรียก Write Service
 * - เตรียม HTTP Response และ Redirect
 *
 * Phase 03.6.3: Draft Management
 */
final class TournamentPrWriteController
{
    public function __construct(
        private TournamentPrWriteService $writer
    ) {}


    // ==========================================
    // 1. Handle Write Request
    // ==========================================

    public function handle(
        string $tournamentId
    ): array {

        $data = $this->defaultData();


        // --------------------------------------
        // 1.1 HTTP Method Guard
        // --------------------------------------

        $method =
            $_SERVER['REQUEST_METHOD'] ?? '';

        if ($method !== 'POST') {

            $data['http_status'] = 405;

            $data['error'] =
                'ไม่รองรับวิธีการส่งคำขอนี้';

            return $data;
        }


        try {

            // ==================================
            // 2. Request Size Validation
            // ==================================

            if (\post_body_too_large()) {

                throw new DomainException(
                    'ข้อมูลมีขนาดเกินกำหนด',
                    413
                );
            }


            // ==================================
            // 3. CSRF Protection
            // ==================================

            $csrf = $_POST['csrf_token'] ?? null;

            if (
                !is_string($csrf)

                || !\csrf_valid($csrf)
            ) {

                throw new DomainException(
                    'คำขอไม่ถูกต้อง '
                        . 'กรุณาเปิดหน้าใหม่แล้วลองอีกครั้ง',
                    403
                );
            }


            // ==================================
            // 4. Action Validation
            // ==================================

            $action = $_POST['action'] ?? null;

            if (
                !is_string($action)

                || !in_array(
                    $action,
                    [
                        'create_draft',
                        'update_draft',
                    ],
                    true
                )
            ) {

                throw new DomainException(
                    'คำสั่งจัดการข่าวไม่ถูกต้อง',
                    422
                );
            }


            // ยังไม่รองรับการอัปโหลดภาพใน Phase นี้

            if ($_FILES !== []) {

                throw new DomainException(
                    'ยังไม่รองรับการอัปโหลดภาพ',
                    422
                );
            }


            // ==================================
            // 5. Execute Write Action
            // ==================================

            $result = match ($action) {

                'create_draft' =>
                $this->createDraft(
                    $tournamentId,
                    $_POST
                ),

                'update_draft' =>
                $this->updateDraft(
                    $tournamentId,
                    $_POST
                ),
            };


            // ==================================
            // 6. Post / Redirect / Get
            // ==================================

            $data['http_status'] = 303;

            $data['action'] = $action;

            $data['post_id'] = $result['post_id'];

            $data['changed'] = $result['changed'];

            $data['notice'] = $result['notice'];

            $data['redirect'] =
                'tournament-news.php?tournament_id='

                . rawurlencode($tournamentId);

            return $data;


            // ======================================
            // 7. Domain Error Handling
            // ======================================

        } catch (DomainException $exception) {

            $code = $exception->getCode();

            if (!in_array(

                $code,

                [401, 403, 404, 409, 413, 422],

                true

            )) {

                return $this->internalError(
                    $exception
                );
            }

            $data = $this->defaultData();

            $data['http_status'] = $code;

            $data['error'] =
                $exception->getMessage();

            $data['requires_login'] =
                $code === 401;

            $data['reload_required'] =
                $code === 409;

            return $data;


            // ======================================
            // 8. Unexpected Error Handling
            // ======================================

        } catch (Throwable $exception) {

            return $this->internalError(
                $exception
            );
        }
    }


    // ==========================================
    // 9. Create Draft
    // ==========================================

    private function createDraft(
        string $tournamentId,
        array $input
    ): array {

        $postId =
            $this->writer->createDraftForCurrentUser(

                $tournamentId,

                $input
            );

        return [

            'post_id' => $postId,

            'changed' => true,

            'notice' =>
            'สร้างข่าวฉบับร่างเรียบร้อยแล้ว',

        ];
    }


    // ==========================================
    // 10. Update Draft
    // ==========================================

    private function updateDraft(
        string $tournamentId,
        array $input
    ): array {

        $postId = $input['post_id'] ?? null;

        if (!is_string($postId)) {

            throw new DomainException(
                'รหัสข่าวสารไม่ถูกต้อง',
                422
            );
        }


        $changed =
            $this->writer->updateDraftForCurrentUser(

                $tournamentId,

                $postId,

                $input
            );


        return [

            'post_id' => $postId,

            'changed' => $changed,

            'notice' => $changed

                ? 'บันทึกการแก้ไขข่าวเรียบร้อยแล้ว'

                : 'ไม่มีข้อมูลที่เปลี่ยนแปลง',

        ];
    }


    // ==========================================
    // 11. Default Response
    // ==========================================

    private function defaultData(): array
    {
        return [

            'http_status' => 200,

            'action' => null,

            'post_id' => null,

            'changed' => false,

            'error' => '',

            'notice' => '',

            'redirect' => null,

            'requires_login' => false,

            'reload_required' => false,

            'allow_methods' => ['POST'],

        ];
    }


    // ==========================================
    // 12. Internal Server Error
    // ==========================================

    private function internalError(
        Throwable $exception
    ): array {

        error_log(

            '[Sport V3 Tournament PR Write] '

                . $exception->getMessage()
        );


        $data = $this->defaultData();

        $data['http_status'] = 500;

        $data['error'] =
            'บันทึกข่าวสารไม่สำเร็จ '
            . 'กรุณาตรวจสอบข้อมูลล่าสุดก่อนลองอีกครั้ง';

        return $data;
    }
}
