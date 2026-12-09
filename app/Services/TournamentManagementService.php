<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\TournamentRepository;
use App\Repositories\PermissionRepository;
use App\Repositories\TournamentManagementRepository;
use DomainException;

/**
 * หน้าที่: จัดการข้อมูลและสิทธิ์ของทัวร์นาเมนท์
 * การทำงาน:
 * - ตรวจสอบบัญชีและ Permission
 * - อ่านข้อมูลทัวร์นาเมนท์
 * - ตรวจสอบข้อมูลก่อนแก้ไข
 * - ส่งข้อมูลไปยัง Management Repository
 */

final class TournamentManagementService
{
    public function __construct(
        private AuthService $auth,
        private TournamentRepository $tournaments,
        private PermissionRepository $permissions,
        private TournamentManagementRepository $management
    ) {}


    // ==========================================
    // 1. อ่านข้อมูลสำหรับหน้าจัดการ
    // ==========================================

    public function getForCurrentUser(
        string $tournamentId
    ): array {

        $user = $this->requireTournamentUser();

        return $this->getAuthorizedTournament(
            $tournamentId,
            (string) $user['user_id']
        );
    }

    public function deleteForCurrentUser(string $tournamentId, array $input): void
    {
        $user = $this->requireTournamentUser();
        $userId = (string) $user['user_id'];
        $tournament = $this->getAuthorizedTournament($tournamentId, $userId);

        if ($tournament['role_code'] !== 'OPERATION_ADMIN') {
            throw new DomainException('คุณไม่มีสิทธิ์ลบทัวร์นาเมนท์นี้', 403);
        }

        $this->management->deleteTournament(
            (string) $tournament['tournament_id'],
            $userId,
            $this->validateRevision($input['general_revision'] ?? null),
            $this->validateRevision($input['status_revision'] ?? null)
        );
    }


    // ==========================================
    // 2. แก้ไขข้อมูลทั่วไปของทัวร์นาเมนท์
    // ==========================================

    public function updateGeneralForCurrentUser(
        string $tournamentId,
        array $input,
        bool $withinTransaction = false
    ): bool {

        $user = $this->requireTournamentUser();

        $userId = (string) $user['user_id'];

        $tournament = $this->getAuthorizedTournament(
            $tournamentId,
            $userId
        );

        // ระยะแรกอนุญาตให้แก้ไขเฉพาะฉบับร่าง
        if ($tournament['status'] !== 'DRAFT') {

            throw new DomainException(
                'ขณะนี้สามารถแก้ไขได้เฉพาะทัวร์นาเมนท์ฉบับร่าง',
                409
            );
        }


        // ======================================
        // 3. ตรวจสอบความครบถ้วนของฟอร์ม
        // ======================================

        $fields = [
            'name',
            'short_name',
            'description',
            'organizer_name',
            'location_text',
            'starts_on',
            'ends_on',
            'general_revision',
        ];

        foreach ($fields as $field) {

            if (!array_key_exists($field, $input)) {

                throw new DomainException(
                    'ข้อมูลแบบฟอร์มไม่ครบถ้วน กรุณาลองใหม่',
                    422
                );
            }
        }


        $expectedRevision = $this->validateRevision($input['general_revision']);


        // ======================================
        // 4. ตรวจสอบข้อมูลข้อความ
        // ======================================

        $name = $this->validateText(
            $input['name'],
            'ชื่อทัวร์นาเมนท์',
            255,
            true
        );

        $shortName = $this->validateText(
            $input['short_name'],
            'ชื่อย่อ',
            40
        );

        $description = $this->validateText(
            $input['description'],
            'รายละเอียดทัวร์นาเมนท์',
            5000
        );

        $organizerName = $this->validateText(
            $input['organizer_name'],
            'หน่วยงานผู้จัด',
            255
        );

        $locationText = $this->validateText(
            $input['location_text'],
            'สถานที่จัดการแข่งขัน',
            255
        );


        // ======================================
        // 5. ตรวจสอบกำหนดการ
        // ======================================

        $startsOn = $this->validateDate(
            $input['starts_on'],
            'วันเริ่มต้น'
        );

        $endsOn = $this->validateDate(
            $input['ends_on'],
            'วันสิ้นสุด'
        );

        if (
            $startsOn !== null
            && $endsOn !== null
            && $endsOn < $startsOn
        ) {

            throw new DomainException(
                'วันสิ้นสุดต้องไม่ก่อนวันเริ่มต้น',
                422
            );
        }


        // ======================================
        // 6. ส่งข้อมูลไปยัง Repository
        // ======================================


        return $this->management
            ->updateGeneralInformation(

                (string) $tournament['tournament_id'],

                $userId,

                $name,

                $shortName,

                $description,

                $organizerName,

                $locationText,

                $startsOn,

                $endsOn,

                $expectedRevision,
                $withinTransaction

            );
    }


