<?php
/**
 * BlueInk Blog — Platform Services
 *
 * - Site settings (cached per request)
 * - Audit / activity logging
 * - Lightweight DB-backed rate limiter
 * - Deduplicated notification creator & unread counter
 * - Unique post slug generator
 * - Canonical URL & JSON response helpers
 * - Zero-dependency responsive SVG chart renderer
 */

declare(strict_types=1);

/**
 * Load all site settings (with safe defaults).
 *
 * @return array<string, string>
 */
function getSiteSettings(PDO $pdo, bool $refresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$refresh) {
        return $cache;
    }

    $appUrlEnv = getenv('APP_URL');
    $defaultBaseUrl = (is_string($appUrlEnv) && preg_match('#^https?://#i', trim($appUrlEnv)))
        ? rtrim(trim($appUrlEnv), '/')
        : 'http://localhost/blog_platform';

    $defaults = [
        'site_name'                    => 'BlueInk Blog',
        'site_description'             => 'A modern dark editorial blogging platform for thoughtful writers and engaged readers.',
        'site_base_url'                => $defaultBaseUrl,
        'allow_registration'           => '1',
        'default_user_role'            => 'reader',
        'allow_comments'               => '1',
        'require_comment_login'        => '1',
        'auto_hide_reported_threshold' => '0',
        'default_post_status'          => 'draft',
        'posts_per_page'               => '9',
        'seo_default_keywords'         => 'blog, writing, technology, tutorials, design',
        'newsletter_enabled'           => '1',
        'newsletter_from_email'        => '',
    ];

    try {
        $rows = $pdo->query('SELECT setting_key, setting_value FROM site_settings')->fetchAll();
        foreach ($rows as $row) {
            $defaults[(string) $row['setting_key']] = (string) ($row['setting_value'] ?? '');
        }
    } catch (Throwable $e) {
        // Keep safe defaults if settings table is unavailable
    }

    $cache = $defaults;
    return $cache;
}

/**
 * Get a single platform setting value.
 */
function getSetting(PDO $pdo, string $key, string $fallback = ''): string
{
    $settings = getSiteSettings($pdo);
    return $settings[$key] ?? $fallback;
}

/**
 * Save a single platform setting value.
 */
function setSetting(PDO $pdo, string $key, string $value): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO site_settings (setting_key, setting_value)
         VALUES (:k, :v)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    $stmt->execute([':k' => $key, ':v' => $value]);
    getSiteSettings($pdo, true);
}

/**
 * Build canonical public URL for a relative path.
 */
function canonicalUrl(PDO $pdo, string $relativePath = ''): string
{
    $appUrlEnv = getenv('APP_URL');
    $envBase = (is_string($appUrlEnv) && preg_match('#^https?://#i', trim($appUrlEnv)))
        ? rtrim(trim($appUrlEnv), '/')
        : '';
    $fallback = $envBase !== '' ? $envBase : 'http://localhost/blog_platform';
    $configured = rtrim(getSetting($pdo, 'site_base_url', $fallback), '/');

    // Prefer explicit APP_URL in production if DB still holds the localhost seed
    if ($envBase !== '' && preg_match('#^https?://localhost(/|$)#i', $configured)) {
        $base = $envBase;
    } else {
        $base = $configured !== '' ? $configured : $fallback;
    }

    return $relativePath === '' ? $base . '/' : $base . '/' . ltrim($relativePath, '/');
}

/**
 * Safely output a JSON response and exit.
 *
 * @param array<string, mixed> $payload
 */
