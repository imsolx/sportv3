<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;
use RuntimeException;
use Throwable;
use finfo;

/**
 * หน้าที่: ตรวจสอบและจัดเก็บไฟล์รูปภาพ
 *
 * การทำงาน:
 * - ตรวจสอบไฟล์ที่อัปโหลดผ่าน HTTP
 * - ตรวจสอบ MIME Type ขนาด และความละเอียด
 * - เข้ารหัสรูปภาพใหม่ด้วย GD
 * - สร้าง Storage Key แบบสุ่ม
 * - รองรับ Logo, Cover, Banner และ News
 * - รองรับการลบไฟล์เมื่อ Transaction ล้มเหลว
 */
final class MediaUploadService
{
    public const BANNER_WIDTH = 1920;
    public const BANNER_HEIGHT = 1080;

    private const RULES = [

        'logo' => [
            'max_bytes' => 2 * 1024 * 1024,
            'max_pixels' => 4000000,
        ],

        'cover' => [
            'max_bytes' => 5 * 1024 * 1024,
            'max_pixels' => 12000000,
        ],

        'banner' => [
            'max_bytes' => 5 * 1024 * 1024,
            'max_pixels' => 12000000,
        ],

        'news' => [
            'max_bytes' => 5 * 1024 * 1024,
            'max_pixels' => 12000000,
        ],

    ];

    private const ALLOWED_MIME = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(
        private string $storageRoot
    ) {}


    // ==========================================
    // 1. ตรวจสอบและจัดเก็บรูปภาพ
    // ==========================================

    /**
     * รับไฟล์จาก $_FILES ที่ผ่านการตรวจสิทธิ์แล้ว
     *
     * คืน Metadata สำหรับ MediaRepository
     * หรือ null หากผู้ใช้ไม่ได้เลือกไฟล์
     */
    public function storeTournamentImage(
        ?array $file,
        string $kind,
        bool $acknowledged
    ): ?array {

        if (!in_array($kind, ['logo', 'cover'], true)) {

            throw new DomainException(
                'ประเภทการอัปโหลดไม่ถูกต้อง',
                422
            );
        }

        return $this->storeImage(
            $file,
            $kind,
            $acknowledged
        );
    }


    // ==========================================
    // 1.1 จัดเก็บรูปแบนเนอร์
    // ==========================================

    public function storeBannerImage(
        ?array $file,
        bool $acknowledged
    ): ?array {

        return $this->storeImage(
            $file,
            'banner',
            $acknowledged
        );
    }


    // ==========================================
    // 1.2 จัดเก็บรูปภาพประกอบข่าว
    // ==========================================

    /**
     * รองรับรูปภาพหลายอัตราส่วน
     * ไม่บังคับขนาดมาตรฐาน 16:9
     */
    public function storeNewsImage(
        ?array $file
    ): ?array {

        return $this->storeImage(
            $file,
            'news',
            true
        );
    }


    // ==========================================
    // Shared Image Upload Processing
    // ==========================================

