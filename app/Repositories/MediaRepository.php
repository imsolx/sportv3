<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;
use DomainException;
use RuntimeException;

/**
 * หน้าที่: จัดการข้อมูลไฟล์ในตาราง media_assets
 * การทำงาน:
 * - บันทึกข้อมูลไฟล์และผู้ที่อัปโหลด
 * - ค้นหาข้อมูลไฟล์ตามบัญชีผู้อัปโหลด
 * - ค้นหาโลโก้และภาพปกตามสิทธิ์สมาชิกโครงการ
 * - รองรับ Transaction จากส่วนที่เรียกใช้งาน
 */

final class MediaRepository
{
    public function __construct(private PDO $pdo) {}


    // ==========================================
    // 1. บันทึกข้อมูลไฟล์
    // ==========================================

    /**
     * รับข้อมูลไฟล์ที่ผ่านการตรวจสอบจาก Service
     * คืน Asset ID หลังบันทึกสำเร็จ
     */
    public function create(
        string $uploadedBy,
        string $storageKey,
        string $originalName,
        string $mimeType,
        int $byteSize,
        ?string $altText = null
    ): string {

        if (!$this->validId($uploadedBy)) {

            throw new DomainException(
                'Invalid uploader ID.'
            );
        }

        if ($byteSize <= 0) {

            throw new DomainException(
                'Invalid file size.'
            );
        }

        // บันทึกเฉพาะเมื่อบัญชีผู้อัปโหลดเป็น ACTIVE
        $statement = $this->pdo->prepare(
            "INSERT INTO media_assets (
                uploaded_by,
                storage_key,
                original_name,
                mime_type,
                byte_size,
                alt_text
             )

             SELECT
                u.user_id,
                :storage_key,
                :original_name,
                :mime_type,
                :byte_size,
                :alt_text

             FROM users AS u

             WHERE u.user_id = :uploaded_by
               AND u.status = 'ACTIVE'"
        );

        $statement->execute([

            'uploaded_by' => $uploadedBy,

            'storage_key' => $storageKey,

            'original_name' => $originalName,

            'mime_type' => $mimeType,

            'byte_size' => $byteSize,

            'alt_text' => $altText,

        ]);

        if ($statement->rowCount() !== 1) {

            throw new DomainException(
                'Uploader is not available.'
            );
        }

        $assetId = $this->pdo->lastInsertId();

        if (
            $assetId === false
            || !$this->validId($assetId)
        ) {

            throw new RuntimeException(
                'Unable to retrieve asset ID.'
            );
        }

        return $assetId;
    }


    // ==========================================
    // 2. ค้นหาไฟล์ตามบัญชีผู้อัปโหลด
    // ==========================================

    /**
     * คืนข้อมูลเฉพาะไฟล์ของบัญชีที่ระบุ
     * ไม่ใช้แทนการตรวจสิทธิ์ระดับโครงการ
     */
    public function findForUploader(
        string $assetId,
        string $userId
    ): ?array {

        if (
            !$this->validId($assetId)
            || !$this->validId($userId)
        ) {

            return null;
        }

        $statement = $this->pdo->prepare(
            "SELECT
                m.asset_id,
                m.uploaded_by,
                m.storage_key,
                m.original_name,
                m.mime_type,
                m.byte_size,
                m.alt_text,
                m.created_at

             FROM media_assets AS m

             JOIN users AS u
                ON u.user_id = m.uploaded_by

             WHERE m.asset_id = :asset_id
               AND m.uploaded_by = :user_id
               AND u.status = 'ACTIVE'

             LIMIT 1"
        );

        $statement->execute([

            'asset_id' => $assetId,

            'user_id' => $userId,

        ]);

        $asset = $statement->fetch(
            PDO::FETCH_ASSOC
        );

        return $asset === false
            ? null
            : $asset;
    }


    // ==========================================
    // 3. ค้นหารูปของโครงการที่ผู้ใช้เป็นสมาชิก
    // ==========================================

    public function findTournamentImageForUser(
        string $tournamentId,
        string $userId,
        string $kind
    ): ?array {
        $assetColumn = match ($kind) {
            'logo' => 'logo_asset_id',
            'cover' => 'cover_asset_id',
            default => null,
        };

        if (
            $assetColumn === null
            || !$this->validId($tournamentId)
            || !$this->validId($userId)
        ) {
            return null;
        }

        $statement = $this->pdo->prepare(
            "SELECT m.storage_key, m.mime_type, m.byte_size
             FROM tournaments AS t
             JOIN tournament_staff AS staff
                ON staff.tournament_id = t.tournament_id
             JOIN users AS u
                ON u.user_id = staff.user_id
               AND u.scope = staff.scope
             JOIN roles AS r
                ON r.role_code = staff.role_code
               AND r.scope = staff.scope
             JOIN media_assets AS m
                ON m.asset_id = t.{$assetColumn}
             WHERE t.tournament_id = :tournament_id
               AND t.deleted_at IS NULL
               AND u.user_id = :user_id
               AND u.status = 'ACTIVE'
               AND u.scope = 'TOURNAMENT'
               AND staff.status = 'ACTIVE'
             LIMIT 1"
        );

        $statement->execute([
            'tournament_id' => $tournamentId,
            'user_id' => $userId,
        ]);

        $asset = $statement->fetch(PDO::FETCH_ASSOC);
        return $asset === false ? null : $asset;
    }


    // ==========================================
    // 4. ตรวจสอบรูปแบบ ID
    // ==========================================

    private function validId(string $id): bool
    {
        return ctype_digit($id)
            && ltrim($id, '0') !== '';
    }
}
