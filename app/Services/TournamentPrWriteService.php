<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\TournamentPrRepository;
use App\Repositories\TournamentPrWriteRepository;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

/**
 * หน้าที่: ควบคุมการสร้างและแก้ไขข่าวประชาสัมพันธ์
 *
 * การทำงาน:
 * - ตรวจสอบ Session และ Tournament Scope
 * - ตรวจสอบสิทธิ์จัดการข่าว
 * - ตรวจสอบข้อมูลจากฟอร์ม
 * - ตรวจสอบ Concurrency Token
 * - ส่งคำสั่งไปยัง Write Repository
 *
 * Phase 03.6.2: Draft Management
 */
final class TournamentPrWriteService
{
    public const PERMISSION = 'tournament.pr.manage';

    private const POST_TYPES = [
        'NEWS',
        'ANNOUNCEMENT',
        'HIGHLIGHT',
    ];

    private const TITLE_LIMIT = 255;

    private const EXCERPT_LIMIT = 500;

    private const BODY_LIMIT = 30000;


    public function __construct(
        private AuthService $auth,
        private TournamentPrRepository $posts,
        private TournamentPrWriteRepository $writer
    ) {}


    // ==========================================
    // 1. สร้างข่าวฉบับร่าง
    // ==========================================

    public function createDraftForCurrentUser(
        string $tournamentId,
        array $input
    ): string {

        // ตรวจสอบสิทธิ์ก่อน Validation และบันทึก

        $context = $this->getAuthorizedContext(
            $tournamentId
        );


        // รับเฉพาะข้อมูลข่าวที่อนุญาต

        $fields = self::validateDraftInput(
            $input
        );


        // Repository จะตรวจ Permission
        // และสถานะโครงการซ้ำใน Transaction

        return $this->writer->createDraft(

            $context['tournament_id'],

            $context['user_id'],

            $fields
        );
    }


    // ==========================================
    // 2. แก้ไขข่าวฉบับร่าง
    // ==========================================

    public function updateDraftForCurrentUser(
        string $tournamentId,
        string $postId,
        array $input
    ): bool {

        $context = $this->getAuthorizedContext(
            $tournamentId
        );


        // ตรวจสอบ Post Identifier

        if (!self::validId($postId)) {

            throw new DomainException(
                'ไม่พบข่าวสารที่ต้องการ',
                404
            );
        }


        // ตรวจสอบ Version ที่ผู้ใช้เปิดแก้ไข

        $expectedUpdatedAt =
            self::validateExpectedUpdatedAt(
                $input['expected_updated_at'] ?? null
            );


        // ตรวจสอบเนื้อหาข่าว

        $fields = self::validateDraftInput(
            $input
        );


        // Repository ตรวจ Post Scope,
        // Status และ Concurrency ภายใน Transaction

        return $this->writer->updateDraft(

            $context['tournament_id'],

            $context['user_id'],

            $postId,

            $expectedUpdatedAt,

            $fields
        );
    }


    // ==========================================
    // 3. Authentication และ Authorization
    // ==========================================

