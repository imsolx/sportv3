<?php

declare(strict_types=1);

namespace App\Repositories;

use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * หน้าที่: จัดการข้อมูลทัวร์นาเมนท์
 * การทำงาน:
 * - อ่านโครงการตามสิทธิ์ของผู้ใช้
 * - สร้างโครงการพร้อมข้อมูล Branding
 * - บันทึก Asset, Staff และ Audit ภายใน Transaction
 */

final class TournamentRepository
{
    public function __construct(private PDO $pdo) {}


    // ==========================================
    // 1. อ่านรายการโครงการของผู้ใช้
    // ==========================================

    public function findAllForUser(
        string $userId
    ): array {

        if (!$this->validId($userId)) {
            return [];
        }

        $statement = $this->pdo->prepare(
            "SELECT
                t.tournament_id,
                t.slug,
                t.name,
                t.short_name,
                t.logo_asset_id,
                t.cover_asset_id,
                t.status,
                t.general_revision,
                t.starts_on,
                t.ends_on,
                staff.staff_id,
                staff.role_code,
                r.name_th AS role_name

             FROM tournaments AS t

             JOIN tournament_staff AS staff
                ON staff.tournament_id = t.tournament_id

             JOIN users AS u
                ON u.user_id = staff.user_id
               AND u.scope = staff.scope

             JOIN roles AS r
                ON r.role_code = staff.role_code
               AND r.scope = staff.scope

             WHERE u.user_id = :user_id
               AND u.status = 'ACTIVE'
               AND u.scope = 'TOURNAMENT'
               AND staff.status = 'ACTIVE'
               AND t.deleted_at IS NULL

             ORDER BY
                t.created_at DESC,
                t.tournament_id DESC"
        );

        $statement->execute([
            'user_id' => $userId,
        ]);

        return $statement->fetchAll();
    }


    // ==========================================
    // 2. อ่านรายละเอียดโครงการ
    // ==========================================

    public function findOneForUser(
        string $tournamentId,
        string $userId
    ): ?array {

        if (
            !$this->validId($tournamentId)
            || !$this->validId($userId)
        ) {
            return null;
        }

        $statement = $this->pdo->prepare(
            "SELECT
                t.tournament_id,
                t.slug,
                t.name,
                t.short_name,
                t.description,
                t.organizer_name,
                t.location_text,
                t.logo_asset_id,
                t.cover_asset_id,
                t.status,
                CAST(t.general_revision AS CHAR) AS general_revision,

                CAST(t.branding_revision AS CHAR) AS branding_revision,

                CAST(t.status_revision AS CHAR) AS status_revision,
                t.starts_on,
                t.ends_on,
                t.timezone_name,
                staff.staff_id,
                staff.role_code,
                r.name_th AS role_name

             FROM tournaments AS t

             JOIN tournament_staff AS staff
                ON staff.tournament_id = t.tournament_id

             JOIN users AS u
                ON u.user_id = staff.user_id
               AND u.scope = staff.scope

             JOIN roles AS r
                ON r.role_code = staff.role_code
               AND r.scope = staff.scope

             WHERE t.tournament_id = :tournament_id
               AND u.user_id = :user_id
               AND u.status = 'ACTIVE'
               AND u.scope = 'TOURNAMENT'
               AND staff.status = 'ACTIVE'
               AND t.deleted_at IS NULL

             LIMIT 1"
        );

        $statement->execute([
            'tournament_id' => $tournamentId,
            'user_id' => $userId,
        ]);

        $tournament = $statement->fetch();

        return $tournament === false
            ? null
            : $tournament;
    }


    // ==========================================
    // 3. สร้างโครงการใหม่
    // ==========================================

