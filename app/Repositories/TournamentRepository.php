<?php

// หน้าที่: อ่านข้อมูลโครงการกีฬาจากฐานข้อมูล
// การทำงาน: คืนเฉพาะโครงการที่ผู้ใช้มีสิทธิ์เข้าถึง

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class TournamentRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * รายการโครงการที่ผู้ใช้เป็นทีมงาน ACTIVE
     */
    public function findAllForUser(string $userId): array
    {
        if (!$this->validId($userId)) {
            return [];
        }

        $statement = $this->pdo->prepare(
            "SELECT
                t.tournament_id,
                t.slug,
                t.name,
                t.status,
                t.starts_on,
                t.ends_on,
                staff.staff_id,
                staff.role_code,
                r.name_th AS role_name
             FROM tournaments AS t
             JOIN tournament_staff AS staff
                ON staff.tournament_id = t.tournament_id
             JOIN users AS u
                ON u.user_id = staff.user_id
               AND u.scope = staff.scope
             JOIN roles AS r
                ON r.role_code = staff.role_code
               AND r.scope = staff.scope
             WHERE u.user_id = :user_id
               AND u.status = 'ACTIVE'
               AND u.scope = 'TOURNAMENT'
               AND staff.status = 'ACTIVE'
             ORDER BY
                t.created_at DESC,
                t.tournament_id DESC"
        );

        $statement->execute([
            'user_id' => $userId,
        ]);

        return $statement->fetchAll();
    }

    /**
     * อ่านโครงการหนึ่งรายการ เฉพาะที่ผู้ใช้เป็นสมาชิก
     */
    public function findOneForUser(
        string $tournamentId,
        string $userId
    ): ?array {
        if (
            !$this->validId($tournamentId)
            || !$this->validId($userId)
        ) {
            return null;
        }

        $statement = $this->pdo->prepare(
            "SELECT
                t.tournament_id,
                t.slug,
                t.name,
                t.description,
                t.status,
                CAST(t.general_revision AS CHAR) AS general_revision,
                t.starts_on,
                t.ends_on,
                t.timezone_name,
                staff.staff_id,
                staff.role_code,
                r.name_th AS role_name
             FROM tournaments AS t
             JOIN tournament_staff AS staff
                ON staff.tournament_id = t.tournament_id
             JOIN users AS u
                ON u.user_id = staff.user_id
               AND u.scope = staff.scope
             JOIN roles AS r
                ON r.role_code = staff.role_code
               AND r.scope = staff.scope
             WHERE t.tournament_id = :tournament_id
               AND u.user_id = :user_id
               AND u.status = 'ACTIVE'
               AND u.scope = 'TOURNAMENT'
               AND staff.status = 'ACTIVE'
             LIMIT 1"
        );

        $statement->execute([
            'tournament_id' => $tournamentId,
            'user_id' => $userId,
        ]);

        $tournament = $statement->fetch();

        return $tournament === false
            ? null
            : $tournament;
    }

    /**
     * รับเฉพาะรหัสตัวเลขจำนวนเต็มบวก
     */
    private function validId(string $id): bool
    {
        return ctype_digit($id)
            && ltrim($id, '0') !== '';
    }
}
