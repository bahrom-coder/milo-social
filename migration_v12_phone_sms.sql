-- Subtext v12.0: Telefon raqami orqali ro'yxatdan o'tish va SMS OTP kod tizimi
-- Ishga tushirish: mysql -u social_user -pparol123 social_mvp < migration_v12_phone_sms.sql

ALTER TABLE `users`
    MODIFY COLUMN `email` VARCHAR(191) NULL DEFAULT NULL,
    ADD COLUMN `phone` VARCHAR(20) NULL DEFAULT NULL AFTER `email`,
    ADD COLUMN `phone_verified` TINYINT(1) NOT NULL DEFAULT 0 AFTER `email_verified`,
    ADD UNIQUE KEY `uq_users_phone` (`phone`);

CREATE TABLE IF NOT EXISTS `sms_otp_codes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `phone` VARCHAR(20) NOT NULL,
    `user_id` INT UNSIGNED NULL DEFAULT NULL,
    `purpose` ENUM('register', 'login', 'verify_phone', 'reset_password') NOT NULL,
    `code_hash` CHAR(64) NOT NULL,
    `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `consumed` TINYINT(1) NOT NULL DEFAULT 0,
    `ip_address` VARCHAR(45) NULL DEFAULT NULL,
    `expires_at` DATETIME NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_sms_phone_purpose` (`phone`, `purpose`, `consumed`, `expires_at`),
    KEY `idx_sms_user` (`user_id`),
    CONSTRAINT `fk_sms_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
