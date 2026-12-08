<?php

// หน้าที่: จัดการการเข้าสู่ระบบและออกจากระบบ
// การทำงาน: ตรวจรหัสผ่าน ผูก session กับบัญชี และตรวจผู้ใช้ปัจจุบัน

declare(strict_types=1);

namespace App\Services;

use App\Core\Session;
use App\Repositories\AuthRepository;
use DomainException;

final class AuthService
{
    // ใช้ตรวจรหัสผ่านกรณีไม่พบบัญชี เพื่อลดความต่างของเวลา
    private const DUMMY_HASH =
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi';

    public function __construct(
        private AuthRepository $repository,
        private ?RolePreview $rolePreview = null
    ) {}

    public function login(
        string $email,
        string $password
    ): void {
        $message = 'อีเมลหรือรหัสผ่านไม่ถูกต้อง '
            . 'หรือบัญชียังไม่พร้อมใช้งาน';

        if (
            !filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($email) > 254
            || $password === ''
            || strlen($password) > 72
            || str_contains($password, "\0")
        ) {
            throw new DomainException($message);
        }

        $user = $this->repository->findByEmail($email);

        $hash = $user['password_hash']
            ?? self::DUMMY_HASH;

        $passwordMatches = password_verify(
            $password,
            $hash
        );

        if (
            $user === null
            || !$passwordMatches
            || $user['status'] !== 'ACTIVE'
        ) {
            throw new DomainException($message);
        }

        Session::regenerate();

        $token = bin2hex(random_bytes(32));

        $sessionId = $this->repository->createSession(
            (string) $user['user_id'],
            hash('sha256', $token, true),
            gmdate('Y-m-d H:i:s', time() + 7200)
        );

        $_SESSION['auth'] = [
            'session_id' => $sessionId,
            'token' => $token,
        ];

        // เปลี่ยน CSRF token หลังเข้าสู่ระบบ
        unset($_SESSION['csrf_token'], $_SESSION['role_preview']);
    }

    public function currentUser(): ?array
    {
        $account = $this->signedInUser();
        $preview = $_SESSION['role_preview'] ?? null;

        if ($account === null || $preview === null) {
            return $account;
        }

        $option = $this->rolePreview?->options($account)[$preview] ?? null;
        $tournamentId = $_GET['tournament_id'] ?? null;

        if (
            $option === null
            || ($tournamentId !== null && (string) $option['tournament_id'] !== $tournamentId)
        ) {
            return null;
        }

        return $option;
    }

    public function signedInUser(): ?array
    {
        $auth = $_SESSION['auth'] ?? null;

        if (
            !is_array($auth)
            || !isset($auth['session_id'], $auth['token'])
            || !is_string($auth['session_id'])
            || !is_string($auth['token'])
        ) {
            return null;
        }

        $user = $this->repository->findActiveSession(
            $auth['session_id'],
            hash('sha256', $auth['token'], true)
        );

        if ($user === null) {
            unset($_SESSION['auth'], $_SESSION['role_preview']);
        }

        return $user;
    }


    /**
     * ออกจากระบบเฉพาะ Session ปัจจุบัน
     */
    public function logout(): void
    {
        $auth = $_SESSION['auth'] ?? null;

        try {
            if (
                is_array($auth)
                && isset($auth['session_id'], $auth['token'])
                && is_string($auth['session_id'])
                && is_string($auth['token'])
            ) {
                $this->repository->revokeSession(
                    $auth['session_id'],
                    hash('sha256', $auth['token'], true)
                );
            }
        } finally {
            // ล้างข้อมูลทั้งหมดของ PHP Session ปัจจุบัน
            $_SESSION = [];

            // เปลี่ยน Session ID และลบข้อมูลของ ID เดิม
            Session::regenerate();
        }
    }
}
