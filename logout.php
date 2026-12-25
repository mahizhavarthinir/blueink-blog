<?php
/**
 * User Logout Handler
 * Uses CSRF-protected POST request to destroy the active session safely.
 */

require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        setFlash('error', 'Invalid logout request. Please try again.');
        redirect('index.php');
    }

    destroySession();

    redirect('index.php?logged_out=1');
}

// If visited directly via GET while logged out, go back home
if (!isLoggedIn()) {
    redirect('index.php');
}

// Safe confirmation page for direct GET navigation while logged in
$pageTitle = 'Log Out';
require_once __DIR__ . '/includes/header.php';
?>

<section class="page-shell">
    <div class="container">
        <div class="status-card">
            <span class="status-code">Confirm Action</span>
            <h1>Ready to log out?</h1>
            <p>You are currently signed in as <strong><?= e($_SESSION['username'] ?? 'User') ?></strong>. Click below to end your session safely.</p>
            <div class="status-actions">
                <a href="dashboard.php" class="btn btn-outline">Stay Signed In</a>
                <form action="logout.php" method="POST" class="inline-form">
                    <?= csrfField() ?>
                    <button type="submit" class="btn btn-primary">Log Out</button>
                </form>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
