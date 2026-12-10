<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\TournamentPrService;
use DomainException;
use Throwable;

/**
 * หน้าที่: ควบคุม Request และ Response
 * ของโมดูลประชาสัมพันธ์ภายในทัวร์นาเมนท์
 *
 * รองรับ:
 * - PR Overview
 * - News Listing
 * - News Detail
 *
 * Phase 03.3: Read-only
 */
final class TournamentPrController
{
    public function __construct(
        private TournamentPrService $posts
    ) {}


    // ==========================================
    // 1. ภาพรวมงานประชาสัมพันธ์
    // ==========================================

    public function handleOverview(
        string $tournamentId
    ): array {

        return $this->handleRead(

            'ภาพรวมงานประชาสัมพันธ์',

            'overview',

            fn(): array =>
            $this->posts
                ->getOverviewForCurrentUser(
                    $tournamentId
                )
        );
    }


    // ==========================================
    // 2. หน้าจัดการข่าวสาร
    // ==========================================

    public function handle(
        string $tournamentId
    ): array {

        return $this->handleRead(

            'จัดการข่าวสาร',

            'news',

            fn(): array =>
            $this->posts
                ->getForCurrentUser(
                    $tournamentId,
                    [
                        'search' =>
                        $_GET['search'] ?? '',

                        'type' =>
                        $_GET['type'] ?? '',

                        'status' =>
                        $_GET['status'] ?? '',

                        'page' =>
                        $_GET['page'] ?? '1',
                    ]
                )
        );
    }


    // ==========================================
    // 3. หน้ารายละเอียดข่าว
    // ==========================================

    public function handleDetail(
        string $tournamentId,
        string $postId
    ): array {

        return $this->handleRead(

            'รายละเอียดข่าวสาร',

            'news',

            fn(): array =>
            $this->posts
                ->getPostForCurrentUser(
                    $tournamentId,
                    $postId
                )
        );
    }


    // ==========================================
    // 4. Shared Read Request Handler
    // ==========================================

    private function handleRead(
        string $title,
        string $activeMenu,
        callable $operation
    ): array {

        // เตรียมข้อมูลพื้นฐานสำหรับ View

        $data = $this->defaultData(
            $title,
            $activeMenu
        );


        // --------------------------------------
        // 4.1 HTTP Method Validation
        // --------------------------------------

        $method =
            $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if ($method !== 'GET') {

            $data['http_status'] = 405;

            $data['error'] =
                'ไม่รองรับวิธีการส่งคำขอนี้';

            $data['allow_methods'] = ['GET'];

            return $data;
        }


        // --------------------------------------
        // 4.2 Execute Service
        // --------------------------------------

        try {

            $result = $operation();

            return array_replace(
                $data,
                $result
            );


            // --------------------------------------
            // 4.3 Domain Error Handling
            // --------------------------------------

        } catch (DomainException $exception) {

            $code = $exception->getCode();

            if (!in_array(
                $code,
                [401, 403, 404, 409, 422],
                true
            )) {

                return $this->internalError(
                    $title,
                    $activeMenu,
                    $exception
                );
            }

            // คืนเฉพาะข้อมูลพื้นฐาน
            // ไม่ส่งข้อมูลที่มีการป้องกันกลับไป

            $data['http_status'] = $code;

            $data['error'] =
                $exception->getMessage();

            $data['requires_login'] =
                $code === 401;

            return $data;


            // --------------------------------------
            // 4.4 Unexpected Error Handling
            // --------------------------------------

        } catch (Throwable $exception) {

            return $this->internalError(
                $title,
                $activeMenu,
                $exception
            );
        }
    }


    // ==========================================
    // 5. Default View Data
    // ==========================================

    private function defaultData(
        string $title,
        string $activeMenu
    ): array {

        return [

            'title' => $title,

            'active_menu' => $activeMenu,

            'tournament' => null,

            'dashboard_user' => [],

            'dashboard_menus' => [],

            'dashboard_navigation_enabled' => false,

            'role_code' => '',


            // PR Content

            'posts' => [],

            'recent_posts' => [],

            'post' => null,

            'media' => [],


            // PR Summary

            'summary' => [

                'total' => 0,

                'draft' => 0,

                'scheduled' => 0,

                'published' => 0,

                'archived' => 0,

            ],


            // Search & Filters

            'filters' => [

                'search' => '',

                'type' => '',

                'status' => '',

                'page' => 1,

            ],


            // Pagination

            'pagination' => [

                'page' => 1,

                'per_page' => 15,

                'total' => 0,

                'total_pages' => 1,

                'has_previous' => false,

                'has_next' => false,

                'from' => 0,

                'to' => 0,

            ],


            // HTTP Response State

            'error' => '',

            'notice' => '',

            'requires_login' => false,

            'http_status' => 200,

            'redirect' => null,

            'allow_methods' => ['GET'],

        ];
    }


    // ==========================================
    // 6. Internal Server Error
    // ==========================================

    private function internalError(
        string $title,
        string $activeMenu,
        Throwable $exception
    ): array {

        error_log(

            '[Sport V3 Tournament PR] '

                . $exception->getMessage()
        );

        $data = $this->defaultData(
            $title,
            $activeMenu
        );

        $data['http_status'] = 500;

        $data['error'] =
            'โหลดข้อมูลประชาสัมพันธ์ไม่สำเร็จ '
            . 'กรุณาลองใหม่ภายหลัง';

        return $data;
    }
}