    private function storeImage(
        ?array $file,
        string $kind,
        bool $acknowledged
    ): ?array {

        if ($file === null) {
            return null;
        }

        $rules = self::RULES[$kind];

        $error = $file['error'] ?? null;

        // ปฏิเสธข้อมูลไฟล์ที่ผิดรูปแบบ

        if (!is_int($error)) {

            throw new DomainException(
                'ข้อมูลไฟล์ไม่ถูกต้อง',
                422
            );
        }

        // ไม่บังคับให้ผู้ใช้อัปโหลดรูปภาพ

        if ($error === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        $this->assertUploadStatus($error);

        $tmpName = $file['tmp_name'] ?? null;

        if (
            !is_string($tmpName)
            || !is_uploaded_file($tmpName)
        ) {

            throw new DomainException(
                'ไฟล์อัปโหลดไม่ถูกต้อง',
                422
            );
        }


        // ======================================
        // 2. ตรวจสอบขนาดไฟล์จริง
        // ======================================

        $byteSize = filesize($tmpName);

        if (
            $byteSize === false
            || $byteSize <= 0
            || $byteSize > $rules['max_bytes']
        ) {

            $maxMb = $rules['max_bytes']
                / (1024 * 1024);

            throw new DomainException(
                'รูปภาพต้องมีขนาดไม่เกิน '
                    . $maxMb . ' MB',
                422
            );
        }


        // ======================================
        // 3. ตรวจสอบ MIME Type
        // ======================================

        if (
            !extension_loaded('fileinfo')
            || !extension_loaded('gd')
        ) {

            throw new RuntimeException(
                'PHP Fileinfo and GD are required.'
            );
        }

        $fileInfo = new finfo(FILEINFO_MIME_TYPE);

        $mimeType = $fileInfo->file($tmpName);

        if (
            !is_string($mimeType)
            || !isset(self::ALLOWED_MIME[$mimeType])
        ) {

            throw new DomainException(
                'รองรับเฉพาะรูป JPG, PNG และ WebP',
                422
            );
        }

        $extension =
            self::ALLOWED_MIME[$mimeType];


        // ======================================
        // 4. ตรวจสอบความละเอียดรูปภาพ
        // ======================================

        $imageInfo = @getimagesize($tmpName);

        if (
            $imageInfo === false
            || ($imageInfo['mime'] ?? '') !== $mimeType
        ) {

            throw new DomainException(
                'ไม่สามารถอ่านข้อมูลรูปภาพได้',
                422
            );
        }

        $width = (int) $imageInfo[0];
        $height = (int) $imageInfo[1];

        if (
            $width <= 0
            || $height <= 0
            || $width > 4096
            || $height > 4096
            || $width * $height > $rules['max_pixels']
        ) {

            throw new DomainException(
                'ความละเอียดรูปภาพสูงเกินกำหนด',
                422
            );
        }

        // ตรวจสอบการยืนยันกรณีภาพไม่ตรงมาตรฐาน

        $this->assertImageConfirmation(
            $kind,
            $width,
            $height,
            $acknowledged
        );


        // ======================================
        // 5. Decode รูปภาพ
        // ======================================

        $imageBytes = file_get_contents($tmpName);

        if ($imageBytes === false) {

            throw new RuntimeException(
                'Unable to read uploaded image.'
            );
        }

        $image = @imagecreatefromstring(
            $imageBytes
        );

        unset($imageBytes);

        if ($image === false) {

            throw new DomainException(
                'รูปภาพเสียหายหรือไม่สามารถเปิดได้',
                422
            );
        }

        // รองรับพื้นหลังโปร่งใส

        if ($mimeType !== 'image/jpeg') {

            if (!imageistruecolor($image)) {
                imagepalettetotruecolor($image);
            }

            imagealphablending($image, false);
            imagesavealpha($image, true);
        }


        // ======================================
        // 6. สร้างตำแหน่งจัดเก็บ
        // ======================================

        // แยกพื้นที่จัดเก็บตามประเภทของรูปภาพ

        $folder = match ($kind) {

            'banner' => 'cms',

            'news' => 'pr',

            'logo', 'cover' => 'tournaments',

            default => throw new RuntimeException(
                'Invalid storage kind.'
            ),
        };

        $directory = match ($kind) {

            'banner' =>
            $this->bannerDirectory(true),

            'news' =>
            $this->newsDirectory(true),

            default =>
            rtrim($this->storageRoot, '/\\')
                . DIRECTORY_SEPARATOR
                . $folder,
        };

        if (in_array($kind, ['logo', 'cover'], true)) {

            $this->ensureDirectory($directory);
        }

        // สร้างชื่อไฟล์แบบสุ่ม

        $fileName = $kind
            . '-'
            . bin2hex(random_bytes(16))
            . '.'
            . $extension;

        $storageKey = $folder . '/' . $fileName;

        $destination = $directory
            . DIRECTORY_SEPARATOR
            . $fileName;

        // ใช้ xb เพื่อป้องกันการเขียนทับไฟล์เดิม

        $stream = @fopen($destination, 'xb');

        if ($stream === false) {

            throw new RuntimeException(
                'Unable to create image file.'
            );
        }


        // ======================================
        // 7. เข้ารหัสและบันทึกรูปภาพใหม่
        // ======================================

        try {

            $saved = match ($mimeType) {

                'image/jpeg' => imagejpeg(
                    $image,
                    $stream,
                    90
                ),

                'image/png' => imagepng(
                    $image,
                    $stream,
                    6
                ),

                'image/webp' => imagewebp(
                    $image,
                    $stream,
                    90
                ),

                default => false,
            };

            $closed = fclose($stream);

            $stream = null;

            if (!$saved || !$closed) {

                throw new RuntimeException(
                    'Unable to encode image.'
                );
            }

            clearstatcache(true, $destination);

            $storedSize = filesize($destination);

            if (
                $storedSize === false
                || $storedSize <= 0
            ) {

                throw new RuntimeException(
                    'Invalid stored image.'
                );
            }

            if ($storedSize > $rules['max_bytes']) {

                throw new DomainException(
                    'รูปภาพหลังประมวลผลมีขนาดใหญ่เกินกำหนด',
                    422
                );
            }

            // ตรวจสอบไฟล์หลังการประมวลผล

            $storedInfo = @getimagesize(
                $destination
            );

            if (
                $storedInfo === false
                || ($storedInfo['mime'] ?? '') !== $mimeType
            ) {

                throw new RuntimeException(
                    'Stored image validation failed.'
                );
            }


            // ==================================
            // 8. คืนข้อมูลสำหรับ MediaRepository
            // ==================================

            return [

                'storage_key' => $storageKey,

                'original_name' =>
                $this->normalizeOriginalName(
                    $file['name'] ?? null,
                    $kind . '.' . $extension
                ),

                'mime_type' => $mimeType,

                'byte_size' => $storedSize,

                'alt_text' => null,

                'width' => (int) $storedInfo[0],

                'height' => (int) $storedInfo[1],

            ];
        } catch (Throwable $exception) {

            if (is_resource($stream)) {
                fclose($stream);
            }

            // ลบไฟล์ที่สร้างไม่สำเร็จ

            try {

                if ($kind === 'banner') {

                    $this->discardBannerImage(
                        $storageKey
                    );
                } elseif ($kind === 'news') {

                    $this->discardNewsImage(
                        $storageKey
                    );
                } elseif (
                    is_file($destination)
                    && !@unlink($destination)
                ) {

                    throw new RuntimeException(
                        'Unable to remove stored image.'
                    );
                }
            } catch (Throwable $cleanup) {

                error_log(
                    '[Media Upload] Image cleanup failed: '
                        . $storageKey
                );
            }

            throw $exception;
        } finally {

            unset($image);
        }
    }


    // ==========================================
    // 9. ตรวจสอบสถานะ HTTP Upload
    // ==========================================

    private function assertUploadStatus(
        int $error
    ): void {

        if ($error === UPLOAD_ERR_OK) {
            return;
        }

        if (
            $error === UPLOAD_ERR_INI_SIZE
            || $error === UPLOAD_ERR_FORM_SIZE
        ) {

            throw new DomainException(
                'ไฟล์มีขนาดใหญ่เกินกำหนด',
                422
            );
        }

        if ($error === UPLOAD_ERR_PARTIAL) {

            throw new DomainException(
                'อัปโหลดไฟล์ไม่สมบูรณ์ กรุณาลองใหม่',
                422
            );
        }

        throw new RuntimeException(
            'Upload failed. Error code: ' . $error
        );
    }


    // ==========================================
    // 10. เตรียมโฟลเดอร์จัดเก็บ
    // ==========================================

    private function ensureDirectory(
        string $directory
    ): void {

        if (
            !is_dir($directory)
            && !@mkdir($directory, 0750, true)
            && !is_dir($directory)
        ) {

            throw new RuntimeException(
                'Unable to create storage directory.'
            );
        }

        if (!is_writable($directory)) {

            throw new RuntimeException(
                'Storage directory is not writable.'
            );
        }
    }


    // ==========================================
    // 10.1 ตรวจสอบ Banner Storage
    // ==========================================

    private function bannerDirectory(
        bool $create
    ): string {

        $configured = rtrim(
            $this->storageRoot,
            '/\\'
        );

        clearstatcache(true);

        $root = realpath($configured);

        if (
            $root === false
            || is_link($configured)
            || !$this->samePath($root, $configured)
        ) {

            throw new RuntimeException(
                'Invalid banner storage root.'
            );
        }

        $directory = $root
            . DIRECTORY_SEPARATOR
            . 'cms';

        if ($create) {

            $this->ensureDirectory($directory);
        }

        clearstatcache(true);

        $resolved = realpath($directory);

        if (
            $resolved === false
            || is_link($directory)
            || !$this->samePath(
                $resolved,
                $directory
            )
        ) {

            throw new RuntimeException(
                'Invalid banner storage directory.'
            );
        }

        return $directory;
    }


    // ==========================================
    // 10.2 ตรวจสอบ News Storage
    // ==========================================

    /**
     * ตรวจเส้นทางจัดเก็บข่าวให้อยู่ภายใน
     * Private Storage ที่กำหนด
     */
    private function newsDirectory(
        bool $create
    ): string {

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
            || !$this->samePath(
                $root,
                $configured
            )
        ) {

            throw new RuntimeException(
                'Invalid news storage root.'
            );
        }

        $directory = $root
            . DIRECTORY_SEPARATOR
            . 'pr';

        // ปฏิเสธ Symbolic Link

        if (is_link($directory)) {

            throw new RuntimeException(
                'Invalid news storage link.'
            );
        }

        if ($create) {

            $this->ensureDirectory($directory);
        }

        clearstatcache(true);

        $resolved = realpath($directory);

        if (
            $resolved === false
            || !is_dir($resolved)
            || is_link($directory)
            || !$this->samePath(
                $resolved,
                $directory
            )
        ) {

            throw new RuntimeException(
                'Invalid news storage directory.'
            );
        }

        return $directory;
    }


