-- Subtext v11.0: Platformada faqat BITTA Bosh Administrator (Single Admin Constraint)
-- Ishga tushirish: mysql -u social_user -pparol123 social_mvp < migration_v11_single_admin.sql

ALTER TABLE `users`
    ADD COLUMN `single_admin_slot` TINYINT UNSIGNED
        GENERATED ALWAYS AS (IF(`role` = 'admin', 1, NULL)) VIRTUAL AFTER `role`,
    ADD UNIQUE KEY `uq_users_single_admin` (`single_admin_slot`);
