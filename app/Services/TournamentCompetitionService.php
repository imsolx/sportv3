<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\TournamentRepository;
use App\Repositories\TournamentCompetitionRepository;
use DateTimeZone;
use DomainException;
use JsonException;

/**
 * Business Logic สำหรับจัดการแข่งขัน
 */
final class TournamentCompetitionService
{
    public const MATCH_BATCH_LIMIT = 512;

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

        $data['can_edit'] = $data['can_edit'] && !isset($_SESSION['role_preview']);
        return $data + $context + $this->preparation($data);
    }

    private function preparation(array $data): array
    {
        $recorders = [];
        foreach ($data['officials'] ?? [] as $official) {
            if ((int) $official['can_record'] === 1) {
                $recorders[$official['match_id']][$official['staff_id']] = $official['display_name'];
            }
        }

        $progress = [
            'stages' => count($data['stages']),
            'matches' => 0,
            'scheduled' => 0,
            'venues' => 0,
            'staffed' => 0,
            'incomplete' => 0,
        ];
        $matchPreparation = [];
        foreach ($data['matches'] as $match) {
            $id = $match['match_id'];
            if (isset($matchPreparation[$id])) {
                continue;
            }

            $scheduled = $match['starts_at'] !== null
                && $match['ends_at'] !== null
                && $match['starts_at'] < $match['ends_at'];
            $venue = (int) $match['venue_active'] === 1;
            $staff = $recorders[$id] ?? [];
            $matchPreparation[$id] = ['scheduled' => $scheduled, 'venue' => $venue, 'recorders' => $staff];

            if ($match['status'] === 'CANCELLED' || $match['purpose'] !== 'COMPETITION') {
                continue;
            }

            ++$progress['matches'];
            $progress['scheduled'] += (int) $scheduled;
            $progress['venues'] += (int) $venue;
            $progress['staffed'] += (int) ($staff !== []);
            $progress['incomplete'] += (int) (!$scheduled || !$venue || $staff === []);
        }

        return ['progress' => $progress, 'match_preparation' => $matchPreparation];
    }

    public function addVenue(string $tid, ?string $sid, array $input): array
    {
        $context = $this->context($tid);
        $name = $input['name'] ?? null;
        if (!is_string($name) || preg_match('//u', $name) !== 1 || trim($name) === ''
            || mb_strlen(trim($name), 'UTF-8') > 160) {
            throw new DomainException('กรุณาระบุชื่อสนามไม่เกิน 160 ตัวอักษร', 422);
        }
        $name = trim($name);
        $id = $this->competition->createVenue($tid, $this->id($sid), (string) $context['user']['user_id'], $name);
        return ['id' => $id, 'name' => $name];
    }

    private function schedulingInput(mixed $json): array
    {
        if (!is_string($json) || strlen($json) > 65536) {
            throw new DomainException('ข้อมูลการจัดตารางไม่ถูกต้อง', 422);
        }
        try {
            $input = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new DomainException('ไม่สามารถอ่านข้อมูลการจัดตารางได้', 422);
        }
        if (!is_array($input)) {
            throw new DomainException('ข้อมูลการจัดตารางไม่ถูกต้อง', 422);
        }
        return $input;
    }

    public function matchSchedule(string $tid, ?string $sid, mixed $json, bool $preview): array
    {
        $context = $this->context($tid);
        $input = $this->schedulingInput($json);
        $duration = $input['duration'] ?? '';
        $proposal = [
            'local_start' => $this->localStartInput($input),
            'duration_minutes' => $duration === '' ? null : CompetitionSchedule::minutes($duration, 1),
            'venue_id' => $this->id($input['venue_id'] ?? null),
        ];
        return $this->competition->scheduleMatch(
            $tid,
            $this->id($sid),
            (string) $context['user']['user_id'],
            $this->id($input['match_id'] ?? null),
            $this->matchVersion($input['expected_version'] ?? null),
            $proposal,
            $preview
        );
    }

    private function localStartInput(array $input): string
    {
        $date = $input['schedule_date'] ?? null;
        $time = $input['schedule_time'] ?? null;
        if (!is_string($date) || !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $date)
            || !is_string($time) || !preg_match('/\A[0-2][0-9]:[0-5][0-9]\z/', $time)) {
            throw new DomainException('กรุณาระบุวันและเวลาเริ่มแข่งขันแบบ 24 ชั่วโมง', 422);
        }
        return $date . 'T' . $time;
    }

    public function matchBatch(string $tid, ?string $sid, mixed $json, bool $preview): array
    {
        $context = $this->context($tid);
        $sid = $this->id($sid);
        $batch = $this->schedulingInput($json);
        $mode = $batch['mode'] ?? null;
        $matches = $batch['matches'] ?? null;
        if (!in_array($mode, ['schedule', 'assignment'], true) || !is_array($matches)
            || array_values($matches) !== $matches || $matches === [] || count($matches) > self::MATCH_BATCH_LIMIT) {
            throw new DomainException('เลือกรายการที่ต้องการดำเนินการ 1–' . self::MATCH_BATCH_LIMIT . ' แมตช์', 422);
        }

        $schedule = $mode === 'schedule';
        if ($schedule) {
            $zone = new DateTimeZone($context['tournament']['timezone_name']);
            $slot = CompetitionSchedule::localStart($this->localStartInput($batch), $zone);
            $duration = CompetitionSchedule::minutes($batch['duration'] ?? null, 1);
            $break = CompetitionSchedule::minutes($batch['break'] ?? null, 0);
            $venue = $this->id($batch['venue_id'] ?? null);
        } else {
            [$staff, $duty] = $this->official($batch['official'] ?? null);
            $values = [$staff, $duty, null, null];
        }

        $operations = [];
        $seen = [];
        foreach ($matches as $match) {
            $id = $this->id($match['id'] ?? null);
            $version = $this->matchVersion($match['version'] ?? null);
            if (isset($seen[$id])) {
                throw new DomainException('พบแมตช์ซ้ำในรายการที่เลือก', 422);
            }
            $seen[$id] = true;
            if ($schedule) {
                $end = CompetitionSchedule::endsAfter($slot, $duration * 60000000);
                $values = ['start_utc' => $slot, 'end_utc' => $end, 'venue_id' => $venue, 'timezone' => $zone->getName()];
                $slot = CompetitionSchedule::endsAfter($end, $break * 60000000);
            }
            $operations[] = compact('id', 'version', 'values');
        }

        $action = $schedule ? 'schedule_match' : 'assign_official';
        $results = $this->competition->manageMatches($tid, $sid, (string) $context['user']['user_id'], $action, $operations, $preview);
        if ($preview && $schedule) {
            foreach ($results as $index => &$result) {
                $values = $operations[$index]['values'];
                $result['start'] = $values['start_utc']->setTimezone($zone)->format('Y-m-d\TH:iP');
                $result['end'] = $values['end_utc']->setTimezone($zone)->format('Y-m-d\TH:iP');
            }
            unset($result);
        }
        return $results;
    }

    /** @return array{message: string, stage_id?: string} */
    public function execute(
        string $tid,
        ?string $sid,
        array $input
    ): array {

        $action = $input['action'] ?? null;
        if ($action === 'create_venue') {
            $this->addVenue($tid, $sid, $input);
            return ['message' => 'เพิ่มสนามแข่งขันแล้ว'];
        }

        $context = $this->context($tid);

        $sid = $this->id($sid);
        $uid = (string) $context['user']['user_id'];

        if (in_array($action, ['unschedule_match', 'assign_official', 'remove_official', 'swap_match_sides'], true)) {
            return ['message' => $this->matchOperation($tid, $sid, $uid, $action, $input)];
        }

        if ($action === 'create_advanced_plan') {
            [$format, $ids, $options] = $this->advancedInput($input);
            $replace = $this->replacement($input);
            $stageId = $this->competition->createStage($tid, $sid, $uid, $this->stageName($input['name'] ?? null), $format, $ids,
                null, $this->id($input['expected_rule_id'] ?? null), null, $options, $replace);
            return ['message' => $replace === null ? 'สร้างการแข่งขันสำเร็จ' : 'บันทึกแผนการแข่งขันใหม่แล้ว', 'stage_id' => $stageId];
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
            $revision = $newName === null ? $this->stageRevision($input['expected_revision'] ?? null) : null;
            $this->competition->manageStage($tid, $sid, $uid, $stageId, $expectedName, $newName, $revision);

            return $newName === null ? ['message' => 'ลบรอบการแข่งขันสำเร็จ']
                : ['message' => 'แก้ไขชื่อรอบการแข่งขันสำเร็จ', 'stage_id' => $stageId];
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

            $stageId = $this->competition->createStage(
                $tid,
                $sid,
                $uid,
                trim($name),
                $format,
                $ids
            );

            return ['message' => 'สร้างรอบการแข่งขันสำเร็จ', 'stage_id' => $stageId];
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

            return ['message' => "จับฉลากแบ่ง $count กลุ่มสำเร็จ", 'stage_id' => $stageId];
        }

        if ($action === 'generate_round_robin') {

            $stageId = $this->id($input['stage_id'] ?? null);
            $count = $this->competition->generateRoundRobin(
                $tid,
                $sid,
                $uid,
                $stageId
            );

            return ['message' => "สร้างคู่แข่งขันสำเร็จ $count แมตช์", 'stage_id' => $stageId];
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
    ): array {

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

        $replace = $this->replacement($input);
        $stageId = $this->competition->createStage(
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
            $replace
        );

        $message = $replace === null ? 'สร้างการแข่งขันสำเร็จ' : 'บันทึกแผนการแข่งขันใหม่แล้ว';
        return ['message' => "$message $matchCount แมตช์", 'stage_id' => $stageId];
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
        if (($input['confirm_replace'] ?? null) !== '1') {
            throw new DomainException('กรุณายืนยันการจัดรอบเดิมใหม่', 422);
        }
        return [$this->id($stage), $this->stageRevision($input['replace_revision'] ?? null)];
    }

    private function stageRevision(mixed $revision): string
    {
        return $revision === '0' ? '0' : $this->id($revision);
    }

    private function matchOperation(string $tid, string $sid, string $uid, string $action, array $input): string
    {
        $mid = $this->id($input['match_id'] ?? null);
        $version = $this->matchVersion($input['expected_version'] ?? null);
        $values = [];
        if ($action === 'assign_official' || $action === 'remove_official') {
            $staff = $action === 'assign_official' ? $this->official($input['official'] ?? null) : [null, null];
            $old = $action === 'remove_official' || ($input['old_official'] ?? '') !== ''
                ? $this->official($input['old_official'] ?? null) : [null, null];
            $values = [...$staff, ...$old];
        }
        $this->competition->manageMatch($tid, $sid, $uid, $mid, $version, $action, $values);
        return match ($action) {
            'unschedule_match' => 'ยกเลิกตารางแข่งขันแล้ว',
            'assign_official' => 'บันทึกการมอบหมายแล้ว',
            'remove_official' => 'นำการมอบหมายออกแล้ว',
            'swap_match_sides' => 'สลับลำดับทีมในคู่แข่งขันแล้ว',
        };
    }

    private function matchVersion(mixed $version): string
    {
        if (!is_string($version) || !preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\.\d{6}\z/', $version)) {
            throw new DomainException('กรุณาโหลดข้อมูลแมตช์ใหม่', 422);
        }
        return $version;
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
        if (!is_string($value) || preg_match('//u', $value) !== 1
            || trim($value) === '' || mb_strlen(trim($value), 'UTF-8') > 160) {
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