    /**
     * รับข้อมูลที่ผ่าน Validation จาก Service
     *
     * logo และ cover ต้องเป็น Metadata
     * ที่สร้างจาก MediaUploadService เท่านั้น
     */
    public function create(
        string $userId,
        string $name,
        ?string $description,
        ?string $organizerName,
        ?string $locationText,
        ?string $startsOn,
        ?string $endsOn,
        ?string $shortName = null,
        ?array $logo = null,
        ?array $cover = null
    ): string {

        if (!$this->validId($userId)) {

            throw new DomainException(
                'ไม่มีสิทธิ์สร้างโครงการ'
            );
        }

        if ($this->pdo->inTransaction()) {

            throw new RuntimeException(
                'Unexpected active transaction.'
            );
        }

        $this->pdo->beginTransaction();

        try {

            // ==================================
            // 3.1 ตรวจสอบสิทธิ์ภายใน Transaction
            // ==================================

            $this->assertCreationPermission(
                $userId
            );


            // ==================================
            // 3.2 บันทึกข้อมูลรูปภาพ
            // ==================================

            $mediaRepository =
                new MediaRepository(
                    $this->pdo
                );

            $logoAssetId = $this->registerImage(
                $mediaRepository,
                $userId,
                $logo,
                'logo'
            );

            $coverAssetId = $this->registerImage(
                $mediaRepository,
                $userId,
                $cover,
                'cover'
            );


            // ==================================
            // 3.3 เตรียมข้อมูลอัตโนมัติ
            // ==================================

            $slug = 'tournament-'
                . bin2hex(random_bytes(16));

            $timezoneName = 'Asia/Bangkok';


            // ==================================
            // 3.4 บันทึกโครงการ
            // ==================================

            $statement = $this->pdo->prepare(
                "INSERT INTO tournaments (
                    slug,
                    name,
                    short_name,
                    description,
                    organizer_name,
                    location_text,
                    starts_on,
                    ends_on,
                    timezone_name,
                    logo_asset_id,
                    cover_asset_id,
                    status,
                    owner_user_id,
                    scope
                 ) VALUES (
                    :slug,
                    :name,
                    :short_name,
                    :description,
                    :organizer_name,
                    :location_text,
                    :starts_on,
                    :ends_on,
                    :timezone_name,
                    :logo_asset_id,
                    :cover_asset_id,
                    'DRAFT',
                    :owner_user_id,
                    'TOURNAMENT'
                 )"
            );

            $statement->execute([

                'slug' => $slug,

                'name' => $name,

                'short_name' => $shortName,

                'description' => $description,

                'organizer_name' => $organizerName,

                'location_text' => $locationText,

                'starts_on' => $startsOn,

                'ends_on' => $endsOn,

                'timezone_name' => $timezoneName,

                'logo_asset_id' => $logoAssetId,

                'cover_asset_id' => $coverAssetId,

                'owner_user_id' => $userId,

            ]);

            $tournamentId =
                $this->pdo->lastInsertId();

            if (
                $tournamentId === false
                || !$this->validId($tournamentId)
            ) {

                throw new RuntimeException(
                    'Unable to retrieve tournament ID.'
                );
            }


            // ==================================
            // 3.5 กำหนดผู้สร้างเป็น Operation Admin
            // ==================================

            $statement = $this->pdo->prepare(
                "INSERT INTO tournament_staff (
                    tournament_id,
                    user_id,
                    role_code,
                    scope,
                    status
                 ) VALUES (
                    :tournament_id,
                    :user_id,
                    'OPERATION_ADMIN',
                    'TOURNAMENT',
                    'ACTIVE'
                 )"
            );

            $statement->execute([

                'tournament_id' => $tournamentId,

                'user_id' => $userId,

            ]);

            $staffId =
                $this->pdo->lastInsertId();

            if (
                $staffId === false
                || !$this->validId($staffId)
            ) {

                throw new RuntimeException(
                    'Unable to retrieve staff ID.'
                );
            }


            // ==================================
            // 3.6 บันทึก Audit Log
            // ==================================

            $afterJson = json_encode([

                'tournament_id' => $tournamentId,

                'slug' => $slug,

                'name' => $name,

                'short_name' => $shortName,

                'description' => $description,

                'organizer_name' => $organizerName,

                'location_text' => $locationText,

                'starts_on' => $startsOn,

                'ends_on' => $endsOn,

                'timezone_name' => $timezoneName,

                'logo_asset_id' => $logoAssetId,

                'cover_asset_id' => $coverAssetId,

                'status' => 'DRAFT',

                'scope' => 'TOURNAMENT',

                'owner_user_id' => $userId,

                'owner_staff_id' => $staffId,

                'owner_role_code' => 'OPERATION_ADMIN',

                'owner_staff_status' => 'ACTIVE',

            ], JSON_THROW_ON_ERROR
                | JSON_UNESCAPED_UNICODE);

