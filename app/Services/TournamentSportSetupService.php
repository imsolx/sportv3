<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\TournamentRepository;
use App\Repositories\TournamentSportSetupRepository;
use DomainException;

/**
 * ตรวจสอบสิทธิ์และข้อมูลการตั้งค่ากีฬา
 */
final class TournamentSportSetupService
{
    public const MODES = [
        'SCORE' => 'คะแนนสะสม',
        'SET' => 'คะแนนเป็นเซต',
        'ROUND' => 'คะแนนเป็นรอบ',
        'TIME' => 'จับเวลา',
        'DISTANCE' => 'วัดระยะทาง',
        'HEIGHT' => 'วัดความสูง',
    ];

    public function __construct(
        private AuthService $auth,
        private TournamentRepository $tournaments,
        private TournamentSportSetupRepository $setup
    ) {}

    private function context(string $tid, string $sid): array
    {
        $user = $this->auth->currentUser();

        if ($user === null) {
            throw new DomainException('กรุณาเข้าสู่ระบบ', 401);
        }

        if ($user['scope'] !== 'TOURNAMENT') {
            throw new DomainException('ไม่มีสิทธิ์เข้าถึง', 403);
        }

        $this->id($tid);
        $this->id($sid);

        $tournament = $this->tournaments->findOneForUser(
            $tid,
            (string) $user['user_id']
        );

        if ($tournament === null) {
            throw new DomainException('ไม่พบโครงการ', 404);
        }

        if ($tournament['role_code'] !== 'OPERATION_ADMIN') {
            throw new DomainException('ไม่มีสิทธิ์ตั้งค่ากีฬา', 403);
        }

        return [
            'user' => $user,
            'tournament' => $tournament,
        ];
    }

    public function get(string $tid, string $sid): array
    {
        $context = $this->context($tid, $sid);

        $data = $this->setup->read(
            $tid,
            $sid,
            (string) $context['user']['user_id']
        );

        return $data + $context + [
            'can_edit' =>
            $context['tournament']['status'] === 'DRAFT'
                && $data['sport']['competition_status'] === 'PREPARING'
                && !isset($_SESSION['role_preview']),
        ];
    }

    public function execute(
        string $tid,
        string $sid,
        array $input
    ): string {

        $context = $this->context($tid, $sid);
        $uid = (string) $context['user']['user_id'];
        $action = $input['action'] ?? null;

        if ($action === 'save_scheduling_defaults') {
            if (isset($_SESSION['role_preview'])) {
                throw new DomainException('โหมดทดสอบบทบาทเปิดให้อ่านข้อมูลเท่านั้น', 403);
            }
            $version = $input['expected_sport_version'] ?? null;
            if (!is_string($version) || !preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\.\d{6}\z/', $version)) {
                throw new DomainException('กรุณาโหลดข้อมูลรายการกีฬาใหม่', 422);
            }
            $duration = $input['default_match_duration_minutes'] ?? null;
            $break = $input['default_match_break_minutes'] ?? null;
            $this->setup->updateSchedulingDefaults(
                $tid, $sid, $uid, $version,
                $duration === '' ? null : CompetitionSchedule::minutes($duration, 1),
                $break === '' ? null : CompetitionSchedule::minutes($break, 0)
            );
            return 'บันทึกค่าเริ่มต้นการจัดตารางแล้ว';
        }

        if ($action === 'assign_manager' || $action === 'remove_manager') {

            $assign = $action === 'assign_manager';

            $this->setup->changeManager(
                $tid,
                $sid,
                $uid,
                $this->id($input['staff_id'] ?? null),
                $assign
            );

            return $assign
                ? 'มอบหมายผู้จัดการกีฬาสำเร็จ'
                : 'ถอนการมอบหมายสำเร็จ';
        }

        if ($action !== 'create_rule') {
            throw new DomainException('คำสั่งไม่ถูกต้อง', 422);
        }

        $mode = $input['scoring_mode'] ?? null;

        if (!is_string($mode) || !isset(self::MODES[$mode])) {
            throw new DomainException('รูปแบบคะแนนไม่ถูกต้อง', 422);
        }

        $version = $input['expected_version'] ?? null;

        if (
            !is_string($version)
            || !preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/', $version)
            || (int) $version >= 4294967295
        ) {
            throw new DomainException('เวอร์ชันกติกาไม่ถูกต้อง', 422);
        }

        $rankInput = $this->text(
            $input['rank_points'] ?? '',
            500
        );

        $rankPoints = [];

        // รูปแบบคะแนนอันดับ: 1:10, 2:7, 3:5
        if ($rankInput !== null) {

            $items = explode(',', $rankInput);

            if (count($items) > 20) {
                throw new DomainException(
                    'กำหนดคะแนนได้ไม่เกิน 20 อันดับต่อชุด',
                    422
                );
            }

            foreach ($items as $item) {

                $parts = explode(':', $item);

                if (count($parts) !== 2) {
                    throw new DomainException(
                        'รูปแบบคะแนนอันดับไม่ถูกต้อง',
                        422
                    );
                }

                $placement = trim($parts[0]);

                if (
                    !preg_match('/\A[1-9][0-9]{0,3}\z/', $placement)
                    || isset($rankPoints[(int) $placement])
                ) {
                    throw new DomainException(
                        'อันดับไม่ถูกต้องหรือซ้ำกัน',
                        422
                    );
                }

                $rankPoints[(int) $placement] =
                    $this->decimal(trim($parts[1]));
            }
        }

        $this->setup->createRule(
            $tid,
            $sid,
            $uid,
            [
                'expected_version' => (int) $version,
                'scoring_mode' => $mode,
                'lower_is_better' => $this->flag(
                    $input['lower_is_better'] ?? null
                ),
                'allow_draw' => $this->flag(
                    $input['allow_draw'] ?? null
                ),
                'win_points' => $this->decimal(
                    $input['win_points'] ?? null
                ),
                'draw_points' => $this->decimal(
                    $input['draw_points'] ?? null
                ),
                'loss_points' => $this->decimal(
                    $input['loss_points'] ?? null
                ),
                'measurement_unit' => $this->text(
                    $input['measurement_unit'] ?? '',
                    24
                ),
                'rules_text' => $this->text(
                    $input['rules_text'] ?? '',
                    4000
                ),
                'rank_points' => $rankPoints,
            ]
        );

        return 'บันทึกกติกาเวอร์ชันใหม่สำเร็จ';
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

    private function flag(mixed $value): int
    {
        if ($value !== '0' && $value !== '1') {
            throw new DomainException('ตัวเลือกไม่ถูกต้อง', 422);
        }

        return (int) $value;
    }

    private function decimal(mixed $value): string
    {
        if (
            !is_string($value)
            || !preg_match('/\A[0-9]{1,9}(?:\.[0-9]{1,3})?\z/', $value)
        ) {
            throw new DomainException('จำนวนคะแนนไม่ถูกต้อง', 422);
        }

        return $value;
    }

    private function text(mixed $value, int $max): ?string
    {
        if (
            !is_string($value)
            || preg_match('//u', $value) !== 1
            || mb_strlen($value, 'UTF-8') > $max
        ) {
            throw new DomainException('ข้อความไม่ถูกต้อง', 422);
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
