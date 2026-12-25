<?php
/**
 * Newsletter Subscription & Unsubscribe Handler
 * Privacy-conscious: requires explicit consent, stores unsubscribe token, never exposes emails publicly.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/platform.php';

$pdo = getDBConnection();

// GET unsubscribe via unique token link
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['unsubscribe'])) {
    $token = trim(getString('unsubscribe'));
    $message = 'Invalid or expired unsubscribe link.';
    $success = false;

    if ($token !== '' && preg_match('/^[a-f0-9]{64}$/', $token)) {
        $stmt = $pdo->prepare(
            "UPDATE newsletter_subscribers
             SET status = 'unsubscribed', unsubscribed_at = NOW()
             WHERE unsubscribe_token = :token AND status = 'subscribed'"
        );
        $stmt->execute([':token' => $token]);
        if ($stmt->rowCount() > 0) {
            $message = 'You have been unsubscribed from BlueInk Blog newsletter updates.';
            $success = true;
        } else {
            $message = 'This email is already unsubscribed or the token is invalid.';
        }
    }

    $pageTitle = 'Newsletter Unsubscribe';
    require_once __DIR__ . '/includes/header.php';
    ?>
    <section class="page-shell">
        <div class="container">
            <div class="status-card">
                <span class="status-code">Newsletter</span>
                <h1><?= $success ? 'Unsubscribed' : 'Subscription Status' ?></h1>
                <p><?= e($message) ?></p>
                <div class="status-actions">
                    <a href="index.php" class="btn btn-primary">Return Home</a>
                </div>
            </div>
        </div>
    </section>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

if (getSetting($pdo, 'newsletter_enabled', '1') !== '1') {
    setFlash('info', 'Newsletter subscriptions are currently paused.');
    redirect('index.php');
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    setFlash('error', 'Invalid or expired request token. Please try again.');
    redirect('index.php');
}

$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'local');
if (!checkRateLimit($pdo, 'newsletter', $ip, 5, 600)) {
    setFlash('error', 'Too many subscription attempts. Please try again later.');
    redirect('index.php');
}

$email   = strtolower(trim(postString('email')));
$consent = isset($_POST['consent']) && $_POST['consent'] === '1';

if ($email === '' || strlen($email) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    setFlash('error', 'Please enter a valid email address to subscribe.');
    redirect('index.php');
}

if (!$consent) {
    setFlash('error', 'Please check the consent box to subscribe to our newsletter.');
    redirect('index.php');
}

$check = $pdo->prepare('SELECT id, status FROM newsletter_subscribers WHERE email = :email LIMIT 1');
$check->execute([':email' => $email]);
$existing = $check->fetch();

if ($existing) {
    if ($existing['status'] === 'subscribed') {
        setFlash('info', 'This email address is already subscribed to the newsletter.');
    } else {
        $newToken = bin2hex(random_bytes(32));
        $pdo->prepare(
            "UPDATE newsletter_subscribers
             SET status = 'subscribed', consent_given = 1, unsubscribe_token = :tok, subscribed_at = NOW(), unsubscribed_at = NULL
             WHERE id = :id"
        )->execute([':tok' => $newToken, ':id' => (int) $existing['id']]);
        setFlash('success', 'Welcome back! Your newsletter subscription has been reactivated.');
    }
    redirect('index.php');
}

$token = bin2hex(random_bytes(32));
$pdo->prepare(
    "INSERT INTO newsletter_subscribers (email, status, unsubscribe_token, consent_given)
     VALUES (:email, 'subscribed', :tok, 1)"
)->execute([':email' => $email, ':tok' => $token]);

setFlash('success', 'Thank you for subscribing to BlueInk Blog updates! (Note: outbound email delivery requires SMTP setup.)');
redirect('index.php');
