<?php
/**
 * Delete Blog Post Handler
 * Strictly POST-only, requires authentication, CSRF validation, and author ownership.
 * Comments associated with the deleted post are removed automatically via ON DELETE CASCADE.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/platform.php';

$pdo = getDBConnection();
syncSessionUser($pdo);
requireRole(['author', 'admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    $pageTitle = 'Method Not Allowed';
    require_once __DIR__ . '/includes/header.php';
    ?>
    <section class="page-shell">
        <div class="container">
            <div class="status-card">
                <span class="status-code">405 Method Not Allowed</span>
                <h1>Invalid delete request</h1>
                <p>For security reasons, blog posts can only be deleted using a verified form submission.</p>
                <div class="status-actions">
                    <a href="dashboard.php" class="btn btn-primary">Back to Dashboard</a>
                </div>
            </div>
        </div>
    </section>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    setFlash('error', 'Invalid or expired security token. Please try deleting the post again.');
    redirect('dashboard.php');
}

$postId = filter_input(INPUT_POST, 'post_id', FILTER_VALIDATE_INT);
if (!$postId || $postId <= 0) {
    setFlash('error', 'Invalid blog post selected.');
    redirect('dashboard.php');
}

$userId = currentUserId();

// Verify post exists and belongs to the authenticated user (or admin)
$stmt = $pdo->prepare('SELECT id, user_id, title, cover_image FROM posts WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $postId]);
$post = $stmt->fetch();

if (!$post) {
    setFlash('error', 'That blog post no longer exists.');
    redirect('dashboard.php');
}

if ((int) $post['user_id'] !== $userId && !isAdmin()) {
    http_response_code(403);
    $pageTitle = 'Access Denied';
    require_once __DIR__ . '/includes/header.php';
    ?>
    <section class="page-shell">
        <div class="container">
            <div class="status-card">
                <span class="status-code">403 Forbidden</span>
                <h1>You cannot delete this post</h1>
                <p>Only the original author is allowed to delete this article.</p>
                <div class="status-actions">
                    <a href="view_post.php?id=<?= (int) $post['id'] ?>" class="btn btn-outline">View Article</a>
                    <a href="dashboard.php" class="btn btn-primary">Back to Dashboard</a>
                </div>
            </div>
        </div>
    </section>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

$deleteStmt = $pdo->prepare('DELETE FROM posts WHERE id = :id');
$deleteStmt->execute([':id' => $postId]);

if (isAdmin() && (int) $post['user_id'] !== $userId) {
    logAuditEvent($pdo, $userId, 'admin_delete_post', 'post', $postId, 'Deleted post "' . $post['title'] . '"');
}

// Clean up cover image file from disk
if (!empty($post['cover_image'])) {
    deleteUploadedFile((string) $post['cover_image']);
}

$returnTo = postString('return_url');
if ($returnTo !== '' && preg_match('#^(admin/)?[a-zA-Z0-9_.-]+\.php$#', $returnTo)) {
    setFlash('success', 'Post "' . $post['title'] . '" has been deleted.');
    redirect($returnTo);
}

setFlash('success', 'Post "' . $post['title'] . '" has been deleted.');
redirect('dashboard.php');
