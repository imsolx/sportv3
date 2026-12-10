<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\TournamentRepository;
use App\Repositories\TournamentPrRepository;
use DomainException;

/**
 * หน้าที่: ควบคุม Business Logic ของงานประชาสัมพันธ์
 *
 * การทำงาน:
 * - ตรวจสอบ Authentication และ Tournament Scope
 * - ตรวจสอบ Permission จากฐานข้อมูล
 * - อ่านภาพรวมและรายการข่าว
 * - ตรวจสอบ Search, Filter และ Pagination
 * - ป้องกันการเข้าถึงข่าวข้ามทัวร์นาเมนต์
 */
final class TournamentPrService
{
    public const PERMISSION = 'tournament.pr.manage';

    private const PAGE_SIZE = 15;

    private const POST_TYPES = [
        'NEWS',
        'ANNOUNCEMENT',
        'HIGHLIGHT',
    ];

    private const POST_STATUSES = [
        'DRAFT',
        'SCHEDULED',
        'PUBLISHED',
        'ARCHIVED',
    ];

    public function __construct(
        private AuthService $auth,
        private TournamentRepository $tournaments,
        private TournamentPrRepository $posts
    ) {}


    // ==========================================
    // 1. ภาพรวมงานประชาสัมพันธ์
    // ==========================================

    public function getOverviewForCurrentUser(
        string $tournamentId
    ): array {

        $context = $this->getAuthorizedContext(
            $tournamentId
        );

        $id = (string)
        $context['tournament']['tournament_id'];

        return [

            'tournament' =>
            $context['tournament'],

            'dashboard_user' =>
            $context['dashboard_user'],

            'role_code' =>
            $context['role_code'],

            'summary' =>
            $this->posts->getSummary($id),

            'recent_posts' =>
            $this->posts->listPosts(
                $id,
                '',
                '',
                '',
                5,
                0
            ),

        ];
    }


    // ==========================================
    // 2. รายการข่าวพร้อม Filter และ Pagination
    // ==========================================

    public function getForCurrentUser(
        string $tournamentId,
        array $input = []
    ): array {

        // ตรวจสิทธิ์ก่อนอ่านข้อมูลข่าว

        $context = $this->getAuthorizedContext(
            $tournamentId
        );

        $id = (string)
        $context['tournament']['tournament_id'];

        $filters = $this->validateFilters($input);


        // --------------------------------------
        // 2.1 จำนวนข่าวที่ตรงกับเงื่อนไข
        // --------------------------------------

        $total = $this->posts->countPosts(
            $id,
            $filters['search'],
            $filters['type'],
            $filters['status']
        );


        // --------------------------------------
        // 2.2 คำนวณ Pagination
        // --------------------------------------

        $totalPages = max(
            1,
            (int) ceil($total / self::PAGE_SIZE)
        );

        // ป้องกันหน้าที่เกินจำนวนรายการจริง

        $page = min(
            $filters['page'],
            $totalPages
        );

        $offset = ($page - 1)
            * self::PAGE_SIZE;

        $filters['page'] = $page;


        // --------------------------------------
        // 2.3 อ่านรายการข่าว
        // --------------------------------------

        $posts = $this->posts->listPosts(
            $id,
            $filters['search'],
            $filters['type'],
            $filters['status'],
            self::PAGE_SIZE,
            $offset
        );


        // --------------------------------------
        // 2.4 ส่งข้อมูลสำหรับ Controller และ View
        // --------------------------------------

        return [

            'tournament' =>
            $context['tournament'],

            'dashboard_user' =>
            $context['dashboard_user'],

            'role_code' =>
            $context['role_code'],

            'summary' =>
            $this->posts->getSummary($id),

            'posts' => $posts,

            'filters' => $filters,

            'pagination' => [

                'page' => $page,

                'per_page' => self::PAGE_SIZE,

                'total' => $total,

                'total_pages' => $totalPages,

                'has_previous' => $page > 1,

                'has_next' => $page < $totalPages,

                'from' => $total === 0
                    ? 0
                    : $offset + 1,

                'to' => min(
                    $offset + count($posts),
                    $total
                ),

            ],

        ];
    }


    // ==========================================
    // 3. อ่านรายละเอียดข่าว
    // ==========================================

    public function getPostForCurrentUser(
        string $tournamentId,
        string $postId
    ): array {

        $context = $this->getAuthorizedContext(
            $tournamentId
        );

        if (!$this->validId($postId)) {

            throw new DomainException(
                'ไม่พบข่าวสารที่ต้องการ',
                404
            );
        }

        $id = (string)
        $context['tournament']['tournament_id'];

        // ค้นหาด้วย Tournament ID และ Post ID
        // ร่วมกันเสมอ

        $post = $this->posts->findPost(
            $id,
            $postId
        );

        if ($post === null) {

            throw new DomainException(
                'ไม่พบข่าวสารที่ต้องการ',
                404
            );
        }

        return [

            'tournament' =>
            $context['tournament'],

            'dashboard_user' =>
            $context['dashboard_user'],

            'role_code' =>
            $context['role_code'],

            'post' => $post,

            'media' =>
            $this->posts->listPostMedia(
                $id,
                $postId
            ),

        ];
    }


