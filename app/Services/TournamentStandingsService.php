<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\TournamentRepository;
use App\Repositories\TournamentStandingsRepository;
use App\Services\Scoring\StandingsCalculator;
use DomainException;

/**
 * Standings Management — Service Layer
 *
 * - ตรวจสอบ Session และ Tournament Membership
 * - เชื่อม Repository กับ Calculator
 * - ตรวจสอบความสอดคล้องของ Authorization Snapshot
 * - เตรียมข้อมูลสำหรับหน้าตารางอันดับ
 * - รองรับ Empty State
 *
 * ไม่มีคำสั่งแก้ไขข้อมูลการแข่งขัน
 */
final class TournamentStandingsService
{
    // ==========================================
    // 1. Dependencies
    // ==========================================

    public function __construct(
        private AuthService $auth,
        private TournamentRepository $tournaments,
        private TournamentStandingsRepository $standings,
        private StandingsCalculator $calculator
    ) {}


    private const ALLOWED_ROLES = [
        'OPERATION_ADMIN',
        'SPORT_MANAGER',
    ];


    // ==========================================
    // 2. Authorization Context
    // ==========================================

    private function context(
        string $tid
    ): array {

        // อ่านบัญชีจาก Session จริง

        $user = $this->auth->currentUser();

        if ($user === null) {

            throw new DomainException(
                'กรุณาเข้าสู่ระบบ',
                401
            );
        }


        // อนุญาตเฉพาะบัญชีระดับ Tournament

        if (($user['scope'] ?? null) !== 'TOURNAMENT') {

            throw new DomainException(
                'ไม่มีสิทธิ์เข้าถึงตารางอันดับของโครงการ',
                403
            );
        }

        $uid = $this->id(
            $user['user_id'] ?? null
        );


        // ตรวจสอบสมาชิกโครงการที่ยัง ACTIVE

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


        // ตรวจสอบ Role ภายในโครงการ

        if (!in_array(
            $tournament['role_code'] ?? null,
            self::ALLOWED_ROLES,
            true
        )) {

            throw new DomainException(
                'ไม่มีสิทธิ์ดูตารางอันดับผ่านระบบจัดการการแข่งขัน',
                403
            );
        }

        return [

            'user' => $user,

            'user_id' => $uid,

            'tournament' => $tournament,
        ];
    }


    // ==========================================
    // 3. Get Standings Data
    // ==========================================

    public function get(
        mixed $tid,
        mixed $sid = null,
        mixed $stageId = null,
        mixed $groupId = null
    ): array {

        // 3.1 Validate Request IDs

        $tid = $this->id($tid);

        $sid = $this->optionalId($sid);

        $stageId = $this->optionalId($stageId);

        $groupId = $this->optionalId($groupId);


        // ตรวจสอบลำดับการเลือกบริบท

        if (
            ($stageId !== null && $sid === null)

            || ($groupId !== null && $stageId === null)
        ) {

            throw new DomainException(
                'กรุณาระบุกีฬาและรอบการแข่งขันให้ครบถ้วน',
                422
            );
        }


        // ======================================
        // 3.2 Session & Tournament Membership
        // ======================================

        $authContext = $this->context($tid);

        $user = $authContext['user'];

        $uid = $authContext['user_id'];

        $tournament = $authContext['tournament'];


        // ======================================
        // 3.3 Read Database Snapshot
        // ======================================

        // Repository ตรวจ Permission และ Sport
        // Assignment ซ้ำภายใน Read-only Snapshot

        $data = $this->standings->read(

            $tid,

            $uid,

            $sid,

            $stageId,

            $groupId
        );


        // ======================================
        // 3.4 Verify Authorization Snapshot
        // ======================================

        $actor = $data['actor'];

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


        // ======================================
        // 3.5 Calculate Standings
        // ======================================

        $standings = null;

        if ($data['context'] !== null) {

            $standings = $this->calculator->calculate(

                $data['context'],

                $data['entries'],

                $data['matches']
            );
        }


        // ======================================
        // 3.6 Resolve Display State
        // ======================================

        $display = $this->displayState(
            $data,
            $standings
        );


        // ======================================
        // 3.7 Prepare View Data
        // ======================================

        // ส่งเฉพาะข้อมูลที่ View จำเป็นต้องใช้
        // ไม่ส่งข้อมูลผลการแข่งขันดิบทั้งหมด

        return [

            // Authorization Context

            'user' => $user,

            'tournament' => $tournament,

            'role_code' => $actor['role_code'],

            'tournament_status' =>
            $actor['tournament_status'],


            // Dashboard Context

            'title' => 'ตารางอันดับคะแนน',

            'active_menu' => 'competitions',

            'active_tab' => 'standings',


            // Sport Selection

            'sports' => $data['sports'],

            'sport' => $data['sport'],

            'selected_sport_id' =>
            $data['selected_sport_id'],


            // Stage Selection

            'stages' => $data['stages'],

            'stage' => $data['stage'],

            'selected_stage_id' =>
            $data['selected_stage_id'],


            // Group Selection

            'groups' => $data['groups'],

            'group' => $data['group'],

            'selected_group_id' =>
            $data['selected_group_id'],


            // Standings Context

            'context' => $data['context'],

            'standings' => $standings,

            'has_standings' =>

            $standings !== null

                && $standings['rows'] !== [],


            // UI Display State

            'standings_state' => $display['state'],

            'standings_message' => $display['message'],

            'is_provisional' => true,


            // Match Progress

            'total_matches' =>

            $standings['total_matches'] ?? 0,

            'approved_matches' =>

            $standings['approved_matches'] ?? 0,

            'all_matches_approved' =>

            $standings['all_matches_approved'] ?? false,

            'ranking_policy' =>

            $standings['ranking_policy'] ?? null,
        ];
    }


