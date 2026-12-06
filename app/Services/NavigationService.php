<?php

/**
 * หน้าที่: จัดการรายการเมนูตามสิทธิ์ผู้ใช้งาน
 * การทำงาน:
 * - ดึง Permission จาก Repository
 * - คัดกรองรายการเมนูตามสิทธิ์จริง
 * - ส่งข้อมูลเมนูที่ได้รับอนุญาตไปยัง View
 */

declare(strict_types=1);

namespace App\Services;

use App\Repositories\PermissionRepository;

final class NavigationService
{
    public function __construct(
        private PermissionRepository $permissions
    ) {}

    /**
     * ดึงรายการเมนูที่ผู้ใช้มีสิทธิ์เห็นภายในโครงการ
     *
     * userId และ tournamentId ต้องมาจาก Backend
     * ที่ผ่านการตรวจสอบการเข้าถึงแล้ว
     *
     * menuDefinitions ต้องเป็นรายการที่กำหนด
     * จาก Configuration ฝั่ง Server เท่านั้น
     */
    public function getTournamentMenus(
        string $userId,
        string $tournamentId,
        array $menuDefinitions
    ): array {

        // ป้องกันการประมวลผลข้อมูลที่ไม่สมบูรณ์
        if (
            $userId === ''
            || $tournamentId === ''
            || $menuDefinitions === []
        ) {
            return [];
        }

        // ดึงสิทธิ์ทั้งหมดด้วย Query เพียงครั้งเดียว
        $permissionCodes = $this->permissions
            ->getTournamentPermissionCodes(
                $userId,
                $tournamentId
            );

        return $this->filterMenus(
            $menuDefinitions,
            $permissionCodes
        );
    }

    /**
     * คัดกรองเมนูตามรายการ Permission
     */
    private function filterMenus(
        array $menuDefinitions,
        array $permissionCodes
    ): array {

        // ไม่มีสิทธิ์ จะไม่แสดงเมนูจัดการ
        if ($permissionCodes === []) {
            return [];
        }

        $allowedMenus = [];

        foreach ($menuDefinitions as $menu) {

            if (!is_array($menu)) {
                continue;
            }

            $key = $menu['key'] ?? null;
            $label = $menu['label'] ?? null;
            $icon = $menu['icon'] ?? null;
            $permission = $menu['permission'] ?? null;

            // ปฏิเสธเมนูที่กำหนดข้อมูลไม่ครบถ้วน
            if (
                !is_string($key)
                || $key === ''
                || !is_string($label)
                || $label === ''
                || !is_string($icon)
                || $icon === ''
                || !is_string($permission)
                || $permission === ''
            ) {
                continue;
            }

            // ตรวจ Permission แบบ Strict Comparison
            if (
                !in_array(
                    $permission,
                    $permissionCodes,
                    true
                )
            ) {
                continue;
            }

            // เมนูที่มีสิทธิ์เห็น แต่ยังไม่เปิดใช้งาน
            $allowedMenus[] = [
                'key' => $key,
                'label' => $label,
                'icon' => $icon,
                'enabled' => false,
            ];
        }

        return $allowedMenus;
    }
}
