<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\TournamentRepository;
use App\Repositories\TournamentCompetitionRepository;
use DomainException;

/**
 * Business Logic สำหรับจัดการแข่งขัน
 */
final class TournamentCompetitionService
{
    public const FORMATS = [
        'ROUND_ROBIN' => 'พบกันหมด',
        'KNOCKOUT' => 'แพ้คัดออก',
        'DOUBLE_ELIMINATION' => 'แพ้สองครั้งคัดออก',
        'HEATS' => 'แข่งขันแบบแบ่งชุด',
        'FINAL_CLASSIFICATION' => 'จัดอันดับผลการแข่งขัน',
    ];

    public function __construct(
        private AuthService $auth,
        private TournamentRepository $tournaments,
        private TournamentCompetitionRepository $competition
    ) {}

    private function context(string $tid): array
    {
        $this->id($tid);

        $user = $this->auth->currentUser();

        if ($user === null) {
            throw new DomainException('กรุณาเข้าสู่ระบบ', 401);
        }

        if ($user['scope'] !== 'TOURNAMENT') {
            throw new DomainException('ไม่มีสิทธิ์เข้าถึง', 403);
        }

        $tournament = $this->tournaments->findOneForUser(
            $tid,
            (string) $user['user_id']
        );

        if ($tournament === null) {
            throw new DomainException('ไม่พบโครงการ', 404);
        }

        if (!in_array(
            $tournament['role_code'],
            ['OPERATION_ADMIN', 'SPORT_MANAGER'],
            true
        )) {
            throw new DomainException(
                'ไม่มีสิทธิ์จัดการแข่งขัน',
                403
            );
        }

        return compact('user', 'tournament');
    }

    public function get(
        string $tid,
        ?string $sid
    ): array {

        $context = $this->context($tid);

        if ($sid !== null) {
            $this->id($sid);
        }

        $data = $this->competition->read(
            $tid,
            (string) $context['user']['user_id'],
            $sid
        );

        if (
            $data['role_code']
            !== $context['tournament']['role_code']
            || $data['tournament_status']
            !== $context['tournament']['status']
        ) {
            throw new DomainException(
                'สิทธิ์หรือสถานะโครงการเปลี่ยนแปลง',
                409
            );
        }

        return $data + $context;
    }

    public function execute(
        string $tid,
        ?string $sid,
        array $input
    ): string {

        $context = $this->context($tid);

        $sid = $this->id($sid);
        $uid = (string) $context['user']['user_id'];
        $action = $input['action'] ?? null;

        if ($action === 'rename_stage' || $action === 'delete_stage') {
            $stageId = $this->id($input['stage_id'] ?? null);
            $expectedName = $input['expected_name'] ?? null;
            if (!is_string($expectedName) || preg_match('/\A[0-9a-f]{64}\z/', $expectedName) !== 1) {
                throw new DomainException('กรุณาโหลดรอบการแข่งขันใหม่ก่อนบันทึก', 422);
            }
            $newName = $action === 'rename_stage'
                ? $this->stageName($input['name'] ?? null)
                : null;
            $this->competition->manageStage($tid, $sid, $uid, $stageId, $expectedName, $newName);

            return $newName === null ? 'ลบรอบการแข่งขันสำเร็จ' : 'แก้ไขชื่อรอบการแข่งขันสำเร็จ';
        }

        if ($action === 'create_competition_plan') {

            return $this->createCompetitionPlan(
                $tid,
                $sid,
                $uid,
                $input
            );
        }

        if ($action === 'create_stage') {

            $name = $input['name'] ?? null;
            $format = $input['format'] ?? null;
            $entries = $input['entry_ids'] ?? null;

            if (
                !is_string($name)
                || preg_match('//u', $name) !== 1
                || trim($name) === ''
                || mb_strlen(trim($name), 'UTF-8') > 160
                || !is_string($format)
                || !isset(self::FORMATS[$format])
                || !is_array($entries)
                || count($entries) < 2
                || count($entries) > 64
            ) {
                throw new DomainException(
                    'กรุณาระบุชื่อรอบ รูปแบบ และเลือกทีม 2–64 ทีม',
                    422
                );
            }

            if (
                $format === 'ROUND_ROBIN'
                && count($entries) > 32
            ) {
                throw new DomainException(
                    'รอบพบกันหมดรองรับสูงสุด 32 ทีม',
                    422
                );
            }

            $ids = [];

            foreach ($entries as $entry) {
                $ids[] = $this->id($entry);
            }

            if (count(array_unique($ids)) !== count($ids)) {
                throw new DomainException(
                    'มีทีมที่เลือกซ้ำกัน',
                    422
                );
            }

            $this->competition->createStage(
                $tid,
                $sid,
                $uid,
                trim($name),
                $format,
                $ids
            );

            return 'สร้างรอบการแข่งขันสำเร็จ';
        }

        if ($action === 'draw_groups') {

            $stageId = $this->id(
                $input['stage_id'] ?? null
            );

            $groupCount = $input['group_count'] ?? null;

            if (
                !is_string($groupCount)
                || !preg_match(
                    '/\A(?:[2-9]|1[0-6])\z/',
                    $groupCount
                )
            ) {
                throw new DomainException(
                    'จำนวนกลุ่มไม่ถูกต้อง',
                    422
                );
            }

            $count = $this->competition->drawGroups(
                $tid,
                $sid,
                $uid,
                $stageId,
                (int) $groupCount
            );

            return "จับฉลากแบ่ง $count กลุ่มสำเร็จ";
        }

        if ($action === 'generate_round_robin') {

            $count = $this->competition->generateRoundRobin(
                $tid,
                $sid,
                $uid,
                $this->id($input['stage_id'] ?? null)
            );

            return "สร้างคู่แข่งขันสำเร็จ $count แมตช์";
        }

        throw new DomainException('คำสั่งไม่ถูกต้อง', 422);
    }


