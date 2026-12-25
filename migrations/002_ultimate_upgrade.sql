-- ============================================================
-- BlueInk Blog Platform — Safe Additive Migration 002
-- Ultimate Upgrade: RBAC, Social Engagement, Publishing Tools,
-- Analytics, Moderation, Settings, Audit Logs, Newsletter.
--
-- NON-DESTRUCTIVE: Preserves all existing users, posts, comments,
-- categories, tags, and post_tags.
-- Compatible with MariaDB 10.3+ (XAMPP) and MySQL 8.0+
-- ============================================================

USE `blog_platform`;

-- 1. Extend `users` with role, account status, and last_login_at
-- Existing users default to 'author' so they retain authoring access.
-- New self-registrations are assigned by site_settings.default_user_role.
ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `role` ENUM('admin', 'author', 'reader') NOT NULL DEFAULT 'author' AFTER `password`,
  ADD COLUMN IF NOT EXISTS `status` ENUM('active', 'suspended') NOT NULL DEFAULT 'active' AFTER `role`,
  ADD COLUMN IF NOT EXISTS `last_login_at` TIMESTAMP NULL DEFAULT NULL AFTER `created_at`;

ALTER TABLE `users`
  ADD INDEX IF NOT EXISTS `idx_users_role` (`role`),
  ADD INDEX IF NOT EXISTS `idx_users_status` (`status`);

-- 2. Extend `posts` with scheduled publishing, slugs, excerpt, and SEO fields
ALTER TABLE `posts`
  MODIFY COLUMN `status` ENUM('draft', 'scheduled', 'published') NOT NULL DEFAULT 'published',
  ADD COLUMN IF NOT EXISTS `slug` VARCHAR(220) NULL DEFAULT NULL AFTER `title`,
  ADD COLUMN IF NOT EXISTS `excerpt` VARCHAR(500) NULL DEFAULT NULL AFTER `content`,
  ADD COLUMN IF NOT EXISTS `seo_title` VARCHAR(200) NULL DEFAULT NULL AFTER `excerpt`,
  ADD COLUMN IF NOT EXISTS `meta_description` VARCHAR(320) NULL DEFAULT NULL AFTER `seo_title`,
  ADD COLUMN IF NOT EXISTS `scheduled_at` DATETIME NULL DEFAULT NULL AFTER `is_featured`,
  ADD COLUMN IF NOT EXISTS `published_at` DATETIME NULL DEFAULT NULL AFTER `scheduled_at`;

ALTER TABLE `posts`
  ADD UNIQUE INDEX IF NOT EXISTS `uniq_posts_slug` (`slug`),
  ADD INDEX IF NOT EXISTS `idx_posts_scheduled_at` (`scheduled_at`),
  ADD INDEX IF NOT EXISTS `idx_posts_published_at` (`published_at`);

-- Backfill published_at for any existing published posts without touching drafts
UPDATE `posts`
SET `published_at` = `created_at`
WHERE `status` = 'published' AND `published_at` IS NULL;

-- 3. Extend `comments` with moderation visibility status
ALTER TABLE `comments`
  ADD COLUMN IF NOT EXISTS `status` ENUM('visible', 'hidden') NOT NULL DEFAULT 'visible' AFTER `comment`,
  ADD COLUMN IF NOT EXISTS `moderated_by` INT UNSIGNED NULL DEFAULT NULL AFTER `status`;

ALTER TABLE `comments`
  ADD INDEX IF NOT EXISTS `idx_comments_status` (`status`);

-- 4. Likes (one like per user per post)
CREATE TABLE IF NOT EXISTS `post_likes` (
  `post_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`post_id`, `user_id`),
  KEY `idx_post_likes_user_id` (`user_id`),
  KEY `idx_post_likes_created_at` (`created_at`),
  CONSTRAINT `fk_post_likes_post` FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_post_likes_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Bookmarks / Reading List (one bookmark per user per post)
CREATE TABLE IF NOT EXISTS `bookmarks` (
  `post_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`post_id`, `user_id`),
  KEY `idx_bookmarks_user_id` (`user_id`),
  CONSTRAINT `fk_bookmarks_post` FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_bookmarks_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Author Following
