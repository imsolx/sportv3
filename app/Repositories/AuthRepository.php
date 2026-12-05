<?php

// หน้าที่: เข้าถึงข้อมูลผู้ใช้และ session ในฐานข้อมูล
// การทำงาน: ค้นหาบัญชี สร้าง session ตรวจ session และเพิกถอน session

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class AuthRepository
{
    public function __construct(private PDO $pdo) {}

    public function findByEmail(string $email): ?array
    {
        $statement = $this->pdo->prepare(
            "SELECT
                user_id,
                email,
                password_hash,
                display_name,
                scope,
                status
             FROM users
             WHERE email = :email
             LIMIT 1"
        );

        $statement->execute([
            'email' => $email,
        ]);

        $user = $statement->fetch();

        return $user === false ? null : $user;
    }

    public function createSession(
        string $userId,
        string $tokenHash,
        string $expiresAt
    ): string {
        $statement = $this->pdo->prepare(
            "INSERT INTO user_sessions (
                user_id,
                token_hash,
                expires_at
             ) VALUES (
                :user_id,
                :token_hash,
                :expires_at
             )"
        );

        $statement->execute([
            'user_id' => $userId,
            'token_hash' => $tokenHash,
            'expires_at' => $expiresAt,
        ]);

        return $this->pdo->lastInsertId();
    }

    public function findActiveSession(
        string $sessionId,
        string $tokenHash
    ): ?array {
        $statement = $this->pdo->prepare(
            "SELECT
                u.user_id,
                u.email,
                u.display_name,
                u.scope
             FROM user_sessions AS s
             JOIN users AS u
                ON u.user_id = s.user_id
             WHERE s.session_id = :session_id
               AND s.token_hash = :token_hash
               AND s.revoked_at IS NULL
               AND s.expires_at > UTC_TIMESTAMP(6)
               AND u.status = 'ACTIVE'
             LIMIT 1"
        );

        $statement->execute([
            'session_id' => $sessionId,
            'token_hash' => $tokenHash,
        ]);

        $user = $statement->fetch();

        return $user === false ? null : $user;
    }

    /**
     * ยกเลิก Session ปัจจุบัน โดยเก็บประวัติไว้
     */
    public function revokeSession(
        string $sessionId,
        string $tokenHash
    ): void {
        $statement = $this->pdo->prepare(
            "UPDATE user_sessions
         SET revoked_at = UTC_TIMESTAMP(6)
         WHERE session_id = :session_id
           AND token_hash = :token_hash
           AND revoked_at IS NULL"
        );

        $statement->execute([
            'session_id' => $sessionId,
            'token_hash' => $tokenHash,
        ]);
    }
}
