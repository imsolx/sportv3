<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\TournamentPrRepository;
use App\Repositories\TournamentPrMediaRepository;
use App\Repositories\TournamentPrWriteRepository;
use PDO;
use DomainException;
use RuntimeException;
use Throwable;

/**
 * หน้าที่: ควบคุมการจัดการรูปภาพประกอบข่าว
 *
 * - ตรวจสอบ Session และ Permission
 * - ตรวจสอบสถานะข่าวและทัวร์นาเมนท์
 * - อัปโหลดรูปภาพ
 * - จัดลำดับและนำภาพออกจากข่าว
 * - ตรวจสอบ Concurrency Token
 * - ควบคุม Transaction และ File Cleanup
 * - อ่านภาพจาก Private Storage
 */
final class TournamentPrMediaService
{
    private const EDITABLE_STATUSES = [
        'DRAFT',
        'PUBLISHED',
        'ONGOING',
        'COMPLETED',
    ];

    public function __construct(
        private PDO $pdo,
        private AuthService $auth,
        private TournamentPrRepository $posts,
        private TournamentPrMediaRepository $media,
        private MediaUploadService $uploads,
        private string $storageRoot
    ) {}


    // ==========================================
    // 1. อัปโหลดภาพประกอบข่าว
    // ==========================================

    public function uploadForCurrentUser(
        string $tournamentId,
        string $postId,
        array $input,
        mixed $file
    ): array {

        $context = $this->getAuthorizedContext(
            $tournamentId
        );

        $this->assertId($postId);

        $version =
            TournamentPrWriteService::validateExpectedUpdatedAt(
                $input['expected_updated_at'] ?? null
            );

        $this->assertEditablePost(
            $context,
            $postId,
            $version
        );


        // ตรวจคำอธิบายภาพ

        $caption = self::validateOptionalText(
            $input['caption'] ?? null
        );

        $altText = self::validateOptionalText(
            $input['alt_text'] ?? null
        );


        // ตรวจจำนวนภาพเบื้องต้นก่อนอัปโหลด

        $images = $this->posts->listPostMedia(
            $tournamentId,
            $postId
        );

        if (
            count($images)
            >= TournamentPrMediaRepository::MAX_IMAGES
        ) {

            throw new DomainException(
                'ข่าวหนึ่งรายการมีรูปภาพได้สูงสุด 8 ภาพ',
                409
            );
        }


        if (!is_array($file)) {

            throw new DomainException(
                'กรุณาเลือกรูปภาพ',
                422
            );
        }


        // ไม่อนุญาต Nested Transaction

        if ($this->pdo->inTransaction()) {

            throw new RuntimeException(
                'Unexpected active PR media transaction.'
            );
        }


        // จัดเก็บภาพผ่าน Upload Service เดิม

        $asset = $this->uploads->storeNewsImage(
            $file
        );

        if ($asset === null) {

            throw new DomainException(
                'กรุณาเลือกรูปภาพ',
                422
            );
        }

        $asset['alt_text'] = $altText;
        $asset['caption'] = $caption;

        $storageKey = $asset['storage_key'];


        // บันทึก Asset และความสัมพันธ์ใน Transaction

        return $this->transaction(

            function () use (
                $context,
                $tournamentId,
                $postId,
                $version,
                $asset
            ): array {

                // ตรวจ Session ซ้ำหลังประมวลผลภาพ

                $current =
                    $this->getAuthorizedContext(
                        $tournamentId
                    );

                if (
                    $current['user_id']
                    !== $context['user_id']

                    || $current['staff_id']
                    !== $context['staff_id']
                ) {

                    throw new DomainException(
                        'สิทธิ์ผู้ใช้งานมีการเปลี่ยนแปลง',
                        403
                    );
                }


                // Repository ตรวจ Permission,
                // จำนวนภาพ และ Version ซ้ำภายใน Transaction

                return $this->recordMutation(
                    $tournamentId,
                    $current['user_id'],
                    $postId,
                    $version,
                    'tournament.pr.media.attach',

                    fn(): array => [
                        'asset_id' => $this->media->attachImage(
                            $tournamentId,
                            $current['user_id'],
                            $postId,
                            $version,
                            $asset
                        ),
                        'changed' => true,
                    ]
                );
            },

            $storageKey
        );
    }


