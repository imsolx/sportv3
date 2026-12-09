<?php

declare(strict_types=1);

namespace App\Services;

/**
 * หน้าที่: กำหนดเงื่อนไขการเผยแพร่ข้อมูลสำหรับ Public Website
 * SQL predicates ใช้ alias คงที่ของ Repository เท่านั้น
 */
final class PublicPublicationPolicy
{
    public const TOURNAMENT =
    "t.deleted_at IS NULL
    AND t.status IN ('PUBLISHED', 'ONGOING', 'COMPLETED')";

    public const ACTIVE_TOURNAMENT =
    "t.status = 'ONGOING'";

    public const SPORT = "s.is_active = 1
        AND ts.is_active = 1
        AND ts.competition_status IN ('SCHEDULED', 'ONGOING', 'COMPLETED')";

    public const ACTIVE_SPORT =
    "ts.competition_status IN ('SCHEDULED', 'ONGOING')";

    public const BANNER = "b.is_active = 1
        AND (b.starts_at IS NULL OR b.starts_at <= UTC_TIMESTAMP(6))
        AND (b.ends_at IS NULL OR b.ends_at > UTC_TIMESTAMP(6))";

    public const PAGE = "p.scope = 'SYSTEM'
        AND p.status = 'PUBLISHED'
        AND p.publish_at <= UTC_TIMESTAMP(6)";

    public const IMAGE = "a.mime_type IN ('image/jpeg', 'image/png', 'image/webp')
        AND a.byte_size > 0";

    private function __construct() {}
}
