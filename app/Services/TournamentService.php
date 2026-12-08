<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\PermissionRepository;
use App\Repositories\TournamentRepository;
use DomainException;
use LogicException;
use PDOException;
use Throwable;

/**
 * หน้าที่: จัดการ Business Logic ของทัวร์นาเมนท์
 * การทำงาน:
 * - ตรวจสอบบัญชีและสิทธิ์
 * - อ่านรายการและรายละเอียดโครงการ
 * - ตรวจสอบข้อมูลก่อนสร้างโครงการ
 * - อัปโหลดโลโก้และภาพปก
 * - จัดการไฟล์เมื่อเกิดข้อผิดพลาด
 */

final class TournamentService
{
    public function __construct(
        private AuthService $auth,
        private TournamentRepository $tournaments,
        private ?PermissionRepository $permissions = null,
        private ?MediaUploadService $mediaUploads = null
    ) {}


    // ==========================================
    // 1. อ่านรายการโครงการ
    // ==========================================

    public function listForCurrentUser(): array
    {
        $user = $this->requireTournamentUser();

        $tournaments = $this->tournaments->findAllForUser(
            (string) $user['user_id']
        );

        if (isset($_SESSION['role_preview'])) {
            $tournaments = array_values(array_filter(
                $tournaments,
                static fn (array $tournament): bool =>
                    (string) $tournament['tournament_id'] === (string) $user['tournament_id']
            ));
        }

        return $tournaments;
    }


    // ==========================================
    // 2. อ่านรายละเอียดโครงการ
    // ==========================================

    public function getForCurrentUser(
        string $tournamentId
    ): array {

        $user = $this->requireTournamentUser();

        $tournament = $this->tournaments->findOneForUser(
            $tournamentId,
            (string) $user['user_id']
        );

        if ($tournament === null) {

            throw new DomainException(
                'ไม่พบโครงการที่คุณสามารถเข้าถึงได้',
                404
            );
        }

        return $tournament;
    }


    // ==========================================
    // 3. ตรวจสอบสิทธิ์สร้างโครงการ
    // ==========================================

    public function canCreateForCurrentUser(): bool
    {
        $user = $this->requireTournamentUser();

        return $this->creationPermissions()
            ->canCreateTournament(
                (string) $user['user_id']
            );
    }


    // ==========================================
    // 4. สร้างทัวร์นาเมนท์
    // ==========================================