    private function getAuthorizedContext(
        string $tournamentId
    ): array {

        // --------------------------------------
        // 3.1 ตรวจสอบ Session
        // --------------------------------------

        $user = $this->auth->currentUser();

        if ($user === null) {

            throw new DomainException(
                'กรุณาเข้าสู่ระบบก่อน',
                401
            );
        }


        // --------------------------------------
        // 3.2 ตรวจสอบ Account Scope
        // --------------------------------------

        if (
            ($user['scope'] ?? null)
            !== 'TOURNAMENT'
        ) {

            throw new DomainException(
                'บัญชีนี้ไม่มีสิทธิ์จัดการข่าวสาร',
                403
            );
        }


        // --------------------------------------
        // 3.3 ตรวจสอบ Tournament ID
        // --------------------------------------

        if (!self::validId($tournamentId)) {

            throw new DomainException(
                'ไม่พบโครงการที่ต้องการ',
                404
            );
        }


        $userId = (string) $user['user_id'];


        // --------------------------------------
        // 3.4 ตรวจสมาชิกและ Permission
        // --------------------------------------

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
    // 4. Shared Draft Validation
    // ==========================================

    /**
     * ตรวจสอบข้อมูลโดยไม่อ่านหรือเขียนฐานข้อมูล
     *
     * ใช้ร่วมกันระหว่าง Create และ Update
     * และสามารถทดสอบ Validation แยกได้
     */
    public static function validateDraftInput(
        array $input
    ): array {

        $type = $input['post_type'] ?? null;

        if (
            !is_string($type)

            || !in_array(
                $type,
                self::POST_TYPES,
                true
            )
        ) {

            throw new DomainException(
                'กรุณาเลือกประเภทข่าวให้ถูกต้อง',
                422
            );
        }


        $title = self::validateText(

            $input['title'] ?? null,

            'หัวข้อข่าว',

            self::TITLE_LIMIT,

            true,

            false
        );


        $excerpt = self::validateText(

            $input['excerpt'] ?? null,

            'เนื้อหาย่อ',

            self::EXCERPT_LIMIT,

            false,

            true
        );


        $body = self::validateText(

            $input['body'] ?? null,

            'เนื้อหาข่าว',

            self::BODY_LIMIT,

            true,

            true
        );


        // Whitelist ข้อมูลที่อนุญาตให้เขียน
        //
        // ไม่รับ status, pinned, author_staff_id,
        // slug หรือ publish_at จากฟอร์มนี้

        return [

            'post_type' => $type,

            'title' => $title,

            'excerpt' => $excerpt,

            'body' => $body,

        ];
    }


    // ==========================================
    // 5. Text Validation
    // ==========================================

    private static function validateText(
        mixed $value,
        string $label,
        int $maxLength,
        bool $required,
        bool $multiline
    ): ?string {

        // Optional Field

        if ($value === null && !$required) {
            return null;
        }


        if (!is_string($value)) {

            throw new DomainException(
                $label . 'มีรูปแบบไม่ถูกต้อง',
                422
            );
        }


        // ตรวจขนาดก่อนประมวลผลข้อความ
        // UTF-8 ใช้สูงสุด 4 bytes ต่อ code point

        if (strlen($value) > $maxLength * 4) {

            throw new DomainException(
                $label . 'ยาวเกินกำหนด',
                422
            );
        }


        // ตรวจสอบ UTF-8

        if (preg_match('//u', $value) !== 1) {

            throw new DomainException(
                $label . 'มีอักขระไม่ถูกต้อง',
                422
            );
        }


        // ปรับ Line Ending จาก Windows
        // ให้เป็นรูปแบบเดียวกัน

        $value = str_replace(

            ["\r\n", "\r"],

            "\n",

            $value
        );


        // ปฏิเสธ Control Characters
        // อนุญาต Tab และ Newline สำหรับ Multiline

        $pattern = $multiline

            ? '/[\x00-\x08\x0B-\x1F\x7F\x{0080}-\x{009F}]/u'

            : '/[\x00-\x1F\x7F\x{0080}-\x{009F}]/u';


        if (preg_match($pattern, $value) === 1) {

            throw new DomainException(
                $label . 'มีอักขระที่ไม่อนุญาต',
                422
            );
        }


        // ตัดช่องว่างต้นและท้ายแบบ Unicode

        $value = preg_replace(
            '/\A[\s\p{Z}]+|[\s\p{Z}]+\z/u',
            '',
            $value
        );

        if ($value === null) {

            throw new DomainException(
                $label . 'มีรูปแบบไม่ถูกต้อง',
                422
            );
        }


        // ตรวจข้อความว่าง

        if ($value === '') {

            if ($required) {

                throw new DomainException(
                    'กรุณากรอก' . $label,
                    422
                );
            }

            return null;
        }


        // ตรวจจำนวนตัวอักษรภาษาไทยและ Unicode

        if (
            mb_strlen($value, 'UTF-8')
            > $maxLength
        ) {

            throw new DomainException(

                $label
                    . 'ต้องไม่เกิน '
                    . number_format($maxLength)
                    . ' ตัวอักษร',

                422
            );
        }


        return $value;
    }


    // ==========================================
    // 6. Concurrency Token Validation
    // ==========================================

    public static function validateExpectedUpdatedAt(
        mixed $value
    ): string {

        if (
            !is_string($value)

            || preg_match(

                '/\A[0-9]{4}-[0-9]{2}-[0-9]{2}'
                    . ' [0-9]{2}:[0-9]{2}:[0-9]{2}'
                    . '\.[0-9]{6}\z/',

                $value

            ) !== 1
        ) {

            throw new DomainException(
                'เวอร์ชันข้อมูลข่าวไม่ถูกต้อง '
                    . 'กรุณาโหลดข้อมูลล่าสุด',
                422
            );
        }


        $format = 'Y-m-d H:i:s.u';

        $datetime = DateTimeImmutable::createFromFormat(

            '!' . $format,

            $value,

            new DateTimeZone('UTC')
        );


        // ตรวจทั้งรูปแบบและค่าของวันเวลา

        if (
            $datetime === false

            || $datetime->format($format) !== $value

            || strcmp(
                $value,
                '1000-01-01 00:00:00.000000'
            ) < 0
        ) {

            throw new DomainException(
                'เวอร์ชันข้อมูลข่าวไม่ถูกต้อง',
                422
            );
        }


        return $value;
    }


    // ==========================================
    // 7. Identifier Validation
    // ==========================================

    private static function validId(
        string $id
    ): bool {

        return preg_match(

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
