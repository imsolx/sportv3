<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;
use DomainException;
use RuntimeException;
use Throwable;

/**
 * หน้าที่: เข้าถึงข้อมูลกีฬาภายในทัวร์นาเมนท์
 *
 * การทำงาน:
 * - อ่านรายการกีฬาและข้อมูลกีฬาต้นแบบ
 * - ตรวจสอบสิทธิ์การเข้าถึง
 * - จำกัดขอบเขตตามกีฬาที่ได้รับมอบหมาย
 */

final class TournamentSportRepository
{
    public function __construct(
        private PDO $pdo
    ) {}


    // ==========================================
    // 1. อ่านรายการกีฬาภายในทัวร์นาเมนท์
    // ==========================================

    public function findAllForTournament(
        string $tournamentId,
        string $actorUserId
    ): array {

        if (
            !$this->validId($tournamentId)
            || !$this->validId($actorUserId)
        ) {
            return [];
        }

        $statement = $this->pdo->prepare(

            "SELECT

                CAST(ts.tournament_sport_id AS CHAR)
                    AS tournament_sport_id,

                CAST(ts.tournament_id AS CHAR)
                    AS tournament_id,

                CAST(ts.sport_id AS CHAR)
                    AS sport_id,

                ts.event_code,

                ts.display_name,

                ts.category_label,

                ts.is_active,

                ts.competition_status,

                s.code AS sport_code,

                s.name_th AS sport_name_th,

                s.name_en AS sport_name_en,

                s.is_active AS master_is_active,

                CAST(s.icon_asset_id AS CHAR)
                    AS icon_asset_id,

                ts.created_at,

                ts.updated_at,

                (
                    SELECT COUNT(*)
                    FROM team_sport_entries AS e
                    WHERE e.tournament_id = ts.tournament_id
                    AND e.tournament_sport_id = ts.tournament_sport_id
                    AND e.status IN ('REGISTERED', 'CONFIRMED')
                ) AS entry_count

             FROM tournament_sports AS ts

             JOIN sports AS s
                ON s.sport_id = ts.sport_id

             WHERE ts.tournament_id = :tournament_id

               AND EXISTS (

                    SELECT 1

                    FROM tournament_staff AS actor

                    JOIN users AS actor_user
                        ON actor_user.user_id = actor.user_id
                       AND actor_user.scope = actor.scope

                    JOIN role_permissions AS rp
                        ON rp.role_code = actor.role_code
                       AND rp.scope = actor.scope

                    WHERE actor.tournament_id =
                          ts.tournament_id

                      AND actor.user_id = :actor_user_id

                      AND actor.scope = 'TOURNAMENT'

                      AND actor.status = 'ACTIVE'

                      AND actor_user.status = 'ACTIVE'

                      AND rp.permission_code =
                          'tournament.sports.manage'

                      AND (

                          actor.role_code =
                              'OPERATION_ADMIN'

                          OR (

                              actor.role_code =
                                  'SPORT_MANAGER'

                              AND EXISTS (

                                  SELECT 1

                                  FROM sport_staff_assignments
                                      AS assignment

                                  WHERE assignment.tournament_id =
                                        ts.tournament_id

                                    AND assignment.tournament_sport_id =
                                        ts.tournament_sport_id

                                    AND assignment.staff_id =
                                        actor.staff_id

                                    AND assignment.duty =
                                        'MANAGER'

                              )

                          )

                      )

               )

             ORDER BY

                ts.is_active DESC,

                ts.display_name ASC,

                ts.tournament_sport_id ASC"
        );

        $statement->execute([

            'tournament_id' => $tournamentId,

            'actor_user_id' => $actorUserId,

        ]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }


    // ==========================================
    // 2. อ่านกีฬาต้นแบบที่สามารถเพิ่มเข้าโครงการ
    // ==========================================

    public function findAvailableSports(
        string $tournamentId,
        string $actorUserId
    ): array {

        if (
            !$this->validId($tournamentId)
            || !$this->validId($actorUserId)
        ) {
            return [];
        }

        $statement = $this->pdo->prepare(

            "SELECT

            CAST(s.sport_id AS CHAR) AS sport_id,

            s.code,

            s.name_th,

            s.name_en,

            CAST(s.icon_asset_id AS CHAR)
                AS icon_asset_id

         FROM sports AS s

         WHERE s.is_active = 1

           AND EXISTS (

                SELECT 1

                FROM tournament_staff AS actor

                JOIN users AS actor_user
                    ON actor_user.user_id = actor.user_id
                   AND actor_user.scope = actor.scope

                JOIN role_permissions AS rp
                    ON rp.role_code = actor.role_code
                   AND rp.scope = actor.scope

                JOIN tournaments AS t
                    ON t.tournament_id =
                       actor.tournament_id

                WHERE actor.tournament_id =
                      :tournament_id

                  AND actor.user_id = :actor_user_id

                  AND actor.scope = 'TOURNAMENT'

                  AND actor.role_code = 'OPERATION_ADMIN'

                  AND actor.status = 'ACTIVE'

                  AND actor_user.status = 'ACTIVE'

                  AND t.status = 'DRAFT'

                  AND rp.permission_code =
                      'tournament.sports.manage'

           )

         ORDER BY

            s.name_th ASC,

            s.sport_id ASC"
        );

        $statement->execute([

            'tournament_id' => $tournamentId,

            'actor_user_id' => $actorUserId,

        ]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }




    // เพิ่มรายการเดียวผ่านกลไก Transaction กลาง

    public function createSport(
        string $tournamentId,
        string $actorUserId,
        string $sportId,
        string $eventCode,
        string $displayName,
        ?string $categoryLabel = null
    ): string {

        $ids = $this->createSports(
            $tournamentId,
            $actorUserId,
            [[
                'sport_id' => $sportId,
                'event_code' => $eventCode,
                'display_name' => $displayName,
                'category_label' => $categoryLabel,
            ]],
            false
        );

        return $ids[0];
    }


    // ==========================================
    // 3.0 เพิ่มหลายรายการกีฬาใน Transaction เดียว
    // ==========================================

    public function createSports(
        string $tournamentId,
        string $actorUserId,
        array $events,
        bool $checkIdentity = true
    ): array {

        if (count($events) < 1 || count($events) > 50) {
            throw new DomainException(
                'เพิ่มกีฬาได้ครั้งละ 1–50 รายการ',
                422
            );
        }

        $rows = [];

        foreach ($events as $event) {

            if (
                !is_array($event)
                || !is_string($event['sport_id'] ?? null)
                || !is_string($event['event_code'] ?? null)
                || !is_string($event['display_name'] ?? null)
                || (
                    isset($event['category_label'])
                    && !is_string($event['category_label'])
                )
            ) {
                throw new DomainException(
                    'ข้อมูลรายการกีฬาไม่ถูกต้อง',
                    422
                );
            }

            $sportId = $event['sport_id'];

            $code = strtoupper(
                trim($event['event_code'])
            );

            $name = trim($event['display_name']);

            $category = trim(
                $event['category_label'] ?? ''
            );

            $category = $category === ''
                ? null : $category;

            if (
                !$this->validId($sportId)
                || !preg_match(
                    '/\A[A-Z0-9][A-Z0-9_-]{0,79}\z/',
                    $code
                )
                || $name === ''
                || preg_match('//u', $name) !== 1
                || mb_strlen($name, 'UTF-8') > 160
                || (
                    $category !== null
                    && (
                        preg_match('//u', $category) !== 1
                        || mb_strlen($category, 'UTF-8') > 100
                    )
                )
            ) {
                throw new DomainException(
                    'ข้อมูลรายการกีฬาไม่ถูกต้อง',
                    422
                );
            }

            $rows[] = [
                'sport_id' => $sportId,
                'event_code' => $code,
                'display_name' => $name,
                'category_label' => $category,
            ];
        }

        return $this->writeTransaction(
            $tournamentId,
            $actorUserId,

            function () use (
                $tournamentId,
                $actorUserId,
                $rows,
                $checkIdentity
            ): array {

                $ids = [];

                $master = $this->pdo->prepare(
                    "SELECT sport_id
                     FROM sports
                     WHERE sport_id = ?
                       AND is_active = 1
                     FOR UPDATE"
                );

                $duplicate = $this->pdo->prepare(
                    "SELECT tournament_sport_id
                     FROM tournament_sports
                     WHERE tournament_id = ?
                       AND event_code = ?
                     LIMIT 1 FOR UPDATE"
                );

                $sameEvent = $this->pdo->prepare(
                    "SELECT tournament_sport_id
                     FROM tournament_sports
                     WHERE tournament_id = ?
                       AND sport_id = ?
                       AND display_name = ?
                       AND category_label <=> ?
                     LIMIT 1 FOR UPDATE"
                );

                $insert = $this->pdo->prepare(
                    "INSERT INTO tournament_sports (
                        tournament_id,
                        sport_id,
                        event_code,
                        display_name,
                        category_label,
                        is_active,
                        competition_status
                     ) VALUES (
                        ?, ?, ?, ?, ?, 1, 'PREPARING'
                     )"
                );

                foreach ($rows as $row) {

                    // ตรวจสอบกีฬาต้นแบบ
                    $master->execute([
                        $row['sport_id'],
                    ]);

                    if ($master->fetchColumn() === false) {
                        throw new DomainException(
                            'กีฬาต้นแบบไม่พร้อมใช้งาน: '
                                . $row['display_name'],
                            422
                        );
                    }

                    // ตรวจสอบรหัสซ้ำทั้งในฐานข้อมูลและ Batch
                    $duplicate->execute([
                        $tournamentId,
                        $row['event_code'],
                    ]);

                    if ($duplicate->fetchColumn() !== false) {
                        throw new DomainException(
                            'รหัสรายการกีฬาซ้ำ: '
                                . $row['event_code'],
                            409
                        );
                    }

                    if ($checkIdentity) {

                        $sameEvent->execute([
                            $tournamentId,
                            $row['sport_id'],
                            $row['display_name'],
                            $row['category_label'],
                        ]);

                        if (
                            $sameEvent->fetchColumn() !== false
                        ) {
                            throw new DomainException(
                                'มีรายการกีฬานี้แล้ว: '
                                    . $row['display_name'],
                                409
                            );
                        }
                    }

                    $insert->execute([
                        $tournamentId,
                        $row['sport_id'],
                        $row['event_code'],
                        $row['display_name'],
                        $row['category_label'],
                    ]);

                    $id = (string) $this->pdo->lastInsertId();

                    if (!$this->validId($id)) {
                        throw new RuntimeException(
                            'Unable to retrieve sport ID.'
                        );
                    }

                    $this->writeSportAudit(
                        $tournamentId,
                        $actorUserId,
                        $id,
                        'tournament.sport.created',
                        null,
                        $row + [
                            'is_active' => 1,
                            'competition_status' => 'PREPARING',
                        ]
                    );

                    $ids[] = $id;
                }

                return $ids;
            }
        );
    }


    // ==========================================
    // 3.1 แก้ไขรายละเอียดรายการกีฬา
    // ==========================================


    public function updateSport(
        string $tournamentId,
        string $actorUserId,
        string $tournamentSportId,
        array $expected,
        string $eventCode,
        string $displayName,
        ?string $categoryLabel = null
    ): bool {

        if (!$this->validId($tournamentSportId)) {
            throw new DomainException(
                'รหัสรายการกีฬาไม่ถูกต้อง',
                422
            );
        }

        $eventCode = strtoupper(trim($eventCode));
        $displayName = trim($displayName);

        $categoryLabel = $categoryLabel === null
            ? null
            : trim($categoryLabel);

        if ($categoryLabel === '') {
            $categoryLabel = null;
        }

        // ตรวจสอบข้อมูลใหม่
        if (
            preg_match(
                '/\A[A-Z0-9][A-Z0-9_-]{0,79}\z/',
                $eventCode
            ) !== 1
        ) {
            throw new DomainException(
                'รหัสรายการกีฬาไม่ถูกต้อง',
                422
            );
        }

        if (
            $displayName === ''
            || preg_match('//u', $displayName) !== 1
            || mb_strlen($displayName, 'UTF-8') > 160
        ) {
            throw new DomainException(
                'ชื่อรายการกีฬาไม่ถูกต้อง',
                422
            );
        }

        if (
            $categoryLabel !== null
            && (
                preg_match('//u', $categoryLabel) !== 1
                || mb_strlen($categoryLabel, 'UTF-8') > 100
            )
        ) {
            throw new DomainException(
                'ประเภทการแข่งขันไม่ถูกต้อง',
                422
            );
        }

        // ตรวจสอบข้อมูลเดิมที่ส่งมาจาก Form
        if (
            !is_string($expected['event_code'] ?? null)
            || !is_string($expected['display_name'] ?? null)
            || !array_key_exists('category_label', $expected)
            || (
                $expected['category_label'] !== null
                && !is_string($expected['category_label'])
            )
        ) {
            throw new DomainException(
                'ข้อมูลสำหรับตรวจสอบการแก้ไขไม่สมบูรณ์',
                422
            );
        }

        return $this->writeTransaction(
            $tournamentId,
            $actorUserId,

            function () use (
                $tournamentId,
                $actorUserId,
                $tournamentSportId,
                $expected,
                $eventCode,
                $displayName,
                $categoryLabel
            ): bool {

                // อ่านและล็อกรายการกีฬาก่อนแก้ไข
                $sport = $this->findSportForUpdate(
                    $tournamentId,
                    $tournamentSportId
                );

                if ($sport['competition_status'] !== 'PREPARING') {
                    throw new DomainException(
                        'ไม่สามารถแก้ไขกีฬาในสถานะการแข่งขันปัจจุบัน',
                        409
                    );
                }

                $before = [
                    'event_code' => $sport['event_code'],
                    'display_name' => $sport['display_name'],
                    'category_label' => $sport['category_label'],
                ];

                // ป้องกันการบันทึกทับข้อมูลที่ถูกแก้ไขไปแล้ว
                if (
                    $before['event_code'] !== $expected['event_code']
                    || $before['display_name'] !== $expected['display_name']
                    || $before['category_label'] !== $expected['category_label']
                ) {
                    throw new DomainException(
                        'ข้อมูลกีฬามีการเปลี่ยนแปลง กรุณาโหลดหน้าใหม่',
                        409
                    );
                }

                $after = [
                    'event_code' => $eventCode,
                    'display_name' => $displayName,
                    'category_label' => $categoryLabel,
                ];

                // ไม่บันทึกหากข้อมูลไม่มีการเปลี่ยนแปลง
                if ($before === $after) {
                    return false;
                }

                // ตรวจสอบ Event Code ซ้ำ โดยยกเว้นรายการปัจจุบัน
                $statement = $this->pdo->prepare(
                    "SELECT tournament_sport_id

                     FROM tournament_sports

                     WHERE tournament_id = :tournament_id
                       AND event_code = :event_code
                       AND tournament_sport_id <> :sport_id

                     LIMIT 1 FOR UPDATE"
                );

                $statement->execute([
                    'tournament_id' => $tournamentId,
                    'event_code' => $eventCode,
                    'sport_id' => $tournamentSportId,
                ]);

                if ($statement->fetchColumn() !== false) {
                    throw new DomainException(
                        'รหัสรายการกีฬานี้ถูกใช้งานแล้ว',
                        409
                    );
                }

                // อัปเดตเฉพาะรายละเอียดรายการกีฬา
                $statement = $this->pdo->prepare(
                    "UPDATE tournament_sports

                     SET event_code = :event_code,
                         display_name = :display_name,
                         category_label = :category_label

                     WHERE tournament_id = :tournament_id
                       AND tournament_sport_id = :sport_id"
                );

                $statement->execute([
                    'event_code' => $eventCode,
                    'display_name' => $displayName,
                    'category_label' => $categoryLabel,
                    'tournament_id' => $tournamentId,
                    'sport_id' => $tournamentSportId,
                ]);

                if ($statement->rowCount() !== 1) {
                    throw new RuntimeException(
                        'Unable to update tournament sport.'
                    );
                }

                $this->writeSportAudit(
                    $tournamentId,
                    $actorUserId,
                    $tournamentSportId,
                    'tournament.sport.updated',
                    $before,
                    $after
                );

                return true;
            }
        );
    }


    // ==========================================
    // 3.2 อ่านและล็อกรายการกีฬา
    // ==========================================

    private function findSportForUpdate(
        string $tournamentId,
        string $tournamentSportId
    ): array {

        if (!$this->validId($tournamentSportId)) {
            throw new DomainException(
                'ไม่พบรายการกีฬาที่ต้องการ',
                404
            );
        }

        $statement = $this->pdo->prepare(
            "SELECT

                CAST(tournament_sport_id AS CHAR)
                    AS tournament_sport_id,

                CAST(tournament_id AS CHAR)
                    AS tournament_id,

                CAST(sport_id AS CHAR)
                    AS sport_id,

                event_code,
                display_name,
                category_label,
                is_active,
                competition_status

             FROM tournament_sports

             WHERE tournament_id = :tournament_id
               AND tournament_sport_id = :sport_id

             LIMIT 1 FOR UPDATE"
        );

        $statement->execute([
            'tournament_id' => $tournamentId,
            'sport_id' => $tournamentSportId,
        ]);

        $sport = $statement->fetch(PDO::FETCH_ASSOC);

        if ($sport === false) {
            throw new DomainException(
                'ไม่พบรายการกีฬาที่ต้องการ',
                404
            );
        }

        return $sport;
    }



    // ==========================================
    // 3.3 เปิดและปิดการใช้งานกีฬา
    // ==========================================

    public function updateSportActiveStatus(
        string $tournamentId,
        string $actorUserId,
        string $tournamentSportId,
        bool $expectedActive,
        bool $targetActive
    ): bool {

        if (!$this->validId($tournamentSportId)) {
            throw new DomainException(
                'รหัสรายการกีฬาไม่ถูกต้อง',
                422
            );
        }

        return $this->writeTransaction(
            $tournamentId,
            $actorUserId,

            function () use (
                $tournamentId,
                $actorUserId,
                $tournamentSportId,
                $expectedActive,
                $targetActive
            ): bool {

                // อ่านและล็อกรายการกีฬา
                $sport = $this->findSportForUpdate(
                    $tournamentId,
                    $tournamentSportId
                );

                $currentActive =
                    (int) $sport['is_active'] === 1;

                // ป้องกันการแก้ไขสถานะจากข้อมูลเก่า
                if ($currentActive !== $expectedActive) {
                    throw new DomainException(
                        'สถานะกีฬามีการเปลี่ยนแปลง กรุณาโหลดหน้าใหม่',
                        409
                    );
                }

                // ไม่บันทึกหากสถานะไม่เปลี่ยนแปลง
                if ($currentActive === $targetActive) {
                    return false;
                }

                // ตรวจสอบแมตช์ก่อนปิดใช้งานกีฬา
                if (!$targetActive) {

                    $this->assertNoLiveMatches(
                        $tournamentId,
                        $tournamentSportId
                    );
                }

                // เปลี่ยนเฉพาะสถานะเปิดหรือปิด
                $statement = $this->pdo->prepare(
                    "UPDATE tournament_sports

                     SET is_active = :is_active

                     WHERE tournament_id = :tournament_id
                       AND tournament_sport_id = :sport_id"
                );

                $statement->execute([
                    'is_active' => (int) $targetActive,
                    'tournament_id' => $tournamentId,
                    'sport_id' => $tournamentSportId,
                ]);

                if ($statement->rowCount() !== 1) {
                    throw new RuntimeException(
                        'Unable to update sport active status.'
                    );
                }

                // บันทึกประวัติการเปลี่ยนสถานะ
                $this->writeSportAudit(
                    $tournamentId,
                    $actorUserId,
                    $tournamentSportId,
                    'tournament.sport.active.updated',
                    [
                        'is_active' => (int) $currentActive,
                    ],
                    [
                        'is_active' => (int) $targetActive,
                    ]
                );

                return true;
            }
        );
    }


    // ==========================================
    // 3.4 ตรวจสอบแมตช์ที่กำลังแข่งขัน
    // ==========================================

    private function assertNoLiveMatches(
        string $tournamentId,
        string $tournamentSportId
    ): void {

        $statement = $this->pdo->prepare(
            "SELECT match_id

             FROM matches

             WHERE tournament_id = :tournament_id
               AND tournament_sport_id = :sport_id
               AND status = 'LIVE'

             LIMIT 1 FOR UPDATE"
        );

        $statement->execute([
            'tournament_id' => $tournamentId,
            'sport_id' => $tournamentSportId,
        ]);

        if ($statement->fetchColumn() !== false) {
            throw new DomainException(
                'ไม่สามารถปิดกีฬาได้ เนื่องจากยังมีการแข่งขันที่กำลังดำเนินอยู่',
                409
            );
        }
    }



    // ==========================================
    // 3.5 นำรายการกีฬาออกจากทัวร์นาเมนท์
    // ==========================================

    public function removeSport(
        string $tournamentId,
        string $actorUserId,
        string $tournamentSportId,
        string $expectedEventCode
    ): bool {

        if (!$this->validId($tournamentSportId)) {
            throw new DomainException(
                'รหัสรายการกีฬาไม่ถูกต้อง',
                422
            );
        }

        return $this->writeTransaction(
            $tournamentId,
            $actorUserId,

            function () use (
                $tournamentId,
                $actorUserId,
                $tournamentSportId,
                $expectedEventCode
            ): bool {

                // อ่านและล็อกรายการกีฬาก่อนลบ
                $sport = $this->findSportForUpdate(
                    $tournamentId,
                    $tournamentSportId
                );

                if ($sport['event_code'] !== $expectedEventCode) {
                    throw new DomainException(
                        'ข้อมูลกีฬามีการเปลี่ยนแปลง กรุณาโหลดหน้าใหม่',
                        409
                    );
                }

                // ต้องปิดใช้งานก่อนลบถาวร
                if ((int) $sport['is_active'] !== 0) {
                    throw new DomainException(
                        'กรุณาปิดใช้งานกีฬาก่อนนำออกจากโครงการ',
                        409
                    );
                }

                if ($sport['competition_status'] !== 'PREPARING') {
                    throw new DomainException(
                        'ไม่สามารถลบกีฬาที่เริ่มดำเนินการแข่งขันแล้ว',
                        409
                    );
                }

                // ตรวจสอบความสัมพันธ์ก่อนลบ
                $this->assertNoSportDependencies(
                    $tournamentId,
                    $tournamentSportId
                );

                $before = [
                    'tournament_sport_id' => $tournamentSportId,
                    'sport_id' => (string) $sport['sport_id'],
                    'event_code' => $sport['event_code'],
                    'display_name' => $sport['display_name'],
                    'category_label' => $sport['category_label'],
                    'is_active' => (int) $sport['is_active'],
                    'competition_status' => $sport['competition_status'],
                ];

                $statement = $this->pdo->prepare(
                    "DELETE FROM tournament_sports

                     WHERE tournament_id = :tournament_id
                       AND tournament_sport_id = :sport_id"
                );

                $statement->execute([
                    'tournament_id' => $tournamentId,
                    'sport_id' => $tournamentSportId,
                ]);

                if ($statement->rowCount() !== 1) {
                    throw new RuntimeException(
                        'Unable to remove tournament sport.'
                    );
                }

                // เก็บประวัติแม้รายการกีฬาถูกลบแล้ว
                $this->writeSportAudit(
                    $tournamentId,
                    $actorUserId,
                    $tournamentSportId,
                    'tournament.sport.removed',
                    $before,
                    [
                        'removed' => true,
                    ]
                );

                return true;
            }
        );
    }


    // ==========================================
    // 3.6 ตรวจสอบข้อมูลที่อ้างอิงรายการกีฬา
    // ==========================================

    private function assertNoSportDependencies(
        string $tournamentId,
        string $tournamentSportId
    ): void {

        // อ่าน Foreign Key จริงจากฐานข้อมูล
        $statement = $this->pdo->query(
            "SELECT
                CONSTRAINT_SCHEMA,
                TABLE_SCHEMA,
                TABLE_NAME,
                CONSTRAINT_NAME,
                COLUMN_NAME,
                REFERENCED_COLUMN_NAME

             FROM information_schema.KEY_COLUMN_USAGE

             WHERE REFERENCED_TABLE_SCHEMA = DATABASE()
               AND REFERENCED_TABLE_NAME = 'tournament_sports'

             ORDER BY
                CONSTRAINT_SCHEMA,
                TABLE_NAME,
                CONSTRAINT_NAME,
                ORDINAL_POSITION"
        );

        $references = $statement->fetchAll(PDO::FETCH_ASSOC);

        // ไม่อนุญาตให้ลบหากตรวจสอบความสัมพันธ์ไม่ได้
        if ($references === []) {
            throw new RuntimeException(
                'Tournament sport foreign keys are missing.'
            );
        }

        $constraints = [];

        foreach ($references as $reference) {

            $key = json_encode([
                $reference['CONSTRAINT_SCHEMA'],
                $reference['TABLE_SCHEMA'],
                $reference['TABLE_NAME'],
                $reference['CONSTRAINT_NAME'],
            ], JSON_THROW_ON_ERROR);

            $constraints[$key][] = $reference;
        }

        // Escape ชื่อตารางและคอลัมน์จาก Metadata
        $quoteIdentifier = static function (
            string $identifier
        ): string {
            return '`'
                . str_replace('`', '``', $identifier)
                . '`';
        };

        foreach ($constraints as $columns) {

            $first = $columns[0];

            $table =
                $quoteIdentifier($first['TABLE_SCHEMA'])
                . '.'
                . $quoteIdentifier($first['TABLE_NAME']);

            $conditions = [];

            foreach ($columns as $column) {

                $conditions[] =
                    'child.'
                    . $quoteIdentifier($column['COLUMN_NAME'])
                    . ' = parent.'
                    . $quoteIdentifier(
                        $column['REFERENCED_COLUMN_NAME']
                    );
            }

            $join = implode(' AND ', $conditions);

            // ตรวจสอบข้อมูลโดยรองรับ Composite Foreign Key
            $statement = $this->pdo->prepare(
                "SELECT 1

                 FROM $table AS child

                 JOIN tournament_sports AS parent
                    ON $join

                 WHERE parent.tournament_id = :tournament_id
                   AND parent.tournament_sport_id = :sport_id

                 LIMIT 1 FOR UPDATE"
            );

            $statement->execute([
                'tournament_id' => $tournamentId,
                'sport_id' => $tournamentSportId,
            ]);

            if ($statement->fetchColumn() !== false) {
                throw new DomainException(
                    'ไม่สามารถลบกีฬาได้ เนื่องจากยังมีข้อมูลที่เกี่ยวข้อง',
                    409
                );
            }
        }
    }


    // ==========================================
    // 4. Transaction และ Authorization
    // ==========================================




    private function writeTransaction(
        string $tournamentId,
        string $actorUserId,
        callable $operation
    ): mixed {

        if (
            !$this->validId($tournamentId)
            || !$this->validId($actorUserId)
        ) {
            throw new DomainException(
                'ข้อมูลอ้างอิงไม่ถูกต้อง',
                404
            );
        }

        if ($this->pdo->inTransaction()) {
            throw new RuntimeException(
                'Unexpected active transaction.'
            );
        }

        $this->pdo->beginTransaction();

        try {

            // ล็อกโครงการก่อนแก้ไขข้อมูลกีฬา
            $statement = $this->pdo->prepare(
                "SELECT status

                 FROM tournaments

                 WHERE tournament_id = :tournament_id

                 FOR UPDATE"
            );

            $statement->execute([
                'tournament_id' => $tournamentId,
            ]);

            $status = $statement->fetchColumn();

            if ($status === false) {
                throw new DomainException(
                    'ไม่พบโครงการที่ต้องการ',
                    404
                );
            }

            // ตรวจสอบสิทธิ์ Operation Admin
            $statement = $this->pdo->prepare(
                "SELECT s.staff_id

                 FROM tournament_staff AS s

                 JOIN users AS u
                    ON u.user_id = s.user_id
                   AND u.scope = s.scope

                 JOIN role_permissions AS rp
                    ON rp.role_code = s.role_code
                   AND rp.scope = s.scope

                 WHERE s.tournament_id = :tournament_id
                   AND s.user_id = :actor_user_id
                   AND s.scope = 'TOURNAMENT'
                   AND s.role_code = 'OPERATION_ADMIN'
                   AND s.status = 'ACTIVE'
                   AND u.status = 'ACTIVE'
                   AND rp.permission_code =
                       'tournament.sports.manage'

                 LIMIT 1 FOR UPDATE"
            );

            $statement->execute([
                'tournament_id' => $tournamentId,
                'actor_user_id' => $actorUserId,
            ]);

            if ($statement->fetchColumn() === false) {
                throw new DomainException(
                    'คุณไม่มีสิทธิ์จัดการกีฬาของโครงการนี้',
                    403
                );
            }

            if ($status !== 'DRAFT') {
                throw new DomainException(
                    'ไม่สามารถแก้ไขกีฬาในสถานะโครงการปัจจุบัน',
                    409
                );
            }

            $result = $operation();

            $this->pdo->commit();

            return $result;
        } catch (Throwable $exception) {

            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $exception;
        }
    }


    // ==========================================
    // 5. บันทึก Audit Log
    // ==========================================

    private function writeSportAudit(
        string $tournamentId,
        string $actorUserId,
        string $tournamentSportId,
        string $actionCode,
        ?array $before,
        array $after
    ): void {

        $options = JSON_THROW_ON_ERROR
            | JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES;

        $statement = $this->pdo->prepare(
            "INSERT INTO audit_logs (

                actor_user_id,
                tournament_id,
                action_code,
                entity_table,
                entity_key,
                before_json,
                after_json

             ) VALUES (

                :actor_user_id,
                :tournament_id,
                :action_code,
                'tournament_sports',
                :entity_key,
                :before_json,
                :after_json

             )"
        );

        $statement->execute([
            'actor_user_id' => $actorUserId,
            'tournament_id' => $tournamentId,
            'action_code' => $actionCode,
            'entity_key' => $tournamentSportId,

            'before_json' => $before === null
                ? null
                : json_encode($before, $options),

            'after_json' => json_encode(
                $after,
                $options
            ),
        ]);
    }


    // ==========================================
    // 6. ตรวจสอบรหัส BIGINT UNSIGNED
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
