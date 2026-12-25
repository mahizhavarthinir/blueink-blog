<?php
/**
 * Shared Admin Guard & Navigation Shell
 * Enforces strict server-side 'admin' role & active account on every admin page.
 */

require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/platform.php';

$pdo = getDBConnection();
if (isLoggedIn()) {
    syncSessionUser($pdo);
}

requireRole(['admin'], '../');

$adminUserId = currentUserId();
$navPrefix   = '../';
$activePage  = 'admin';
$adminTab    = $adminTab ?? 'overview';

$pendingReportsCount = (int) $pdo->query("SELECT COUNT(*) FROM reports WHERE status = 'pending'")->fetchColumn();

require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="admin-shell container">
    <aside class="admin-sidebar" aria-label="Admin Control Centre">
        <div class="admin-sidebar-title">Admin Centre</div>
        <nav class="admin-nav">
            <a href="index.php" class="admin-nav-link<?= $adminTab === 'overview' ? ' active' : '' ?>">Overview</a>
            <a href="users.php" class="admin-nav-link<?= $adminTab === 'users' ? ' active' : '' ?>">Users &amp; Roles</a>
            <a href="posts.php" class="admin-nav-link<?= $adminTab === 'posts' ? ' active' : '' ?>">Posts</a>
            <a href="comments.php" class="admin-nav-link<?= $adminTab === 'comments' ? ' active' : '' ?>">Comments</a>
            <a href="reports.php" class="admin-nav-link<?= $adminTab === 'reports' ? ' active' : '' ?>">
                Reports
                <?php if ($pendingReportsCount > 0): ?>
                    <span class="admin-badge"><?= $pendingReportsCount ?></span>
                <?php endif; ?>
            </a>
            <a href="taxonomies.php" class="admin-nav-link<?= $adminTab === 'taxonomies' ? ' active' : '' ?>">Categories &amp; Tags</a>
            <a href="../analytics.php?scope=all" class="admin-nav-link">Platform Analytics</a>
            <a href="newsletter.php" class="admin-nav-link<?= $adminTab === 'newsletter' ? ' active' : '' ?>">Newsletter</a>
            <a href="audit_logs.php" class="admin-nav-link<?= $adminTab === 'audit' ? ' active' : '' ?>">Audit Log</a>
            <a href="settings.php" class="admin-nav-link<?= $adminTab === 'settings' ? ' active' : '' ?>">Settings</a>
        </nav>
    </aside>
    <div class="admin-content">
