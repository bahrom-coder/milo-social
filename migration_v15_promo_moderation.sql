-- Subtext v15.0: Promo Kodlar, Dinamik Gift Stiker Narxlari, Taqiqlangan So'zlar va Texnik Rejim
-- Ishga tushirish: mysql -u social_user -pparol123 social_mvp < migration_v15_promo_moderation.sql

CREATE TABLE IF NOT EXISTS `promo_codes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code` VARCHAR(32) NOT NULL,
    `reward_uzs` INT UNSIGNED NOT NULL DEFAULT 0,
    `reward_coins` INT UNSIGNED NOT NULL DEFAULT 0,
    `max_uses` INT UNSIGNED NOT NULL DEFAULT 100,
    `used_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `note` VARCHAR(120) NULL DEFAULT NULL,
    `expires_at` DATETIME NULL DEFAULT NULL,
    `created_by` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_promo_code` (`code`),
    KEY `idx_promo_active` (`is_active`, `expires_at`),
    CONSTRAINT `fk_promo_code_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `promo_redemptions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `promo_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `reward_uzs` INT UNSIGNED NOT NULL DEFAULT 0,
    `reward_coins` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_promo_red_user` (`promo_id`, `user_id`),
    KEY `idx_pr_red_user` (`user_id`, `id`),
    CONSTRAINT `fk_promo_red_promo` FOREIGN KEY (`promo_id`) REFERENCES `promo_codes` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_promo_red_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `site_settings` (`setting_key`, `setting_value`) VALUES
    ('maintenance_mode', '0'),
    ('banned_words', ''),
    ('gift_overrides_json', '{}');
