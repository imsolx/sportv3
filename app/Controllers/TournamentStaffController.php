<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\TournamentStaffService;
use DomainException;

final class TournamentStaffController
{
    public function __construct(private TournamentStaffService $staff) {}

    public function handle(string $id, string $method, array $query, array $form): array
    {
        $context = $this->staff->authorize($id);
        $status = 200;
        $error = '';

        if ($method === 'POST') {
            if (\post_body_too_large()) {
                throw new DomainException('ข้อมูลที่ส่งมีขนาดใหญ่เกินไป', 413);
            }
            if (!\csrf_valid(is_string($form['csrf_token'] ?? null) ? $form['csrf_token'] : '')) {
                throw new DomainException('แบบฟอร์มหมดอายุ กรุณาโหลดหน้าใหม่', 403);
            }

            $action = is_string($form['action'] ?? null) ? $form['action'] : '';
            try {
                $message = $this->staff->mutate($id, $action, $form);
                $_SESSION['tournament_staff_notice'] = ['id' => $id, 'message' => $message];
                return ['http_status' => 303];
            } catch (DomainException $problem) {
                if (!in_array($problem->getCode(), [409, 422], true)) {
                    throw $problem;
                }

                // Re-read context for an accurate read-only view after a rejected write.
                $context = $this->staff->authorize($id);
                $status = $problem->getCode();
                $error = $problem->getMessage();
            }
        }

        $notice = $_SESSION['tournament_staff_notice'] ?? [];
        $message = '';
        if (($notice['id'] ?? null) === $id && $method === 'GET') {
            $message = (string) ($notice['message'] ?? '');
            unset($_SESSION['tournament_staff_notice']);
        }

        $search = is_string($query['q'] ?? null) ? trim($query['q']) : '';
        if (preg_match('/\A.{0,254}\z/u', $search) !== 1) {
            $search = '';
        }
        $role = is_string($query['role_filter'] ?? null) ? $query['role_filter'] : '';

        return $context + $this->staff->listing($id, $search, $role) + [
            'http_status' => $status,
            'form_error' => $error,
            'notice' => $message,
            'can_edit' => $context['tournament']['status'] === 'DRAFT',
        ];
    }
}
