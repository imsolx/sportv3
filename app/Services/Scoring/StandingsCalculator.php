<?php

declare(strict_types=1);

namespace App\Services\Scoring;

use DomainException;

/**
 * Standings MVP: SCORE / ROUND_ROBIN.
 *
 * คำนวณหนึ่ง Stage/Group จาก Snapshot
 * ที่ Backend ตรวจสอบสิทธิ์แล้ว
 *
 * ไม่อ่านหรือเขียนฐานข้อมูล
 * ไม่ใช้ Float สำหรับ DECIMAL
 */
final class StandingsCalculator
{
    public function calculate(
        array $context,
        array $entries,
        array $matches
    ): array {

        if (($context['stage_format'] ?? null) !== 'ROUND_ROBIN') {
            throw new DomainException(
                'ยังไม่รองรับตารางอันดับรูปแบบนี้',
                409
            );
        }

        $scope = $this->scope($context);

        $rows = [];
        $teams = [];
        $seenMatches = [];
        $seenResults = [];

        $total = 0;
        $approved = 0;


        // ==========================================
        // 1. Initialize Standings
        // ==========================================

        // เริ่มต้นทุกทีมในรอบหรือกลุ่มด้วยค่า 0

        foreach ($entries as $entry) {

            $this->assertScope($scope, $entry);

            $id = $this->id($entry['entry_id'] ?? null);
            $team = $this->id($entry['team_id'] ?? null);

            if (isset($rows[$id]) || isset($teams[$team])) {

                throw new DomainException(
                    'พบทีมซ้ำในตารางอันดับ',
                    409
                );
            }

            if (
                ($entry['entry_status'] ?? null) !== 'CONFIRMED'
                || !$this->flag($entry['team_is_active'] ?? null)
            ) {

                throw new DomainException(
                    'ยังไม่รองรับนโยบายทีมถอนตัวหรือไม่พร้อมแข่งขัน',
                    409
                );
            }

            $teams[$team] = true;

            $rows[$id] = [
                'entry_id' => $id,
                'team_id' => $team,
                'team_name' => (string) $entry['team_name'],
                'color_hex' => $entry['color_hex'] ?? null,

                'played' => 0,
                'won' => 0,
                'drawn' => 0,
                'lost' => 0,

                'score_for' => '0',
                'score_against' => '0',
                'points' => '0',
            ];
        }


        // ==========================================
        // 2. Process Approved Results
        // ==========================================

        foreach ($matches as $match) {

            $this->assertScope($scope, $match);

            $mid = $this->id($match['match_id'] ?? null);

            if (isset($seenMatches[$mid])) {

                throw new DomainException(
                    'พบแมตช์ซ้ำ',
                    409
                );
            }

            $seenMatches[$mid] = true;

            $status = $match['match_status'] ?? null;
            $resultStatus = $match['result_status'] ?? null;

            if (
                !in_array(
                    $status,
                    [
                        'DRAFT',
                        'SCHEDULED',
                        'LIVE',
                        'FINISHED',
                        'POSTPONED',
                        'CANCELLED',
                    ],
                    true
                )
                || !in_array(
                    $resultStatus,
                    [
                        null,
                        'DRAFT',
                        'SUBMITTED',
                        'APPROVED',
                        'REJECTED',
                        'VOID',
                    ],
                    true
                )
            ) {

                throw new DomainException(
                    'สถานะการแข่งขันไม่ถูกต้อง',
                    409
                );
            }


            // ไม่นับแมตช์ที่ถูกยกเลิก

            if (
                $status === 'CANCELLED'
                && $resultStatus !== 'APPROVED'
            ) {
                continue;
            }


            // จำกัดขอบเขต SCORE / ROUND_ROBIN

            if (
                ($match['purpose'] ?? null) !== 'COMPETITION'
                || ($match['scoring_mode'] ?? null) !== 'SCORE'
            ) {

                throw new DomainException(
                    'รองรับเฉพาะ SCORE แบบพบกันหมด',
                    409
                );
            }

            ++$total;


            // ไม่นำผลที่ยังไม่อนุมัติมาคำนวณ

            if ($resultStatus !== 'APPROVED') {
                continue;
            }

            if ($status !== 'FINISHED') {

                throw new DomainException(
                    'ผลอนุมัติไม่ตรงกับสถานะแมตช์',
                    409
                );
            }


            // ป้องกัน Result ซ้ำ

            $rid = $this->id($match['result_id'] ?? null);

            if (isset($seenResults[$rid])) {

                throw new DomainException(
                    'พบผลการแข่งขันซ้ำ',
                    409
                );
            }

            $seenResults[$rid] = true;

            $this->id($match['rule_id'] ?? null);


            // ======================================
            // 2.1 Match Rule Points
            // ======================================

            // ใช้แต้มตาม rule_id ของแมตช์
            // ไม่ใช่กติกาเวอร์ชันล่าสุด

            $points = [

                'WIN' => $this->units(
                    $match['win_points'] ?? null,
                    9,
                    3
                ),

                'DRAW' => $this->units(
                    $match['draw_points'] ?? null,
                    9,
                    3
                ),

                'LOSS' => $this->units(
                    $match['loss_points'] ?? null,
                    9,
                    3
                ),
            ];

            $lower = $this->flag(
                $match['lower_is_better'] ?? null
            );

            $allowDraw = $this->flag(
                $match['allow_draw'] ?? null
            );


            // ======================================
            // 2.2 Validate Match Participants
            // ======================================

            $participants = $match['participants'] ?? [];
            $lines = $match['result_lines'] ?? [];

            if (
                count($participants) !== 2
                || count($lines) !== 2
            ) {

                throw new DomainException(
                    'ผลอนุมัติต้องมีผู้แข่งขันและคะแนนสองรายการ',
                    409
                );
            }

            $slots = [];
            $participantIds = [];

            foreach ($participants as $p) {

                $eid = $this->id($p['entry_id'] ?? null);
                $pid = $this->id($p['participant_id'] ?? null);
                $slot = $p['slot_no'] ?? null;

                if (
                    !in_array($slot, [1, '1', 2, '2'], true)
                    || isset($slots[(int) $slot])
                    || isset($participantIds[$pid])
                    || !isset($rows[$eid])
                ) {

                    throw new DomainException(
                        'ผู้แข่งขันไม่ตรงกับรอบหรือกลุ่ม',
                        409
                    );
                }

                $slots[(int) $slot] = [
                    'entry_id' => $eid,
                    'participant_id' => $pid,
                ];

                $participantIds[$pid] = true;
            }

            if ($slots[1]['entry_id'] === $slots[2]['entry_id']) {

                throw new DomainException(
                    'ทีมแข่งขันซ้ำกันในแมตช์',
                    409
                );
            }


            // ======================================
            // 2.3 Validate Result Lines
            // ======================================

            $byParticipant = [];

            foreach ($lines as $line) {

                $pid = $this->id(
                    $line['participant_id'] ?? null
                );

                if (
                    $this->id($line['result_id'] ?? null) !== $rid
                    || !isset($participantIds[$pid])
                    || isset($byParticipant[$pid])
                    || ($line['placement'] ?? null) !== null
                ) {

                    throw new DomainException(
                        'รายการคะแนนไม่ตรงกับผลที่อนุมัติ',
                        409
                    );
                }

                $byParticipant[$pid] = [

                    'score' => $this->units(
                        $line['score_value'] ?? null,
                        12,
                        6
                    ),

                    'outcome' => $line['outcome'] ?? null,
                ];
            }

            $a = $byParticipant[$slots[1]['participant_id']];

            $b = $byParticipant[$slots[2]['participant_id']];


            // ======================================
            // 2.4 Verify Outcome
            // ======================================

            // ตรวจความสอดคล้องของ Outcome
            // ไม่แก้ไขผลที่อนุมัติแล้ว

            $cmp = $this->compare(
                $a['score'],
                $b['score']
            );

            if ($cmp === 0) {

                if (!$allowDraw) {

                    throw new DomainException(
                        'ผลเสมอไม่ตรงกับกติกา',
                        409
                    );
                }

                $expected = ['DRAW', 'DRAW'];
            } else {

                $firstWins = $lower
                    ? $cmp < 0
                    : $cmp > 0;

                $expected = $firstWins
                    ? ['WIN', 'LOSS']
                    : ['LOSS', 'WIN'];
            }

            if (
                [$a['outcome'], $b['outcome']]
                !== $expected
            ) {

                throw new DomainException(
                    'Outcome ของผลอนุมัติไม่ตรงกับคะแนน',
                    409
                );
            }


            // ======================================
            // 3. Accumulate Statistics
            // ======================================

            // สะสมสถิติหลังตรวจผลครบทั้งสองทีม

            foreach ([1, 2] as $slot) {

                $eid = $slots[$slot]['entry_id'];

                $own = $slot === 1 ? $a : $b;
                $other = $slot === 1 ? $b : $a;

                $outcome = $own['outcome'];

                $column = [
                    'WIN' => 'won',
                    'DRAW' => 'drawn',
                    'LOSS' => 'lost',
                ][$outcome];

                ++$rows[$eid]['played'];
                ++$rows[$eid][$column];


                $rows[$eid]['score_for'] = $this->add(
                    $rows[$eid]['score_for'],
                    $own['score']
                );

                $rows[$eid]['score_against'] = $this->add(
                    $rows[$eid]['score_against'],
                    $other['score']
                );

                $rows[$eid]['points'] = $this->add(
                    $rows[$eid]['points'],
                    $points[$outcome]
                );
            }

            ++$approved;
        }


        // ==========================================
        // 4. Sort & Rank
        // ==========================================

        // เรียงแต้มมากไปน้อย
        // แต้มเท่ากันให้ใช้อันดับร่วม

        $rows = array_values($rows);

        usort(
            $rows,
            fn(array $a, array $b): int =>

            $this->compare(
                $b['points'],
                $a['points']
            )

                ?: $this->compare(
                    $a['entry_id'],
                    $b['entry_id']
                )
        );


        // นับจำนวนทีมที่มีแต้มเท่ากัน

        $counts = [];

        foreach ($rows as $row) {

            $key = 'p:' . $row['points'];

            $counts[$key] =
                ($counts[$key] ?? 0) + 1;
        }

        $previous = null;
        $rank = 0;

        foreach ($rows as $i => &$row) {

            $p = $row['points'];

            if ($p !== $previous) {
                $rank = $i + 1;
            }

            $row['rank'] = $rank;

            $row['is_tied'] =
                $counts['p:' . $p] > 1;

            $previous = $p;


            // คำนวณผลต่างคะแนนแบบ Signed Decimal

            $for = $row['score_for'];
            $against = $row['score_against'];

            $negative =
                $this->compare($for, $against) < 0;

            $diff = $negative

                ? $this->subtract($against, $for)

                : $this->subtract($for, $against);

            $row['score_difference'] =
                ($negative ? '-' : '')
                . $this->decimal($diff, 6);


            // คืนรูป DECIMAL ตาม Scale ของ Schema

            $row['score_for'] = $this->decimal(
                $for,
                6
            );

            $row['score_against'] = $this->decimal(
                $against,
                6
            );

            $row['points'] = $this->decimal(
                $p,
                3
            );
        }

        unset($row);


        // ==========================================
        // 5. Return Standings Snapshot
        // ==========================================

        return [

            'context' => $scope + [
                'stage_format' => 'ROUND_ROBIN',
            ],

            'rows' => $rows,

            'total_matches' => $total,

            'approved_matches' => $approved,

            'all_matches_approved' =>
            $total > 0
                && $approved === $total,

            'ranking_policy' => 'POINTS_SHARED_RANK',
        ];
    }


