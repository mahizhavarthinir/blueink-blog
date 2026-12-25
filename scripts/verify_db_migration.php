<?php
/**
 * CLI-Only Read-Only Database Migration Verification Script
 *
 * Usage (local XAMPP or Render Shell):
 *   php scripts/verify_db_migration.php
 *
 * Strictly read-only: verifies tables, engines, collations, foreign keys,
 * unique constraints, orphan rows, active admin count, and row counts
 * without printing credentials, emails, password hashes, or tokens.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: CLI execution only.');
}

require_once dirname(__DIR__) . '/config/db.php';

$expectedTables = [
    'audit_logs',
    'bookmarks',
    'categories',
    'comments',
    'newsletter_subscribers',
    'notifications',
    'post_daily_stats',
    'post_likes',
    'post_revisions',
    'post_tags',
    'posts',
    'rate_limits',
    'reading_history',
    'reports',
    'site_settings',
    'tags',
    'user_follows',
    'users',
];

$expectedUniques = [
    'users.uniq_users_email',
    'posts.uniq_posts_slug',
    'categories.uniq_categories_slug',
    'categories.uniq_categories_name',
    'tags.uniq_tags_slug',
    'newsletter_subscribers.uniq_newsletter_email',
    'newsletter_subscribers.uniq_newsletter_token',
];

$pdo = getDBConnection();
$failures = 0;

$check = static function (string $label, bool $ok, string $detail = '') use (&$failures): void {
    if (!$ok) {
        $failures++;
    }
    echo sprintf("[%s] %s%s\n", $ok ? 'PASS' : 'FAIL', $label, $detail !== '' ? " — {$detail}" : '');
};

echo "=== BlueInk Blog — Read-Only DB Migration Verification ===\n";
echo 'Server Version: ' . $pdo->query('SELECT VERSION()')->fetchColumn() . "\n";
echo 'Database Name:  ' . $pdo->query('SELECT DATABASE()')->fetchColumn() . "\n\n";

$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
sort($tables);
$missing = array_diff($expectedTables, $tables);
$extra   = array_diff($tables, $expectedTables);
$check(
    'All 18 expected tables exist',
    empty($missing),
    empty($missing) ? ('count=' . count($tables) . (empty($extra) ? '' : ' extra=' . implode(',', $extra))) : ('missing=' . implode(',', $missing))
);

$engineIssues = (int) $pdo->query(
    "SELECT COUNT(*) FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = DATABASE()
       AND (ENGINE <> 'InnoDB' OR TABLE_COLLATION NOT LIKE 'utf8mb4%')"
)->fetchColumn();
$check('All tables use InnoDB + utf8mb4', $engineIssues === 0, "issues={$engineIssues}");

$fkCount = (int) $pdo->query(
    "SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE
     WHERE TABLE_SCHEMA = DATABASE()
       AND REFERENCED_TABLE_NAME IS NOT NULL"
)->fetchColumn();
$check('Foreign key count matches baseline (23)', $fkCount === 23, "fks={$fkCount}");

$existingUniques = $pdo->query(
    "SELECT DISTINCT CONCAT(TABLE_NAME, '.', INDEX_NAME)
     FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE() AND NON_UNIQUE = 0 AND INDEX_NAME <> 'PRIMARY'"
)->fetchAll(PDO::FETCH_COLUMN);
$missingUniques = array_diff($expectedUniques, $existingUniques);
$check(
    'Required UNIQUE indexes exist',
    empty($missingUniques),
    empty($missingUniques) ? ('count=' . count($expectedUniques)) : ('missing=' . implode(',', $missingUniques))
);

$orphanChecks = [
    'orphan_posts_user'      => 'SELECT COUNT(*) FROM posts p LEFT JOIN users u ON u.id = p.user_id WHERE u.id IS NULL',
    'orphan_posts_category'  => 'SELECT COUNT(*) FROM posts p LEFT JOIN categories c ON c.id = p.category_id WHERE p.category_id IS NOT NULL AND c.id IS NULL',
    'orphan_comments_post'   => 'SELECT COUNT(*) FROM comments c LEFT JOIN posts p ON p.id = c.post_id WHERE p.id IS NULL',
    'orphan_comments_user'   => 'SELECT COUNT(*) FROM comments c LEFT JOIN users u ON u.id = c.user_id WHERE u.id IS NULL',
    'orphan_comments_parent' => 'SELECT COUNT(*) FROM comments c LEFT JOIN comments par ON par.id = c.parent_id WHERE c.parent_id IS NOT NULL AND par.id IS NULL',
    'orphan_post_tags_post'  => 'SELECT COUNT(*) FROM post_tags pt LEFT JOIN posts p ON p.id = pt.post_id WHERE p.id IS NULL',
    'orphan_post_tags_tag'   => 'SELECT COUNT(*) FROM post_tags pt LEFT JOIN tags t ON t.id = pt.tag_id WHERE t.id IS NULL',
    'self_follows'           => 'SELECT COUNT(*) FROM user_follows WHERE follower_id = author_id',
];
foreach ($orphanChecks as $name => $sql) {
    $cnt = (int) $pdo->query($sql)->fetchColumn();
    $check("Zero {$name}", $cnt === 0, "count={$cnt}");
}

$activeAdmins = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active'")->fetchColumn();
$check('At least 1 active admin exists', $activeAdmins >= 1, "active_admins={$activeAdmins}");

echo "\n=== Table Row Counts (No PII) ===\n";
foreach ($expectedTables as $t) {
    if (in_array($t, $tables, true)) {
        $cnt = (int) $pdo->query("SELECT COUNT(*) FROM `{$t}`")->fetchColumn();
        echo sprintf("  %-24s %d\n", $t, $cnt);
    }
}

echo "\n=== Result: " . ($failures === 0 ? 'ALL CHECKS PASSED' : "{$failures} CHECK(S) FAILED") . " ===\n";
exit($failures === 0 ? 0 : 1);
