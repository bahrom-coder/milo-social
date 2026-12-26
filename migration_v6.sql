-- Subtext: v5.0 dan v6.0 ga (Context Notes, Threads, DM Reply/Edit/Delete, Spaces, Carousel, Views, Scheduled/Drafts, Link Preview, Sessions, Private Account, Pin & Badges)
SET NAMES utf8mb4;
SET time_zone = '+00:00';

ALTER TABLE `users`
    ADD COLUMN `is_private` TINYINT(1) NOT NULL DEFAULT 0 AFTER `two_factor_enabled`,
    ADD COLUMN `pinned_post_id` INT UNSIGNED NULL DEFAULT NULL AFTER `is_private`;

ALTER TABLE `user_tokens`
    ADD COLUMN `device_label` VARCHAR(120) NULL DEFAULT NULL AFTER `token`,
    ADD COLUMN `ip_address` VARCHAR(45) NULL DEFAULT NULL AFTER `device_label`,
    ADD COLUMN `last_used_at` DATETIME NULL DEFAULT NULL AFTER `ip_address`;

ALTER TABLE `posts`
    ADD COLUMN `status` ENUM('published', 'draft', 'scheduled') NOT NULL DEFAULT 'published' AFTER `repost_of_id`,
    ADD COLUMN `scheduled_at` DATETIME NULL DEFAULT NULL AFTER `status`,
    ADD COLUMN `views_count` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `scheduled_at`,
    ADD COLUMN `link_preview_json` TEXT NULL DEFAULT NULL AFTER `views_count`,
    ADD KEY `idx_posts_status_sched` (`status`, `scheduled_at`);

ALTER TABLE `comments`
    ADD COLUMN `parent_comment_id` INT UNSIGNED NULL DEFAULT NULL AFTER `user_id`,
    ADD KEY `idx_comments_parent` (`parent_comment_id`),
    ADD CONSTRAINT `fk_comments_parent` FOREIGN KEY (`parent_comment_id`) REFERENCES `comments` (`id`) ON DELETE CASCADE;

ALTER TABLE `messages`
    ADD COLUMN `reply_to_id` INT UNSIGNED NULL DEFAULT NULL AFTER `receiver_id`,
    ADD COLUMN `updated_at` DATETIME NULL DEFAULT NULL AFTER `is_read`,
    ADD COLUMN `is_deleted` TINYINT(1) NOT NULL DEFAULT 0 AFTER `updated_at`,
    ADD KEY `idx_msg_reply` (`reply_to_id`);

ALTER TABLE `notifications`
    MODIFY COLUMN `type` ENUM('like', 'comment', 'follow', 'mention', 'repost', 'message', 'call', 'live', 'follow_request') NOT NULL;

ALTER TABLE `rtc_signals`
    MODIFY COLUMN `channel_type` ENUM('call', 'stream', 'space') NOT NULL;

-- Ko'p rasmli galereya
CREATE TABLE IF NOT EXISTS `post_media` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `post_id` INT UNSIGNED NOT NULL,
    `file_path` VARCHAR(255) NOT NULL,
    `sort_order` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_pm_post` (`post_id`, `sort_order`),
    CONSTRAINT `fk_pm_post` FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Subtext / Context Notes va ovozlar
CREATE TABLE IF NOT EXISTS `post_context_notes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `post_id` INT UNSIGNED NOT NULL,
    `author_id` INT UNSIGNED NOT NULL,
    `note_text` VARCHAR(500) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_pcn_post` (`post_id`),
    CONSTRAINT `fk_pcn_post` FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pcn_author` FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `context_note_votes` (
    `note_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `is_helpful` TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (`note_id`, `user_id`),
    CONSTRAINT `fk_cnv_note` FOREIGN KEY (`note_id`) REFERENCES `post_context_notes` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cnv_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Yopiq profilga obuna so'rovlari
CREATE TABLE IF NOT EXISTS `follow_requests` (
    `requester_id` INT UNSIGNED NOT NULL,
    `target_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`requester_id`, `target_id`),
    KEY `idx_fr_target` (`target_id`),
    CONSTRAINT `fk_fr_requester` FOREIGN KEY (`requester_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_fr_target` FOREIGN KEY (`target_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Audio Xonalar (Voice Spaces)
CREATE TABLE IF NOT EXISTS `audio_spaces` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `host_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(140) NOT NULL,
    `status` ENUM('live', 'ended') NOT NULL DEFAULT 'live',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `ended_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_spaces_status` (`status`),
    CONSTRAINT `fk_spaces_host` FOREIGN KEY (`host_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `audio_space_participants` (
    `space_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `role` ENUM('host', 'speaker', 'listener') NOT NULL DEFAULT 'listener',
    `hand_raised` TINYINT(1) NOT NULL DEFAULT 0,
    `joined_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`space_id`, `user_id`),
    CONSTRAINT `fk_asp_space` FOREIGN KEY (`space_id`) REFERENCES `audio_spaces` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_asp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
