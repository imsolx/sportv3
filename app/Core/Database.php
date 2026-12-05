<?php

// หน้าที่: จัดการการเชื่อมต่อฐานข้อมูลส่วนกลาง
// การทำงาน: เปิด PDO ครั้งเดียวและกำหนดเวลา session ฐานข้อมูลเป็น UTC

declare(strict_types=1);

namespace App\Core;

use PDO;
use RuntimeException;

final class Database
{
    private static ?PDO $connection = null;

    public static function connection(): PDO
    {
        if (self::$connection !== null) {
            return self::$connection;
        }

        $pdo = require BASE_PATH . '/config/database.php';

        if (!$pdo instanceof PDO) {
            throw new RuntimeException(
                'config/database.php must return PDO.'
            );
        }

        $pdo->setAttribute(
            PDO::ATTR_ERRMODE,
            PDO::ERRMODE_EXCEPTION
        );

        $pdo->setAttribute(
            PDO::ATTR_DEFAULT_FETCH_MODE,
            PDO::FETCH_ASSOC
        );

        $pdo->setAttribute(
            PDO::ATTR_EMULATE_PREPARES,
            false
        );

        $pdo->exec("SET SESSION time_zone = '+00:00'");

        self::$connection = $pdo;

        return self::$connection;
    }
}