            $statement = $this->pdo->prepare(
                "INSERT INTO audit_logs (
                    actor_user_id,
                    tournament_id,
                    action_code,
                    entity_table,
                    entity_key,
                    after_json
                 ) VALUES (
                    :actor_user_id,
                    :tournament_id,
                    'tournament.created',
                    'tournaments',
                    :entity_key,
                    :after_json
                 )"
            );

            $statement->execute([

                'actor_user_id' => $userId,

                'tournament_id' => $tournamentId,

                'entity_key' => $tournamentId,

                'after_json' => $afterJson,

            ]);


            // ==================================
            // 3.7 Commit ข้อมูลทั้งหมด
            // ==================================

            $this->pdo->commit();

            return $tournamentId;
        } catch (Throwable $exception) {

            if ($this->pdo->inTransaction()) {

                $this->pdo->rollBack();
            }

            throw $exception;
        }
    }


    // ==========================================
    // 4. บันทึก Metadata ของรูปภาพ
    // ==========================================

    /**
     * สร้าง Asset ใหม่จาก Metadata ของไฟล์
     * ไม่รับ Asset ID จากแบบฟอร์มโดยตรง
     */
    private function registerImage(
        MediaRepository $mediaRepository,
        string $userId,
        ?array $image,
        string $kind
    ): ?string {

        // รองรับกรณีไม่ได้อัปโหลดรูปภาพ
        if ($image === null) {
            return null;
        }

        $storageKey = $image['storage_key'] ?? null;

        $originalName = $image['original_name'] ?? null;

        $mimeType = $image['mime_type'] ?? null;

        $byteSize = $image['byte_size'] ?? null;

        $altText = $image['alt_text'] ?? null;

        // ตรวจสอบโครงสร้าง Metadata
        if (
            !is_string($storageKey)
            || !is_string($originalName)
            || $originalName === ''
            || !is_string($mimeType)
            || !is_int($byteSize)
            || $byteSize <= 0
            || ($altText !== null && !is_string($altText))
        ) {

            throw new RuntimeException(
                'Invalid image metadata.'
            );
        }

        // ตรวจสอบประเภทภาพและขนาด
        $maxBytes = match ($kind) {

            'logo' => 2 * 1024 * 1024,

            'cover' => 5 * 1024 * 1024,

            default => throw new RuntimeException(
                'Invalid image category.'
            ),
        };

        if ($byteSize > $maxBytes) {

            throw new RuntimeException(
                'Image size exceeds the limit.'
            );
        }

        // ตรวจสอบ MIME ให้ตรงกับนามสกุล
        $extension = match ($mimeType) {

            'image/jpeg' => 'jpg',

            'image/png' => 'png',

            'image/webp' => 'webp',

            default => throw new RuntimeException(
                'Invalid image MIME type.'
            ),
        };

        // ตรวจสอบ Storage Key ที่ Backend สร้าง
        $pattern = '/\Atournaments\/'
            . $kind
            . '-[a-f0-9]{32}\.'
            . $extension
            . '\z/';

        if (
            preg_match(
                $pattern,
                $storageKey
            ) !== 1
        ) {

            throw new RuntimeException(
                'Invalid image storage key.'
            );
        }

        return $mediaRepository->create(

            $userId,

            $storageKey,

            $originalName,

            $mimeType,

            $byteSize,

            $altText

        );
    }


    // ==========================================
    // 5. ตรวจสอบสิทธิ์สร้างโครงการ
    // ==========================================

    private function assertCreationPermission(
        string $userId
    ): void {

        $statement = $this->pdo->prepare(
            "SELECT u.user_id

             FROM users AS u

             JOIN role_permissions AS rp
                ON rp.scope = u.scope
               AND rp.role_code = 'OPERATION_ADMIN'
               AND rp.permission_code = 'tournament.create'

             WHERE u.user_id = :user_id
               AND u.scope = 'TOURNAMENT'
               AND u.status = 'ACTIVE'
               AND u.can_create_tournament = 1

             FOR UPDATE"
        );

        $statement->execute([
            'user_id' => $userId,
        ]);

        if ($statement->fetchColumn() === false) {

            throw new DomainException(
                'ไม่มีสิทธิ์สร้างโครงการ'
            );
        }
    }


    // ==========================================
    // 6. ตรวจสอบรูปแบบ ID
    // ==========================================

    private function validId(string $id): bool
    {
        return ctype_digit($id)
            && ltrim($id, '0') !== '';
    }
}
