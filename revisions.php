<?php
/**
 * Post Revision History, Preview & Explicit Restore
 * Only the post author or an administrator may view or restore revisions.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/platform.php';

$pdo    = getDBConnection();
syncSessionUser($pdo);
requireRole(['author', 'admin']);
$userId = currentUserId();

$postId = filter_input(INPUT_GET, 'post_id', FILTER_VALIDATE_INT)
    ?: filter_input(INPUT_POST, 'post_id', FILTER_VALIDATE_INT);

if (!$postId || $postId <= 0) {
    setFlash('error', 'Invalid post.');
    redirect('dashboard.php');
}

$pStmt = $pdo->prepare('SELECT id, user_id, title, excerpt, content, updated_at FROM posts WHERE id = :id LIMIT 1');
$pStmt->execute([':id' => $postId]);
$post = $pStmt->fetch();

if (!$post) {
    http_response_code(404);
    setFlash('error', 'Post not found.');
    redirect('dashboard.php');
}

if ((int) $post['user_id'] !== $userId && !isAdmin()) {
    http_response_code(403);
    setFlash('error', 'You do not have permission to view revisions for this post.');
    redirect('dashboard.php');
}

// Explicit revision restore (POST + CSRF)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        setFlash('error', 'Invalid or expired security token.');
        redirect('revisions.php?post_id=' . $postId);
    }

    $revId = filter_input(INPUT_POST, 'revision_id', FILTER_VALIDATE_INT);
    $rStmt = $pdo->prepare('SELECT id, title, excerpt, content FROM post_revisions WHERE id = :rid AND post_id = :pid LIMIT 1');
    $rStmt->execute([':rid' => $revId, ':pid' => $postId]);
    $rev = $rStmt->fetch();

    if (!$rev) {
        setFlash('error', 'Revision not found.');
        redirect('revisions.php?post_id=' . $postId);
    }

    $pdo->beginTransaction();
    try {
        // Backup current version as a revision before restoring!
        $pdo->prepare(
            'INSERT INTO post_revisions (post_id, editor_id, title, excerpt, content)
             VALUES (:pid, :eid, :title, :excerpt, :content)'
        )->execute([
            ':pid'     => $postId,
            ':eid'     => $userId,
            ':title'   => (string) $post['title'],
            ':excerpt' => $post['excerpt'],
            ':content' => (string) $post['content'],
        ]);

        $pdo->prepare(
            'UPDATE posts SET title = :title, excerpt = :excerpt, content = :content, updated_at = CURRENT_TIMESTAMP
             WHERE id = :pid'
        )->execute([
            ':title'   => (string) $rev['title'],
            ':excerpt' => $rev['excerpt'],
            ':content' => (string) $rev['content'],
            ':pid'     => $postId,
        ]);

        if (isAdmin()) {
            logAuditEvent($pdo, $userId, 'restore_revision', 'post', $postId, 'Restored revision #' . $revId);
        }

        $pdo->commit();
        setFlash('success', 'Revision #' . $revId . ' restored! Your previous version was saved as a backup revision.');
        redirect('edit_post.php?id=' . $postId);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

$revsStmt = $pdo->prepare(
    'SELECT r.id, r.title, r.excerpt, r.content, r.created_at, u.username AS editor_name
     FROM post_revisions r
     LEFT JOIN users u ON u.id = r.editor_id
     WHERE r.post_id = :pid
     ORDER BY r.created_at DESC, r.id DESC'
);
$revsStmt->execute([':pid' => $postId]);
$revisions = $revsStmt->fetchAll();

$previewId = filter_input(INPUT_GET, 'preview', FILTER_VALIDATE_INT);
$previewRev = null;
if ($previewId) {
    foreach ($revisions as $r) {
        if ((int) $r['id'] === $previewId) {
            $previewRev = $r;
            break;
        }
    }
}

$pageTitle = 'Revision History';
$activePage = 'dashboard';
require_once __DIR__ . '/includes/header.php';
?>

<section class="page-shell">
    <div class="container">
        <a href="edit_post.php?id=<?= $postId ?>" class="breadcrumb">&larr; Back to Editor</a>

        <div class="page-header-row">
            <div>
                <h1 class="page-heading">Revision History</h1>
                <p class="section-subtitle">Saved snapshots for &ldquo;<?= e((string) $post['title']) ?>&rdquo;</p>
            </div>
            <a href="view_post.php?id=<?= $postId ?>" class="btn btn-outline btn-sm">View Live Post</a>
        </div>

        <div class="categories-layout">
            <div class="panel-card">
                <div class="panel-header">
                    <h2>Saved Revisions <span class="count-badge"><?= count($revisions) ?></span></h2>
                </div>
                <?php if (empty($revisions)): ?>
                    <div class="empty-state" style="border:0; border-radius:0;">
                        <h3>No revisions yet</h3>
                        <p>Every time you update a published article, its previous version is safely recorded here.</p>
                    </div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Revision</th>
                                    <th>Saved By</th>
                                    <th>Date</th>
                                    <th class="text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($revisions as $rev): ?>
                                    <tr>
                                        <td>
                                            <strong>#<?= (int) $rev['id'] ?> — <?= e((string) $rev['title']) ?></strong>
                                            <div class="table-post-snippet"><?= e(makeRichExcerpt((string) $rev['content'], 80)) ?></div>
                                        </td>
                                        <td data-label="Saved By"><?= e((string) ($rev['editor_name'] ?: 'System')) ?></td>
                                        <td data-label="Date"><?= e(formatDate((string) $rev['created_at'], true)) ?></td>
                                        <td class="text-right">
                                            <div class="table-actions">
                                                <a href="revisions.php?post_id=<?= $postId ?>&preview=<?= (int) $rev['id'] ?>" class="btn btn-outline btn-sm">Preview</a>
                                                <form
                                                    action="revisions.php"
                                                    method="POST"
                                                    class="inline-form"
                                                    data-confirm-delete
                                                    data-confirm-title="Restore revision #<?= (int) $rev['id'] ?>?"
                                                    data-confirm-body="Your current post version will be backed up as a new revision, and this older snapshot will become active."
                                                    data-confirm-label="Yes, Restore"
                                                >
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="post_id" value="<?= $postId ?>">
                                                    <input type="hidden" name="revision_id" value="<?= (int) $rev['id'] ?>">
                                                    <button type="submit" class="btn btn-primary btn-sm">Restore</button>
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

            <aside class="editor-card sidebar-form-card">
                <?php if ($previewRev): ?>
                    <span class="preview-banner">Previewing Revision #<?= (int) $previewRev['id'] ?></span>
                    <h2 style="font-size:1.3rem; margin-bottom:10px;"><?= e((string) $previewRev['title']) ?></h2>
                    <p class="form-hint" style="margin-bottom:14px;">Saved <?= e(formatDate((string) $previewRev['created_at'], true)) ?></p>
                    <div class="article-body" style="font-size:0.93rem;">
                        <?= renderArticleContent((string) $previewRev['content']) ?>
                    </div>
                <?php else: ?>
                    <h2 style="font-size:1.15rem; margin-bottom:8px;">Current Version</h2>
                    <p class="form-hint" style="margin-bottom:12px;">Last updated <?= e(formatDate((string) $post['updated_at'], true)) ?></p>
                    <p style="font-size:0.9rem; color:var(--muted);">Select <strong>Preview</strong> on any revision to inspect its content before restoring.</p>
                <?php endif; ?>
            </aside>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
