<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\TournamentStatusPolicy;
use App\Services\TournamentStatusService;
use DomainException;
use RuntimeException;
use Throwable;

/**
 * หน้าที่: ควบคุม GET/POST สำหรับจัดการสถานะทัวร์นาเมนท์
 * ตรวจ CSRF, เตรียมข้อมูล View และส่งผล HTTP ให้ Endpoint
 * Service และ Repository ยังคงเป็นผู้บังคับใช้สิทธิ์และกฎการบันทึก
 */
final class TournamentStatusController
{
    public function __construct(
        private TournamentStatusService $statuses,
        private TournamentStatusPolicy $policy
    ) {}

    // 1. Request handling (ไม่ส่ง header หรือ render View โดยตรง)
    public function handle(string $tournamentId): array
    {
        $data = [
            'title' => 'จัดการสถานะทัวร์นาเมนท์',
            'tournament' => null,
            'form' => [],

            'allowed_targets' => [],
            'blocked_targets' => [],

            // Competition Lifecycle Readiness
            'readiness' => [],
            'blocked_reasons' => [],
            'is_role_preview' => false,

            'error' => '',

            'can_edit' => false,
            'conflict' => false,
            'requires_login' => false,
            'http_status' => 200,
            'redirect' => null,
        ];

        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if (!in_array($method, ['GET', 'POST'], true)) {
            $data['http_status'] = 405;
            $data['error'] = 'ไม่รองรับวิธีการส่งคำขอนี้';
            return $data;
        }

        try {
            // 2. อ่านข้อมูลที่ผู้ใช้มีสิทธิ์เข้าถึงก่อนประมวลผล POST
            $tournament = $this->statuses->getForCurrentUser($tournamentId);
            $data['tournament'] = $tournament;

            $revision = $tournament['status_revision'] ?? null;
            if (!is_string($revision) || !$this->validRevision($revision)) {
                throw new RuntimeException('Missing or invalid status revision.');
            }


            // ==========================================
            // 3. Request Protection
            // ==========================================

            $data['is_role_preview'] =
                $this->statuses->isReadOnlyPreview();

            // ตรวจ POST ก่อนเรียก Readiness Repository

            if ($method === 'POST') {

                $csrf = $_POST['csrf_token'] ?? null;

                if (
                    !is_string($csrf)
                    || !\csrf_valid($csrf)
                ) {

                    throw new DomainException(
                        'คำขอไม่ถูกต้อง กรุณาโหลดหน้าใหม่',
                        403
                    );
                }

                if ($data['is_role_preview']) {

                    throw new DomainException(
                        'โหมดทดสอบบทบาทอนุญาตให้อ่านข้อมูลเท่านั้น',
                        403
                    );
                }
            }


            // ==========================================
            // 4. Resolve Lifecycle Actions
            // ==========================================

            $targets = $this->policy->allowedTargets(
                (string) $tournament['status']
            );

            foreach ($targets as $target) {

                // 4.1 สถานะที่รองรับ Readiness จริงแล้ว

                if (
                    in_array(
                        $target,
                        ['PUBLISHED', 'ONGOING'],
                        true
                    )
                ) {

                    $readiness =
                        $this->statuses->inspectReadinessForCurrentUser(

                            $tournamentId,

                            $revision,

                            $target
                        );

                    $data['readiness'][$target] = $readiness;

                    if ($readiness['can_transition'] === true) {

                        $data['allowed_targets'][] = $target;
                    } else {

                        $data['blocked_targets'][] = $target;

                        if ($data['is_role_preview']) {

                            $data['blocked_reasons'][$target] =
                                'โหมดทดสอบบทบาทอนุญาตให้อ่านข้อมูลเท่านั้น';
                        } else {

                            $data['blocked_reasons'][$target] =
                                'ข้อมูลการแข่งขันยังไม่พร้อมดำเนินการ';
                        }
                    }

                    continue;
                }


                // 4.2 รักษาพฤติกรรม CANCELLED / ARCHIVED เดิม

                if (
                    in_array(
                        $target,
                        ['CANCELLED', 'ARCHIVED'],
                        true
                    )
                ) {

                    if ($data['is_role_preview']) {

                        $data['blocked_targets'][] = $target;

                        $data['blocked_reasons'][$target] =
                            'โหมดทดสอบบทบาทอนุญาตให้อ่านข้อมูลเท่านั้น';
                    } else {

                        $data['allowed_targets'][] = $target;
                    }

                    continue;
                }


                // 4.3 สถานะที่ระบบยังไม่รองรับ
                // Fail Closed จนกว่า Result Review จะพร้อม

                $data['blocked_targets'][] = $target;

                $data['blocked_reasons'][$target] =
                    $target === 'COMPLETED'

                    ? 'ระบบตรวจสอบและอนุมัติผลการแข่งขันยังไม่พร้อมใช้งาน'

                    : 'ยังไม่รองรับการเปลี่ยนสถานะนี้';
            }


            // ==========================================
            // 5. Prepare View Context
            // ==========================================

            $data['can_edit'] =
                !$data['is_role_preview']
                && $data['allowed_targets'] !== [];

            $data['form'] = [
                'status_revision' => $revision,
                'target_status' => '',
                'reason' => '',
            ];


            // GET อ่านข้อมูลอย่างเดียว

            if ($method === 'GET') {

                return $data;
            }


            // เก็บข้อมูลสำหรับแสดงซ้ำเท่านั้น ไม่ใช้ข้อมูลที่ตัดทอนในการบันทึก
            $data['form'] = $this->formForDisplay($_POST);

            // ส่งข้อมูลเดิมให้ Service ตรวจชนิดข้อมูลและเงื่อนไขทั้งหมด
            $changed = $this->statuses->updateStatusForCurrentUser($tournamentId, $_POST);
            if (!$changed) {
                throw new RuntimeException('Status update did not complete.');
            }

            // 4. Flash Message และ Post/Redirect/Get
            $id = (string) $tournament['tournament_id'];
            $_SESSION['tournament_management_notice'] = [
                'tournament_id' => $id,
                'message' => 'เปลี่ยนสถานะทัวร์นาเมนท์สำเร็จ',
            ];
            $data['http_status'] = 303;
            $data['redirect'] = 'tournament-management.php?tournament_id=' . rawurlencode($id);

            // ล้างข้อมูล Snapshot เดิมหลัง Commit
            // โดยรักษา HTTP Status และ Redirect ไว้

            return $this->clearProtectedData($data);
        } catch (DomainException $exception) {
            // 5. Domain errors: ไม่เปิดเผยข้อมูลเมื่อสิทธิ์ไม่ผ่าน
            $code = $exception->getCode();
            if (!in_array($code, [401, 403, 404, 409, 422], true)) {
                return $this->internalError($data, $exception);
            }
            $data['http_status'] = $code;
            $data['error'] = $exception->getMessage();
            $data['requires_login'] = $code === 401;

            if (in_array($code, [401, 403, 404], true)) {
                return $this->clearProtectedData($data);
            }


            if ($code === 409) {

                // ข้อมูลเปลี่ยนแปลงหรือ Readiness ไม่ผ่าน
                // ต้องโหลด Snapshot ใหม่ก่อนดำเนินการ

                $data['conflict'] = true;
                $data['can_edit'] = false;

                $data['allowed_targets'] = [];
                $data['blocked_targets'] = [];

                $data['readiness'] = [];
                $data['blocked_reasons'] = [];
            } elseif ($code === 422) {

                // ห้ามแทน Revision เก่าด้วยค่าล่าสุดอัตโนมัติ

                $postedRevision =
                    $data['form']['status_revision'] ?? '';

                $actualRevision =
                    $data['tournament']['status_revision'] ?? null;

                if ($postedRevision !== $actualRevision) {

                    $data['can_edit'] = false;

                    $data['allowed_targets'] = [];
                    $data['blocked_targets'] = [];

                    $data['readiness'] = [];
                    $data['blocked_reasons'] = [];
                }
            }

            return $data;
        } catch (Throwable $exception) {
            return $this->internalError($data, $exception);
        }
    }

