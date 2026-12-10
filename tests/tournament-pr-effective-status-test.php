<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\TournamentPrRepository;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

$pdo = Database::connection();
$originalSchema = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
$fixture = 'sportv3_pr_effective_fixture_' . bin2hex(random_bytes(6));
$pdo->exec("CREATE DATABASE `$fixture` CHARACTER SET utf8mb4");

try {
    $pdo->exec("USE `$fixture`");
    $tables = [
        'tournaments' => 'tournament_id BIGINT PRIMARY KEY, status VARCHAR(20), deleted_at DATETIME NULL',
        'users' => 'user_id BIGINT PRIMARY KEY, display_name VARCHAR(40)',
        'tournament_staff' => 'staff_id BIGINT PRIMARY KEY, tournament_id BIGINT, user_id BIGINT',
        'pr_posts' => 'post_id BIGINT PRIMARY KEY, tournament_id BIGINT, author_staff_id BIGINT,
            slug VARCHAR(30), post_type VARCHAR(20), title VARCHAR(255), excerpt TEXT, body TEXT,
            status VARCHAR(20), publish_at DATETIME(6), pinned INT, created_at DATETIME(6),
            updated_at DATETIME(6) DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)',
        'media_assets' => 'asset_id BIGINT PRIMARY KEY, mime_type VARCHAR(100), byte_size BIGINT',
        'pr_post_media' => 'tournament_id BIGINT, post_id BIGINT, asset_id BIGINT, sort_order INT',
    ];
    foreach ($tables as $name => $columns) {
        $pdo->exec("CREATE TABLE `$name` ($columns) ENGINE=InnoDB");
    }

    $migration = file_get_contents(BASE_PATH . '/database/migrations/016_update_pr_publication_view.sql');
    if ($migration === false) {
        throw new RuntimeException('Could not read publication view migration.');
    }
    $pdo->exec($migration);

    $tournamentId = '101';
    $postId = '401';
    $pdo->exec("INSERT INTO tournaments VALUES (101,'PUBLISHED',NULL)");
    $pdo->exec("INSERT INTO users VALUES (201,'Fixture author')");
    $pdo->exec("INSERT INTO tournament_staff VALUES (301,101,201)");
    $pdo->exec("INSERT INTO pr_posts VALUES
        (401,101,301,'test','NEWS','Fixture draft',NULL,'Fixture','DRAFT',NULL,0,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))");

    $repository = new TournamentPrRepository($pdo);
    $scope = ['tournament_id' => $tournamentId, 'post_id' => $postId];
    $postQuery = $pdo->prepare('SELECT * FROM pr_posts WHERE tournament_id = :tournament_id AND post_id = :post_id');
    $readPost = static function () use ($postQuery, $scope): array {
        $postQuery->execute($scope);
        return $postQuery->fetch(PDO::FETCH_ASSOC);
    };
    $publicQuery = $pdo->prepare('SELECT COUNT(*) FROM v_public_pr_posts
        WHERE tournament_id = :tournament_id AND post_id = :post_id');
    $publicVisible = static function () use ($publicQuery, $scope): bool {
        $publicQuery->execute($scope);
        return (int) $publicQuery->fetchColumn() === 1;
    };

    $before = $readPost();
    $checks = [];
    $marker = 'PR_TEST_EFFECTIVE';
    $pdo->beginTransaction();
    try {
        $statement = $pdo->prepare("UPDATE pr_posts
            SET title = :title, status = 'SCHEDULED', publish_at = DATE_ADD(UTC_TIMESTAMP(6), INTERVAL 1 DAY)
            WHERE tournament_id = :tournament_id AND post_id = :post_id");
        $statement->execute($scope + ['title' => $marker]);

        $post = $repository->findPost($tournamentId, $postId);
        $checks['ES-03 Future Effective Status'] = ($post['status'] ?? null) === 'SCHEDULED'
            && ($post['stored_status'] ?? null) === 'SCHEDULED';
        $checks['ES-04 Future Status Filter'] = count($repository->listPosts($tournamentId, $marker, '', 'SCHEDULED')) === 1
            && $repository->countPosts($tournamentId, $marker, '', 'PUBLISHED') === 0;
        $checks['ES-05 Future Public Visibility'] = !$publicVisible();
        $futureSummary = $repository->getSummary($tournamentId);

        $statement = $pdo->prepare('UPDATE pr_posts SET publish_at = DATE_SUB(UTC_TIMESTAMP(6), INTERVAL 1 DAY)
            WHERE tournament_id = :tournament_id AND post_id = :post_id');
        $statement->execute($scope);

        $post = $repository->findPost($tournamentId, $postId);
        $checks['ES-06 Due Effective Status'] = ($post['status'] ?? null) === 'PUBLISHED'
            && ($post['stored_status'] ?? null) === 'SCHEDULED';
        $checks['ES-07 Due Status Filter'] = count($repository->listPosts($tournamentId, $marker, '', 'PUBLISHED')) === 1
            && $repository->countPosts($tournamentId, $marker, '', 'SCHEDULED') === 0;
        $dueSummary = $repository->getSummary($tournamentId);
        $checks['ES-08 Effective Summary'] = $dueSummary['total'] === $futureSummary['total']
            && $dueSummary['published'] === $futureSummary['published'] + 1
            && $dueSummary['scheduled'] === $futureSummary['scheduled'] - 1;
        $checks['ES-09 Due Public Visibility'] = $publicVisible();
    } finally {
        $rolledBack = $pdo->rollBack();
    }
    $checks['ES-10 Rollback and Original Data'] = $rolledBack && $readPost() === $before && !$pdo->inTransaction();

    foreach ($checks as $label => $passed) {
        echo $label, ': ', $passed ? 'PASS' : 'FAIL', PHP_EOL;
    }
    $passedCount = count(array_filter($checks));
    echo 'Passed: ', $passedCount, ' / ', count($checks), PHP_EOL;
} finally {
    $pdo->exec('USE `' . str_replace('`', '``', $originalSchema) . '`');
    $pdo->exec("DROP DATABASE `$fixture`");
}

exit($passedCount === count($checks) ? 0 : 1);
