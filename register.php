<?php
/**
 * User Registration Page
 * Handles validation, duplicate email check, password_hash(), and CSRF protection.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/platform.php';

redirectIfLoggedIn('index.php');

$pdo = getDBConnection();
$registrationOpen = getSetting($pdo, 'allow_registration', '1') === '1';

$errors = [];
$successMessage = '';
$username = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$registrationOpen) {
        $errors[] = 'New user registrations are currently closed by the administrator.';
    } elseif (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your session expired or the request was invalid. Please try again.';
    } else {
        $username        = trim(postString('username'));
        $email           = strtolower(trim(postString('email')));
        $password        = postString('password');
        $confirmPassword = postString('confirm_password');

        // Validate username
        if ($username === '') {
            $errors[] = 'Username is required.';
        } elseif (textLength($username) < 3 || textLength($username) > 50) {
            $errors[] = 'Username must be between 3 and 50 characters.';
        } elseif (!preg_match('/^[a-zA-Z0-9_ .-]+$/', $username)) {
            $errors[] = 'Username may only contain letters, numbers, spaces, dots, hyphens, and underscores.';
        }

        // Validate email
        if ($email === '') {
            $errors[] = 'Email address is required.';
        } elseif (textLength($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }

        // Validate password
        if ($password === '') {
            $errors[] = 'Password is required.';
        } elseif (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters long.';
        } elseif (strlen($password) > 72) {
            $errors[] = 'Password must be 72 characters or fewer.';
        }

        // Confirm password matches
        if ($password !== $confirmPassword) {
            $errors[] = 'Passwords do not match.';
        }

        // Check duplicate email and insert new user
        if (empty($errors)) {
            $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'local');
            if (!checkRateLimit($pdo, 'register', $ip, 8, 900)) {
                $errors[] = 'Too many registration attempts from your network. Please wait 15 minutes.';
            } else {
                $checkStmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
                $checkStmt->execute([':email' => $email]);

                if ($checkStmt->fetch()) {
                    $errors[] = 'An account with this email address already exists. Please log in instead.';
                } else {
                    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                    $defaultRole  = getSetting($pdo, 'default_user_role', 'reader');
                    if (!in_array($defaultRole, ['reader', 'author'], true)) {
                        $defaultRole = 'reader';
                    }

                    try {
                        $insertStmt = $pdo->prepare(
                            'INSERT INTO users (username, email, password, role, status)
                             VALUES (:username, :email, :password, :role, :status)'
                        );
                        $insertStmt->execute([
                            ':username' => $username,
                            ':email'    => $email,
                            ':password' => $passwordHash,
                            ':role'     => $defaultRole,
                            ':status'   => 'active',
                        ]);

                        $successMessage = 'Your account has been created successfully! You can now log in and explore BlueInk Blog.';
                        $username = '';
                        $email = '';
                    } catch (PDOException $e) {
                        if ($e->getCode() === '23000') {
                            $errors[] = 'An account with this email address already exists. Please log in instead.';
                        } else {
                            throw $e;
                        }
                    }
                }
            }
        }
    }
}

$pageTitle  = 'Create Account';
$activePage = 'register';
require_once __DIR__ . '/includes/header.php';
?>

<section class="auth-section">
    <div class="container">
        <div class="auth-card">
            <div class="auth-header">
                <div class="auth-icon" aria-hidden="true">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                        <circle cx="8.5" cy="7" r="4"></circle>
                        <line x1="20" y1="8" x2="20" y2="14"></line>
                        <line x1="23" y1="11" x2="17" y2="11"></line>
                    </svg>
                </div>
                <h1>Create your account</h1>
                <p>Join BlueInk Blog to publish articles and join the conversation.</p>
            </div>

            <?php if ($successMessage !== ''): ?>
                <div class="alert alert-success" style="margin-bottom: 20px;">
                    <span class="alert-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>
                    </span>
                    <div class="alert-text">
                        <?= e($successMessage) ?>
                        <div style="margin-top: 10px;">
                            <a href="login.php" class="btn btn-primary btn-sm">Proceed to Log In &rarr;</a>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-error" style="margin-bottom: 20px;" role="alert">
                    <span class="alert-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                    </span>
                    <div class="alert-text">
                        <strong>Please fix the following:</strong>
                        <ul class="alert-list">
                            <?php foreach ($errors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            <?php endif; ?>

            <form action="register.php" method="POST" class="form-stack" novalidate>
                <?= csrfField() ?>

                <div class="form-group">
                    <label for="username" class="form-label">Username <span class="required">*</span></label>
                    <div class="input-icon-wrap">
                        <svg class="input-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        <input
                            type="text"
                            id="username"
                            name="username"
                            class="form-control"
                            value="<?= e($username) ?>"
                            placeholder="e.g., Alex Morgan"
                            minlength="3"
                            maxlength="50"
                            autocomplete="name"
                            required
                        >
                    </div>
                    <span class="form-hint">3–50 characters. Shown publicly on your posts and comments.</span>
                </div>

                <div class="form-group">
                    <label for="email" class="form-label">Email Address <span class="required">*</span></label>
                    <div class="input-icon-wrap">
                        <svg class="input-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="2"/><polyline points="22 6 12 13 2 6"/></svg>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="form-control"
                            value="<?= e($email) ?>"
                            placeholder="you@example.com"
                            maxlength="100"
                            autocomplete="email"
                            required
                        >
                    </div>
                </div>

                <div class="form-group">
                    <label for="registerPassword" class="form-label">Password <span class="required">*</span></label>
                    <div class="input-icon-wrap password-wrapper">
                        <svg class="input-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        <input
                            type="password"
                            id="registerPassword"
                            name="password"
                            class="form-control"
                            placeholder="At least 8 characters"
                            minlength="8"
                            maxlength="72"
                            autocomplete="new-password"
                            required
                        >
                        <button type="button" class="password-toggle" data-toggle-password="registerPassword" aria-label="Show password">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                    <div class="strength-meter" aria-hidden="true">
                        <div class="strength-bar">
                            <div class="strength-fill" id="strengthFill"></div>
                        </div>
                        <span class="strength-label" id="strengthLabel"></span>
                    </div>
                </div>

                <div class="form-group">
                    <label for="confirmPassword" class="form-label">Confirm Password <span class="required">*</span></label>
                    <div class="input-icon-wrap password-wrapper">
                        <svg class="input-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                        <input
                            type="password"
                            id="confirmPassword"
                            name="confirm_password"
                            class="form-control"
                            placeholder="Re-enter your password"
                            minlength="8"
                            maxlength="72"
                            autocomplete="new-password"
                            required
                        >
                        <button type="button" class="password-toggle" data-toggle-password="confirmPassword" aria-label="Show password">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary btn-lg btn-block">Create Account</button>
            </form>

            <div class="auth-footer">
                Already have an account? <a href="login.php">Log in here</a>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
