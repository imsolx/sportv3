<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Session;
use App\Middleware\PermissionMiddleware;
use App\Services\CmsBannerService;
use App\Services\SystemNavigation;
use DomainException;
use Throwable;

final class CmsBannerController
{
    public function __construct(
        private PermissionMiddleware $permissions,
        private CmsBannerService $banners
    ) {}

    public function manage(): void
    {
        header('Cache-Control: no-store');
        $method = $_SERVER['REQUEST_METHOD'];
        if (!in_array($method, ['GET', 'POST'], true)) {
            header('Allow: GET, POST');
            http_response_code(405);
            return;
        }
        $user = $this->permissions->requireSystemPermission(CmsBannerService::PERMISSION);
        $notice = $_SESSION['cms_banner_notice'] ?? null;
        unset($_SESSION['cms_banner_notice']);
        $retry = null;
        $error = null;

        if ($method === 'POST') {
            $action = post_string('action');
            try {
                if (post_body_too_large()) {
                    throw new DomainException('ขนาดคำขอเกินกำหนด กรุณาเลือกภาพไม่เกิน 5 MB', 413);
                }
                if (!csrf_valid(post_string('csrf_token'))) {
                    throw new DomainException('คำขอหมดอายุ กรุณาเปิดหน้าใหม่แล้วลองอีกครั้ง', 403);
                }

                // Allow other requests in the same session to proceed during image work.
                session_write_close();
                $this->banners->save((string) $user['user_id'], $action, $_POST, $_FILES['image'] ?? null);
                Session::start();
                $_SESSION['cms_banner_notice'] = match ($action) {
                    'create' => 'เพิ่มแบนเนอร์แล้ว แบนเนอร์ยังปิดเผยแพร่',
                    'edit' => 'บันทึกแบนเนอร์แล้ว',
                    'visibility' => 'เปลี่ยนสถานะเผยแพร่แล้ว',
                };
                header('Location: system-banners.php', true, 303);
                return;
            } catch (DomainException $exception) {
                $status = $exception->getCode();
                if (!in_array($status, [403, 404, 409, 413, 422], true)) {
                    throw $exception;
                }
                http_response_code($status);
                $error = $exception->getMessage();
                if ($status === 422 && in_array($action, ['create', 'edit'], true)) {
                    $retry = ['action' => $action];
                    foreach (['banner_id', 'revision', 'title', 'alt_text', 'target_url', 'sort_order', 'starts_at', 'ends_at'] as $key) {
                        $retry[$key] = substr(post_string($key), 0, 2048);
                    }
                }
            } catch (Throwable $exception) {
                error_log('[Sport V3 CMS Banner] ' . $exception->getMessage());
                http_response_code(500);
                $error = 'บันทึกแบนเนอร์ไม่สำเร็จ กรุณาเปิดรายการล่าสุดก่อนลองอีกครั้ง';
            }
            Session::start();
        }

        $data = [
            'title' => 'จัดการแบนเนอร์',
            'user' => $user,
            'active_menu' => 'website',
            'system_menus' => SystemNavigation::menus($user['system_permissions']),
            'page_scripts' => ['assets/js/dialog.js', 'assets/js/system-banners.js'],
        ];
        $banners = $this->banners->listAll();
        ob_start();
        require BASE_PATH . '/app/Views/system/banners.php';
        $content = (string) ob_get_clean();
        require BASE_PATH . '/app/Views/layouts/system.php';
    }

    public function preview(): void
    {
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        header('Cross-Origin-Resource-Policy: same-origin');
        $method = $_SERVER['REQUEST_METHOD'];
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            header('Allow: GET, HEAD');
            http_response_code(405);
            return;
        }
        $this->permissions->requireSystemPermission(CmsBannerService::PERMISSION);
        session_write_close();
        $id = $_GET['id'] ?? '';
        $image = is_string($id) ? $this->banners->preview($id) : null;
        if ($image === null) {
            http_response_code(404);
            return;
        }
        header('Content-Type: ' . $image['mime_type']);
        header('Content-Length: ' . strlen($image['bytes']));
        header('Content-Disposition: inline');
        if ($method === 'GET') {
            echo $image['bytes'];
        }
    }
}
