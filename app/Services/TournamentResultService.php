<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\TournamentRepository;
use App\Repositories\TournamentResultRepository;
use DomainException;

/**
 * Phase 3.8.1 — Result Management
 *
 * หน้าที่:
 * - ตรวจสอบผู้ใช้งานและสิทธิ์เข้าถึง
 * - ตรวจสอบรหัสอ้างอิง
 * - อ่านข้อมูลสำหรับหน้าบันทึกผลการแข่งขัน
 * - เตรียมข้อความแจ้งเตือนสำหรับ View
 *
 * Read-only Foundation
 */
final class TournamentResultService
{
    // ==========================================
    // 1. Dependencies
    // ==========================================

    public function __construct(
        private AuthService $auth,
        private TournamentRepository $tournaments,
        private TournamentResultRepository $results
    ) {}


    // ==========================================
    // 2. Supported Roles
    // ==========================================

    private const ALLOWED_ROLES = [
        'SPORT_MANAGER',
        'MATCH_OFFICIAL',
    ];


    // ==========================================
    // 3. Score Entry Blocker Messages
    // ==========================================

    private const BLOCKER_MESSAGES = [

        'SPORT_INACTIVE' =>
        'กีฬานี้ถูกปิดใช้งาน',

        'MATCH_NOT_READY' =>
        'แมตช์ยังไม่อยู่ในสถานะที่พร้อมบันทึกผล',

        'UNSUPPORTED_SCORE_CONTEXT' =>
        'รูปแบบการนับคะแนนนี้ยังไม่รองรับการบันทึกผล',

        'PARTICIPANTS_NOT_READY' =>
        'ข้อมูลทีมที่เข้าร่วมแข่งขันยังไม่ครบถ้วน',

        'DUPLICATE_TEAM' =>
        'พบทีมเดียวกันซ้ำในแมตช์การแข่งขัน',

        'PARTICIPANT_INACTIVE' =>
        'มีทีมที่ยังไม่ได้รับการยืนยันหรือถูกปิดใช้งาน',

        'UNRESOLVED_DEPENDENCIES' =>
        'กำลังรอผลการแข่งขันจากแมตช์ก่อนหน้า',

        'RESULT_ALREADY_APPROVED' =>
        'ผลการแข่งขันได้รับการอนุมัติแล้ว',

        'RESULT_PENDING_REVIEW' =>
        'ผลการแข่งขันอยู่ระหว่างการตรวจสอบ',

        'DRAFT_OWNED_BY_OTHER_STAFF' =>
        'มีเจ้าหน้าที่คนอื่นเป็นผู้บันทึกร่างผลการแข่งขัน',

        'OLDER_DRAFT_EXISTS' =>
        'พบข้อมูลร่างผลการแข่งขันจาก Revision ก่อนหน้า',

        'MULTIPLE_DRAFTS' =>
        'พบร่างผลการแข่งขันมากกว่าหนึ่งรายการ',

        'VOID_REQUIRES_CORRECTION_POLICY' =>
        'ผลการแข่งขันถูกยกเลิกและต้องดำเนินการตามขั้นตอนแก้ไขผล',

    ];


    // ==========================================
    // 4. Authorization Context
    // ==========================================

    private function context(
        string $tid
    ): array {

        $user = $this->auth->currentUser();

        if ($user === null) {

            throw new DomainException(
                'กรุณาเข้าสู่ระบบ',
                401
            );
        }

        if ($user['scope'] !== 'TOURNAMENT') {

            throw new DomainException(
                'ไม่มีสิทธิ์เข้าถึงระบบบันทึกผลการแข่งขัน',
                403
            );
        }

        $uid = (string) $user['user_id'];

        $tournament = $this->tournaments->findOneForUser(
            $tid,
            $uid
        );

        if ($tournament === null) {

            throw new DomainException(
                'ไม่พบโครงการ',
                404
            );
        }

        if (!in_array(
            $tournament['role_code'],
            self::ALLOWED_ROLES,
            true
        )) {

            throw new DomainException(
                'ไม่มีสิทธิ์บันทึกผลการแข่งขัน',
                403
            );
        }

        return [
            'user' => $user,
            'tournament' => $tournament,
        ];
    }