    // 6. เตรียมค่าฟอร์มสำหรับแสดงซ้ำอย่างจำกัด (View ต้องใช้ e() เสมอ)
    private function formForDisplay(array $input): array
    {
        $revision = $input['status_revision'] ?? null;
        $target = $input['target_status'] ?? null;
        $reason = $input['reason'] ?? null;

        return [
            'status_revision' => is_string($revision) && $this->validRevision($revision) ? $revision : '',
            'target_status' => is_string($target) && $this->policy->isKnownStatus($target) ? $target : '',
            'reason' => is_string($reason) && strlen($reason) <= 2000 && preg_match('//u', $reason) === 1 ? $reason : '',
        ];
    }

    private function validRevision(string $value): bool
    {
        return preg_match('/\A[1-9][0-9]{0,19}\z/', $value) === 1
            && (strlen($value) < 20 || strcmp($value, '18446744073709551615') <= 0);
    }


    private function clearProtectedData(array $data): array
    {
        $data['tournament'] = null;
        $data['form'] = [];

        $data['can_edit'] = false;

        $data['allowed_targets'] = [];
        $data['blocked_targets'] = [];

        // ล้างข้อมูลการแข่งขันที่ได้รับการป้องกัน

        $data['readiness'] = [];
        $data['blocked_reasons'] = [];

        return $data;
    }


    private function internalError(array $data, Throwable $exception): array
    {
        error_log('TournamentStatusController: ' . get_class($exception) . ': ' . $exception->getMessage());
        $data['http_status'] = 500;
        $data['error'] = 'เกิดข้อผิดพลาดในการจัดการสถานะทัวร์นาเมนท์';
        $data['redirect'] = null;
        return $this->clearProtectedData($data);
    }
}