    // ==============================================
    // 6. Scope Validation
    // ==============================================

    private function scope(array $row): array
    {
        if (!array_key_exists('group_id', $row)) {

            throw new DomainException(
                'ต้องระบุบริบทกลุ่มการแข่งขัน',
                409
            );
        }

        return [

            'tournament_id' => $this->id(
                $row['tournament_id'] ?? null
            ),

            'tournament_sport_id' => $this->id(
                $row['tournament_sport_id'] ?? null
            ),

            'stage_id' => $this->id(
                $row['stage_id'] ?? null
            ),

            'group_id' => $row['group_id'] === null

                ? null

                : $this->id($row['group_id']),
        ];
    }


    private function assertScope(
        array $expected,
        array $row
    ): void {

        if ($this->scope($row) !== $expected) {

            throw new DomainException(
                'ข้อมูลอยู่นอกขอบเขตรอบหรือกลุ่ม',
                409
            );
        }
    }


    // ==============================================
    // 7. ID & Rule Flag Validation
    // ==============================================

    private function id(mixed $value): string
    {
        $id = is_string($value) || is_int($value)
            ? (string) $value
            : '';

        if (
            !preg_match('/\A[1-9][0-9]{0,19}\z/', $id)
            || (
                strlen($id) === 20
                && strcmp(
                    $id,
                    '18446744073709551615'
                ) > 0
            )
        ) {

            throw new DomainException(
                'ID ไม่ถูกต้อง',
                409
            );
        }

        return $id;
    }


