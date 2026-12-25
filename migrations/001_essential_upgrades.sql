-- ============================================================
-- BlueInk Blog Platform — Safe Additive Migration 001
-- Adds: User profile fields, Categories, Tags, Post Tags,
--       Cover images, Draft/Publish status, Featured, Views,
--       and Nested Comment Replies + Edited timestamps.
--
-- Compatible with MariaDB 10.3+ (XAMPP) and MySQL 8.0+
-- NON-DESTRUCTIVE: Preserves all existing users, posts, and comments.
-- ============================================================

USE `blog_platform`;

-- 1. Extend `users` table with profile biography and avatar path
ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `bio` TEXT NULL DEFAULT NULL AFTER `password`,
  ADD COLUMN IF NOT EXISTS `avatar` VARCHAR(255) NULL DEFAULT NULL AFTER `bio`;

-- 2. Create `categories` table
CREATE TABLE IF NOT EXISTS `categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(60) NOT NULL,
  `slug` VARCHAR(80) NOT NULL,
  `description` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_categories_slug` (`slug`),
  UNIQUE KEY `uniq_categories_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed default categories idempotently (safe to re-run)
INSERT IGNORE INTO `categories` (`name`, `slug`, `description`) VALUES
  ('Technology', 'technology', 'Software, AI, gadgets, and the future of computing.'),
  ('Web Development', 'web-development', 'HTML, CSS, JavaScript, PHP, databases, and full-stack guides.'),
  ('Design', 'design', 'UI/UX design, typography, accessibility, and creative workflows.'),
  ('Tutorials', 'tutorials', 'Step-by-step walkthroughs and beginner-friendly how-to articles.'),
  ('Productivity', 'productivity', 'Tools, habits, and strategies for focused, effective work.'),
  ('Career', 'career', 'Internships, portfolios, interviews, and learning paths.'),
  ('Lifestyle', 'lifestyle', 'Stories, reflections, travel, and everyday inspiration.'),
  ('News', 'news', 'Updates, releases, and notable industry announcements.');

-- 3. Create `tags` table
CREATE TABLE IF NOT EXISTS `tags` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(50) NOT NULL,
  `slug` VARCHAR(60) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_tags_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Extend `posts` table (existing posts default to 'published')
ALTER TABLE `posts`
  ADD COLUMN IF NOT EXISTS `category_id` INT UNSIGNED NULL DEFAULT NULL AFTER `user_id`,
  ADD COLUMN IF NOT EXISTS `cover_image` VARCHAR(255) NULL DEFAULT NULL AFTER `content`,
  ADD COLUMN IF NOT EXISTS `status` ENUM('draft', 'published') NOT NULL DEFAULT 'published' AFTER `cover_image`,
  ADD COLUMN IF NOT EXISTS `is_featured` TINYINT(1) NOT NULL DEFAULT 0 AFTER `status`,
  ADD COLUMN IF NOT EXISTS `views` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `is_featured`;

-- Add indexes and FK safely on MariaDB
ALTER TABLE `posts`
  ADD INDEX IF NOT EXISTS `idx_posts_category_id` (`category_id`),
  ADD INDEX IF NOT EXISTS `idx_posts_status` (`status`),
  ADD INDEX IF NOT EXISTS `idx_posts_featured` (`is_featured`),
  ADD INDEX IF NOT EXISTS `idx_posts_views` (`views`);

-- Ensure foreign key fk_posts_category exists (idempotent via INFORMATION_SCHEMA)
SET @fk_posts_cat := (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE()
    AND TABLE_NAME = 'posts'
    AND CONSTRAINT_NAME = 'fk_posts_category'
);
SET @sql_fk_posts_cat := IF(
  @fk_posts_cat = 0,
  'ALTER TABLE `posts` ADD CONSTRAINT `fk_posts_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL ON UPDATE CASCADE',
  'SELECT 1'
);
PREPARE stmt FROM @sql_fk_posts_cat;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 5. Create `post_tags` pivot table
CREATE TABLE IF NOT EXISTS `post_tags` (
  `post_id` INT UNSIGNED NOT NULL,
  `tag_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`post_id`, `tag_id`),
  KEY `idx_post_tags_tag_id` (`tag_id`),
  CONSTRAINT `fk_post_tags_post`
    FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE,
  CONSTRAINT `fk_post_tags_tag`
    FOREIGN KEY (`tag_id`) REFERENCES `tags` (`id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Extend `comments` table for nested replies and edit tracking
ALTER TABLE `comments`
  ADD COLUMN IF NOT EXISTS `parent_id` INT UNSIGNED NULL DEFAULT NULL AFTER `user_id`,
  ADD COLUMN IF NOT EXISTS `updated_at` TIMESTAMP NULL DEFAULT NULL AFTER `created_at`;

ALTER TABLE `comments`
  ADD INDEX IF NOT EXISTS `idx_comments_parent_id` (`parent_id`);

-- Ensure self-referencing foreign key fk_comments_parent exists
SET @fk_comments_parent := (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE()
    AND TABLE_NAME = 'comments'
    AND CONSTRAINT_NAME = 'fk_comments_parent'
);
SET @sql_fk_comments_parent := IF(
  @fk_comments_parent = 0,
  'ALTER TABLE `comments` ADD CONSTRAINT `fk_comments_parent` FOREIGN KEY (`parent_id`) REFERENCES `comments` (`id`) ON DELETE CASCADE ON UPDATE CASCADE',
  'SELECT 1'
);
PREPARE stmt FROM @sql_fk_comments_parent;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
