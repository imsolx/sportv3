<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\TournamentPrRepository;
use App\Repositories\TournamentPrWriteRepository;
use DomainException;

/**
 * หน้าที่: ควบคุมการเผยแพร่ข่าวประชาสัมพันธ์
 *
 * - ตรวจสอบ Authentication และ Permission
 * - ตรวจสอบ Action และ Concurrency Token
 * - ตรวจสอบสถานะโครงการและข่าว
 * - ส่งคำสั่งไปยัง Publication Repository
 * - เตรียมข้อมูล Action สำหรับ UI
 */
final class TournamentPrPublicationService
{
    public const PERMISSION = 'tournament.pr.manage';

    public const ACTIONS = [
        'publish',
        'schedule',
        'unpublish',
        'cancel_schedule',
        'archive',
        'restore',
        'pin',
        'unpin',
    ];
    private const EDITABLE_STATUSES = [
        'DRAFT',
        'PUBLISHED',
        'ONGOING',
        'COMPLETED',
    ];

    private const PUBLIC_STATUSES = [
        'PUBLISHED',
        'ONGOING',
        'COMPLETED',
    ];

    public function __construct(
        private AuthService $auth,
        private TournamentPrRepository $posts,
        private TournamentPrWriteRepository $writer
    ) {}


    // ==========================================
    // 1. Execute Publication Action
    // ==========================================

    public function executeForCurrentUser(
        string $tournamentId,
        string $postId,
        array $input
    ): array {

        // ตรวจ Session และ Permission

        $context = $this->getAuthorizedContext(
            $tournamentId
        );

        if (!self::validId($postId)) {
            throw new DomainException(
                'ไม่พบข่าวสารที่ต้องการ',
                404
            );
        }

        // ตรวจ Action

        $action = self::validateAction(
            $input['action'] ?? null
        );

        // ตรวจ Concurrency Token

        $version =
            TournamentPrWriteService::validateExpectedUpdatedAt(
                $input['expected_updated_at'] ?? null
            );

        // ==================================
        // Scheduled Publication
        // ==================================

        $scheduledAtUtc = null;

        $localDate = $input['publish_at_local'] ?? null;

        if ($action === 'schedule') {

            $scheduledAtUtc =
                self::validateScheduledLocalTime(
                    $localDate
                );
        } elseif ($localDate !== null) {

            throw new DomainException(
                'คำสั่งนี้ไม่รองรับการตั้งเวลา',
                422
            );
        }

        // ตรวจว่าข่าวอยู่ในโครงการที่ได้รับอนุญาต

        $post = $this->posts->findPost(
            $tournamentId,
            $postId
        );

        if ($post === null) {
            throw new DomainException(
                'ไม่พบข่าวสารที่ต้องการ',
                404
            );
        }

        // ตรวจ Version เบื้องต้น

        if (
            (string) $post['updated_at']
            !== $version
        ) {
            throw new DomainException(
                'ข่าวสารนี้ถูกแก้ไขแล้ว '
                    . 'กรุณาโหลดข้อมูลล่าสุด',
                409
            );
        }

        // Repository เป็นผู้ตรวจ Effective Status
        // และเวลาเผยแพร่จริงภายใน Transaction

        $result = $this->writer->changePublication(
            $context['tournament_id'],
            $context['user_id'],
            $postId,
            $version,
            $action,
            $scheduledAtUtc
        );

        // Response สำหรับ Controller

        $result['action'] = $action;

        $result['notice'] = self::successMessage(
            $action,
            $result['changed']
        );

        return $result;
    }


    // ==========================================
    // 2. Available Publication Actions
    // ==========================================

    /**
     * ใช้สำหรับสร้างเมนูจัดการข่าว
     *
     * เป็น UI Policy เท่านั้น
     * Repository ยังต้องตรวจสิทธิ์ก่อนเขียนจริง
     */
    public static function availableActions(
        string $tournamentStatus,
        string $postStatus,
        int $pinned = 0
    ): array {

        if (!in_array(
            $tournamentStatus,
            self::EDITABLE_STATUSES,
            true
        )) {

            return [];
        }

        $canPublish = in_array(
            $tournamentStatus,
            self::PUBLIC_STATUSES,
            true
        );

        switch ($postStatus) {

            case 'DRAFT':

                return $canPublish

                    ? ['publish', 'schedule', 'archive']

                    : ['archive'];


            case 'SCHEDULED':

                return $canPublish

                    ? [
                        'publish',
                        'schedule',
                        'cancel_schedule',
                        'archive',
                    ]

                    : [
                        'cancel_schedule',
                        'archive',
                    ];


            case 'PUBLISHED':

                $actions = [
                    'unpublish',
                ];

                if ($pinned === 1) {

                    $actions[] = 'unpin';
                } elseif ($canPublish) {

                    $actions[] = 'pin';
                }

                $actions[] = 'archive';

                return $actions;


            case 'ARCHIVED':

                return ['restore'];


            default:

                return [];
        }
    }


