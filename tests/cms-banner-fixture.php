<?php

declare(strict_types=1);

// Prepare a synthetic deployment. Copy table definitions only from the live schema.
if (PHP_SAPI !== 'cli' || getenv('SPORTV3_CMS_TEST_CREATE') !== '1') {
    exit("SKIP Set SPORTV3_CMS_TEST_CREATE=1 to prepare a synthetic fixture.\n");
}

$project = dirname(__DIR__);
$suffix = bin2hex(random_bytes(5));
$schema = 'sportv3_cms_fixture_' . $suffix;
$directory = sys_get_temp_dir() . '/sportv3-cms-' . $suffix;
$databaseUser = getenv('SPORTV3_TEST_USER') ?: 'root';
$databasePassword = getenv('SPORTV3_TEST_PASSWORD') ?: '';
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
$pdo = new PDO('mysql:host=127.0.0.1;charset=utf8mb4', $databaseUser, $databasePassword, $options);
$pdo->exec("CREATE DATABASE `$schema` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `$schema`");
$pdo->exec("SET time_zone = '+00:00'");

$parents = $pdo->query(
    "SELECT TABLE_NAME, REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE
     WHERE TABLE_SCHEMA = 'sportv3' AND REFERENCED_TABLE_SCHEMA = 'sportv3'"
)->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_COLUMN);
$created = [];
$copy = function (string $table) use (&$copy, &$created, $parents, $pdo): void {
    if (isset($created[$table])) {
        return;
    }
    foreach (array_unique($parents[$table] ?? []) as $parent) {
        if ($parent !== $table) {
            $copy($parent);
        }
    }
    $ddl = $pdo->query("SHOW CREATE TABLE sportv3.`$table`")->fetch()['Create Table'];
    $pdo->exec(preg_replace('/\bAUTO_INCREMENT=\d+\s*/', '', $ddl));
    $created[$table] = true;
};
foreach (['cms_banners', 'cms_pages', 'cms_navigation', 'pr_post_media', 'system_settings', 'role_permissions',
    'system_user_roles', 'audit_logs', 'tournament_staff', 'tournament_sports', 'user_sessions', 'login_rate_limits',
    'notifications'] as $table) {
    $copy($table);
}
$view = $pdo->query('SHOW CREATE VIEW sportv3.v_public_pr_posts')->fetch()['Create View'];
$pdo->exec(str_replace('`sportv3`.', '`' . $schema . '`.', $view));

$migration = file_get_contents($project . '/database/migrations/015_add_cms_banner_metadata.sql');
for ($run = 0; $run < 2; $run++) {
    $pdo->exec($migration);
}
if ((string) $pdo->query("SELECT COLUMN_DEFAULT FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cms_banners' AND COLUMN_NAME = 'is_active'")->fetchColumn() !== '0') {
    throw new RuntimeException('Banner inactive default missing after migration.');
}

$pdo->exec("INSERT INTO roles VALUES ('SYSTEM_ADMIN','SYSTEM','System administrator'),
    ('OPERATION_ADMIN','TOURNAMENT','Operations administrator')");
$pdo->exec("INSERT INTO permissions VALUES ('system.cms.manage','SYSTEM','CMS'),
    ('system.audit.read','SYSTEM','Audit'), ('tournament.manage','TOURNAMENT','Tournament management')");
$pdo->exec("INSERT INTO role_permissions VALUES ('SYSTEM_ADMIN','system.cms.manage','SYSTEM'),
    ('SYSTEM_ADMIN','system.audit.read','SYSTEM'), ('OPERATION_ADMIN','tournament.manage','TOURNAMENT')");
$password = bin2hex(random_bytes(16));
$user = $pdo->prepare("INSERT INTO users (scope, email, password_hash, display_name, status) VALUES (?, ?, ?, ?, 'ACTIVE')");
$hash = password_hash($password, PASSWORD_DEFAULT);
$user->execute(['SYSTEM', 'cms@fixture.invalid', $hash, 'CMS Fixture']);
$user->execute(['TOURNAMENT', 'staff@fixture.invalid', $hash, 'Tournament Fixture']);
$pdo->exec("INSERT INTO system_user_roles (user_id, role_code) VALUES (1,'SYSTEM_ADMIN')");
$pdo->exec("INSERT INTO tournaments (slug, name, owner_user_id, status)
    VALUES ('cms-fixture','CMS Tournament Fixture',2,'ONGOING')");
$pdo->exec("INSERT INTO tournament_staff (tournament_id, user_id, role_code) VALUES (1,2,'OPERATION_ADMIN')");
$seed = file_get_contents($project . '/database/seeds/seed-master-sports.sql');
$pdo->exec(preg_replace('/^USE sportv3;\R/m', '', $seed));
$pdo->exec(file_get_contents($project . '/database/migrations/014_fix_master_sport_thai_names.sql'));
$pdo->exec("INSERT INTO tournament_sports (tournament_id, sport_id, competition_status) VALUES (1,1,'ONGOING')");
$pdo->exec("CREATE TRIGGER force_fixture_audit_failure BEFORE INSERT ON audit_logs FOR EACH ROW
    BEGIN
        IF JSON_UNQUOTE(JSON_EXTRACT(NEW.after_json, '$.title')) = 'Rollback fixture' THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'CMS fixture forced audit failure';
        END IF;
    END");

mkdir($directory, 0700);
foreach (['storage', 'sessions', 'uploads'] as $folder) {
    mkdir($directory . '/' . $folder, 0700);
}
foreach (['app', 'config', 'public'] as $folder) {
    $source = $project . '/' . $folder;
    mkdir($directory . '/' . $folder, 0700);
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST) as $file) {
        $destination = $directory . '/' . $folder . '/' . substr($file->getPathname(), strlen($source) + 1);
        if ($file->isDir()) {
            mkdir($destination, 0700);
        } else {
            $content = file_get_contents($file->getPathname());
            if ($file->getExtension() === 'php') {
                $content = str_replace('C:/xampp/sport_v3_storage', str_replace('\\', '/', $directory) . '/storage', $content);
            }
            file_put_contents($destination, $content);
        }
    }
}
$parameters = var_export(["mysql:host=127.0.0.1;dbname=$schema;charset=utf8mb4", $databaseUser, $databasePassword], true);
file_put_contents($directory . '/config/database.php', "<?php\nreturn new PDO(...$parameters);\n");
file_put_contents($directory . '/fixture.json', json_encode(['schema' => $schema, 'password' => $password], JSON_THROW_ON_ERROR));
echo $directory . PHP_EOL;
