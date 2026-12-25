<?php
/**
 * Admin — Newsletter Subscribers Management
 * Subscriber emails are strictly private to admins.
 */

$pageTitle = 'Newsletter Subscribers';
$adminTab  = 'newsletter';
require_once __DIR__ . '/_guard.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        setFlash('error', 'Invalid CSRF token.');
        redirect('newsletter.php');
    }

    $id     = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $action = postString('action');
    if ($id && $action === 'unsubscribe') {
        $pdo->prepare("UPDATE newsletter_subscribers SET status = 'unsubscribed', unsubscribed_at = NOW() WHERE id = :id")
            ->execute([':id' => $id]);
        logAuditEvent($pdo, $adminUserId, 'newsletter_unsubscribe', 'subscriber', $id, 'Admin unsubscribed');
        setFlash('success', 'Subscriber marked unsubscribed.');
    } elseif ($id && $action === 'delete') {
        $pdo->prepare('DELETE FROM newsletter_subscribers WHERE id = :id')->execute([':id' => $id]);
        logAuditEvent($pdo, $adminUserId, 'newsletter_delete', 'subscriber', $id, 'Removed subscriber record');
        setFlash('success', 'Subscriber removed.');
    }
    redirect('newsletter.php');
}

$subscribers = $pdo->query('SELECT id, email, status, consent_given, subscribed_at, unsubscribed_at FROM newsletter_subscribers ORDER BY subscribed_at DESC')->fetchAll();
$activeCount = count(array_filter($subscribers, static fn(array $s): bool => $s['status'] === 'subscribed'));
?>

<div class="page-header-row">
    <div>
        <h1 class="page-heading">Newsletter Subscribers</h1>
        <p class="section-subtitle"><?= $activeCount ?> active subscriber(s). Outbound delivery requires configuring SMTP (see delivery guide).</p>
    </div>
</div>

<div class="alert alert-info" style="margin-bottom:20px;">
    <strong>SMTP Note:</strong> Emails are stored securely with consent timestamps and unique unsubscribe tokens. BlueInk does <strong>not</strong> send unsolicited emails; configure PHPMailer/SMTP in XAMPP before running campaigns.
</div>

<div class="panel-card">
    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th>Email</th><th>Status</th><th>Subscribed</th><th class="text-right">Actions</th></tr></thead>
            <tbody>
                <?php if (empty($subscribers)): ?>
                    <tr><td colspan="4" class="form-hint" style="text-align:center; padding:26px;">No newsletter subscribers yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($subscribers as $s): ?>
                        <tr>
                            <td><?= e((string) $s['email']) ?></td>
                            <td><span class="status-pill status-<?= $s['status'] === 'subscribed' ? 'published' : 'draft' ?>"><?= ucfirst((string) $s['status']) ?></span></td>
                            <td class="form-hint"><?= e(formatDate((string) $s['subscribed_at'], true)) ?></td>
                            <td class="text-right">
                                <div class="table-actions">
                                    <?php if ($s['status'] === 'subscribed'): ?>
                                        <form action="newsletter.php" method="POST" class="inline-form">
                                            <?= csrfField() ?><input type="hidden" name="id" value="<?= (int) $s['id'] ?>"><input type="hidden" name="action" value="unsubscribe">
                                            <button type="submit" class="btn btn-outline btn-sm">Unsubscribe</button>
                                        </form>
                                    <?php endif; ?>
                                    <form action="newsletter.php" method="POST" class="inline-form" data-confirm-delete data-confirm-title="Delete subscriber?" data-confirm-body="Remove this subscriber record permanently?" data-confirm-label="Delete">
                                        <?= csrfField() ?><input type="hidden" name="id" value="<?= (int) $s['id'] ?>"><input type="hidden" name="action" value="delete">
                                        <button type="submit" class="btn btn-danger-outline btn-sm">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
