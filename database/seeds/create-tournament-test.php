<?php

declare(strict_types=1);

/**
 * เตรียมบัญชีและโครงการสำหรับทดสอบพื้นที่ TOURNAMENT
 * สร้างผู้ใช้ ACTIVE พร้อมโครงการ DRAFT
 * และมอบหมายบทบาท OPERATION_ADMIN ในโครงการนั้น
 * เรียกใช้ผ่าน Terminal เท่านั้น
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// อ่านข้อมูลจากผู้รันสคริปต์
$readLine = static function (string $prompt): string {
    echo $prompt;

    $value = fgets(STDIN);

    if ($value === false) {
        throw new RuntimeException(
            'ไม่สามารถอ่านข้อมูลจาก Terminal ได้'
        );
    }

    return rtrim($value, "\r\n");
};

$pdo = null;

try {
    echo "สร้างบัญชีและโครงการทดสอบ Sport V3\n";
    echo "ใช้รหัสผ่านเฉพาะสำหรับทดสอบ\n";
    echo "หมายเหตุ: รหัสผ่านที่กรอกจะแสดงใน Terminal\n\n";

    $email = strtolower(trim(
        $readLine('อีเมลบัญชีทดสอบ: ')
    ));

    $password = $readLine('รหัสผ่าน: ');
    $confirmation = $readLine('ยืนยันรหัสผ่าน: ');

    // ตรวจข้อมูลก่อนเริ่มเขียนฐานข้อมูล
    if (
        !filter_var($email, FILTER_VALIDATE_EMAIL)
        || strlen($email) > 254
    ) {
        throw new RuntimeException('รูปแบบอีเมลไม่ถูกต้อง');
    }

    if (
        strlen($password) < 12
        || strlen($password) > 72
        || str_contains($password, "\0")
    ) {
        throw new RuntimeException(
            'รหัสผ่านต้องยาว 12–72 ไบต์'
        );
    }

    if ($password !== $confirmation) {
        throw new RuntimeException('รหัสผ่านไม่ตรงกัน');
    }

    $passwordHash = password_hash(
        $password,
        PASSWORD_DEFAULT
    );

    unset($password, $confirmation);

    // ใช้การเชื่อมต่อเดิม โดยไม่ต้องเริ่ม PHP Session
    $pdo = require dirname(__DIR__, 2)
        . '/config/database.php';

    if (!$pdo instanceof PDO) {
        throw new RuntimeException(
            'config/database.php ต้องส่งกลับ PDO'
        );
    }

    $pdo->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    $pdo->exec("SET SESSION time_zone = '+00:00'");

    // ป้องกันการสร้างทับบัญชีเดิม
    $statement = $pdo->prepare(
        "SELECT user_id
         FROM users
         WHERE email = :email
         LIMIT 1"
    );

    $statement->execute(['email' => $email]);

    if ($statement->fetchColumn() !== false) {
        throw new RuntimeException(
            'อีเมลนี้มีบัญชีอยู่แล้ว ไม่มีการแก้ไขบัญชีเดิม'
        );
    }

    // ตรวจบทบาทที่ต้องใช้
    $role = $pdo->query(
        "SELECT role_code
         FROM roles
         WHERE role_code = 'OPERATION_ADMIN'
           AND scope = 'TOURNAMENT'"
    )->fetchColumn();

    if ($role === false) {
        throw new RuntimeException(
            'ไม่พบบทบาท OPERATION_ADMIN'
        );
    }

    // สร้างทุกส่วนร่วมกัน หากส่วนใดผิดพลาดจะย้อนกลับ
    $pdo->beginTransaction();

    $statement = $pdo->prepare(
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

    $statement->execute([
        'email' => $email,
        'password_hash' => $passwordHash,
        'display_name' => 'Operation Admin ทดสอบ',
    ]);

    $userId = $pdo->lastInsertId();

    // สร้างโครงการโดยให้บัญชีทดสอบเป็นเจ้าของ
    $statement = $pdo->prepare(
        "INSERT INTO tournaments (
            slug,
            name,
            description,
            owner_user_id,
            scope,
            status
         ) VALUES (
            :slug,
            :name,
            :description,
            :owner_user_id,
            'TOURNAMENT',
            'DRAFT'
         )"
    );

    $statement->execute([
        'slug' => 'test-v3-' . bin2hex(random_bytes(6)),
        'name' => 'โครงการทดสอบกีฬา V3',
        'description' => 'ข้อมูลสำหรับทดสอบพื้นที่โครงการ',
        'owner_user_id' => $userId,
    ]);

    $tournamentId = $pdo->lastInsertId();

    // มอบหมายบทบาทภายในโครงการ
    $statement = $pdo->prepare(
        "INSERT INTO tournament_staff (
            tournament_id,
            user_id,
            role_code,
            scope,
            status
         ) VALUES (
            :tournament_id,
            :user_id,
            'OPERATION_ADMIN',
            'TOURNAMENT',
            'ACTIVE'
         )"
    );

    $statement->execute([
        'tournament_id' => $tournamentId,
        'user_id' => $userId,
    ]);

    // บันทึกประวัติการเตรียมข้อมูล โดยไม่เก็บรหัสผ่าน
    $statement = $pdo->prepare(
        "INSERT INTO audit_logs (
            tournament_id,
            action_code,
            entity_table,
            entity_key,
            after_json
         ) VALUES (
            :tournament_id,
            'test.fixture.created',
            'tournaments',
            :entity_key,
            :after_json
         )"
    );

    $statement->execute([
        'tournament_id' => $tournamentId,
        'entity_key' => $tournamentId,
        'after_json' => json_encode(
            [
                'user_id' => $userId,
                'tournament_id' => $tournamentId,
                'role_code' => 'OPERATION_ADMIN',
            ],
            JSON_THROW_ON_ERROR
        ),
    ]);

    $pdo->commit();

    echo "\nสร้างข้อมูลทดสอบสำเร็จ\n";
    echo "User ID: {$userId}\n";
    echo "Tournament ID: {$tournamentId}\n";
    echo "บทบาท: OPERATION_ADMIN\n";
    echo "เข้าใช้งานผ่านหน้า Login เดิมได้แล้ว\n";
} catch (Throwable $exception) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    fwrite(
        STDERR,
        "\nไม่สำเร็จ: " . $exception->getMessage() . "\n"
    );

    exit(1);
}
