-- Subtext v16.0: Pullik Postlar, Pullik Jonli Efir Chiptalari va Maqsadli Donat Tizimi
USE social_mvp;

ALTER TABLE `posts`
    ADD COLUMN `price_uzs` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `unlock_secret_text`,
    ADD COLUMN `teaser_text` VARCHAR(280) NULL DEFAULT NULL AFTER `price_uzs`,
    ADD COLUMN `goal_title` VARCHAR(120) NULL DEFAULT NULL AFTER `teaser_text`,
    ADD COLUMN `goal_target_uzs` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `goal_title`,
    ADD KEY `idx_posts_price` (`price_uzs`);

ALTER TABLE `live_streams`
    ADD COLUMN `ticket_price_uzs` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `pvp_karma_awarded`,
    ADD COLUMN `goal_title` VARCHAR(120) NULL DEFAULT NULL AFTER `ticket_price_uzs`,
    ADD COLUMN `goal_target_uzs` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `goal_title`,
    ADD COLUMN `goal_current_uzs` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `goal_target_uzs`;

ALTER TABLE `payment_transactions`
    MODIFY COLUMN `purpose` ENUM('wallet_topup', 'post_donate', 'paid_post', 'stream_ticket', 'stream_donate') NOT NULL DEFAULT 'wallet_topup',
    ADD COLUMN `target_stream_id` INT UNSIGNED NULL DEFAULT NULL AFTER `target_post_id`,
    ADD KEY `idx_pay_stream` (`target_stream_id`),
    ADD CONSTRAINT `fk_pt_stream` FOREIGN KEY (`target_stream_id`) REFERENCES `live_streams` (`id`) ON DELETE SET NULL;

ALTER TABLE `notifications`
    MODIFY COLUMN `type` ENUM('like', 'comment', 'follow', 'mention', 'repost', 'message', 'call', 'live', 'follow_request', 'ama', 'club', 'donate', 'gift', 'paid_post', 'stream_ticket', 'system') NOT NULL;

CREATE TABLE IF NOT EXISTS `post_purchases` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `post_id` INT UNSIGNED NOT NULL,
    `buyer_id` INT UNSIGNED NOT NULL,
    `creator_id` INT UNSIGNED NOT NULL,
    `provider` ENUM('payme', 'click', 'wallet') NOT NULL DEFAULT 'wallet',
    `transaction_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `amount_uzs` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_pp_post_buyer` (`post_id`, `buyer_id`),
    KEY `idx_pp_buyer` (`buyer_id`, `id`),
    KEY `idx_pp_creator` (`creator_id`, `id`),
    CONSTRAINT `fk_pp_post` FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pp_buyer` FOREIGN KEY (`buyer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pp_creator` FOREIGN KEY (`creator_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `stream_tickets` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `stream_id` INT UNSIGNED NOT NULL,
    `buyer_id` INT UNSIGNED NOT NULL,
    `host_id` INT UNSIGNED NOT NULL,
    `provider` ENUM('payme', 'click', 'wallet') NOT NULL DEFAULT 'wallet',
    `transaction_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `amount_uzs` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_st_stream_buyer` (`stream_id`, `buyer_id`),
    KEY `idx_st_buyer` (`buyer_id`, `id`),
    KEY `idx_st_host` (`host_id`, `id`),
    CONSTRAINT `fk_st_stream` FOREIGN KEY (`stream_id`) REFERENCES `live_streams` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_st_buyer` FOREIGN KEY (`buyer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_st_host` FOREIGN KEY (`host_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `stream_donations` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `stream_id` INT UNSIGNED NOT NULL,
    `sender_id` INT UNSIGNED NOT NULL,
    `recipient_id` INT UNSIGNED NOT NULL,
    `provider` ENUM('payme', 'click', 'wallet') NOT NULL DEFAULT 'wallet',
    `transaction_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `amount_uzs` INT UNSIGNED NOT NULL,
    `gift_code` VARCHAR(32) NULL DEFAULT NULL,
    `gift_emoji` VARCHAR(16) NULL DEFAULT NULL,
    `gift_name` VARCHAR(40) NULL DEFAULT NULL,
    `message` VARCHAR(240) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_sdon_stream` (`stream_id`, `id`),
    KEY `idx_sdon_recipient` (`recipient_id`, `id`),
    CONSTRAINT `fk_sdon_stream` FOREIGN KEY (`stream_id`) REFERENCES `live_streams` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_sdon_sender` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_sdon_recipient` FOREIGN KEY (`recipient_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