    // ==========================================
    // 4. Standings Display State
    // ==========================================

    private function displayState(
        array $data,
        ?array $standings
    ): array {

        // 4.1 ไม่มีรายการกีฬาที่เข้าถึงได้

        if ($data['sport'] === null) {

            return [

                'state' => 'NO_SPORT',

                'message' =>
                'ยังไม่มีรายการกีฬาที่สามารถดูตารางอันดับได้',
            ];
        }


        // 4.2 ยังไม่มีรอบ ROUND_ROBIN

        if (
            $data['stage'] === null
            || $standings === null
        ) {

            return [

                'state' => 'NO_STAGE',

                'message' =>
                'ยังไม่มีรอบการแข่งขันแบบพบกันหมด',
            ];
        }


        // 4.3 ยังไม่มีทีมในรอบหรือกลุ่ม

        if ($standings['rows'] === []) {

            return [

                'state' => 'NO_ENTRIES',

                'message' =>
                'ยังไม่มีทีมเข้าร่วมในรอบหรือกลุ่มนี้',
            ];
        }


        // 4.4 มีทีมแต่ยังไม่มีคู่แข่งขัน

        if ($standings['total_matches'] === 0) {

            return [

                'state' => 'NO_MATCHES',

                'message' =>
                'ยังไม่มีคู่แข่งขันที่นำมาคำนวณตารางอันดับ',
            ];
        }


        // 4.5 มีคู่แข่งขันแต่ยังไม่มีผลอนุมัติ

        if ($standings['approved_matches'] === 0) {

            return [

                'state' => 'NO_APPROVED_RESULTS',

                'message' =>
                'ตารางอันดับจะอัปเดตเมื่อผลการแข่งขันได้รับการอนุมัติ',
            ];
        }


        // 4.6 อนุมัติผลครบตามแมตช์ที่จัดไว้

        if ($standings['all_matches_approved'] === true) {

            return [

                'state' => 'ALL_PLANNED_APPROVED',

                'message' =>
                'อนุมัติผลครบทุกแมตช์ที่จัดไว้ในขอบเขตนี้แล้ว',
            ];
        }


        // 4.7 อยู่ระหว่างการอนุมัติผล

        return [

            'state' => 'PARTIAL_RESULTS',

            'message' =>
            'ตารางอันดับคำนวณจากผลการแข่งขันที่อนุมัติแล้ว',
        ];
    }


    // ==========================================
    // 5. Optional ID Validation
    // ==========================================

    private function optionalId(
        mixed $value
    ): ?string {

        return $value === null

            ? null

            : $this->id($value);
    }


    // ==========================================
    // 6. BIGINT UNSIGNED Validation
    // ==========================================

    private function id(
        mixed $value
    ): string {

        $id = is_string($value)
            || is_int($value)

            ? (string) $value

            : '';

        if (

            !preg_match(
                '/\A[1-9][0-9]{0,19}\z/',
                $id
            )

            || (

                strlen($id) === 20

                && strcmp(
                    $id,
                    '18446744073709551615'
                ) > 0
            )
        ) {

            throw new DomainException(
                'รหัสข้อมูลไม่ถูกต้อง',
                422
            );
        }

        return $id;
    }
}
