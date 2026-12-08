<?php

declare(strict_types=1);

/**
 * สร้างบัญชีสำหรับทดสอบการเพิ่มทีมงานผ่านหน้าเว็บ
 * ไม่กำหนดบทบาทหรือเพิ่มสมาชิกเข้าโครงการอัตโนมัติ
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$accounts = [
    [
        'email' => 'staff-test-manager@example.test',
        'name' => 'ผู้จัดการกีฬาทดสอบ',
    ],
    [
        'email' => 'staff-test-official@example.test',
        'name' => 'กรรมการทดสอบ',
    ],
    [
        'email' => 'staff-test-pr@example.test',
        'name' => 'ประชาสัมพันธ์ทดสอบ',
    ],
];

$pdo = null;
$created = [];

try {

    $pdo = require dirname(__DIR__)
        . '/config/database.php';

    if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== 'sportv3') {
        throw new RuntimeException('ฐานข้อมูลไม่ถูกต้อง');
    }

    $pdo->beginTransaction();

    $check = $pdo->prepare(
        "SELECT user_id
         FROM users
         WHERE email = ?
         LIMIT 1 FOR UPDATE"
    );

    $insert = $pdo->prepare(
        "INSERT INTO users (
            scope,
            email,
            password_hash,
            display_name,
            status
         ) VALUES (
            'TOURNAMENT',
            ?,
            ?,
            ?,
            'ACTIVE'
         )"
    );

    $audit = $pdo->prepare(
        "INSERT INTO audit_logs (
            action_code,
            entity_table,
            entity_key,
            after_json
         ) VALUES (?, ?, ?, ?)"
    );

    foreach ($accounts as $account) {

        $check->execute([$account['email']]);

        if ($check->fetchColumn() !== false) {

            throw new RuntimeException(
                'มีบัญชีนี้อยู่แล้ว: '
                    . $account['email']
                    . ' — จะไม่สร้างทับบัญชีเดิม'
            );
        }

        $password = bin2hex(random_bytes(12));

        $insert->execute([
            $account['email'],
            password_hash($password, PASSWORD_DEFAULT),
            $account['name'],
        ]);

        $userId = (string) $pdo->lastInsertId();

        $audit->execute([
            'test.fixture.created',
            'users',
            $userId,
            json_encode([
                'email' => $account['email'],
                'scope' => 'TOURNAMENT',
                'status' => 'ACTIVE',
            ], JSON_THROW_ON_ERROR),
        ]);

        $created[] = [
            'email' => $account['email'],
            'password' => $password,
            'name' => $account['name'],
        ];
    }

    $pdo->commit();

    echo "\nสร้างบัญชีทดสอบสำเร็จ 3 บัญชี\n";

    foreach ($created as $account) {

        echo "\n-------------------------\n";
        echo "Name: {$account['name']}\n";
        echo "Email: {$account['email']}\n";
        echo "Password: {$account['password']}\n";
    }

    echo "\nยังไม่มีการเพิ่มสมาชิกเข้าโครงการ\n";
} catch (Throwable $e) {

    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    fwrite(STDERR, $e->getMessage() . PHP_EOL);

    exit(1);
}