    public function createForCurrentUser(
        array $input,
        array $files = []
    ): string {

        // --------------------------------------
        // 4.1 ตรวจสอบบัญชีและสิทธิ์
        // --------------------------------------

        $user = $this->requireTournamentUser();

        $userId = (string) $user['user_id'];

        if (
            !$this->creationPermissions()
                ->canCreateTournament($userId)
        ) {

            throw new DomainException(
                'คุณไม่มีสิทธิ์สร้างโครงการ',
                403
            );
        }


        // --------------------------------------
        // 4.2 ตรวจสอบข้อมูลทั่วไป
        // --------------------------------------

        $name = $this->validateText(
            $input['name'] ?? null,
            'ชื่อทัวร์นาเมนท์',
            255,
            true
        );

        $shortName = $this->validateText(
            $input['short_name'] ?? null,
            'ชื่อย่อทัวร์นาเมนท์',
            40
        );

        $description = $this->validateText(
            $input['description'] ?? null,
            'รายละเอียดทัวร์นาเมนท์',
            5000
        );

        $organizerName = $this->validateText(
            $input['organizer_name'] ?? null,
            'หน่วยงานผู้จัด',
            255
        );

        $locationText = $this->validateText(
            $input['location_text'] ?? null,
            'สถานที่จัดการแข่งขัน',
            255
        );


        // --------------------------------------
        // 4.3 ตรวจสอบช่วงวันที่
        // --------------------------------------

        $startsOn = $this->validateDate(
            $input['starts_on'] ?? null,
            'วันเริ่มต้น'
        );

        $endsOn = $this->validateDate(
            $input['ends_on'] ?? null,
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


        // --------------------------------------
        // 4.4 เตรียมข้อมูลไฟล์อัปโหลด
        // --------------------------------------

        $logoFile = $this->getUploadFile(
            $files,
            'logo'
        );

        $coverFile = $this->getUploadFile(
            $files,
            'cover'
        );

        // ยอมรับเฉพาะค่า "1" จาก Checkbox ของฟอร์ม
        $logoAcknowledged =
            ($input['logo_acknowledged'] ?? null) === '1';
        $coverAcknowledged =
            ($input['cover_acknowledged'] ?? null) === '1';

        $logo = null;
        $cover = null;

        // เก็บ Storage Key สำหรับจัดการไฟล์
        // หากกระบวนการสร้างโครงการไม่สำเร็จ
        $storedImages = [];


        // --------------------------------------
        // 4.5 ตรวจสอบและอัปโหลดรูปภาพ
        // --------------------------------------

        try {

            if ($logoFile !== null) {

                $logo = $this->uploadService()
                    ->storeTournamentImage(
                        $logoFile,
                        'logo',
                        $logoAcknowledged
                    );

                if ($logo !== null) {

                    $storedImages[] =
                        $logo['storage_key'];
                }
            }

            if ($coverFile !== null) {

                $cover = $this->uploadService()
                    ->storeTournamentImage(
                        $coverFile,
                        'cover',
                        $coverAcknowledged
                    );

                if ($cover !== null) {

                    $storedImages[] =
                        $cover['storage_key'];
                }
            }
        } catch (Throwable $exception) {

            // ยังไม่ได้เริ่มบันทึกฐานข้อมูล
            // จึงสามารถลบไฟล์ที่อัปโหลดแล้วได้
            $this->cleanupStoredImages(
                $storedImages
            );

            throw $exception;
        }


        // --------------------------------------
        // 4.6 บันทึกข้อมูลทัวร์นาเมนท์
        // --------------------------------------

        try {

            return $this->tournaments->create(

                $userId,

                (string) $name,

                $description,

                $organizerName,

                $locationText,

                $startsOn,

                $endsOn,

                $shortName,

                $logo,

                $cover

            );
        } catch (DomainException $exception) {

            // สิทธิ์ถูกถอนหรือบัญชีไม่พร้อมใช้งาน
            $this->cleanupStoredImages(
                $storedImages
            );

            throw new DomainException(
                'คุณไม่มีสิทธิ์สร้างโครงการ',
                403,
                $exception
            );
        } catch (PDOException $exception) {

            // SQLSTATE ของข้อผิดพลาดฐานข้อมูล
            $sqlState = (string) (
                $exception->errorInfo[0]
                ?? $exception->getCode()
            );

            $errorClass = substr(
                $sqlState,
                0,
                2
            );

            // กรณีข้อมูลผิดเงื่อนไข หรือ Transaction
            // ถูกยกเลิก และ Repository ได้ย้อนกลับแล้ว
            if (
                in_array(
                    $errorClass,
                    ['22', '23', '40'],
                    true
                )
            ) {

                $this->cleanupStoredImages(
                    $storedImages
                );
            } else {

                // หากไม่ทราบผล Commit แน่ชัด
                // เก็บไฟล์ไว้เพื่อตรวจสอบก่อนลบ
                foreach ($storedImages as $storageKey) {

                    error_log(
                        '[Tournament Creation] '
                            . 'Media reconciliation required: '
                            . $storageKey
                    );
                }
            }

            throw $exception;
        } catch (Throwable $exception) {

            $this->cleanupStoredImages(
                $storedImages
            );

            throw $exception;
        }
    }


    // ==========================================
    // 5. ตรวจสอบข้อมูลข้อความ
    // ==========================================

    private function validateText(
        mixed $value,
        string $label,
        int $maxLength,
        bool $required = false
    ): ?string {

        if ($value === null) {

            if ($required) {

                throw new DomainException(
                    'กรุณากรอก' . $label,
                    422
                );
            }

            return null;
        }

        // ปฏิเสธข้อมูลผิดประเภท
        if (!is_string($value)) {

            throw new DomainException(
                $label . 'มีรูปแบบไม่ถูกต้อง',
                422
            );
        }

        // ตรวจ UTF-8 และอักขระควบคุม
        if (
            preg_match('//u', $value) !== 1
            || preg_match(
                '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',
                $value
            ) === 1
        ) {

            throw new DomainException(
                $label . 'มีอักขระไม่ถูกต้อง',
                422
            );
        }

        // ลบช่องว่างส่วนเกิน
        $value = preg_replace(
            '/^\s+|\s+$/u',
            '',
            $value
        );

        if ($value === null) {

            throw new DomainException(
                $label . 'มีรูปแบบไม่ถูกต้อง',
                422
            );
        }

        if ($value === '') {

            if ($required) {

                throw new DomainException(
                    'กรุณากรอก' . $label,
                    422
                );
            }

            return null;
        }

        // นับตัวอักษรแบบ Unicode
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
                    . 'ต้องไม่เกิน '
                    . $maxLength
                    . ' ตัวอักษร',
                422
            );
        }

