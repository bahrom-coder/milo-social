-- Subtext v9.0: Payme & Click To'lovlar, Post Donatlari va Jonli Efir Sovg'alari (Gifts)
-- Ishga tushirish: mysql -u social_user -pparol123 social_mvp < migration_v9_payments.sql

ALTER TABLE `users`
    ADD COLUMN `wallet_balance_uzs` BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER `karma_points`,
    ADD COLUMN `coins_balance` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `wallet_balance_uzs`;

ALTER TABLE `notifications`
    MODIFY COLUMN `type` ENUM(
        'like', 'comment', 'follow', 'mention', 'repost', 'message',
        'call', 'live', 'follow_request', 'ama', 'club', 'donate', 'gift'
    ) NOT NULL;

CREATE TABLE IF NOT EXISTS `payment_transactions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `order_code` VARCHAR(40) NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `provider` ENUM('payme', 'click', 'wallet') NOT NULL,
    `purpose` ENUM('wallet_topup', 'post_donate') NOT NULL DEFAULT 'wallet_topup',
    `target_post_id` INT UNSIGNED NULL DEFAULT NULL,
    `recipient_id` INT UNSIGNED NULL DEFAULT NULL,
    `note_text` VARCHAR(240) NULL DEFAULT NULL,
    `amount_uzs` BIGINT UNSIGNED NOT NULL,
    `external_trans_id` VARCHAR(100) NULL DEFAULT NULL,
    `provider_prepare_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `provider_state` TINYINT NOT NULL DEFAULT 0,
    `provider_create_time` BIGINT UNSIGNED NULL DEFAULT NULL,
    `provider_perform_time` BIGINT UNSIGNED NULL DEFAULT NULL,
    `provider_cancel_time` BIGINT UNSIGNED NULL DEFAULT NULL,
    `cancel_reason` INT NULL DEFAULT NULL,
    `status` ENUM('pending', 'prepared', 'paid', 'cancelled', 'failed') NOT NULL DEFAULT 'pending',
    `checkout_url` VARCHAR(600) NULL DEFAULT NULL,
    `paid_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_pay_order_code` (`order_code`),
    KEY `idx_pay_ext_id` (`provider`, `external_trans_id`),
    KEY `idx_pay_user` (`user_id`, `id`),
    KEY `idx_pay_status_created` (`status`, `created_at`),
    CONSTRAINT `fk_pt_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pt_post` FOREIGN KEY (`target_post_id`) REFERENCES `posts` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_pt_recipient` FOREIGN KEY (`recipient_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `post_donations` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `post_id` INT UNSIGNED NOT NULL,
    `sender_id` INT UNSIGNED NOT NULL,
    `recipient_id` INT UNSIGNED NOT NULL,
    `provider` ENUM('payme', 'click', 'wallet') NOT NULL DEFAULT 'wallet',
    `transaction_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `amount_uzs` INT UNSIGNED NOT NULL,
    `message` VARCHAR(240) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_pdon_post` (`post_id`, `id`),
    KEY `idx_pdon_recipient` (`recipient_id`, `id`),
    CONSTRAINT `fk_pdon_post` FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pdon_sender` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pdon_recipient` FOREIGN KEY (`recipient_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `stream_gifts` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `stream_id` INT UNSIGNED NOT NULL,
    `sender_id` INT UNSIGNED NOT NULL,
    `recipient_id` INT UNSIGNED NOT NULL,
    `pvp_side` ENUM('none', 'host', 'challenger') NOT NULL DEFAULT 'none',
    `gift_code` VARCHAR(32) NOT NULL,
    `gift_emoji` VARCHAR(16) NOT NULL,
    `gift_name` VARCHAR(40) NOT NULL,
    `coins_cost` INT UNSIGNED NOT NULL,
    `amount_uzs` INT UNSIGNED NOT NULL,
    `quantity` TINYINT UNSIGNED NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_sg_stream` (`stream_id`, `id`),
    KEY `idx_sg_recipient` (`recipient_id`, `id`),
    CONSTRAINT `fk_sg_stream` FOREIGN KEY (`stream_id`) REFERENCES `live_streams` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_sg_sender` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_sg_recipient` FOREIGN KEY (`recipient_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
