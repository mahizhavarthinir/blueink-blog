<?php
/**
 * Reusable Site Footer, Newsletter Form & Confirmation Modal
 */
$footerPrefix   = $navPrefix ?? '';
$footerUser     = currentUser();
$footerPdo      = isset($headerPdo) && $headerPdo instanceof PDO ? $headerPdo : getDBConnection();
$showNewsletter = getSetting($footerPdo, 'newsletter_enabled', '1') === '1';
?>
</main>

<footer class="site-footer">
    <div class="container footer-grid footer-grid-4">
        <div class="footer-brand-col">
            <a href="<?= e($footerPrefix . 'index.php') ?>" class="brand footer-brand">
                <span class="brand-mark" aria-hidden="true">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 19l7-7 3 3-7 7-3-3z"></path>
                        <path d="M18 13l-1.5-7.5L2 2l3.5 14.5L13 18l5-5z"></path>
                        <path d="M2 2l7.586 7.586"></path>
                        <circle cx="11" cy="11" r="2"></circle>
                    </svg>
                </span>
                <span class="brand-text">BLUE<span>INK</span></span>
            </a>
            <p class="footer-desc">
                A modern editorial blogging platform for thoughtful writers, curious readers, and meaningful discussions.
            </p>
            <div class="footer-socials" aria-label="Social links">
                <a href="https://github.com" target="_blank" rel="noopener noreferrer" class="social-link" aria-label="GitHub">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 .5C5.65.5.5 5.65.5 12c0 5.08 3.29 9.39 7.86 10.91.58.11.79-.25.79-.55v-2.16c-3.2.7-3.87-1.36-3.87-1.36-.52-1.33-1.28-1.69-1.28-1.69-1.04-.71.08-.7.08-.7 1.15.08 1.76 1.18 1.76 1.18 1.02 1.75 2.68 1.25 3.33.95.1-.74.4-1.25.73-1.54-2.55-.29-5.24-1.28-5.24-5.68 0-1.25.45-2.28 1.18-3.08-.12-.29-.51-1.46.11-3.04 0 0 .97-.31 3.17 1.18a11 11 0 0 1 5.76 0c2.2-1.49 3.17-1.18 3.17-1.18.62 1.58.23 2.75.11 3.04.74.8 1.18 1.83 1.18 3.08 0 4.41-2.69 5.39-5.25 5.67.41.36.78 1.06.78 2.14v3.17c0 .31.21.67.8.55A11.51 11.51 0 0 0 23.5 12C23.5 5.65 18.35.5 12 .5z"/></svg>
                </a>
                <a href="https://linkedin.com" target="_blank" rel="noopener noreferrer" class="social-link" aria-label="LinkedIn">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M4.98 3.5a2.5 2.5 0 1 1 0 5 2.5 2.5 0 0 1 0-5zM3 9h4v12H3V9zm7 0h3.8v1.7h.05c.53-1 1.83-2.05 3.77-2.05C21.6 8.65 22 11.3 22 14.7V21h-4v-5.6c0-1.33-.02-3.04-1.85-3.04-1.86 0-2.15 1.45-2.15 2.94V21h-4V9z"/></svg>
                </a>
                <a href="<?= e($footerPrefix . 'rss.php') ?>" class="social-link" aria-label="RSS Feed" title="RSS Feed">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 11a9 9 0 0 1 9 9"/><path d="M4 4a16 16 0 0 1 16 16"/><circle cx="5" cy="19" r="1"/></svg>
                </a>
            </div>
        </div>

        <div class="footer-col">
            <h4>Explore</h4>
            <ul>
                <li><a href="<?= e($footerPrefix . 'index.php') ?>">All Articles</a></li>
                <li><a href="<?= e($footerPrefix . 'categories.php') ?>">Categories</a></li>
                <li><a href="<?= e($footerPrefix . 'rss.php') ?>">RSS Feed</a></li>
                <li><a href="<?= e($footerPrefix . 'sitemap.php') ?>">XML Sitemap</a></li>
            </ul>
        </div>

        <div class="footer-col">
            <h4>Account</h4>
            <ul>
                <?php if ($footerUser): ?>
                    <li><a href="<?= e($footerPrefix . 'reading_list.php') ?>">Reading List</a></li>
                    <li><a href="<?= e($footerPrefix . 'following.php') ?>">Following</a></li>
                    <li><a href="<?= e($footerPrefix . 'notifications.php') ?>">Notifications</a></li>
                    <li><a href="<?= e($footerPrefix . 'profile.php') ?>">My Profile</a></li>
                    <?php if (canAuthor()): ?>
                        <li><a href="<?= e($footerPrefix . 'dashboard.php') ?>">Author Studio</a></li>
                    <?php endif; ?>
                <?php else: ?>
                    <li><a href="<?= e($footerPrefix . 'login.php') ?>">Log In</a></li>
                    <li><a href="<?= e($footerPrefix . 'register.php') ?>">Create Account</a></li>
                <?php endif; ?>
            </ul>
        </div>

        <?php if ($showNewsletter): ?>
        <div class="footer-col footer-newsletter">
            <h4>Newsletter</h4>
            <p class="footer-news-text">Get notified about curated stories. Unsubscribe anytime.</p>
            <form action="<?= e($footerPrefix . 'newsletter_action.php') ?>" method="POST" class="newsletter-form">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="subscribe">
                <label for="footerNewsletterEmail" class="sr-only">Email address</label>
                <input type="email" id="footerNewsletterEmail" name="email" class="form-control" placeholder="you@example.com" maxlength="120" required>
                <label class="checkbox-inline" style="margin:6px 0 8px; font-size:0.75rem;">
                    <input type="checkbox" name="consent" value="1" required>
                    <span>I consent to receive BlueInk updates.</span>
                </label>
                <button type="submit" class="btn btn-primary btn-sm btn-block">Subscribe</button>
            </form>
        </div>
        <?php endif; ?>
    </div>

    <div class="footer-bottom">
        <div class="container footer-bottom-inner">
            <p>&copy; <?= date('Y') ?> <?= e(getSetting($footerPdo, 'site_name', 'BlueInk Blog')) ?>. Built with PHP, PDO &amp; MariaDB.</p>
            <p class="footer-note">Powered by BlueInk Publishing Engine</p>
        </div>
    </div>
</footer>

<!-- Reusable Confirmation Modal -->
<div class="modal-backdrop" id="deleteModal" hidden aria-hidden="true">
    <div class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="deleteModalTitle">
        <div class="modal-icon-danger" aria-hidden="true">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <polyline points="3 6 5 6 21 6"></polyline>
                <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"></path>
                <path d="M10 11v6"></path>
                <path d="M14 11v6"></path>
                <path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"></path>
            </svg>
        </div>
        <h3 id="deleteModalTitle">Delete this blog post?</h3>
        <p class="modal-message" id="deleteModalMessage">
            This action cannot be undone. The post and all of its comments will be permanently removed.
        </p>
        <div class="modal-actions">
            <button type="button" class="btn btn-outline" id="deleteModalCancel">Cancel</button>
            <button type="button" class="btn btn-danger" id="deleteModalConfirm">Yes, Delete</button>
        </div>
    </div>
</div>

<script src="<?= e($footerPrefix . 'assets/js/script.js') ?>"></script>
</body>
</html>
