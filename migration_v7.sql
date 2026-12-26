-- Subtext v7.0 Migratsiya:
-- Savolli Qulf (Unlock), AMA Anonim Inbox, Ovozli postlar, Thread seriyalari,
-- Tarafma-taraf Debat, Vaqt kapsulasi (post/DM timer), Karma & Streak,
-- Stikerlar, Qiziqish Klublari (Communities)

SET NAMES utf8mb4;
SET time_zone = '+00:00';

ALTER TABLE `users`
    ADD COLUMN `karma_points` INT NOT NULL DEFAULT 0 AFTER `pinned_post_id`,
    ADD COLUMN `streak_days` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `karma_points`,
    ADD COLUMN `last_active_date` DATE NULL DEFAULT NULL AFTER `streak_days`;

ALTER TABLE `posts`
    ADD COLUMN `audio_path` VARCHAR(255) NULL DEFAULT NULL AFTER `video_path`,
    ADD COLUMN `community_id` INT UNSIGNED NULL DEFAULT NULL AFTER `repost_of_id`,
    ADD COLUMN `thread_root_id` INT UNSIGNED NULL DEFAULT NULL AFTER `community_id`,
    ADD COLUMN `thread_order` SMALLINT UNSIGNED NOT NULL DEFAULT 1 AFTER `thread_root_id`,
    ADD COLUMN `expires_at` DATETIME NULL DEFAULT NULL AFTER `scheduled_at`,
    ADD COLUMN `max_views` INT UNSIGNED NULL DEFAULT NULL AFTER `expires_at`,
    ADD COLUMN `unlock_question` VARCHAR(255) NULL DEFAULT NULL AFTER `link_preview_json`,
    ADD COLUMN `unlock_answer_hash` VARCHAR(255) NULL DEFAULT NULL AFTER `unlock_question`,
    ADD COLUMN `unlock_secret_text` TEXT NULL DEFAULT NULL AFTER `unlock_answer_hash`,
    ADD COLUMN `ama_question_text` VARCHAR(500) NULL DEFAULT NULL AFTER `unlock_secret_text`,
    ADD KEY `idx_posts_community` (`community_id`),
    ADD KEY `idx_posts_thread` (`thread_root_id`, `thread_order`),
    ADD KEY `idx_posts_expires` (`expires_at`);

ALTER TABLE `comments`
    ADD COLUMN `sticker_code` VARCHAR(40) NULL DEFAULT NULL AFTER `content`;

ALTER TABLE `messages`
    ADD COLUMN `sticker_code` VARCHAR(40) NULL DEFAULT NULL AFTER `audio_path`,
    ADD COLUMN `expires_at` DATETIME NULL DEFAULT NULL AFTER `is_deleted`,
    ADD KEY `idx_msg_expires` (`expires_at`);

ALTER TABLE `notifications`
    MODIFY COLUMN `type` ENUM('like', 'comment', 'follow', 'mention', 'repost', 'message', 'call', 'live', 'follow_request', 'ama', 'club') NOT NULL;

CREATE TABLE IF NOT EXISTS `post_unlocks` (
    `post_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `unlocked_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`post_id`, `user_id`),
    CONSTRAINT `fk_pu_post` FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pu_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `post_debates` (
    `post_id` INT UNSIGNED NOT NULL,
    `topic` VARCHAR(200) NOT NULL,
    `side_a_label` VARCHAR(80) NOT NULL,
    `side_b_label` VARCHAR(80) NOT NULL,
    PRIMARY KEY (`post_id`),
    CONSTRAINT `fk_pd_post` FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `post_debate_entries` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `post_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `side` ENUM('A', 'B') NOT NULL,
    `argument_text` VARCHAR(280) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_pde_post_user` (`post_id`, `user_id`),
    KEY `idx_pde_post_side` (`post_id`, `side`),
    CONSTRAINT `fk_pde_post` FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pde_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ama_questions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `recipient_id` INT UNSIGNED NOT NULL,
    `sender_id` INT UNSIGNED NULL DEFAULT NULL,
    `question_text` VARCHAR(500) NOT NULL,
    `answer_text` VARCHAR(1000) NULL DEFAULT NULL,
    `answered_post_id` INT UNSIGNED NULL DEFAULT NULL,
    `is_answered` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `answered_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_ama_recipient` (`recipient_id`, `is_answered`, `id`),
    CONSTRAINT `fk_ama_recipient` FOREIGN KEY (`recipient_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ama_sender` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_ama_post` FOREIGN KEY (`answered_post_id`) REFERENCES `posts` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `communities` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `owner_id` INT UNSIGNED NOT NULL,
    `slug` VARCHAR(60) NOT NULL,
    `name` VARCHAR(80) NOT NULL,
    `description` VARCHAR(400) NULL DEFAULT NULL,
    `rules` TEXT NULL DEFAULT NULL,
    `category` VARCHAR(40) NOT NULL DEFAULT 'umumiy',
    `icon_emoji` VARCHAR(16) NOT NULL DEFAULT '✨',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_comm_slug` (`slug`),
    KEY `idx_comm_cat` (`category`),
    CONSTRAINT `fk_comm_owner` FOREIGN KEY (`owner_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `community_members` (
    `community_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `role` ENUM('owner', 'moderator', 'member') NOT NULL DEFAULT 'member',
    `joined_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`community_id`, `user_id`),
    CONSTRAINT `fk_cm_comm` FOREIGN KEY (`community_id`) REFERENCES `communities` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cm_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
