<?php

declare(strict_types=1);

/**
 * หน้าที่: สร้างบัญชีสำหรับทดสอบ Navigation และ RBAC
 * การทำงาน:
 * - สร้างบัญชีทดสอบ 3 บทบาท
 * - สร้าง Password Hash
 * - กำหนดสมาชิกภายในโครงการ
 * - บันทึก Audit Log
 * - ป้องกันการสร้างทับบัญชีเดิม
 */

// อนุญาตให้เรียกใช้งานผ่าน Terminal เท่านั้น
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// รับ Tournament ID จากคำสั่ง Terminal
$tournamentId = $argv[1] ?? '';

if (!ctype_digit($tournamentId) || (int) $tournamentId < 1) {
    fwrite(STDERR, "กรุณาระบุ Tournament ID\n");
    exit(1);
}

// รายการบัญชีทดสอบ
$testUsers = [

    [
        'email' => 'sport-manager@test.local',
        'display_name' => 'Sport Manager ทดสอบ',
        'role_code' => 'SPORT_MANAGER',
    ],

    [
        'email' => 'match-official@test.local',
        'display_name' => 'Match Official ทดสอบ',
        'role_code' => 'MATCH_OFFICIAL',
    ],

    [
        'email' => 'public-relation@test.local',
        'display_name' => 'Public Relation ทดสอบ',
        'role_code' => 'PUBLIC_RELATION',
    ],

];

$pdo = null;
$createdUsers = [];

try {

    // ==========================================
    // 1. Database Connection
    // ==========================================

    $pdo = require dirname(__DIR__)
        . '/config/database.php';

    if (!$pdo instanceof PDO) {
        throw new RuntimeException(
            'Invalid database connection.'
        );
    }

    $pdo->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    // ตรวจสอบชื่อฐานข้อมูลก่อนเขียนข้อมูล
    if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== 'sportv3') {
        throw new RuntimeException(
            'ฐานข้อมูลไม่ใช่ sportv3'
        );
    }

    $pdo->exec("SET SESSION time_zone = '+00:00'");

    $pdo->beginTransaction();


    // ==========================================
    // 2. ตรวจสอบโครงการ
    // ==========================================

    $statement = $pdo->prepare(
        "SELECT tournament_id, name
         FROM tournaments
         WHERE tournament_id = :tournament_id
         FOR UPDATE"
    );

    $statement->execute([
        'tournament_id' => $tournamentId,
    ]);

    $tournament = $statement->fetch(PDO::FETCH_ASSOC);

    if ($tournament === false) {
        throw new RuntimeException(
            'ไม่พบโครงการที่ระบุ'
        );
    }


    // ==========================================
    // 3. เตรียม SQL Statements
    // ==========================================

    $checkUser = $pdo->prepare(
        "SELECT user_id
         FROM users
         WHERE email = :email
         LIMIT 1"
    );

    $checkRole = $pdo->prepare(
        "SELECT role_code
         FROM roles
         WHERE role_code = :role_code
           AND scope = 'TOURNAMENT'
         LIMIT 1"
    );

    $insertUser = $pdo->prepare(
        "INSERT INTO users (
            scope,
            email,
            password_hash,
            display_name,
            status
         ) VALUES (
            'TOURNAMENT',
            :email,
            :password_hash,
            :display_name,
            'ACTIVE'
         )"
    );

    $insertStaff = $pdo->prepare(
        "INSERT INTO tournament_staff (
            tournament_id,
            user_id,
            role_code,
            scope,
            status
         ) VALUES (
            :tournament_id,
            :user_id,
            :role_code,
            'TOURNAMENT',
            'ACTIVE'
         )"
    );

    $insertAudit = $pdo->prepare(
        "INSERT INTO audit_logs (
            tournament_id,
            action_code,
            entity_table,
            entity_key,
            after_json
         ) VALUES (
            :tournament_id,
            'test.fixture.created',
            'users',
            :entity_key,
            :after_json
         )"
    );


    // ==========================================
    // 4. สร้างบัญชีทดสอบ
    // ==========================================

    foreach ($testUsers as $testUser) {

        // ป้องกันการสร้างทับบัญชีเดิม
        $checkUser->execute([
            'email' => $testUser['email'],
        ]);

        if ($checkUser->fetchColumn() !== false) {
            throw new RuntimeException(
                'มีบัญชีอยู่แล้ว: '
                    . $testUser['email']
            );
        }

        // ตรวจสอบว่าบทบาทมีอยู่จริง
        $checkRole->execute([
            'role_code' => $testUser['role_code'],
        ]);

        if ($checkRole->fetchColumn() === false) {
            throw new RuntimeException(
                'ไม่พบบทบาท: '
                    . $testUser['role_code']
            );
        }

        // สุ่มรหัสผ่านเฉพาะบัญชี
        $password = bin2hex(random_bytes(16));

        $passwordHash = password_hash(
            $password,
            PASSWORD_DEFAULT
        );

        // สร้างบัญชีผู้ใช้
        $insertUser->execute([
            'email' => $testUser['email'],
            'password_hash' => $passwordHash,
            'display_name' => $testUser['display_name'],
        ]);

        $userId = $pdo->lastInsertId();

        // กำหนดบทบาทภายในโครงการ
        $insertStaff->execute([
            'tournament_id' => $tournamentId,
            'user_id' => $userId,
            'role_code' => $testUser['role_code'],
        ]);

        // บันทึกประวัติโดยไม่เก็บรหัสผ่าน
        $insertAudit->execute([
            'tournament_id' => $tournamentId,
            'entity_key' => $userId,

            'after_json' => json_encode([
                'user_id' => $userId,
                'tournament_id' => $tournamentId,
                'role_code' => $testUser['role_code'],
            ], JSON_THROW_ON_ERROR),
        ]);

        $createdUsers[] = [
            'user_id' => $userId,
            'email' => $testUser['email'],
            'password' => $password,
            'role_code' => $testUser['role_code'],
        ];
    }


    // ==========================================
    // 5. ยืนยันการบันทึกข้อมูล
    // ==========================================

    $pdo->commit();

    echo "\nสร้างบัญชีทดสอบสำเร็จ\n";
    echo "Tournament ID: {$tournamentId}\n";
    echo "Project: {$tournament['name']}\n";

    foreach ($createdUsers as $user) {

        echo "\n----------------------------\n";
        echo "User ID: {$user['user_id']}\n";
        echo "Role: {$user['role_code']}\n";
        echo "Email: {$user['email']}\n";
        echo "Password: {$user['password']}\n";
    }

    echo "\nสร้างบัญชีทั้งหมด: "
        . count($createdUsers)
        . "\n";
} catch (Throwable $exception) {

    // หากส่วนใดผิดพลาด ให้ย้อนกลับทั้งหมด
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    fwrite(
        STDERR,
        "\nไม่สำเร็จ: "
            . $exception->getMessage()
            . "\n"
    );

    exit(1);
}
