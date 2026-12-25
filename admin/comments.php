<?php
/**
 * Admin — Comment Moderation (hide / restore / delete while preserving nested replies)
 */

$pageTitle = 'Manage Comments';
$adminTab  = 'comments';
require_once __DIR__ . '/_guard.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        setFlash('error', 'Invalid CSRF token.');
        redirect('comments.php');
    }

    $cid    = filter_input(INPUT_POST, 'comment_id', FILTER_VALIDATE_INT);
    $action = postString('action');
    $cStmt  = $pdo->prepare('SELECT id, post_id, status FROM comments WHERE id = :id LIMIT 1');
    $cStmt->execute([':id' => $cid]);
    $cmt = $cStmt->fetch();

    if ($cmt) {
        if ($action === 'hide' || $action === 'restore') {
            $newStatus = $action === 'hide' ? 'hidden' : 'visible';
            $pdo->prepare('UPDATE comments SET status = :s, moderated_by = :aid WHERE id = :id')
                ->execute([':s' => $newStatus, ':aid' => $adminUserId, ':id' => (int) $cmt['id']]);
            logAuditEvent($pdo, $adminUserId, $action . '_comment', 'comment', (int) $cmt['id'], 'On post #' . $cmt['post_id']);
            setFlash('success', 'Comment ' . ($newStatus === 'hidden' ? 'hidden from public view.' : 'restored.'));
        } elseif ($action === 'delete') {
            $pdo->prepare('DELETE FROM comments WHERE id = :id')->execute([':id' => (int) $cmt['id']]);
            logAuditEvent($pdo, $adminUserId, 'delete_comment', 'comment', (int) $cmt['id'], 'Deleted on post #' . $cmt['post_id']);
            setFlash('success', 'Comment deleted.');
        }
    }
    redirect('comments.php');
}

$q     = trim(getString('q'));
$statF = getString('status');
$where = ['1=1'];
$binds = [];
if ($q !== '') {
    $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
    $where[] = "(c.comment LIKE :q1 ESCAPE '!' OR u.username LIKE :q2 ESCAPE '!' OR p.title LIKE :q3 ESCAPE '!')";
    $binds[':q1'] = $like;
    $binds[':q2'] = $like;
    $binds[':q3'] = $like;
}
if (in_array($statF, ['visible', 'hidden'], true)) {
    $where[] = 'c.status = :status';
    $binds[':status'] = $statF;
}

$stmt = $pdo->prepare(
    "SELECT c.id, c.post_id, c.parent_id, c.comment, c.status, c.created_at,
            u.username, p.title AS post_title,
            (SELECT COUNT(*) FROM reports r WHERE r.target_type = 'comment' AND r.target_id = c.id AND r.status = 'pending') AS open_reports
     FROM comments c
     INNER JOIN users u ON u.id = c.user_id
     INNER JOIN posts p ON p.id = c.post_id
     WHERE " . implode(' AND ', $where) . '
     ORDER BY c.created_at DESC LIMIT 100'
);
$stmt->execute($binds);
$comments = $stmt->fetchAll();
?>

<div class="page-header-row">
    <div>
        <h1 class="page-heading">Comment Moderation</h1>
        <p class="section-subtitle">Hide, restore, or delete comments while keeping nested reply threads intact.</p>
    </div>
</div>

<div class="panel-card" style="padding:16px 20px; margin-bottom:20px;">
    <form action="comments.php" method="GET" class="admin-filter-form">
        <input type="search" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Search comment, author, or post...">
        <select name="status" class="form-control">
            <option value="">All Statuses</option>
            <option value="visible"<?= $statF === 'visible' ? ' selected' : '' ?>>Visible</option>
            <option value="hidden"<?= $statF === 'hidden' ? ' selected' : '' ?>>Hidden</option>
        </select>
        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
    </form>
</div>

<div class="panel-card">
    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th>Comment</th><th>Post</th><th>Status</th><th class="text-right">Actions</th></tr></thead>
            <tbody>
                <?php if (empty($comments)): ?>
                    <tr><td colspan="4" style="text-align:center; padding:26px;" class="form-hint">No comments found.</td></tr>
                <?php else: ?>
                    <?php foreach ($comments as $c): ?>
                        <tr>
                            <td>
                                <strong><?= e((string) $c['username']) ?></strong>
                                <?= $c['parent_id'] ? '<span class="form-hint"> (reply)</span>' : '' ?>
                                <?php if ((int) $c['open_reports'] > 0): ?><span class="admin-badge"><?= (int) $c['open_reports'] ?> report(s)</span><?php endif; ?>
                                <div class="table-post-snippet"><?= e((string) $c['comment']) ?></div>
                            </td>
                            <td><a href="../view_post.php?id=<?= (int) $c['post_id'] ?>#comment-<?= (int) $c['id'] ?>" class="table-post-title"><?= e((string) $c['post_title']) ?></a></td>
                            <td><span class="status-pill status-<?= $c['status'] === 'visible' ? 'published' : 'draft' ?>"><?= ucfirst((string) $c['status']) ?></span></td>
                            <td class="text-right">
                                <div class="table-actions">
                                    <form action="comments.php" method="POST" class="inline-form">
                                        <?= csrfField() ?><input type="hidden" name="comment_id" value="<?= (int) $c['id'] ?>">
                                        <input type="hidden" name="action" value="<?= $c['status'] === 'visible' ? 'hide' : 'restore' ?>">
                                        <button type="submit" class="btn btn-outline btn-sm"><?= $c['status'] === 'visible' ? 'Hide' : 'Restore' ?></button>
                                    </form>
                                    <form action="comments.php" method="POST" class="inline-form" data-confirm-delete data-confirm-title="Delete comment?" data-confirm-body="This comment and any nested replies beneath it will be permanently deleted." data-confirm-label="Delete">
                                        <?= csrfField() ?><input type="hidden" name="comment_id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="action" value="delete">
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
