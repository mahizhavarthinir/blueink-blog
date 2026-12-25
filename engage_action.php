<?php
/**
 * Social Engagement & Reporting Endpoint (POST-only)
 * Supports both JSON AJAX (fetch with Accept: application/json) and standard form redirects.
 *
 * Actions: toggle_like | toggle_bookmark | toggle_follow | reading_progress | clear_history | report
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/platform.php';

$wantsJson = stripos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false
    || postString('response_mode') === 'json';

$fail = static function (string $message, int $code = 400, string $redirectTo = 'index.php') use ($wantsJson): void {
    if ($wantsJson) {
        jsonResponse(['ok' => false, 'error' => $message], $code);
    }
    setFlash('error', $message);
    redirect($redirectTo);
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $fail('Invalid request method.', 405, 'index.php');
}

if (!isLoggedIn()) {
    $fail('Please log in to continue.', 401, 'login.php');
}

$pdo = getDBConnection();
syncSessionUser($pdo);

if (isSuspended()) {
    $fail('Your account is currently suspended.', 403, 'index.php');
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    $fail('Invalid or expired security token. Please refresh and try again.', 403, 'index.php');
}

$userId = currentUserId();
$action = postString('action');
$returnUrl = postString('return_url');
$decodedReturn = rawurldecode($returnUrl);
if (
    $returnUrl === ''
    || !preg_match('#^[a-zA-Z0-9_./?=&%-]+$#', $returnUrl)
    || strpos($returnUrl, '//') !== false
    || strpos($returnUrl, '..') !== false
    || strpos($returnUrl, '/') === 0
    || strpos($decodedReturn, '//') !== false
    || strpos($decodedReturn, '..') !== false
    || strpos($decodedReturn, '/') === 0
    || strpos($decodedReturn, '\\') !== false
    || strpos($decodedReturn, ':') !== false
) {
    $returnUrl = 'index.php';
}

/* ---------- 1. Toggle Like ---------- */
if ($action === 'toggle_like') {
    $postId = filter_input(INPUT_POST, 'post_id', FILTER_VALIDATE_INT);
    if (!$postId || $postId <= 0) {
        $fail('Invalid post.', 400, $returnUrl);
    }

    if (!checkRateLimit($pdo, 'like', (string) $userId, 40, 60)) {
        $fail('You are liking posts too quickly. Please wait a moment.', 429, $returnUrl);
    }

    $postStmt = $pdo->prepare("SELECT id, user_id, title FROM posts WHERE id = :id AND status = 'published' LIMIT 1");
    $postStmt->execute([':id' => $postId]);
    $post = $postStmt->fetch();
    if (!$post) {
        $fail('Published post not found.', 404, 'index.php');
    }

    $exists = $pdo->prepare('SELECT 1 FROM post_likes WHERE post_id = :pid AND user_id = :uid LIMIT 1');
    $exists->execute([':pid' => $postId, ':uid' => $userId]);

    if ($exists->fetchColumn()) {
        $pdo->prepare('DELETE FROM post_likes WHERE post_id = :pid AND user_id = :uid')
            ->execute([':pid' => $postId, ':uid' => $userId]);
        $liked = false;
    } else {
        $pdo->prepare('INSERT IGNORE INTO post_likes (post_id, user_id) VALUES (:pid, :uid)')
            ->execute([':pid' => $postId, ':uid' => $userId]);
        $liked = true;

        createNotification(
            $pdo,
            (int) $post['user_id'],
            $userId,
            'post_like',
            ($_SESSION['username'] ?? 'Someone') . ' liked your post "' . $post['title'] . '".',
            'view_post.php?id=' . $postId,
            'post',
            $postId
        );
    }

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM post_likes WHERE post_id = :pid');
    $countStmt->execute([':pid' => $postId]);
    $likeCount = (int) $countStmt->fetchColumn();

    if ($wantsJson) {
        jsonResponse(['ok' => true, 'liked' => $liked, 'count' => $likeCount]);
    }
    redirect('view_post.php?id=' . $postId);
}