    /**
     * ตรวจสอบแผนการแข่งขันจาก Wizard
     */
    private function createCompetitionPlan(
        string $tid,
        string $sid,
        string $uid,
        array $input
    ): string {

        $name = $input['name'] ?? null;
        $mode = $input['mode'] ?? null;
        $payload = $input['plan_json'] ?? null;

        $ruleId = $this->id(
            $input['expected_rule_id'] ?? null
        );

        if (
            !is_string($name)
            || preg_match('//u', $name) !== 1
            || trim($name) === ''
            || mb_strlen(trim($name), 'UTF-8') > 160
            || !in_array($mode, ['LEAGUE', 'GROUP'], true)
            || !is_string($payload)
            || strlen($payload) > 16384
        ) {
            throw new DomainException(
                'ข้อมูลแผนการแข่งขันไม่ถูกต้อง',
                422
            );
        }

        try {
            $plan = json_decode(
                $payload,
                true,
                8,
                JSON_THROW_ON_ERROR
            );
        } catch (\JsonException $e) {
            throw new DomainException(
                'ไม่สามารถอ่านแผนการแข่งขันได้',
                422
            );
        }

        if (
            !is_array($plan)
            || array_values($plan) !== $plan
            || count($plan) > 16
            || ($mode === 'LEAGUE' && count($plan) !== 1)
            || ($mode === 'GROUP' && count($plan) < 2)
        ) {
            throw new DomainException(
                'จำนวนกลุ่มไม่ตรงกับรูปแบบการแข่งขัน',
                422
            );
        }

        $ids = [];
        $seen = [];
        $normalized = [];
        $matchCount = 0;

        foreach ($plan as $group) {

            if (
                !is_array($group)
                || array_values($group) !== $group
                || count($group) < 2
                || count($group) > 32
            ) {
                throw new DomainException(
                    'แต่ละกลุ่มต้องมีอย่างน้อย 2 ทีม',
                    422
                );
            }

            $members = [];

            foreach ($group as $value) {

                $id = $this->id($value);

                if (isset($seen[$id])) {
                    throw new DomainException(
                        'มีทีมซ้ำในแผนการแข่งขัน',
                        422
                    );
                }

                $seen[$id] = true;
                $members[] = $id;
                $ids[] = $id;
            }

            $normalized[] = $members;

            $n = count($members);

            $matchCount += intdiv($n * ($n - 1), 2);
        }

        if (count($ids) < 2 || count($ids) > 32) {
            throw new DomainException(
                'รองรับทีมแข่งขัน 2–32 ทีมต่อรอบ',
                422
            );
        }


        $pairingMethod = $input['pairing_method'] ?? 'AUTO';

        if (!in_array(
            $pairingMethod,
            ['AUTO', 'MANUAL'],
            true
        )) {
            throw new DomainException(
                'วิธีจัดคู่แข่งขันไม่ถูกต้อง',
                422
            );
        }

        $manualMatches = null;

        if ($pairingMethod === 'MANUAL') {

            $matchPayload = $input['manual_matches_json'] ?? null;

            if (
                !is_string($matchPayload)
                || $matchPayload === ''
                || strlen($matchPayload) > 65536
            ) {
                throw new DomainException(
                    'ไม่พบข้อมูลคู่แข่งขันที่กำหนดเอง',
                    422
                );
            }

            try {

                $manualMatches = json_decode(
                    $matchPayload,
                    true,
                    8,
                    JSON_THROW_ON_ERROR
                );
            } catch (\JsonException $e) {

                throw new DomainException(
                    'รูปแบบคู่แข่งขันไม่ถูกต้อง',
                    422
                );
            }

            if (!is_array($manualMatches)) {

                throw new DomainException(
                    'ข้อมูลคู่แข่งขันไม่ถูกต้อง',
                    422
                );
            }
        }

        $this->competition->createStage(
            $tid,
            $sid,
            $uid,
            trim($name),
            'ROUND_ROBIN',
            $ids,
            $normalized,
            $ruleId,
            $manualMatches
        );


        return 'สร้างการแข่งขันสำเร็จ '
            . $matchCount
            . ' แมตช์';
    }



    private function stageName(mixed $value): string
    {
        if (
            !is_string($value) || preg_match('//u', $value) !== 1
            || trim($value) === '' || mb_strlen(trim($value), 'UTF-8') > 160
        ) {
            throw new DomainException('กรุณาระบุชื่อรอบการแข่งขันไม่เกิน 160 ตัวอักษร', 422);
        }
        return trim($value);
    }

    private function id(mixed $value): string
    {
        if (
            !is_string($value)
            || !preg_match('/\A[1-9][0-9]{0,19}\z/', $value)
            || (
                strlen($value) === 20
                && strcmp($value, '18446744073709551615') > 0
            )
        ) {
            throw new DomainException('รหัสอ้างอิงไม่ถูกต้อง', 422);
        }

        return $value;
    }
}
