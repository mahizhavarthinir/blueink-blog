<?php
/**
 * Scheduled Publishing Worker (CLI / Windows Task Scheduler)
 *
 * Publishes eligible posts where status = 'scheduled' AND scheduled_at <= NOW().
 * Safe to run repeatedly every minute or 5 minutes (idempotent & transactional).
 *
 * Usage:
 *   C:\xampp\php\php.exe C:\xampp\htdocs\blog_platform\scripts\publish_scheduled.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: CLI execution only.');
}

require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/platform.php';

$pdo = getDBConnection();
$publishedCount = 0;

$pdo->beginTransaction();
try {
    $select = $pdo->query(
        "SELECT id, user_id, title
         FROM posts
         WHERE status = 'scheduled'
           AND scheduled_at IS NOT NULL
           AND scheduled_at <= NOW()
         FOR UPDATE"
    );
    $duePosts = $select->fetchAll();

    $update = $pdo->prepare(
        "UPDATE posts
         SET status = 'published',
             published_at = COALESCE(scheduled_at, NOW()),
             scheduled_at = NULL,
             updated_at = CURRENT_TIMESTAMP
         WHERE id = :id AND status = 'scheduled'"
    );

    $followerStmt = $pdo->prepare('SELECT follower_id FROM user_follows WHERE author_id = :aid');

    foreach ($duePosts as $post) {
        $postId = (int) $post['id'];
        $authorId = (int) $post['user_id'];
        $update->execute([':id' => $postId]);

        if ($update->rowCount() > 0) {
            $publishedCount++;

            // Notify author
            createNotification(
                $pdo,
                $authorId,
                null,
                'post_published',
                'Your scheduled post "' . $post['title'] . '" is now live.',
                'view_post.php?id=' . $postId,
                'post',
                $postId
            );

            // Notify followers once per post (deduplicated)
            $followerStmt->execute([':aid' => $authorId]);
            foreach ($followerStmt->fetchAll(PDO::FETCH_COLUMN) as $followerId) {
                createNotification(
                    $pdo,
                    (int) $followerId,
                    $authorId,
                    'followed_post',
                    'New article published: "' . $post['title'] . '"',
                    'view_post.php?id=' . $postId,
                    'post',
                    $postId
                );
            }

            logAuditEvent($pdo, null, 'scheduled_publish', 'post', $postId, 'Auto-published "' . $post['title'] . '"');
        }
    }

    $pdo->commit();
    fwrite(STDOUT, '[' . date('Y-m-d H:i:s') . "] Published {$publishedCount} scheduled post(s).\n");
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, '[' . date('Y-m-d H:i:s') . '] Error: ' . $e->getMessage() . "\n");
    exit(1);
}
