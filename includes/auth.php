<?php
/**
 * Authentication, Session, CSRF, Flash Message, and Formatting Helpers
 *
 * Include this file at the top of every page before sending any HTML output.
 */

declare(strict_types=1);

// Configure secure session settings before starting the session
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    // Detect HTTPS directly or behind Render's TLS-terminating reverse proxy
    $forwardedProto = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || $forwardedProto === 'https';

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

/**
 * Safely escape user-generated content for HTML output.
 */
function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Redirect to a given relative URL and stop script execution.
 */
function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

/**
 * Check whether a user is currently authenticated.
 */
function isLoggedIn(): bool
{
    return isset($_SESSION['user_id']) && is_int($_SESSION['user_id']) && $_SESSION['user_id'] > 0;
}

/**
 * Return the authenticated user's ID, or null if logged out.
 */
function currentUserId(): ?int
{
    return isLoggedIn() ? $_SESSION['user_id'] : null;
}

/**
 * Return basic authenticated user info from session.
 */
function currentUser(): ?array
{
    if (!isLoggedIn()) {
        return null;
    }

    return [
        'id'       => $_SESSION['user_id'],
        'username' => $_SESSION['username'] ?? 'User',
        'email'    => $_SESSION['email'] ?? '',
        'role'     => $_SESSION['role'] ?? 'reader',
        'status'   => $_SESSION['status'] ?? 'active',
        'avatar'   => $_SESSION['avatar'] ?? null,
    ];
}

/**
 * Return current authenticated user's role ('admin', 'author', 'reader', or null).
 */
function currentUserRole(): ?string
{
    return isLoggedIn() ? (string) ($_SESSION['role'] ?? 'reader') : null;
}

/**
 * Check role helpers.
 */
function isAdmin(): bool
{
    return isLoggedIn() && ($_SESSION['role'] ?? '') === 'admin' && ($_SESSION['status'] ?? 'active') === 'active';
}

function canAuthor(): bool
{
    return isLoggedIn()
        && in_array($_SESSION['role'] ?? '', ['author', 'admin'], true)
        && ($_SESSION['status'] ?? 'active') === 'active';
}

function isSuspended(): bool
{
    return isLoggedIn() && ($_SESSION['status'] ?? 'active') === 'suspended';
}

/**
 * Require the user to be logged in to access the current page.
 */
function requireAuth(): void
{
    if (!isLoggedIn()) {
        setFlash('warning', 'Please log in to continue.');
        redirect('login.php');
    }
}

/**
 * Require active (non-suspended) account for restricted write actions.
 */
function requireActiveAccount(string $redirectTo = 'index.php'): void
{
    requireAuth();
    if (isSuspended()) {
        setFlash('error', 'Your account is currently suspended. Contact an administrator for assistance.');
        redirect($redirectTo);
    }
}

/**
 * Require one of the specified roles. Returns HTTP 403 card if unauthorized.
 *
 * @param array<int, string> $allowedRoles
 */
function requireRole(array $allowedRoles, string $prefix = ''): void
{
    if (!isLoggedIn()) {
        setFlash('warning', 'Please log in to continue.');
        redirect($prefix . 'login.php');
    }

    if (isSuspended()) {
        http_response_code(403);
        $navPrefix = $prefix;
        $pageTitle = 'Account Suspended';
        require_once dirname(__DIR__) . '/includes/header.php';
        echo '<section class="page-shell"><div class="container"><div class="status-card">'
            . '<span class="status-code">403 Suspended</span>'
            . '<h1>Account Suspended</h1>'
            . '<p>Your account is currently suspended and cannot access this area.</p>'
            . '<div class="status-actions"><a href="' . e($prefix . 'index.php') . '" class="btn btn-primary">Return Home</a></div>'
            . '</div></div></section>';
        require_once dirname(__DIR__) . '/includes/footer.php';
        exit;
    }

    $role = (string) ($_SESSION['role'] ?? 'reader');
    if (!in_array($role, $allowedRoles, true)) {
        http_response_code(403);
        $navPrefix = $prefix;
        $pageTitle = 'Access Denied';
        require_once dirname(__DIR__) . '/includes/header.php';
        echo '<section class="page-shell"><div class="container"><div class="status-card">'
            . '<span class="status-code">403 Forbidden</span>'
            . '<h1>Access Denied</h1>'
            . '<p>You do not have permission to view this page.</p>'
            . '<div class="status-actions"><a href="' . e($prefix . 'index.php') . '" class="btn btn-primary">Return Home</a></div>'
            . '</div></div></section>';
        require_once dirname(__DIR__) . '/includes/footer.php';
        exit;
    }
}

/**
 * Redirect authenticated users away from guest-only pages (login/register).
 */
function redirectIfLoggedIn(string $destination = 'dashboard.php'): void
{
    if (isLoggedIn()) {
        redirect($destination);
    }
}

/**
 * Generate (or return existing) CSRF token stored in the user's session.
 */
function getCsrfToken(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Render a hidden HTML input containing the CSRF token.
 */
function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(getCsrfToken()) . '">';
}

