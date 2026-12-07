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
