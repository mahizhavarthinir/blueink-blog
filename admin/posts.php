<?php
/**
 * Admin — All Posts Management
 */

$pageTitle = 'Manage Posts';
$adminTab  = 'posts';
require_once __DIR__ . '/_guard.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        setFlash('error', 'Invalid CSRF token.');
        redirect('posts.php');
    }

    $pid    = filter_input(INPUT_POST, 'post_id', FILTER_VALIDATE_INT);
    $action = postString('action');
    $pStmt  = $pdo->prepare('SELECT id, title, status, is_featured, cover_image FROM posts WHERE id = :id LIMIT 1');
    $pStmt->execute([':id' => $pid]);
    $post = $pStmt->fetch();

    if ($post) {
        if ($action === 'toggle_publish') {
            $newStatus = $post['status'] === 'published' ? 'draft' : 'published';
            $pubAt = $newStatus === 'published' ? date('Y-m-d H:i:s') : null;
            $pdo->prepare('UPDATE posts SET status = :s, published_at = COALESCE(:p, published_at), scheduled_at = NULL WHERE id = :id')
                ->execute([':s' => $newStatus, ':p' => $pubAt, ':id' => (int) $post['id']]);
            logAuditEvent($pdo, $adminUserId, 'post_' . $newStatus, 'post', (int) $post['id'], "Set \"{$post['title']}\" to {$newStatus}");
            setFlash('success', 'Post updated to ' . $newStatus . '.');
        } elseif ($action === 'toggle_featured') {
            $newFeat = (int) $post['is_featured'] === 1 ? 0 : 1;
            $pdo->prepare('UPDATE posts SET is_featured = :f WHERE id = :id')
                ->execute([':f' => $newFeat, ':id' => (int) $post['id']]);
            logAuditEvent($pdo, $adminUserId, $newFeat ? 'feature_post' : 'unfeature_post', 'post', (int) $post['id'], "Featured={$newFeat} for \"{$post['title']}\"");
            setFlash('success', $newFeat ? 'Post marked as featured.' : 'Post unfeatured.');
        } elseif ($action === 'delete') {
            $pdo->prepare('DELETE FROM posts WHERE id = :id')->execute([':id' => (int) $post['id']]);
            if (!empty($post['cover_image'])) {
                deleteUploadedFile((string) $post['cover_image']);
            }
            logAuditEvent($pdo, $adminUserId, 'admin_delete_post', 'post', (int) $post['id'], "Deleted \"{$post['title']}\"");
            setFlash('success', 'Post deleted permanently.');
        }
    }
    redirect('posts.php');
}

$q       = trim(getString('q'));
$statF   = getString('status');
$catF    = filter_input(INPUT_GET, 'category_id', FILTER_VALIDATE_INT) ?: 0;
$authorF = filter_input(INPUT_GET, 'author_id', FILTER_VALIDATE_INT) ?: 0;
$dateF   = getString('date');

$where = ['1=1'];
$binds = [];
if ($q !== '') {
    $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
    $where[] = "(p.title LIKE :q ESCAPE '!')";
    $binds[':q'] = $like;
}
if (in_array($statF, ['published', 'draft', 'scheduled'], true)) {
    $where[] = 'p.status = :status';
    $binds[':status'] = $statF;
}
if ($catF > 0) {
    $where[] = 'p.category_id = :cat';
    $binds[':cat'] = $catF;
}
if ($authorF > 0) {
    $where[] = 'p.user_id = :auth';
    $binds[':auth'] = $authorF;
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateF)) {
    $where[] = 'DATE(p.created_at) = :dt';
    $binds[':dt'] = $dateF;
}

$stmt = $pdo->prepare(
    'SELECT p.id, p.title, p.status, p.is_featured, p.views, p.scheduled_at, p.created_at,
            u.username, c.name AS category_name,
            (SELECT COUNT(*) FROM comments WHERE post_id = p.id) AS comment_count
     FROM posts p
     INNER JOIN users u ON u.id = p.user_id
     LEFT JOIN categories c ON c.id = p.category_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY p.created_at DESC'
);
$stmt->execute($binds);
$posts = $stmt->fetchAll();

$categories = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();
$authors    = $pdo->query('SELECT id, username FROM users ORDER BY username ASC')->fetchAll();
?>

