<?php

declare(strict_types=1);

namespace App\Services\Scoring;

use DomainException;

/**
 * คำนวณคะแนน SCORE แบบสองทีมจากกติกาของแมตช์
 * ไม่อ่านฐานข้อมูล ไม่รับ outcome จาก Browser
 * ใช้ DECIMAL แบบ string โดยไม่แปลงเป็น float
 */
final class ScoreCalculator
{
    public function calculate(
        array $context,
        array $participants,
        mixed $scores
    ): array {

        // 1. รองรับ SCORE / ROUND_ROBIN และ SCORE / KNOCKOUT

        $format = $context['stage_format'] ?? null;

        if (
            ($context['purpose'] ?? null) !== 'COMPETITION'

            || ($context['scoring_mode'] ?? null) !== 'SCORE'

            || !in_array($format, ['ROUND_ROBIN', 'KNOCKOUT'], true)
        ) {

            throw new DomainException(
                'รูปแบบการแข่งขันนี้ยังไม่รองรับการบันทึกคะแนน',
                409
            );
        }

        $lowerIsBetter = $this->ruleFlag(
            $context['lower_is_better'] ?? null
        );

        $allowDraw = $this->ruleFlag(
            $context['allow_draw'] ?? null
        );

        // Knockout ต้องมีผู้ชนะและไม่แบ่งกลุ่ม
        if ($format === 'KNOCKOUT') {

            if (!array_key_exists('group_id', $context)
                || $context['group_id'] !== null) {

                throw new DomainException(
                    'ยังไม่รองรับ Knockout แบบแบ่งกลุ่ม',
                    409
                );
            }

            if ($allowDraw) {

                throw new DomainException(
                    'กติกา Knockout ต้องไม่อนุญาตผลเสมอ',
                    409
                );
            }
        }


        // 2. ใช้ Participant ID และตำแหน่งจากฐานข้อมูลเท่านั้น

        if (count($participants) !== 2) {

            throw new DomainException(
                'ต้องมีผู้แข่งขันครบสองทีม',
                409
            );
        }

        $slots = [];

        $teamIds = [];

        foreach ($participants as $participant) {

            $id = $this->contextId(
                $participant['participant_id'] ?? null
            );

            $teamId = $this->contextId(
                $participant['team_id'] ?? null
            );

            $slot = $participant['slot_no'] ?? null;

            if (
                !in_array($slot, [1, 2, '1', '2'], true)

                || isset($slots[(int) $slot])

                || in_array($id, $slots, true)

                || in_array($teamId, $teamIds, true)
            ) {

                throw new DomainException(
                    'ข้อมูลผู้แข่งขันไม่ถูกต้องหรือซ้ำกัน',
                    409
                );
            }

            $slots[(int) $slot] = $id;

            $teamIds[] = $teamId;
        }


        // 3. ตรวจคะแนนจาก Request
        // ให้ตรงกับผู้แข่งขันทั้งสอง

        if (
            !is_array($scores)

            || count($scores) !== 2

            || !array_key_exists($slots[1], $scores)

            || !array_key_exists($slots[2], $scores)
        ) {

            throw new DomainException(
                'กรุณากรอกคะแนนของผู้แข่งขันทั้งสองทีม',
                422
            );
        }

        $score1 = $this->normalizeScore(
            $scores[$slots[1]]
        );

        $score2 = $this->normalizeScore(
            $scores[$slots[2]]
        );


        // 4. เปรียบเทียบ DECIMAL(18,6)
        // โดยไม่สูญเสียความแม่นยำ

        $comparison = strcmp(

            str_pad(
                $score1,
                19,
                '0',
                STR_PAD_LEFT
            ),

            str_pad(
                $score2,
                19,
                '0',
                STR_PAD_LEFT
            )
        );

        if ($comparison === 0) {

            if (!$allowDraw) {

                throw new DomainException(
                    'กติกานี้ไม่อนุญาตให้ผลการแข่งขันเสมอ',
                    422
                );
            }

            $outcomes = [
                'DRAW',
                'DRAW',
            ];
        } else {

            $firstWins = $lowerIsBetter

                ? $comparison < 0

                : $comparison > 0;

            $outcomes = $firstWins

                ? ['WIN', 'LOSS']

                : ['LOSS', 'WIN'];
        }


        // 5. ข้อมูลที่ Repository
        // จะบันทึกลง result_lines

        return [

            [
                'participant_id' => $slots[1],

                'score_value' => $score1,

                'outcome' => $outcomes[0],

                'placement' => null,
            ],

            [
                'participant_id' => $slots[2],

                'score_value' => $score2,

                'outcome' => $outcomes[1],

                'placement' => null,
            ],

        ];
    }


    // ==========================================
    // ตรวจ DECIMAL(18,6)
    // จำนวนเต็มสูงสุด 12 หลัก ทศนิยม 6 หลัก
    // ==========================================

    private function normalizeScore(
        mixed $value
    ): string {

        if (
            !is_string($value)

            || preg_match(
                '/\A(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,6})?\z/',
                $value
            ) !== 1
        ) {

            throw new DomainException(
                'คะแนนต้องเป็นเลขไม่ติดลบ '
                    . 'จำนวนเต็มไม่เกิน 12 หลัก '
                    . 'และทศนิยมไม่เกิน 6 หลัก',
                422
            );
        }

        $parts = explode(
            '.',
            $value,
            2
        );

        return $parts[0]

            . '.'

            . str_pad(
                $parts[1] ?? '',
                6,
                '0'
            );
    }


    // ==========================================
    // ตรวจ Boolean จากกติกาที่อ่านจาก PDO
    // ==========================================

    private function ruleFlag(
        mixed $value
    ): bool {

        return match ($value) {

            0, '0', false => false,

            1, '1', true => true,

            default => throw new DomainException(
                'ข้อมูลกติกาการแข่งขันไม่ถูกต้อง',
                409
            ),
        };
    }


    // ==========================================
    // ตรวจ BIGINT UNSIGNED
    // โดยไม่แปลงเป็น int
    // ==========================================

    private function contextId(
        mixed $value
    ): string {

        $id = is_int($value) || is_string($value)

            ? (string) $value

            : '';

        if (
            preg_match(
                '/\A[1-9][0-9]{0,19}\z/',
                $id
            ) !== 1

            || (
                strlen($id) === 20

                && strcmp(
                    $id,
                    '18446744073709551615'
                ) > 0
            )
        ) {

            throw new DomainException(
                'ข้อมูลอ้างอิงผู้แข่งขันไม่ถูกต้อง',
                409
            );
        }

        return $id;
    }
}