/**
 * Verify a submitted CSRF token using a timing-safe comparison.
 * Accepts mixed input safely (prevents PHP 8 TypeError on array parameters).
 *
 * @param mixed $token
 */
function verifyCsrfToken($token): bool
{
    if (empty($_SESSION['csrf_token']) || !is_string($token) || $token === '') {
        return false;
    }

    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Safely read a string value from $_POST (ignores non-scalar array inputs).
 */
function postString(string $key): string
{
    return isset($_POST[$key]) && is_string($_POST[$key]) ? $_POST[$key] : '';
}

/**
 * Safely read a string value from $_GET (ignores non-scalar array inputs).
 */
function getString(string $key): string
{
    return isset($_GET[$key]) && is_string($_GET[$key]) ? $_GET[$key] : '';
}

/**
 * Completely clear and destroy the active session and its browser cookie.
 */
function destroySession(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool) $params['secure'],
            (bool) $params['httponly']
        );
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

/**
 * Queue a one-time flash message to be shown on the next page load.
 * Supported types: success, error, warning, info.
 */
function setFlash(string $type, string $message): void
{
    if (!isset($_SESSION['flashes']) || !is_array($_SESSION['flashes'])) {
        $_SESSION['flashes'] = [];
    }

    $_SESSION['flashes'][] = [
        'type'    => $type,
        'message' => $message,
    ];
}

/**
 * Retrieve and clear all queued flash messages.
 *
 * @return array<int, array{type: string, message: string}>
 */
function getFlashes(): array
{
    $flashes = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);
    return is_array($flashes) ? $flashes : [];
}

/**
 * Generate uppercase initials (1-2 chars) from a username for avatars.
 * UTF-8 safe with fallback when mbstring is unavailable.
 */
function getInitials(string $name): string
{
    $clean = trim($name);
    if ($clean === '') {
        return 'U';
    }

    $parts = preg_split('/[\s._-]+/', $clean) ?: [];
    if (count($parts) >= 2 && $parts[0] !== '' && $parts[1] !== '') {
        $raw = textSubstr($parts[0], 0, 1) . textSubstr($parts[1], 0, 1);
    } else {
        $raw = textSubstr($clean, 0, min(2, textLength($clean)));
    }

    return function_exists('mb_strtoupper') ? mb_strtoupper($raw, 'UTF-8') : strtoupper($raw);
}

/**
 * Format a MySQL timestamp into a clean human-readable date.
 */
function formatDate(string $datetime, bool $includeTime = false): string
{
    $timestamp = strtotime($datetime);
    if ($timestamp === false) {
        return $datetime;
    }

    return $includeTime
        ? date('M j, Y \a\t g:i A', $timestamp)
        : date('M j, Y', $timestamp);
}

/**
 * Estimate reading time in minutes based on word count.
 */
function estimateReadingTime(string $content): string
{
    $words = str_word_count(strip_tags($content));
    $minutes = max(1, (int) ceil($words / 200));
    return $minutes . ' min read';
}

/**
 * Create a clean plain-text excerpt from blog content (UTF-8 safe).
 */
function makeExcerpt(string $content, int $maxLength = 155): string
{
    $normalized = trim(preg_replace('/\s+/', ' ', $content) ?? '');
    if (textLength($normalized) <= $maxLength) {
        return $normalized;
    }

    $truncated = textSubstr($normalized, 0, $maxLength);
    $lastSpace = function_exists('mb_strrpos')
        ? mb_strrpos($truncated, ' ', 0, 'UTF-8')
        : strrpos($truncated, ' ');
    if ($lastSpace !== false && $lastSpace > (int) ($maxLength * 0.6)) {
        $truncated = textSubstr($truncated, 0, $lastSpace);
    }

    return rtrim($truncated, " \t\n\r.,;:-") . '…';
}

/**
 * Safely format multi-paragraph article content into HTML <p> tags.
 * Every line is escaped with htmlspecialchars() first to prevent XSS.
 */
function formatArticleBody(string $content): string
{
    $normalized = str_replace(["\r\n", "\r"], "\n", trim($content));
    if ($normalized === '') {
        return '';
    }

    $paragraphs = preg_split('/\n{2,}/', $normalized) ?: [];
    $html = [];

    foreach ($paragraphs as $paragraph) {
        $trimmed = trim($paragraph);
        if ($trimmed !== '') {
            $html[] = '<p>' . nl2br(e($trimmed), false) . '</p>';
        }
    }

    return implode("\n", $html);
}

/**
 * Count characters safely without requiring the mbstring extension.
 */
function textLength(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

/**
 * Slice a string safely without breaking multibyte UTF-8 characters.
 */
function textSubstr(string $value, int $start, ?int $length = null): string
{
    if (function_exists('mb_substr')) {
        return mb_substr($value, $start, $length, 'UTF-8');
    }

    return $length === null ? substr($value, $start) : substr($value, $start, $length);
}

/**
 * Normalize line endings to Unix "\n" so textarea length matches server validation.
 */
function normalizeNewlines(string $value): string
{
    return str_replace(["\r\n", "\r"], "\n", $value);
}
