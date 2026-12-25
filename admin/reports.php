<?php
/**
 * Admin — Reports & Moderation Queue
 */

$pageTitle = 'Reports & Moderation';
$adminTab  = 'reports';
require_once __DIR__ . '/_guard.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        setFlash('error', 'Invalid CSRF token.');
        redirect('reports.php');
    }

    $rid    = filter_input(INPUT_POST, 'report_id', FILTER_VALIDATE_INT);
    $status = postString('decision');
    $notes  = trim(postString('resolution_notes'));

    if (!in_array($status, ['resolved', 'dismissed'], true)) {
        setFlash('error', 'Invalid moderation decision.');
        redirect('reports.php');
    }

    $rStmt = $pdo->prepare('SELECT * FROM reports WHERE id = :id LIMIT 1');
    $rStmt->execute([':id' => $rid]);
    $report = $rStmt->fetch();

    if ($report) {
        $pdo->prepare(
            'UPDATE reports SET status = :s, reviewed_by = :aid, resolution_notes = :n, reviewed_at = NOW() WHERE id = :id'
        )->execute([
            ':s'   => $status,
            ':aid' => $adminUserId,
            ':n'   => $notes !== '' ? substr($notes, 0, 500) : null,
            ':id'  => (int) $report['id'],
        ]);

        createNotification(
            $pdo,
            (int) $report['reporter_id'],
            $adminUserId,
            'report_update',
            "Your report on {$report['target_type']} #{$report['target_id']} has been marked {$status}." . ($notes !== '' ? " Note: {$notes}" : ''),
            'notifications.php',
            'report',
            (int) $report['id'],
            false
        );

        logAuditEvent($pdo, $adminUserId, 'report_' . $status, 'report', (int) $report['id'], "{$report['target_type']} #{$report['target_id']}: {$notes}");
        setFlash('success', "Report #{$report['id']} marked as {$status}. Reporter notified.");
    }
    redirect('reports.php');
}

$statF = getString('status');
if (!in_array($statF, ['all', 'pending', 'resolved', 'dismissed'], true)) {
    $statF = 'pending';
}

$sql = 'SELECT r.*, u.username AS reporter_name, rev.username AS reviewer_name
        FROM reports r
        INNER JOIN users u ON u.id = r.reporter_id
        LEFT JOIN users rev ON rev.id = r.reviewed_by';
if ($statF !== 'all') {
    $sql .= ' WHERE r.status = :status';
}
$sql .= ' ORDER BY r.created_at DESC';

$stmt = $pdo->prepare($sql);
if ($statF !== 'all') {
    $stmt->bindValue(':status', $statF, PDO::PARAM_STR);
}
$stmt->execute();
$reports = $stmt->fetchAll();
?>

<div class="page-header-row">
    <div>
        <h1 class="page-heading">Reports &amp; Moderation</h1>
        <p class="section-subtitle">Review flagged posts and comments, record resolution notes, and notify reporters.</p>
    </div>
</div>

<div class="filter-pills" style="margin-bottom:20px;">
    <?php foreach (['pending' => 'Pending', 'resolved' => 'Resolved', 'dismissed' => 'Dismissed', 'all' => 'All'] as $k => $lbl): ?>
        <a href="reports.php?status=<?= $k ?>" class="filter-pill<?= $statF === $k ? ' active' : '' ?>"><?= $lbl ?></a>
    <?php endforeach; ?>
</div>

<div class="panel-card">
    <?php if (empty($reports)): ?>
        <div class="empty-state" style="border:0; border-radius:0;">
            <h3>No <?= e($statF) ?> reports</h3>
            <p>The moderation queue is clear.</p>
        </div>
    <?php else: ?>
        <div class="notif-list">
            <?php foreach ($reports as $r): ?>
                <div class="report-row">
                    <div style="flex:1; min-width:0;">
                        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:6px;">
                            <span class="status-pill status-<?= $r['status'] === 'pending' ? 'draft' : 'published' ?>"><?= ucfirst((string) $r['status']) ?></span>
                            <strong><?= ucfirst((string) $r['target_type']) ?> #<?= (int) $r['target_id'] ?></strong>
                            <span class="category-pill category-pill-xs"><?= e(ucfirst((string) $r['reason'])) ?></span>
                            <span class="form-hint">by <?= e((string) $r['reporter_name']) ?> · <?= e(formatDate((string) $r['created_at'], true)) ?></span>
                        </div>
                        <?php if (!empty($r['details'])): ?>
                            <p style="font-size:0.9rem; color:var(--cloud); margin-bottom:6px;"><?= e((string) $r['details']) ?></p>
                        <?php endif; ?>
                        <?php if ($r['status'] !== 'pending'): ?>
                            <p class="form-hint">Reviewed by <?= e((string) ($r['reviewer_name'] ?: 'Admin')) ?><?= !empty($r['resolution_notes']) ? ': ' . e((string) $r['resolution_notes']) : '' ?></p>
                        <?php else: ?>
                            <form action="reports.php" method="POST" class="admin-filter-form" style="margin-top:10px;">
                                <?= csrfField() ?>
                                <input type="hidden" name="report_id" value="<?= (int) $r['id'] ?>">
                                <input type="text" name="resolution_notes" class="form-control" maxlength="500" placeholder="Optional resolution note for reporter...">
                                <button type="submit" name="decision" value="resolved" class="btn btn-primary btn-sm">Resolve</button>
                                <button type="submit" name="decision" value="dismissed" class="btn btn-outline btn-sm">Dismiss</button>
                            </form>
                        <?php endif; ?>
                    </div>
                    <?php if ($r['target_type'] === 'post'): ?>
                        <a href="../view_post.php?id=<?= (int) $r['target_id'] ?>" class="btn btn-ghost btn-sm">Inspect</a>
                    <?php else: ?>
                        <a href="comments.php" class="btn btn-ghost btn-sm">Comments</a>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