<div class="page-header-row">
    <div>
        <h1 class="page-heading">Post Management</h1>
        <p class="section-subtitle">Publish, unpublish, feature, edit, or delete articles across all authors.</p>
    </div>
    <a href="../create_post.php" class="btn btn-primary btn-sm">+ Create Post</a>
</div>

<div class="panel-card" style="padding:16px 20px; margin-bottom:20px;">
    <form action="posts.php" method="GET" class="admin-filter-form">
        <input type="search" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Search title...">
        <select name="status" class="form-control">
            <option value="">All Statuses</option>
            <option value="published"<?= $statF === 'published' ? ' selected' : '' ?>>Published</option>
            <option value="draft"<?= $statF === 'draft' ? ' selected' : '' ?>>Draft</option>
            <option value="scheduled"<?= $statF === 'scheduled' ? ' selected' : '' ?>>Scheduled</option>
        </select>
        <select name="category_id" class="form-control">
            <option value="">All Categories</option>
            <?php foreach ($categories as $c): ?>
                <option value="<?= (int) $c['id'] ?>"<?= $catF === (int) $c['id'] ? ' selected' : '' ?>><?= e((string) $c['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="author_id" class="form-control">
            <option value="">All Authors</option>
            <?php foreach ($authors as $a): ?>
                <option value="<?= (int) $a['id'] ?>"<?= $authorF === (int) $a['id'] ? ' selected' : '' ?>><?= e((string) $a['username']) ?></option>
            <?php endforeach; ?>
        </select>
        <input type="date" name="date" class="form-control" value="<?= e($dateF) ?>">
        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
    </form>
</div>

<div class="panel-card">
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr><th>Post</th><th>Author</th><th>Status</th><th>Views/Cmts</th><th class="text-right">Actions</th></tr>
            </thead>
            <tbody>
                <?php if (empty($posts)): ?>
                    <tr><td colspan="5" style="text-align:center; padding:26px;" class="form-hint">No posts matched your filters.</td></tr>
                <?php else: ?>
                    <?php foreach ($posts as $p): ?>
                        <tr>
                            <td>
                                <a href="../view_post.php?id=<?= (int) $p['id'] ?>" class="table-post-title"><?= e((string) $p['title']) ?></a>
                                <div class="table-post-submeta">
                                    <?php if (!empty($p['category_name'])): ?><span class="category-pill category-pill-xs"><?= e((string) $p['category_name']) ?></span><?php endif; ?>
                                    <?php if (!empty($p['is_featured'])): ?><span class="featured-pill-xs">Featured</span><?php endif; ?>
                                </div>
                            </td>
                            <td><?= e((string) $p['username']) ?></td>
                            <td>
                                <span class="status-pill status-<?= e((string) $p['status']) ?>"><?= ucfirst((string) $p['status']) ?></span>
                                <?php if ($p['status'] === 'scheduled' && !empty($p['scheduled_at'])): ?>
                                    <div class="form-hint"><?= e(formatDate((string) $p['scheduled_at'], true)) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= (int) $p['views'] ?> / <?= (int) $p['comment_count'] ?></td>
                            <td class="text-right">
                                <div class="table-actions">
                                    <a href="../edit_post.php?id=<?= (int) $p['id'] ?>" class="btn btn-outline btn-sm">Edit</a>
                                    <form action="posts.php" method="POST" class="inline-form">
                                        <?= csrfField() ?><input type="hidden" name="post_id" value="<?= (int) $p['id'] ?>"><input type="hidden" name="action" value="toggle_publish">
                                        <button type="submit" class="btn btn-ghost btn-sm"><?= $p['status'] === 'published' ? 'Unpublish' : 'Publish' ?></button>
                                    </form>
                                    <form action="posts.php" method="POST" class="inline-form">
                                        <?= csrfField() ?><input type="hidden" name="post_id" value="<?= (int) $p['id'] ?>"><input type="hidden" name="action" value="toggle_featured">
                                        <button type="submit" class="btn btn-ghost btn-sm"><?= !empty($p['is_featured']) ? 'Unfeature' : 'Feature' ?></button>
                                    </form>
                                    <form action="posts.php" method="POST" class="inline-form" data-confirm-delete data-post-title="<?= e((string) $p['title']) ?>">
                                        <?= csrfField() ?><input type="hidden" name="post_id" value="<?= (int) $p['id'] ?>"><input type="hidden" name="action" value="delete">
                                        <button type="submit" class="btn btn-danger-outline btn-sm">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
