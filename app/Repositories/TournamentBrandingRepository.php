<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;
use Throwable;
use DomainException;
use RuntimeException;

/**
 * หน้าที่: จัดการข้อมูลภาพลักษณ์ทัวร์นาเมนท์
 *
 * การทำงาน:
 * - ตรวจสอบสิทธิ์และ Branding Revision
 * - ลงทะเบียน Media Asset ใหม่
 * - เปลี่ยนหรือนำรูปภาพออก
 * - บันทึก Audit Log ภายใน Transaction
 */

final class TournamentBrandingRepository
{
    public function __construct(
        private PDO $pdo
    ) {}


    // ==========================================
    // 1. Update Tournament Branding
    // ==========================================

    public function updateBranding(
        string $tournamentId,
        string $userId,
        string $expectedRevision,
        ?array $logo,
        ?array $cover,
        bool $removeLogo,
        bool $removeCover,
        ?callable $updateGeneral = null
    ): bool {

        if (
            !$this->validId($tournamentId)
            || !$this->validId($userId)
        ) {
            throw new DomainException(
                'ข้อมูลอ้างอิงโครงการไม่ถูกต้อง',
                404
            );
        }

        if (!$this->validId($expectedRevision)) {
            throw new DomainException(
                'หมายเลขเวอร์ชันข้อมูลไม่ถูกต้อง',
                422
            );
        }

        // ไม่อนุญาตให้เปลี่ยนและลบรูปเดียวกันพร้อมกัน
        if (
            ($logo !== null && $removeLogo)
            || ($cover !== null && $removeCover)
        ) {
            throw new DomainException(
                'คำสั่งจัดการรูปภาพไม่ถูกต้อง',
                422
            );
        }

        if ($this->pdo->inTransaction()) {
            throw new RuntimeException(
                'Unexpected active transaction.'
            );
        }

        $this->pdo->beginTransaction();

        try {

            // ตรวจสอบสิทธิ์พร้อมล็อกข้อมูล
            $current = $this->findEditableForUpdate(
                $tournamentId,
                $userId
            );

            if ($current === null) {
                throw new DomainException(
                    'คุณไม่มีสิทธิ์จัดการทัวร์นาเมนท์นี้',
                    403
                );
            }

            // ใช้นโยบายเดียวกับการแก้ไขข้อมูลทั่วไป
            if ($current['status'] !== 'DRAFT') {
                throw new DomainException(
                    'สามารถแก้ไขภาพลักษณ์ได้เฉพาะฉบับร่าง',
                    409
                );
            }

            if (
                (string) $current['branding_revision']
                !== $expectedRevision
            ) {
                throw new DomainException(
                    'ข้อมูลภาพลักษณ์มีการเปลี่ยนแปลง '
                        . 'กรุณาโหลดข้อมูลล่าสุด',
                    409
                );
            }


            // บันทึกข้อมูลทั่วไปภายใน Transaction เดียวกับรูปภาพ
            $generalChanged = $updateGeneral !== null && $updateGeneral();

            // ==================================
            // 2. Before Snapshot
            // ==================================

            $before = [

                'logo_asset_id' =>
                $current['logo_asset_id'] === null
                    ? null
                    : (string) $current['logo_asset_id'],

                'cover_asset_id' =>
                $current['cover_asset_id'] === null
                    ? null
                    : (string) $current['cover_asset_id'],

            ];

            $after = $before;


            // ==================================
            // 3. Resolve Logo
            // ==================================

            if ($removeLogo) {

                $after['logo_asset_id'] = null;
            } elseif ($logo !== null) {

                $after['logo_asset_id'] =
                    $this->registerAsset(
                        $userId,
                        'logo',
                        $logo
                    );
            }


            // ==================================
            // 4. Resolve Cover
            // ==================================

            if ($removeCover) {

                $after['cover_asset_id'] = null;
            } elseif ($cover !== null) {

                $after['cover_asset_id'] =
                    $this->registerAsset(
                        $userId,
                        'cover',
                        $cover
                    );
            }


            // ==================================
            // 5. Detect Changes
            // ==================================

            if ($before === $after) {

                $this->pdo->commit();

                return $generalChanged;
            }


            // ==================================
            // 6. Update Tournament
            // ==================================

            $statement = $this->pdo->prepare(

                "UPDATE tournaments

                 SET
                    logo_asset_id = :logo_asset_id,
                    cover_asset_id = :cover_asset_id,
                    branding_revision =
                        branding_revision + 1,
                    updated_at = CURRENT_TIMESTAMP

                 WHERE tournament_id = :tournament_id
                   AND status = 'DRAFT'
                   AND branding_revision = :revision"

            );

            $statement->execute([

                'logo_asset_id' =>
                $after['logo_asset_id'],

                'cover_asset_id' =>
                $after['cover_asset_id'],

                'tournament_id' => $tournamentId,

                'revision' => $expectedRevision,

            ]);

            if ($statement->rowCount() !== 1) {
                throw new RuntimeException(
                    'Unable to update tournament branding.'
                );
            }


            // ==================================
            // 7. Audit Log
            // ==================================

            $this->writeAuditLog(
                $tournamentId,
                $userId,
                $before,
                $after
            );

            $this->pdo->commit();

            return true;
        } catch (Throwable $exception) {

            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $exception;
        }
    }


    // ==========================================
    // 8. Authorization & Row Lock
    // ==========================================

