<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\TournamentRepository;
use App\Repositories\PermissionRepository;
use App\Repositories\TournamentSportRepository;
use DomainException;

/**
 * หน้าที่: จัดการ Business Logic ของกีฬาในทัวร์นาเมนท์
 *
 * การทำงาน:
 * - ตรวจสอบบัญชีและสิทธิ์ผู้ใช้งาน
 * - จำกัดขอบเขตตามบทบาท
 * - ประสานงานกับ Sport Repository
 */

final class TournamentSportService
{
    private const PERMISSION =
    'tournament.sports.manage';

    private const ALLOWED_ROLES = [
        'OPERATION_ADMIN',
        'SPORT_MANAGER',
    ];

    public function __construct(
        private AuthService $auth,
        private TournamentRepository $tournaments,
        private PermissionRepository $permissions,
        private TournamentSportRepository $sports
    ) {}


    // ==========================================
    // 1. อ่านรายการกีฬาตามสิทธิ์ผู้ใช้งาน
    // ==========================================

    public function getForCurrentUser(
        string $tournamentId
    ): array {

        $context = $this->getAuthorizedContext(
            $tournamentId
        );

        $tournament = $context['tournament'];

        $id = (string) $tournament['tournament_id'];

        $userId = $context['user_id'];

        $roleCode = $context['role_code'];

        // อนุญาตให้จัดการกีฬาเฉพาะ Operation Admin
        // และโครงการต้องอยู่ในสถานะ DRAFT

        $canEdit =
            $roleCode === 'OPERATION_ADMIN'
            && $tournament['status'] === 'DRAFT';

        $sports = $this->sports->findAllForTournament(
            $id,
            $userId
        );

        // อ่านกีฬาต้นแบบเฉพาะผู้ที่สามารถเพิ่มกีฬาได้

        $availableSports = $canEdit
            ? $this->sports->findAvailableSports(
                $id,
                $userId
            )
            : [];

        return [
            'tournament' => $tournament,
            'sports' => $sports,
            'available_sports' => $availableSports,
            'role_code' => $roleCode,
            'can_edit' => $canEdit,
        ];
    }




    // ==========================================
    // 1.1.1 เพิ่มหลายรายการกีฬา
    // ==========================================

    public function createBatchForCurrentUser(
        string $tournamentId,
        array $input
    ): array {

        $context = $this->getEditableContext(
            $tournamentId
        );

        $events = $input['events'] ?? null;
        $count = $input['batch_count'] ?? null;

        if (
            !is_array($events)
            || !is_string($count)
            || !preg_match('/\A[1-9][0-9]?\z/', $count)
            || (int) $count !== count($events)
            || count($events) > 50
        ) {
            throw new DomainException(
                'จำนวนรายการกีฬาไม่ถูกต้อง',
                422
            );
        }

        $rows = [];

        foreach ($events as $event) {

            if (!is_array($event)) {
                throw new DomainException(
                    'ข้อมูลรายการกีฬาไม่ถูกต้อง',
                    422
                );
            }

            $sportId = $this->validateId(
                $event['sport_id'] ?? null
            );

            $name = $this->validateText(
                $event['display_name'] ?? null,
                160,
                'ชื่อรายการกีฬา'
            );

            $category = $this->validateText(
                $event['category_label'] ?? null,
                100,
                'ประเภทการแข่งขัน',
                false
            );

            $code = $event['event_code'] ?? '';

            if (!is_string($code)) {
                throw new DomainException(
                    'รหัสรายการกีฬาไม่ถูกต้อง',
                    422
                );
            }

            // สร้างรหัสจากชนิดกีฬาและรายละเอียด
            // ผู้ใช้งานไม่จำเป็นต้องคิดรหัสเอง

            if (trim($code) === '') {

                $identity = mb_strtolower(
                    $name . '|' . ($category ?? ''),
                    'UTF-8'
                );

                $code = 'SP_' . $sportId . '_'
                    . strtoupper(substr(
                        hash('sha256', $identity),
                        0,
                        16
                    ));
            }

            $rows[] = [
                'sport_id' => $sportId,
                'event_code' => $this->validateEventCode($code),
                'display_name' => $name,
                'category_label' => $category,
            ];
        }

        return $this->sports->createSports(
            $tournamentId,
            $context['user_id'],
            $rows
        );
    }


    // ==========================================
    // 1.2 แก้ไขรายละเอียดรายการกีฬา
    // ==========================================

    public function updateForCurrentUser(
        string $tournamentId,
        array $input
    ): bool {

        $context = $this->getEditableContext(
            $tournamentId
        );

        $tournamentSportId = $this->validateId(
            $input['tournament_sport_id'] ?? null
        );

        $expected = $this->validateExpectedDetails(
            $input
        );

        $eventCode = $this->validateEventCode(
            $input['event_code'] ?? null
        );

        $displayName = $this->validateText(
            $input['display_name'] ?? null,
            160,
            'ชื่อรายการกีฬา'
        );

        $categoryLabel = $this->validateText(
            $input['category_label'] ?? null,
            100,
            'ประเภทการแข่งขัน',
            false
        );

        return $this->sports->updateSport(
            (string) $context['tournament']['tournament_id'],
            $context['user_id'],
            $tournamentSportId,
            $expected,
            $eventCode,
            $displayName,
            $categoryLabel
        );
    }


