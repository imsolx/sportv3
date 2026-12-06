<?php

declare(strict_types=1);

namespace App\Presenters;

/**
 * หน้าที่: กำหนดมาตรฐานการแสดงสถานะทัวร์นาเมนท์
 *
 * การทำงาน:
 * - แปลง Status Code เป็นข้อความภาษาไทย
 * - กำหนดรูปแบบ Status Badge
 * - กำหนดสี Status Indicator
 * - รองรับสถานะที่ไม่รู้จัก
 *
 * ไม่รับผิดชอบสิทธิ์หรือกฎการเปลี่ยนสถานะ
 */

final class TournamentStatusPresenter
{
    // 1. Shared Status Configuration

    private const STATUSES = [

        'DRAFT' => [
            'label' => 'ฉบับร่าง',
            'class' => 'bg-slate-100 text-slate-700',
            'dot_class' => 'bg-current text-slate-700',
        ],

        'PUBLISHED' => [
            'label' => 'เผยแพร่แล้ว',
            'class' => 'bg-info-soft text-info',
            'dot_class' => 'bg-current text-info',
        ],

        'ONGOING' => [
            'label' => 'กำลังแข่งขัน',
            'class' => 'bg-success-soft text-success',
            'dot_class' => 'bg-current text-success',
        ],

        'COMPLETED' => [
            'label' => 'เสร็จสิ้น',
            'class' => 'bg-slate-100 text-slate-700',
            'dot_class' => 'bg-current text-slate-700',
        ],

        'CANCELLED' => [
            'label' => 'ยกเลิก',
            'class' => 'bg-danger-soft text-danger',
            'dot_class' => 'bg-current text-danger',
        ],

        'ARCHIVED' => [
            'label' => 'เก็บประวัติ',
            'class' => 'bg-warning-soft text-warning',
            'dot_class' => 'bg-current text-warning',
        ],

    ];


    // 2. Fallback Configuration

    private const FALLBACK = [

        'label' => 'ไม่ทราบสถานะ',

        'class' => 'bg-slate-100 text-slate-700',

        'dot_class' => 'bg-current text-slate-700',

    ];


    // 3. Get Presentation Data

    public static function forStatus(
        string $status
    ): array {

        return self::STATUSES[$status]
            ?? self::FALLBACK;
    }


    // 4. Get Status Label

    public static function label(
        string $status
    ): string {

        return self::forStatus($status)['label'];
    }


    // 5. Prevent Instance Creation

    private function __construct() {}
}
