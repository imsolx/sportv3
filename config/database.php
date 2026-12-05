<?php

// หน้าที่: ตั้งค่าการเชื่อมต่อฐานข้อมูล MySQL
// การทำงาน: สร้างและคืนค่า PDO สำหรับใช้งานฐานข้อมูล

declare(strict_types=1);

$host = '127.0.0.1';
$port = 3306;
$database = 'sportv3';
$username = 'root';
$password = ''; // หากตั้งรหัสผ่านฐานข้อมูลไว้ ให้ใส่ที่นี่

$dsn = "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4";

return new PDO($dsn, $username, $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
