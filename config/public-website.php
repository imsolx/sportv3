<?php

declare(strict_types=1);

// การตั้งค่าเว็บไซต์สาธารณะ (ไม่ใช่ RBAC navigation ของหลังบ้าน)
// Route ที่ยังไม่ถูกสร้างจะถูกแสดงเป็นเมนูที่ยังไม่เปิดใช้งาน
return [
    'site_name' => 'TECHED SPORT',
    'faculty_name' => 'คณะครุศาสตร์อุตสาหกรรม',
    'university_name' => 'มหาวิทยาลัยเทคโนโลยีราชมงคลธัญบุรี',
    'logo' => 'assets/images/rmutt-logo.png',
    'navigation' => [
        'home' => ['label' => 'หน้าแรก', 'file' => 'index.php'],
        'sports' => ['label' => 'ประเภทกีฬา', 'file' => 'public-sports.php'],
        'fixtures' => ['label' => 'การแข่งขัน', 'file' => 'public-fixtures.php'],
        'standings' => ['label' => 'อันดับผลการแข่งขัน', 'file' => 'public-standings.php'],
        'news' => ['label' => 'ข่าวสาร', 'file' => 'public-news.php'],
    ],
    'address' => '39 หมู่ 1 ตำบลคลองหก อำเภอคลองหลวง จังหวัดปทุมธานี 12120',
    'university_url' => 'https://www.rmutt.ac.th/',
    'faculty_url' => 'https://teched.rmutt.ac.th/',
    'contact_url' => 'https://teched.rmutt.ac.th/contact-channels/',
    // กำหนด URL เพจที่ได้รับการยืนยันจากหน่วยงานก่อนเปิดแสดง
    'facebook_url' => null,
];
