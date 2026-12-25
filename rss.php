<?php
/**
 * Dynamic RSS 2.0 Feed (Published Posts Only)
 * Drafts and scheduled posts are strictly excluded.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/platform.php';

$pdo      = getDBConnection();
$siteName = getSetting($pdo, 'site_name', 'BlueInk Blog');
$siteDesc = getSetting($pdo, 'site_description', 'Editorial blog posts from BlueInk Blog.');
$siteUrl  = canonicalUrl($pdo, '');

$posts = $pdo->query(
    "SELECT p.id, p.title, p.excerpt, p.content, COALESCE(p.published_at, p.created_at) AS pub_date, u.username
     FROM posts p
     INNER JOIN users u ON u.id = p.user_id
     WHERE p.status = 'published'
     ORDER BY COALESCE(p.published_at, p.created_at) DESC
     LIMIT 25"
)->fetchAll();

header('Content-Type: application/rss+xml; charset=UTF-8');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
<channel>
    <title><?= e($siteName) ?></title>
    <link><?= e($siteUrl) ?></link>
    <description><?= e($siteDesc) ?></description>
    <language>en</language>
    <atom:link href="<?= e(canonicalUrl($pdo, 'rss.php')) ?>" rel="self" type="application/rss+xml" />
<?php foreach ($posts as $post): ?>
    <?php
    $postUrl = canonicalUrl($pdo, 'view_post.php?id=' . (int) $post['id']);
    $desc    = !empty($post['excerpt']) ? (string) $post['excerpt'] : makeRichExcerpt((string) $post['content'], 220);
    $pubDate = date(DATE_RSS, strtotime((string) $post['pub_date']) ?: time());
    ?>
    <item>
        <title><?= e((string) $post['title']) ?></title>
        <link><?= e($postUrl) ?></link>
        <guid isPermaLink="true"><?= e($postUrl) ?></guid>
        <pubDate><?= e($pubDate) ?></pubDate>
        <description><?= e($desc) ?></description>
    </item>
<?php endforeach; ?>
</channel>
</rss>
