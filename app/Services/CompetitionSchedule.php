<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class CompetitionSchedule
{
    public static function minutes(mixed $value, int $minimum): int
    {
        if (!is_string($value) || !preg_match('/\A[0-9]{1,4}\z/', $value)
            || (int) $value < $minimum || (int) $value > 1440) {
            throw new DomainException("ระบุจำนวนนาทีตั้งแต่ $minimum ถึง 1,440", 422);
        }

        return (int) $value;
    }

    public static function localStart(mixed $value, DateTimeZone $zone): DateTimeImmutable
    {
        if (!is_string($value) || !preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}\z/', $value)) {
            throw new DomainException('กรุณาระบุวันและเวลาเริ่มแข่งขันแบบ 24 ชั่วโมง', 422);
        }
        $wall = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, new DateTimeZone('UTC'));
        if (!$wall || $wall->format('Y-m-d\TH:i') !== $value || (int) $wall->format('Y') < 1000) {
            throw new DomainException('วันหรือเวลาแข่งขันไม่ถูกต้อง', 422);
        }

        // A local time in a clock change can map to zero or two UTC instants.
        $timestamp = $wall->getTimestamp();
        $transitions = $zone->getTransitions($timestamp - 172800, $timestamp + 172800);
        $offsets = $transitions === false ? [$zone->getOffset($wall)] : array_unique(array_column($transitions, 'offset'));
        $candidates = [];
        foreach ($offsets as $offset) {
            $candidate = $wall->setTimestamp($timestamp - $offset);
            if ($candidate->setTimezone($zone)->format('Y-m-d\TH:i:s') === $value . ':00') {
                $candidates[] = $candidate;
            }
        }
        if (count($candidates) !== 1) {
            throw new DomainException('เวลาเริ่มนี้ซ้ำหรือไม่มีอยู่ในเขตเวลาโครงการ กรุณาเลือกเวลาอื่น', 422);
        }

        return $candidates[0];
    }

    public static function utc(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }

    public static function elapsedMicros(DateTimeImmutable $start, DateTimeImmutable $end): int
    {
        return ($end->getTimestamp() - $start->getTimestamp()) * 1000000
            + (int) $end->format('u') - (int) $start->format('u');
    }

    public static function endsAfter(DateTimeImmutable $start, int $durationMicros): DateTimeImmutable
    {
        return $start->modify('+' . $durationMicros . ' microseconds');
    }
}
