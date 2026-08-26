-- ===========================================================================
-- 004 — Notifications, message templates and delivery logs
-- ===========================================================================

CREATE TABLE IF NOT EXISTS `notification_templates` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `slug`        VARCHAR(80) NOT NULL,
    `name`        VARCHAR(150) NOT NULL,
    `channel`     ENUM('email','sms','whatsapp','in_app') NOT NULL DEFAULT 'email',
    `subject`     VARCHAR(255) NULL,
    `body_html`   MEDIUMTEXT NULL,
    `body_text`   TEXT NULL,
    `variables`   VARCHAR(500) NULL,
    `description` VARCHAR(255) NULL,
    `is_active`   TINYINT(1) NOT NULL DEFAULT 1,
    `is_system`   TINYINT(1) NOT NULL DEFAULT 1,
    `created_at`  DATETIME NOT NULL,
    `updated_at`  DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `notification_templates_slug_channel_unique` (`slug`, `channel`),
    KEY `notification_templates_channel_index` (`channel`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `notifications` (
    `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`        INT UNSIGNED NOT NULL,
    `type`           VARCHAR(60) NOT NULL,
    `title`          VARCHAR(180) NOT NULL,
    `message`        VARCHAR(500) NULL,
    `link`           VARCHAR(255) NULL,
    `icon`           VARCHAR(40) NULL,
    `severity`       ENUM('info','success','warning','danger') NOT NULL DEFAULT 'info',
    `appointment_id` INT UNSIGNED NULL,
    `is_read`        TINYINT(1) NOT NULL DEFAULT 0,
    `read_at`        DATETIME NULL,
    `created_at`     DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `notifications_user_index` (`user_id`, `is_read`, `created_at`),
    CONSTRAINT `notifications_user_fk`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `notifications_appointment_fk`
        FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `email_logs` (
    `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `to_email`       VARCHAR(190) NOT NULL,
    `to_name`        VARCHAR(150) NULL,
    `subject`        VARCHAR(255) NOT NULL,
    `body_html`      MEDIUMTEXT NULL,
    `template_slug`  VARCHAR(80) NULL,
    `appointment_id` INT UNSIGNED NULL,
    `status`         ENUM('queued','sent','failed','logged') NOT NULL DEFAULT 'queued',
    `driver`         VARCHAR(20) NULL,
    `error`          VARCHAR(500) NULL,
    `attempts`       TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `sent_at`        DATETIME NULL,
    `created_at`     DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `email_logs_status_index` (`status`, `created_at`),
    KEY `email_logs_appointment_fk` (`appointment_id`),
    CONSTRAINT `email_logs_appointment_fk`
        FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sms_logs` (
    `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `to_phone`       VARCHAR(40) NOT NULL,
    `message`        VARCHAR(1000) NOT NULL,
    `channel`        ENUM('sms','whatsapp') NOT NULL DEFAULT 'sms',
    `template_slug`  VARCHAR(80) NULL,
    `appointment_id` INT UNSIGNED NULL,
    `status`         ENUM('queued','sent','failed','logged') NOT NULL DEFAULT 'queued',
    `driver`         VARCHAR(20) NULL,
    `provider_ref`   VARCHAR(120) NULL,
    `error`          VARCHAR(500) NULL,
    `sent_at`        DATETIME NULL,
    `created_at`     DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `sms_logs_status_index` (`status`, `created_at`),
    CONSTRAINT `sms_logs_appointment_fk`
        FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reminders` (
    `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `appointment_id` INT UNSIGNED NOT NULL,
    `kind`           ENUM('24h','1h','custom') NOT NULL DEFAULT 'custom',
    `offset_minutes` INT NOT NULL DEFAULT 1440,
    -- UTC instant at which the reminder becomes due
    `remind_at`      DATETIME NOT NULL,
    `channel`        ENUM('email','sms','whatsapp','in_app') NOT NULL DEFAULT 'email',
    `status`         ENUM('scheduled','sent','skipped','failed') NOT NULL DEFAULT 'scheduled',
    `sent_at`        DATETIME NULL,
    `error`          VARCHAR(500) NULL,
    `created_at`     DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `reminders_unique` (`appointment_id`, `kind`, `channel`),
    KEY `reminders_due_index` (`status`, `remind_at`),
    CONSTRAINT `reminders_appointment_fk`
        FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
