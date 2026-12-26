-- MVP Social Network: v3.0 dan v4.0 ga (WebRTC Audio/Video Call + Livestream)
SET NAMES utf8mb4;
SET time_zone = '+00:00';

ALTER TABLE `notifications`
    MODIFY COLUMN `type` ENUM('like', 'comment', 'follow', 'mention', 'repost', 'message', 'call', 'live') NOT NULL;

CREATE TABLE IF NOT EXISTS `calls` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `caller_id` INT UNSIGNED NOT NULL,
    `callee_id` INT UNSIGNED NOT NULL,
    `call_type` ENUM('audio', 'video') NOT NULL DEFAULT 'video',
    `status` ENUM('ringing', 'accepted', 'rejected', 'ended', 'missed') NOT NULL DEFAULT 'ringing',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `ended_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_calls_callee_status` (`callee_id`, `status`, `created_at`),
    KEY `idx_calls_caller` (`caller_id`),
    CONSTRAINT `fk_calls_caller`
        FOREIGN KEY (`caller_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_calls_callee`
        FOREIGN KEY (`callee_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `live_streams` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `host_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(140) NOT NULL,
    `status` ENUM('live', 'ended') NOT NULL DEFAULT 'live',
    `viewers_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `started_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `ended_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_streams_status` (`status`, `id`),
    KEY `idx_streams_host` (`host_id`),
    CONSTRAINT `fk_streams_host`
        FOREIGN KEY (`host_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rtc_signals` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `channel_type` ENUM('call', 'stream') NOT NULL,
    `channel_id` INT UNSIGNED NOT NULL,
    `sender_id` INT UNSIGNED NOT NULL,
    `target_id` INT UNSIGNED NOT NULL,
    `signal_type` ENUM('offer', 'answer', 'ice', 'join', 'leave', 'hangup') NOT NULL,
    `payload` MEDIUMTEXT NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_rtc_target` (`channel_type`, `channel_id`, `target_id`, `id`),
    KEY `idx_rtc_created` (`created_at`),
    CONSTRAINT `fk_rtc_sender`
        FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_rtc_target`
        FOREIGN KEY (`target_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `live_comments` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `stream_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `content` VARCHAR(300) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_live_comments_stream` (`stream_id`, `id`),
    CONSTRAINT `fk_lc_stream`
        FOREIGN KEY (`stream_id`) REFERENCES `live_streams` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_lc_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
