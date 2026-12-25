<?php
/**
 * Admin — User & Role Management
 * Protects the last active administrator from demotion or suspension.
 */

$pageTitle = 'Manage Users';
$adminTab  = 'users';
require_once __DIR__ . '/_guard.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        setFlash('error', 'Invalid CSRF token.');
        redirect('users.php');
    }

    $targetId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
    $action   = postString('action');

    $uStmt = $pdo->prepare('SELECT id, username, email, role, status FROM users WHERE id = :id LIMIT 1');
    $uStmt->execute([':id' => $targetId]);
    $target = $uStmt->fetch();

    if (!$target) {
        setFlash('error', 'User not found.');
        redirect('users.php');
    }

    $isLastActiveAdmin = ($target['role'] === 'admin' && $target['status'] === 'active' && countActiveAdmins($pdo) <= 1);

    if ($action === 'change_role') {
        $newRole = postString('role');
        if (!in_array($newRole, ['admin', 'author', 'reader'], true)) {
            setFlash('error', 'Invalid role selected.');
            redirect('users.php');
        }
        if ($isLastActiveAdmin && $newRole !== 'admin') {
            setFlash('error', 'Cannot demote the last active administrator.');
            redirect('users.php');
        }
        $pdo->prepare('UPDATE users SET role = :role WHERE id = :id')
            ->execute([':role' => $newRole, ':id' => (int) $target['id']]);
        logAuditEvent($pdo, $adminUserId, 'change_user_role', 'user', (int) $target['id'], "Changed {$target['username']} role from {$target['role']} to {$newRole}");
        setFlash('success', "Updated {$target['username']}'s role to {$newRole}.");
        redirect('users.php');
    }

    if ($action === 'toggle_status') {
        $newStatus = $target['status'] === 'active' ? 'suspended' : 'active';
        if ($isLastActiveAdmin && $newStatus === 'suspended') {
            setFlash('error', 'Cannot suspend the last active administrator.');
            redirect('users.php');
        }
        $pdo->prepare('UPDATE users SET status = :status WHERE id = :id')
            ->execute([':status' => $newStatus, ':id' => (int) $target['id']]);
        logAuditEvent($pdo, $adminUserId, $newStatus === 'suspended' ? 'suspend_user' : 'reactivate_user', 'user', (int) $target['id'], "Set {$target['username']} status to {$newStatus}");
        setFlash('success', "{$target['username']} is now {$newStatus}.");
        redirect('users.php');
    }
}

$q      = trim(getString('q'));
$roleF  = getString('role');
$statF  = getString('status');

$where = ['1=1'];
$binds = [];
if ($q !== '') {
    $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
    $where[] = "(u.username LIKE :q1 ESCAPE '!' OR u.email LIKE :q2 ESCAPE '!')";
    $binds[':q1'] = $like;
    $binds[':q2'] = $like;
}
if (in_array($roleF, ['admin', 'author', 'reader'], true)) {
    $where[] = 'u.role = :role';
    $binds[':role'] = $roleF;
}
if (in_array($statF, ['active', 'suspended'], true)) {
    $where[] = 'u.status = :status';
    $binds[':status'] = $statF;
}

$sql = 'SELECT u.id, u.username, u.email, u.role, u.status, u.avatar, u.created_at, u.last_login_at,
               (SELECT COUNT(*) FROM posts WHERE user_id = u.id) AS post_count,
               (SELECT COUNT(*) FROM comments WHERE user_id = u.id) AS comment_count
        FROM users u
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY u.created_at DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($binds);
$users = $stmt->fetchAll();
?>

<div class="page-header-row">
    <div>
        <h1 class="page-heading">User &amp; Role Management</h1>
        <p class="section-subtitle">Manage accounts, roles (Admin / Author / Reader), and account status safely.</p>
    </div>
</div>

<div class="panel-card" style="padding:16px 20px; margin-bottom:20px;">
    <form action="users.php" method="GET" class="admin-filter-form">
        <input type="search" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Search username or email...">
        <select name="role" class="form-control">
            <option value="">All Roles</option>
            <option value="admin"<?= $roleF === 'admin' ? ' selected' : '' ?>>Admin</option>
            <option value="author"<?= $roleF === 'author' ? ' selected' : '' ?>>Author</option>
            <option value="reader"<?= $roleF === 'reader' ? ' selected' : '' ?>>Reader</option>
        </select>
        <select name="status" class="form-control">
            <option value="">All Statuses</option>
            <option value="active"<?= $statF === 'active' ? ' selected' : '' ?>>Active</option>
            <option value="suspended"<?= $statF === 'suspended' ? ' selected' : '' ?>>Suspended</option>
        </select>
        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
        <a href="users.php" class="btn btn-ghost btn-sm">Reset</a>
    </form>
</div>

<div class="panel-card">
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>User</th>
                    <th>Activity</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td>
                            <div class="table-article-cell">
                                <?= renderAvatar((string) $u['username'], $u['avatar'] ?? null, 'avatar-sm') ?>
                                <div>
                                    <strong><?= e((string) $u['username']) ?></strong>
                                    <div class="form-hint"><?= e((string) $u['email']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td data-label="Activity">
                            <div class="table-stats">
                                <span><?= (int) $u['post_count'] ?> posts · <?= (int) $u['comment_count'] ?> comments</span>
                                <span class="form-hint">Joined <?= e(formatDate((string) $u['created_at'])) ?></span>
                            </div>
                        </td>
                        <td data-label="Role">
                            <form action="users.php" method="POST" class="inline-form" style="gap:6px;">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="change_role">
                                <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                <select name="role" class="form-control form-control-compact" aria-label="Role for <?= e((string) $u['username']) ?>">
                                    <option value="reader"<?= $u['role'] === 'reader' ? ' selected' : '' ?>>Reader</option>
                                    <option value="author"<?= $u['role'] === 'author' ? ' selected' : '' ?>>Author</option>
                                    <option value="admin"<?= $u['role'] === 'admin' ? ' selected' : '' ?>>Admin</option>
                                </select>
                                <button type="submit" class="btn btn-outline btn-sm">Save</button>
                            </form>
                        </td>
                        <td data-label="Status">
                            <span class="status-pill status-<?= $u['status'] === 'active' ? 'published' : 'draft' ?>"><?= ucfirst((string) $u['status']) ?></span>
                        </td>
                        <td class="text-right">
                            <form
                                action="users.php"
                                method="POST"
                                class="inline-form"
                                data-confirm-delete
                                data-confirm-title="<?= $u['status'] === 'active' ? 'Suspend user account?' : 'Reactivate user account?' ?>"
                                data-confirm-body="<?= $u['status'] === 'active' ? 'This user will not be able to log in, comment, or manage content while suspended.' : 'This user will regain access according to their role.' ?>"
                                data-confirm-label="<?= $u['status'] === 'active' ? 'Suspend' : 'Reactivate' ?>"
                            >
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="toggle_status">
                                <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                <button type="submit" class="btn <?= $u['status'] === 'active' ? 'btn-danger-outline' : 'btn-outline' ?> btn-sm">
                                    <?= $u['status'] === 'active' ? 'Suspend' : 'Reactivate' ?>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
