<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use DomainException;
use Throwable;

/** Local invitation workflow using the existing invitations table. */
final class StaffInvitationService
{
    public const ROLES = [
        'SPORT_MANAGER' => 'ผู้จัดการกีฬา',
        'MATCH_OFFICIAL' => 'เจ้าหน้าที่บันทึกผลการแข่งขัน',
        'PUBLIC_RELATION' => 'เจ้าหน้าที่ประชาสัมพันธ์',
    ];

    public function __construct(private PDO $pdo) {}

    public static function validId(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/\A[1-9][0-9]{0,19}\z/', $value) === 1
            && (strlen($value) < 20 || strcmp($value, '18446744073709551615') <= 0);
    }

    public static function validToken(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[a-f0-9]{64}\z/', $value) === 1;
    }

    private function query(string $sql, array $params = []): \PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    private function transaction(callable $action): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $action();
            $this->pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    private function name(mixed $value): string
    {
        if (!is_string($value) || strlen($value) > 640 || preg_match('//u', $value) !== 1
            || trim($value) === '' || mb_strlen(trim($value), 'UTF-8') > 160) {
            throw new DomainException('กรุณากรอกชื่อไม่เกิน 160 ตัวอักษร', 422);
        }
        return trim($value);
    }

    private function email(mixed $value): string
    {
        if (!is_string($value) || strlen(trim($value)) > 254
            || !filter_var(trim($value), FILTER_VALIDATE_EMAIL)) {
            throw new DomainException('อีเมลไม่ถูกต้อง', 422);
        }
        return trim($value);
    }

    private function role(mixed $value): string
    {
        if (!is_string($value) || !isset(self::ROLES[$value])) {
            throw new DomainException('บทบาทไม่ถูกต้อง', 422);
        }
        return $value;
    }

    /** Lock tournament first for all writes, then verify live permission. */
    private function guard(string $tid, string $uid, bool $lock): array
    {
        if (!self::validId($tid) || !self::validId($uid)) {
            throw new DomainException('ไม่พบโครงการ', 404);
        }
        $suffix = $lock ? ' FOR UPDATE' : '';
        $t = $this->query(
            'SELECT tournament_id, name, status FROM tournaments WHERE tournament_id = ? AND deleted_at IS NULL' . $suffix,
            [$tid]
        )->fetch();
        if (!$t) throw new DomainException('ไม่พบโครงการ', 404);
        $allowed = $this->query(
            "SELECT s.staff_id FROM tournament_staff s
             JOIN users u ON u.user_id=s.user_id AND u.scope=s.scope
             JOIN role_permissions rp ON rp.role_code=s.role_code AND rp.scope=s.scope
             WHERE s.tournament_id=? AND s.user_id=? AND s.scope='TOURNAMENT'
               AND s.status='ACTIVE' AND u.status='ACTIVE'
               AND rp.permission_code='tournament.staff.manage' LIMIT 1" . $suffix,
            [$tid, $uid]
        )->fetchColumn();
        if ($allowed === false) throw new DomainException('ไม่มีสิทธิ์จัดการทีมงาน', 403);
        if ($t['status'] !== 'DRAFT') throw new DomainException('จัดการคำเชิญได้เฉพาะโครงการฉบับร่าง', 409);
        return $t;
    }

