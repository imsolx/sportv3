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

    private function context(string $tid, bool $allowAssigned = false): array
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

        $roles = ['OPERATION_ADMIN', 'SPORT_MANAGER'];
        if ($allowAssigned) {
            $roles[] = 'MATCH_OFFICIAL';
        }
        if (!in_array(
            $tournament['role_code'],
            $roles,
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

        $context = $this->context($tid, true);

        if ($sid !== null) {
            $this->id($sid);
        }

        if ($context['tournament']['role_code'] === 'MATCH_OFFICIAL') {
            return $context + [
                'role_code' => 'MATCH_OFFICIAL',
                'selected_sport_id' => $sid,
                'can_edit' => false,
                'assigned_matches' => $this->competition->readAssignedMatches($tid, (string) $context['user']['user_id'], $sid),
            ];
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

        if ($action === 'create_venue') {
            $this->competition->createVenue($tid, $sid, $uid, $this->stageName($input['name'] ?? null));
            return 'เพิ่มสนามแข่งขันแล้ว';
        }

        if (in_array($action, ['schedule_match', 'unschedule_match', 'assign_official', 'remove_official'], true)) {
            return $this->matchOperation($tid, $sid, $uid, $action, $input);
        }

        if ($action === 'create_advanced_plan') {
            [$format, $ids, $options] = $this->advancedInput($input);
            $this->competition->createStage($tid, $sid, $uid, $this->stageName($input['name'] ?? null), $format, $ids,
                null, $this->id($input['expected_rule_id'] ?? null), null, $options, $this->replacement($input));
            return 'สร้างการแข่งขันสำเร็จ';
        }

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
                || $format !== 'ROUND_ROBIN'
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
            $manualMatches,
            null,
            $this->replacement($input)
        );


        return 'สร้างการแข่งขันสำเร็จ '
            . $matchCount
            . ' แมตช์';
    }



    public function previewAdvanced(string $tid, ?string $sid, array $input): array
    {
        $sid = $this->id($sid);
        $data = $this->get($tid, $sid);
        if (!$data['can_edit'] || (string) ($data['rule']['rule_id'] ?? '') !== $this->id($input['expected_rule_id'] ?? null)) {
            throw new DomainException('สถานะหรือกติกาเปลี่ยนแปลง กรุณาโหลดหน้าใหม่', 409);
        }
        [$format, $ids, $options] = $this->advancedInput($input);
        $available = array_column($data['entries'], 'team_id', 'entry_id');
        $teams = [];
        foreach ($ids as $id) {
            if (!isset($available[$id]) || isset($teams[$available[$id]])) {
                throw new DomainException('พบทีมที่ไม่พร้อมแข่งขันหรือทีมซ้ำ', 422);
            }
            $teams[$available[$id]] = true;
        }
        return CompetitionPlan::build($format, $ids, $options);
    }

    private function advancedInput(array $input): array
    {
        $format = $input['mode'] ?? null;
        $payload = $input['plan_json'] ?? null;
        if (!in_array($format, ['KNOCKOUT', 'HEATS'], true) || !is_string($payload) || strlen($payload) > 16384) {
            throw new DomainException('ข้อมูลแผนการแข่งขันไม่ถูกต้อง', 422);
        }
        try {
            $plan = json_decode($payload, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new DomainException('ไม่สามารถอ่านแผนการแข่งขันได้', 422);
        }
        if (!is_array($plan['entries'] ?? null) || array_values($plan['entries']) !== $plan['entries']
            || count($plan['entries']) > 32 || !is_array($plan['options'] ?? null)) {
            throw new DomainException('ข้อมูลทีมแข่งขันไม่ถูกต้อง', 422);
        }
        $options = $plan['options'];
        foreach (['seeds', 'slots', 'heats'] as $field) {
            if (!isset($options[$field])) {
                continue;
            }
            $lists = $field === 'heats' ? $options[$field] : [$options[$field]];
            if (!is_array($lists) || array_values($lists) !== $lists) {
                throw new DomainException('ข้อมูลการจัดทีมไม่ถูกต้อง', 422);
            }
            foreach ($lists as $list) {
                if (!is_array($list) || array_values($list) !== $list) {
                    throw new DomainException('ข้อมูลการจัดทีมไม่ถูกต้อง', 422);
                }
                foreach ($list as $value) {
                    if ($value !== null || $field === 'seeds') {
                        $this->id($value);
                    }
                }
            }
        }
        return [$format, array_map(fn ($value): string => $this->id($value), $plan['entries']), $options];
    }

    private function replacement(array $input): ?array
    {
        $stage = $input['replace_stage'] ?? '';
        if ($stage === '') {
            return null;
        }
        $name = $input['replace_name'] ?? null;
        if (($input['confirm_replace'] ?? null) !== '1' || !is_string($name) || !preg_match('/\A[0-9a-f]{64}\z/', $name)) {
            throw new DomainException('กรุณายืนยันการจัดรอบเดิมใหม่', 422);
        }
        return [$this->id($stage), $name];
    }

    private function matchOperation(string $tid, string $sid, string $uid, string $action, array $input): string
    {
        $mid = $this->id($input['match_id'] ?? null);
        $version = $input['expected_version'] ?? null;
        if (!is_string($version) || !preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\.\d{6}\z/', $version)) {
            throw new DomainException('กรุณาโหลดข้อมูลแมตช์ใหม่', 422);
        }
        $values = [];
        if ($action === 'schedule_match') {
            $start = $input['starts_at'] ?? null;
            $end = $input['ends_at'] ?? null;
            foreach ([$start, $end] as $value) {
                if (!is_string($value) || !preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}\z/', $value)) {
                    throw new DomainException('กรุณาระบุวันและเวลาแข่งขัน', 422);
                }
            }
            $values = [$start, $end, $this->id($input['venue_id'] ?? null)];
        } elseif ($action === 'assign_official' || $action === 'remove_official') {
            $staff = $action === 'assign_official' ? $this->official($input['official'] ?? null) : [null, null];
            $old = $action === 'remove_official' || ($input['old_official'] ?? '') !== ''
                ? $this->official($input['old_official'] ?? null) : [null, null];
            $values = [...$staff, ...$old];
        }
        $this->competition->manageMatch($tid, $sid, $uid, $mid, $version, $action, $values);
        return match ($action) {
            'schedule_match' => 'บันทึกตารางแข่งขันแล้ว',
            'unschedule_match' => 'ยกเลิกตารางแข่งขันแล้ว',
            'assign_official' => 'บันทึกการมอบหมายแล้ว',
            'remove_official' => 'นำการมอบหมายออกแล้ว',
        };
    }

    private function official(mixed $value): array
    {
        if (!is_string($value) || !preg_match('/\A([1-9][0-9]{0,19}):(MANAGER|REFEREE|SCORER|REVIEWER|PR)\z/', $value, $parts)) {
            throw new DomainException('กรุณาระบุเจ้าหน้าที่และหน้าที่', 422);
        }
        return [$this->id($parts[1]), $parts[2]];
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
