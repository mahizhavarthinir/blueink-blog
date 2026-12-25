<?php
/**
 * Followed Authors & Their Recent Articles
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/platform.php';

requireAuth();

$pdo    = getDBConnection();
$userId = currentUserId();

// Followed authors list
$authorsStmt = $pdo->prepare(
    "SELECT
        u.id, u.username, u.avatar, u.bio, u.role,
        (SELECT COUNT(*) FROM user_follows WHERE author_id = u.id) AS follower_count,
        (SELECT COUNT(*) FROM posts WHERE user_id = u.id AND status = 'published') AS post_count,
        uf.created_at AS followed_at
     FROM user_follows uf
     INNER JOIN users u ON u.id = uf.author_id
     WHERE uf.follower_id = :uid
     ORDER BY uf.created_at DESC"
);
$authorsStmt->execute([':uid' => $userId]);
$authors = $authorsStmt->fetchAll();

// Recent posts from followed authors
$feedStmt = $pdo->prepare(
    "SELECT
        p.id, p.title, p.content, p.cover_image, p.is_featured, p.views,
        p.created_at, p.published_at,
        u.username, u.avatar,
        c.name AS category_name, c.slug AS category_slug,
        COUNT(cm.id) AS comment_count
     FROM user_follows uf
     INNER JOIN posts p ON p.user_id = uf.author_id AND p.status = 'published'
     INNER JOIN users u ON u.id = p.user_id
     LEFT JOIN categories c ON c.id = p.category_id
     LEFT JOIN comments cm ON cm.post_id = p.id AND cm.status = 'visible'
     WHERE uf.follower_id = :uid
     GROUP BY p.id, p.title, p.content, p.cover_image, p.is_featured, p.views, p.created_at, p.published_at, u.username, u.avatar, c.name, c.slug
     ORDER BY COALESCE(p.published_at, p.created_at) DESC, p.id DESC
     LIMIT 12"
);
$feedStmt->execute([':uid' => $userId]);
$feedPosts = $feedStmt->fetchAll();
$tagsByPost = getTagsForPosts($pdo, array_column($feedPosts, 'id'));

$pageTitle  = 'Following';
$activePage = 'following';
require_once __DIR__ . '/includes/header.php';
?>

<section class="page-shell">
    <div class="container">
        <div class="page-header-row">
            <div>
                <h1 class="page-heading">Authors You Follow</h1>
                <p class="section-subtitle">Stay caught up with the latest stories from your favourite BlueInk writers.</p>
            </div>
            <a href="index.php" class="btn btn-outline btn-sm">Discover More Writers</a>
        </div>

        <?php if (empty($authors)): ?>
            <div class="empty-state" style="margin-bottom: 32px;">
                <h3>You aren't following anyone yet</h3>
                <p>Open any article and click <strong>Follow Author</strong> to see their updates here.</p>
                <a href="index.php" class="btn btn-primary btn-sm">Explore Articles</a>
            </div>
        <?php else: ?>
            <div class="authors-grid" style="margin-bottom: 42px;">
                <?php foreach ($authors as $author): ?>
                    <div class="author-follow-card">
                        <div class="author-follow-head">
                            <?= renderAvatar((string) $author['username'], $author['avatar'] ?? null, 'avatar-md') ?>
                            <div style="min-width:0; flex:1;">
                                <h3><?= e((string) $author['username']) ?></h3>
                                <span class="form-hint"><?= (int) $author['follower_count'] ?> followers · <?= (int) $author['post_count'] ?> posts</span>
                            </div>
                        </div>
                        <p class="author-follow-bio"><?= e((string) ($author['bio'] ?: 'Contributing writer on BlueInk Blog.')) ?></p>
                        <form action="engage_action.php" method="POST">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="toggle_follow">
                            <input type="hidden" name="author_id" value="<?= (int) $author['id'] ?>">
                            <input type="hidden" name="return_url" value="following.php">
                            <button type="submit" class="btn btn-outline btn-sm btn-block">Unfollow</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="section-header">
            <div>
                <h2 class="section-title">Recent From Followed Authors</h2>
                <p class="section-subtitle">Newest published articles across your following list.</p>
            </div>
        </div>

        <?php if (empty($feedPosts)): ?>
            <div class="empty-state">
                <h3>No recent posts</h3>
                <p>Once authors you follow publish new stories, they will appear right here.</p>
            </div>
        <?php else: ?>
            <div class="posts-grid">
                <?php foreach ($feedPosts as $post): ?>
                    <?php renderPostCard($post, $tagsByPost[(int) $post['id']] ?? []); ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
