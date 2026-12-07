<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\TournamentRepository;
use App\Repositories\TournamentTeamRepository;
use DomainException;

/**
 * ตรวจสอบข้อมูลและ Business Logic สำหรับจัดการทีม
 */
final class TournamentTeamService
{
    public function __construct(
        private AuthService $auth,
        private TournamentRepository $tournaments,
        private TournamentTeamRepository $teams
    ) {}

    private function context(
        string $tid
    ): array {
        $user = $this->auth->currentUser();

        if ($user === null) {
            throw new DomainException('กรุณาเข้าสู่ระบบ', 401);
        }

        if ($user['scope'] !== 'TOURNAMENT') {
            throw new DomainException('ไม่มีสิทธิ์เข้าถึง', 403);
        }

        $this->id($tid);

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
            throw new DomainException('ไม่มีสิทธิ์จัดการทีม', 403);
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

        $data = $this->teams->read(
            $tid,
            (string) $context['user']['user_id'],
            $sid
        );

        if (
            $data['role_code'] !== $context['tournament']['role_code']
            || $data['tournament_status'] !== $context['tournament']['status']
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

        $uid = (string) $context['user']['user_id'];
        $action = $input['action'] ?? null;

        if (!is_string($action)) {
            throw new DomainException('คำสั่งไม่ถูกต้อง', 422);
        }

        // เพิ่มทีมแบบ Matrix
        if ($action === 'bulk_add_entries') {

            return $this->executeBulkEntries(
                $tid,
                $this->id($sid),
                $uid,
                $input
            );
        }

        // จัดการทีมหลัก
        if (in_array($action, [
            'create_team',
            'update_team',
            'set_team_active',
        ], true)) {

            if (
                $context['tournament']['role_code']
                !== 'OPERATION_ADMIN'
            ) {
                throw new DomainException(
                    'ไม่มีสิทธิ์จัดการทีมหลัก',
                    403
                );
            }

            $data = [];

            if ($action !== 'create_team') {

                $data['team_id'] = $this->id(
                    $input['team_id'] ?? null
                );

                $data['expected_updated_at'] =
                    $this->version(
                        $input['expected_updated_at'] ?? null
                    );
            }

            if ($action === 'set_team_active') {

                $active = $input['is_active'] ?? null;

                if ($active !== '0' && $active !== '1') {
                    throw new DomainException(
                        'สถานะทีมไม่ถูกต้อง',
                        422
                    );
                }

                $data['is_active'] = (int) $active;
            } else {

                $color = $this->text(
                    $input['color_hex'] ?? '',
                    7
                );

                if (
                    $color !== null
                    && !preg_match('/\A#[0-9A-Fa-f]{6}\z/', $color)
                ) {
                    throw new DomainException('รหัสสีไม่ถูกต้อง', 422);
                }

                // สร้างรหัสภายในอัตโนมัติเมื่อเพิ่มทีมใหม่
                if ($action === 'create_team') {

                    $data['code'] = array_key_exists('code', $input)
                        ? $this->code($input['code'])
                        : 'TEAM_' . strtoupper(bin2hex(random_bytes(8)));
                }

                $data += [
                    'name' => $this->text(
                        $input['name'] ?? null,
                        160,
                        true
                    ),
                    'short_name' => $this->text(
                        $input['short_name'] ?? '',
                        40
                    ),
                    'color_hex' => $color,
                ];
            }

            $this->teams->writeTeam(
                $tid,
                $uid,
                $action,
                $data
            );

            return 'บันทึกข้อมูลทีมหลักสำเร็จ';
        }

        // จัดการทีมที่เข้าร่วมกีฬา
        if (!in_array($action, [
            'add_entry',
            'update_entry',
            'rename_entry',
            'set_entry_status',
        ], true)) {
            throw new DomainException('คำสั่งไม่ถูกต้อง', 422);
        }

        $sportId = $this->id($sid);

        $data = [];

        if ($action === 'add_entry') {

            $data['team_id'] = $this->id(
                $input['team_id'] ?? null
            );
        } else {

            $data['entry_id'] = $this->id(
                $input['entry_id'] ?? null
            );

            $data['expected_updated_at'] = $this->version(
                $input['expected_updated_at'] ?? null
            );
        }

        if ($action === 'rename_entry') {

            $data['display_name'] = $this->text(
                $input['display_name'] ?? '',
                160
            );
        }
        if ($action === 'rename_entry') {

            $data['display_name'] = $this->text(
                $input['display_name'] ?? '',
                160
            );
        } else

        if ($action === 'set_entry_status') {

            $status = $input['status'] ?? null;

            if (!in_array($status, [
                'REGISTERED',
                'CONFIRMED',
                'WITHDRAWN',
                'DISQUALIFIED',
            ], true)) {
                throw new DomainException('สถานะไม่ถูกต้อง', 422);
            }

            $data['status'] = $status;
        } else {

            $seed = $input['seed_no'] ?? '';

            if (
                !is_string($seed)
                || (
                    $seed !== ''
                    && !preg_match('/\A[1-9][0-9]{0,5}\z/', $seed)
                )
            ) {
                throw new DomainException(
                    'หมายเลขทีมวางไม่ถูกต้อง',
                    422
                );
            }

            $data += [
                'entry_code' => $this->code(
                    $input['entry_code'] ?? null
                ),
                'display_name' => $this->text(
                    $input['display_name'] ?? '',
                    160
                ),
                'seed_no' => $seed === '' ? null : (int) $seed,
            ];
        }

        $this->teams->writeEntry(
            $tid,
            $sportId,
            $uid,
            $action,
            $data
        );

        return 'บันทึกข้อมูลทีมที่เข้าร่วมกีฬาสำเร็จ';
    }

    // ตรวจสอบ Batch จาก Team Assignment Matrix

    private function executeBulkEntries(
        string $tid,
        string $sid,
        string $uid,
        array $input
    ): string {

        $payload = $input['entries_json'] ?? null;
        $count = $input['entry_count'] ?? null;
        $confirm = $input['confirm_new'] ?? '0';

        if (
            !is_string($payload)
            || strlen($payload) > 65536
            || !is_string($count)
            || !preg_match('/\A[1-9][0-9]{0,2}\z/', $count)
            || !in_array($confirm, ['0', '1'], true)
        ) {
            throw new DomainException(
                'ข้อมูลการจัดทีมไม่ถูกต้อง',
                422
            );
        }

        try {

            $entries = json_decode(
                $payload,
                true,
                16,
                JSON_THROW_ON_ERROR
            );
        } catch (\JsonException $e) {

            throw new DomainException(
                'รูปแบบข้อมูลทีมไม่ถูกต้อง',
                422
            );
        }

        if (
            !is_array($entries)
            || array_values($entries) !== $entries
            || count($entries) < 1
            || count($entries) > 200
            || count($entries) !== (int) $count
        ) {
            throw new DomainException(
                'จำนวนทีมที่เลือกไม่ถูกต้อง',
                422
            );
        }

        $rows = [];
        $seen = [];

        foreach ($entries as $entry) {

            if (!is_array($entry)) {
                throw new DomainException(
                    'ข้อมูลทีมไม่ถูกต้อง',
                    422
                );
            }

            $sportId = $this->id(
                $entry['tournament_sport_id'] ?? null
            );

            $teamId = $this->id(
                $entry['team_id'] ?? null
            );

            $code = $entry['entry_code'] ?? null;

            if (
                !is_string($code)
                || !preg_match('/\A[A-Z]\z/', $code)
            ) {
                throw new DomainException(
                    'รหัสทีมย่อยไม่ถูกต้อง',
                    422
                );
            }

            $key = "$sportId:$teamId:$code";

            if (isset($seen[$key])) {
                throw new DomainException(
                    'มีรายการทีมซ้ำในชุดข้อมูล',
                    422
                );
            }

            $seen[$key] = true;

            $rows[] = [
                'tournament_sport_id' => $sportId,
                'team_id' => $teamId,
                'entry_code' => $code,
            ];
        }

        $inserted = $this->teams->addEntriesBatch(
            $tid,
            $sid,
            $uid,
            $rows,
            $confirm === '1'
        );

        return 'เพิ่มทีมเข้าร่วมกีฬาเรียบร้อย '
            . $inserted
            . ' รายการ';
    }

    private function id(
        mixed $value
    ): string {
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

    private function code(
        mixed $value
    ): string {
        if (!is_string($value)) {
            throw new DomainException('กรุณาระบุรหัสทีม', 422);
        }

        $value = strtoupper(trim($value));

        if (!preg_match('/\A[A-Z0-9][A-Z0-9_-]{0,39}\z/', $value)) {
            throw new DomainException(
                'รหัสทีมต้องเป็นภาษาอังกฤษหรือตัวเลข',
                422
            );
        }

        return $value;
    }

    private function text(
        mixed $value,
        int $max,
        bool $required = false
    ): ?string {

        if (
            !is_string($value)
            || preg_match('//u', $value) !== 1
            || mb_strlen($value, 'UTF-8') > $max
        ) {
            throw new DomainException('ข้อความไม่ถูกต้อง', 422);
        }

        $value = trim($value);

        if ($required && $value === '') {
            throw new DomainException('กรุณาระบุชื่อทีม', 422);
        }

        return $value === '' ? null : $value;
    }

    private function version(
        mixed $value
    ): string {
        if (
            !is_string($value)
            || !preg_match(
                '/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(?:\.\d{1,6})?\z/',
                $value
            )
        ) {
            throw new DomainException('ข้อมูลเวอร์ชันไม่ถูกต้อง', 422);
        }

        return $value;
    }
}
