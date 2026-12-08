<?php
declare(strict_types=1);

use App\Core\Database;
use App\Services\StaffInvitationService;

header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-Robots-Tag: noindex, nofollow');
$config=require dirname(__DIR__).'/config/staff-invitation-demo.php';
if (!$config['enabled'] || !in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)) { http_response_code(404); exit('Not found'); }
$method=$_SERVER['REQUEST_METHOD']??'';
if (!in_array($method,['GET','POST'],true)) { header('Allow: GET, POST'); http_response_code(405); exit; }
$auth=require dirname(__DIR__).'/app/bootstrap-auth.php';
$service=new StaffInvitationService(Database::connection());
$key='staff_invitation_accept_token';
$doneKey='staff_invitation_accept_done';
// Store token only in this browser session and redirect to a clean URL.
if ($method==='GET' && array_key_exists('token',$_GET)) {
    unset($_SESSION[$key],$_SESSION[$doneKey]);
    if (StaffInvitationService::validToken($_GET['token'])) $_SESSION[$key]=$_GET['token'];
    session_write_close(); header('Location: accept-invitation.php',true,303); exit;
}
$token=$_SESSION[$key]??null;
$current=$auth->currentUser();
$error=''; $context=null; $done=false;
if ($method==='GET' && ($_SESSION[$doneKey]??false)===true) {
    unset($_SESSION[$doneKey]); $done=true;
} else {
    try {
        if (!StaffInvitationService::validToken($token)) throw new DomainException('ไม่พบลิงก์คำเชิญ กรุณาขอลิงก์ใหม่',404);
        $context=$service->preview($token);
        if ($method==='POST') {
            if (post_body_too_large()) throw new DomainException('ข้อมูลเกินกำหนด',413);
            if (!csrf_valid(post_string('csrf_token'))) throw new DomainException('คำขอไม่ถูกต้อง กรุณาโหลดหน้าใหม่',403);
            // Bind form to the specific invitation even if another tab changes session token.
            if (!hash_equals((string)$context['invitation']['invitation_id'],post_string('invitation_id'))) {
                throw new DomainException('คำเชิญเปลี่ยนไป กรุณาโหลดหน้าใหม่',409);
            }
            $service->accept($token,$current,$_POST);
            unset($_SESSION[$key]); $_SESSION[$doneKey]=true;
            session_write_close(); header('Location: accept-invitation.php',true,303); exit;
        }
    } catch (DomainException $e) {
        $code=$e->getCode(); http_response_code(in_array($code,[403,404,409,413,422],true)?$code:400);
        $error=$e->getMessage();
        if ($code!==422) $context=null;
    } catch (Throwable $e) {
        error_log('[Accept staff invitation] '.get_class($e).' code '.$e->getCode());
        http_response_code(500); $error='ไม่สามารถตอบรับคำเชิญได้ กรุณาลองใหม่'; $context=null;
    }
}
$input='block min-h-control w-full rounded-control border border-border bg-surface px-3 py-2 text-menu text-foreground';
$primary='inline-flex min-h-control w-full items-center justify-center rounded-control bg-primary px-4 py-2 text-menu font-medium text-white hover:bg-primary-hover';
$data=['title'=>'ตอบรับคำเชิญ'];
ob_start();
?>
<div class="space-y-5">
    <header class="space-y-2 text-center"><p class="text-menu font-semibold text-primary">TECHED SPORT</p>
        <h1 class="text-page-title font-semibold">ตอบรับคำเชิญ</h1></header>
    <?php if ($error!==''): ?><p role="alert" class="rounded-control bg-danger-soft p-3 text-menu text-danger"><?= e($error) ?></p><?php endif; ?>
    <?php if ($done): ?>
        <div class="space-y-3 text-center"><h2 class="text-section-title font-semibold text-success">เข้าร่วมทีมงานสำเร็จ</h2>
        <p class="text-menu text-muted">สามารถเข้าสู่ระบบด้วยบัญชีของคุณได้แล้ว</p>
        <a href="<?= $current===null?'login.php':'tournaments.php' ?>" class="<?= e($primary) ?>">เข้าสู่ระบบ / ไปยังโครงการ</a></div>
    <?php elseif ($context!==null): ?>
        <?php $u=$context['user']; $i=$context['invitation']; $isNew=$u['status']==='INVITED';
        $matching=$current!==null && ($current['scope']??null)==='TOURNAMENT' && (string)$current['user_id']===(string)$u['user_id']; ?>
        <div class="space-y-2 rounded-card border border-border p-4">
            <p class="text-caption text-muted">โครงการ</p><p class="font-semibold wrap-break-word"><?= e($context['tournament']['name']) ?></p>
            <p class="text-caption text-muted">บทบาทที่ได้รับ</p><p class="text-menu font-medium"><?= e(StaffInvitationService::ROLES[$i['role_code']]) ?></p>
            <p class="text-caption text-muted">อีเมลที่ได้รับเชิญ</p><p class="wrap-break-word text-menu"><?= e($i['email']) ?></p>
        </div>
        <?php if (($isNew && $current!==null) || (!$isNew && $current!==null && !$matching)): ?>
            <p class="rounded-control bg-warning-soft p-3 text-menu text-warning">คุณเข้าสู่ระบบด้วยบัญชีอื่นอยู่ กรุณาเปิดลิงก์คำเชิญเดิมในหน้าต่าง Incognito</p>
        <?php elseif (!$isNew && !$matching): ?>
            <p class="text-menu text-muted">คุณมีบัญชีอยู่แล้ว กรุณาเข้าสู่ระบบด้วยบัญชีที่ได้รับเชิญ แล้วกลับมาเปิดลิงก์เดิมอีกครั้ง</p>
            <a href="login.php" class="<?= e($primary) ?>">เข้าสู่ระบบด้วยบัญชีเดิม</a>
        <?php else: ?>
            <form method="post" action="accept-invitation.php" class="space-y-4">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="invitation_id" value="<?= e((string)$i['invitation_id']) ?>">
                <?php if ($isNew): ?>
                    <label class="grid gap-2 text-menu font-medium">ชื่อ–นามสกุล
                        <input name="display_name" value="<?= e((string)$u['display_name']) ?>" maxlength="160" required class="<?= e($input) ?>" autocomplete="name">
                    </label>
                    <label class="grid gap-2 text-menu font-medium">ตั้งรหัสผ่าน
                        <input type="password" name="password" minlength="15" maxlength="72" autocomplete="new-password" required class="<?= e($input) ?>">
                    </label>
                    <label class="grid gap-2 text-menu font-medium">ยืนยันรหัสผ่าน
                        <input type="password" name="password_confirm" minlength="15" maxlength="72" autocomplete="new-password" required class="<?= e($input) ?>">
                    </label>
                    <p class="text-caption text-muted">อย่างน้อย 15 ตัวอักษร และไม่เกิน 72 ไบต์ เพื่อให้เข้ากับระบบ Login เดิม</p>
                <?php endif; ?>
                <button type="submit" class="<?= e($primary) ?>"><?= $isNew?'ยืนยันและเปิดใช้งานบัญชี':'ยืนยันเข้าร่วมทีมงาน' ?></button>
            </form>
        <?php endif; ?>
    <?php else: ?>
        <a href="login.php" class="<?= e($primary) ?>">กลับหน้าเข้าสู่ระบบ</a>
    <?php endif; ?>
</div>
<?php
$content=(string)ob_get_clean();
require BASE_PATH.'/app/Views/layouts/guest.php';
