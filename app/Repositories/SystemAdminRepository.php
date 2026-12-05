<?php

// หน้าที่: จัดเก็บข้อมูลผู้ดูแลระบบ
// การทำงาน: ตรวจว่ามี System Admin แล้วหรือยัง และสร้างบัญชีใหม่

declare(strict_types=1);

namespace App\Repositories;

use DomainException;
use PDO;
use RuntimeException;
use Throwable;

final class SystemAdminRepository
{
    public function __construct(private PDO $pdo) {}

    public function exists(): bool
    {
        return $this->pdo->query(
            "SELECT user_id
             FROM system_user_roles
             WHERE role_code = 'SYSTEM_ADMIN'
               AND scope = 'SYSTEM'
             LIMIT 1"
        )->fetchColumn() !== false;
    }

    public function create(
        string $name,
        string $email,
        string $passwordHash
    ): void {
        $this->pdo->beginTransaction();

        try {
            // ล็อกแถวบทบาท ป้องกันสร้างพร้อมกันหลายหน้าต่าง
            $role = $this->pdo->query(
                "SELECT role_code
                 FROM roles
                 WHERE role_code = 'SYSTEM_ADMIN'
                   AND scope = 'SYSTEM'
                 FOR UPDATE"
            )->fetchColumn();

            if ($role === false) {
                throw new RuntimeException(
                    'Missing SYSTEM_ADMIN role.'
                );
            }

            if ($this->exists()) {
                throw new DomainException(
                    'มีบัญชี System Admin แล้ว'
                );
            }

            $statement = $this->pdo->prepare(
                "INSERT INTO users (
                    scope, email, password_hash,
                    display_name, status
                 ) VALUES (
                    'SYSTEM', :email, :password_hash,
                    :display_name, 'ACTIVE'
                 )"
            );

            $statement->execute([
                'email' => $email,
                'password_hash' => $passwordHash,
                'display_name' => $name,
            ]);

            $userId = $this->pdo->lastInsertId();

            $statement = $this->pdo->prepare(
                "INSERT INTO system_user_roles (
                    user_id, role_code, scope
                 ) VALUES (
                    :user_id, 'SYSTEM_ADMIN', 'SYSTEM'
                 )"
            );

            $statement->execute([
                'user_id' => $userId,
            ]);

            $statement = $this->pdo->prepare(
                "INSERT INTO audit_logs (
                    actor_user_id, action_code,
                    entity_table, entity_key
                 ) VALUES (
                    :actor_user_id, 'system.admin.bootstrap',
                    'users', :entity_key
                 )"
            );

            $statement->execute([
                'actor_user_id' => $userId,
                'entity_key' => $userId,
            ]);

            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $exception;
        }
    }
}