    // ==========================================
    // 10.3 เปรียบเทียบ Storage Path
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
    // 10.4 ลบไฟล์ Banner ที่บันทึกไม่สำเร็จ
    // ==========================================

    public function discardBannerImage(
        string $storageKey
    ): void {

        if (
            preg_match(
                '~\Acms/(banner-[a-f0-9]{32}\.(?:jpg|png|webp))\z~',
                $storageKey,
                $parts
            ) !== 1
        ) {

            throw new DomainException(
                'Invalid banner storage key.'
            );
        }

        $path = $this->bannerDirectory(false)
            . DIRECTORY_SEPARATOR
            . $parts[1];

        if (
            is_link($path)
            || (
                is_file($path)
                && !@unlink($path)
            )
        ) {

            throw new RuntimeException(
                'Unable to remove banner image.'
            );
        }
    }


    // ==========================================
    // 10.5 ลบไฟล์ News ที่บันทึกไม่สำเร็จ
    // ==========================================

    /**
     * ลบไฟล์ข่าวใหม่เมื่อการบันทึกล้มเหลว
     *
     * ใช้ Storage Key ที่ Service สร้างเองเท่านั้น
     * ห้ามรับ Storage Key จาก Request โดยตรง
     */
    public function discardNewsImage(
        string $storageKey
    ): void {

        if (
            preg_match(
                '~\Apr/(news-[a-f0-9]{32}\.(?:jpg|png|webp))\z~',
                $storageKey,
                $parts
            ) !== 1
        ) {

            throw new DomainException(
                'Invalid news storage key.'
            );
        }

        $path = $this->newsDirectory(false)
            . DIRECTORY_SEPARATOR
            . $parts[1];

        clearstatcache(true, $path);

        if (is_link($path)) {

            throw new RuntimeException(
                'Invalid news image link.'
            );
        }

        // หากไฟล์ถูกลบไปแล้ว ถือว่า Cleanup สำเร็จ

        if (!file_exists($path)) {
            return;
        }

        $resolved = realpath($path);

        if (
            $resolved === false
            || !$this->samePath(
                $resolved,
                $path
            )
            || !is_file($resolved)
        ) {

            throw new RuntimeException(
                'Invalid news image path.'
            );
        }

        if (!@unlink($path)) {

            throw new RuntimeException(
                'Unable to remove news image.'
            );
        }
    }