/* ---------- 2. Toggle Bookmark ---------- */
if ($action === 'toggle_bookmark') {
    $postId = filter_input(INPUT_POST, 'post_id', FILTER_VALIDATE_INT);
    if (!$postId || $postId <= 0) {
        $fail('Invalid post.', 400, $returnUrl);
    }

    $postStmt = $pdo->prepare("SELECT id FROM posts WHERE id = :id AND status = 'published' LIMIT 1");
    $postStmt->execute([':id' => $postId]);
    if (!$postStmt->fetchColumn()) {
        $fail('Published post not found.', 404, 'index.php');
    }

    $exists = $pdo->prepare('SELECT 1 FROM bookmarks WHERE post_id = :pid AND user_id = :uid LIMIT 1');
    $exists->execute([':pid' => $postId, ':uid' => $userId]);

    if ($exists->fetchColumn()) {
        $pdo->prepare('DELETE FROM bookmarks WHERE post_id = :pid AND user_id = :uid')
            ->execute([':pid' => $postId, ':uid' => $userId]);
        $bookmarked = false;
        $msg = 'Removed from your reading list.';
    } else {
        $pdo->prepare('INSERT IGNORE INTO bookmarks (post_id, user_id) VALUES (:pid, :uid)')
            ->execute([':pid' => $postId, ':uid' => $userId]);
        $bookmarked = true;
        $msg = 'Saved to your reading list.';
    }

    if ($wantsJson) {
        jsonResponse(['ok' => true, 'bookmarked' => $bookmarked, 'message' => $msg]);
    }
    setFlash('success', $msg);
    redirect($returnUrl);
}

/* ---------- 3. Toggle Follow Author ---------- */
if ($action === 'toggle_follow') {
    $authorId = filter_input(INPUT_POST, 'author_id', FILTER_VALIDATE_INT);
    if (!$authorId || $authorId <= 0) {
        $fail('Invalid author.', 400, $returnUrl);
    }

    if ($authorId === $userId) {
        $fail('You cannot follow yourself.', 400, $returnUrl);
    }

    $authorStmt = $pdo->prepare("SELECT id, username FROM users WHERE id = :id AND status = 'active' LIMIT 1");
    $authorStmt->execute([':id' => $authorId]);
    $author = $authorStmt->fetch();
    if (!$author) {
        $fail('Author not found.', 404, $returnUrl);
    }

    $exists = $pdo->prepare('SELECT 1 FROM user_follows WHERE follower_id = :fid AND author_id = :aid LIMIT 1');
    $exists->execute([':fid' => $userId, ':aid' => $authorId]);

    if ($exists->fetchColumn()) {
        $pdo->prepare('DELETE FROM user_follows WHERE follower_id = :fid AND author_id = :aid')
            ->execute([':fid' => $userId, ':aid' => $authorId]);
        $following = false;
        $msg = 'Unfollowed ' . $author['username'] . '.';
    } else {
        $pdo->prepare('INSERT IGNORE INTO user_follows (follower_id, author_id) VALUES (:fid, :aid)')
            ->execute([':fid' => $userId, ':aid' => $authorId]);
        $following = true;
        $msg = 'Now following ' . $author['username'] . '.';

        createNotification(
            $pdo,
            $authorId,
            $userId,
            'new_follower',
            ($_SESSION['username'] ?? 'Someone') . ' started following you.',
            'profile.php',
            'user',
            $userId
        );
    }

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM user_follows WHERE author_id = :aid');
    $countStmt->execute([':aid' => $authorId]);
    $followers = (int) $countStmt->fetchColumn();

    if ($wantsJson) {
        jsonResponse(['ok' => true, 'following' => $following, 'followers' => $followers, 'message' => $msg]);
    }
    setFlash('success', $msg);
    redirect($returnUrl);
}