        return $value;
    }


    // ==========================================
    // 6. ตรวจสอบข้อมูลวันที่
    // ==========================================

    private function validateDate(
        mixed $value,
        string $label
    ): ?string {

        if ($value === null) {
            return null;
        }

        if (!is_string($value)) {

            throw new DomainException(
                $label . 'มีรูปแบบไม่ถูกต้อง',
                422
            );
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        // รับเฉพาะ YYYY-MM-DD
        if (
            preg_match(
                '/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/',
                $value
            ) !== 1
        ) {

            throw new DomainException(
                $label . 'มีรูปแบบไม่ถูกต้อง',
                422
            );
        }

        [$year, $month, $day] = array_map(
            'intval',
            explode('-', $value)
        );

        if (
            $year < 1000
            || !checkdate($month, $day, $year)
        ) {

            throw new DomainException(
                $label . 'ไม่ใช่วันที่ที่ถูกต้อง',
                422
            );
        }

        return $value;
    }


    // ==========================================
    // 7. ตรวจสอบโครงสร้างไฟล์อัปโหลด
    // ==========================================

    private function getUploadFile(
        array $files,
        string $key
    ): ?array {

        if (!array_key_exists($key, $files)) {
            return null;
        }

        $file = $files[$key];

        if (!is_array($file)) {

            throw new DomainException(
                'ข้อมูลไฟล์อัปโหลดไม่ถูกต้อง',
                422
            );
        }

        return $file;
    }


    // ==========================================
    // 8. จัดการไฟล์เมื่อเกิดข้อผิดพลาด
    // ==========================================

    private function cleanupStoredImages(
        array $storageKeys
    ): void {

        foreach ($storageKeys as $storageKey) {

            try {

                $this->uploadService()
                    ->discardStoredImage(
                        $storageKey
                    );
            } catch (Throwable $exception) {

                // ไม่ให้ Cleanup Error
                // กลบข้อผิดพลาดต้นฉบับ
                error_log(
                    '[Tournament Media Cleanup] '
                        . $storageKey
                        . ': '
                        . $exception->getMessage()
                );
            }
        }
    }


    // ==========================================
    // 9. Permission Dependency
    // ==========================================

    private function creationPermissions(): PermissionRepository
    {
        if ($this->permissions === null) {

            throw new LogicException(
                'PermissionRepository is not configured.'
            );
        }

        return $this->permissions;
    }


    // ==========================================
    // 10. Media Upload Dependency
    // ==========================================

    private function uploadService(): MediaUploadService
    {
        if ($this->mediaUploads === null) {

            throw new LogicException(
                'MediaUploadService is not configured.'
            );
        }

        return $this->mediaUploads;
    }


    // ==========================================
    // 11. ตรวจสอบบัญชีปัจจุบัน
    // ==========================================

    private function requireTournamentUser(): array
    {
        $user = $this->auth->currentUser();

        if ($user === null) {

            throw new DomainException(
                'กรุณาเข้าสู่ระบบก่อน',
                401
            );
        }

        if ($user['scope'] !== 'TOURNAMENT') {

            throw new DomainException(
                'บัญชีนี้ไม่มีสิทธิ์เข้าพื้นที่โครงการ',
                403
            );
        }

        return $user;
    }
}
