<?php
/**
 * Draft Autosave JSON Endpoint (POST-only)
 * Protects against stale overwrites using client_updated_at check,
 * verifies ownership & role, and saves sanitized content.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/platform.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

if (!isLoggedIn()) {
    jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401);
}

$pdo = getDBConnection();
syncSessionUser($pdo);

if (!canAuthor()) {
    jsonResponse(['ok' => false, 'error' => 'Author or admin role required.'], 403);
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    jsonResponse(['ok' => false, 'error' => 'Invalid CSRF token.'], 403);
}

$userId   = currentUserId();
$postId   = filter_input(INPUT_POST, 'post_id', FILTER_VALIDATE_INT);
$title    = trim(postString('title'));
$content  = sanitizeRichHtml(postString('content'));
$excerpt  = trim(postString('excerpt'));
$clientTs = postString('client_updated_at');

if (textLength($title) < 3 && textLength(htmlToPlainText($content)) < 5) {
    jsonResponse(['ok' => false, 'skipped' => true, 'message' => 'Nothing to autosave yet.']);
}

if ($title === '') {
    $title = 'Untitled Draft';
}
if (textLength($title) > 200) {
    $title = textSubstr($title, 0, 200);
}
if (textLength($excerpt) > 500) {
    $excerpt = textSubstr($excerpt, 0, 500);
}

// Existing post update
if ($postId && $postId > 0) {
    $stmt = $pdo->prepare('SELECT id, user_id, status, updated_at FROM posts WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $postId]);
    $post = $stmt->fetch();

    if (!$post) {
        jsonResponse(['ok' => false, 'error' => 'Post not found.'], 404);
    }

    if ((int) $post['user_id'] !== $userId && !isAdmin()) {
        jsonResponse(['ok' => false, 'error' => 'Forbidden.'], 403);
    }

    // Do not auto-overwrite published posts silently — only draft or scheduled posts!
    if ($post['status'] === 'published') {
        jsonResponse(['ok' => true, 'skipped' => true, 'message' => 'Published post — click Save to update.']);
    }

    // Guard against stale tab overwriting newer DB version
    $serverTime = strtotime((string) $post['updated_at']);
    $clientTime = $clientTs !== '' ? strtotime($clientTs) : false;
    if ($clientTime !== false && $serverTime !== false && $serverTime > $clientTime) {
        jsonResponse([
            'ok'        => false,
            'stale'     => true,
            'error'     => 'A newer version exists on the server. Refresh before saving.',
            'updated_at' => (string) $post['updated_at'],
        ], 409);
    }

    $upd = $pdo->prepare(
        'UPDATE posts SET title = :title, content = :content, excerpt = :excerpt, updated_at = CURRENT_TIMESTAMP
         WHERE id = :id'
    );
    $upd->execute([
        ':title'   => $title,
        ':content' => $content,
        ':excerpt' => $excerpt !== '' ? $excerpt : null,
        ':id'      => $postId,
    ]);

    $fresh = $pdo->prepare('SELECT updated_at FROM posts WHERE id = :id LIMIT 1');
    $fresh->execute([':id' => $postId]);
    $newTs = (string) $fresh->fetchColumn();

    jsonResponse([
        'ok'         => true,
        'post_id'    => $postId,
        'updated_at' => $newTs,
        'saved_at'   => date('g:i:s A'),
    ]);
}

// First autosave creates a new draft post
$slug = generateUniquePostSlug($pdo, $title);
$ins = $pdo->prepare(
    "INSERT INTO posts (user_id, title, slug, content, excerpt, status, is_featured)
     VALUES (:uid, :title, :slug, :content, :excerpt, 'draft', 0)"
);
$ins->execute([
    ':uid'     => $userId,
    ':title'   => $title,
    ':slug'    => $slug,
    ':content' => $content,
    ':excerpt' => $excerpt !== '' ? $excerpt : null,
]);
$newId = (int) $pdo->lastInsertId();

$fresh = $pdo->prepare('SELECT updated_at FROM posts WHERE id = :id LIMIT 1');
$fresh->execute([':id' => $newId]);
$newTs = (string) $fresh->fetchColumn();

jsonResponse([
    'ok'         => true,
    'post_id'    => $newId,
    'updated_at' => $newTs,
    'saved_at'   => date('g:i:s A'),
]);