    // ==========================================
    // 2. จัดลำดับรูปภาพ
    // ==========================================

    public function reorderForCurrentUser(
        string $tournamentId,
        string $postId,
        array $input
    ): array {

        $context = $this->getAuthorizedContext(
            $tournamentId
        );

        $this->assertId($postId);

        $version =
            TournamentPrWriteService::validateExpectedUpdatedAt(
                $input['expected_updated_at'] ?? null
            );

        $this->assertEditablePost(
            $context,
            $postId,
            $version
        );


        $orderedIds = self::validateImageOrder(
            $input['asset_ids'] ?? null
        );


        return $this->transaction(

            fn(): array => $this->recordMutation(
                $tournamentId,
                $context['user_id'],
                $postId,
                $version,
                'tournament.pr.media.reorder',

                fn(): array => [
                    'changed' => $this->media->reorderImages(
                        $tournamentId,
                        $context['user_id'],
                        $postId,
                        $version,
                        $orderedIds
                    ),
                ]
            )
        );
    }


    // ==========================================
    // 3. นำรูปภาพออกจากข่าว
    // ==========================================

    public function removeForCurrentUser(
        string $tournamentId,
        string $postId,
        array $input
    ): array {

        $context = $this->getAuthorizedContext(
            $tournamentId
        );

        $this->assertId($postId);

        $assetId = $input['asset_id'] ?? null;

        $this->assertId($assetId);


        $version =
            TournamentPrWriteService::validateExpectedUpdatedAt(
                $input['expected_updated_at'] ?? null
            );

        $this->assertEditablePost(
            $context,
            $postId,
            $version
        );


        // ลบเฉพาะความสัมพันธ์ของภาพกับข่าว
        // ไม่ลบไฟล์จริงหรือ media_assets

        return $this->transaction(

            fn(): array => $this->recordMutation(
                $tournamentId,
                $context['user_id'],
                $postId,
                $version,
                'tournament.pr.media.remove',

                fn(): array => [
                    'changed' => $this->media->removeImage(
                        $tournamentId,
                        $context['user_id'],
                        $postId,
                        $assetId,
                        $version
                    ),
                ]
            )
        );
    }


    // ==========================================
    // 4. Admin Preview
    // ==========================================

    public function previewForCurrentUser(
        string $tournamentId,
        string $postId,
        string $assetId
    ): ?array {

        try {

            $context = $this->getAuthorizedContext(
                $tournamentId
            );

            $this->assertId($postId);

            $this->assertId($assetId);
        } catch (DomainException $exception) {

            // ไม่เปิดเผยว่าภาพมีอยู่จริงหรือไม่
            // เมื่อไม่มีสิทธิ์เข้าถึง

            return null;
        }


        // ตรวจสิทธิ์และความสัมพันธ์ของภาพกับข่าว

        $asset = $this->media->findPreviewForUser(

            $tournamentId,

            $context['user_id'],

            $postId,

            $assetId
        );

        if ($asset === null) {
            return null;
        }


        // ตรวจตำแหน่งไฟล์ก่อนอ่านข้อมูลจริง

        if (!$this->isSafeNewsImage($asset)) {
            return null;
        }


        // ใช้ตัวอ่านไฟล์เดิม
        // ซึ่งตรวจ MIME และขนาดไฟล์จริง
        //
        // post-cover เป็นชนิดการอ่านไฟล์ภายใน
        // ไม่ได้เรียก Public HTTP Endpoint

        $reader = new PublicMediaService(
            $this->storageRoot
        );

        return $reader->read(
            'post-cover',
            $asset
        );
    }


    // ==========================================
    // 5. Authentication และ Authorization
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


        if (
            ($user['scope'] ?? null)
            !== 'TOURNAMENT'
        ) {

            throw new DomainException(
                'บัญชีนี้ไม่มีสิทธิ์จัดการรูปภาพข่าว',
                403
            );
        }

        $this->assertId($tournamentId);

