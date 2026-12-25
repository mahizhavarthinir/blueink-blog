<?php
/**
 * Comment Action Handler (POST-only)
 * Handles nested replies, edit own comment, delete own comment,
 * and moderation (post author OR admin). Includes rate limiting & notifications.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/platform.php';

requireActiveAccount('index.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    setFlash('error', 'Invalid comment request method.');
    redirect('index.php');
}

$pdo    = getDBConnection();
syncSessionUser($pdo);
$userId = currentUserId();

$postId    = filter_input(INPUT_POST, 'post_id', FILTER_VALIDATE_INT);
$returnUrl = ($postId && $postId > 0) ? 'view_post.php?id=' . $postId . '#comments' : 'index.php';

if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    setFlash('error', 'Your session expired or the request was invalid. Please try again.');
    redirect($returnUrl);
}

if (!$postId || $postId <= 0) {
    setFlash('error', 'Invalid blog post.');
    redirect('index.php');
}

$action = postString('action');

$postStmt = $pdo->prepare('SELECT id, user_id, title, status FROM posts WHERE id = :id LIMIT 1');
$postStmt->execute([':id' => $postId]);
$post = $postStmt->fetch();

if (!$post) {
    setFlash('error', 'The blog post could not be found.');
    redirect('index.php');
}

$isPostOwner = (int) $post['user_id'] === $userId;
$adminUser   = isAdmin();

if ($post['status'] !== 'published' && !$isPostOwner && !$adminUser) {
    http_response_code(403);
    setFlash('error', 'You cannot interact with comments on an unpublished post.');
    redirect('index.php');
}

if ($action === 'reply') {
    if (getSetting($pdo, 'allow_comments', '1') !== '1' && !$adminUser) {
        setFlash('warning', 'Comments are currently disabled by the administrator.');
        redirect($returnUrl);
    }

    if (!checkRateLimit($pdo, 'comment', (string) $userId, 10, 60)) {
        setFlash('error', 'You are posting comments too quickly. Please wait a minute.');
        redirect($returnUrl);
    }

    $parentId  = filter_input(INPUT_POST, 'parent_id', FILTER_VALIDATE_INT);
    $replyText = trim(normalizeNewlines(postString('comment')));

    if (!$parentId || $parentId <= 0) {
        setFlash('error', 'Invalid parent comment.');
        redirect($returnUrl);
    }

    $parentStmt = $pdo->prepare("SELECT id, user_id FROM comments WHERE id = :id AND post_id = :post_id AND status = 'visible' LIMIT 1");
    $parentStmt->execute([':id' => $parentId, ':post_id' => $postId]);
    $parent = $parentStmt->fetch();
    if (!$parent) {
        setFlash('error', 'The comment you tried to reply to is no longer available.');
        redirect($returnUrl);
    }

    if ($replyText === '' || textLength($replyText) < 2) {
        setFlash('error', 'Reply must be at least 2 characters long.');
        redirect('view_post.php?id=' . $postId . '#comment-' . $parentId);
    }

    if (textLength($replyText) > 2000) {
        setFlash('error', 'Reply must be 2,000 characters or fewer.');
        redirect('view_post.php?id=' . $postId . '#comment-' . $parentId);
    }

    $insertStmt = $pdo->prepare(
        'INSERT INTO comments (post_id, user_id, parent_id, comment)
         VALUES (:post_id, :user_id, :parent_id, :comment)'
    );
    $insertStmt->execute([
        ':post_id'   => $postId,
        ':user_id'   => $userId,
        ':parent_id' => $parentId,
        ':comment'   => $replyText,
    ]);

    $newId = (int) $pdo->lastInsertId();
    $actor = $_SESSION['username'] ?? 'Someone';

    createNotification(
        $pdo,
        (int) $parent['user_id'],
        $userId,
        'comment_reply',
        $actor . ' replied to your comment on "' . $post['title'] . '".',
        'view_post.php?id=' . $postId . '#comment-' . $newId,
        'comment',
        $newId
    );

    if ((int) $post['user_id'] !== (int) $parent['user_id']) {
        createNotification(
            $pdo,
            (int) $post['user_id'],
            $userId,
            'post_comment',
            $actor . ' commented on your post "' . $post['title'] . '".',
            'view_post.php?id=' . $postId . '#comment-' . $newId,
            'comment',
            $newId
        );
    }

    setFlash('success', 'Your reply has been posted.');
    redirect('view_post.php?id=' . $postId . '#comment-' . $newId);
}

if ($action === 'edit') {
    $commentId   = filter_input(INPUT_POST, 'comment_id', FILTER_VALIDATE_INT);
    $commentText = trim(normalizeNewlines(postString('comment')));

    if (!$commentId || $commentId <= 0) {
        setFlash('error', 'Invalid comment.');
        redirect($returnUrl);
    }

    $stmt = $pdo->prepare('SELECT id, user_id FROM comments WHERE id = :id AND post_id = :post_id LIMIT 1');
    $stmt->execute([':id' => $commentId, ':post_id' => $postId]);
    $comment = $stmt->fetch();

    if (!$comment) {
        setFlash('error', 'Comment not found.');
        redirect($returnUrl);
    }

    if ((int) $comment['user_id'] !== $userId && !$adminUser) {
        http_response_code(403);
        setFlash('error', 'You can only edit your own comments.');
        redirect($returnUrl);
    }

    if ($commentText === '' || textLength($commentText) < 2) {
        setFlash('error', 'Comment must be at least 2 characters long.');
        redirect('view_post.php?id=' . $postId . '#comment-' . $commentId);
    }

    if (textLength($commentText) > 2000) {
        setFlash('error', 'Comment must be 2,000 characters or fewer.');
        redirect('view_post.php?id=' . $postId . '#comment-' . $commentId);
    }

    $updateStmt = $pdo->prepare(
        'UPDATE comments SET comment = :comment, updated_at = CURRENT_TIMESTAMP WHERE id = :id AND post_id = :post_id'
    );
    $updateStmt->execute([
        ':comment' => $commentText,
        ':id'      => $commentId,
        ':post_id' => $postId,
    ]);

    setFlash('success', 'Your comment has been updated.');
    redirect('view_post.php?id=' . $postId . '#comment-' . $commentId);
}

if ($action === 'delete') {
    $commentId = filter_input(INPUT_POST, 'comment_id', FILTER_VALIDATE_INT);

    if (!$commentId || $commentId <= 0) {
        setFlash('error', 'Invalid comment.');
        redirect($returnUrl);
    }

    $stmt = $pdo->prepare('SELECT id, user_id FROM comments WHERE id = :id AND post_id = :post_id LIMIT 1');
    $stmt->execute([':id' => $commentId, ':post_id' => $postId]);
    $comment = $stmt->fetch();

    if (!$comment) {
        setFlash('error', 'Comment not found.');
        redirect($returnUrl);
    }

    $isCommentOwner = (int) $comment['user_id'] === $userId;

    if (!$isCommentOwner && !$isPostOwner && !$adminUser) {
        http_response_code(403);
        setFlash('error', 'You do not have permission to delete this comment.');
        redirect($returnUrl);
    }

    $deleteStmt = $pdo->prepare('DELETE FROM comments WHERE id = :id AND post_id = :post_id');
    $deleteStmt->execute([':id' => $commentId, ':post_id' => $postId]);

    if ($adminUser && !$isCommentOwner) {
        logAuditEvent($pdo, $userId, 'delete_comment', 'comment', $commentId, 'Deleted on post #' . $postId);
    }

    setFlash('success', $isCommentOwner ? 'Your comment has been deleted.' : 'Comment removed by moderator.');
    redirect($returnUrl);
}

setFlash('error', 'Unsupported comment action.');
redirect($returnUrl);
