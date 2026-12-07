<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\TournamentSportService;
use DomainException;
use Throwable;

/**
 * ควบคุม Request, CSRF, Action และ Response ของโมดูลกีฬา
 */
final class TournamentSportController
{
    private const NOTICE_KEY = 'tournament_sport_notice';

    public function __construct(
        private TournamentSportService $sports
    ) {}

    public function handle(string $tournamentId): array
    {
        $data = [
            'title' => 'จัดการกีฬา',
            'tournament' => null,
            'sports' => [],
            'available_sports' => [],
            'role_code' => '',
            'can_edit' => false,
            'form' => [],
            'error' => '',
            'notice' => '',
            'reload_required' => false,
            'requires_login' => false,
            'http_status' => 200,
            'redirect' => null,
        ];

        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if (!in_array($method, ['GET', 'POST'], true)) {
            $data['http_status'] = 405;
            return $data;
        }

        try {

            $data = array_replace(
                $data,
                $this->sports->getForCurrentUser($tournamentId)
            );

            if ($data['role_code'] === 'SPORT_MANAGER') {
                $data['title'] = 'กีฬาที่รับผิดชอบ';
            }

            if ($method === 'GET') {

                $notice = $_SESSION[self::NOTICE_KEY] ?? null;

                if (
                    is_array($notice)
                    && ($notice['tournament_id'] ?? '') === $tournamentId
                ) {
                    $data['notice'] = (string) ($notice['message'] ?? '');
                    unset($_SESSION[self::NOTICE_KEY]);
                }

                return $data;
            }

            // ตรวจสอบ Request และ CSRF
            if (\post_body_too_large()) {
                throw new DomainException('ข้อมูลมีขนาดเกินกำหนด', 413);
            }

            $csrf = $_POST['csrf_token'] ?? null;

            if (!is_string($csrf) || !\csrf_valid($csrf)) {
                throw new DomainException('คำขอไม่ถูกต้อง', 403);
            }

            if ($data['role_code'] !== 'OPERATION_ADMIN') {
                throw new DomainException('คุณไม่มีสิทธิ์จัดการกีฬา', 403);
            }

            if (!$data['can_edit']) {
                throw new DomainException(
                    'ไม่สามารถแก้ไขกีฬาในสถานะโครงการปัจจุบัน',
                    409
                );
            }

            $action = $_POST['action'] ?? null;

            // เก็บข้อมูล Create Form กรณี Validation ไม่ผ่าน
            if ($action === 'create_sports') {

                $data['form'] = [
                    'action' => 'create_sports',
                    'events' => [],
                ];

                $events = $_POST['events'] ?? [];

                if (is_array($events)) {

                    foreach (array_slice($events, 0, 50) as $event) {

                        if (!is_array($event)) {
                            continue;
                        }

                        $row = [];

                        foreach (
                            [
                                'sport_id' => 20,
                                'display_name' => 640,
                                'category_label' => 400,
                                'event_code' => 320,
                            ] as $key => $limit
                        ) {

                            $value = $event[$key] ?? '';

                            $row[$key] =
                                is_string($value)
                                && strlen($value) <= $limit
                                && preg_match('//u', $value) === 1
                                ? $value : '';
                        }

                        $data['form']['events'][] = $row;
                    }
                }
            }

            $message = $this->executeAction(
                $tournamentId,
                $action,
                $_POST
            );

            $_SESSION[self::NOTICE_KEY] = [
                'tournament_id' => $tournamentId,
                'message' => $message,
            ];

            $data = $this->clearProtectedData($data);
            $data['http_status'] = 303;
            $data['redirect'] =
                'tournament-sports.php?tournament_id='
                . rawurlencode($tournamentId);

            return $data;
        } catch (DomainException $exception) {

            $code = $exception->getCode();

            if (!in_array($code, [401, 403, 404, 409, 413, 422], true)) {
                return $this->internalError($data, $exception);
            }

            $data['http_status'] = $code;
            $data['error'] = $exception->getMessage();
            $data['requires_login'] = $code === 401;

            if (in_array($code, [401, 403, 404, 413], true)) {
                return $this->clearProtectedData($data);
            }

            // ตรวจสอบสิทธิ์และอ่านข้อมูลล่าสุดหลังเกิด Error
            try {

                $data = array_replace(
                    $data,
                    $this->sports->getForCurrentUser($tournamentId)
                );
            } catch (DomainException $accessError) {

                $accessCode = $accessError->getCode();

                if (!in_array($accessCode, [401, 403, 404], true)) {
                    return $this->internalError($data, $accessError);
                }

                $data['http_status'] = $accessCode;
                $data['error'] = $accessError->getMessage();
                $data['requires_login'] = $accessCode === 401;

                return $this->clearProtectedData($data);
            } catch (Throwable $accessError) {
                return $this->internalError($data, $accessError);
            }

            $formAction = $data['form']['action'] ?? '';

            $retryCreate = $data['can_edit'] && (
                (
                    $code === 422
                    && $formAction === 'create_sport'
                )
                || (
                    in_array($code, [409, 422], true)
                    && $formAction === 'create_sports'
                )
            );

            if (!$retryCreate) {
                $data['reload_required'] = true;
                $data['can_edit'] = false;
                $data['form'] = [];
            }

            return $data;
        } catch (Throwable $exception) {
            return $this->internalError($data, $exception);
        }
    }

    private function executeAction(
        string $id,
        mixed $action,
        array $input
    ): string {

        switch ($action) {

            case 'create_sport':

                $this->sports->createForCurrentUser($id, $input);
                return 'เพิ่มรายการกีฬาสำเร็จ';

            case 'create_sports':

                $ids = $this->sports
                    ->createBatchForCurrentUser($id, $input);

                return 'เพิ่มรายการกีฬาสำเร็จ '
                    . count($ids)
                    . ' รายการ';

            case 'update_sport':

                return $this->sports->updateForCurrentUser($id, $input)
                    ? 'แก้ไขข้อมูลกีฬาสำเร็จ'
                    : 'ไม่มีข้อมูลที่เปลี่ยนแปลง';

            case 'update_active_status':

                $changed = $this->sports
                    ->updateActiveStatusForCurrentUser($id, $input);

                if (!$changed) {
                    return 'ไม่มีข้อมูลที่เปลี่ยนแปลง';
                }

                return $input['target_active'] === '1'
                    ? 'เปิดใช้งานกีฬาสำเร็จ'
                    : 'ปิดใช้งานกีฬาสำเร็จ';

            case 'remove_sport':

                $this->sports->removeForCurrentUser($id, $input);
                return 'นำกีฬาออกจากโครงการสำเร็จ';

            default:

                throw new DomainException(
                    'คำสั่งดำเนินการไม่ถูกต้อง',
                    422
                );
        }
    }

    private function clearProtectedData(array $data): array
    {
        return array_replace($data, [
            'tournament' => null,
            'sports' => [],
            'available_sports' => [],
            'role_code' => '',
            'can_edit' => false,
            'form' => [],
            'notice' => '',
            'redirect' => null,
        ]);
    }

    private function internalError(
        array $data,
        Throwable $exception
    ): array {

        error_log(
            '[Sport V3 Tournament Sport] '
                . get_class($exception)
                . ' Code: ' . $exception->getCode()
        );

        $data['http_status'] = 500;
        $data['error'] = 'เกิดข้อผิดพลาดในการจัดการกีฬา';
        $data['requires_login'] = false;

        return $this->clearProtectedData($data);
    }
}