/* ---------- 4. Update Reading Progress ---------- */
if ($action === 'reading_progress') {
    $postId   = filter_input(INPUT_POST, 'post_id', FILTER_VALIDATE_INT);
    $progress = filter_input(INPUT_POST, 'progress', FILTER_VALIDATE_INT);
    $progress = max(0, min(100, (int) ($progress ?? 0)));

    if (!$postId || $postId <= 0) {
        jsonResponse(['ok' => false, 'error' => 'Invalid post.'], 400);
    }

    $exists = $pdo->prepare("SELECT 1 FROM posts WHERE id = :id AND status = 'published' LIMIT 1");
    $exists->execute([':id' => $postId]);
    if ($exists->fetchColumn()) {
        $pdo->prepare(
            'INSERT INTO reading_history (user_id, post_id, progress_percent, last_read_at)
             VALUES (:uid, :pid, :prog, NOW())
             ON DUPLICATE KEY UPDATE progress_percent = GREATEST(progress_percent, :prog2), last_read_at = NOW()'
        )->execute([':uid' => $userId, ':pid' => $postId, ':prog' => $progress, ':prog2' => $progress]);
    }

    jsonResponse(['ok' => true, 'progress' => $progress]);
}

/* ---------- 5. Clear Own Reading History ---------- */
if ($action === 'clear_history') {
    $pdo->prepare('DELETE FROM reading_history WHERE user_id = :uid')->execute([':uid' => $userId]);
    setFlash('success', 'Your reading history has been cleared.');
    redirect('reading_list.php#history');
}

/* ---------- 6. Submit Moderation Report ---------- */
if ($action === 'report') {
    $targetType = postString('target_type');
    $targetId   = filter_input(INPUT_POST, 'target_id', FILTER_VALIDATE_INT);
    $reason     = postString('reason');
    $details    = trim(normalizeNewlines(postString('details')));

    $allowedReasons = ['spam', 'harassment', 'inappropriate', 'misinformation', 'other'];
    if (!in_array($targetType, ['post', 'comment'], true) || !$targetId || $targetId <= 0 || !in_array($reason, $allowedReasons, true)) {
        $fail('Please select a valid report reason.', 400, $returnUrl);
    }

    if (textLength($details) > 1000) {
        $fail('Report details must be 1,000 characters or fewer.', 400, $returnUrl);
    }

    if (!checkRateLimit($pdo, 'report', (string) $userId, 6, 600)) {
        $fail('Too many reports submitted recently. Please wait before submitting another.', 429, $returnUrl);
    }

    // Verify target exists
    if ($targetType === 'post') {
        $tCheck = $pdo->prepare("SELECT id FROM posts WHERE id = :id AND status = 'published' LIMIT 1");
    } else {
        $tCheck = $pdo->prepare('SELECT id FROM comments WHERE id = :id LIMIT 1');
    }
    $tCheck->execute([':id' => $targetId]);
    if (!$tCheck->fetchColumn()) {
        $fail('The reported item could not be found.', 404, $returnUrl);
    }

    // Prevent duplicate pending report by same user for same target
    $dup = $pdo->prepare(
        "SELECT id FROM reports
         WHERE reporter_id = :rid AND target_type = :ttype AND target_id = :tid AND status = 'pending'
         LIMIT 1"
    );
    $dup->execute([':rid' => $userId, ':ttype' => $targetType, ':tid' => $targetId]);
    if ($dup->fetchColumn()) {
        $fail('You already have a pending report for this content.', 409, $returnUrl);
    }

    $ins = $pdo->prepare(
        'INSERT INTO reports (reporter_id, target_type, target_id, reason, details)
         VALUES (:rid, :ttype, :tid, :reason, :details)'
    );
    $ins->execute([
        ':rid'     => $userId,
        ':ttype'   => $targetType,
        ':tid'     => $targetId,
        ':reason'  => $reason,
        ':details' => $details !== '' ? $details : null,
    ]);

    // Optional auto-hide threshold from platform settings
    $threshold = (int) getSetting($pdo, 'auto_hide_reported_threshold', '0');
    if ($targetType === 'comment' && $threshold > 0) {
        $rc = $pdo->prepare("SELECT COUNT(*) FROM reports WHERE target_type = 'comment' AND target_id = :tid AND status = 'pending'");
        $rc->execute([':tid' => $targetId]);
        if ((int) $rc->fetchColumn() >= $threshold) {
            $pdo->prepare("UPDATE comments SET status = 'hidden' WHERE id = :id")->execute([':id' => $targetId]);
        }
    }

    setFlash('success', 'Thank you. Your report has been submitted to the moderation team.');
    redirect($returnUrl);
}

$fail('Unsupported action.', 400, $returnUrl);
