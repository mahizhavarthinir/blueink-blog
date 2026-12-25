<?php
/**
 * Admin Control Centre — Overview Dashboard
 */

$pageTitle = 'Admin Overview';
$adminTab  = 'overview';
require_once __DIR__ . '/_guard.php';

$kpis = $pdo->query(
    "SELECT
        (SELECT COUNT(*) FROM users) AS total_users,
        (SELECT COUNT(*) FROM users WHERE status = 'active') AS active_users,
        (SELECT COUNT(*) FROM users WHERE status = 'suspended') AS suspended_users,
        (SELECT COUNT(*) FROM posts WHERE status = 'published') AS published_posts,
        (SELECT COUNT(*) FROM posts WHERE status = 'draft') AS draft_posts,
        (SELECT COUNT(*) FROM posts WHERE status = 'scheduled') AS scheduled_posts,
        (SELECT COUNT(*) FROM comments) AS total_comments,
        (SELECT COUNT(*) FROM categories) AS total_categories,
        (SELECT COUNT(*) FROM tags) AS total_tags,
        (SELECT COALESCE(SUM(views), 0) FROM posts) AS total_views,
        (SELECT COUNT(*) FROM post_likes) AS total_likes,
        (SELECT COUNT(*) FROM bookmarks) AS total_bookmarks,
        (SELECT COUNT(*) FROM reports WHERE status = 'pending') AS pending_reports,
        (SELECT COUNT(*) FROM newsletter_subscribers WHERE status = 'subscribed') AS subscribers"
)->fetch() ?: [];

// 30-day platform activity (daily views)
$startDate = date('Y-m-d', strtotime('-29 days'));
$endDate   = date('Y-m-d');
$chartStmt = $pdo->prepare(
    'SELECT stat_date AS d, SUM(views) AS cnt
     FROM post_daily_stats
     WHERE stat_date BETWEEN :s AND :e
     GROUP BY stat_date'
);
$chartStmt->execute([':s' => $startDate, ':e' => $endDate]);
$rawViews = [];
foreach ($chartStmt->fetchAll() as $row) {
    $rawViews[(string) $row['d']] = (int) $row['cnt'];
}
$viewsSeries = fillDateSeries($startDate, $endDate, $rawViews);

$recentUsers = $pdo->query('SELECT id, username, email, role, status, created_at FROM users ORDER BY created_at DESC LIMIT 5')->fetchAll();
$recentPosts = $pdo->query(
    'SELECT p.id, p.title, p.status, p.created_at, u.username
     FROM posts p INNER JOIN users u ON u.id = p.user_id
     ORDER BY p.created_at DESC LIMIT 5'
)->fetchAll();
$recentLogs = $pdo->query(
    'SELECT a.action, a.target_type, a.target_id, a.details, a.created_at, u.username
     FROM audit_logs a LEFT JOIN users u ON u.id = a.admin_id
     ORDER BY a.created_at DESC LIMIT 6'
)->fetchAll();
?>

<div class="page-header-row">
    <div>
        <h1 class="page-heading">Platform Overview</h1>
        <p class="section-subtitle">Real-time health, content metrics, and moderation activity across BlueInk Blog.</p>
    </div>
    <a href="../analytics.php?scope=all" class="btn btn-primary btn-sm">Full Analytics &rarr;</a>
</div>

<div class="stats-grid stats-grid-4" style="margin-bottom:20px;">
    <div class="stat-card"><div><div class="stat-value"><?= (int) ($kpis['total_users'] ?? 0) ?></div><div class="stat-label">Users (<?= (int) ($kpis['active_users'] ?? 0) ?> active · <?= (int) ($kpis['suspended_users'] ?? 0) ?> suspended)</div></div></div>
    <div class="stat-card"><div><div class="stat-value"><?= (int) ($kpis['published_posts'] ?? 0) ?></div><div class="stat-label">Published (<?= (int) ($kpis['draft_posts'] ?? 0) ?> drafts · <?= (int) ($kpis['scheduled_posts'] ?? 0) ?> sched.)</div></div></div>
    <div class="stat-card"><div><div class="stat-value"><?= (int) ($kpis['total_views'] ?? 0) ?></div><div class="stat-label">Total Post Views</div></div></div>
    <div class="stat-card"><div><div class="stat-value"><?= (int) ($kpis['pending_reports'] ?? 0) ?></div><div class="stat-label">Pending Reports</div></div></div>