function jsonResponse(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Record an administrative or moderation action in the append-only audit log.
 */
function logAuditEvent(
    PDO $pdo,
    ?int $adminId,
    string $action,
    ?string $targetType = null,
    ?int $targetId = null,
    string $details = ''
): void {
    try {
        $ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
        $stmt = $pdo->prepare(
            'INSERT INTO audit_logs (admin_id, action, target_type, target_id, details, ip_address)
             VALUES (:admin_id, :action, :target_type, :target_id, :details, :ip)'
        );
        $stmt->bindValue(':admin_id', $adminId, $adminId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':action', substr($action, 0, 80), PDO::PARAM_STR);
        $stmt->bindValue(':target_type', $targetType !== null ? substr($targetType, 0, 40) : null, $targetType === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':target_id', $targetId, $targetId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':details', $details !== '' ? substr($details, 0, 2000) : null, $details === '' ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':ip', $ip !== '' ? $ip : null, $ip === '' ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->execute();
    } catch (Throwable $e) {
        error_log('Audit log failed: ' . $e->getMessage());
    }
}

/**
 * Lightweight DB-backed rate limiter.
 * Returns true if action is ALLOWED, false if rate limit exceeded.
 */
function checkRateLimit(PDO $pdo, string $scope, string $identifier, int $maxAttempts, int $windowSeconds): bool
{
    $key = substr(hash('sha256', $scope . '|' . $identifier), 0, 64);

    try {
        $stmt = $pdo->prepare('SELECT attempts, window_started_at FROM rate_limits WHERE action_key = :k LIMIT 1');
        $stmt->execute([':k' => $key]);
        $row = $stmt->fetch();

        $now = time();
        if (!$row) {
            $ins = $pdo->prepare(
                'INSERT INTO rate_limits (action_key, attempts, window_started_at)
                 VALUES (:k, 1, FROM_UNIXTIME(:ts))'
            );
            $ins->execute([':k' => $key, ':ts' => $now]);
            return true;
        }

        $windowStart = strtotime((string) $row['window_started_at']) ?: 0;
        if (($now - $windowStart) >= $windowSeconds) {
            $reset = $pdo->prepare(
                'UPDATE rate_limits SET attempts = 1, window_started_at = FROM_UNIXTIME(:ts) WHERE action_key = :k'
            );
            $reset->execute([':ts' => $now, ':k' => $key]);
            return true;
        }

        if ((int) $row['attempts'] >= $maxAttempts) {
            return false;
        }

        $inc = $pdo->prepare('UPDATE rate_limits SET attempts = attempts + 1 WHERE action_key = :k');
        $inc->execute([':k' => $key]);
        return true;
    } catch (Throwable $e) {
        // Fail open cleanly rather than locking out legitimate users on transient error
        error_log('Rate limit check error: ' . $e->getMessage());
        return true;
    }
}

/**
 * Create a user notification (deduplicated for same actor/type/entity when unread or recent).
 */
function createNotification(
    PDO $pdo,
    int $recipientId,
    ?int $actorId,
    string $type,
    string $message,
    ?string $linkUrl = null,
    ?string $entityType = null,
    ?int $entityId = null,
    bool $deduplicate = true
): void {
    if ($recipientId <= 0 || ($actorId !== null && $recipientId === $actorId)) {
        return;
    }

    try {
        if ($deduplicate && $entityType !== null && $entityId !== null) {
            $dup = $pdo->prepare(
                'SELECT id FROM notifications
                 WHERE user_id = :uid
                   AND actor_id <=> :aid
                   AND type = :type
                   AND entity_type = :etype
                   AND entity_id = :eid
                 LIMIT 1'
            );
            $dup->execute([
                ':uid'   => $recipientId,
                ':aid'   => $actorId,
                ':type'  => $type,
                ':etype' => $entityType,
                ':eid'   => $entityId,
            ]);
            if ($dup->fetchColumn()) {
                return;
            }
        }

        $ins = $pdo->prepare(
            'INSERT INTO notifications (user_id, actor_id, type, entity_type, entity_id, message, link_url)
             VALUES (:uid, :aid, :type, :etype, :eid, :msg, :url)'
        );
        $ins->bindValue(':uid', $recipientId, PDO::PARAM_INT);
        $ins->bindValue(':aid', $actorId, $actorId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $ins->bindValue(':type', substr($type, 0, 40), PDO::PARAM_STR);
        $ins->bindValue(':etype', $entityType, $entityType === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $ins->bindValue(':eid', $entityId, $entityId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $safeMsg = function_exists('mb_substr') ? mb_substr($message, 0, 255, 'UTF-8') : substr($message, 0, 255);
        $ins->bindValue(':msg', $safeMsg, PDO::PARAM_STR);
        $ins->bindValue(':url', $linkUrl !== null ? substr($linkUrl, 0, 255) : null, $linkUrl === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $ins->execute();
    } catch (Throwable $e) {
        error_log('Notification error: ' . $e->getMessage());
    }
}

/**
 * Count unread notifications for a user.
 */
function getUnreadNotificationCount(PDO $pdo, ?int $userId): int
{
    if ($userId === null || $userId <= 0) {
        return 0;
    }

    try {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :uid AND is_read = 0');
        $stmt->execute([':uid' => $userId]);
        return (int) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

/**
 * Generate a unique SEO-friendly slug for a blog post.
 */
function generateUniquePostSlug(PDO $pdo, string $title, ?int $excludePostId = null): string
{
    $base = substr(slugify($title), 0, 190);
    if ($base === '') {
        $base = 'post';
    }

    $slug = $base;
    $suffix = 2;

    while (true) {
        if ($excludePostId !== null && $excludePostId > 0) {
            $stmt = $pdo->prepare('SELECT id FROM posts WHERE slug = :slug AND id <> :id LIMIT 1');
            $stmt->execute([':slug' => $slug, ':id' => $excludePostId]);
        } else {
            $stmt = $pdo->prepare('SELECT id FROM posts WHERE slug = :slug LIMIT 1');
            $stmt->execute([':slug' => $slug]);
        }

        if (!$stmt->fetchColumn()) {
            return $slug;
        }

        $slug = substr($base, 0, 180) . '-' . $suffix;
        $suffix++;
    }
}

/**
 * Count active administrators in the platform (protects the last active admin).
 */
function countActiveAdmins(PDO $pdo): int
{
    $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active'");
    return (int) $stmt->fetchColumn();
}

/**
 * Refresh the logged-in user's role/status/avatar from DB so admin changes apply immediately.
 */
function syncSessionUser(PDO $pdo): ?array
{
    if (!isLoggedIn()) {
        return null;
    }

    $stmt = $pdo->prepare('SELECT id, username, email, role, status, avatar FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => currentUserId()]);
    $row = $stmt->fetch();

    if (!$row) {
        destroySession();
        return null;
    }

    $_SESSION['username'] = (string) $row['username'];
    $_SESSION['email']    = (string) $row['email'];
    $_SESSION['role']     = (string) $row['role'];
    $_SESSION['status']   = (string) $row['status'];
    $_SESSION['avatar']   = $row['avatar'] ?? null;

    return $row;
}

/**
 * Render a clean, responsive, zero-dependency inline SVG bar/area chart.
 *
 * @param array<string, int> $series Map of date/label => numeric value
 */
function renderSvgTrendChart(array $series, string $title = 'Trend'): string
{
    if (empty($series)) {
        return '<div class="chart-empty">No activity recorded for this period.</div>';
    }

    $values = array_values($series);
    $labels = array_keys($series);
    $count  = count($values);
    $max    = max(1, max($values));
    $total  = array_sum($values);

    if ($total === 0) {
        return '<div class="chart-empty">No activity recorded in this date range yet.</div>';
    }

    $w = 640;
    $h = 190;
    $padL = 36;
    $padR = 16;
    $padT = 18;
    $padB = 34;
    $plotW = $w - $padL - $padR;
    $plotH = $h - $padT - $padB;

    $slotW = $plotW / max(1, $count);
    $barW  = max(3, min(28, $slotW * 0.62));

    $bars = '';
    $xLabels = '';
    $labelStep = max(1, (int) ceil($count / 7));

    foreach ($values as $i => $val) {
        $barH = ($val / $max) * $plotH;
        $x = $padL + ($i * $slotW) + (($slotW - $barW) / 2);
        $y = $padT + ($plotH - $barH);
        $lbl = e((string) $labels[$i]);
        $bars .= sprintf(
            '<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="3" fill="#FFC928"><title>%s: %d</title></rect>',
            $x,
            $y,
            $barW,
            max($val > 0 ? 2 : 0, $barH),
            $lbl,
            $val
        );

        if ($i % $labelStep === 0 || $i === $count - 1) {
            $tx = $padL + ($i * $slotW) + ($slotW / 2);
            $short = strlen((string) $labels[$i]) > 6 ? substr((string) $labels[$i], 5) : (string) $labels[$i];
            $xLabels .= sprintf(
                '<text x="%.1f" y="%d" fill="#A7A9AD" font-size="10" text-anchor="middle">%s</text>',
                $tx,
                $h - 10,
                e($short)
            );
        }
    }

    $grid = sprintf(
        '<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#383B40" stroke-width="1"/>'
        . '<line x1="%d" y1="%.1f" x2="%d" y2="%.1f" stroke="#383B40" stroke-width="1" stroke-dasharray="3 3"/>'
        . '<text x="%d" y="%d" fill="#A7A9AD" font-size="10" text-anchor="end">%d</text>'
        . '<text x="%d" y="%d" fill="#A7A9AD" font-size="10" text-anchor="end">0</text>',
        $padL, $padT + $plotH, $w - $padR, $padT + $plotH,
        $padL, $padT + ($plotH / 2), $w - $padR, $padT + ($plotH / 2),
        $padL - 6, $padT + 8, $max,
        $padL - 6, $padT + $plotH + 3
    );

    return '<svg viewBox="0 0 ' . $w . ' ' . $h . '" class="analytics-svg" role="img" aria-label="' . e($title) . '">'
        . $grid . $bars . $xLabels . '</svg>';
}

/**
 * Fill missing dates in a YYYY-MM-DD series map with 0s.
 *
 * @param array<string, int> $rawCounts
 * @return array<string, int>
 */
function fillDateSeries(string $startDate, string $endDate, array $rawCounts): array
{
    $out = [];
    $start = new DateTimeImmutable($startDate);
    $end   = new DateTimeImmutable($endDate);

    // Cap to 366 days so charts stay compact
    if ($start->diff($end)->days > 366) {
        $start = $end->modify('-365 days');
    }

    for ($d = $start; $d <= $end; $d = $d->modify('+1 day')) {
        $key = $d->format('Y-m-d');
        $out[$key] = (int) ($rawCounts[$key] ?? 0);
    }

    return $out;
}
