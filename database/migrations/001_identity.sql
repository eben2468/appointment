-- ===========================================================================
-- 001 — Identity, access control and configuration
-- ===========================================================================

CREATE TABLE IF NOT EXISTS `roles` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `slug`        VARCHAR(50)  NOT NULL,
    `name`        VARCHAR(100) NOT NULL,
    `description` VARCHAR(255) NULL,
    -- Lower level = broader authority. Used to stop a user editing a role above their own.
    `level`       TINYINT UNSIGNED NOT NULL DEFAULT 50,
    `is_system`   TINYINT(1) NOT NULL DEFAULT 0,
    `created_at`  DATETIME NOT NULL,
    `updated_at`  DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `roles_slug_unique` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `permissions` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `slug`        VARCHAR(80)  NOT NULL,
    `name`        VARCHAR(120) NOT NULL,
    `module`      VARCHAR(60)  NOT NULL,
    `description` VARCHAR(255) NULL,
    `created_at`  DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `permissions_slug_unique` (`slug`),
    KEY `permissions_module_index` (`module`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `role_permissions` (
    `role_id`       INT UNSIGNED NOT NULL,
    `permission_id` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`role_id`, `permission_id`),
    KEY `role_permissions_permission_fk` (`permission_id`),
    CONSTRAINT `role_permissions_role_fk`
        FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
    CONSTRAINT `role_permissions_permission_fk`
        FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `departments` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name`       VARCHAR(150) NOT NULL,
    `code`       VARCHAR(30)  NULL,
    `head_name`  VARCHAR(150) NULL,
    `email`      VARCHAR(190) NULL,
    `phone`      VARCHAR(40)  NULL,
    `is_active`  TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `departments_name_unique` (`name`),
    KEY `departments_active_index` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `users` (
    `id`                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `uuid`                 CHAR(36) NOT NULL,
    `first_name`           VARCHAR(80)  NOT NULL,
    `last_name`            VARCHAR(80)  NOT NULL,
    `email`                VARCHAR(190) NOT NULL,
    `username`             VARCHAR(60)  NULL,
    `phone`                VARCHAR(40)  NULL,
    `password_hash`        VARCHAR(255) NOT NULL,
    `role_id`              INT UNSIGNED NOT NULL,
    `department_id`        INT UNSIGNED NULL,
    `job_title`            VARCHAR(120) NULL,
    `avatar_path`          VARCHAR(255) NULL,
    `status`               ENUM('active','suspended','invited') NOT NULL DEFAULT 'active',
    `is_demo`              TINYINT(1) NOT NULL DEFAULT 0,
    `must_change_password` TINYINT(1) NOT NULL DEFAULT 0,
    `two_factor_enabled`   TINYINT(1) NOT NULL DEFAULT 0,
    `two_factor_secret`    VARCHAR(64) NULL,
    `notify_email`         TINYINT(1) NOT NULL DEFAULT 1,
    `notify_sms`           TINYINT(1) NOT NULL DEFAULT 0,
    `last_login_at`        DATETIME NULL,
    `last_login_ip`        VARCHAR(45) NULL,
    `failed_attempts`      TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `locked_until`         DATETIME NULL,
    `password_changed_at`  DATETIME NULL,
    `created_at`           DATETIME NOT NULL,
    `updated_at`           DATETIME NULL,
    `deleted_at`           DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `users_email_unique` (`email`),
    UNIQUE KEY `users_uuid_unique` (`uuid`),
    UNIQUE KEY `users_username_unique` (`username`),
    KEY `users_role_fk` (`role_id`),
    KEY `users_department_fk` (`department_id`),
    KEY `users_status_index` (`status`, `deleted_at`),
    CONSTRAINT `users_role_fk`
        FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `users_department_fk`
        FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `login_attempts` (
    `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `identifier` VARCHAR(190) NOT NULL,
    `user_id`    INT UNSIGNED NULL,
    `ip_address` VARCHAR(45)  NOT NULL,
    `user_agent` VARCHAR(500) NULL,
    `successful` TINYINT(1) NOT NULL DEFAULT 0,
    `reason`     VARCHAR(120) NULL,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `login_attempts_identifier_index` (`identifier`, `created_at`),
    KEY `login_attempts_user_index` (`user_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `password_resets` (
    `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`    INT UNSIGNED NOT NULL,
    `selector`   CHAR(24) NOT NULL,
    `token_hash` CHAR(64) NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `used_at`    DATETIME NULL,
    `ip_address` VARCHAR(45) NULL,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `password_resets_selector_unique` (`selector`),
    KEY `password_resets_user_fk` (`user_id`),
    CONSTRAINT `password_resets_user_fk`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `remember_tokens` (
    `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`    INT UNSIGNED NOT NULL,
    `selector`   CHAR(18) NOT NULL,
    `token_hash` CHAR(64) NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `remember_tokens_selector_unique` (`selector`),
    KEY `remember_tokens_user_fk` (`user_id`),
    CONSTRAINT `remember_tokens_user_fk`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rate_limits` (
    `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `bucket_key`   CHAR(64) NOT NULL,
    `hits`         INT UNSIGNED NOT NULL DEFAULT 0,
    `window_start` INT UNSIGNED NOT NULL,
    `created_at`   DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `rate_limits_bucket_unique` (`bucket_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `settings` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `key`         VARCHAR(80)  NOT NULL,
    `value`       TEXT NULL,
    `group`       VARCHAR(40)  NOT NULL DEFAULT 'general',
    `type`        ENUM('string','int','bool','json','text','time','select') NOT NULL DEFAULT 'string',
    `label`       VARCHAR(150) NOT NULL,
    `description` VARCHAR(255) NULL,
    `options`     TEXT NULL,
    `sort_order`  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `created_at`  DATETIME NOT NULL,
    `updated_at`  DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `settings_key_unique` (`key`),
    KEY `settings_group_index` (`group`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