</div>

<div class="stats-grid stats-grid-4" style="margin-bottom:26px;">
    <div class="stat-card"><div><div class="stat-value"><?= (int) ($kpis['total_comments'] ?? 0) ?></div><div class="stat-label">Comments</div></div></div>
    <div class="stat-card"><div><div class="stat-value"><?= (int) ($kpis['total_likes'] ?? 0) ?> / <?= (int) ($kpis['total_bookmarks'] ?? 0) ?></div><div class="stat-label">Likes / Bookmarks</div></div></div>
    <div class="stat-card"><div><div class="stat-value"><?= (int) ($kpis['total_categories'] ?? 0) ?> / <?= (int) ($kpis['total_tags'] ?? 0) ?></div><div class="stat-label">Categories / Tags</div></div></div>
    <div class="stat-card"><div><div class="stat-value"><?= (int) ($kpis['subscribers'] ?? 0) ?></div><div class="stat-label">Newsletter Subscribers</div></div></div>
</div>

<div class="panel-card" style="margin-bottom:26px;">
    <div class="panel-header"><h2>Platform Views — Last 30 Days</h2></div>
    <div class="chart-wrap"><?= renderSvgTrendChart($viewsSeries, 'Platform views last 30 days') ?></div>
</div>

<div class="admin-two-col">
    <div class="panel-card">
        <div class="panel-header"><h2>Recent Registrations</h2><a href="users.php" class="btn btn-ghost btn-sm">All Users</a></div>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>User</th><th>Role</th><th>Status</th></tr></thead>
                <tbody>
                    <?php foreach ($recentUsers as $ru): ?>
                        <tr>
                            <td><strong><?= e((string) $ru['username']) ?></strong><div class="form-hint"><?= e((string) $ru['email']) ?></div></td>
                            <td><span class="role-badge"><?= e((string) $ru['role']) ?></span></td>
                            <td><span class="status-pill status-<?= $ru['status'] === 'active' ? 'published' : 'draft' ?>"><?= e((string) $ru['status']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="panel-card">
        <div class="panel-header"><h2>Recent Posts</h2><a href="posts.php" class="btn btn-ghost btn-sm">All Posts</a></div>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Title</th><th>Author</th><th>Status</th></tr></thead>
                <tbody>
                    <?php if (empty($recentPosts)): ?>
                        <tr><td colspan="3" class="form-hint" style="text-align:center; padding:22px;">No posts yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recentPosts as $rp): ?>
                            <tr>
                                <td><a href="../view_post.php?id=<?= (int) $rp['id'] ?>" class="table-post-title"><?= e((string) $rp['title']) ?></a></td>
                                <td><?= e((string) $rp['username']) ?></td>
                                <td><span class="status-pill status-<?= e((string) $rp['status']) ?>"><?= ucfirst((string) $rp['status']) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="panel-card" style="margin-top:26px;">
    <div class="panel-header"><h2>Recent Moderation &amp; Admin Activity</h2><a href="audit_logs.php" class="btn btn-ghost btn-sm">Full Log</a></div>
    <?php if (empty($recentLogs)): ?>
        <div style="padding:24px; text-align:center;" class="form-hint">No administrative actions recorded yet.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Action</th><th>Actor</th><th>Details</th><th>Date</th></tr></thead>
                <tbody>
                    <?php foreach ($recentLogs as $lg): ?>
                        <tr>
                            <td><code><?= e((string) $lg['action']) ?></code></td>
                            <td><?= e((string) ($lg['username'] ?: 'System')) ?></td>
                            <td><?= e((string) ($lg['details'] ?: ($lg['target_type'] . ' #' . $lg['target_id']))) ?></td>
                            <td class="form-hint"><?= e(formatDate((string) $lg['created_at'], true)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
