<?php

declare(strict_types=1);

$directory = getenv('SPORTV3_CMS_FIXTURE');
$site = getenv('SPORTV3_CMS_URL');
if (PHP_SAPI !== 'cli' || !$directory || !$site || !preg_match('~\Ahttp://127\.0\.0\.1:[0-9]+\z~', $site)) {
    exit("SKIP Set SPORTV3_CMS_FIXTURE and SPORTV3_CMS_URL to the isolated deployment.\n");
}
$settings = json_decode(file_get_contents($directory . '/fixture.json'), true, 512, JSON_THROW_ON_ERROR);
$pdo = require $directory . '/config/database.php';
if (!preg_match('/\Asportv3_cms_fixture_[a-f0-9]{10}\z/', $settings['schema'])
    || $pdo->query('SELECT DATABASE()')->fetchColumn() !== $settings['schema']) {
    throw new RuntimeException('Expected a synthetic CMS database.');
}
$pdo->exec("SET time_zone = '+00:00'");

function check(bool $ok, string $name): void
{
    if (!$ok) {
        throw new RuntimeException('FAIL ' . $name);
    }
    echo 'PASS ' . $name . PHP_EOL;
}

function prepareRequest($session, string $site, string $route, ?array $fields, string $method): void
{
    curl_setopt($session, CURLOPT_URL, $site . '/' . $route);
    curl_setopt($session, CURLOPT_HEADER, true);
    curl_setopt($session, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($session, CURLOPT_HTTPGET, true);
    curl_setopt($session, CURLOPT_NOBODY, $method === 'HEAD');
    if ($fields !== null) {
        curl_setopt($session, CURLOPT_POSTFIELDS, $fields);
    }
    curl_setopt($session, CURLOPT_CUSTOMREQUEST, $fields === null ? $method : 'POST');
}

function http($session, string $site, string $route, ?array $fields = null, string $method = 'GET'): array
{
    prepareRequest($session, $site, $route, $fields, $method);
    $raw = curl_exec($session);
    if ($raw === false) {
        throw new RuntimeException(curl_error($session));
    }
    $offset = curl_getinfo($session, CURLINFO_HEADER_SIZE);
    return [curl_getinfo($session, CURLINFO_RESPONSE_CODE), substr($raw, $offset), substr($raw, 0, $offset)];
}

function token(array $response): string
{
    if (!preg_match('/name="csrf_token"\s+value="([a-f0-9]+)"/', $response[1], $match)) {
        throw new RuntimeException('CSRF field missing.');
    }
    return $match[1];
}

function login(string $site, string $email, string $password, string $destination)
{
    $session = curl_init();
    curl_setopt($session, CURLOPT_COOKIEFILE, '');
    $csrf = token(http($session, $site, 'login.php'));
    [$status, , $headers] = http($session, $site, 'login.php', ['csrf_token' => $csrf, 'email' => $email, 'password' => $password]);
    check($status === 303 && str_contains($headers, "Location: $destination"), 'login ' . $email);
    return $session;
}

$guest = curl_init();
$admin = login($site, 'cms@fixture.invalid', $settings['password'], 'system-dashboard.php');
$staff = login($site, 'staff@fixture.invalid', $settings['password'], 'tournaments.php');
$manage = 'system-banners.php';
$preview = 'system-banner-preview.php?id=1';
$public = static fn (int $id): string => 'public-media.php?kind=banner&id=' . $id;
$home = 'index.php';
$dashboard = http($admin, $site, 'system-dashboard.php');
check($dashboard[0] === 200 && str_contains($dashboard[1], 'CMS Fixture') && str_contains($dashboard[1], $manage), 'system dashboard CMS entry');
$page = http($admin, $site, $manage);
check($page[0] === 200 && str_contains($page[1], 'ยังไม่มีแบนเนอร์'), 'admin empty state');
$initialHome = http($guest, $site, $home);
check($initialHome[0] === 200 && str_contains($initialHome[1], 'featured-empty')
    && str_contains($initialHome[1], 'ฟุตบอล') && !str_contains($initialHome[1], 'href="login.php'), 'public empty state, Thai sport name and topbar');
file_put_contents($directory . '/carousel-0.html', $initialHome[1]);

foreach ([$manage, $preview] as $route) {
    check(http($guest, $site, $route)[0] === 302 && http($staff, $site, $route)[0] === 403, 'guest and tournament role blocked on ' . $route);
}
check(http($guest, $site, $manage, ['action' => 'create'])[0] === 302
    && http($staff, $site, $manage, ['action' => 'create'])[0] === 403, 'unauthorized POST rejected');
check(http($admin, $site, $manage, null, 'PUT')[0] === 405
    && http($admin, $site, $preview, [])[0] === 405, 'method guards');
$csrf = token($page);
$create = [
    'csrf_token' => $csrf, 'action' => 'create', 'title' => 'Fixture JPG', 'alt_text' => 'First alt',
    'target_url' => 'index.php?featured=1', 'sort_order' => '10', 'is_active' => '1',
];
check(http($admin, $site, $manage, ['csrf_token' => 'invalid'] + $create)[0] === 403, 'CSRF rejects POST');
check(http($admin, $site, $manage . '?action=create')[0] === 200
    && (int) $pdo->query('SELECT COUNT(*) FROM cms_banners')->fetchColumn() === 0, 'GET cannot create');

$image = imagecreatetruecolor(1920, 1080);
imagefill($image, 0, 0, imagecolorallocate($image, 28, 92, 150));
$inputs = [];
foreach (['jpg' => 'jpeg', 'png' => 'png', 'webp' => 'webp'] as $extension => $format) {
    $file = $directory . '/uploads/fixture.' . $extension;
    ('image' . $format)($image, $file);
    $inputs[$extension] = new CURLFile($file, 'application/octet-stream', 'fixture.' . $extension);
}
$file = $directory . '/uploads/invalid.jpg';
file_put_contents($file, 'not an image');
check(http($admin, $site, $manage, $create + ['image' => new CURLFile($file, 'image/jpeg')])[0] === 422, 'spoofed MIME rejected');
$file = $directory . '/uploads/corrupt.png';
file_put_contents($file, substr(file_get_contents($inputs['png']->getFilename()), 0, 45));
check(http($admin, $site, $manage, $create + ['image' => new CURLFile($file, 'image/png')])[0] === 422, 'corrupt image rejected');
$file = $directory . '/uploads/large.jpg';
file_put_contents($file, file_get_contents($inputs['jpg']->getFilename()) . str_repeat('x', 5 * 1024 * 1024));
check(http($admin, $site, $manage, $create + ['image' => new CURLFile($file, 'image/jpeg'), 'image_acknowledged' => '1'])[0] === 422, '5 MB upload limit');
$file = $directory . '/uploads/square.png';
imagepng(imagecreatetruecolor(100, 100), $file);
$square = new CURLFile($file, 'image/png');
[$status, $body] = http($admin, $site, $manage, $create + ['image' => $square]);
check($status === 422 && str_contains($body, 'กรุณายืนยันการใช้รูปแบนเนอร์'), 'nonstandard banner requires confirmation');
foreach (['javascript:void(0)', 'data:text/plain,fixture', 'system-dashboard.php',
    'https://example.org/sport_v3/public/system-dashboard.php', 'https://example.org/system-dashboard.php', '//example.org'] as $unsafe) {
    check(http($admin, $site, $manage, ['target_url' => $unsafe] + $create + ['image' => $inputs['jpg']])[0] === 422, 'restricted target URL');
}

$row = static fn (int $id): array => $pdo->query('SELECT * FROM cms_banners WHERE banner_id = ' . $id)->fetch(PDO::FETCH_ASSOC);
$auditCount = static fn (): int => (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE entity_table='cms_banners'")->fetchColumn();
$assetCount = static fn (): int => (int) $pdo->query('SELECT COUNT(*) FROM media_assets')->fetchColumn();
foreach ($inputs as $format => $upload) {
    check(http($admin, $site, $manage, ['title' => 'Fixture ' . strtoupper($format)] + $create + ['image' => $upload])[0] === 303, 'upload ' . $format);
}
check((int) $row(1)['is_active'] === 0 && $auditCount() === 3 && $assetCount() === 3, 'new banners inactive and audited');
foreach ([1 => 'jpeg', 2 => 'png', 3 => 'webp'] as $id => $mime) {
    $reply = http($admin, $site, 'system-banner-preview.php?id=' . $id);
    check($reply[0] === 200 && str_contains($reply[2], "Content-Type: image/$mime") && $reply[1] !== ''
        && http($guest, $site, $public($id))[0] === 404, 'private preview and public denial for ' . $mime);
}
check(http($admin, $site, $preview, null, 'HEAD')[1] === '' && http($admin, $site, 'system-banner-preview.php?id=../1')[0] === 404
    && http($guest, $site, 'public-media.php?kind=asset&id=1')[0] === 404, 'HEAD, traversal and generic asset denial');

$change = static fn (int $id, int $revision, string $active): array => [
    'csrf_token' => $csrf, 'action' => 'visibility', 'banner_id' => (string) $id,
    'revision' => (string) $revision, 'is_active' => $active,
];
$edit = ['action' => 'edit', 'banner_id' => '1', 'revision' => '1', 'title' => 'First edit', 'alt_text' => 'Changed alt',
    'sort_order' => '1', 'starts_at' => '2000-01-01T09:20', 'ends_at' => '2099-01-01T09:20:01'] + $create;
$oldAsset = (int) $row(1)['asset_id'];
check(http($admin, $site, $manage, $edit)[0] === 303 && (int) $row(1)['asset_id'] === $oldAsset
    && $row(1)['alt_text'] === 'Changed alt' && $row(1)['starts_at'] === '2000-01-01 02:20:00.000000', 'metadata edit with Bangkok conversion');
check(http($admin, $site, $manage, $edit + ['image' => $inputs['png']])[0] === 409
    && $assetCount() === 3 && $auditCount() === 4, 'stale revision rejected before upload or audit');
$oldKey = $pdo->query('SELECT storage_key FROM media_assets WHERE asset_id = ' . $oldAsset)->fetchColumn();
check(http($admin, $site, $manage, ['revision' => '2'] + $edit + ['image' => $inputs['png']])[0] === 303
    && (int) $row(1)['asset_id'] !== $oldAsset && is_file($directory . '/storage/' . $oldKey), 'replacement preserves the former asset');
$files = count(glob($directory . '/storage/cms/*'));
check(http($admin, $site, $manage, ['revision' => '3', 'title' => 'Rollback fixture'] + $edit + ['image' => $inputs['webp']])[0] === 500
    && count(glob($directory . '/storage/cms/*')) === $files && $assetCount() === 4
    && (int) $row(1)['revision'] === 3 && $auditCount() === 5, 'failed audit rolls back metadata, asset and new file');

check(http($admin, $site, $manage, $change(1, 3, '1'))[0] === 303 && http($guest, $site, $public(1))[0] === 200, 'publish and public media');
foreach ([1, 2, 3] as $id) {
    if ($id > 1) {
        check(http($admin, $site, $manage, $change($id, 1, '1'))[0] === 303, 'publish additional banner');
    }
    $landing = http($guest, $site, $home);
    check($landing[0] === 200 && substr_count($landing[1], 'data-featured-slide') === $id, 'public slide count ' . $id);
    file_put_contents($directory . '/carousel-' . $id . '.html', $landing[1]);
}
check(str_contains($landing[1], 'alt="Changed alt"') && str_contains($landing[1], 'href="index.php?featured=1"'), 'public alt and target');
check(http($admin, $site, $manage, $change(1, 4, '0'))[0] === 303 && http($guest, $site, $public(1))[0] === 404, 'unpublish revokes public image');

$schedule = ['banner_id' => '2', 'revision' => '2', 'title' => 'Future fixture',
    'starts_at' => '2099-01-01T00:00', 'ends_at' => '', 'sort_order' => '20'] + $edit;
$expire = ['banner_id' => '3', 'revision' => '2', 'title' => 'Expired fixture',
    'starts_at' => '2000-01-01T00:00', 'ends_at' => '2001-01-01T00:00'] + $edit;
check(http($admin, $site, $manage, $schedule)[0] === 303 && http($admin, $site, $manage, $expire)[0] === 303
    && http($guest, $site, $public(2))[0] === 404 && http($guest, $site, $public(3))[0] === 404, 'scheduled and expired images unavailable');
$page = http($admin, $site, $manage)[1];
check(str_contains($page, 'SCHEDULED') && str_contains($page, 'EXPIRED') && str_contains($page, 'INACTIVE')
    && strpos($page, 'Expired fixture') < strpos($page, 'Future fixture'), 'status and display ordering');
check(!str_contains(http($guest, $site, $home)[1], 'Expired fixture'), 'public page omits unpublished content');

$pdo->exec("DELETE FROM role_permissions WHERE role_code='SYSTEM_ADMIN' AND permission_code='system.cms.manage'");
check(http($admin, $site, $manage)[0] === 403 && http($admin, $site, $preview)[0] === 403
    && http($admin, $site, $manage, $change(1, 5, '1'))[0] === 403, 'permission revocation applies to list, preview and writes');
$pdo->exec("INSERT INTO role_permissions VALUES ('SYSTEM_ADMIN','system.cms.manage','SYSTEM')");
$pdo->exec("UPDATE users SET status='SUSPENDED' WHERE user_id=1");
check(http($admin, $site, $manage)[0] === 302 && http($admin, $site, $preview)[0] === 302, 'suspended session cannot open admin or preview');
$pdo->exec("UPDATE users SET status='ACTIVE' WHERE user_id=1");
$pdo->exec("UPDATE cms_banners SET is_active=1, starts_at=NULL, ends_at=NULL WHERE banner_id IN (1,2,3)");

// Expand the fixture without further copies of the media file to exercise the public limit.
$pdo->exec("INSERT INTO cms_banners (title, asset_id, sort_order, is_active)
    SELECT 'Limit fixture', asset_id, 999, 1 FROM cms_banners WHERE banner_id IN (1,2,3)");
$pdo->exec("INSERT INTO cms_banners (title, asset_id, sort_order, is_active)
    SELECT 'Limit fixture', asset_id, 999, 1 FROM cms_banners WHERE banner_id IN (1,2,3)");
check(substr_count(http($guest, $site, $home)[1], 'data-featured-slide') === 8, 'public limit of eight slides');

$pdo->exec("UPDATE cms_banners SET target_url = 'system-dashboard.php' WHERE banner_id = 1");
check(!str_contains(http($guest, $site, $home)[1], 'href="system-dashboard.php"'), 'public rendering rechecks legacy target URLs');
$pdo->exec("UPDATE cms_banners SET target_url = 'index.php?featured=1' WHERE banner_id = 1");

$admin = login($site, 'cms@fixture.invalid', $settings['password'], 'system-dashboard.php');
$newToken = token(http($admin, $site, $manage));
$revision = (string) $row(1)['revision'];
$pending = curl_multi_init();
prepareRequest($admin, $site, $manage, [
    'csrf_token' => $newToken, 'revision' => $revision, 'title' => 'Losing request',
] + $edit, 'POST');
curl_multi_add_handle($pending, $admin);
$pdo->beginTransaction();
try {
    $pdo->exec("UPDATE cms_banners SET title='Winning request', revision=revision+1 WHERE banner_id=1");
    // Let the HTTP request reach PDO while the first writer still holds the row.
    $deadline = microtime(true) + 1;
    do {
        curl_multi_exec($pending, $running);
        if ($running) {
            curl_multi_select($pending, 0.05);
        }
    } while ($running && microtime(true) < $deadline);
    check($running === 1 && curl_getinfo($admin, CURLINFO_REQUEST_SIZE) > 0,
        'parallel update remains pending while the first writer holds the row');
    $pdo->commit();
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}
do {
    curl_multi_exec($pending, $running);
    if ($running) {
        curl_multi_select($pending, 0.1);
    }
} while ($running);
check(curl_getinfo($admin, CURLINFO_RESPONSE_CODE) === 409 && $row(1)['title'] === 'Winning request',
    'parallel edit cannot overwrite committed revision');
curl_multi_remove_handle($pending, $admin);
curl_multi_close($pending);

check(http($admin, $site, $manage, ['csrf_token' => $newToken, 'title' => 'Confirmed square fixture'] + $create
    + ['image' => $square, 'image_acknowledged' => '1'])[0] === 303, 'confirmed square banner is accepted');

require dirname(__DIR__) . '/app/Services/PublicMediaService.php';
$asset = $pdo->query('SELECT * FROM media_assets WHERE asset_id = ' . $row(1)['asset_id'])->fetch(PDO::FETCH_ASSOC);
$media = new App\Services\PublicMediaService($directory . '/storage');
check($media->read('banner', ['storage_key' => '../uploads/fixture.png'] + $asset) === null, 'storage key traversal rejected');
$link = $directory . '/storage/cms/banner-' . str_repeat('f', 32) . '.png';
if (is_link($link) || @symlink($directory . '/uploads/fixture.png', $link)) {
    check($media->read('banner', ['storage_key' => 'cms/' . basename($link)] + $asset) === null, 'symbolic link rejected');
} else {
    echo "SKIP PHP could not create a symbolic link in the fixture environment.\n";
}

$management = 'tournament-management.php?tournament_id=1';
$pdo->exec("UPDATE tournaments SET status='DRAFT' WHERE tournament_id=1");
$tournamentPage = http($staff, $site, $management);
check($tournamentPage[0] === 200 && str_contains($tournamentPage[1], 'CMS Tournament Fixture'), 'tournament management still renders');
$tournamentToken = token($tournamentPage);
$logoFile = $directory . '/uploads/logo.png';
$coverFile = $directory . '/uploads/cover.jpg';
imagepng(imagecreatetruecolor(512, 512), $logoFile);
imagejpeg(imagecreatetruecolor(1600, 900), $coverFile);
$branding = 'tournament-branding.php?tournament_id=1';
check(http($staff, $site, $branding, [
    'csrf_token' => $tournamentToken, 'branding_revision' => '1',
    'logo' => new CURLFile($logoFile, 'image/png'), 'cover' => new CURLFile($coverFile, 'image/jpeg'),
])[0] === 303, 'tournament logo and cover uploads');
foreach (['logo', 'cover'] as $kind) {
    check(http($staff, $site, "tournament-media.php?tournament_id=1&kind=$kind")[0] === 200, "private tournament $kind delivery");
}
$pdo->exec("UPDATE tournaments SET status='PUBLISHED' WHERE tournament_id=1");
check(http($guest, $site, 'public-media.php?kind=tournament-logo&id=1')[0] === 200, 'public tournament logo before soft delete');
check(http($staff, $site, $management, [
    'csrf_token' => $tournamentToken, 'action' => 'delete_tournament', 'general_revision' => '1', 'status_revision' => '1',
])[0] === 303 && $pdo->query('SELECT deleted_at FROM tournaments WHERE tournament_id=1')->fetchColumn() !== null
    && http($guest, $site, 'public-media.php?kind=tournament-logo&id=1')[0] === 404, 'tournament soft delete and public media regression');
