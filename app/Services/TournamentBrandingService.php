<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\TournamentBrandingRepository;
use DomainException;
use Throwable;

/**
 * หน้าที่: จัดการภาพลักษณ์ทัวร์นาเมนท์
 *
 * การทำงาน:
 * - ตรวจสอบสิทธิ์และสถานะโครงการ
 * - ตรวจสอบ Branding Revision
 * - รับคำสั่งเปลี่ยนหรือนำรูปภาพออก
 * - เรียกใช้ MediaUploadService เดิม
 * - ส่งข้อมูลไปยัง Branding Repository
 * - จัดการไฟล์เมื่อเกิดข้อผิดพลาด
 */

final class TournamentBrandingService
{
    public function __construct(
        private AuthService $auth,
        private TournamentManagementService $management,
        private TournamentBrandingRepository $branding,
        private MediaUploadService $mediaUploads
    ) {}


    // ==========================================
    // 1. อ่านข้อมูลภาพลักษณ์ของโครงการ
    // ==========================================

    public function getForCurrentUser(
        string $tournamentId
    ): array {

        return $this->management
            ->getForCurrentUser($tournamentId);
    }

    public function deleteForCurrentUser(string $tournamentId, array $input): void
    {
        $this->management->deleteForCurrentUser($tournamentId, $input);
    }


    // ==========================================
    // 2. แก้ไขภาพลักษณ์ทัวร์นาเมนท์
    // ==========================================

    public function updateBrandingForCurrentUser(
        string $tournamentId,
        array $input,
        array $files = []
    ): bool {
        return $this->save($tournamentId, $input, $files);
    }

    public function updateTournamentForCurrentUser(
        string $tournamentId,
        array $input,
        array $files
    ): bool {
        return $this->save(
            $tournamentId,
            $input,
            $files,
            fn (): bool => $this->management->updateGeneralForCurrentUser($tournamentId, $input, true)
        );
    }

    private function save(
        string $tournamentId,
        array $input,
        array $files,
        ?callable $updateGeneral = null
    ): bool {

        $user = $this->auth->currentUser();

        if ($user === null) {

            throw new DomainException(
                'กรุณาเข้าสู่ระบบ',
                401
            );
        }

        // ใช้ระบบตรวจสิทธิ์เดิม
        $tournament = $this->management
            ->getForCurrentUser($tournamentId);

        $userId = (string) $user['user_id'];

        $id = (string) $tournament['tournament_id'];

        if ($tournament['status'] !== 'DRAFT') {

            throw new DomainException(
                'สามารถแก้ไขภาพลักษณ์ได้เฉพาะฉบับร่าง',
                409
            );
        }


        // ======================================
        // 3. ตรวจสอบ Revision
        // ======================================

        $expectedRevision = $this->validateRevision(
            $input['branding_revision'] ?? null
        );


        // ======================================
        // 4. รับคำสั่งนำรูปภาพออก
        // ======================================

        $removeLogo = $this->readRemoveFlag(
            $input,
            'remove_logo'
        );

        $removeCover = $this->readRemoveFlag(
            $input,
            'remove_cover'
        );


        // ======================================
        // 5. รับค่าการยืนยันรูปภาพ
        // ======================================

        $logoAcknowledged =
            ($input['logo_acknowledged'] ?? null)
            === '1';

        $coverAcknowledged =
            ($input['cover_acknowledged'] ?? null)
            === '1';


        // ======================================
        // 6. เตรียมไฟล์สำหรับอัปโหลด
        // ======================================

        $logoFile = $this->getUploadFile(
            $files,
            'logo'
        );

        $coverFile = $this->getUploadFile(
            $files,
            'cover'
        );

        // ไม่อนุญาตให้เปลี่ยนและนำรูปเดียวกัน
        // ออกพร้อมกัน
        if (
            ($logoFile !== null && $removeLogo)
            || ($coverFile !== null && $removeCover)
        ) {

            throw new DomainException(
                'ไม่สามารถเปลี่ยนและนำรูปภาพเดียวกัน'
                    . 'ออกพร้อมกันได้',
                422
            );
        }


        // ======================================
        // 7. อัปโหลดและบันทึกข้อมูล
        // ======================================

        $storedKeys = [];

        $repositoryStarted = false;

        try {

            // ตรวจสอบและจัดเก็บโลโก้
            $logo = $this->mediaUploads
                ->storeTournamentImage(

                    $logoFile,

                    'logo',

                    $logoAcknowledged

                );

            if ($logo !== null) {

                $storedKeys[] = $logo['storage_key'];
            }


            // ตรวจสอบและจัดเก็บภาพปก
            $cover = $this->mediaUploads
                ->storeTournamentImage(

                    $coverFile,

                    'cover',

                    $coverAcknowledged

                );

            if ($cover !== null) {

                $storedKeys[] = $cover['storage_key'];
            }


            // ==================================
            // 8. บันทึกข้อมูลผ่าน Repository
            // ==================================

            $repositoryStarted = true;

            return $this->branding
                ->updateBranding(

                    $id,

                    $userId,

                    $expectedRevision,

                    $logo,

                    $cover,

                    $removeLogo,

                    $removeCover,
                    $updateGeneral

                );
        } catch (DomainException $exception) {

            // ข้อผิดพลาดจากกฎของระบบ
            // เช่น Validation, Permission หรือ Conflict
            // Repository ปัจจุบันจะ Rollback ก่อนส่งออกมา

            $this->cleanupStoredImages(
                $storedKeys
            );

            throw $exception;
        } catch (Throwable $exception) {

            if (!$repositoryStarted) {

                // ยังไม่เริ่มบันทึกฐานข้อมูล
                // สามารถลบไฟล์ใหม่ได้อย่างปลอดภัย

                $this->cleanupStoredImages(
                    $storedKeys
                );
            } elseif ($storedKeys !== []) {

                // หากเกิดข้อผิดพลาดที่ไม่ทราบผล Commit
                // เก็บไฟล์ไว้ก่อนเพื่อป้องกันข้อมูลเสียหาย

                error_log(

                    '[Sport V3 Branding Reconciliation] '

                        . 'Tournament: ' . $id

                        . ' | Storage keys: '

                        . implode(', ', $storedKeys)

                );
            }

            throw $exception;
        }
    }