    // ==========================================
    // 7. ตรวจสอบสิทธิ์เข้าถึงทัวร์นาเมนท์
    // ==========================================

    private function getAuthorizedTournament(
        string $tournamentId,
        string $userId
    ): array {

        if (
            !ctype_digit($tournamentId)
            || ltrim($tournamentId, '0') === ''
        ) {

            throw new DomainException(
                'ไม่พบโครงการที่ต้องการ',
                404
            );
        }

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

        $allowed = $this->permissions
            ->hasTournamentPermission(
                $userId,
                (string) $tournament['tournament_id'],
                'tournament.manage'
            );

        if (!$allowed) {

            throw new DomainException(
                'คุณไม่มีสิทธิ์จัดการทัวร์นาเมนท์นี้',
                403
            );
        }

        return $tournament;
    }


    // ==========================================
    // 8. ตรวจสอบบัญชีผู้ใช้งาน
    // ==========================================

    private function requireTournamentUser(): array
    {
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

        return $user;
    }


    // ==========================================
    // 9. ตรวจสอบข้อมูลข้อความ
    // ==========================================

    private function validateText(
        mixed $value,
        string $label,
        int $maxLength,
        bool $required = false
    ): ?string {

        if (!is_string($value)) {

            throw new DomainException(
                'รูปแบบข้อมูล' . $label . 'ไม่ถูกต้อง',
                422
            );
        }

        // ตรวจสอบ UTF-8
        if (preg_match('//u', $value) !== 1) {

            throw new DomainException(
                $label . 'มีอักขระที่ไม่ถูกต้อง',
                422
            );
        }

        // ไม่อนุญาต Control Characters
        // ยกเว้น Tab และการขึ้นบรรทัดใหม่
        if (
            preg_match(
                '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F-\x9F]/u',
                $value
            ) === 1
        ) {

            throw new DomainException(
                $label . 'มีอักขระที่ไม่รองรับ',
                422
            );
        }

        // ตัดช่องว่างด้านหน้าและด้านหลัง
        $value = preg_replace(
            '/^\s+|\s+$/u',
            '',
            $value
        );

        if ($value === null) {

            throw new DomainException(
                'ไม่สามารถตรวจสอบ' . $label . 'ได้',
                422
            );
        }

        if ($value === '') {

            if ($required) {

                throw new DomainException(
                    'กรุณาระบุ' . $label,
                    422
                );
            }

            return null;
        }

        // นับตัวอักษร Unicode ไม่ใช่จำนวน Byte
        $length = preg_match_all(
            '/./us',
            $value
        );

        if (
            $length === false
            || $length > $maxLength
        ) {

            throw new DomainException(
                $label
                    . 'ต้องมีความยาวไม่เกิน '
                    . number_format($maxLength)
                    . ' ตัวอักษร',
                422
            );
        }

        return $value;
    }


    // ==========================================
    // 10. ตรวจสอบข้อมูลวันที่
    // ==========================================

    private function validateDate(
        mixed $value,
        string $label
    ): ?string {

        if (!is_string($value)) {

            throw new DomainException(
                'รูปแบบข้อมูล' . $label . 'ไม่ถูกต้อง',
                422
            );
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if (
            preg_match(
                '/\A(\d{4})-(\d{2})-(\d{2})\z/',
                $value,
                $matches
            ) !== 1
        ) {

            throw new DomainException(
                'รูปแบบ' . $label . 'ไม่ถูกต้อง',
                422
            );
        }

        $year = (int) $matches[1];

        $month = (int) $matches[2];

        $day = (int) $matches[3];

        if (
            $year < 1000
            || !checkdate($month, $day, $year)
        ) {

            throw new DomainException(
                $label . 'ไม่ถูกต้อง',
                422
            );
        }

        return $value;
    }


    // ==========================================
    // 11. ตรวจสอบหมายเลขเวอร์ชันข้อมูล
    // ==========================================

    private function validateRevision(
        mixed $value
    ): string {

        // รับเฉพาะ String จาก HTTP Form
        if (!is_string($value)) {

            throw new DomainException(
                'รูปแบบหมายเลขเวอร์ชันข้อมูลไม่ถูกต้อง',
                422
            );
        }

        // ตรวจสอบจำนวนเต็มบวกและความยาว
        if (
            preg_match(
                '/\A[1-9][0-9]{0,19}\z/',
                $value
            ) !== 1
        ) {

            throw new DomainException(
                'หมายเลขเวอร์ชันข้อมูลไม่ถูกต้อง',
                422
            );
        }

        // ป้องกันค่าเกินขอบเขต BIGINT UNSIGNED
        if (
            strlen($value) === 20
            && strcmp(
                $value,
                '18446744073709551615'
            ) > 0
        ) {

            throw new DomainException(
                'หมายเลขเวอร์ชันข้อมูลเกินขอบเขตที่รองรับ',
                422
            );
        }

        return $value;
    }
}
