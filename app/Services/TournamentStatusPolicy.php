<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;
use UnexpectedValueException;

/**
 * หน้าที่: กำหนดกฎการเปลี่ยนสถานะทัวร์นาเมนท์
 *
 * การทำงาน:
 * - ตรวจสอบสถานะที่ระบบรองรับ
 * - ระบุสถานะปลายทางที่อนุญาต
 * - ป้องกันการข้ามหรือย้อนสถานะ
 *
 * ไม่รับผิดชอบ Permission, Database
 * หรือการตรวจสอบความพร้อมของโครงการ
 */

final class TournamentStatusPolicy
{
    // 1. State Transition Map

    private const TRANSITIONS = [

        'DRAFT' => [
            'PUBLISHED',
            'CANCELLED',
        ],

        'PUBLISHED' => [
            'ONGOING',
            'CANCELLED',
        ],

        'ONGOING' => [
            'COMPLETED',
            'CANCELLED',
        ],

        'COMPLETED' => [
            'ARCHIVED',
        ],

        'CANCELLED' => [
            'ARCHIVED',
        ],

        'ARCHIVED' => [],

    ];


    // 2. ตรวจสอบสถานะที่ระบบรองรับ

    public function isKnownStatus(
        string $status
    ): bool {

        return array_key_exists(
            $status,
            self::TRANSITIONS
        );
    }


    // 3. อ่านสถานะปลายทางที่อนุญาต

    public function allowedTargets(
        string $current
    ): array {

        if (!$this->isKnownStatus($current)) {

            throw new UnexpectedValueException(
                'Unknown current tournament status.'
            );
        }

        return self::TRANSITIONS[$current];
    }


    // 4. ตรวจสอบว่าสามารถเปลี่ยนสถานะได้หรือไม่

    public function canTransition(
        string $current,
        string $target
    ): bool {

        return in_array(
            $target,
            $this->allowedTargets($current),
            true
        );
    }


    // 5. บังคับใช้กฎการเปลี่ยนสถานะ

    public function assertTransition(
        string $current,
        string $target
    ): void {

        $allowed = $this->allowedTargets($current);

        if (!$this->isKnownStatus($target)) {

            throw new DomainException(
                'สถานะทัวร์นาเมนท์ไม่ถูกต้อง',
                422
            );
        }

        if (!in_array($target, $allowed, true)) {

            throw new DomainException(
                'ไม่สามารถเปลี่ยนสถานะทัวร์นาเมนท์'
                    . 'จากสถานะปัจจุบันได้',
                409
            );
        }
    }
}