    // ==========================================
    // 11. จัดรูปแบบชื่อไฟล์ต้นฉบับ
    // ==========================================

    private function normalizeOriginalName(
        mixed $value,
        string $fallback
    ): string {

        if (
            !is_string($value)
            || preg_match('//u', $value) !== 1
        ) {

            return $fallback;
        }

        $name = basename(
            str_replace('\\', '/', $value)
        );

        $name = preg_replace(
            '/[\x00-\x1F\x7F]/u',
            '',
            $name
        );

        $name = trim($name ?? '');

        if (
            $name === ''
            || $name === '.'
            || $name === '..'
            || preg_match_all('/./us', $name) > 255
        ) {

            return $fallback;
        }

        return $name;
    }


    // ==========================================
    // 12. ลบไฟล์ Logo / Cover
    // ==========================================

    /**
     * ใช้กับ Storage Key ที่ Service สร้างเอง
     * ห้ามรับ Storage Key จาก Request โดยตรง
     */
    public function discardStoredImage(
        string $storageKey
    ): void {

        if (
            preg_match(
                '/\Atournaments\/(logo|cover)-[a-f0-9]{32}\.(jpg|png|webp)\z/',
                $storageKey
            ) !== 1
        ) {

            throw new DomainException(
                'Invalid storage key.'
            );
        }

        $path = rtrim(
            $this->storageRoot,
            '/\\'
        ) . DIRECTORY_SEPARATOR
            . str_replace(
                '/',
                DIRECTORY_SEPARATOR,
                $storageKey
            );

        if (
            is_file($path)
            && !@unlink($path)
        ) {

            throw new RuntimeException(
                'Unable to remove stored image.'
            );
        }
    }


