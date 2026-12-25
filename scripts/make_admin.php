<?php
/**
 * CLI-Only Secure First Admin Assignment Script
 *
 * Usage (Windows PowerShell):
 *   C:\xampp\php\php.exe C:\xampp\htdocs\blog_platform\scripts\make_admin.php user@example.com
 *
 * This script refuses to run over HTTP so there is NO public admin-registration route.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: This script can only be run from the command line.');
}

require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/includes/platform.php';

$email = isset($argv[1]) ? strtolower(trim((string) $argv[1])) : '';
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php scripts/make_admin.php <registered-user-email>\n");
    exit(1);
}

$pdo = getDBConnection();
$stmt = $pdo->prepare('SELECT id, username, email, role, status FROM users WHERE email = :email LIMIT 1');
$stmt->execute([':email' => $email]);
$user = $stmt->fetch();

if (!$user) {
    fwrite(STDERR, "Error: No registered user found with email '{$email}'.\n");
    exit(1);
}

$update = $pdo->prepare("UPDATE users SET role = 'admin', status = 'active' WHERE id = :id");
$update->execute([':id' => (int) $user['id']]);

logAuditEvent(
    $pdo,
    (int) $user['id'],
    'cli_promote_admin',
    'user',
    (int) $user['id'],
    'Promoted to admin via CLI script (previous role: ' . $user['role'] . ')'
);

fwrite(STDOUT, "Success: User '{$user['username']}' ({$user['email']}) is now an active administrator.\n");