    // ==========================================
    // 1.3 เปิดและปิดการใช้งานกีฬา
    // ==========================================

    public function updateActiveStatusForCurrentUser(
        string $tournamentId,
        array $input
    ): bool {

        $context = $this->getEditableContext(
            $tournamentId
        );

        $tournamentSportId = $this->validateId(
            $input['tournament_sport_id'] ?? null
        );

        $expectedActive = $this->validateActiveStatus(
            $input['expected_active'] ?? null
        );

        $targetActive = $this->validateActiveStatus(
            $input['target_active'] ?? null
        );

        return $this->sports->updateSportActiveStatus(
            (string) $context['tournament']['tournament_id'],
            $context['user_id'],
            $tournamentSportId,
            $expectedActive,
            $targetActive
        );
    }


    // ==========================================
    // 1.4 นำรายการกีฬาออกจากทัวร์นาเมนท์
    // ==========================================

    public function removeForCurrentUser(
        string $tournamentId,
        array $input
    ): bool {

        $context = $this->getEditableContext(
            $tournamentId
        );

        $tournamentSportId = $this->validateId(
            $input['tournament_sport_id'] ?? null
        );

        $expectedEventCode =
            $input['expected_event_code'] ?? null;

        if (
            !is_string($expectedEventCode)
            || $expectedEventCode === ''
            || preg_match('//u', $expectedEventCode) !== 1
            || mb_strlen($expectedEventCode, 'UTF-8') > 80
        ) {
            throw new DomainException(
                'ข้อมูลรายการกีฬาไม่ถูกต้อง',
                422
            );
        }

        return $this->sports->removeSport(
            (string) $context['tournament']['tournament_id'],
            $context['user_id'],
            $tournamentSportId,
            $expectedEventCode
        );
    }


    // ==========================================
    // 2. ตรวจสอบบัญชีและสิทธิ์เข้าถึง
    // ==========================================


    private function getAuthorizedContext(
        string $tournamentId
    ): array {

        $user = $this->auth->currentUser();

        if ($user === null) {
            throw new DomainException(
                'กรุณาเข้าสู่ระบบ',
                401
            );
        }

        if (($user['scope'] ?? '') !== 'TOURNAMENT') {
            throw new DomainException(
                'บัญชีนี้ไม่มีสิทธิ์เข้าถึงพื้นที่จัดการโครงการ',
                403
            );
        }

        $userId = (string) ($user['user_id'] ?? '');

        if (!$this->validId($userId)) {
            throw new DomainException(
                'ข้อมูลบัญชีไม่ถูกต้อง กรุณาเข้าสู่ระบบใหม่',
                401
            );
        }

        if (!$this->validId($tournamentId)) {
            throw new DomainException(
                'ไม่พบโครงการที่ต้องการ',
                404
            );
        }

        // ตรวจสอบการเป็นสมาชิกของทัวร์นาเมนท์

        $tournament = $this->tournaments
            ->findOneForUser(
                $tournamentId,
                $userId
            );

        if ($tournament === null) {
            throw new DomainException(
                'ไม่พบโครงการที่ต้องการ',
                404
            );
        }

        $roleCode = (string) (
            $tournament['role_code'] ?? ''
        );

        // จำกัดเฉพาะบทบาทที่รองรับโมดูลกีฬา

        if (!in_array(
            $roleCode,
            self::ALLOWED_ROLES,
            true
        )) {
            throw new DomainException(
                'บทบาทของคุณไม่สามารถเข้าถึงส่วนจัดการกีฬาได้',
                403
            );
        }

        // ตรวจสอบ Permission จากฐานข้อมูล

        $allowed = $this->permissions
            ->hasTournamentPermission(
                $userId,
                (string) $tournament['tournament_id'],
                self::PERMISSION
            );

        if (!$allowed) {
            throw new DomainException(
                'คุณไม่มีสิทธิ์จัดการกีฬาของโครงการนี้',
                403
            );
        }

        return [
            'user_id' => $userId,
            'role_code' => $roleCode,
            'tournament' => $tournament,
        ];
    }


    // ==========================================
    // 3. ตรวจสอบสิทธิ์แก้ไขรายการกีฬา
    // ==========================================

    private function getEditableContext(
        string $tournamentId
    ): array {

        $context = $this->getAuthorizedContext(
            $tournamentId
        );

        if ($context['role_code'] !== 'OPERATION_ADMIN') {
            throw new DomainException(
                'คุณไม่มีสิทธิ์แก้ไขรายการกีฬาของโครงการ',
                403
            );
        }

        if ($context['tournament']['status'] !== 'DRAFT') {
            throw new DomainException(
                'สามารถจัดการรายการกีฬาได้เฉพาะโครงการฉบับร่าง',
                409
            );
        }

        return $context;
    }



