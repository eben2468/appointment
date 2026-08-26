-- ---------------------------------------------------------------------------
-- 006  Branding images
--
-- The logo and the sign-in photograph are uploaded through the interface, so
-- they move out of the General form into a group of their own. Left in
-- "general" they appeared as editable text fields holding a raw storage path,
-- which nobody should be typing by hand.
-- ---------------------------------------------------------------------------

UPDATE `settings` SET `group` = 'branding' WHERE `key` = 'logo_path';

INSERT IGNORE INTO `settings`
    (`key`, `value`, `group`, `type`, `label`, `description`, `options`, `sort_order`, `created_at`, `updated_at`)
VALUES
    ('login_image_path', '', 'branding', 'string', 'Sign-in image',
     'A photograph shown behind the sign-in panel.', NULL, 10, NOW(), NOW()),

    ('login_image_overlay', '62', 'branding', 'int', 'Sign-in image overlay',
     'How strongly the institutional colour is laid over the photograph, 0 to 100.', NULL, 20, NOW(), NOW());
