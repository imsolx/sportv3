<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\TournamentPrPublicationService;
use DomainException;
use RuntimeException;
use Throwable;

/**
 * หน้าที่: ควบคุมคำขอจัดการการเผยแพร่ข่าว
 *
 * - ตรวจ HTTP Method และ Request Size
 * - ตรวจ CSRF Token
 * - ตรวจ Publication Action และ Post Scope
 * - เรียก Publication Service
 * - เตรียม HTTP Response และ Redirect
 */
final class TournamentPrPublicationController
{
    public function __construct(
        private TournamentPrPublicationService $publication
    ) {}


    // ==========================================
    // 1. Handle Publication Request
    // ==========================================

    public function handle(
        string $tournamentId,
        string $postId
    ): array {

        $data = $this->defaultData();

        $method = $_SERVER['REQUEST_METHOD'] ?? '';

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

            $action =
                TournamentPrPublicationService::validateAction(
                    $_POST['action'] ?? null
                );


            // ==================================
            // 5. Request Scope Validation
            // ==================================

            if (
                !$this->validId($tournamentId)

                || !$this->validId($postId)

                || ($_POST['post_id'] ?? null)
                !== $postId
            ) {

                throw new DomainException(
                    'รหัสข่าวสารไม่ถูกต้อง',
                    422
                );
            }


            // Publication ไม่รองรับการแนบไฟล์

            if ($_FILES !== []) {

                throw new DomainException(
                    'คำสั่งนี้ไม่รองรับการแนบไฟล์',
                    422
                );
            }


            // ==================================
            // 6. Execute Publication
            // ==================================

            $result =
                $this->publication->executeForCurrentUser(

                    $tournamentId,

                    $postId,

                    [
                        'action' => $action,

                        'expected_updated_at' =>
                        $_POST['expected_updated_at']
                            ?? null,

                        'publish_at_local' =>
                        $_POST['publish_at_local']
                            ?? null,
                    ]
                );


            // ตรวจ Response Contract ของ Service

            if (
                ($result['post_id'] ?? null) !== $postId

                || ($result['action'] ?? null) !== $action

                || !is_bool($result['changed'] ?? null)

                || !is_string($result['status'] ?? null)

                || !is_string($result['updated_at'] ?? null)

                || !is_string($result['notice'] ?? null)
            ) {

                throw new RuntimeException(
                    'Invalid publication response.'
                );
            }


            // ==================================
            // 7. Successful Response
            // ==================================

            $data['http_status'] = 303;

            $data['action'] = $action;

            $data['post_id'] = $postId;

            $data['changed'] = $result['changed'];

            $data['status'] = $result['status'];

            $data['publish_at'] =
                $result['publish_at'] ?? null;

            $data['pinned'] =
                (int) $result['pinned'];

            $data['updated_at'] =
                $result['updated_at'];

            $data['notice'] =
                $result['notice'];


            // กลับหน้าจัดการข่าวของโครงการเดิม

            $data['redirect'] =
                'tournament-news.php?tournament_id='

                . rawurlencode($tournamentId);

            return $data;


            // ======================================
            // 8. Domain Error Handling
            // ======================================

        } catch (DomainException $exception) {

            $status = $exception->getCode();

            if (!in_array(

                $status,

                [401, 403, 404, 409, 413, 422],

                true

            )) {

                return $this->internalError(
                    $exception
                );
            }

            $data = $this->defaultData();

            $data['http_status'] = $status;

            $data['error'] =
                $exception->getMessage();

            $data['requires_login'] =
                $status === 401;

            $data['reload_required'] =
                $status === 409;

            return $data;


            // ======================================
            // 9. Unexpected Error Handling
            // ======================================

        } catch (Throwable $exception) {

            return $this->internalError(
                $exception
            );
        }
    }


    // ==========================================
    // 10. Default Response
    // ==========================================

    private function defaultData(): array
    {
        return [

            'http_status' => 200,

            'action' => null,

            'post_id' => null,

            'changed' => false,

            'status' => null,

            'publish_at' => null,

            'pinned' => null,

            'updated_at' => null,

            'error' => '',

            'notice' => '',

            'redirect' => null,

            'requires_login' => false,

            'reload_required' => false,

            'allow_methods' => ['POST'],

        ];
    }


    // ==========================================
    // 11. Internal Server Error
    // ==========================================

    private function internalError(
        Throwable $exception
    ): array {

        error_log(

            '[Sport V3 PR Publication] '

                . $exception->getMessage()
        );

        $data = $this->defaultData();

        $data['http_status'] = 500;

        $data['error'] =
            'จัดการการเผยแพร่ข่าวไม่สำเร็จ '
            . 'กรุณาตรวจสอบข้อมูลล่าสุดก่อนลองอีกครั้ง';

        return $data;
    }


    // ==========================================
    // 12. Identifier Validation
    // ==========================================

    private function validId(
        string $id
    ): bool {

        return preg_match(

            '/\A[1-9][0-9]{0,19}\z/',

            $id

        ) === 1

            && (

                strlen($id) < 20

                || strcmp(
                    $id,
                    '18446744073709551615'
                ) <= 0
            );
    }
}