    // ==========================================
    // 4.1 ตรวจสอบรหัสอ้างอิง
    // ==========================================

    private function validateId(
        mixed $value
    ): string {

        if (
            !is_string($value)
            || !$this->validId($value)
        ) {
            throw new DomainException(
                'รหัสอ้างอิงรายการกีฬาไม่ถูกต้อง',
                422
            );
        }

        return $value;
    }


    // ==========================================
    // 4.2 ตรวจสอบรหัสรายการกีฬา
    // ==========================================

    private function validateEventCode(
        mixed $value
    ): string {

        if (!is_string($value)) {
            throw new DomainException(
                'กรุณาระบุรหัสรายการกีฬา',
                422
            );
        }

        $value = strtoupper(trim($value));

        if (
            preg_match(
                '/\A[A-Z0-9][A-Z0-9_-]{0,79}\z/',
                $value
            ) !== 1
        ) {
            throw new DomainException(
                'รหัสรายการกีฬาต้องเป็นตัวอักษรภาษาอังกฤษ '
                    . 'ตัวเลข ขีดกลาง หรือ Underscore '
                    . 'และยาวไม่เกิน 80 ตัวอักษร',
                422
            );
        }

        return $value;
    }


    // ==========================================
    // 4.3 ตรวจสอบข้อมูลข้อความ
    // ==========================================

    private function validateText(
        mixed $value,
        int $maxLength,
        string $label,
        bool $required = true
    ): ?string {

        if ($value === null && !$required) {
            return null;
        }

        if (!is_string($value)) {
            throw new DomainException(
                $label . 'ไม่ถูกต้อง',
                422
            );
        }

        $value = trim($value);

        if ($value === '') {

            if (!$required) {
                return null;
            }

            throw new DomainException(
                'กรุณาระบุ' . $label,
                422
            );
        }

        if (preg_match('//u', $value) !== 1) {
            throw new DomainException(
                $label . 'มีรูปแบบข้อความไม่ถูกต้อง',
                422
            );
        }

        if (
            mb_strlen($value, 'UTF-8') > $maxLength
        ) {
            throw new DomainException(
                $label
                    . 'ต้องมีความยาวไม่เกิน '
                    . $maxLength
                    . ' ตัวอักษร',
                422
            );
        }

        return $value;
    }


    // ==========================================
    // 4.4 ตรวจสอบสถานะเปิดหรือปิด
    // ==========================================

    private function validateActiveStatus(
        mixed $value
    ): bool {

        if ($value === '1') {
            return true;
        }

        if ($value === '0') {
            return false;
        }

        throw new DomainException(
            'สถานะการใช้งานกีฬาไม่ถูกต้อง',
            422
        );
    }


    // ==========================================
    // 4.5 ตรวจสอบข้อมูลเดิมก่อนบันทึก
    // ==========================================

    private function validateExpectedDetails(
        array $input
    ): array {

        $eventCode =
            $input['expected_event_code'] ?? null;

        $displayName =
            $input['expected_display_name'] ?? null;

        $categoryLabel =
            $input['expected_category_label'] ?? null;

        if (
            !is_string($eventCode)
            || !is_string($displayName)
            || !array_key_exists(
                'expected_category_label',
                $input
            )
            || (
                $categoryLabel !== null
                && !is_string($categoryLabel)
            )
        ) {
            throw new DomainException(
                'ข้อมูลเดิมสำหรับตรวจสอบการแก้ไขไม่สมบูรณ์',
                422
            );
        }

        if (
            $eventCode === ''
            || $displayName === ''
            || preg_match('//u', $eventCode) !== 1
            || preg_match('//u', $displayName) !== 1
            || mb_strlen($eventCode, 'UTF-8') > 80
            || mb_strlen($displayName, 'UTF-8') > 160
        ) {
            throw new DomainException(
                'ข้อมูลเดิมของรายการกีฬาไม่ถูกต้อง',
                422
            );
        }

        // Hidden Input ส่งค่าว่างแทน NULL
        if ($categoryLabel === '') {
            $categoryLabel = null;
        }

        if (
            $categoryLabel !== null
            && (
                preg_match('//u', $categoryLabel) !== 1
                || mb_strlen($categoryLabel, 'UTF-8') > 100
            )
        ) {
            throw new DomainException(
                'ข้อมูลประเภทการแข่งขันเดิมไม่ถูกต้อง',
                422
            );
        }

        // ไม่ปรับแต่งข้อมูลเดิมก่อนเปรียบเทียบ
        return [
            'event_code' => $eventCode,
            'display_name' => $displayName,
            'category_label' => $categoryLabel,
        ];
    }


    // ==========================================
    // 5. ตรวจสอบรหัส BIGINT UNSIGNED
    // ==========================================


    private function validId(string $id): bool
    {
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
