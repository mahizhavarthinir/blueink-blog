<?php
/**
 * Author Analytics Page (Real Database Data Only)
 * Authors see ONLY their own content analytics.
 * Admins may toggle ?scope=all for platform-wide analytics.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/platform.php';

$pdo = getDBConnection();
syncSessionUser($pdo);
requireRole(['author', 'admin']);

$userId = currentUserId();
$scope  = (isAdmin() && getString('scope') === 'all') ? 'all' : 'mine';
$isAll  = ($scope === 'all');

// Date range filter
$range = getString('range');
if (!in_array($range, ['7d', '30d', '90d', 'year', 'custom'], true)) {
    $range = '30d';
}

$today = date('Y-m-d');
if ($range === '7d') {
    $startDate = date('Y-m-d', strtotime('-6 days'));
    $endDate   = $today;
} elseif ($range === '90d') {
    $startDate = date('Y-m-d', strtotime('-89 days'));
    $endDate   = $today;
} elseif ($range === 'year') {
    $startDate = date('Y-01-01');
    $endDate   = $today;
} elseif ($range === 'custom') {
    $isValidDate = static function (string $d): bool {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m)) {
            return false;
        }
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    };
    $cs = getString('start');
    $ce = getString('end');
    $startDate = $isValidDate($cs) ? $cs : date('Y-m-d', strtotime('-29 days'));
    $endDate   = $isValidDate($ce) ? $ce : $today;
    if ($startDate > $endDate) {
        [$startDate, $endDate] = [$endDate, $startDate];
    }
} else {
    $startDate = date('Y-m-d', strtotime('-29 days'));
    $endDate   = $today;
}

$startDt = $startDate . ' 00:00:00';
$endDt   = $endDate . ' 23:59:59';

// Helper queries scoped by author or platform-wide
if ($isAll) {
    $vStmt = $pdo->prepare(
        'SELECT stat_date AS d, SUM(views) AS cnt
         FROM post_daily_stats
         WHERE stat_date BETWEEN :s AND :e
         GROUP BY stat_date'
    );
    $vStmt->execute([':s' => $startDate, ':e' => $endDate]);

    $lStmt = $pdo->prepare(
        'SELECT DATE(created_at) AS d, COUNT(*) AS cnt
         FROM post_likes
         WHERE created_at BETWEEN :s AND :e
         GROUP BY DATE(created_at)'
    );
    $lStmt->execute([':s' => $startDt, ':e' => $endDt]);

    $cStmt = $pdo->prepare(
        'SELECT DATE(created_at) AS d, COUNT(*) AS cnt
         FROM comments
         WHERE created_at BETWEEN :s AND :e
         GROUP BY DATE(created_at)'
    );
    $cStmt->execute([':s' => $startDt, ':e' => $endDt]);

    $fStmt = $pdo->prepare(
        'SELECT DATE(created_at) AS d, COUNT(*) AS cnt
         FROM user_follows
         WHERE created_at BETWEEN :s AND :e
         GROUP BY DATE(created_at)'
    );
    $fStmt->execute([':s' => $startDt, ':e' => $endDt]);

    $topStmt = $pdo->query(
        'SELECT id, title, status, views, likes, comments, username
         FROM (
             SELECT p.id, p.title, p.status, p.views,
                    (SELECT COUNT(*) FROM post_likes pl WHERE pl.post_id = p.id) AS likes,
                    (SELECT COUNT(*) FROM comments cm WHERE cm.post_id = p.id) AS comments,
                    u.username
             FROM posts p
             INNER JOIN users u ON u.id = p.user_id
         ) AS top_posts
         ORDER BY (top_posts.views + top_posts.likes * 3 + top_posts.comments * 5) DESC, top_posts.views DESC
         LIMIT 10'
    );
    $topPosts = $topStmt->fetchAll();
} else {
    $vStmt = $pdo->prepare(
        'SELECT ds.stat_date AS d, SUM(ds.views) AS cnt
         FROM post_daily_stats ds
         INNER JOIN posts p ON p.id = ds.post_id
         WHERE p.user_id = :uid AND ds.stat_date BETWEEN :s AND :e
         GROUP BY ds.stat_date'
    );
    $vStmt->execute([':uid' => $userId, ':s' => $startDate, ':e' => $endDate]);

    $lStmt = $pdo->prepare(
        'SELECT DATE(pl.created_at) AS d, COUNT(*) AS cnt
         FROM post_likes pl
         INNER JOIN posts p ON p.id = pl.post_id
         WHERE p.user_id = :uid AND pl.created_at BETWEEN :s AND :e
         GROUP BY DATE(pl.created_at)'
    );
    $lStmt->execute([':uid' => $userId, ':s' => $startDt, ':e' => $endDt]);

    $cStmt = $pdo->prepare(
        'SELECT DATE(cm.created_at) AS d, COUNT(*) AS cnt
         FROM comments cm
         INNER JOIN posts p ON p.id = cm.post_id
         WHERE p.user_id = :uid AND cm.created_at BETWEEN :s AND :e
         GROUP BY DATE(cm.created_at)'
    );
    $cStmt->execute([':uid' => $userId, ':s' => $startDt, ':e' => $endDt]);

    $fStmt = $pdo->prepare(
        'SELECT DATE(created_at) AS d, COUNT(*) AS cnt
         FROM user_follows
         WHERE author_id = :uid AND created_at BETWEEN :s AND :e
         GROUP BY DATE(created_at)'
    );
    $fStmt->execute([':uid' => $userId, ':s' => $startDt, ':e' => $endDt]);

    $topStmt = $pdo->prepare(
        'SELECT id, title, status, views, likes, comments, username
         FROM (
             SELECT p.id, p.title, p.status, p.views,
                    (SELECT COUNT(*) FROM post_likes pl WHERE pl.post_id = p.id) AS likes,
                    (SELECT COUNT(*) FROM comments cm WHERE cm.post_id = p.id) AS comments,
                    u.username
             FROM posts p
             INNER JOIN users u ON u.id = p.user_id
             WHERE p.user_id = :uid
         ) AS top_posts
         ORDER BY (top_posts.views + top_posts.likes * 3 + top_posts.comments * 5) DESC, top_posts.views DESC
         LIMIT 10'
    );
    $topStmt->execute([':uid' => $userId]);
    $topPosts = $topStmt->fetchAll();
}

$mapRows = static function (PDOStatement $stmt): array {
    $out = [];
    foreach ($stmt->fetchAll() as $row) {
        $out[(string) $row['d']] = (int) $row['cnt'];
    }
    return $out;
};

$viewsSeries    = fillDateSeries($startDate, $endDate, $mapRows($vStmt));
$likesSeries    = fillDateSeries($startDate, $endDate, $mapRows($lStmt));
$commentsSeries = fillDateSeries($startDate, $endDate, $mapRows($cStmt));
$followsSeries  = fillDateSeries($startDate, $endDate, $mapRows($fStmt));

$periodViews    = array_sum($viewsSeries);
$periodLikes    = array_sum($likesSeries);
$periodComments = array_sum($commentsSeries);
$periodFollows  = array_sum($followsSeries);

$pageTitle  = $isAll ? 'Platform Analytics' : 'Author Analytics';
$activePage = $isAll ? 'admin' : 'dashboard';
require_once __DIR__ . '/includes/header.php';
?>

<section class="page-shell">
    <div class="container">
        <div class="page-header-row">
            <div>
                <h1 class="page-heading"><?= $isAll ? 'Platform Analytics' : 'My Analytics' ?></h1>
                <p class="section-subtitle">
                    Real database activity from <strong><?= e($startDate) ?></strong> to <strong><?= e($endDate) ?></strong>.
                    Views are deduplicated per browser session per post (no IP fingerprinting).
                </p>
            </div>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <?php if (isAdmin()): ?>
                    <a href="analytics.php?scope=<?= $isAll ? 'mine' : 'all' ?>&range=<?= e($range) ?>" class="btn btn-outline btn-sm">
                        <?= $isAll ? 'Switch to My Posts' : 'View Platform-Wide' ?>
                    </a>
                <?php endif; ?>
                <a href="dashboard.php" class="btn btn-ghost btn-sm">&larr; Dashboard</a>
            </div>
        </div>

        <!-- Date Range Filter Bar -->
        <div class="panel-card" style="padding:18px 22px; margin-bottom:26px;">
            <form action="analytics.php" method="GET" class="analytics-filter-bar">
                <?php if ($isAll): ?><input type="hidden" name="scope" value="all"><?php endif; ?>
                <div class="filter-pills">
                    <?php foreach (['7d' => 'Last 7 days', '30d' => 'Last 30 days', '90d' => 'Last 90 days', 'year' => 'This year'] as $k => $lbl): ?>
                        <a href="analytics.php?<?= $isAll ? 'scope=all&' : '' ?>range=<?= $k ?>" class="filter-pill<?= $range === $k ? ' active' : '' ?>"><?= $lbl ?></a>
                    <?php endforeach; ?>
                </div>
                <div class="custom-range-inputs">
                    <input type="hidden" name="range" value="custom">
                    <input type="date" name="start" class="form-control" value="<?= e($startDate) ?>" aria-label="Start date">
                    <span class="form-hint">to</span>
                    <input type="date" name="end" class="form-control" value="<?= e($endDate) ?>" aria-label="End date">
                    <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                </div>
            </form>
        </div>

        <!-- Period Summary -->
        <div class="stats-grid stats-grid-4">
            <div class="stat-card"><div><div class="stat-value"><?= $periodViews ?></div><div class="stat-label">Views in Period</div></div></div>
            <div class="stat-card"><div><div class="stat-value"><?= $periodLikes ?></div><div class="stat-label">Likes in Period</div></div></div>
            <div class="stat-card"><div><div class="stat-value"><?= $periodComments ?></div><div class="stat-label">Comments in Period</div></div></div>
            <div class="stat-card"><div><div class="stat-value"><?= $periodFollows ?></div><div class="stat-label">New Followers</div></div></div>
        </div>

        <!-- Responsive SVG Charts -->
        <div class="charts-grid">
            <div class="panel-card chart-card">
                <div class="panel-header"><h2>Views Over Time</h2></div>
                <div class="chart-wrap"><?= renderSvgTrendChart($viewsSeries, 'Views over time') ?></div>
            </div>
            <div class="panel-card chart-card">
                <div class="panel-header"><h2>Likes Over Time</h2></div>
                <div class="chart-wrap"><?= renderSvgTrendChart($likesSeries, 'Likes over time') ?></div>
            </div>
            <div class="panel-card chart-card">
                <div class="panel-header"><h2>Comments Over Time</h2></div>
                <div class="chart-wrap"><?= renderSvgTrendChart($commentsSeries, 'Comments over time') ?></div>
            </div>
            <div class="panel-card chart-card">
                <div class="panel-header"><h2>Follower Growth</h2></div>
                <div class="chart-wrap"><?= renderSvgTrendChart($followsSeries, 'Follower growth') ?></div>
            </div>
        </div>

        <!-- Top-Performing Posts Table -->
        <div class="panel-card" style="margin-top:26px;">
            <div class="panel-header"><h2>Top-Performing Posts</h2></div>
            <?php if (empty($topPosts)): ?>
                <div class="empty-state" style="border:0; border-radius:0;">
                    <h3>No post analytics yet</h3>
                    <p>Publish your first article to start tracking views, likes, and comments.</p>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Post</th>
                                <?php if ($isAll): ?><th>Author</th><?php endif; ?>
                                <th>Status</th>
                                <th>Views</th>
                                <th>Likes</th>
                                <th>Comments</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($topPosts as $tp): ?>
                                <tr>
                                    <td><a href="view_post.php?id=<?= (int) $tp['id'] ?>" class="table-post-title"><?= e((string) $tp['title']) ?></a></td>
                                    <?php if ($isAll): ?><td><?= e((string) $tp['username']) ?></td><?php endif; ?>
                                    <td><span class="status-pill status-<?= e((string) $tp['status']) ?>"><?= ucfirst((string) $tp['status']) ?></span></td>
                                    <td><?= (int) $tp['views'] ?></td>
                                    <td><?= (int) $tp['likes'] ?></td>
                                    <td><?= (int) $tp['comments'] ?></td>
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
