-- Milo v17.0 Mega Upgrade Migration (MySQL 8+ / MariaDB 10.3+)
USE `social_mvp`;

SET NAMES utf8mb4;

ALTER TABLE `users`
    ADD COLUMN IF NOT EXISTS `cover_path` VARCHAR(255) NULL DEFAULT NULL AFTER `avatar_path`,
    ADD COLUMN IF NOT EXISTS `vip_monthly_uzs` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `cover_path`;

ALTER TABLE `posts`
    ADD COLUMN IF NOT EXISTS `visibility` ENUM('public', 'close_friends', 'vip', 'archived') NOT NULL DEFAULT 'public' AFTER `ama_question_text`,
    ADD COLUMN IF NOT EXISTS `quiz_question` VARCHAR(255) NULL DEFAULT NULL AFTER `visibility`,
    ADD COLUMN IF NOT EXISTS `quiz_options_json` TEXT NULL DEFAULT NULL AFTER `quiz_question`,
    ADD COLUMN IF NOT EXISTS `quiz_answer_idx` TINYINT UNSIGNED NULL DEFAULT NULL AFTER `quiz_options_json`,
    ADD COLUMN IF NOT EXISTS `quiz_reward_coins` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `quiz_answer_idx`;

ALTER TABLE `stories`
    ADD COLUMN IF NOT EXISTS `video_path` VARCHAR(255) NULL DEFAULT NULL AFTER `image_path`,
    ADD COLUMN IF NOT EXISTS `visibility` ENUM('public', 'close_friends') NOT NULL DEFAULT 'public' AFTER `video_path`;

ALTER TABLE `messages`
    ADD COLUMN IF NOT EXISTS `video_note_path` VARCHAR(255) NULL DEFAULT NULL AFTER `audio_path`,
    ADD COLUMN IF NOT EXISTS `file_path` VARCHAR(255) NULL DEFAULT NULL AFTER `video_note_path`,
    ADD COLUMN IF NOT EXISTS `file_name` VARCHAR(160) NULL DEFAULT NULL AFTER `file_path`,
    ADD COLUMN IF NOT EXISTS `file_size` INT UNSIGNED NULL DEFAULT NULL AFTER `file_name`,
    ADD COLUMN IF NOT EXISTS `forwarded_from_username` VARCHAR(40) NULL DEFAULT NULL AFTER `file_size`,
    ADD COLUMN IF NOT EXISTS `is_pinned` TINYINT(1) NOT NULL DEFAULT 0 AFTER `forwarded_from_username`;

ALTER TABLE `chat_group_messages`
    ADD COLUMN IF NOT EXISTS `file_path` VARCHAR(255) NULL DEFAULT NULL AFTER `audio_path`,
    ADD COLUMN IF NOT EXISTS `file_name` VARCHAR(160) NULL DEFAULT NULL AFTER `file_path`,
    ADD COLUMN IF NOT EXISTS `file_size` INT UNSIGNED NULL DEFAULT NULL AFTER `file_name`,
    ADD COLUMN IF NOT EXISTS `forwarded_from_username` VARCHAR(40) NULL DEFAULT NULL AFTER `file_size`,
    ADD COLUMN IF NOT EXISTS `is_pinned` TINYINT(1) NOT NULL DEFAULT 0 AFTER `forwarded_from_username`;

ALTER TABLE `live_streams`
    ADD COLUMN IF NOT EXISTS `guest_id` INT UNSIGNED NULL DEFAULT NULL AFTER `challenger_id`;

CREATE TABLE IF NOT EXISTS `close_friends` (
    `user_id` INT UNSIGNED NOT NULL,
    `friend_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`user_id`, `friend_id`),
    CONSTRAINT `fk_cf_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cf_friend` FOREIGN KEY (`friend_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `story_highlights` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(60) NOT NULL,
    `cover_color` VARCHAR(20) NOT NULL DEFAULT '#2563eb',
    `cover_image` VARCHAR(255) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_sh_user` (`user_id`, `id`),
    CONSTRAINT `fk_sh_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `story_highlight_items` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `highlight_id` INT UNSIGNED NOT NULL,
    `story_id` INT UNSIGNED NULL DEFAULT NULL,
    `text_content` VARCHAR(300) NULL DEFAULT NULL,
    `bg_color` VARCHAR(20) NOT NULL DEFAULT '#2563eb',
    `image_path` VARCHAR(255) NULL DEFAULT NULL,
    `video_path` VARCHAR(255) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_shi_hl` (`highlight_id`, `id`),
    CONSTRAINT `fk_shi_hl` FOREIGN KEY (`highlight_id`) REFERENCES `story_highlights` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `creator_subscriptions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `subscriber_id` INT UNSIGNED NOT NULL,
    `creator_id` INT UNSIGNED NOT NULL,
    `amount_uzs` INT UNSIGNED NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_cs_sub_creator` (`subscriber_id`, `creator_id`, `expires_at`),
    KEY `idx_cs_creator` (`creator_id`),
    CONSTRAINT `fk_cs_sub` FOREIGN KEY (`subscriber_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cs_creator` FOREIGN KEY (`creator_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payout_requests` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `amount_uzs` INT UNSIGNED NOT NULL,
    `card_number` VARCHAR(32) NOT NULL,
    `card_holder` VARCHAR(80) NOT NULL,
    `status` ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    `admin_note` VARCHAR(255) NULL DEFAULT NULL,
    `processed_by` INT UNSIGNED NULL DEFAULT NULL,
    `processed_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_payout_status` (`status`, `id`),
    KEY `idx_payout_user` (`user_id`, `id`),
    CONSTRAINT `fk_payout_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `quiz_answers` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `post_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `selected_idx` TINYINT UNSIGNED NOT NULL,
    `is_correct` TINYINT(1) NOT NULL DEFAULT 0,
    `reward_coins` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_quiz_post_user` (`post_id`, `user_id`),
    CONSTRAINT `fk_qa_post` FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_qa_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `conversation_prefs` (
    `user_id` INT UNSIGNED NOT NULL,
    `partner_id` INT UNSIGNED NOT NULL,
    `folder` ENUM('personal', 'archive') NOT NULL DEFAULT 'personal',
    `is_archived` TINYINT(1) NOT NULL DEFAULT 0,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`user_id`, `partner_id`),
    CONSTRAINT `fk_cp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cp_partner` FOREIGN KEY (`partner_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `watch_parties` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `host_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(140) NOT NULL,
    `media_url` VARCHAR(500) NULL DEFAULT NULL,
    `media_path` VARCHAR(255) NULL DEFAULT NULL,
    `is_playing` TINYINT(1) NOT NULL DEFAULT 0,
    `playback_time` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    `status` ENUM('active', 'ended') NOT NULL DEFAULT 'active',
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_wp_status` (`status`, `id`),
    CONSTRAINT `fk_wp_host` FOREIGN KEY (`host_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `watch_party_messages` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `party_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `content` VARCHAR(400) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_wpm_party` (`party_id`, `id`),
    CONSTRAINT `fk_wpm_party` FOREIGN KEY (`party_id`) REFERENCES `watch_parties` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_wpm_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