    // ==========================================
    // 4. Authorization และ Tournament Context
    // ==========================================

    private function getAuthorizedContext(
        string $tournamentId
    ): array {

        // --------------------------------------
        // 4.1 ตรวจสอบ Session
        // --------------------------------------

        $user = $this->auth->currentUser();

        if ($user === null) {

            throw new DomainException(
                'กรุณาเข้าสู่ระบบก่อน',
                401
            );
        }


        // --------------------------------------
        // 4.2 ตรวจสอบ Account Scope
        // --------------------------------------

        if (
            ($user['scope'] ?? null)
            !== 'TOURNAMENT'
        ) {

            throw new DomainException(
                'บัญชีนี้ไม่มีสิทธิ์เข้าพื้นที่โครงการ',
                403
            );
        }


        // --------------------------------------
        // 4.3 ตรวจสอบ Tournament ID
        // --------------------------------------

        if (!$this->validId($tournamentId)) {

            throw new DomainException(
                'ไม่พบโครงการที่ต้องการ',
                404
            );
        }

        $userId = (string) $user['user_id'];


        // --------------------------------------
        // 4.4 ตรวจสอบสมาชิกและ Permission
        // --------------------------------------

        $prContext = $this->posts->findContext(
            $tournamentId,
            $userId
        );

        if ($prContext === null) {

            throw new DomainException(
                'คุณไม่มีสิทธิ์เข้าถึงงานประชาสัมพันธ์',
                403
            );
        }


        // --------------------------------------
        // 4.5 อ่านรายละเอียดโครงการ
        // --------------------------------------

        $tournament =
            $this->tournaments->findOneForUser(
                $tournamentId,
                $userId
            );

        if ($tournament === null) {

            throw new DomainException(
                'ไม่พบโครงการที่สามารถเข้าถึงได้',
                404
            );
        }


        // --------------------------------------
        // 4.6 ตรวจความสอดคล้องของ Context
        // --------------------------------------

        if (
            (string) $tournament['staff_id']
            !== (string) $prContext['staff_id']

            || $tournament['role_code']
            !== $prContext['role_code']

            || $tournament['status']
            !== $prContext['status']
        ) {

            throw new DomainException(
                'สิทธิ์หรือสถานะโครงการเปลี่ยนแปลง '
                    . 'กรุณาโหลดหน้าใหม่',
                403
            );
        }


        return [

            'user_id' => $userId,

            'staff_id' =>
            (string) $prContext['staff_id'],

            'role_code' =>
            (string) $prContext['role_code'],

            'tournament' => $tournament,

            'dashboard_user' => [

                'display_name' =>
                (string) $user['display_name'],

                'email' =>
                (string) $user['email'],

            ],

        ];
    }


    // ==========================================
    // 5. ตรวจสอบ Filter
    // ==========================================

    private function validateFilters(
        array $input
    ): array {

        $search = $input['search'] ?? '';
        $type = $input['type'] ?? '';
        $status = $input['status'] ?? '';
        $page = $input['page'] ?? '1';


        // --------------------------------------
        // 5.1 Search
        // --------------------------------------

        if (
            !is_string($search)
            || preg_match('//u', $search) !== 1
        ) {

            throw new DomainException(
                'คำค้นหาไม่ถูกต้อง',
                422
            );
        }

        $search = trim($search);

        if (
            mb_strlen($search, 'UTF-8') > 160
            || preg_match(
                '/[\x00-\x1F\x7F]/',
                $search
            ) === 1
        ) {

            throw new DomainException(
                'คำค้นหายาวเกินกำหนด '
                    . 'หรือมีอักขระที่ไม่ถูกต้อง',
                422
            );
        }


        // --------------------------------------
        // 5.2 Post Type
        // --------------------------------------

        if (
            !is_string($type)
            || (
                $type !== ''
                && !in_array(
                    $type,
                    self::POST_TYPES,
                    true
                )
            )
        ) {

            throw new DomainException(
                'ประเภทข่าวไม่ถูกต้อง',
                422
            );
        }


        // --------------------------------------
        // 5.3 Post Status
        // --------------------------------------

        if (
            !is_string($status)
            || (
                $status !== ''
                && !in_array(
                    $status,
                    self::POST_STATUSES,
                    true
                )
            )
        ) {

            throw new DomainException(
                'สถานะข่าวไม่ถูกต้อง',
                422
            );
        }


        // --------------------------------------
        // 5.4 Page Number
        // --------------------------------------

        if (is_int($page)) {
            $page = (string) $page;
        }

        if (
            !is_string($page)
            || preg_match(
                '/\A[1-9][0-9]{0,6}\z/',
                $page
            ) !== 1
        ) {

            throw new DomainException(
                'หมายเลขหน้าไม่ถูกต้อง',
                422
            );
        }


        return [

            'search' => $search,

            'type' => $type,

            'status' => $status,

            'page' => (int) $page,

        ];
    }


    // ==========================================
    // 6. Identifier Validation
    // ==========================================

    private function validId(string $id): bool
    {
        return preg_match(
            '/\A[1-9][0-9]{0,19}\z/',
            $id
        ) === 1

            && (
                strlen($id) < 20
                || strcmp(
                    $id,
                    '18446744073709551615'
                ) <= 0
            );
    }
}
