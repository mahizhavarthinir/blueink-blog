<?php
/**
 * Reusable Site Header & Navigation Bar
 *
 * Optional page variables before including:
 * - $pageTitle  (string) Page title suffix
 * - $activePage (string) 'home' | 'dashboard' | 'create' | 'login' | 'register'
 * - $bodyClass  (string) Extra class for <body>
 */

require_once dirname(__DIR__) . '/config/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/platform.php';

$navPrefix  = $navPrefix ?? '';
$headerPdo  = getDBConnection();
$siteName   = getSetting($headerPdo, 'site_name', 'BlueInk Blog');
$siteDesc   = getSetting($headerPdo, 'site_description', 'BlueInk Blog is a modern editorial blogging platform where writers publish stories and connect through comments.');
$pageTitle  = isset($pageTitle) && $pageTitle !== '' ? $pageTitle . ' — ' . $siteName : $siteName;
$activePage = $activePage ?? '';
$bodyClass  = $bodyClass ?? '';

if (isLoggedIn()) {
    syncSessionUser($headerPdo);
}
$navUser     = currentUser();
$unreadCount = $navUser ? getUnreadNotificationCount($headerPdo, (int) $navUser['id']) : 0;
$flashes     = getFlashes();
$extraHead   = $extraHead ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?></title>
    <meta name="description" content="<?= e($metaDescription ?? $siteDesc) ?>">
    <link rel="alternate" type="application/rss+xml" title="<?= e($siteName) ?> RSS Feed" href="<?= e($navPrefix . 'rss.php') ?>">
    <?= $extraHead ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,600;0,700;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e($navPrefix . 'assets/css/style.css') ?>">
</head>
<body class="<?= e($bodyClass) ?>" data-csrf="<?= e(isLoggedIn() ? getCsrfToken() : '') ?>" data-base="<?= e($navPrefix) ?>">

<header class="site-header" id="siteHeader">
    <div class="container header-inner">
        <a href="<?= e($navPrefix . 'index.php') ?>" class="brand" aria-label="<?= e($siteName) ?> Home">
            <span class="brand-mark" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 19l7-7 3 3-7 7-3-3z"></path>
                    <path d="M18 13l-1.5-7.5L2 2l3.5 14.5L13 18l5-5z"></path>
                    <path d="M2 2l7.586 7.586"></path>
                    <circle cx="11" cy="11" r="2"></circle>
                </svg>
            </span>
            <span class="brand-text">BLUE<span>INK</span></span>
        </a>

        <nav class="site-nav" id="siteNav" aria-label="Primary Navigation">
            <ul class="nav-links">
                <li><a href="<?= e($navPrefix . 'index.php') ?>" class="nav-link<?= $activePage === 'home' ? ' active' : '' ?>">Home</a></li>
                <li><a href="<?= e($navPrefix . 'categories.php') ?>" class="nav-link<?= $activePage === 'categories' ? ' active' : '' ?>">Categories</a></li>
                <?php if ($navUser): ?>
                    <li><a href="<?= e($navPrefix . 'reading_list.php') ?>" class="nav-link<?= $activePage === 'reading_list' ? ' active' : '' ?>">Reading List</a></li>
                    <li><a href="<?= e($navPrefix . 'following.php') ?>" class="nav-link<?= $activePage === 'following' ? ' active' : '' ?>">Following</a></li>
                    <?php if (canAuthor()): ?>
                        <li><a href="<?= e($navPrefix . 'dashboard.php') ?>" class="nav-link<?= $activePage === 'dashboard' ? ' active' : '' ?>">Dashboard</a></li>
                    <?php endif; ?>
                    <?php if (isAdmin()): ?>
                        <li><a href="<?= e($navPrefix . 'admin/index.php') ?>" class="nav-link nav-link-admin<?= $activePage === 'admin' ? ' active' : '' ?>">Admin</a></li>
                    <?php endif; ?>
                <?php endif; ?>
            </ul>

            <div class="nav-actions">
                <?php if ($navUser): ?>
                    <a href="<?= e($navPrefix . 'notifications.php') ?>" class="icon-nav-btn<?= $activePage === 'notifications' ? ' active' : '' ?>" title="Notifications" aria-label="Notifications<?= $unreadCount > 0 ? ', ' . $unreadCount . ' unread' : '' ?>">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                        <?php if ($unreadCount > 0): ?>
                            <span class="notif-dot" id="navUnreadBadge"><?= $unreadCount > 99 ? '99+' : $unreadCount ?></span>
                        <?php endif; ?>
                    </a>
                    <a href="<?= e($navPrefix . 'profile.php') ?>" class="user-pill" title="Manage profile: <?= e($navUser['username']) ?> (<?= e($navUser['role']) ?>)">
                        <?= renderAvatar($navUser['username'], $navUser['avatar'] ?? null, 'avatar-sm') ?>
                        <span class="user-pill-name"><?= e($navUser['username']) ?></span>
                    </a>
                    <form action="<?= e($navPrefix . 'logout.php') ?>" method="POST" class="inline-form">
                        <?= csrfField() ?>
                        <button type="submit" class="btn btn-outline btn-sm">Log Out</button>
                    </form>
                <?php else: ?>
                    <a href="<?= e($navPrefix . 'login.php') ?>" class="btn btn-ghost btn-sm<?= $activePage === 'login' ? ' active' : '' ?>">Log In</a>
                    <a href="<?= e($navPrefix . 'register.php') ?>" class="btn btn-primary btn-sm">Get Started</a>
                <?php endif; ?>
            </div>
        </nav>

        <!-- Mobile Menu Toggle -->
        <button
            type="button"
            class="mobile-toggle"
            id="mobileToggle"
            aria-label="Toggle navigation menu"
            aria-expanded="false"
            aria-controls="siteNav"
        >
            <span></span>
            <span></span>
            <span></span>
        </button>
    </div>
</header>

<main class="site-main">
    <?php if (!empty($flashes)): ?>
        <div class="container flash-stack" role="status" aria-live="polite">
            <?php foreach ($flashes as $flash): ?>
                <?php
                $allowedTypes = ['success', 'error', 'warning', 'info'];
                $flashType = in_array($flash['type'], $allowedTypes, true) ? $flash['type'] : 'info';
                ?>
                <div class="alert alert-<?= e($flashType) ?>" data-flash>
                    <span class="alert-icon" aria-hidden="true">
                        <?php if ($flashType === 'success'): ?>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>
                        <?php elseif ($flashType === 'error'): ?>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                        <?php elseif ($flashType === 'warning'): ?>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                        <?php else: ?>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                        <?php endif; ?>
                    </span>
                    <span class="alert-text"><?= e($flash['message']) ?></span>
                    <button type="button" class="alert-close" aria-label="Dismiss message">&times;</button>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
