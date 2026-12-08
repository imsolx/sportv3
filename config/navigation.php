<?php

/**
 * หน้าที่: กำหนดรายการเมนูและ Permission ที่จำเป็น
 * การทำงาน:
 * - จัดกลุ่มเมนูตามบริบทของแต่ละ Role
 * - อ้างอิง Permission Code จากฐานข้อมูลจริง
 * - ส่ง Configuration ให้ NavigationService
 *
 * ไฟล์นี้ไม่ใช่ตัวอนุญาตสิทธิ์เข้าถึง Endpoint
 */

declare(strict_types=1);

return [

    // ==========================================
    // 1. Operation Admin
    // ==========================================

    'OPERATION_ADMIN' => [

        [
            'key' => 'tournament',
            'label' => 'จัดการทัวร์นาเมนท์',
            'icon' => 'fa-solid fa-trophy',
            'permission' => 'tournament.manage',
        ],

        [
            'key' => 'staff',
            'label' => 'จัดการทีมงาน',
            'icon' => 'fa-solid fa-users',
            'permission' => 'tournament.staff.manage',
        ],

        [
            'key' => 'sports',
            'label' => 'จัดการกีฬา',
            'icon' => 'fa-solid fa-volleyball',
            'permission' => 'tournament.sports.manage',
        ],




        [
            'key' => 'staff-assignments',
            'label' => 'มอบหมายงาน',
            'icon' => 'fa-solid fa-user-check',
            'permission' => 'tournament.staff.manage',
        ],




        [
            'key' => 'teams',
            'label' => 'จัดการทีมแข่งขัน',
            'icon' => 'fa-solid fa-shield-halved',
            'permission' => 'tournament.teams.manage',
        ],

        [
            'key' => 'competitions',
            'label' => 'จัดการการแข่งขัน',
            'icon' => 'fa-solid fa-calendar-days',
            'permission' => 'tournament.competition.manage',
        ],

        [
            'key' => 'results-review',
            'label' => 'ตรวจสอบผลการแข่งขัน',
            'icon' => 'fa-solid fa-clipboard-check',
            'permission' => 'tournament.results.review',
        ],

    ],


    // ==========================================
    // 2. Sport Manager
    // ==========================================

    'SPORT_MANAGER' => [

        [
            'key' => 'sports',
            'label' => 'กีฬาที่รับผิดชอบ',
            'icon' => 'fa-solid fa-volleyball',
            'permission' => 'tournament.sports.manage',
        ],

        [
            'key' => 'teams',
            'label' => 'จัดการทีม',
            'icon' => 'fa-solid fa-shield-halved',
            'permission' => 'tournament.teams.manage',
        ],

        [
            'key' => 'competitions',
            'label' => 'จัดการการแข่งขัน',
            'icon' => 'fa-solid fa-calendar-days',
            'permission' => 'tournament.competition.manage',
        ],

        [
            'key' => 'staff-assignments',
            'label' => 'มอบหมายงาน',
            'icon' => 'fa-solid fa-user-check',
            'permission' => 'tournament.staff.assign',
        ],

        [
            'key' => 'results-write',
            'label' => 'บันทึกผลการแข่งขัน',
            'icon' => 'fa-solid fa-clipboard-list',
            'permission' => 'tournament.results.write',
        ],

    ],



    // ==========================================
    // 3. Match Official
    // ==========================================

    'MATCH_OFFICIAL' => [

        // รายการแมตช์และการเข้าสู่หน้าบันทึกผล
        // ใช้เมนูเดียวเพื่อลด Navigation ซ้ำซ้อน

        [
            'key' => 'assigned-matches',
            'label' => 'แมตช์ที่ได้รับมอบหมาย',
            'icon' => 'fa-solid fa-calendar-days',
            'permission' => 'tournament.results.write',
        ],

    ],



    // ==========================================
    // 4. Public Relation
    // ==========================================

    'PUBLIC_RELATION' => [

        [
            'key' => 'news',
            'label' => 'ข่าวประชาสัมพันธ์',
            'icon' => 'fa-solid fa-newspaper',
            'permission' => 'tournament.pr.manage',
        ],

        [
            'key' => 'announcements',
            'label' => 'ประกาศ',
            'icon' => 'fa-solid fa-bullhorn',
            'permission' => 'tournament.pr.manage',
        ],

        [
            'key' => 'media',
            'label' => 'สื่อประชาสัมพันธ์',
            'icon' => 'fa-solid fa-images',
            'permission' => 'tournament.pr.manage',
        ],

    ],

];
