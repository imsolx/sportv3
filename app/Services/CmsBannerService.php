<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\CmsBannerRepository;
use App\Repositories\MediaRepository;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use PDO;
use Throwable;

final class CmsBannerService
{
    public const PERMISSION = 'system.cms.manage';

    public function __construct(
        private PDO $pdo,
        private CmsBannerRepository $banners,
        private MediaRepository $media,
        private MediaUploadService $upload,
        private PublicMediaService $images
    ) {}

    public function listAll(): array
    {
        return $this->banners->listAll();
    }

    public function preview(string $id): ?array
    {
        $asset = self::validId($id) ? $this->banners->previewAsset($id) : null;
        return $asset === null ? null : $this->images->read('banner', $asset);
    }

    public static function validId(string $value): bool
    {
        return preg_match('/\A[1-9][0-9]{0,19}\z/', $value) === 1
            && (strlen($value) < 20 || strcmp($value, '18446744073709551615') <= 0);
    }

    public function save(string $actor, string $action, array $input, ?array $file): void
    {
        if (!in_array($action, ['create', 'edit', 'visibility'], true)) {
            throw new DomainException('คำสั่งไม่ถูกต้อง', 422);
        }

        $id = self::value($input, 'banner_id');
        $revision = self::value($input, 'revision');
        $active = self::value($input, 'is_active');
        if ($action !== 'create' && (!self::validId($id) || !self::validId($revision))) {
            throw new DomainException('ข้อมูลแบนเนอร์ไม่ถูกต้อง', 422);
        }
        if ($action === 'visibility' && !in_array($active, ['0', '1'], true)) {
            throw new DomainException('สถานะไม่ถูกต้อง', 422);
        }

        $stored = null;
        $this->pdo->beginTransaction();

        try {
            $before = $action === 'create' ? null : $this->banners->findForUpdate($id);
            if ($action !== 'create' && $before === null) {
                throw new DomainException('ไม่พบแบนเนอร์', 404);
            }
            if ($before !== null && (string) $before['revision'] !== $revision) {
                throw new DomainException('แบนเนอร์ถูกแก้ไขแล้ว กรุณาเปิดรายการล่าสุดแล้วลองอีกครั้ง', 409);
            }

            if ($action === 'visibility') {
                if ((string) $before['is_active'] === $active) {
                    $this->pdo->commit();
                    return;
                }
                $this->banners->setActive($id, $active);
            } else {
                $fields = $this->fields($input, $before);
                $stored = $this->upload->storeBannerImage($file, self::value($input, 'image_acknowledged') === '1');
                if ($action === 'create' && $stored === null) {
                    throw new DomainException('กรุณาเลือกภาพแบนเนอร์', 422);
                }

                $fields['asset_id'] = $stored === null
                    ? (string) $before['asset_id']
                    : $this->media->create(
                        $actor,
                        $stored['storage_key'],
                        $stored['original_name'],
                        $stored['mime_type'],
                        $stored['byte_size']
                    );

                if ($action === 'create') {
                    $id = $this->banners->create($fields);
                } else {
                    $this->banners->update($id, $fields);
                }
            }

            $after = $this->banners->findForUpdate($id);
            $this->banners->audit($actor, $action, $id, $before, $after);
            $this->pdo->commit();
        } catch (Throwable $error) {
            $rolledBack = false;
            try {
                $rolledBack = $this->pdo->inTransaction() && $this->pdo->rollBack();
                if ($stored !== null && $rolledBack) {
                    $this->upload->discardBannerImage($stored['storage_key']);
                }
            } catch (Throwable $cleanup) {
                error_log('[Sport V3 CMS Banner] Rollback or file cleanup failed: ' . $cleanup->getMessage());
            }
            if ($stored !== null && !$rolledBack) {
                error_log('[Sport V3 CMS Banner] Rollback unconfirmed for ' . $stored['storage_key']);
            }
            throw $error;
        }
    }

    private function fields(array $input, ?array $before): array
    {
        $title = trim(self::value($input, 'title'));
        $alt = trim(self::value($input, 'alt_text'));
        foreach ([[$title, 160, 'หัวข้อ'], [$alt, 255, 'คำอธิบายภาพ']] as [$value, $limit, $label]) {
            if ($value === '' || preg_match('//u', $value) !== 1 || mb_strlen($value, 'UTF-8') > $limit) {
                throw new DomainException("กรุณาระบุ{$label}ไม่เกิน {$limit} ตัวอักษร", 422);
            }
        }

        $url = trim(self::value($input, 'target_url'));
        if ($url !== '' && BannerTargetUrl::allowed($url) === null) {
            throw new DomainException('ลิงก์ปลายทางไม่ถูกต้อง กรุณาใช้ HTTPS หรือหน้าสาธารณะของระบบ', 422);
        }

        $order = self::value($input, 'sort_order');
        if (preg_match('/\A[0-9]{1,10}\z/', $order) !== 1
            || (strlen($order) === 10 && strcmp($order, '4294967295') > 0)) {
            throw new DomainException('ลำดับต้องเป็นจำนวนเต็มระหว่าง 0 ถึง 4294967295', 422);
        }

        $starts = self::parseTime(self::value($input, 'starts_at'), $before['starts_at'] ?? null);
        $ends = self::parseTime(self::value($input, 'ends_at'), $before['ends_at'] ?? null);
        if ($starts !== null && $ends !== null && $ends <= $starts) {
            throw new DomainException('เวลาสิ้นสุดต้องอยู่หลังเวลาเริ่มเผยแพร่', 422);
        }

        return [
            'title' => $title, 'alt_text' => $alt, 'target_url' => $url === '' ? null : $url,
            'sort_order' => $order, 'starts_at' => $starts, 'ends_at' => $ends,
        ];
    }

    private static function value(array $input, string $key): string
    {
        return is_string($input[$key] ?? null) ? $input[$key] : '';
    }

    public static function localTime(?string $utc): string
    {
        return $utc === null ? '' : (new DateTimeImmutable($utc, new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('Asia/Bangkok'))->format('Y-m-d\TH:i:s');
    }

    private static function parseTime(string $value, ?string $original): ?string
    {
        if ($value === '') {
            return null;
        }
        // Browsers omit seconds when they are zero.
        if (strlen($value) === 16) {
            $value .= ':00';
        }
        if (preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}\z/', $value) !== 1) {
            throw new DomainException('วันหรือเวลาเผยแพร่ไม่ถูกต้อง', 422);
        }
        $format = 'Y-m-d\TH:i:s';
        $time = DateTimeImmutable::createFromFormat('!' . $format, $value, new DateTimeZone('Asia/Bangkok'));
        if ($time === false || $time->format($format) !== $value) {
            throw new DomainException('วันหรือเวลาเผยแพร่ไม่ถูกต้อง', 422);
        }
        if ($original !== null && self::localTime($original) === $value) {
            return $original;
        }
        $utc = $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
        if (strcmp($utc, '1000-01-01 00:00:00.000000') < 0) {
            throw new DomainException('วันเผยแพร่อยู่นอกช่วงที่รองรับ', 422);
        }
        return $utc;
    }
}
