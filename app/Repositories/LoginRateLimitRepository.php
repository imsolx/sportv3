<?php

// หน้าที่: อ่านและบันทึกข้อมูลการจำกัดการเข้าสู่ระบบ
// การทำงาน: ล็อกและอัปเดต bucket ภายใน transaction เพื่อป้องกันข้อมูลชนกัน

declare(strict_types=1);

namespace App\Repositories;

use InvalidArgumentException;
use LogicException;
use PDO;
use RuntimeException;
use Throwable;

final class LoginRateLimitRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * รวมการตรวจและอัปเดตตัวนับเป็น transaction เดียว
     */
    public function transaction(callable $callback): mixed
    {
        if ($this->pdo->inTransaction()) {
            throw new LogicException(
                'A database transaction is already active.'
            );
        }

        $this->pdo->beginTransaction();

        try {
            $result = $callback();

            $this->pdo->commit();

            return $result;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * สร้างรายการหากยังไม่มี แล้วล็อกแถวเพื่ออ่านตัวนับ
     */
    public function lockBucket(
        string $bucketType,
        string $keyHash
    ): array {
        $this->assertTransaction();
        $this->validateKey($bucketType, $keyHash);

        $statement = $this->pdo->prepare(
            "INSERT INTO login_rate_limits (
                bucket_type,
                key_hash
             ) VALUES (
                :bucket_type,
                :key_hash
             )
             ON DUPLICATE KEY UPDATE
                key_hash = VALUES(key_hash)"
        );

        $statement->execute([
            'bucket_type' => $bucketType,
            'key_hash' => $keyHash,
        ]);

        $statement = $this->pdo->prepare(
            "SELECT
                failed_attempts,
                window_started_at,
                blocked_until,
                UTC_TIMESTAMP(6) AS server_now
             FROM login_rate_limits
             WHERE bucket_type = :bucket_type
               AND key_hash = :key_hash
             FOR UPDATE"
        );

        $statement->execute([
            'bucket_type' => $bucketType,
            'key_hash' => $keyHash,
        ]);

        $bucket = $statement->fetch();

        if ($bucket === false) {
            throw new RuntimeException(
                'Unable to load login rate-limit bucket.'
            );
        }

        return $bucket;
    }

    /**
     * บันทึกค่าที่ Service คำนวณจากแถวที่ล็อกไว้
     */
    public function saveBucket(
        string $bucketType,
        string $keyHash,
        int $failedAttempts,
        string $windowStartedAt,
        ?string $blockedUntil
    ): void {
        $this->assertTransaction();
        $this->validateKey($bucketType, $keyHash);

        if ($failedAttempts < 0) {
            throw new InvalidArgumentException(
                'Failed attempts cannot be negative.'
            );
        }

        $statement = $this->pdo->prepare(
            "UPDATE login_rate_limits
             SET failed_attempts = :failed_attempts,
                 window_started_at = :window_started_at,
                 blocked_until = :blocked_until
             WHERE bucket_type = :bucket_type
               AND key_hash = :key_hash"
        );

        $statement->execute([
            'failed_attempts' => $failedAttempts,
            'window_started_at' => $windowStartedAt,
            'blocked_until' => $blockedUntil,
            'bucket_type' => $bucketType,
            'key_hash' => $keyHash,
        ]);
    }

    /**
     * การล็อกและแก้ตัวนับต้องอยู่ภายใน transaction
     */
    private function assertTransaction(): void
    {
        if (!$this->pdo->inTransaction()) {
            throw new LogicException(
                'Rate-limit operations require a transaction.'
            );
        }
    }

    /**
     * รับเฉพาะประเภทที่กำหนด และ SHA-256 แบบ binary
     */
    private function validateKey(
        string $bucketType,
        string $keyHash
    ): void {
        if (!in_array($bucketType, ['ACCOUNT_IP', 'IP'], true)) {
            throw new InvalidArgumentException(
                'Unsupported rate-limit bucket type.'
            );
        }

        if (strlen($keyHash) !== 32) {
            throw new InvalidArgumentException(
                'Rate-limit key must contain 32 bytes.'
            );
        }
    }
}
