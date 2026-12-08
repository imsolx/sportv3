<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\TournamentRepository;
use App\Repositories\TournamentResultRepository;
use DomainException;


/**
 * Phase 3.8.2 — Score Processing Management
 *
 * หน้าที่:
 * - ตรวจสอบ Session, Role และขอบเขตโครงการ
 * - อ่านข้อมูลสำหรับหน้าบันทึกผลการแข่งขัน
 * - ตรวจสอบคำสั่ง Save Draft และ Submit
 * - ส่งข้อมูล Version ให้ Repository
 * - ป้องกันการเขียนข้อมูลผ่าน Role Preview
 *
 * Repository รับผิดชอบ Assignment,
 * Score Calculation, Transaction และ Audit Log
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


        // จำกัดขอบเขตของ Local Role Preview

        if (
            isset($_SESSION['role_preview'])

            && (string) ($user['tournament_id'] ?? '')
            !== $tid
        ) {

            throw new DomainException(
                'ไม่มีสิทธิ์เข้าถึงโครงการนี้ในโหมดทดสอบบทบาท',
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


        // ==========================================
        // Score Write Permission
        // ==========================================

        $isPreview = isset($_SESSION['role_preview']);

        // เปิดการเขียนเฉพาะการแข่งขันจริง
        // ที่ผ่าน Readiness และไม่ได้อยู่ใน Role Preview

        $canWrite =

            ($data['score_entry_ready'] ?? false) === true

            && !$isPreview;

        if ($isPreview) {

            $messages[] =
                'โหมดทดสอบบทบาทอนุญาตให้อ่านข้อมูลเท่านั้น';
        }


        // ==========================================
        // Prepare Optimistic Locking Versions
        // ==========================================

        $latestResult = $data['latest_result'];

        $writeVersions = [

            'match_version' =>
            (string) $matchContext['match_updated_at'],

            'result_id' => $latestResult === null

                ? '0'

                : (string) $latestResult['result_id'],

            'result_version' => $latestResult === null

                ? ''

                : (string) $latestResult['updated_at'],

        ];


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


                // Score Processing Permission

                'is_role_preview' => $isPreview,

                'can_edit' => $canWrite,

                'can_save' => $canWrite,

                'can_submit' => $canWrite,

                // Optimistic Locking Snapshot

                'write_versions' => $writeVersions,

            ]

        );
    }


    // ==========================================
    // Save SCORE Draft / Submit Result
    // ==========================================

    public function saveScoreForCurrentUser(
        mixed $tid,
        mixed $sid,
        mixed $mid,
        array $input
    ): array {

        // ======================================
        // 1. Validate Resource IDs
        // ======================================

        $tid = $this->id($tid);

        $sid = $this->id($sid);

        $mid = $this->id($mid);


        // ======================================
        // 2. Authentication & Authorization
        // ======================================

        $context = $this->context($tid);

        $user = $context['user'];

        // ห้ามเขียนข้อมูลใน Local Role Preview

        if (isset($_SESSION['role_preview'])) {

            throw new DomainException(
                'โหมดทดสอบบทบาทอนุญาตให้อ่านข้อมูลเท่านั้น',
                403
            );
        }

        // ใช้ User ID จาก Session เท่านั้น

        $uid = $this->id(
            (string) $user['user_id']
        );


        // ======================================
        // 3. Validate Action
        // ======================================

        $action = $input['action'] ?? null;

        if (
            !is_string($action)

            || !in_array(
                $action,
                ['save_draft', 'submit'],
                true
            )
        ) {

            throw new DomainException(
                'คำสั่งบันทึกผลการแข่งขันไม่ถูกต้อง',
                422
            );
        }


        // ======================================
        // 4. Validate Version Input
        // ======================================

        $matchVersion =
            $input['match_version'] ?? null;

        $resultId =
            $input['result_id'] ?? null;

        $resultVersion =
            $input['result_version'] ?? null;

        if (
            !is_string($matchVersion)

            || !is_string($resultId)

            || !is_string($resultVersion)
        ) {

            throw new DomainException(
                'ข้อมูลเวอร์ชันผลการแข่งขันไม่ถูกต้อง',
                422
            );
        }

        // ใช้ Version เดิมจากฟอร์ม
        // ห้ามแทนด้วย Version ล่าสุดโดยอัตโนมัติ

        $expected = [

            'match_version' => $matchVersion,

            'result_id' => $resultId,

            'result_version' => $resultVersion,

        ];


        // ======================================
        // 5. Validate Score Input
        // ======================================

        $scores = $input['scores'] ?? null;

        if (
            !is_array($scores)
            || count($scores) !== 2
        ) {

            throw new DomainException(
                'กรุณากรอกคะแนนของผู้แข่งขันทั้งสองทีม',
                422
            );
        }

        // ตรวจชนิดข้อมูลเบื้องต้น
        // ScoreCalculator จะตรวจ Participant ID,
        // DECIMAL และกติกาจริงอีกครั้ง

        foreach ($scores as $score) {

            if (!is_string($score)) {

                throw new DomainException(
                    'รูปแบบคะแนนการแข่งขันไม่ถูกต้อง',
                    422
                );
            }
        }


        // ======================================
        // 6. Validate Note Input
        // ======================================

        $note = $input['note'] ?? null;

        if (
            $note !== null

            && !is_string($note)
        ) {

            throw new DomainException(
                'รูปแบบหมายเหตุผลการแข่งขันไม่ถูกต้อง',
                422
            );
        }


        // ======================================
        // 7. Save Result Transaction
        // ======================================

        // Repository จะตรวจซ้ำทั้งหมด:
        // - Permission และ Assignment
        // - Tournament / Sport Status
        // - Result Revision
        // - Draft Ownership
        // - Optimistic Locking
        // - Scoring Rules
        // - Transaction และ Audit Log

        $result = $this->results->saveScore(

            $tid,

            $uid,

            $sid,

            $mid,

            $action,

            $expected,

            $scores,

            $note
        );


        // ======================================
        // 8. Prepare Success Response
        // ======================================

        $result['message'] =

            $result['status'] === 'SUBMITTED'

            ? 'ส่งผลการแข่งขันเพื่อตรวจสอบสำเร็จ'

            : 'บันทึกร่างผลการแข่งขันสำเร็จ';

        return $result;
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
