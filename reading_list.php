<?php
/**
 * Personal Reading List (Bookmarks) & Reading History Page
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/platform.php';

requireAuth();

$pdo    = getDBConnection();
$userId = currentUserId();

// Fetch saved bookmarks
$bmStmt = $pdo->prepare(
    "SELECT
        p.id, p.title, p.content, p.cover_image, p.is_featured, p.views,
        p.created_at, p.published_at,
        u.username, u.avatar,
        c.name AS category_name, c.slug AS category_slug,
        COUNT(cm.id) AS comment_count,
        b.created_at AS bookmarked_at
     FROM bookmarks b
     INNER JOIN posts p ON p.id = b.post_id AND p.status = 'published'
     INNER JOIN users u ON u.id = p.user_id
     LEFT JOIN categories c ON c.id = p.category_id
     LEFT JOIN comments cm ON cm.post_id = p.id AND cm.status = 'visible'
     WHERE b.user_id = :uid
     GROUP BY p.id, p.title, p.content, p.cover_image, p.is_featured, p.views, p.created_at, p.published_at, u.username, u.avatar, c.name, c.slug, b.created_at
     ORDER BY b.created_at DESC"
);
$bmStmt->execute([':uid' => $userId]);
$bookmarks = $bmStmt->fetchAll();
$tagsByPost = getTagsForPosts($pdo, array_column($bookmarks, 'id'));

// Fetch reading history with progress
$histStmt = $pdo->prepare(
    "SELECT
        p.id, p.title, p.cover_image, p.created_at,
        u.username,
        c.name AS category_name,
        rh.progress_percent, rh.last_read_at
     FROM reading_history rh
     INNER JOIN posts p ON p.id = rh.post_id AND p.status = 'published'
     INNER JOIN users u ON u.id = p.user_id
     LEFT JOIN categories c ON c.id = p.category_id
     WHERE rh.user_id = :uid
     ORDER BY rh.last_read_at DESC
     LIMIT 30"
);
$histStmt->execute([':uid' => $userId]);
$history = $histStmt->fetchAll();

$pageTitle  = 'Reading List';
$activePage = 'reading_list';
require_once __DIR__ . '/includes/header.php';
?>

<section class="page-shell">
    <div class="container">
        <div class="page-header-row">
            <div>
                <h1 class="page-heading">Reading List &amp; History</h1>
                <p class="section-subtitle">Your bookmarked articles and recently read progress — kept private to your account.</p>
            </div>
            <a href="index.php" class="btn btn-outline btn-sm">&larr; Browse Articles</a>
        </div>

        <div class="panel-card" style="margin-bottom: 36px;">
            <div class="panel-header">
                <h2>Saved Bookmarks <span class="count-badge"><?= count($bookmarks) ?></span></h2>
            </div>
            <div style="padding: 24px;">
                <?php if (empty($bookmarks)): ?>
                    <div class="empty-state" style="border: 0;">
                        <h3>Your reading list is empty</h3>
                        <p>Bookmark any article while reading to save it here for later.</p>
                        <a href="index.php" class="btn btn-primary btn-sm">Explore Articles</a>
                    </div>
                <?php else: ?>
                    <div class="posts-grid">
                        <?php foreach ($bookmarks as $post): ?>
                            <div class="bookmark-card-wrap">
                                <?php renderPostCard($post, $tagsByPost[(int) $post['id']] ?? []); ?>
                                <form action="engage_action.php" method="POST" style="margin-top:8px;">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="toggle_bookmark">
                                    <input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>">
                                    <input type="hidden" name="return_url" value="reading_list.php">
                                    <button type="submit" class="btn btn-ghost btn-sm btn-block">Remove Bookmark</button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="panel-card" id="history">
            <div class="panel-header">
                <h2>Recently Read <span class="count-badge"><?= count($history) ?></span></h2>
                <?php if (!empty($history)): ?>
                    <form
                        action="engage_action.php"
                        method="POST"
                        class="inline-form"
                        data-confirm-delete
                        data-confirm-title="Clear reading history?"
                        data-confirm-body="All entries in your personal reading history will be permanently cleared."
                        data-confirm-label="Yes, Clear History"
                    >
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="clear_history">
                        <button type="submit" class="btn btn-danger-outline btn-sm">Clear History</button>
                    </form>
                <?php endif; ?>
            </div>

            <?php if (empty($history)): ?>
                <div class="empty-state" style="border: 0; border-radius: 0;">
                    <h3>No reading history yet</h3>
                    <p>Articles you open while signed in will appear here with your reading progress.</p>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Article</th>
                                <th>Progress</th>
                                <th>Last Read</th>
                                <th class="text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($history as $item): ?>
                                <tr>
                                    <td>
                                        <a href="view_post.php?id=<?= (int) $item['id'] ?>" class="table-post-title"><?= e((string) $item['title']) ?></a>
                                        <div class="form-hint">by <?= e((string) $item['username']) ?><?= !empty($item['category_name']) ? ' · ' . e((string) $item['category_name']) : '' ?></div>
                                    </td>
                                    <td data-label="Progress">
                                        <div class="progress-inline">
                                            <div class="progress-track"><div class="progress-fill" style="width: <?= (int) $item['progress_percent'] ?>%;"></div></div>
                                            <span><?= (int) $item['progress_percent'] ?>%</span>
                                        </div>
                                    </td>
                                    <td data-label="Last Read"><?= e(formatDate((string) $item['last_read_at'], true)) ?></td>
                                    <td class="text-right">
                                        <a href="view_post.php?id=<?= (int) $item['id'] ?>" class="btn btn-outline btn-sm">Continue</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
