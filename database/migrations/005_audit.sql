-- ===========================================================================
-- 005 — Audit trail
--
-- Append-only by convention and by permission: no part of the application
-- issues UPDATE or DELETE against this table, and no role is granted a
-- permission that would allow it. Rows carry the acting user's name as text so
-- the history stays readable even if that user is later removed.
-- ===========================================================================

CREATE TABLE IF NOT EXISTS `audit_logs` (
    `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`     INT UNSIGNED NULL,
    `user_name`   VARCHAR(150) NOT NULL DEFAULT 'System',
    `user_role`   VARCHAR(60)  NULL,
    `action`      VARCHAR(60)  NOT NULL,
    `module`      VARCHAR(60)  NOT NULL,
    `description` VARCHAR(500) NOT NULL,
    `record_type` VARCHAR(60)  NULL,
    `record_id`   INT UNSIGNED NULL,
    `before_json` TEXT NULL,
    `after_json`  TEXT NULL,
    `ip_address`  VARCHAR(45)  NULL,
    `user_agent`  VARCHAR(500) NULL,
    `created_at`  DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `audit_logs_user_index` (`user_id`, `created_at`),
    KEY `audit_logs_module_index` (`module`, `created_at`),
    KEY `audit_logs_record_index` (`record_type`, `record_id`),
    KEY `audit_logs_action_index` (`action`),
    CONSTRAINT `audit_logs_user_fk`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `migrations` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `filename`   VARCHAR(150) NOT NULL,
    `checksum`   CHAR(64) NOT NULL,
    `ran_at`     DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `migrations_filename_unique` (`filename`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