        $userId = (string) $user['user_id'];


        // ตรวจสมาชิกและ Permission จริง

        $context = $this->posts->findContext(

            $tournamentId,

            $userId
        );

        if ($context === null) {

            throw new DomainException(
                'คุณไม่มีสิทธิ์จัดการข่าวสารของโครงการนี้',
                403
            );
        }


        return [

            'tournament_id' =>
            (string) $context['tournament_id'],

            'user_id' => $userId,

            'staff_id' =>
            (string) $context['staff_id'],

            'role_code' =>
            (string) $context['role_code'],

            'tournament_status' =>
            (string) $context['status'],

        ];
    }


    // ==========================================
    // 6. ตรวจสอบสถานะข่าวก่อนแก้ไข
    // ==========================================

    private function assertEditablePost(
        array $context,
        string $postId,
        string $version
    ): void {

        if (!in_array(

            $context['tournament_status'],

            self::EDITABLE_STATUSES,

            true

        )) {

            throw new DomainException(
                'ไม่สามารถแก้ไขรูปภาพ'
                    . 'ในสถานะโครงการปัจจุบัน',
                409
            );
        }


        $post = $this->posts->findPost(

            $context['tournament_id'],

            $postId
        );

        if ($post === null) {

            throw new DomainException(
                'ไม่พบข่าวสารที่ต้องการ',
                404
            );
        }


        if ($post['status'] !== 'DRAFT') {

            throw new DomainException(
                'จัดการรูปภาพได้เฉพาะข่าวฉบับร่าง',
                409
            );
        }


        if (
            (string) $post['updated_at']
            !== $version
        ) {

            throw new DomainException(
                'ข้อมูลข่าวมีการเปลี่ยนแปลง '
                    . 'กรุณาโหลดข้อมูลล่าสุด',
                409
            );
        }
    }

    // ==========================================
    // 6.1 Media Mutation & Audit Log
    // ==========================================

    private function recordMutation(
        string $tournamentId,
        string $userId,
        string $postId,
        string $version,
        string $action,
        callable $operation
    ): array {

        if (!$this->pdo->inTransaction()) {
            throw new RuntimeException(
                'PR media mutation requires an active transaction.'
            );
        }

        // ใช้ Draft Lock จาก Write Repository เดิม

        $drafts = new TournamentPrWriteRepository(
            $this->pdo
        );

        $drafts->lockDraftForUpdate(
            $tournamentId,
            $postId,
            $userId,
            $version
        );

        // อ่านข้อมูลก่อนแก้ไข

        $before = $this->mediaSnapshot(
            $tournamentId,
            $postId
        );

        $result = $operation();

        // ไม่สร้าง Audit Log หากข้อมูลไม่เปลี่ยน

        if ($result['changed'] === false) {
            $result['updated_at'] = $version;
            return $result;
        }

        // อ่าน Version ใหม่

        $statement = $this->pdo->prepare(

            "SELECT updated_at
             FROM pr_posts
             WHERE tournament_id = :tournament_id
               AND post_id = :post_id
             FOR UPDATE"
        );

        $statement->execute([
            'tournament_id' => $tournamentId,
            'post_id' => $postId,
        ]);

        $updatedAt = $statement->fetchColumn();

        if (
            !is_string($updatedAt)
            || strcmp($updatedAt, $version) <= 0
        ) {

            throw new RuntimeException(
                'PR media version was not advanced.'
            );
        }

        // อ่านข้อมูลหลังแก้ไข

        $after = $this->mediaSnapshot(
            $tournamentId,
            $postId
        );

        // บันทึก Audit Log ใน Transaction เดียวกัน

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
                'pr_posts',
                :entity_key,
                :before_json,
                :after_json
            )"
        );

        $statement->execute([

            'actor_user_id' => $userId,

            'tournament_id' => $tournamentId,

            'action_code' => $action,

            'entity_key' => $postId,

            'before_json' => json_encode(
                [
                    'updated_at' => $version,
                    'media' => $before,
                ],
                JSON_UNESCAPED_UNICODE
                    | JSON_THROW_ON_ERROR
            ),

            'after_json' => json_encode(
                [
                    'updated_at' => $updatedAt,
                    'media' => $after,
                ],
                JSON_UNESCAPED_UNICODE
                    | JSON_THROW_ON_ERROR
            ),

        ]);

        if ($statement->rowCount() !== 1) {

            throw new RuntimeException(
                'Unable to write PR media audit log.'
            );
        }

        $result['updated_at'] = $updatedAt;

        return $result;
    }


    // ==========================================
    // 6.2 Media Snapshot
    // ==========================================

    private function mediaSnapshot(
        string $tournamentId,
        string $postId
    ): array {

        $statement = $this->pdo->prepare(

            "SELECT
                pm.asset_id,
                pm.sort_order,
                pm.caption,
                a.original_name,
                a.alt_text,
                a.mime_type,
                a.byte_size

             FROM pr_post_media AS pm

             JOIN media_assets AS a
                ON a.asset_id = pm.asset_id

             WHERE pm.tournament_id = :tournament_id
               AND pm.post_id = :post_id

             ORDER BY pm.sort_order, pm.asset_id

             FOR UPDATE"
        );

        $statement->execute([
            'tournament_id' => $tournamentId,
            'post_id' => $postId,
        ]);

        return $statement->fetchAll(
            PDO::FETCH_ASSOC
        );
    }


    // ==========================================
    // 7. Transaction และ File Cleanup
    // ==========================================

    private function transaction(
        callable $operation,
        ?string $newStorageKey = null
    ): mixed {

        if ($this->pdo->inTransaction()) {

            throw new RuntimeException(
                'Unexpected nested PR media transaction.'
            );
        }

        $started = false;

        $commitAttempted = false;

        try {

            if (!$this->pdo->beginTransaction()) {

                throw new RuntimeException(
                    'Unable to begin PR media transaction.'
                );
            }

            $started = true;


            $result = $operation();


            // หลังเริ่ม Commit ต้องระวังผลลัพธ์ไม่แน่นอน

            $commitAttempted = true;

            if (!$this->pdo->commit()) {

                throw new RuntimeException(
                    'Unable to commit PR media transaction.'
                );
            }

            return $result;
        } catch (Throwable $exception) {

            $rollbackConfirmed = false;

            // หากยังไม่ได้เริ่ม Transaction
            // ยังไม่มีการเรียก Write Operation

            if (!$started) {

                $rollbackConfirmed = true;
            } elseif ($this->pdo->inTransaction()) {

                try {

                    $rollbackConfirmed =
                        $this->pdo->rollBack();
                } catch (Throwable $rollbackError) {

                    error_log(
                        '[Sport V3 PR Media] Rollback failed.'
                    );
                }
            }


            // ลบเฉพาะไฟล์ใหม่
            // เมื่อยืนยันว่าไม่ได้ Commit ข้อมูล

            if ($newStorageKey !== null) {

                if (
                    !$commitAttempted
                    && $rollbackConfirmed
                ) {

                    $this->cleanupNewImage(
                        $newStorageKey
                    );
                } else {

                    // หากผล Commit ไม่แน่นอน
                    // เก็บไฟล์ไว้เพื่อป้องกันภาพสูญหาย

                    error_log(

                        '[Sport V3 PR Media] '
                            . 'Manual reconciliation required: '

                            . $newStorageKey
                    );
                }
            }

            throw $exception;
        }
    }


    // ==========================================
    // 8. Cleanup ไฟล์ใหม่
    // ==========================================

    private function cleanupNewImage(
        string $storageKey
    ): void {

        try {

            $this->uploads->discardNewsImage(
                $storageKey
            );
        } catch (Throwable $exception) {

            error_log(

                '[Sport V3 PR Media] '
                    . 'File cleanup failed: '

                    . $storageKey
            );
        }
    }


    // ==========================================
    // 9. ตรวจ Storage Path สำหรับ Preview
    // ==========================================

    private function isSafeNewsImage(
        array $asset
    ): bool {

        $key = $asset['storage_key'] ?? null;

        $extension = match ($asset['mime_type'] ?? '') {

            'image/jpeg' => 'jpg',

            'image/png' => 'png',

            'image/webp' => 'webp',

            default => null,
        };

        if (
            !is_string($key)

            || $extension === null

            || preg_match(

                '~\Apr/(news-[a-f0-9]{32}\.'
                    . $extension
                    . ')\z~',

                $key,

                $parts

            ) !== 1
        ) {

            return false;
        }


        $configured = rtrim(
            $this->storageRoot,
            '/\\'
        );

        clearstatcache(true);

        $root = realpath($configured);

        if (
            $root === false
            || !is_dir($root)
            || is_link($configured)
            || !$this->samePath($root, $configured)
        ) {

            return false;
        }


        $directory = $root
            . DIRECTORY_SEPARATOR
            . 'pr';

        $resolvedDirectory = realpath(
            $directory
        );

        if (
            $resolvedDirectory === false

            || !is_dir($resolvedDirectory)

            || is_link($directory)

            || !$this->samePath(
                $resolvedDirectory,
                $directory
            )
        ) {

            return false;
        }


        $path = $directory
            . DIRECTORY_SEPARATOR
            . $parts[1];

        $resolved = realpath($path);


        return $resolved !== false

            && !is_link($path)

            && is_file($resolved)

            && is_readable($resolved)

            && $this->samePath(
                $resolved,
                $path
            );
    }


    // ==========================================
    // 10. เปรียบเทียบ Path
    // ==========================================

    private function samePath(
        string $first,
        string $second
    ): bool {

        $first = str_replace(
            '\\',
            '/',
            $first
        );

        $second = str_replace(
            '\\',
            '/',
            $second
        );

        return PHP_OS_FAMILY === 'Windows'

            ? strcasecmp($first, $second) === 0

            : $first === $second;
    }


    // ==========================================
    // 11. Caption / Alt Text Validation
    // ==========================================

    public static function validateOptionalText(
        mixed $value
    ): ?string {

        if ($value === null) {
            return null;
        }

        if (
            !is_string($value)

            || strlen($value) > 1020

            || preg_match('//u', $value) !== 1

            || preg_match(
                '/[\x00-\x1F\x7F\x{0080}-\x{009F}]/u',
                $value
            ) === 1
        ) {

            throw new DomainException(
                'คำอธิบายรูปภาพมีรูปแบบไม่ถูกต้อง',
                422
            );
        }


        $value = preg_replace(

            '/\A[\s\p{Z}]+|[\s\p{Z}]+\z/u',

            '',

            $value
        );

        if ($value === null) {

            throw new DomainException(
                'คำอธิบายรูปภาพไม่ถูกต้อง',
                422
            );
        }


        if (mb_strlen($value, 'UTF-8') > 255) {

            throw new DomainException(
                'คำอธิบายรูปภาพต้องไม่เกิน 255 ตัวอักษร',
                422
            );
        }


        return $value === ''

            ? null

            : $value;
    }


    // ==========================================
    // 12. Image Order Validation
    // ==========================================

    public static function validateImageOrder(
        mixed $value
    ): array {

        if (
            !is_array($value)

            || $value !== array_values($value)

            || count($value)
            > TournamentPrMediaRepository::MAX_IMAGES
        ) {

            throw new DomainException(
                'ลำดับรูปภาพไม่ถูกต้อง',
                422
            );
        }


        foreach ($value as $assetId) {

            if (!self::validId($assetId)) {

                throw new DomainException(
                    'รหัสรูปภาพไม่ถูกต้อง',
                    422
                );
            }
        }


        if (
            count(array_unique($value, SORT_STRING))
            !== count($value)
        ) {

            throw new DomainException(
                'ไม่อนุญาตให้มีรูปภาพซ้ำในลำดับ',
                422
            );
        }

        return $value;
    }


    // ==========================================
    // 13. Identifier Validation
    // ==========================================

    private static function validId(
        mixed $id
    ): bool {

        return is_string($id)

            && preg_match(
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


    private function assertId(
        mixed $id
    ): void {

        if (!self::validId($id)) {

            throw new DomainException(
                'รหัสข้อมูลไม่ถูกต้อง',
                422
            );
        }
    }
}