    private function audit(string $tid, string $uid, string $action, string $table, string $id, array $after): void
    {
        $this->query('INSERT INTO audit_logs (tournament_id, actor_user_id, action_code, entity_table, entity_key, after_json) VALUES (?, ?, ?, ?, ?, ?)',
            [$tid, $uid, $action, $table, $id, json_encode($after, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
    }

    public function listing(string $tid, string $uid): array
    {
        $t = $this->guard($tid, $uid, false);
        $rows = $this->query(
            "SELECT i.invitation_id, i.email, u.display_name, i.role_code,
                    CASE WHEN i.status='PENDING' AND i.expires_at<=UTC_TIMESTAMP(6) THEN 'EXPIRED' ELSE i.status END AS display_status,
                    i.expires_at
             FROM invitations i LEFT JOIN users u ON u.email=i.email AND u.scope=i.scope
             WHERE i.tournament_id=? AND i.scope='TOURNAMENT'
             ORDER BY i.invitation_id DESC LIMIT 30", [$tid]
        )->fetchAll();
        return ['tournament'=>$t, 'invitations'=>$rows];
    }

    /** Create/reissue invitation; never change an existing active account. */
    public function issue(string $tid, string $uid, array $input): string
    {
        $name = $this->name($input['display_name'] ?? null);
        $email = $this->email($input['email'] ?? null);
        $role = $this->role($input['role_code'] ?? null);
        $token = bin2hex(random_bytes(32));
        return $this->transaction(function () use ($tid, $uid, $name, $email, $role, $token): string {
            $this->guard($tid, $uid, true);
            $user = $this->query('SELECT user_id, scope, status, password_hash FROM users WHERE email=? FOR UPDATE', [$email])->fetch();
            if (!$user) {
                $this->query("INSERT INTO users (scope,email,display_name,status,password_hash) VALUES ('TOURNAMENT',?,?,'INVITED',NULL)", [$email,$name]);
                $userId = (string)$this->pdo->lastInsertId();
                $this->audit($tid,$uid,'tournament.invitation.account_created','users',$userId,['status'=>'INVITED']);
            } else {
                if ($user['scope'] !== 'TOURNAMENT' || !in_array($user['status'], ['ACTIVE','INVITED'], true)
                    || ($user['status']==='INVITED' && $user['password_hash']!==null)) {
                    throw new DomainException('บัญชีนี้ไม่สามารถรับคำเชิญได้',409);
                }
                $userId = (string)$user['user_id'];
            }
            if ($this->query('SELECT staff_id FROM tournament_staff WHERE tournament_id=? AND user_id=? LIMIT 1 FOR UPDATE',[$tid,$userId])->fetchColumn() !== false) {
                throw new DomainException('บัญชีนี้มีประวัติเป็นสมาชิกโครงการแล้ว ให้จัดการสมาชิกเดิม',409);
            }
            $old = $this->query("SELECT invitation_id FROM invitations WHERE tournament_id=? AND scope='TOURNAMENT' AND email=? AND status='PENDING' FOR UPDATE",[$tid,$email])->fetchAll(PDO::FETCH_COLUMN);
            foreach ($old as $id) {
                $this->query("UPDATE invitations SET status='REVOKED' WHERE invitation_id=? AND status='PENDING'",[$id]);
                $this->audit($tid,$uid,'tournament.invitation.revoked','invitations',(string)$id,['reason'=>'reissued']);
            }
            $this->query("INSERT INTO invitations (email,scope,tournament_id,role_code,token_hash,invited_by,status,expires_at)
                          VALUES (?,'TOURNAMENT',?,?,UNHEX(?),?,'PENDING',UTC_TIMESTAMP(6)+INTERVAL 24 HOUR)",
                         [$email,$tid,$role,hash('sha256',$token),$uid]);
            $id=(string)$this->pdo->lastInsertId();
            $this->audit($tid,$uid,'tournament.invitation.created','invitations',$id,['email'=>$email,'role_code'=>$role]);
            return $token;
        });
    }

    public function revoke(string $tid, string $uid, mixed $id): void
    {
        if (!self::validId($id)) throw new DomainException('คำเชิญไม่ถูกต้อง',422);
        $this->transaction(function () use ($tid,$uid,$id): void {
            $this->guard($tid,$uid,true);
            $n=$this->query("UPDATE invitations SET status='REVOKED' WHERE invitation_id=? AND tournament_id=? AND scope='TOURNAMENT' AND status='PENDING'",[$id,$tid])->rowCount();
            if ($n!==1) throw new DomainException('คำเชิญนี้ไม่สามารถยกเลิกได้',409);
            $this->audit($tid,$uid,'tournament.invitation.revoked','invitations',$id,['status'=>'REVOKED']);
        });
    }

    /** Raw token never stored in database. */
    private function invitation(string $token, bool $lock = false): array
    {
        if (!self::validToken($token)) throw new DomainException('ลิงก์คำเชิญไม่ถูกต้อง',404);
        $row=$this->query("SELECT invitation_id,email,tournament_id,role_code,invited_by
                          FROM invitations WHERE token_hash=UNHEX(?) AND scope='TOURNAMENT'
                            AND status='PENDING' AND expires_at>UTC_TIMESTAMP(6)" . ($lock?' FOR UPDATE':''),[hash('sha256',$token)])->fetch();
        if (!$row) throw new DomainException('คำเชิญหมดอายุ ถูกยกเลิก หรือถูกใช้แล้ว',409);
        $this->role($row['role_code']);
        return $row;
    }

    public function preview(string $token): array
    {
        $i=$this->invitation($token);
        $t=$this->guard((string)$i['tournament_id'],(string)$i['invited_by'],false);
        $u=$this->query('SELECT user_id,display_name,email,scope,status,password_hash IS NULL AS no_password FROM users WHERE email=?',[$i['email']])->fetch();
        if (!$u || $u['scope']!=='TOURNAMENT' || !in_array($u['status'],['INVITED','ACTIVE'],true)
            || ($u['status']==='INVITED' && !(int)$u['no_password'])) {
            throw new DomainException('บัญชีนี้ไม่สามารถรับคำเชิญได้',409);
        }
        return ['invitation'=>$i,'tournament'=>$t,'user'=>$u];
    }

    /** Accept as a new invited account, or as the matching authenticated existing account. */
    public function accept(string $token, ?array $current, array $input): void
    {
        $initial=$this->invitation($token);
        $tid=(string)$initial['tournament_id'];
        $this->transaction(function () use ($token,$current,$input,$initial,$tid): void {
            $this->guard($tid,(string)$initial['invited_by'],true);
            $u=$this->query('SELECT user_id,scope,status,password_hash FROM users WHERE email=? FOR UPDATE',[$initial['email']])->fetch();
            $i=$this->invitation($token,true);
            if ((string)$i['invitation_id']!==(string)$initial['invitation_id'] || !$u || $u['scope']!=='TOURNAMENT') {
                throw new DomainException('ข้อมูลคำเชิญเปลี่ยนแปลง',409);
            }
            $uid=(string)$u['user_id'];
            if ($this->query('SELECT staff_id FROM tournament_staff WHERE tournament_id=? AND user_id=? LIMIT 1 FOR UPDATE',[$tid,$uid])->fetchColumn()!==false) {
                throw new DomainException('บัญชีนี้มีประวัติเป็นสมาชิกโครงการแล้ว',409);
            }
            if ($u['status']==='INVITED' && $u['password_hash']===null) {
                if ($current!==null) throw new DomainException('กรุณาเปิดลิงก์ในหน้าต่างไม่ระบุตัวตนหรือออกจากระบบก่อน',403);
                $name=$this->name($input['display_name']??null);
                $password=$input['password']??null;
                $confirm=$input['password_confirm']??null;
                if (!is_string($password) || !is_string($confirm) || preg_match('//u',$password)!==1
                    || mb_strlen($password,'UTF-8')<15 || strlen($password)>72 || str_contains($password,"\0") || $password!==$confirm) {
                    throw new DomainException('รหัสผ่านต้องตรงกัน อย่างน้อย 15 ตัวอักษร และไม่เกิน 72 ไบต์',422);
                }
                $this->query("UPDATE users SET display_name=?,password_hash=?,status='ACTIVE' WHERE user_id=? AND status='INVITED'",[$name,password_hash($password,PASSWORD_DEFAULT),$uid]);
            } elseif ($u['status']==='ACTIVE') {
                if ($current===null || ($current['scope']??null)!=='TOURNAMENT' || (string)($current['user_id']??'')!==$uid) {
                    throw new DomainException('กรุณาเข้าสู่ระบบด้วยบัญชีที่ได้รับเชิญก่อน',403);
                }
            } else {
                throw new DomainException('บัญชีนี้ไม่สามารถรับคำเชิญได้',409);
            }
            $this->query("INSERT INTO tournament_staff (tournament_id,user_id,role_code,scope,status) VALUES (?,?,?,'TOURNAMENT','ACTIVE')",[$tid,$uid,$i['role_code']]);
            $staffId=(string)$this->pdo->lastInsertId();
            $n=$this->query("UPDATE invitations SET status='ACCEPTED',accepted_by=?,accepted_at=UTC_TIMESTAMP(6)
                             WHERE invitation_id=? AND status='PENDING' AND expires_at>UTC_TIMESTAMP(6)",[$uid,$i['invitation_id']])->rowCount();
            if ($n!==1) throw new DomainException('คำเชิญหมดอายุแล้ว',409);
            $this->audit($tid,$uid,'tournament.invitation.accepted','invitations',(string)$i['invitation_id'],['status'=>'ACCEPTED','staff_id'=>$staffId]);
            $this->audit($tid,$uid,'tournament.staff.added','tournament_staff',$staffId,['role_code'=>$i['role_code'],'status'=>'ACTIVE','source'=>'invitation']);
        });
    }
}
