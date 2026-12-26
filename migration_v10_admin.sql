-- Subtext v10.0: Admin Panel, Audit Jurnali va Tizim Sozlamalari
-- Ishga tushirish: mysql -u social_user -pparol123 social_mvp < migration_v10_admin.sql

ALTER TABLE `users`
    ADD COLUMN `ban_reason` VARCHAR(255) NULL DEFAULT NULL AFTER `is_banned`;

ALTER TABLE `notifications`
    MODIFY COLUMN `type` ENUM(
        'like', 'comment', 'follow', 'mention', 'repost', 'message',
        'call', 'live', 'follow_request', 'ama', 'club', 'donate', 'gift', 'system'
    ) NOT NULL;

CREATE TABLE IF NOT EXISTS `admin_audit_logs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `admin_id` INT UNSIGNED NOT NULL,
    `action_type` VARCHAR(60) NOT NULL,
    `target_type` VARCHAR(40) NOT NULL,
    `target_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `details_json` TEXT NULL DEFAULT NULL,
    `ip_address` VARCHAR(45) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_aal_created` (`created_at`, `id`),
    KEY `idx_aal_admin` (`admin_id`, `id`),
    CONSTRAINT `fk_aal_admin` FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `site_settings` (
    `setting_key` VARCHAR(64) NOT NULL,
    `setting_value` TEXT NOT NULL,
    `updated_by` INT UNSIGNED NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`setting_key`),
    CONSTRAINT `fk_ss_admin` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `site_settings` (`setting_key`, `setting_value`) VALUES
    ('site_announcement', ''),
    ('registration_enabled', '1'),
    ('donations_enabled', '1'),
    ('live_enabled', '1');