    // ==========================================
    // 3. Validate Publication Action
    // ==========================================

    public static function validateAction(
        mixed $action
    ): string {

        if (
            !is_string($action)

            || !in_array(
                $action,
                self::ACTIONS,
                true
            )
        ) {

            throw new DomainException(
                'คำสั่งจัดการการเผยแพร่ไม่ถูกต้อง',
                422
            );
        }

        return $action;
    }

    // ==========================================
    // 3.1 Scheduled Local Time Validation
    // ==========================================

    public static function validateScheduledLocalTime(
        mixed $value
    ): string {

        // รับข้อมูลจาก datetime-local เท่านั้น

        if (
            !is_string($value)

            || preg_match(
                '/\A[0-9]{4}-[0-9]{2}-[0-9]{2}'
                    . 'T[0-9]{2}:[0-9]{2}\z/',
                $value
            ) !== 1
        ) {
            throw new DomainException(
                'กรุณาระบุวันและเวลาเผยแพร่ให้ถูกต้อง',
                422
            );
        }

        $format = 'Y-m-d\TH:i';

        $bangkok = new \DateTimeZone(
            'Asia/Bangkok'
        );

        $utc = new \DateTimeZone('UTC');

        $date = \DateTimeImmutable::createFromFormat(
            '!' . $format,
            $value,
            $bangkok
        );

        // ตรวจวันและเวลาที่มีอยู่จริง

        if (
            $date === false

            || $date->format($format) !== $value
        ) {
            throw new DomainException(
                'วันหรือเวลาเผยแพร่ไม่ถูกต้อง',
                422
            );
        }

        // แปลงเวลาไทยเป็น UTC

        $scheduledAtUtc = $date
            ->setTimezone($utc)
            ->format('Y-m-d H:i:s.u');

        // ตรวจช่วงวันที่ที่ MariaDB รองรับ

        if (
            strcmp(
                $scheduledAtUtc,
                '1000-01-01 00:00:00.000000'
            ) < 0

            || strcmp(
                $scheduledAtUtc,
                '9999-12-31 23:59:59.999999'
            ) > 0
        ) {
            throw new DomainException(
                'วันเวลาเผยแพร่อยู่นอกช่วงที่รองรับ',
                422
            );
        }

        // การตรวจว่าต้องเป็นเวลาในอนาคต
        // จะดำเนินการใน Repository ด้วยเวลา DB

        return $scheduledAtUtc;
    }


    // ==========================================
    // 4. Authentication & Authorization
    // ==========================================

    private function getAuthorizedContext(
        string $tournamentId
    ): array {

        $user = $this->auth->currentUser();

        if ($user === null) {

            throw new DomainException(
                'กรุณาเข้าสู่ระบบก่อน',
                401
            );
        }

        if (
            ($user['scope'] ?? null)
            !== 'TOURNAMENT'
        ) {

            throw new DomainException(
                'บัญชีนี้ไม่มีสิทธิ์จัดการข่าวสาร',
                403
            );
        }

        if (!self::validId($tournamentId)) {

            throw new DomainException(
                'ไม่พบโครงการที่ต้องการ',
                404
            );
        }

        $userId = (string) $user['user_id'];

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
    // 5. Success Message
    // ==========================================

    public static function successMessage(
        string $action,
        bool $changed
    ): string {

        self::validateAction($action);

        if (!$changed) {

            return 'ไม่มีข้อมูลที่เปลี่ยนแปลง';
        }

        return match ($action) {

            'publish' =>
            'เผยแพร่ข่าวสารเรียบร้อยแล้ว',

            'schedule' =>
            'บันทึกกำหนดเวลาเผยแพร่ข่าวเรียบร้อยแล้ว',

            'unpublish' =>
            'ถอนการเผยแพร่ข่าวเรียบร้อยแล้ว',

            'cancel_schedule' =>
            'ยกเลิกการตั้งเวลาเผยแพร่เรียบร้อยแล้ว',

            'archive' =>
            'เก็บข่าวสารเข้าคลังเรียบร้อยแล้ว',

            'restore' =>
            'กู้คืนข่าวเป็นฉบับร่างเรียบร้อยแล้ว',

            'pin' =>
            'ปักหมุดข่าวสารเรียบร้อยแล้ว',

            'unpin' =>
            'ถอนปักหมุดข่าวสารเรียบร้อยแล้ว',
        };
    }


    // ==========================================
    // 6. Identifier Validation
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
}
