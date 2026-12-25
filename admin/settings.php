<?php
/**
 * Admin — Platform Settings (never exposes DB credentials or server secrets)
 */

$pageTitle = 'Platform Settings';
$adminTab  = 'settings';
require_once __DIR__ . '/_guard.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        setFlash('error', 'Invalid CSRF token.');
        redirect('settings.php');
    }

    $siteName = trim(postString('site_name')) ?: 'BlueInk Blog';
    $siteDesc = trim(postString('site_description'));
    $appUrlEnv = getenv('APP_URL');
    $defaultBaseUrl = (is_string($appUrlEnv) && preg_match('#^https?://#i', trim($appUrlEnv)))
        ? rtrim(trim($appUrlEnv), '/')
        : 'http://localhost/blog_platform';
    $baseUrl  = rtrim(trim(postString('site_base_url')), '/');
    if ($baseUrl === '' || !preg_match('#^https?://#i', $baseUrl)) {
        $baseUrl = $defaultBaseUrl;
    }

    $defaultRole   = in_array(postString('default_user_role'), ['reader', 'author'], true) ? postString('default_user_role') : 'reader';
    $defaultStatus = in_array(postString('default_post_status'), ['draft', 'published'], true) ? postString('default_post_status') : 'draft';
    $perPage       = max(3, min(30, (int) (filter_input(INPUT_POST, 'posts_per_page', FILTER_VALIDATE_INT) ?: 9)));
    $autoHide      = max(0, min(20, (int) (filter_input(INPUT_POST, 'auto_hide_reported_threshold', FILTER_VALIDATE_INT) ?: 0)));
    $seoKeywords   = trim(postString('seo_default_keywords'));
    $fromEmail     = trim(postString('newsletter_from_email'));

    setSetting($pdo, 'site_name', substr($siteName, 0, 80));
    setSetting($pdo, 'site_description', substr($siteDesc, 0, 300));
    setSetting($pdo, 'site_base_url', substr($baseUrl, 0, 200));
    setSetting($pdo, 'allow_registration', isset($_POST['allow_registration']) ? '1' : '0');
    setSetting($pdo, 'default_user_role', $defaultRole);
    setSetting($pdo, 'allow_comments', isset($_POST['allow_comments']) ? '1' : '0');
    setSetting($pdo, 'auto_hide_reported_threshold', (string) $autoHide);
    setSetting($pdo, 'default_post_status', $defaultStatus);
    setSetting($pdo, 'posts_per_page', (string) $perPage);
    setSetting($pdo, 'seo_default_keywords', substr($seoKeywords, 0, 300));
    setSetting($pdo, 'newsletter_enabled', isset($_POST['newsletter_enabled']) ? '1' : '0');
    setSetting($pdo, 'newsletter_from_email', filter_var($fromEmail, FILTER_VALIDATE_EMAIL) ? $fromEmail : '');

    logAuditEvent($pdo, $adminUserId, 'update_settings', 'settings', null, 'Updated platform configuration');
    setFlash('success', 'Platform settings saved successfully.');
    redirect('settings.php');
}

$s = getSiteSettings($pdo, true);
?>

<div class="page-header-row">
    <div>
        <h1 class="page-heading">Platform Settings</h1>
        <p class="section-subtitle">Configure general site options, registration, comments, SEO, and newsletter preferences.</p>
    </div>
</div>

<div class="editor-card">
    <form action="settings.php" method="POST" class="form-stack">
        <?= csrfField() ?>

        <div class="form-grid-2">
            <div class="form-group">
                <label class="form-label" for="siteName">Website Name</label>
                <input type="text" id="siteName" name="site_name" class="form-control" value="<?= e($s['site_name']) ?>" maxlength="80" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="baseUrl">Canonical Base URL</label>
                <input type="url" id="baseUrl" name="site_base_url" class="form-control" value="<?= e($s['site_base_url']) ?>" required>
            </div>
        </div>

        <div class="form-group">
            <label class="form-label" for="siteDesc">Website Description</label>
            <textarea id="siteDesc" name="site_description" class="form-control" style="min-height:80px;" maxlength="300"><?= e($s['site_description']) ?></textarea>
        </div>

        <div class="form-grid-2">
            <div class="form-group">
                <label class="form-label" for="defaultRole">Default Role for New Signups</label>
                <select id="defaultRole" name="default_user_role" class="form-control">
                    <option value="reader"<?= $s['default_user_role'] === 'reader' ? ' selected' : '' ?>>Reader (Recommended)</option>
                    <option value="author"<?= $s['default_user_role'] === 'author' ? ' selected' : '' ?>>Author</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="defaultStatus">Default Post Status</label>
                <select id="defaultStatus" name="default_post_status" class="form-control">
                    <option value="draft"<?= $s['default_post_status'] === 'draft' ? ' selected' : '' ?>>Draft</option>
                    <option value="published"<?= $s['default_post_status'] === 'published' ? ' selected' : '' ?>>Published</option>
                </select>
            </div>
        </div>

        <div class="form-grid-2">
            <div class="form-group">
                <label class="form-label" for="postsPerPage">Posts Per Page (3–30)</label>
                <input type="number" id="postsPerPage" name="posts_per_page" class="form-control" min="3" max="30" value="<?= (int) $s['posts_per_page'] ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="autoHide">Auto-hide Comment After N Reports (0 = off)</label>
                <input type="number" id="autoHide" name="auto_hide_reported_threshold" class="form-control" min="0" max="20" value="<?= (int) $s['auto_hide_reported_threshold'] ?>">
            </div>
        </div>

        <div class="form-group">
            <label class="form-label" for="seoKeywords">Default SEO Keywords</label>
            <input type="text" id="seoKeywords" name="seo_default_keywords" class="form-control" value="<?= e($s['seo_default_keywords']) ?>" maxlength="300">
        </div>

        <div class="form-group">
            <label class="form-label" for="fromEmail">Newsletter From Email (for SMTP config)</label>
            <input type="email" id="fromEmail" name="newsletter_from_email" class="form-control" value="<?= e($s['newsletter_from_email']) ?>" placeholder="newsletter@yourdomain.com">
        </div>

        <div class="form-stack" style="gap:10px;">
            <label class="checkbox-card"><input type="checkbox" name="allow_registration" value="1"<?= $s['allow_registration'] === '1' ? ' checked' : '' ?>><span><strong>Allow New User Registrations</strong><small>Turn off to make BlueInk invite-only.</small></span></label>
            <label class="checkbox-card"><input type="checkbox" name="allow_comments" value="1"<?= $s['allow_comments'] === '1' ? ' checked' : '' ?>><span><strong>Enable Comments Platform-Wide</strong><small>Controls whether users can post new comments and replies.</small></span></label>
            <label class="checkbox-card"><input type="checkbox" name="newsletter_enabled" value="1"<?= $s['newsletter_enabled'] === '1' ? ' checked' : '' ?>><span><strong>Show Newsletter Signup Form</strong><small>Displays the consent-based subscribe box in the site footer.</small></span></label>
        </div>

        <div class="editor-actions">
            <button type="submit" class="btn btn-primary btn-lg">Save Platform Settings</button>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
