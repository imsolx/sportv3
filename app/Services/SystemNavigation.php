<?php

declare(strict_types=1);

namespace App\Services;

final class SystemNavigation
{
    public const AUDIT_PERMISSION = 'system.audit.read';

    private const MENUS = [
        ['key' => 'overview', 'label' => 'ภาพรวมระบบ', 'icon' => 'fa-table-columns',
            'permission' => null, 'url' => 'system-dashboard.php'],
        ['key' => 'users', 'label' => 'จัดการผู้ใช้งาน', 'icon' => 'fa-users',
            'permission' => 'system.users.manage', 'url' => null],
        ['key' => 'master-data', 'label' => 'จัดการข้อมูลพื้นฐาน', 'icon' => 'fa-layer-group',
            'permission' => null, 'url' => null],
        ['key' => 'website', 'label' => 'จัดการเว็บไซต์', 'icon' => 'fa-globe',
            'permission' => CmsBannerService::PERMISSION, 'url' => 'system-banners.php',
            'quick_access_label' => 'จัดการแบนเนอร์'],
        ['key' => 'audit', 'label' => 'ประวัติการดำเนินงาน', 'icon' => 'fa-clock-rotate-left',
            'permission' => self::AUDIT_PERMISSION, 'url' => null],
        ['key' => 'settings', 'label' => 'ตั้งค่าระบบ', 'icon' => 'fa-gear',
            'permission' => 'system.settings.manage', 'url' => null],
    ];

    public static function menus(array $permissionCodes): array
    {
        if ($permissionCodes === []) {
            return [];
        }

        return array_filter(
            self::MENUS,
            static fn (array $menu): bool => $menu['permission'] === null
                || in_array($menu['permission'], $permissionCodes, true)
        );
    }
}
