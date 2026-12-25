<?php
/**
 * User Login Page
 * Authenticates users with password_verify(), regenerates session ID, and redirects to dashboard.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/platform.php';

redirectIfLoggedIn('dashboard.php');

$errors = [];
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your session expired or the request was invalid. Please try again.';
    } else {
        $email    = strtolower(trim(postString('email')));
        $password = postString('password');

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }

        if ($password === '') {
            $errors[] = 'Please enter your password.';
        }

        if (empty($errors)) {
            $pdo = getDBConnection();
            $ip  = (string) ($_SERVER['REMOTE_ADDR'] ?? 'local');

            if (!checkRateLimit($pdo, 'login', $ip . '|' . $email, 10, 300)) {
                $errors[] = 'Too many login attempts. Please wait 5 minutes before trying again.';
            } else {
                $stmt = $pdo->prepare(
                    'SELECT id, username, email, password, role, status, avatar FROM users WHERE email = :email LIMIT 1'
                );
                $stmt->execute([':email' => $email]);
                $user = $stmt->fetch();

                if ($user && password_verify($password, $user['password'])) {
                    if (($user['status'] ?? 'active') === 'suspended') {
                        $errors[] = 'This account has been suspended. Please contact an administrator.';
                    } else {
                        // Prevent session fixation attacks
                        session_regenerate_id(true);

                        $_SESSION['user_id']    = (int) $user['id'];
                        $_SESSION['username']   = (string) $user['username'];
                        $_SESSION['email']      = (string) $user['email'];
                        $_SESSION['role']       = (string) ($user['role'] ?? 'reader');
                        $_SESSION['status']     = (string) ($user['status'] ?? 'active');
                        $_SESSION['avatar']     = $user['avatar'] ?? null;
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                        $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id')
                            ->execute([':id' => (int) $user['id']]);

                        setFlash('success', 'Welcome back, ' . $user['username'] . '!');
                        if ($_SESSION['role'] === 'admin') {
                            redirect('admin/index.php');
                        } elseif ($_SESSION['role'] === 'author') {
                            redirect('dashboard.php');
                        } else {
                            redirect('index.php');
                        }
                    }
                } else {
                    $errors[] = 'Invalid email address or password.';
                }
            }
        }
    }
}

$pageTitle  = 'Log In';
$activePage = 'login';
require_once __DIR__ . '/includes/header.php';
?>

<section class="auth-section">
    <div class="container">
        <div class="auth-card">
            <div class="auth-header">
                <div class="auth-icon" aria-hidden="true">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"></path>
                        <polyline points="10 17 15 12 10 7"></polyline>
                        <line x1="15" y1="12" x2="3" y2="12"></line>
                    </svg>
                </div>
                <h1>Welcome back</h1>
                <p>Log in to manage your blog posts and leave comments.</p>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-error" style="margin-bottom: 20px;" role="alert">
                    <span class="alert-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                    </span>
                    <div class="alert-text">
                        <?php if (count($errors) === 1): ?>
                            <?= e($errors[0]) ?>
                        <?php else: ?>
                            <ul class="alert-list" style="margin-top: 0;">
                                <?php foreach ($errors as $error): ?>
                                    <li><?= e($error) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <form action="login.php" method="POST" class="form-stack" novalidate>
                <?= csrfField() ?>

                <div class="form-group">
                    <label for="email" class="form-label">Email Address</label>
                    <div class="input-icon-wrap">
                        <svg class="input-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="2"/><polyline points="22 6 12 13 2 6"/></svg>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="form-control"
                            value="<?= e($email) ?>"
                            placeholder="you@example.com"
                            autocomplete="email"
                            required
                        >
                    </div>
                </div>

                <div class="form-group">
                    <label for="loginPassword" class="form-label">Password</label>
                    <div class="input-icon-wrap password-wrapper">
                        <svg class="input-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        <input
                            type="password"
                            id="loginPassword"
                            name="password"
                            class="form-control"
                            placeholder="Enter your password"
                            autocomplete="current-password"
                            required
                        >
                        <button type="button" class="password-toggle" data-toggle-password="loginPassword" aria-label="Show password">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary btn-lg btn-block">Log In</button>
            </form>

            <div class="auth-footer">
                Don't have an account? <a href="register.php">Create one for free</a>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