    // ==========================================
    // 5. Get Result Entry Data
    // ==========================================

    public function get(
        mixed $tid,
        mixed $sid,
        mixed $mid
    ): array {

        // ตรวจสอบรหัสอ้างอิงจาก Request

        $tid = $this->id($tid);
        $sid = $this->id($sid);
        $mid = $this->id($mid);


        // ตรวจสอบ Session และสมาชิกโครงการ

        $context = $this->context($tid);

        $user = $context['user'];

        $tournament = $context['tournament'];

        $uid = (string) $user['user_id'];


        // อ่านข้อมูลแมตช์จาก Repository
        // Repository ตรวจ Permission และ Assignment ซ้ำ

        $data = $this->results->read(
            $tid,
            $uid,
            $sid,
            $mid
        );

        $matchContext = $data['context'];


        // ตรวจสอบความสอดคล้องของสิทธิ์
        // ป้องกันการเปลี่ยน Role หรือสถานะระหว่างอ่านข้อมูล

        if (
            $matchContext['role_code']
            !== $tournament['role_code']

            || (string) $matchContext['staff_id']
            !== (string) $tournament['staff_id']

            || $matchContext['tournament_status']
            !== $tournament['status']
        ) {

            throw new DomainException(
                'สิทธิ์หรือสถานะโครงการเปลี่ยนแปลง กรุณาโหลดหน้าใหม่',
                409
            );
        }


        // เตรียมข้อความแจ้งเตือน

        $messages = $this->blockerMessages(
            $data['score_blockers']
        );


        // ตรวจสอบบริบทสำหรับ Demo

        $isDemoContext =

            $matchContext['tournament_status'] === 'DRAFT'

            && $matchContext['sport_status'] === 'PREPARING';


        // ตรวจสอบสถานะสำหรับการแข่งขันจริง

        if (!$data['operational_status_ready']) {

            $messages[] = $isDemoContext

                ? 'โครงการอยู่ระหว่างจัดเตรียม สามารถดูตัวอย่างหน้าบันทึกผลได้เท่านั้น'

                : 'โครงการหรือกีฬายังไม่อยู่ในสถานะดำเนินการแข่งขัน';
        }


        // เตรียมข้อมูลสำหรับ Endpoint และ View

        return array_merge(

            $data,

            [
                'user' => $user,

                'tournament' => $tournament,

                'role_code' =>
                $matchContext['role_code'],

                'selected_sport_id' => $sid,

                'selected_match_id' => $mid,

                'title' => 'บันทึกผลการแข่งขัน',

                'active_menu' => 'results-write',

                'scoring_mode' =>
                $matchContext['scoring_mode'],

                'is_demo_context' => $isDemoContext,

                'score_blocker_messages' =>
                array_values(array_unique($messages)),

                // ความพร้อมสำหรับหน้ากรอกคะแนน
                'can_preview_score_form' =>
                $data['score_entry_ready']
                    || $data['demo_context_ready'],

                // Phase นี้ยังไม่เปิดการเขียนผลจริง
                'can_edit' => false,

                'can_save' => false,

                'can_submit' => false,
            ]

        );
    }


    // ==========================================
    // 6. Convert Blockers to UI Messages
    // ==========================================

    private function blockerMessages(
        array $blockers
    ): array {

        $messages = [];

        foreach ($blockers as $code) {

            $messages[] =

                self::BLOCKER_MESSAGES[$code]

                ?? 'พบเงื่อนไขที่ไม่อนุญาตให้บันทึกผลการแข่งขัน';
        }

        return array_values(
            array_unique($messages)
        );
    }


    // ==========================================
    // 7. ID Validation
    // ==========================================

    private function id(
        mixed $value
    ): string {

        if (

            !is_string($value)

            || !preg_match(
                '/\A[1-9][0-9]{0,19}\z/',
                $value
            )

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
