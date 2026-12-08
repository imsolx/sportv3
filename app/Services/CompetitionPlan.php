<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;

/** Produces fixtures in dependency order. A slot holds an entry or an earlier fixture outcome. */
final class CompetitionPlan
{
    public static function build(string $format, array $entries, array $options): array
    {
        if (array_values($entries) !== $entries || count($entries) < 2 || count($entries) > 32
            || count(array_unique($entries, SORT_STRING)) !== count($entries)) {
            throw new DomainException('กรุณาเลือกทีมที่ไม่ซ้ำกัน 2–32 ทีม', 422);
        }

        return match ($format) {
            'KNOCKOUT' => self::knockout($entries, $options),
            'HEATS' => self::heats($entries, $options),
            default => throw new DomainException('ไม่รองรับรูปแบบนี้', 422),
        };
    }

    private static function knockout(array $entries, array $options): array
    {
        $size = 2;
        while ($size < count($entries)) {
            $size *= 2;
        }

        $ranks = [1, 2];
        for ($width = 4; $width <= $size; $width *= 2) {
            $expanded = [];
            foreach ($ranks as $rank) {
                array_push($expanded, $rank, $width + 1 - $rank);
            }
            $ranks = $expanded;
        }

        $seeds = $options['seeds'] ?? [];
        $slots = $options['slots'] ?? null;
        $third = $options['third'] ?? false;
        if (!is_array($seeds) || array_values($seeds) !== $seeds || !is_bool($third)
            || ($third && count($entries) < 4) || ($slots !== null && $seeds !== [])) {
            throw new DomainException('ตัวเลือกสายการแข่งขันไม่ถูกต้อง', 422);
        }
        $remaining = array_values(array_diff($entries, $seeds));
        if (count($seeds) + count($remaining) !== count($entries)) {
            throw new DomainException('ทีมวางซ้ำหรือไม่อยู่ในแผน', 422);
        }
        $ordered = array_merge($seeds, $remaining);

        if ($slots !== null && (!is_array($slots) || array_values($slots) !== $slots || count($slots) !== $size)) {
            throw new DomainException('จำนวนตำแหน่งในสายไม่ถูกต้อง', 422);
        }
        if ($slots === null) {
            $slots = array_map(static fn (int $rank): ?string => $ordered[$rank - 1] ?? null, $ranks);
        }
        $used = array_values(array_filter($slots, static fn ($id): bool => $id !== null));
        if (count($used) !== count($entries) || array_diff($entries, $used) !== []) {
            throw new DomainException('ตำแหน่งในสายต้องมีทุกทีมเพียงครั้งเดียว', 422);
        }

        $current = array_map(static fn (?string $id): ?array => $id === null ? null : ['entry' => $id], $slots);
        $fixtures = [];
        $losers = [];
        $byes = [];
        for ($round = 1; count($current) > 1; $round++) {
            $next = [];
            foreach (array_chunk($current, 2) as $position => [$a, $b]) {
                if ($a === null || $b === null) {
                    if ($a === null && $b === null) {
                        throw new DomainException('ห้ามวาง BYE ทั้งสองฝั่งของคู่เดียวกัน', 422);
                    }
                    $byes[] = $a ?? $b;
                    $next[] = $a ?? $b;
                    continue;
                }
                $key = count($fixtures);
                $fixtures[] = ['round' => $round, 'slots' => [$a, $b], 'label' => $position + 1];
                $next[] = ['source' => $key, 'outcome' => 'WINNER'];
                if (count($current) === 4) {
                    $losers[] = ['source' => $key, 'outcome' => 'LOSER'];
                }
            }
            $current = $next;
        }
        if ($third) {
            if (count($losers) !== 2) {
                throw new DomainException('ต้องมีคู่แข่งขันรอบรองชนะเลิศทั้งสองคู่เพื่อชิงอันดับ 3', 422);
            }
            $fixtures[] = ['round' => $round - 1, 'slots' => $losers, 'label' => 'THIRD'];
        }

        return ['fixtures' => $fixtures, 'byes' => $byes, 'seeds' => $seeds, 'bracket_slots' => $slots];
    }

    private static function heats(array $entries, array $options): array
    {
        $groups = $options['heats'] ?? null;
        $limit = $options['limit'] ?? null;
        if (!is_array($groups) || array_values($groups) !== $groups || count($groups) < 1 || count($groups) > 16
            || !is_int($limit) || $limit < 2 || $limit > 32) {
            throw new DomainException('จำนวนชุดหรือตำแหน่งต่อชุดไม่ถูกต้อง', 422);
        }
        $fixtures = [];
        $seen = [];
        foreach ($groups as $index => $lanes) {
            if (!is_array($lanes) || array_values($lanes) !== $lanes || count($lanes) !== $limit) {
                throw new DomainException('จำนวนตำแหน่งในชุดไม่ตรงกับที่กำหนด', 422);
            }
            $slots = [];
            foreach ($lanes as $lane => $id) {
                $slots[] = null;
                if ($id === null) {
                    continue;
                }
                if (!in_array($id, $entries, true) || isset($seen[$id])) {
                    throw new DomainException('พบทีมซ้ำหรือทีมไม่อยู่ในแผนแบ่งชุด', 422);
                }
                $seen[$id] = true;
                $slots[$lane] = ['entry' => $id, 'lane' => (string) ($lane + 1)];
            }
            if (count(array_filter($slots)) < 1) {
                throw new DomainException('แต่ละชุดต้องมีอย่างน้อยหนึ่งทีม', 422);
            }
            $fixtures[] = ['round' => 1, 'slots' => $slots, 'label' => $index + 1];
        }
        if (count($seen) !== count($entries)) {
            throw new DomainException('กรุณาจัดทีมลงชุดให้ครบ', 422);
        }

        return ['fixtures' => $fixtures, 'byes' => [], 'seeds' => [], 'bracket_slots' => []];
    }
}
