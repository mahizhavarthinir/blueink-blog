<?php
/**
 * Notification Centre
 * Lists comments, replies, likes, followers, scheduled publish events, and moderation updates.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/platform.php';

requireAuth();

$pdo    = getDBConnection();
$userId = currentUserId();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        setFlash('error', 'Invalid or expired security token.');
        redirect('notifications.php');
    }

    $action = postString('action');
    if ($action === 'mark_all_read') {
        $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = :uid AND is_read = 0')
            ->execute([':uid' => $userId]);
        setFlash('success', 'All notifications marked as read.');
        redirect('notifications.php');
    }

    if ($action === 'mark_read') {
        $nid = filter_input(INPUT_POST, 'notification_id', FILTER_VALIDATE_INT);
        if ($nid && $nid > 0) {
            $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = :id AND user_id = :uid')
                ->execute([':id' => $nid, ':uid' => $userId]);
        }
        redirect('notifications.php');
    }

    if ($action === 'clear_read') {
        $pdo->prepare('DELETE FROM notifications WHERE user_id = :uid AND is_read = 1')
            ->execute([':uid' => $userId]);
        setFlash('success', 'Read notifications cleared.');
        redirect('notifications.php');
    }
}

$stmt = $pdo->prepare(
    'SELECT n.id, n.type, n.message, n.link_url, n.is_read, n.created_at, u.username AS actor_name, u.avatar AS actor_avatar
     FROM notifications n
     LEFT JOIN users u ON u.id = n.actor_id
     WHERE n.user_id = :uid
     ORDER BY n.created_at DESC, n.id DESC
     LIMIT 60'
);
$stmt->execute([':uid' => $userId]);
$notifications = $stmt->fetchAll();

$unread = 0;
foreach ($notifications as $n) {
    if ((int) $n['is_read'] === 0) {
        $unread++;
    }
}

$pageTitle  = 'Notifications';
$activePage = 'notifications';
require_once __DIR__ . '/includes/header.php';
?>

<section class="page-shell">
    <div class="container narrow-container">
        <div class="page-header-row">
            <div>
                <h1 class="page-heading">Notifications <span class="count-badge"><?= $unread ?></span></h1>
                <p class="section-subtitle">Updates on comments, replies, likes, followers, and moderation decisions.</p>
            </div>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <?php if ($unread > 0): ?>
                    <form action="notifications.php" method="POST" class="inline-form">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="mark_all_read">
                        <button type="submit" class="btn btn-primary btn-sm">Mark All Read</button>
                    </form>
                <?php endif; ?>
                <?php if (!empty($notifications)): ?>
                    <form action="notifications.php" method="POST" class="inline-form">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="clear_read">
                        <button type="submit" class="btn btn-outline btn-sm">Clear Read</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <div class="panel-card">
            <?php if (empty($notifications)): ?>
                <div class="empty-state" style="border:0; border-radius:0;">
                    <h3>You're all caught up</h3>
                    <p>No notifications yet. Activity on your posts, comments, and followers will show up here.</p>
                </div>
            <?php else: ?>
                <div class="notif-list">
                    <?php foreach ($notifications as $n): ?>
                        <?php $isUnread = (int) $n['is_read'] === 0; ?>
                        <div class="notif-item<?= $isUnread ? ' is-unread' : '' ?>">
                            <?= renderAvatar((string) ($n['actor_name'] ?: 'BlueInk'), $n['actor_avatar'] ?? null, 'avatar-md') ?>
                            <div class="notif-body">
                                <p class="notif-message">
                                    <?= e((string) $n['message']) ?>
                                </p>
                                <span class="form-hint">
                                    <?= e(formatDate((string) $n['created_at'], true)) ?>
                                    <?= $isUnread ? ' · <strong style="color:var(--yellow);">Unread</strong>' : '' ?>
                                </span>
                            </div>
                            <div class="notif-actions">
                                <?php if (!empty($n['link_url'])): ?>
                                    <a href="<?= e((string) $n['link_url']) ?>" class="btn btn-outline btn-sm">Open</a>
                                <?php endif; ?>
                                <?php if ($isUnread): ?>
                                    <form action="notifications.php" method="POST" class="inline-form">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="mark_read">
                                        <input type="hidden" name="notification_id" value="<?= (int) $n['id'] ?>">
                                        <button type="submit" class="btn btn-ghost btn-sm">Mark Read</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
