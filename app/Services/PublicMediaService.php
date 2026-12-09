<?php

declare(strict_types=1);

namespace App\Services;

/** ตรวจไฟล์รูปใน Private Storage ก่อนส่งออก */
final class PublicMediaService
{
    public function __construct(private string $storageRoot) {}

    public function read(string $kind, array $asset): ?array
    {
        if (!in_array($kind, [
            'tournament-logo',
            'tournament-cover',
            'sport-icon',
            'banner',
            'post-cover'
        ], true)) {
            return null;
        }

        // 1. ตรวจสอบ MIME Type
        $mime = (string) ($asset['mime_type'] ?? '');

        $extension = match ($mime) {
            'image/jpeg' => 'jpe?g',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => null,
        };

        if ($extension === null) {
            return null;
        }

        // 2. ตรวจสอบ Storage Key
        $key = (string) ($asset['storage_key'] ?? '');

        $pattern = '~\A(?:[A-Za-z0-9_-]+/)*'
            . '[A-Za-z0-9_-]+\.'
            . $extension
            . '\z~';

        // รูปทัวร์นาเมนต์ต้องตรงกับรูปแบบ
        // ที่ MediaUploadService เดิมสร้าง
        if (in_array($kind, [
            'tournament-logo',
            'tournament-cover'
        ], true)) {

            $prefix = $kind === 'tournament-logo'
                ? 'logo'
                : 'cover';

            $extension = $mime === 'image/jpeg'
                ? 'jpg'
                : $extension;

            $pattern = '~\Atournaments/'
                . $prefix
                . '-[a-f0-9]{32}\.'
                . $extension
                . '\z~';
        }

        if (preg_match($pattern, $key) !== 1) {
            return null;
        }

        // 3. ตรวจสอบตำแหน่งไฟล์จริง
        $root = realpath($this->storageRoot);

        if ($root === false) {
            return null;
        }

        $expected = $root
            . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, $key);

        $path = realpath($expected);

        $normalize = static function (string $value): string {

            $value = str_replace('\\', '/', $value);

            return PHP_OS_FAMILY === 'Windows'
                ? strtolower($value)
                : $value;
        };

        if (
            $path === false
            || $normalize($path) !== $normalize($expected)
            || ($kind === 'banner' && (is_link($this->storageRoot) || is_link($expected)))
            || !is_file($path)
            || !is_readable($path)
        ) {
            return null;
        }

        // 4. ตรวจสอบขนาดไฟล์
        $max = ($kind === 'tournament-logo' ? 2 : 5)
            * 1024 * 1024;

        $bytes = @file_get_contents(
            $path,
            false,
            null,
            0,
            $max + 1
        );

        if (
            $bytes === false
            || $bytes === ''
            || strlen($bytes) > $max
            || (string) strlen($bytes)
            !== (string) ($asset['byte_size'] ?? '')
        ) {
            return null;
        }

        // 5. ตรวจสอบข้อมูลรูปภาพจริง
        $info = @getimagesizefromstring($bytes);

        if (
            $info === false
            || ($info['mime'] ?? '') !== $mime
        ) {
            return null;
        }

        return [
            'mime_type' => $mime,
            'bytes' => $bytes,
        ];
    }
}
