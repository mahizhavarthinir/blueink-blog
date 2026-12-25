<?php
/**
 * Admin — Append-Only Audit / Activity Logs
 */

$pageTitle = 'Audit Log';
$adminTab  = 'audit';
require_once __DIR__ . '/_guard.php';

$q      = trim(getString('q'));
$action = trim(getString('action'));
$where  = ['1=1'];
$binds  = [];

if ($q !== '') {
    $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
    $where[] = "(a.details LIKE :q1 ESCAPE '!' OR u.username LIKE :q2 ESCAPE '!')";
    $binds[':q1'] = $like;
    $binds[':q2'] = $like;
}
if ($action !== '') {
    $where[] = 'a.action = :action';
    $binds[':action'] = $action;
}

$stmt = $pdo->prepare(
    'SELECT a.*, u.username
     FROM audit_logs a
     LEFT JOIN users u ON u.id = a.admin_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY a.created_at DESC, a.id DESC
     LIMIT 150'
);
$stmt->execute($binds);
$logs = $stmt->fetchAll();

$distinctActions = $pdo->query('SELECT DISTINCT action FROM audit_logs ORDER BY action ASC')->fetchAll(PDO::FETCH_COLUMN);
?>

<div class="page-header-row">
    <div>
        <h1 class="page-heading">Audit &amp; Activity Log</h1>
        <p class="section-subtitle">Read-only record of administrative actions, role changes, moderation, and settings updates.</p>
    </div>
</div>

<div class="panel-card" style="padding:16px 20px; margin-bottom:20px;">
    <form action="audit_logs.php" method="GET" class="admin-filter-form">
        <input type="search" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Search details or actor...">
        <select name="action" class="form-control">
            <option value="">All Actions</option>
            <?php foreach ($distinctActions as $act): ?>
                <option value="<?= e((string) $act) ?>"<?= $action === $act ? ' selected' : '' ?>><?= e((string) $act) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
        <a href="audit_logs.php" class="btn btn-ghost btn-sm">Reset</a>
    </form>
</div>

<div class="panel-card">
    <?php if (empty($logs)): ?>
        <div class="empty-state" style="border:0; border-radius:0;">
            <h3>No audit entries</h3>
            <p>Administrative actions will automatically be recorded here.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Action</th><th>Admin</th><th>Target</th><th>Details</th><th>Timestamp</th></tr></thead>
                <tbody>
                    <?php foreach ($logs as $lg): ?>
                        <tr>
                            <td><code><?= e((string) $lg['action']) ?></code></td>
                            <td><?= e((string) ($lg['username'] ?: 'System')) ?></td>
                            <td class="form-hint"><?= e((string) ($lg['target_type'] ?? '')) ?> <?= $lg['target_id'] ? '#' . (int) $lg['target_id'] : '' ?></td>
                            <td><?= e((string) ($lg['details'] ?? '')) ?></td>
                            <td class="form-hint"><?= e(formatDate((string) $lg['created_at'], true)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