    private function flag(mixed $value): bool
    {
        return match ($value) {

            0, '0', false => false,

            1, '1', true => true,

            default => throw new DomainException(
                'ข้อมูลกติกาหรือสถานะไม่ถูกต้อง',
                409
            ),
        };
    }


    // ==============================================
    // 8. Exact Decimal Arithmetic
    // ==============================================

    // DECIMAL -> จำนวนเต็มฐานสิบในรูป String
    // ตัวอย่าง 3.125 -> 3125 ที่ Scale 3

    private function units(
        mixed $value,
        int $whole,
        int $scale
    ): string {

        if (
            (!is_string($value) && !is_int($value))
            || !preg_match(
                '/\A[0-9]{1,' . $whole
                    . '}(?:\.[0-9]{1,' . $scale
                    . '})?\z/',
                (string) $value
            )
        ) {

            throw new DomainException(
                'ค่า DECIMAL ไม่ถูกต้อง',
                409
            );
        }

        $parts = explode('.', (string) $value, 2);

        return ltrim(

            $parts[0]
                . str_pad(
                    $parts[1] ?? '',
                    $scale,
                    '0'
                ),

            '0'

        ) ?: '0';
    }


    // เปรียบเทียบโดยไม่แปลงเป็น Integer หรือ Float

    private function compare(
        string $a,
        string $b
    ): int {

        return (strlen($a) <=> strlen($b))
            ?: strcmp($a, $b);
    }


