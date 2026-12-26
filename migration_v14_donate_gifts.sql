-- Subtext v14.0: Post Donatlari va To'lovlar uchun Gift Stikerlar / GIFlar
-- Ishga tushirish: mysql -u social_user -pparol123 social_mvp < migration_v14_donate_gifts.sql

SET @col_pt_gift = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payment_transactions' AND COLUMN_NAME = 'gift_code'
);
SET @sql_pt_gift = IF(
    @col_pt_gift = 0,
    'ALTER TABLE `payment_transactions` ADD COLUMN `gift_code` VARCHAR(32) NULL DEFAULT NULL AFTER `note_text`',
    'SELECT 1'
);
PREPARE stmt_pt_gift FROM @sql_pt_gift;
EXECUTE stmt_pt_gift;
DEALLOCATE PREPARE stmt_pt_gift;

SET @col_pd_gift = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'post_donations' AND COLUMN_NAME = 'gift_code'
);
SET @sql_pd_gift = IF(
    @col_pd_gift = 0,
    'ALTER TABLE `post_donations` ADD COLUMN `gift_code` VARCHAR(32) NULL DEFAULT NULL AFTER `message`, ADD COLUMN `gift_emoji` VARCHAR(16) NULL DEFAULT NULL AFTER `gift_code`, ADD COLUMN `gift_name` VARCHAR(40) NULL DEFAULT NULL AFTER `gift_emoji`, ADD KEY `idx_pdon_gift` (`post_id`, `gift_code`)',
    'SELECT 1'
);
PREPARE stmt_pd_gift FROM @sql_pd_gift;
EXECUTE stmt_pd_gift;
DEALLOCATE PREPARE stmt_pd_gift;
