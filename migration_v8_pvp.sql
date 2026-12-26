-- Subtext v8.0 PvP Live Stream Migration
-- Ishga tushirish: mysql -u social_user -pparol123 social_mvp < migration_v8_pvp.sql

ALTER TABLE `live_streams`
    ADD COLUMN `stream_mode` ENUM('solo', 'pvp') NOT NULL DEFAULT 'solo' AFTER `title`,
    ADD COLUMN `challenger_id` INT UNSIGNED NULL DEFAULT NULL AFTER `host_id`,
    ADD COLUMN `pvp_status` ENUM('idle', 'waiting', 'active', 'finished') NOT NULL DEFAULT 'idle' AFTER `stream_mode`,
    ADD COLUMN `pvp_duration_sec` SMALLINT UNSIGNED NOT NULL DEFAULT 180 AFTER `pvp_status`,
    ADD COLUMN `pvp_started_at` DATETIME NULL DEFAULT NULL AFTER `pvp_duration_sec`,
    ADD COLUMN `pvp_ends_at` DATETIME NULL DEFAULT NULL AFTER `pvp_started_at`,
    ADD COLUMN `host_score` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `pvp_ends_at`,
    ADD COLUMN `challenger_score` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `host_score`,
    ADD COLUMN `pvp_winner` ENUM('none', 'host', 'challenger', 'draw') NOT NULL DEFAULT 'none' AFTER `challenger_score`,
    ADD COLUMN `pvp_karma_awarded` TINYINT(1) NOT NULL DEFAULT 0 AFTER `pvp_winner`,
    ADD KEY `idx_streams_challenger` (`challenger_id`),
    ADD CONSTRAINT `fk_streams_challenger`
        FOREIGN KEY (`challenger_id`) REFERENCES `users` (`id`)
        ON DELETE SET NULL;

CREATE TABLE IF NOT EXISTS `live_pvp_votes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `stream_id` INT UNSIGNED NOT NULL,
    `voter_id` INT UNSIGNED NOT NULL,
    `side` ENUM('host', 'challenger') NOT NULL,
    `points` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_pvp_votes_stream` (`stream_id`, `side`),
    KEY `idx_pvp_votes_voter` (`voter_id`, `stream_id`),
    CONSTRAINT `fk_pvp_votes_stream`
        FOREIGN KEY (`stream_id`) REFERENCES `live_streams` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_pvp_votes_voter`
        FOREIGN KEY (`voter_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
