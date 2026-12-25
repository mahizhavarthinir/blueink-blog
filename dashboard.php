<?php
/**
 * Author Dashboard (RBAC: author & admin only)
 * Displays profile banner, Published/Draft/Scheduled tabs, views/likes/comments/followers stats,
 * recent comments on the author's posts, and quick link to Analytics.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/platform.php';

$pdo = getDBConnection();
syncSessionUser($pdo);
requireRole(['author', 'admin']);

$userId = currentUserId();

$userStmt = $pdo->prepare('SELECT id, username, email, role, bio, avatar, created_at FROM users WHERE id = :id LIMIT 1');
$userStmt->execute([':id' => $userId]);
$user = $userStmt->fetch();
if (!$user) {
    destroySession();
    redirect('login.php');
}

$statusFilter = getString('status');
if (!in_array($statusFilter, ['all', 'published', 'draft', 'scheduled'], true)) {
    $statusFilter = 'all';
}

$sql = 'SELECT
            p.id, p.title, p.content, p.cover_image, p.status, p.is_featured,
            p.scheduled_at, p.views, p.created_at, p.updated_at,
            c.name AS category_name,
            (SELECT COUNT(*) FROM comments cm WHERE cm.post_id = p.id) AS comment_count,
            (SELECT COUNT(*) FROM post_likes pl WHERE pl.post_id = p.id) AS like_count
        FROM posts p
        LEFT JOIN categories c ON c.id = p.category_id
        WHERE p.user_id = :user_id';
if ($statusFilter !== 'all') {
    $sql .= ' AND p.status = :status';
}
$sql .= ' ORDER BY p.created_at DESC, p.id DESC';

$postsStmt = $pdo->prepare($sql);
$postsStmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
if ($statusFilter !== 'all') {
    $postsStmt->bindValue(':status', $statusFilter, PDO::PARAM_STR);
}
$postsStmt->execute();
$userPosts = $postsStmt->fetchAll();

// Totals across author's own content
$sumStmt = $pdo->prepare(
    "SELECT
        SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) AS published_count,
        SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) AS draft_count,
        SUM(CASE WHEN status = 'scheduled' THEN 1 ELSE 0 END) AS scheduled_count,
        COALESCE(SUM(views), 0) AS total_views
     FROM posts WHERE user_id = :uid"
);
$sumStmt->execute([':uid' => $userId]);
$sum = $sumStmt->fetch() ?: [];

$likesStmt = $pdo->prepare('SELECT COUNT(*) FROM post_likes pl INNER JOIN posts p ON p.id = pl.post_id WHERE p.user_id = :uid');
$likesStmt->execute([':uid' => $userId]);
$totalLikes = (int) $likesStmt->fetchColumn();

$commentsRecStmt = $pdo->prepare('SELECT COUNT(*) FROM comments cm INNER JOIN posts p ON p.id = cm.post_id WHERE p.user_id = :uid');
$commentsRecStmt->execute([':uid' => $userId]);
$commentsReceived = (int) $commentsRecStmt->fetchColumn();

$followersStmt = $pdo->prepare('SELECT COUNT(*) FROM user_follows WHERE author_id = :uid');
$followersStmt->execute([':uid' => $userId]);
$totalFollowers = (int) $followersStmt->fetchColumn();

// Recent comments on this author's posts
$recentCmtStmt = $pdo->prepare(
    'SELECT cm.id, cm.post_id, cm.comment, cm.created_at, u.username, p.title AS post_title
     FROM comments cm
     INNER JOIN posts p ON p.id = cm.post_id
     INNER JOIN users u ON u.id = cm.user_id
     WHERE p.user_id = :uid
     ORDER BY cm.created_at DESC
     LIMIT 6'
);
$recentCmtStmt->execute([':uid' => $userId]);
$recentComments = $recentCmtStmt->fetchAll();

$publishedCount = (int) ($sum['published_count'] ?? 0);
$draftCount     = (int) ($sum['draft_count'] ?? 0);
$scheduledCount = (int) ($sum['scheduled_count'] ?? 0);
$totalViews     = (int) ($sum['total_views'] ?? 0);

$pageTitle  = 'Author Dashboard';
$activePage = 'dashboard';
require_once __DIR__ . '/includes/header.php';
?>

<section class="page-shell">
    <div class="container">
        <div class="dashboard-banner">
            <div class="dashboard-profile">
                <?= renderAvatar((string) $user['username'], $user['avatar'] ?? null, 'avatar-lg') ?>
                <div>
                    <h1><?= e((string) $user['username']) ?> <span class="role-badge"><?= e(ucfirst((string) $user['role'])) ?></span></h1>
                    <div class="dashboard-meta">
                        <span><?= e((string) $user['email']) ?></span>
                        <span>&bull;</span>
                        <span><?= $totalFollowers ?> <?= $totalFollowers === 1 ? 'follower' : 'followers' ?></span>
                    </div>
                </div>
            </div>
            <div class="profile-hero-actions">
                <a href="analytics.php" class="btn btn-white-outline">Analytics</a>
                <?php if (isAdmin()): ?>
                    <a href="admin/index.php" class="btn btn-white-outline">Admin Centre</a>
                <?php endif; ?>
                <a href="create_post.php" class="btn btn-primary btn-lg">+ New Post</a>
            </div>
        </div>

        <div class="stats-grid stats-grid-4">
            <div class="stat-card">
                <span class="stat-icon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg></span>
                <div><div class="stat-value"><?= $publishedCount ?></div><div class="stat-label">Published (<?= $draftCount ?> drafts · <?= $scheduledCount ?> scheduled)</div></div>
            </div>
            <div class="stat-card">
                <span class="stat-icon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg></span>
                <div><div class="stat-value"><?= $totalViews ?></div><div class="stat-label">Total Post Views</div></div>
            </div>
            <div class="stat-card">
                <span class="stat-icon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg></span>
                <div><div class="stat-value"><?= $totalLikes ?></div><div class="stat-label">Total Likes</div></div>
            </div>
            <div class="stat-card">
                <span class="stat-icon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg></span>
                <div><div class="stat-value"><?= $commentsReceived ?></div><div class="stat-label">Comments Received</div></div>
            </div>
        </div>

        <div class="panel-card" style="margin-bottom: 28px;">
            <div class="panel-header">
                <div class="filter-pills">
                    <a href="dashboard.php" class="filter-pill<?= $statusFilter === 'all' ? ' active' : '' ?>">All (<?= $publishedCount + $draftCount + $scheduledCount ?>)</a>
                    <a href="dashboard.php?status=published" class="filter-pill<?= $statusFilter === 'published' ? ' active' : '' ?>">Published (<?= $publishedCount ?>)</a>
                    <a href="dashboard.php?status=draft" class="filter-pill<?= $statusFilter === 'draft' ? ' active' : '' ?>">Drafts (<?= $draftCount ?>)</a>
                    <a href="dashboard.php?status=scheduled" class="filter-pill<?= $statusFilter === 'scheduled' ? ' active' : '' ?>">Scheduled (<?= $scheduledCount ?>)</a>
                </div>
                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                    <a href="analytics.php" class="btn btn-outline btn-sm">View Analytics</a>
                    <a href="categories.php" class="btn btn-ghost btn-sm">Categories</a>
                </div>
            </div>

            <?php if (empty($userPosts)): ?>
                <div class="empty-state" style="border:0; border-radius:0;">
                    <h3>No posts in this view</h3>
                    <p>Create a story, save it as a draft, or schedule it for a future date.</p>
                    <a href="create_post.php" class="btn btn-primary btn-sm">Write a Post</a>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Article</th>
                                <th>Status</th>
                                <th>Engagement</th>
                                <th class="text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($userPosts as $post): ?>
                                <?php
                                $hasCover = isSafeUploadPath($post['cover_image'] ?? null)
                                    && is_file(__DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $post['cover_image']));
                                ?>
                                <tr>
                                    <td>
                                        <div class="table-article-cell">
                                            <?php if ($hasCover): ?>
                                                <img src="<?= e((string) $post['cover_image']) ?>" alt="" class="table-thumb">
                                            <?php endif; ?>
                                            <div>
                                                <a href="view_post.php?id=<?= (int) $post['id'] ?>" class="table-post-title"><?= e((string) $post['title']) ?></a>
                                                <div class="table-post-snippet"><?= e(makeRichExcerpt((string) $post['content'], 80)) ?></div>
                                                <div class="table-post-submeta">
                                                    <?php if (!empty($post['category_name'])): ?>
                                                        <span class="category-pill category-pill-xs"><?= e((string) $post['category_name']) ?></span>
                                                    <?php endif; ?>
                                                    <?php if (!empty($post['is_featured'])): ?>
                                                        <span class="featured-pill-xs">Featured</span>
                                                    <?php endif; ?>
                                                    <span class="form-hint">
                                                        <?= $post['status'] === 'scheduled' && !empty($post['scheduled_at'])
                                                            ? 'Scheduled: ' . e(formatDate((string) $post['scheduled_at'], true))
                                                            : e(formatDate((string) $post['created_at'])) ?>
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td data-label="Status">
                                        <span class="status-pill status-<?= e((string) $post['status']) ?>"><?= ucfirst((string) $post['status']) ?></span>
                                    </td>
                                    <td data-label="Engagement">
                                        <div class="table-stats">
                                            <span><?= (int) $post['views'] ?> views · <?= (int) $post['like_count'] ?> likes</span>
                                            <span><?= (int) $post['comment_count'] ?> comments</span>
                                        </div>
                                    </td>
                                    <td class="text-right">
                                        <div class="table-actions">
                                            <a href="view_post.php?id=<?= (int) $post['id'] ?>" class="btn btn-ghost btn-sm">View</a>
                                            <a href="edit_post.php?id=<?= (int) $post['id'] ?>" class="btn btn-outline btn-sm">Edit</a>
                                            <a href="revisions.php?post_id=<?= (int) $post['id'] ?>" class="btn btn-ghost btn-sm">Revs</a>
                                            <form action="delete_post.php" method="POST" class="inline-form" data-confirm-delete data-post-title="<?= e((string) $post['title']) ?>">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>">
                                                <button type="submit" class="btn btn-danger-outline btn-sm">Delete</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <!-- Recent Comments Activity -->
        <div class="panel-card">
            <div class="panel-header">
                <h2>Recent Comments on Your Posts</h2>
            </div>
            <?php if (empty($recentComments)): ?>
                <div class="empty-state" style="border:0; border-radius:0;">
                    <h3>No comments yet</h3>
                    <p>When readers comment on your articles, they will appear here.</p>
                </div>
            <?php else: ?>
                <div class="notif-list">
                    <?php foreach ($recentComments as $rc): ?>
                        <div class="notif-item">
                            <div class="notif-body">
                                <p class="notif-message"><strong><?= e((string) $rc['username']) ?></strong> on <a href="view_post.php?id=<?= (int) $rc['post_id'] ?>#comment-<?= (int) $rc['id'] ?>"><?= e((string) $rc['post_title']) ?></a></p>
                                <p class="form-hint" style="margin-top:3px;"><?= e(makeExcerpt((string) $rc['comment'], 120)) ?></p>
                            </div>
                            <span class="form-hint"><?= e(formatDate((string) $rc['created_at'], true)) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
