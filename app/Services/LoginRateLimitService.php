<?php

// หน้าที่: จำกัดความถี่ของการเข้าสู่ระบบ
// การทำงาน: นับความพยายามที่ล้มเหลวและบล็อกคำขอเกินกำหนด

declare(strict_types=1);

namespace App\Services;

use App\Repositories\LoginRateLimitRepository;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use InvalidArgumentException;
use Throwable;

final class LoginRateLimitService
{
    // เปิดชั่วคราวระหว่างตรวจปัญหา
    private const DEBUG_LOG = false;

    private const WINDOW_SECONDS = 900;
    private const BLOCK_SECONDS = 900;

    private const LIMITS = [
        'IP' => 30,
        'ACCOUNT_IP' => 5,
    ];

    public function __construct(
        private LoginRateLimitRepository $limits,
        private AuthService $auth
    ) {}

    public function login(
        string $email,
        string $password,
        string $ipAddress
    ): void {
        $requestRef = bin2hex(random_bytes(6));

        $this->debug('START', [
            'request_ref' => $requestRef,
        ]);

        $email = strtolower(trim($email));
        $packedIp = inet_pton($ipAddress);

        if ($packedIp === false) {
            throw new InvalidArgumentException(
                'Invalid client IP address.'
            );
        }

        $keys = [
            'IP' => hash(
                'sha256',
                $packedIp,
                true
            ),

            'ACCOUNT_IP' => hash(
                'sha256',
                $email . "\0" . $packedIp,
                true
            ),
        ];

        $authenticated = false;

        try {
            $error = $this->limits->transaction(
                function () use (
                    $email,
                    $password,
                    $keys,
                    $requestRef,
                    &$authenticated
                ): ?string {
                    // ล็อก IP ก่อน ACCOUNT_IP ทุกครั้ง
                    $buckets = [
                        'IP' => $this->limits->lockBucket(
                            'IP',
                            $keys['IP']
                        ),

                        'ACCOUNT_IP' => $this->limits->lockBucket(
                            'ACCOUNT_IP',
                            $keys['ACCOUNT_IP']
                        ),
                    ];

                    $now = new DateTimeImmutable(
                        $buckets['ACCOUNT_IP']['server_now'],
                        new DateTimeZone('UTC')
                    );

                    foreach ($buckets as $type => $bucket) {
                        $storedBucket = $bucket;

                        $bucket = $this->normalizeBucket(
                            $bucket,
                            $now
                        );

                        $buckets[$type] = $bucket;

                        $this->debug('BUCKET_CHECK', [
                            'request_ref' => $requestRef,
                            'bucket_type' => $type,
                            'bucket_ref' => substr(
                                bin2hex($keys[$type]),
                                0,
                                12
                            ),
                            'stored_attempts' => (int)
                            $storedBucket['failed_attempts'],
                            'stored_blocked_until' =>
                            $storedBucket['blocked_until'],
                            'failed_attempts' =>
                            $bucket['failed_attempts'],
                            'window_started_at' =>
                            $bucket['window_started_at'],
                            'server_now' => $now->format(
                                'Y-m-d H:i:s.u'
                            ),
                            'blocked_until' =>
                            $bucket['blocked_until'],
                        ]);

                        // หยุดก่อนตรวจรหัสผ่าน
                        if ($bucket['blocked_until'] !== null) {
                            $this->debug('DENIED', [
                                'request_ref' => $requestRef,
                                'bucket_type' => $type,
                                'blocked_until' =>
                                $bucket['blocked_until'],
                            ]);

                            return 'ลองเข้าสู่ระบบถี่เกินไป '
                                . 'กรุณารอแล้วลองใหม่ภายหลัง';
                        }
                    }

                    try {
                        $this->auth->login(
                            $email,
                            $password
                        );

                        $authenticated = true;
                    } catch (DomainException $exception) {
                        foreach ($buckets as $type => $bucket) {
                            $bucket['failed_attempts']++;

                            if (
                                $bucket['failed_attempts']
                                >= self::LIMITS[$type]
                            ) {
                                $bucket['blocked_until'] = $now
                                    ->modify(
                                        '+' . self::BLOCK_SECONDS
                                            . ' seconds'
                                    )
                                    ->format('Y-m-d H:i:s.u');
                            }

                            $this->saveBucket(
                                $type,
                                $keys[$type],
                                $bucket
                            );

                            $this->debug('COUNTER_UPDATED', [
                                'request_ref' => $requestRef,
                                'bucket_type' => $type,
                                'failed_attempts' =>
                                $bucket['failed_attempts'],
                                'blocked_until' =>
                                $bucket['blocked_until'],
                            ]);
                        }

                        // คืนข้อความเพื่อให้ transaction commit
                        // ตัวนับก่อนแจ้งข้อผิดพลาด
                        return $exception->getMessage();
                    }

                    // ทำส่วนนี้ได้เมื่อผ่านการตรวจบล็อก
                    // และตรวจรหัสผ่านสำเร็จแล้วเท่านั้น
                    $buckets['ACCOUNT_IP'] = $this->emptyBucket(
                        $now
                    );

                    // เก็บจำนวนผิดรวมของ IP ไว้
                    foreach ($buckets as $type => $bucket) {
                        $this->saveBucket(
                            $type,
                            $keys[$type],
                            $bucket
                        );
                    }

                    return null;
                }
            );
        } catch (Throwable $exception) {
            if ($authenticated) {
                unset($_SESSION['auth']);
            }

            $this->debug('ERROR', [
                'request_ref' => $requestRef,
                'exception_type' => get_class($exception),
            ]);

            throw $exception;
        }

        // จุดนี้ transaction commit สำเร็จแล้ว
        if ($error !== null) {
            $this->debug('ATTEMPT_REJECTED', [
                'request_ref' => $requestRef,
            ]);

            throw new DomainException($error);
        }

        $this->debug('LOGIN_SUCCESS', [
            'request_ref' => $requestRef,
        ]);
    }