    private function findEditableForUpdate(
        string $tournamentId,
        string $userId
    ): ?array {

        $statement = $this->pdo->prepare(

            "SELECT

                t.tournament_id,
                t.logo_asset_id,
                t.cover_asset_id,
                t.status,
                t.branding_revision

             FROM tournaments AS t

             JOIN tournament_staff AS staff
                ON staff.tournament_id = t.tournament_id

             JOIN users AS u
                ON u.user_id = staff.user_id
               AND u.scope = staff.scope

             JOIN role_permissions AS rp
                ON rp.role_code = staff.role_code
               AND rp.scope = staff.scope

             WHERE t.tournament_id = :tournament_id
               AND u.user_id = :user_id
               AND u.scope = 'TOURNAMENT'
               AND u.status = 'ACTIVE'
               AND staff.status = 'ACTIVE'
               AND rp.permission_code = 'tournament.manage'

             LIMIT 1
             FOR UPDATE"

        );

        $statement->execute([

            'tournament_id' => $tournamentId,

            'user_id' => $userId,

        ]);

        $result = $statement->fetch(
            PDO::FETCH_ASSOC
        );

        return $result === false
            ? null
            : $result;
    }


    // ==========================================
    // 9. Register New Media Asset
    // ==========================================

    private function registerAsset(
        string $userId,
        string $kind,
        array $asset
    ): string {

        // Metadata ต้องมาจาก MediaUploadService
        // ไม่ใช่ข้อมูลที่ผู้ใช้ส่งจาก POST โดยตรง

        $storageKey = $asset['storage_key'] ?? null;

        $originalName = $asset['original_name'] ?? null;

        $mimeType = $asset['mime_type'] ?? null;

        $byteSize = $asset['byte_size'] ?? null;

        $extension = match ($mimeType) {

            'image/jpeg' => 'jpg',

            'image/png' => 'png',

            'image/webp' => 'webp',

            default => null,
        };

        $maxBytes = match ($kind) {

            'logo' => 2 * 1024 * 1024,

            'cover' => 5 * 1024 * 1024,

            default => throw new RuntimeException(
                'Invalid media kind.'
            ),
        };

        if (
            $extension === null
            || !is_string($storageKey)
            || preg_match(
                '#\Atournaments/'
                    . $kind
                    . '-[a-f0-9]{32}\.'
                    . $extension
                    . '\z#',
                $storageKey
            ) !== 1
            || !is_string($originalName)
            || $originalName === ''
            || preg_match('//u', $originalName) !== 1
            || preg_match_all('/./us', $originalName) > 255
            || preg_match(
                '/[\x00-\x1F\x7F-\x9F]/u',
                $originalName
            ) === 1
            || !is_int($byteSize)
            || $byteSize < 1
            || $byteSize > $maxBytes
        ) {
            throw new DomainException(
                'ข้อมูลรูปภาพไม่ถูกต้อง',
                422
            );
        }

        $statement = $this->pdo->prepare(

            "INSERT INTO media_assets (

                uploaded_by,
                storage_key,
                original_name,
                mime_type,
                byte_size,
                alt_text

             ) VALUES (

                :uploaded_by,
                :storage_key,
                :original_name,
                :mime_type,
                :byte_size,
                NULL

             )"

        );

        $statement->execute([

            'uploaded_by' => $userId,

            'storage_key' => $storageKey,

            'original_name' => $originalName,

            'mime_type' => $mimeType,

            'byte_size' => $byteSize,

        ]);

        if ($statement->rowCount() !== 1) {
            throw new RuntimeException(
                'Unable to register media asset.'
            );
        }

        $assetId = $this->pdo->lastInsertId();

        if (!$this->validId($assetId)) {
            throw new RuntimeException(
                'Invalid generated media asset ID.'
            );
        }

        return $assetId;
    }


    // ==========================================
    // 10. Branding Audit Log
    // ==========================================

    private function writeAuditLog(
        string $tournamentId,
        string $userId,
        array $before,
        array $after
    ): void {

        $jsonOptions =
            JSON_THROW_ON_ERROR
            | JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES;

        $statement = $this->pdo->prepare(

            "INSERT INTO audit_logs (

                actor_user_id,
                tournament_id,
                action_code,
                entity_table,
                entity_key,
                before_json,
                after_json

             ) VALUES (

                :actor_user_id,
                :tournament_id,
                :action_code,
                :entity_table,
                :entity_key,
                :before_json,
                :after_json

             )"

        );

        $statement->execute([

            'actor_user_id' => $userId,

            'tournament_id' => $tournamentId,

            'action_code' => 'tournament.branding.updated',

            'entity_table' => 'tournaments',

            'entity_key' => $tournamentId,

            'before_json' => json_encode(
                $before,
                $jsonOptions
            ),

            'after_json' => json_encode(
                $after,
                $jsonOptions
            ),

        ]);

        if ($statement->rowCount() !== 1) {
            throw new RuntimeException(
                'Unable to write branding audit log.'
            );
        }
    }


    // ==========================================
    // 11. Validate Unsigned BIGINT
    // ==========================================

    private function validId(string $value): bool
    {
        return preg_match(
            '/\A[1-9][0-9]{0,19}\z/',
            $value
        ) === 1

            && (
                strlen($value) < 20

                || strcmp(
                    $value,
                    '18446744073709551615'
                ) <= 0
            );
    }
}
