-- Subtext v13.0: API-siz telefon raqami orqali ro'yxatdan o'tish rejimi (direct vs otp)
-- Ishga tushirish: mysql -u social_user -pparol123 social_mvp < migration_v13_apiless_phone.sql

INSERT IGNORE INTO `site_settings` (`setting_key`, `setting_value`) VALUES
    ('phone_auth_mode', 'direct');