    // ==========================================
    // 9. ตรวจสอบ Revision
    // ==========================================

    private function validateRevision(
        mixed $value
    ): string {

        if (
            !is_string($value)

            || preg_match(
                '/\A[1-9][0-9]{0,19}\z/',
                $value
            ) !== 1

            || (
                strlen($value) === 20

                && strcmp(
                    $value,
                    '18446744073709551615'
                ) > 0
            )
        ) {

            throw new DomainException(
                'หมายเลขเวอร์ชันภาพลักษณ์ไม่ถูกต้อง',
                422
            );
        }

        return $value;
    }


    // ==========================================
    // 10. ตรวจสอบคำสั่งนำรูปออก
    // ==========================================

    private function readRemoveFlag(
        array $input,
        string $field
    ): bool {

        // ไม่ส่ง Checkbox มา หมายถึงไม่ต้องการนำออก
        if (!array_key_exists($field, $input)) {

            return false;
        }

        // รับเฉพาะค่าที่กำหนดไว้ในฟอร์ม
        if ($input[$field] !== '1') {

            throw new DomainException(
                'คำสั่งนำรูปภาพออกไม่ถูกต้อง',
                422
            );
        }

        return true;
    }


    // ==========================================
    // 11. ตรวจสอบข้อมูลไฟล์จาก HTTP Request
    // ==========================================

    private function getUploadFile(
        array $files,
        string $field
    ): ?array {

        $file = $files[$field] ?? null;

        if ($file === null) {

            return null;
        }

        if (
            !is_array($file)

            || !isset($file['error'])

            || !is_int($file['error'])
        ) {

            throw new DomainException(
                'ข้อมูลไฟล์รูปภาพไม่ถูกต้อง',
                422
            );
        }

        if ($file['error'] === UPLOAD_ERR_NO_FILE) {

            return null;
        }

        return $file;
    }


    // ==========================================
    // 12. ลบไฟล์ใหม่เมื่อบันทึกไม่สำเร็จ
    // ==========================================

    private function cleanupStoredImages(
        array $storageKeys
    ): void {

        foreach ($storageKeys as $storageKey) {

            try {

                $this->mediaUploads
                    ->discardStoredImage(
                        $storageKey
                    );
            } catch (Throwable $exception) {

                // ไม่ให้ Cleanup Error
                // กลบข้อผิดพลาดหลักของระบบ

                error_log(

                    '[Sport V3 Branding Cleanup] '

                        . $storageKey

                        . ' | '

                        . $exception->getMessage()

                );
            }
        }
    }
}
