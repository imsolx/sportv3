<?php
declare(strict_types=1);

use App\Core\Database;
use App\Services\StaffInvitationService;

header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

$config = require dirname(__DIR__) . '/config/staff-invitation-demo.php';
if (!$config['enabled'] || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true)) {
    http_response_code(404); exit('Not found');
}
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method,['GET','POST'],true)) { header('Allow: GET, POST'); http_response_code(405); exit; }
$auth = require dirname(__DIR__) . '/app/bootstrap-auth.php';
$actor = $auth->currentUser();
if ($actor === null) { header('Location: login.php',true,303); exit; }
if (($actor['scope']??null)!=='TOURNAMENT') { http_response_code(403); exit('ไม่มีสิทธิ์'); }
$uid = (string)$actor['user_id'];
$tid = $_GET['tournament_id'] ?? null;
if (!StaffInvitationService::validId($tid)) { http_response_code(404); exit('ไม่พบโครงการ'); }
$url='staff-invitations.php?tournament_id='.rawurlencode($tid);
$back='tournament-staff.php?tournament_id='.rawurlencode($tid);
$service=new StaffInvitationService(Database::connection());
$error=''; $notice=''; $link=''; $context=null;
$flashKey='staff_invitation_demo_flash';
try {
    $context=$service->listing($tid,$uid);
    if ($method==='POST') {
        if (post_body_too_large()) throw new DomainException('ข้อมูลเกินกำหนด',413);
        if (!csrf_valid(post_string('csrf_token'))) throw new DomainException('กรุณาโหลดหน้าใหม่',403);
        $action=post_string('action');
        if ($action==='issue') {
            $token=$service->issue($tid,$uid,$_POST);
            $_SESSION[$flashKey]=['tid'=>$tid,'uid'=>$uid,'link'=>rtrim($config['base_url'],'/').'/accept-invitation.php?token='.rawurlencode($token),'notice'=>'สร้างคำเชิญแล้ว ยังไม่ได้ส่งอีเมล'];
        } elseif ($action==='revoke') {
            $service->revoke($tid,$uid,$_POST['invitation_id']??null);
            $_SESSION[$flashKey]=['tid'=>$tid,'uid'=>$uid,'notice'=>'ยกเลิกคำเชิญแล้ว'];
        } else { throw new DomainException('คำสั่งไม่ถูกต้อง',422); }
        session_write_close(); header('Location: '.$url,true,303); exit;
    }
    $flash=$_SESSION[$flashKey]??null;
    unset($_SESSION[$flashKey]);
    if (is_array($flash) && ($flash['tid']??null)===$tid && ($flash['uid']??null)===$uid) {
        $link=$flash['link']??''; $notice=$flash['notice']??'';
    }
} catch (DomainException $e) {
    $code=$e->getCode(); http_response_code(in_array($code,[403,404,409,413,422],true)?$code:400);
    $error=$e->getMessage();
    if (in_array($code,[403,404,413],true)) $context=null;
    else {
        try { $context=$service->listing($tid,$uid); } catch (Throwable) { $context=null; }
    }
} catch (Throwable $e) {
    error_log('[Staff invitation] '.get_class($e).' code '.$e->getCode());
    http_response_code(500); $context=null; $error='ดำเนินการไม่สำเร็จ กรุณาตรวจ Apache error.log';
}
$input='block min-h-control w-full rounded-control border border-border bg-surface px-3 py-2 text-menu text-foreground';
$primary='inline-flex min-h-control items-center justify-center rounded-control bg-primary px-4 py-2 text-menu font-medium text-white hover:bg-primary-hover';
$secondary='inline-flex min-h-control items-center justify-center rounded-control border border-border bg-surface px-4 py-2 text-menu text-foreground hover:bg-nav-hover';
$labels=['PENDING'=>'รอตอบรับ','ACCEPTED'=>'ตอบรับแล้ว','REVOKED'=>'ยกเลิกแล้ว','EXPIRED'=>'หมดอายุ'];
$data=['title'=>'เชิญทีมงาน'];
ob_start();
?>
<div class="space-y-5">
    <a href="<?= e($back) ?>" class="text-menu text-primary">&larr; กลับไปจัดการทีมงาน</a>
    <div><h1 class="text-page-title font-semibold">เชิญทีมงาน</h1>
    <p class="mt-1 text-menu text-muted"><?= e((string)($context['tournament']['name']??'')) ?></p>
    <p class="mt-2 text-caption text-muted">โหมด Demo บน Local: คัดลอกลิงก์แทนการส่งอีเมล</p></div>
    <?php if ($error!==''): ?><p role="alert" class="rounded-control bg-danger-soft p-3 text-menu text-danger"><?= e($error) ?></p><?php endif; ?>
    <?php if ($context!==null): ?>
        <?php if ($notice!==''): ?><p role="status" class="rounded-control bg-success-soft p-3 text-menu text-success"><?= e($notice) ?></p><?php endif; ?>
        <?php if ($link!==''): ?>
        <section class="space-y-3 rounded-card border border-border p-4">
            <h2 class="font-semibold">ลิงก์คำเชิญ (ใช้ได้ 24 ชั่วโมง)</h2>
            <label class="grid gap-2 text-menu">คัดลอกลิงก์
                <input id="invite-link" class="<?= e($input) ?>" value="<?= e($link) ?>" readonly>
            </label>
            <div class="flex flex-wrap gap-2">
                <button type="button" id="copy-invite" class="<?= e($primary) ?>">คัดลอกลิงก์</button>
                <a href="<?= e($link) ?>" target="_blank" rel="noopener noreferrer" class="<?= e($secondary) ?>">เปิดลิงก์</a>
            </div>
            <p id="copy-message" role="status" class="text-caption text-muted">สำหรับผู้ใช้ใหม่ ให้เปิดในหน้าต่าง Incognito ที่ยังไม่ได้เข้าสู่ระบบ</p>
            <p class="text-caption text-warning">ลิงก์แสดงครั้งเดียวหลังสร้าง หากหายให้สร้างใหม่ ลิงก์เก่าจะถูกยกเลิก</p>
        </section>
        <?php endif; ?>
        <form method="post" action="<?= e($url) ?>" class="space-y-4">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="issue">
            <label class="grid gap-2 text-menu font-medium">ชื่อ–นามสกุล
                <input name="display_name" maxlength="160" required class="<?= e($input) ?>" placeholder="ชื่อผู้ได้รับเชิญ">
            </label>
            <label class="grid gap-2 text-menu font-medium">อีเมล
                <input type="email" name="email" maxlength="254" required class="<?= e($input) ?>" placeholder="example@email.com">
            </label>
            <label class="grid gap-2 text-menu font-medium">บทบาทภายในโครงการ
                <select name="role_code" required class="<?= e($input) ?>"><option value="">เลือกบทบาท</option>
                <?php foreach (StaffInvitationService::ROLES as $code=>$label): ?>
                    <option value="<?= e($code) ?>"><?= e($label) ?></option>
                <?php endforeach; ?>
                </select>
            </label>
            <p class="text-caption text-muted">หากมีคำเชิญค้างอยู่สำหรับอีเมลนี้ในโครงการ ระบบจะยกเลิกลิงก์เดิมและสร้างลิงก์ใหม่ โดยไม่เปลี่ยนรหัสผ่านบัญชีเดิม</p>
            <button class="<?= e($primary) ?> w-full" type="submit">สร้างลิงก์คำเชิญ</button>
        </form>
        <section class="space-y-3 border-t border-border pt-4">
            <h2 class="text-section-title font-semibold">ประวัติคำเชิญล่าสุด</h2>
            <?php if ($context['invitations']===[]): ?><p class="text-menu text-muted">ยังไม่มีคำเชิญ</p><?php endif; ?>
            <?php foreach ($context['invitations'] as $row): ?>
                <div class="space-y-2 rounded-card border border-border p-3">
                    <p class="wrap-break-word font-medium"><?= e((string)($row['display_name']??$row['email'])) ?></p>
                    <p class="wrap-break-word text-caption text-muted"><?= e($row['email']) ?></p>
                    <p class="text-menu"><?= e(StaffInvitationService::ROLES[$row['role_code']]??$row['role_code']) ?> · <?= e($labels[$row['display_status']]??$row['display_status']) ?></p>
                    <p class="text-caption text-muted">หมดอายุ (UTC): <?= e($row['expires_at']) ?></p>
                    <?php if ($row['display_status']==='PENDING'): ?>
                        <form method="post" action="<?= e($url) ?>" data-revoke-form>
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="revoke">
                            <input type="hidden" name="invitation_id" value="<?= e((string)$row['invitation_id']) ?>">
                            <button type="submit" class="text-menu text-danger">ยกเลิกคำเชิญ</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
</div>
<script>
(() => {
    const field = document.getElementById('invite-link');
    document.getElementById('copy-invite')?.addEventListener('click', async () => {
        const msg = document.getElementById('copy-message');
        try { await navigator.clipboard.writeText(field.value); msg.textContent = 'คัดลอกลิงก์แล้ว'; }
        catch { field.focus(); field.select(); msg.textContent = 'กด Ctrl+C เพื่อคัดลอกลิงก์'; }
    });
    document.querySelectorAll('[data-revoke-form]').forEach(form => form.addEventListener('submit', event => {
        if (!window.confirm('ยืนยันยกเลิกคำเชิญนี้?')) event.preventDefault();
    }));
})();
</script>
<?php
$content=(string)ob_get_clean();
require BASE_PATH.'/app/Views/layouts/guest.php';