    private function normalizeBucket(
        array $bucket,
        DateTimeImmutable $now
    ): array {
        $timezone = new DateTimeZone('UTC');

        $bucket['failed_attempts'] = (int)
        $bucket['failed_attempts'];

        // ตรวจการระงับก่อนตรวจว่าช่วงนับหมดอายุหรือไม่
        if ($bucket['blocked_until'] !== null) {
            $blockedUntil = new DateTimeImmutable(
                $bucket['blocked_until'],
                $timezone
            );

            if ($blockedUntil > $now) {
                return $bucket;
            }

            return $this->emptyBucket($now);
        }

        $windowStartedAt = new DateTimeImmutable(
            $bucket['window_started_at'],
            $timezone
        );

        $windowEndsAt = $windowStartedAt->modify(
            '+' . self::WINDOW_SECONDS . ' seconds'
        );

        if ($now >= $windowEndsAt) {
            return $this->emptyBucket($now);
        }

        return $bucket;
    }

    private function emptyBucket(
        DateTimeImmutable $now
    ): array {
        return [
            'failed_attempts' => 0,
            'window_started_at' => $now->format(
                'Y-m-d H:i:s.u'
            ),
            'blocked_until' => null,
        ];
    }

    private function saveBucket(
        string $type,
        string $keyHash,
        array $bucket
    ): void {
        $this->limits->saveBucket(
            $type,
            $keyHash,
            $bucket['failed_attempts'],
            $bucket['window_started_at'],
            $bucket['blocked_until']
        );
    }

    /**
     * บันทึกข้อมูลตรวจสอบ โดยไม่บันทึกรหัสผ่าน
     * อีเมล IP จริง หรือ Session token
     */
    private function debug(
        string $event,
        array $context = []
    ): void {
        if (!self::DEBUG_LOG) {
            return;
        }

        $message = json_encode(
            [
                'event' => $event,
                'context' => $context,
            ],
            JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
        );

        if ($message !== false) {
            error_log(
                '[Sport V3 Rate Limit] ' . $message
            );
        }
    }
}