    // ==========================================
    // 13. Image Standard Confirmation
    // ==========================================

    private function assertImageConfirmation(
        string $kind,
        int $width,
        int $height,
        bool $acknowledged
    ): void {

        // ภาพข่าวรองรับหลายอัตราส่วน
        // แต่ยังตรวจขนาดและ MIME ตามเดิม

        if ($kind === 'news') {
            return;
        }

        $standard = match ($kind) {

            'banner' => [
                'width' => self::BANNER_WIDTH,
                'height' => self::BANNER_HEIGHT,
                'label' => 'รูปแบนเนอร์',
            ],

            'logo' => [
                'width' => 512,
                'height' => 512,
                'label' => 'โลโก้',
            ],

            'cover' => [
                'width' => 1600,
                'height' => 900,
                'label' => 'ภาพปก',
            ],

            default => throw new \InvalidArgumentException(
                'Invalid image kind.'
            ),
        };

        // ภาพตรงตามมาตรฐานไม่ต้องยืนยัน

        $matchesStandard =
            $width === $standard['width']
            && $height === $standard['height'];

        if ($matchesStandard) {
            return;
        }

        // ภาพต่างจากมาตรฐานต้องได้รับการยืนยัน

        if (!$acknowledged) {

            throw new DomainException(
                'กรุณายืนยันการใช้'
                    . $standard['label']
                    . 'ที่มีขนาดไม่ตรงตามที่แนะนำ',
                422
            );
        }
    }
}
