-- MVP Social Network v3.0 — MySQL Schema (InnoDB, utf8mb4)
-- MySQL 5.7+ / 8.0+ / MariaDB 10.3+

CREATE DATABASE IF NOT EXISTS `social_mvp`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `social_mvp`;

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- 1. Foydalanuvchilar
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(30) NOT NULL,
    `email` VARCHAR(191) NULL DEFAULT NULL,
    `phone` VARCHAR(20) NULL DEFAULT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `bio` VARCHAR(300) NULL DEFAULT NULL,
    `avatar_path` VARCHAR(255) NULL DEFAULT NULL,
    `cover_path` VARCHAR(255) NULL DEFAULT NULL,
    `vip_monthly_uzs` INT UNSIGNED NOT NULL DEFAULT 0,
    `role` ENUM('user', 'admin') NOT NULL DEFAULT 'user',
    `single_admin_slot` TINYINT UNSIGNED GENERATED ALWAYS AS (IF(`role` = 'admin', 1, NULL)) VIRTUAL,
    `is_banned` TINYINT(1) NOT NULL DEFAULT 0,
    `ban_reason` VARCHAR(255) NULL DEFAULT NULL,
    `email_verified` TINYINT(1) NOT NULL DEFAULT 0,
    `phone_verified` TINYINT(1) NOT NULL DEFAULT 0,
    `two_factor_enabled` TINYINT(1) NOT NULL DEFAULT 0,
    `is_private` TINYINT(1) NOT NULL DEFAULT 0,
    `pinned_post_id` INT UNSIGNED NULL DEFAULT NULL,
    `karma_points` INT NOT NULL DEFAULT 0,
    `wallet_balance_uzs` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `coins_balance` INT UNSIGNED NOT NULL DEFAULT 0,
    `equipped_frame` VARCHAR(40) NULL DEFAULT NULL,
    `equipped_badge` VARCHAR(40) NULL DEFAULT NULL,
    `last_wheel_spin_at` DATETIME NULL DEFAULT NULL,
    `streak_days` INT UNSIGNED NOT NULL DEFAULT 0,
    `last_active_date` DATE NULL DEFAULT NULL,
    `last_seen_at` DATETIME NULL DEFAULT NULL,
    `typing_to_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `typing_until` DATETIME NULL DEFAULT NULL,
    `referred_by_id` INT UNSIGNED NULL DEFAULT NULL,
    `verification_status` ENUM('none', 'pending', 'verified', 'rejected') NOT NULL DEFAULT 'none',
    `notif_prefs` TEXT NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_username` (`username`),
    UNIQUE KEY `uq_users_email` (`email`),
    UNIQUE KEY `uq_users_phone` (`phone`),
    UNIQUE KEY `uq_users_single_admin` (`single_admin_slot`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Bearer tokenlar
CREATE TABLE IF NOT EXISTS `user_tokens` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `token` CHAR(64) NOT NULL,
    `device_label` VARCHAR(120) NULL DEFAULT NULL,
    `ip_address` VARCHAR(45) NULL DEFAULT NULL,
    `last_used_at` DATETIME NULL DEFAULT NULL,
    `expires_at` DATETIME NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_user_tokens_token` (`token`),
    KEY `idx_user_tokens_user_id` (`user_id`),
    KEY `idx_user_tokens_expires` (`expires_at`),
    CONSTRAINT `fk_user_tokens_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Postlar (repost_of_id bilan)
CREATE TABLE IF NOT EXISTS `posts` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `content` TEXT NOT NULL,
    `image_path` VARCHAR(255) NULL DEFAULT NULL,
    `video_path` VARCHAR(255) NULL DEFAULT NULL,
    `audio_path` VARCHAR(255) NULL DEFAULT NULL,
    `repost_of_id` INT UNSIGNED NULL DEFAULT NULL,
    `community_id` INT UNSIGNED NULL DEFAULT NULL,
    `thread_root_id` INT UNSIGNED NULL DEFAULT NULL,
    `thread_order` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    `status` ENUM('published', 'draft', 'scheduled') NOT NULL DEFAULT 'published',
    `scheduled_at` DATETIME NULL DEFAULT NULL,
    `expires_at` DATETIME NULL DEFAULT NULL,
    `max_views` INT UNSIGNED NULL DEFAULT NULL,
    `views_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `link_preview_json` TEXT NULL DEFAULT NULL,
    `unlock_question` VARCHAR(255) NULL DEFAULT NULL,
    `unlock_answer_hash` VARCHAR(255) NULL DEFAULT NULL,
    `unlock_secret_text` TEXT NULL DEFAULT NULL,
    `price_uzs` INT UNSIGNED NOT NULL DEFAULT 0,
    `teaser_text` VARCHAR(280) NULL DEFAULT NULL,
    `goal_title` VARCHAR(120) NULL DEFAULT NULL,
    `goal_target_uzs` INT UNSIGNED NOT NULL DEFAULT 0,
    `ama_question_text` VARCHAR(500) NULL DEFAULT NULL,
    `visibility` ENUM('public', 'close_friends', 'vip', 'archived') NOT NULL DEFAULT 'public',
    `quiz_question` VARCHAR(255) NULL DEFAULT NULL,
    `quiz_options_json` TEXT NULL DEFAULT NULL,
    `quiz_answer_idx` TINYINT UNSIGNED NULL DEFAULT NULL,
    `quiz_reward_coins` INT UNSIGNED NOT NULL DEFAULT 0,
    `remix_of_id` INT UNSIGNED NULL DEFAULT NULL,
    `remix_mode` ENUM('none', 'duet', 'stitch') NOT NULL DEFAULT 'none',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_posts_user_id` (`user_id`),
    KEY `idx_posts_created_id` (`created_at`, `id`),
    KEY `idx_posts_repost` (`repost_of_id`),
    KEY `idx_posts_community` (`community_id`),
    KEY `idx_posts_thread` (`thread_root_id`, `thread_order`),
    KEY `idx_posts_status_sched` (`status`, `scheduled_at`),
    KEY `idx_posts_expires` (`expires_at`),
    KEY `idx_posts_price` (`price_uzs`),
    CONSTRAINT `fk_posts_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_posts_repost`
        FOREIGN KEY (`repost_of_id`) REFERENCES `posts` (`id`)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Layklar
CREATE TABLE IF NOT EXISTS `likes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `post_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_likes_post_user` (`post_id`, `user_id`),
    KEY `idx_likes_user_id` (`user_id`),
    CONSTRAINT `fk_likes_post`
        FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_likes_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Izohlar
CREATE TABLE IF NOT EXISTS `comments` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `post_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `parent_comment_id` INT UNSIGNED NULL DEFAULT NULL,
    `content` TEXT NOT NULL,
    `sticker_code` VARCHAR(40) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_comments_post_created` (`post_id`, `created_at`, `id`),
    KEY `idx_comments_user_id` (`user_id`),
    KEY `idx_comments_parent` (`parent_comment_id`),
    CONSTRAINT `fk_comments_parent`
        FOREIGN KEY (`parent_comment_id`) REFERENCES `comments` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_comments_post`
        FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_comments_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Obunalar (Follow)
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

-- 7. Bildirishnomalar
CREATE TABLE IF NOT EXISTS `notifications` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `actor_id` INT UNSIGNED NOT NULL,
    `type` ENUM('like', 'comment', 'follow', 'mention', 'repost', 'message', 'call', 'live', 'follow_request', 'ama', 'club', 'donate', 'gift', 'paid_post', 'stream_ticket', 'system') NOT NULL,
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

-- 8. Android FCM qurilma tokenlari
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

-- 9. Rate limiting
CREATE TABLE IF NOT EXISTS `rate_limits` (
    `rate_key` VARCHAR(128) NOT NULL,
    `hits` INT UNSIGNED NOT NULL DEFAULT 1,
    `reset_at` DATETIME NOT NULL,
    PRIMARY KEY (`rate_key`),
    KEY `idx_rate_limits_reset` (`reset_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Saqlangan postlar (Bookmarks)
CREATE TABLE IF NOT EXISTS `bookmarks` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `post_id` INT UNSIGNED NOT NULL,
    `collection_name` VARCHAR(60) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_bookmarks_user_post` (`user_id`, `post_id`),
    KEY `idx_bookmarks_post` (`post_id`),
    CONSTRAINT `fk_bookmarks_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_bookmarks_post`
        FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Hashtaglar
CREATE TABLE IF NOT EXISTS `hashtags` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tag` VARCHAR(64) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_hashtags_tag` (`tag`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `post_hashtags` (
    `post_id` INT UNSIGNED NOT NULL,
    `hashtag_id` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`post_id`, `hashtag_id`),
    KEY `idx_post_hashtags_tag` (`hashtag_id`, `post_id`),
    CONSTRAINT `fk_ph_post`
        FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_ph_tag`
        FOREIGN KEY (`hashtag_id`) REFERENCES `hashtags` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Shaxsiy xabarlar (Direct Messages)
CREATE TABLE IF NOT EXISTS `messages` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `sender_id` INT UNSIGNED NOT NULL,
    `receiver_id` INT UNSIGNED NOT NULL,
    `reply_to_id` INT UNSIGNED NULL DEFAULT NULL,
    `content` TEXT NOT NULL,
    `image_path` VARCHAR(255) NULL DEFAULT NULL,
    `audio_path` VARCHAR(255) NULL DEFAULT NULL,
    `video_note_path` VARCHAR(255) NULL DEFAULT NULL,
    `file_path` VARCHAR(255) NULL DEFAULT NULL,
    `file_name` VARCHAR(160) NULL DEFAULT NULL,
    `file_size` INT UNSIGNED NULL DEFAULT NULL,
    `forwarded_from_username` VARCHAR(40) NULL DEFAULT NULL,
    `is_pinned` TINYINT(1) NOT NULL DEFAULT 0,
    `sticker_code` VARCHAR(40) NULL DEFAULT NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `updated_at` DATETIME NULL DEFAULT NULL,
    `is_deleted` TINYINT(1) NOT NULL DEFAULT 0,
    `expires_at` DATETIME NULL DEFAULT NULL,
    `message_type` ENUM('normal', 'view_once', 'game', 'transfer') NOT NULL DEFAULT 'normal',
    `is_view_once` TINYINT(1) NOT NULL DEFAULT 0,
    `viewed_at` DATETIME NULL DEFAULT NULL,
    `game_data_json` TEXT NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_messages_pair` (`sender_id`, `receiver_id`, `id`),
    KEY `idx_messages_receiver_read` (`receiver_id`, `is_read`, `id`),
    KEY `idx_msg_reply` (`reply_to_id`),
    KEY `idx_msg_expires` (`expires_at`),
    CONSTRAINT `fk_messages_sender`
        FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_messages_receiver`
        FOREIGN KEY (`receiver_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. Foydalanuvchilarni bloklash
CREATE TABLE IF NOT EXISTS `blocks` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `blocker_id` INT UNSIGNED NOT NULL,
    `blocked_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_blocks_pair` (`blocker_id`, `blocked_id`),
    KEY `idx_blocks_blocked` (`blocked_id`),
    CONSTRAINT `fk_blocks_blocker`
        FOREIGN KEY (`blocker_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_blocks_blocked`
        FOREIGN KEY (`blocked_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. Shikoyatlar (Reports)
CREATE TABLE IF NOT EXISTS `reports` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `reporter_id` INT UNSIGNED NOT NULL,
    `target_type` ENUM('post', 'comment', 'user') NOT NULL,
    `target_id` INT UNSIGNED NOT NULL,
    `reason` VARCHAR(500) NOT NULL,
    `status` ENUM('open', 'resolved', 'dismissed') NOT NULL DEFAULT 'open',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `resolved_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_reports_status` (`status`, `created_at`),
    KEY `idx_reports_reporter` (`reporter_id`),
    CONSTRAINT `fk_reports_reporter`
        FOREIGN KEY (`reporter_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. Parol tiklash va email tasdiqlash kodlari
CREATE TABLE IF NOT EXISTS `password_resets` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `code_hash` CHAR(64) NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `used` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_pw_resets_user` (`user_id`, `expires_at`),
    CONSTRAINT `fk_pw_resets_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `email_verifications` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `code_hash` CHAR(64) NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_email_ver_user` (`user_id`, `expires_at`),
    CONSTRAINT `fk_email_ver_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 16. Audio/Video qo'ng'iroqlar (WebRTC)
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

-- 17. Jonli efirlar (WebRTC Livestream + PvP Battle)
CREATE TABLE IF NOT EXISTS `live_streams` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `host_id` INT UNSIGNED NOT NULL,
    `challenger_id` INT UNSIGNED NULL DEFAULT NULL,
    `guest_id` INT UNSIGNED NULL DEFAULT NULL,
    `title` VARCHAR(140) NOT NULL,
    `stream_mode` ENUM('solo', 'pvp') NOT NULL DEFAULT 'solo',
    `pvp_status` ENUM('idle', 'waiting', 'active', 'finished') NOT NULL DEFAULT 'idle',
    `pvp_duration_sec` SMALLINT UNSIGNED NOT NULL DEFAULT 180,
    `pvp_started_at` DATETIME NULL DEFAULT NULL,
    `pvp_ends_at` DATETIME NULL DEFAULT NULL,
    `host_score` INT UNSIGNED NOT NULL DEFAULT 0,
    `challenger_score` INT UNSIGNED NOT NULL DEFAULT 0,
    `pvp_winner` ENUM('none', 'host', 'challenger', 'draw') NOT NULL DEFAULT 'none',
    `pvp_karma_awarded` TINYINT(1) NOT NULL DEFAULT 0,
    `ticket_price_uzs` INT UNSIGNED NOT NULL DEFAULT 0,
    `goal_title` VARCHAR(120) NULL DEFAULT NULL,
    `goal_target_uzs` INT UNSIGNED NOT NULL DEFAULT 0,
    `goal_current_uzs` INT UNSIGNED NOT NULL DEFAULT 0,
    `screen_sharing` TINYINT(1) NOT NULL DEFAULT 0,
    `vod_post_id` INT UNSIGNED NULL DEFAULT NULL,
    `vod_video_path` VARCHAR(255) NULL DEFAULT NULL,
    `status` ENUM('live', 'ended') NOT NULL DEFAULT 'live',
    `viewers_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `started_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `ended_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_streams_status` (`status`, `id`),
    KEY `idx_streams_host` (`host_id`),
    KEY `idx_streams_challenger` (`challenger_id`),
    CONSTRAINT `fk_streams_host`
        FOREIGN KEY (`host_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_streams_challenger`
        FOREIGN KEY (`challenger_id`) REFERENCES `users` (`id`)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

-- 18. WebRTC SDP / ICE signallari
CREATE TABLE IF NOT EXISTS `rtc_signals` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `channel_type` ENUM('call', 'stream', 'space') NOT NULL,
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

-- 19. Jonli efir izohlari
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

-- 20. 24 soatlik Stories
CREATE TABLE IF NOT EXISTS `stories` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `text_content` VARCHAR(300) NULL DEFAULT NULL,
    `bg_color` VARCHAR(20) NOT NULL DEFAULT '#2563eb',
    `image_path` VARCHAR(255) NULL DEFAULT NULL,
    `video_path` VARCHAR(255) NULL DEFAULT NULL,
    `visibility` ENUM('public', 'close_friends') NOT NULL DEFAULT 'public',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `expires_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_stories_expires` (`expires_at`, `user_id`),
    CONSTRAINT `fk_stories_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `story_views` (
    `story_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `viewed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`story_id`, `user_id`),
    CONSTRAINT `fk_sv_story` FOREIGN KEY (`story_id`) REFERENCES `stories` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_sv_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 21. So'rovnomalar (Polls)
CREATE TABLE IF NOT EXISTS `polls` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `post_id` INT UNSIGNED NOT NULL,
    `question` VARCHAR(200) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_polls_post` (`post_id`),
    CONSTRAINT `fk_polls_post` FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `poll_options` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `poll_id` INT UNSIGNED NOT NULL,
    `option_text` VARCHAR(100) NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_poll_opt_poll` (`poll_id`),
    CONSTRAINT `fk_po_poll` FOREIGN KEY (`poll_id`) REFERENCES `polls` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `poll_votes` (
    `poll_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `option_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`poll_id`, `user_id`),
    KEY `idx_pv_option` (`option_id`),
    CONSTRAINT `fk_pv_poll` FOREIGN KEY (`poll_id`) REFERENCES `polls` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pv_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pv_option` FOREIGN KEY (`option_id`) REFERENCES `poll_options` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 22. Emoji reaksiyalar
CREATE TABLE IF NOT EXISTS `post_reactions` (
    `post_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `reaction` ENUM('like', 'love', 'fire', 'laugh', 'wow') NOT NULL DEFAULT 'like',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`post_id`, `user_id`),
    CONSTRAINT `fk_pr_post` FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `message_reactions` (
    `message_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `emoji` VARCHAR(16) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`message_id`, `user_id`),
    CONSTRAINT `fk_mr_msg` FOREIGN KEY (`message_id`) REFERENCES `messages` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_mr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 23. Guruh chatlari va Kanallar
CREATE TABLE IF NOT EXISTS `chat_groups` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `owner_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(80) NOT NULL,
    `description` VARCHAR(250) NULL DEFAULT NULL,
    `kind` ENUM('group', 'channel') NOT NULL DEFAULT 'group',
    `invite_token` VARCHAR(32) NULL DEFAULT NULL,
    `is_verified` TINYINT(1) NOT NULL DEFAULT 0,
    `is_frozen` TINYINT(1) NOT NULL DEFAULT 0,
    `is_private` TINYINT(1) NOT NULL DEFAULT 0,
    `slow_mode_sec` INT UNSIGNED NOT NULL DEFAULT 0,
    `rules_text` TEXT NULL DEFAULT NULL,
    `avatar_path` VARCHAR(255) NULL DEFAULT NULL,
    `banned_words` VARCHAR(500) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_cg_kind` (`kind`, `id`),
    CONSTRAINT `fk_cg_owner` FOREIGN KEY (`owner_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `chat_group_members` (
    `group_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `role` ENUM('owner', 'admin', 'member') NOT NULL DEFAULT 'member',
    `is_muted` TINYINT(1) NOT NULL DEFAULT 0,
    `can_send_messages` TINYINT(1) NOT NULL DEFAULT 1,
    `muted_until` DATETIME NULL DEFAULT NULL,
    `joined_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`group_id`, `user_id`),
    CONSTRAINT `fk_cgm_group` FOREIGN KEY (`group_id`) REFERENCES `chat_groups` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cgm_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `chat_group_messages` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `group_id` INT UNSIGNED NOT NULL,
    `sender_id` INT UNSIGNED NOT NULL,
    `content` TEXT NOT NULL,
    `image_path` VARCHAR(255) NULL DEFAULT NULL,
    `audio_path` VARCHAR(255) NULL DEFAULT NULL,
    `file_path` VARCHAR(255) NULL DEFAULT NULL,
    `file_name` VARCHAR(160) NULL DEFAULT NULL,
    `file_size` INT UNSIGNED NULL DEFAULT NULL,
    `forwarded_from_username` VARCHAR(40) NULL DEFAULT NULL,
    `is_pinned` TINYINT(1) NOT NULL DEFAULT 0,
    `poll_json` TEXT NULL DEFAULT NULL,
    `views_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `is_edited` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_cgmsg_group` (`group_id`, `id`),
    CONSTRAINT `fk_cgmsg_group` FOREIGN KEY (`group_id`) REFERENCES `chat_groups` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cgmsg_sender` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 24. 2FA va Web Push obunalari
CREATE TABLE IF NOT EXISTS `two_factor_codes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `temp_token` CHAR(64) NOT NULL,
    `code_hash` CHAR(64) NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `used` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_2fa_temp` (`temp_token`),
    KEY `idx_2fa_user` (`user_id`),
    CONSTRAINT `fk_2fa_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `push_subscriptions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `endpoint` VARCHAR(500) NOT NULL,
    `p256dh` VARCHAR(255) NOT NULL,
    `auth_key` VARCHAR(255) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_push_endpoint` (`endpoint`),
    KEY `idx_push_user` (`user_id`),
    CONSTRAINT `fk_push_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 25. Ko'p rasmli galereya, Context Notes, Yopiq profil so'rovlari, Audio Spaces
CREATE TABLE IF NOT EXISTS `post_media` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `post_id` INT UNSIGNED NOT NULL,
    `file_path` VARCHAR(255) NOT NULL,
    `sort_order` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_pm_post` (`post_id`, `sort_order`),
    CONSTRAINT `fk_pm_post` FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

CREATE TABLE IF NOT EXISTS `follow_requests` (
    `requester_id` INT UNSIGNED NOT NULL,
    `target_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`requester_id`, `target_id`),
    KEY `idx_fr_target` (`target_id`),
    CONSTRAINT `fk_fr_requester` FOREIGN KEY (`requester_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_fr_target` FOREIGN KEY (`target_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

-- 26. v7.0: Savolli Qulf (Unlock), Debatlar, AMA Inbox, Qiziqish Klublari (Communities)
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

-- 27. v9.0: Payme & Click, Post Donatlari va Jonli Efir Sovg'alari (Gifts)
CREATE TABLE IF NOT EXISTS `payment_transactions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `order_code` VARCHAR(40) NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `provider` ENUM('payme', 'click', 'wallet') NOT NULL,
    `purpose` ENUM('wallet_topup', 'post_donate', 'paid_post', 'stream_ticket', 'stream_donate') NOT NULL DEFAULT 'wallet_topup',
    `target_post_id` INT UNSIGNED NULL DEFAULT NULL,
    `target_stream_id` INT UNSIGNED NULL DEFAULT NULL,
    `recipient_id` INT UNSIGNED NULL DEFAULT NULL,
    `note_text` VARCHAR(240) NULL DEFAULT NULL,
    `gift_code` VARCHAR(32) NULL DEFAULT NULL,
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
    KEY `idx_pay_stream` (`target_stream_id`),
    KEY `idx_pay_status_created` (`status`, `created_at`),
    CONSTRAINT `fk_pt_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pt_post` FOREIGN KEY (`target_post_id`) REFERENCES `posts` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_pt_stream` FOREIGN KEY (`target_stream_id`) REFERENCES `live_streams` (`id`) ON DELETE SET NULL,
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
    `gift_code` VARCHAR(32) NULL DEFAULT NULL,
    `gift_emoji` VARCHAR(16) NULL DEFAULT NULL,
    `gift_name` VARCHAR(40) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_pdon_post` (`post_id`, `id`),
    KEY `idx_pdon_recipient` (`recipient_id`, `id`),
    KEY `idx_pdon_gift` (`post_id`, `gift_code`),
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

-- 28. v10.0: Admin Audit Jurnali va Tizim Sozlamalari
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
    ('live_enabled', '1'),
    ('phone_auth_mode', 'direct'),
    ('maintenance_mode', '0'),
    ('banned_words', ''),
    ('gift_overrides_json', '{}');

-- 30. v15.0: Promo Kodlar va Foydalanish Tarixi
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

-- 29. v12.0: SMS OTP kodlari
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

-- 31. v16.0: Pullik Postlar, Pullik Efir Chiptalari va Maqsadli Stream Donatlari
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

-- 32. v17.0: Yaqin do'stlar, Story Highlights, VIP Obunalar, Pul yechib olish, Viktorina, Chat papkalari, Watch Party
CREATE TABLE IF NOT EXISTS `close_friends` (
    `user_id` INT UNSIGNED NOT NULL,
    `friend_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`user_id`, `friend_id`),
    CONSTRAINT `fk_cf_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cf_friend` FOREIGN KEY (`friend_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `story_highlights` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(60) NOT NULL,
    `cover_color` VARCHAR(20) NOT NULL DEFAULT '#2563eb',
    `cover_image` VARCHAR(255) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_sh_user` (`user_id`, `id`),
    CONSTRAINT `fk_sh_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `story_highlight_items` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `highlight_id` INT UNSIGNED NOT NULL,
    `story_id` INT UNSIGNED NULL DEFAULT NULL,
    `text_content` VARCHAR(300) NULL DEFAULT NULL,
    `bg_color` VARCHAR(20) NOT NULL DEFAULT '#2563eb',
    `image_path` VARCHAR(255) NULL DEFAULT NULL,
    `video_path` VARCHAR(255) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_shi_hl` (`highlight_id`, `id`),
    CONSTRAINT `fk_shi_hl` FOREIGN KEY (`highlight_id`) REFERENCES `story_highlights` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `creator_subscriptions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `subscriber_id` INT UNSIGNED NOT NULL,
    `creator_id` INT UNSIGNED NOT NULL,
    `amount_uzs` INT UNSIGNED NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_cs_sub_creator` (`subscriber_id`, `creator_id`, `expires_at`),
    KEY `idx_cs_creator` (`creator_id`),
    CONSTRAINT `fk_cs_sub` FOREIGN KEY (`subscriber_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cs_creator` FOREIGN KEY (`creator_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payout_requests` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `amount_uzs` INT UNSIGNED NOT NULL,
    `card_number` VARCHAR(32) NOT NULL,
    `card_holder` VARCHAR(80) NOT NULL,
    `status` ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    `admin_note` VARCHAR(255) NULL DEFAULT NULL,
    `processed_by` INT UNSIGNED NULL DEFAULT NULL,
    `processed_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_payout_status` (`status`, `id`),
    KEY `idx_payout_user` (`user_id`, `id`),
    CONSTRAINT `fk_payout_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `quiz_answers` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `post_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `selected_idx` TINYINT UNSIGNED NOT NULL,
    `is_correct` TINYINT(1) NOT NULL DEFAULT 0,
    `reward_coins` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_quiz_post_user` (`post_id`, `user_id`),
    CONSTRAINT `fk_qa_post` FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_qa_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `conversation_prefs` (
    `user_id` INT UNSIGNED NOT NULL,
    `partner_id` INT UNSIGNED NOT NULL,
    `folder` ENUM('personal', 'archive') NOT NULL DEFAULT 'personal',
    `is_archived` TINYINT(1) NOT NULL DEFAULT 0,
    `is_muted` TINYINT(1) NOT NULL DEFAULT 0,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`user_id`, `partner_id`),
    CONSTRAINT `fk_cp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cp_partner` FOREIGN KEY (`partner_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `watch_parties` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `host_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(140) NOT NULL,
    `media_url` VARCHAR(500) NULL DEFAULT NULL,
    `media_path` VARCHAR(255) NULL DEFAULT NULL,
    `is_playing` TINYINT(1) NOT NULL DEFAULT 0,
    `playback_time` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    `status` ENUM('active', 'ended') NOT NULL DEFAULT 'active',
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_wp_status` (`status`, `id`),
    CONSTRAINT `fk_wp_host` FOREIGN KEY (`host_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `watch_party_messages` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `party_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `content` VARCHAR(400) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_wpm_party` (`party_id`, `id`),
    CONSTRAINT `fk_wpm_party` FOREIGN KEY (`party_id`) REFERENCES `watch_parties` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_wpm_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `coin_shop_items` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code` VARCHAR(40) NOT NULL,
    `title` VARCHAR(80) NOT NULL,
    `description` VARCHAR(200) NOT NULL DEFAULT '',
    `category` ENUM('frame', 'badge') NOT NULL DEFAULT 'badge',
    `emoji` VARCHAR(16) NOT NULL DEFAULT '✨',
    `accent_color` VARCHAR(16) NOT NULL DEFAULT '#007AFF',
    `price_coins` INT UNSIGNED NOT NULL DEFAULT 50,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_shop_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `user_shop_inventory` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `item_code` VARCHAR(40) NOT NULL,
    `is_equipped` TINYINT(1) NOT NULL DEFAULT 0,
    `purchased_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_user_shop_item` (`user_id`, `item_code`),
    KEY `idx_usi_user` (`user_id`, `is_equipped`),
    CONSTRAINT `fk_usi_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `story_reactions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `story_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `emoji` VARCHAR(16) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_story_react_user` (`story_id`, `user_id`),
    KEY `idx_sr_story` (`story_id`),
    CONSTRAINT `fk_sr_story` FOREIGN KEY (`story_id`) REFERENCES `stories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 26. Jonli efir moderatorlari va cheklovlari
CREATE TABLE IF NOT EXISTS `live_stream_moderators` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `stream_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `assigned_by` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_lsm_stream_user` (`stream_id`, `user_id`),
    CONSTRAINT `fk_lsm_stream` FOREIGN KEY (`stream_id`) REFERENCES `live_streams` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_lsm_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `live_stream_bans` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `stream_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `banned_by` INT UNSIGNED NOT NULL,
    `kind` ENUM('mute', 'kick') NOT NULL DEFAULT 'mute',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_lsb_stream_user` (`stream_id`, `user_id`),
    CONSTRAINT `fk_lsb_stream` FOREIGN KEY (`stream_id`) REFERENCES `live_streams` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_lsb_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 27. Milo Market (E'lonlar, Raqamli mahsulotlar & Escrow bitimlar)
CREATE TABLE IF NOT EXISTS `market_items` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `seller_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(140) NOT NULL,
    `description` TEXT NOT NULL,
    `category` VARCHAR(60) NOT NULL DEFAULT 'Umumiy',
    `item_type` ENUM('physical', 'digital', 'service') NOT NULL DEFAULT 'physical',
    `price_uzs` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `price_coins` INT UNSIGNED NOT NULL DEFAULT 0,
    `image_path` VARCHAR(255) NULL DEFAULT NULL,
    `digital_file_path` VARCHAR(255) NULL DEFAULT NULL,
    `digital_file_name` VARCHAR(160) NULL DEFAULT NULL,
    `stock_count` INT UNSIGNED NOT NULL DEFAULT 1,
    `sales_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `status` ENUM('active', 'sold', 'archived') NOT NULL DEFAULT 'active',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_mi_status` (`status`, `id`),
    KEY `idx_mi_seller` (`seller_id`),
    CONSTRAINT `fk_mi_seller` FOREIGN KEY (`seller_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `market_orders` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `item_id` INT UNSIGNED NOT NULL,
    `buyer_id` INT UNSIGNED NOT NULL,
    `seller_id` INT UNSIGNED NOT NULL,
    `currency` ENUM('uzs', 'coins') NOT NULL DEFAULT 'uzs',
    `amount` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `promo_code` VARCHAR(32) NULL DEFAULT NULL,
    `discount_amount` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `status` ENUM('escrow', 'delivered', 'completed', 'cancelled') NOT NULL DEFAULT 'escrow',
    `buyer_note` VARCHAR(240) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_mo_buyer` (`buyer_id`, `id`),
    KEY `idx_mo_seller` (`seller_id`, `id`),
    CONSTRAINT `fk_mo_item` FOREIGN KEY (`item_id`) REFERENCES `market_items` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_mo_buyer` FOREIGN KEY (`buyer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_mo_seller` FOREIGN KEY (`seller_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 28. Milo Events (Tadbirlar & QR Chiptalar)
CREATE TABLE IF NOT EXISTS `events` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `organizer_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(140) NOT NULL,
    `description` TEXT NOT NULL,
    `event_type` ENUM('offline', 'online') NOT NULL DEFAULT 'offline',
    `location_text` VARCHAR(200) NOT NULL DEFAULT '',
    `starts_at` DATETIME NOT NULL,
    `capacity` INT UNSIGNED NOT NULL DEFAULT 0,
    `price_uzs` INT UNSIGNED NOT NULL DEFAULT 0,
    `price_coins` INT UNSIGNED NOT NULL DEFAULT 0,
    `cover_path` VARCHAR(255) NULL DEFAULT NULL,
    `status` ENUM('upcoming', 'live', 'ended', 'cancelled') NOT NULL DEFAULT 'upcoming',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_events_starts` (`status`, `starts_at`),
    KEY `idx_events_org` (`organizer_id`),
    CONSTRAINT `fk_events_org` FOREIGN KEY (`organizer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `event_tickets` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `event_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `ticket_code` VARCHAR(40) NOT NULL,
    `rsvp_status` ENUM('going', 'interested', 'checked_in') NOT NULL DEFAULT 'going',
    `currency` ENUM('free', 'uzs', 'coins') NOT NULL DEFAULT 'free',
    `paid_amount` INT UNSIGNED NOT NULL DEFAULT 0,
    `checked_in_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_et_event_user` (`event_id`, `user_id`),
    UNIQUE KEY `uq_et_code` (`ticket_code`),
    CONSTRAINT `fk_et_event` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_et_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 29. Milo Jobs (Vakansiyalar & Frilans buyurtmalar)
CREATE TABLE IF NOT EXISTS `job_listings` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `author_id` INT UNSIGNED NOT NULL,
    `club_id` INT UNSIGNED NULL DEFAULT NULL,
    `listing_type` ENUM('vacancy', 'freelance') NOT NULL DEFAULT 'vacancy',
    `title` VARCHAR(140) NOT NULL,
    `company_name` VARCHAR(100) NOT NULL DEFAULT '',
    `description` TEXT NOT NULL,
    `budget_text` VARCHAR(100) NOT NULL DEFAULT '',
    `location_text` VARCHAR(120) NOT NULL DEFAULT '',
    `remote_allowed` TINYINT(1) NOT NULL DEFAULT 1,
    `status` ENUM('open', 'closed') NOT NULL DEFAULT 'open',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_jobs_status` (`status`, `id`),
    KEY `idx_jobs_author` (`author_id`),
    CONSTRAINT `fk_jobs_author` FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `job_applications` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `job_id` INT UNSIGNED NOT NULL,
    `applicant_id` INT UNSIGNED NOT NULL,
    `cover_note` VARCHAR(600) NOT NULL DEFAULT '',
    `portfolio_url` VARCHAR(300) NULL DEFAULT NULL,
    `cv_path` VARCHAR(255) NULL DEFAULT NULL,
    `cv_name` VARCHAR(160) NULL DEFAULT NULL,
    `status` ENUM('pending', 'shortlisted', 'rejected') NOT NULL DEFAULT 'pending',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_ja_job_user` (`job_id`, `applicant_id`),
    CONSTRAINT `fk_ja_job` FOREIGN KEY (`job_id`) REFERENCES `job_listings` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ja_user` FOREIGN KEY (`applicant_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 30. Sotuvchi va Tadbir chegirma kuponlari (Promo-kodlar)
CREATE TABLE IF NOT EXISTS `discount_coupons` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `creator_id` INT UNSIGNED NOT NULL,
    `code` VARCHAR(32) NOT NULL,
    `target_type` ENUM('all', 'market', 'event') NOT NULL DEFAULT 'all',
    `discount_percent` TINYINT UNSIGNED NOT NULL DEFAULT 10,
    `max_uses` INT UNSIGNED NOT NULL DEFAULT 0,
    `used_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `expires_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_dc_code` (`code`),
    KEY `idx_dc_creator` (`creator_id`),
    CONSTRAINT `fk_dc_creator` FOREIGN KEY (`creator_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 32. Milo Market xaridor sharhlari (1-5 yulduz)
CREATE TABLE IF NOT EXISTS `market_reviews` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `item_id` INT UNSIGNED NOT NULL,
    `order_id` INT UNSIGNED NOT NULL,
    `reviewer_id` INT UNSIGNED NOT NULL,
    `rating` TINYINT UNSIGNED NOT NULL,
    `comment` VARCHAR(500) NOT NULL DEFAULT '',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_mr_order` (`order_id`),
    KEY `idx_mr_item` (`item_id`, `id`),
    CONSTRAINT `fk_mr_item` FOREIGN KEY (`item_id`) REFERENCES `market_items` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_mr_order` FOREIGN KEY (`order_id`) REFERENCES `market_orders` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_mr_reviewer` FOREIGN KEY (`reviewer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 33. Verifikatsiya ("Ko'k belgi") arizalari
CREATE TABLE IF NOT EXISTS `verification_requests` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `full_name` VARCHAR(120) NOT NULL,
    `category` VARCHAR(60) NOT NULL DEFAULT 'Creator',
    `reason` VARCHAR(500) NOT NULL,
    `social_link` VARCHAR(255) NULL DEFAULT NULL,
    `status` ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    `admin_note` VARCHAR(255) NULL DEFAULT NULL,
    `reviewed_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_vr_user` (`user_id`),
    KEY `idx_vr_status` (`status`, `id`),
    CONSTRAINT `fk_vr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 34. P2P hamyon o'tkazmalari (So'm / Tanga)
CREATE TABLE IF NOT EXISTS `wallet_transfers` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `sender_id` INT UNSIGNED NOT NULL,
    `recipient_id` INT UNSIGNED NOT NULL,
    `currency` ENUM('uzs', 'coins') NOT NULL DEFAULT 'uzs',
    `amount` BIGINT UNSIGNED NOT NULL,
    `note` VARCHAR(240) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_wt_sender` (`sender_id`, `id`),
    KEY `idx_wt_recipient` (`recipient_id`, `id`),
    CONSTRAINT `fk_wt_sender` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_wt_recipient` FOREIGN KEY (`recipient_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 35. Guruh va kanal chat so'rovnomasi ovozlari
CREATE TABLE IF NOT EXISTS `chat_group_poll_votes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `message_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `option_idx` TINYINT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_cgpv_msg_user` (`message_id`, `user_id`),
    CONSTRAINT `fk_cgpv_msg` FOREIGN KEY (`message_id`) REFERENCES `chat_group_messages` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cgpv_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 36. Guruh/kanal qo'shilish so'rovlari (yopiq guruh/kanallar)
CREATE TABLE IF NOT EXISTS `chat_group_join_requests` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `group_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `status` ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    `note` VARCHAR(200) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_cgjr_grp_user` (`group_id`, `user_id`),
    KEY `idx_cgjr_status` (`group_id`, `status`),
    CONSTRAINT `fk_cgjr_group` FOREIGN KEY (`group_id`) REFERENCES `chat_groups` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cgjr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 37. Guruh/kanalda bloklangan foydalanuvchilar
CREATE TABLE IF NOT EXISTS `chat_group_bans` (
    `group_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `banned_by` INT UNSIGNED NULL DEFAULT NULL,
    `reason` VARCHAR(240) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`group_id`, `user_id`),
    CONSTRAINT `fk_cgb_group` FOREIGN KEY (`group_id`) REFERENCES `chat_groups` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cgb_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 38. Guruh/kanal admin harakatlari jurnali
CREATE TABLE IF NOT EXISTS `chat_group_logs` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `group_id` INT UNSIGNED NOT NULL,
    `actor_id` INT UNSIGNED NOT NULL,
    `action_type` VARCHAR(48) NOT NULL,
    `target_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `details` VARCHAR(255) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_cgl_group` (`group_id`, `id`),
    CONSTRAINT `fk_cgl_group` FOREIGN KEY (`group_id`) REFERENCES `chat_groups` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cgl_actor` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 39. Guruh va kanal xabarlariga emoji reaksiyalar
CREATE TABLE IF NOT EXISTS `chat_group_reactions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `message_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `emoji` VARCHAR(16) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_cgre_msg_user` (`message_id`, `user_id`),
    CONSTRAINT `fk_cgre_msg` FOREIGN KEY (`message_id`) REFERENCES `chat_group_messages` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cgre_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
