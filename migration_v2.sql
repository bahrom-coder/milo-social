-- MVP Social Network: v1.0 dan v2.0 ga yangilash skripti
-- Agar bazangizda v1 jadvallari allaqachon mavjud bo'lsa, faqat shu faylni import qiling.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

ALTER TABLE `users`
    ADD COLUMN `bio` VARCHAR(300) NULL DEFAULT NULL AFTER `password_hash`,
    ADD COLUMN `avatar_path` VARCHAR(255) NULL DEFAULT NULL AFTER `bio`;

ALTER TABLE `posts`
    ADD COLUMN `updated_at` TIMESTAMP NULL DEFAULT NULL AFTER `created_at`;

ALTER TABLE `comments`
    ADD COLUMN `updated_at` TIMESTAMP NULL DEFAULT NULL AFTER `created_at`;

CREATE TABLE IF NOT EXISTS `follows` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `follower_id` INT UNSIGNED NOT NULL,
    `following_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_follows_pair` (`follower_id`, `following_id`),
    KEY `idx_follows_following` (`following_id`),
    CONSTRAINT `fk_follows_follower`
        FOREIGN KEY (`follower_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_follows_following`
        FOREIGN KEY (`following_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `notifications` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `actor_id` INT UNSIGNED NOT NULL,
    `type` ENUM('like', 'comment', 'follow') NOT NULL,
    `post_id` INT UNSIGNED NULL DEFAULT NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_notifications_user_read` (`user_id`, `is_read`, `created_at`, `id`),
    KEY `idx_notifications_actor` (`actor_id`),
    KEY `idx_notifications_post` (`post_id`),
    CONSTRAINT `fk_notifications_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_notifications_actor`
        FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_notifications_post`
        FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `device_tokens` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `fcm_token` VARCHAR(255) NOT NULL,
    `platform` ENUM('android', 'web') NOT NULL DEFAULT 'android',
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_device_fcm_token` (`fcm_token`),
    KEY `idx_device_tokens_user` (`user_id`),
    CONSTRAINT `fk_device_tokens_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rate_limits` (
    `rate_key` VARCHAR(128) NOT NULL,
    `hits` INT UNSIGNED NOT NULL DEFAULT 1,
    `reset_at` DATETIME NOT NULL,
    PRIMARY KEY (`rate_key`),
    KEY `idx_rate_limits_reset` (`reset_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