    // บวกจำนวนเต็มขนาดใหญ่แบบ String

    private function add(
        string $a,
        string $b
    ): string {

        $i = strlen($a) - 1;
        $j = strlen($b) - 1;

        $carry = 0;
        $out = '';

        while (
            $i >= 0
            || $j >= 0
            || $carry !== 0
        ) {

            $sum = $carry

                + ($i >= 0 ? (int) $a[$i--] : 0)

                + ($j >= 0 ? (int) $b[$j--] : 0);

            $out .= (string) ($sum % 10);

            $carry = intdiv($sum, 10);
        }

        return ltrim(strrev($out), '0') ?: '0';
    }


    // ลบจำนวนเต็มแบบ String
    // เรียกเมื่อ a >= b เท่านั้น

    private function subtract(
        string $a,
        string $b
    ): string {

        $j = strlen($b) - 1;

        $borrow = 0;
        $out = '';

        for ($i = strlen($a) - 1; $i >= 0; --$i) {

            $d = (int) $a[$i]

                - $borrow

                - ($j >= 0 ? (int) $b[$j--] : 0);

            $borrow = $d < 0 ? 1 : 0;

            $out .= (string) (
                $d + 10 * $borrow
            );
        }

        return ltrim(strrev($out), '0') ?: '0';
    }


    // คืนรูปทศนิยมตาม Scale ที่กำหนด

    private function decimal(
        string $units,
        int $scale
    ): string {

        $value = str_pad(
            $units,
            $scale + 1,
            '0',
            STR_PAD_LEFT
        );

        return substr($value, 0, -$scale)

            . '.'

            . substr($value, -$scale);
    }
}