CREATE TABLE IF NOT EXISTS `user_follows` (
  `follower_id` INT UNSIGNED NOT NULL,
  `author_id` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`follower_id`, `author_id`),
  KEY `idx_user_follows_author_id` (`author_id`),
  KEY `idx_user_follows_created_at` (`created_at`),
  CONSTRAINT `fk_follows_follower` FOREIGN KEY (`follower_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_follows_author` FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Notifications
CREATE TABLE IF NOT EXISTS `notifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `actor_id` INT UNSIGNED NULL DEFAULT NULL,
  `type` VARCHAR(40) NOT NULL,
  `entity_type` VARCHAR(30) NULL DEFAULT NULL,
  `entity_id` INT UNSIGNED NULL DEFAULT NULL,
  `message` VARCHAR(255) NOT NULL,
  `link_url` VARCHAR(255) NULL DEFAULT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notifications_user_read` (`user_id`, `is_read`),
  KEY `idx_notifications_dedup` (`user_id`, `actor_id`, `type`, `entity_type`, `entity_id`),
  KEY `idx_notifications_created_at` (`created_at`),
  CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_notifications_actor` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Reading History & Progress
CREATE TABLE IF NOT EXISTS `reading_history` (
  `user_id` INT UNSIGNED NOT NULL,
  `post_id` INT UNSIGNED NOT NULL,
  `progress_percent` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `last_read_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`, `post_id`),
  KEY `idx_reading_history_last_read` (`user_id`, `last_read_at`),
  CONSTRAINT `fk_history_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_history_post` FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Reports & Moderation Queue
CREATE TABLE IF NOT EXISTS `reports` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reporter_id` INT UNSIGNED NOT NULL,
  `target_type` ENUM('post', 'comment') NOT NULL,
  `target_id` INT UNSIGNED NOT NULL,
  `reason` ENUM('spam', 'harassment', 'inappropriate', 'misinformation', 'other') NOT NULL,
  `details` VARCHAR(1000) NULL DEFAULT NULL,
  `status` ENUM('pending', 'resolved', 'dismissed') NOT NULL DEFAULT 'pending',
  `reviewed_by` INT UNSIGNED NULL DEFAULT NULL,
  `resolution_notes` VARCHAR(500) NULL DEFAULT NULL,
  `reviewed_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_reports_status` (`status`),
  KEY `idx_reports_target` (`target_type`, `target_id`),
  KEY `idx_reports_reporter` (`reporter_id`, `created_at`),
  CONSTRAINT `fk_reports_reporter` FOREIGN KEY (`reporter_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_reports_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Post Revision History
CREATE TABLE IF NOT EXISTS `post_revisions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `post_id` INT UNSIGNED NOT NULL,
  `editor_id` INT UNSIGNED NULL DEFAULT NULL,
  `title` VARCHAR(200) NOT NULL,
  `excerpt` VARCHAR(500) NULL DEFAULT NULL,
  `content` MEDIUMTEXT NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_revisions_post_id` (`post_id`, `created_at`),
  CONSTRAINT `fk_revisions_post` FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_revisions_editor` FOREIGN KEY (`editor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Daily Post Views Analytics Table
CREATE TABLE IF NOT EXISTS `post_daily_stats` (
  `post_id` INT UNSIGNED NOT NULL,
  `stat_date` DATE NOT NULL,
  `views` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`post_id`, `stat_date`),
  KEY `idx_post_daily_stats_date` (`stat_date`),
  CONSTRAINT `fk_daily_stats_post` FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Platform Settings
CREATE TABLE IF NOT EXISTS `site_settings` (
  `setting_key` VARCHAR(80) NOT NULL,
  `setting_value` TEXT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `site_settings` (`setting_key`, `setting_value`) VALUES
  ('site_name', 'BlueInk Blog'),
  ('site_description', 'A modern dark editorial blogging platform for thoughtful writers and engaged readers.'),
  ('site_base_url', 'http://localhost/blog_platform'),
  ('allow_registration', '1'),
  ('default_user_role', 'reader'),
  ('allow_comments', '1'),
  ('require_comment_login', '1'),
  ('auto_hide_reported_threshold', '0'),
  ('default_post_status', 'draft'),
  ('posts_per_page', '9'),
  ('seo_default_keywords', 'blog, writing, technology, tutorials, design, editorial'),
  ('newsletter_enabled', '1'),
  ('newsletter_from_email', '');

-- 13. Audit / Activity Logs (Admin-only readable, append-only)
CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `admin_id` INT UNSIGNED NULL DEFAULT NULL,
  `action` VARCHAR(80) NOT NULL,
  `target_type` VARCHAR(40) NULL DEFAULT NULL,
  `target_id` INT UNSIGNED NULL DEFAULT NULL,
  `details` TEXT NULL,
  `ip_address` VARCHAR(45) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_admin` (`admin_id`),
  KEY `idx_audit_action` (`action`),
  KEY `idx_audit_created_at` (`created_at`),
  CONSTRAINT `fk_audit_admin` FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. Newsletter Subscribers
CREATE TABLE IF NOT EXISTS `newsletter_subscribers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email` VARCHAR(120) NOT NULL,
  `status` ENUM('subscribed', 'unsubscribed') NOT NULL DEFAULT 'subscribed',
  `unsubscribe_token` VARCHAR(64) NOT NULL,
  `consent_given` TINYINT(1) NOT NULL DEFAULT 1,
  `subscribed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `unsubscribed_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_newsletter_email` (`email`),
  UNIQUE KEY `uniq_newsletter_token` (`unsubscribe_token`),
  KEY `idx_newsletter_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. Lightweight Rate Limiting Table
CREATE TABLE IF NOT EXISTS `rate_limits` (
  `action_key` VARCHAR(120) NOT NULL,
  `attempts` INT UNSIGNED NOT NULL DEFAULT 1,
  `window_started_at` DATETIME NOT NULL,
  PRIMARY KEY (`action_key`),
  KEY `idx_rate_limits_window` (`window_started_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
