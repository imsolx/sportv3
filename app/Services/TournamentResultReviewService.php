<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\PermissionRepository;
use App\Repositories\TournamentRepository;
use App\Repositories\TournamentResultReviewRepository;
use DomainException;

/**
 * Result Review Management — Service Layer
 *
 * หน้าที่:
 * - ตรวจสอบ Session, Role และ Permission
 * - อ่านรายการผลการแข่งขันที่ส่งตรวจสอบ
 * - ตรวจสอบคำสั่งและข้อมูลจาก Request
 * - ป้องกันการเขียนผ่าน Role Preview
 * - ส่ง Result Version ให้ Repository
 */
final class TournamentResultReviewService
{
    private const PERMISSION =
    'tournament.results.review';

    private const DECISIONS = [
        'APPROVE',
        'REJECT',
        'REQUEST_CHANGES',
    ];


    // ==========================================
    // 1. Dependencies
    // ==========================================

    public function __construct(
        private AuthService $auth,
        private TournamentRepository $tournaments,
        private PermissionRepository $permissions,
        private TournamentResultReviewRepository $reviews
    ) {}


    // ==========================================
    // 2. Authorization Context
    // ==========================================

    private function context(
        string $tid,
        bool $write = false
    ): array {

        $user = $this->auth->currentUser();

        if ($user === null) {

            throw new DomainException(
                'กรุณาเข้าสู่ระบบ',
                401
            );
        }

        $isPreview = isset($_SESSION['role_preview']);


        // 2.1 Role Preview Protection

        if ($write && $isPreview) {

            throw new DomainException(
                'โหมดทดสอบบทบาทอนุญาตให้อ่านข้อมูลเท่านั้น',
                403
            );
        }

        if (
            $isPreview

            && (string) ($user['tournament_id'] ?? '')
            !== $tid
        ) {

            throw new DomainException(
                'ไม่มีสิทธิ์เข้าถึงโครงการนี้ในโหมดทดสอบบทบาท',
                403
            );
        }


        // 2.2 Tournament Account Scope

        if (($user['scope'] ?? null) !== 'TOURNAMENT') {

            throw new DomainException(
                'ไม่มีสิทธิ์เข้าถึงระบบตรวจสอบผลการแข่งขัน',
                403
            );
        }

        $uid = $this->id(
            (string) $user['user_id']
        );


        // 2.3 Tournament Membership

        $tournament = $this->tournaments
            ->findOneForUser(
                $tid,
                $uid
            );

        if ($tournament === null) {

            throw new DomainException(
                'ไม่พบโครงการหรือไม่มีสิทธิ์เข้าถึง',
                404
            );
        }


        // 2.4 Role Authorization

        if (
            $tournament['role_code']
            !== 'OPERATION_ADMIN'
        ) {

            throw new DomainException(
                'เฉพาะผู้จัดการโครงการเท่านั้นที่ตรวจสอบผลได้',
                403
            );
        }


        // 2.5 Permission Authorization

        if (!$this->permissions
            ->hasTournamentPermission(
                $uid,
                $tid,
                self::PERMISSION
            )) {

            throw new DomainException(
                'ไม่มีสิทธิ์ตรวจสอบผลการแข่งขัน',
                403
            );
        }


        return [

            'user' => $user,

            'user_id' => $uid,

            'tournament' => $tournament,

            'is_role_preview' => $isPreview,

        ];
    }


    // ==========================================
    // 3. Get Result Review Workspace
    // ==========================================

    public function get(
        mixed $tid,
        mixed $resultId = null,
        mixed $page = 1
    ): array {

        $tid = $this->id($tid);

        $resultId = $resultId === null

            ? null

            : $this->id($resultId);

        $page = $this->validatePage($page);


        // 3.1 Check Session & Permission

        $authContext = $this->context($tid);

        $user = $authContext['user'];

        $uid = $authContext['user_id'];

        $tournament = $authContext['tournament'];

        $isPreview = $authContext['is_role_preview'];


        // 3.2 Read Results

        $data = $this->reviews->read(

            $tid,

            $uid,

            $resultId,

            $page
        );

        $actor = $data['actor'];


        // 3.3 Verify Authorization Snapshot

        if (

            (string) $actor['user_id'] !== $uid

            || (string) $actor['staff_id']
            !== (string) $tournament['staff_id']

            || $actor['role_code']
            !== $tournament['role_code']

            || $actor['tournament_status']
            !== $tournament['status']
        ) {

            throw new DomainException(
                'สิทธิ์หรือสถานะโครงการเปลี่ยนแปลง '
                    . 'กรุณาโหลดข้อมูลล่าสุด',
                409
            );
        }


        // 3.4 Resolve Review Actions

        $detail = $data['selected_result'];

        $canReview = false;

        $canApprove = false;

        $canReject = false;

        $canRequestChanges = false;

        $allowedDecisions = [];

        $messages = [];


        if ($detail !== null) {

            $messages =
                $detail['review_blockers'] ?? [];

            if (
                ($detail['approval_error'] ?? null)
                !== null
            ) {

                $messages[] =
                    $detail['approval_error'];
            }

            $canReview =

                !$isPreview

                && ($detail['can_review'] ?? false)
                === true;


            $canApprove =

                $canReview

                && ($detail['can_approve'] ?? false)
                === true;


            $canReject = $canReview;

            $canRequestChanges = $canReview;


            if ($canApprove) {

                $allowedDecisions[] = 'APPROVE';
            }

            if ($canReject) {

                $allowedDecisions[] = 'REJECT';
            }

            if ($canRequestChanges) {

                $allowedDecisions[] =
                    'REQUEST_CHANGES';
            }
        }


        if ($isPreview) {

            $messages[] =
                'โหมดทดสอบบทบาทอนุญาตให้อ่านข้อมูลเท่านั้น';
        }


        // ใช้ Permission ที่ Service คำนวณแล้ว
        // เป็นข้อมูลควบคุม View

        if ($detail !== null) {

            $detail['can_review'] = $canReview;

            $detail['can_approve'] = $canApprove;

            $data['selected_result'] = $detail;
        }


        // 3.5 Prepare View Context

        return array_merge(

            $data,

            [
                'user' => $user,

                'tournament' => $tournament,

                'role_code' => 'OPERATION_ADMIN',

                'title' => 'ตรวจสอบผลการแข่งขัน',

                'active_menu' => 'results-review',

                'is_role_preview' => $isPreview,

                'can_review' => $canReview,

                'can_approve' => $canApprove,

                'can_reject' => $canReject,

                'can_request_changes' =>
                $canRequestChanges,

                'allowed_decisions' =>
                $allowedDecisions,

                'review_messages' =>
                array_values(
                    array_unique($messages)
                ),

                'result_version' =>
                $detail === null

                    ? ''

                    : (string) $detail['result_version'],
            ]
        );
    }


    // ==========================================
    // 4. Execute Result Review
    // ==========================================

    public function reviewForCurrentUser(
        mixed $tid,
        mixed $resultId,
        array $input
    ): array {

        // 4.1 Validate Resource IDs

        $tid = $this->id($tid);

        $resultId = $this->id($resultId);


        // 4.2 Authentication & Write Permission

        $authContext = $this->context(
            $tid,
            true
        );

        $uid = $authContext['user_id'];


        // 4.3 Validate Decision

        $decision = $input['decision'] ?? null;

        if (

            !is_string($decision)

            || !in_array(
                $decision,
                self::DECISIONS,
                true
            )
        ) {

            throw new DomainException(
                'คำสั่งตรวจสอบผลการแข่งขันไม่ถูกต้อง',
                422
            );
        }


        // 4.4 Validate Original Result Version

        $expectedVersion =
            $input['result_version'] ?? null;

        if (

            !is_string($expectedVersion)

            || preg_match(

                '/\A[0-9]{4}-[0-9]{2}-[0-9]{2}'
                    . ' [0-9]{2}:[0-9]{2}:[0-9]{2}'
                    . '\.[0-9]{6}\z/',

                $expectedVersion

            ) !== 1
        ) {

            throw new DomainException(
                'ข้อมูลเวอร์ชันผลการแข่งขันไม่ถูกต้อง',
                422
            );
        }


        // 4.5 Validate Review Comment

        $comment = $input['comment'] ?? null;

        if (
            $comment !== null

            && !is_string($comment)
        ) {

            throw new DomainException(
                'รูปแบบความคิดเห็นไม่ถูกต้อง',
                422
            );
        }

        // Repository จะตรวจความยาว อักขระ
        // และเหตุผลของการไม่อนุมัติอีกครั้ง


        // 4.6 Execute Review Transaction

        // ใช้ User ID จาก Session
        // และ Version เดิมจาก Request เท่านั้น
        //
        // ห้ามใช้ Version ล่าสุดแทน Version
        // ที่ผู้ตรวจสอบเปิดอ่านก่อนหน้านี้

        $result = $this->reviews->review(

            $tid,

            $uid,

            $resultId,

            $expectedVersion,

            $decision,

            $comment
        );


        // 4.7 Prepare Success Message

        $result['message'] = match ($decision) {

            'APPROVE' =>
            'อนุมัติผลการแข่งขันสำเร็จ',

            'REJECT' =>
            'บันทึกการไม่อนุมัติผลการแข่งขันสำเร็จ',

            'REQUEST_CHANGES' =>
            'ส่งผลการแข่งขันกลับไปแก้ไขสำเร็จ',
        };

        return $result;
    }


    // ==========================================
    // 5. Pagination Validation
    // ==========================================

    private function validatePage(
        mixed $value
    ): int {

        if (is_int($value)) {

            $value = (string) $value;
        }

        if (

            !is_string($value)

            || preg_match(
                '/\A[1-9][0-9]{0,5}\z/',
                $value
            ) !== 1

            || (int) $value > 100000
        ) {

            throw new DomainException(
                'หมายเลขหน้าไม่ถูกต้อง',
                422
            );
        }

        return (int) $value;
    }


    // ==========================================
    // 6. BIGINT UNSIGNED Validation
    // ==========================================

    private function id(
        mixed $value
    ): string {

        if (

            !is_string($value)

            || preg_match(
                '/\A[1-9][0-9]{0,19}\z/',
                $value
            ) !== 1

            || (
                strlen($value) === 20

                && strcmp(
                    $value,
                    '18446744073709551615'
                ) > 0
            )
        ) {

            throw new DomainException(
                'รหัสอ้างอิงไม่ถูกต้อง',
                422
            );
        }

        return $value;
    }
}
