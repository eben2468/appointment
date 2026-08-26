-- ===========================================================================
-- 002 — Scheduling foundations: availability, blocked periods, holidays, rooms
-- ===========================================================================

CREATE TABLE IF NOT EXISTS `availability_rules` (
    `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    -- 0 = Sunday … 6 = Saturday
    `day_of_week`     TINYINT UNSIGNED NOT NULL,
    `is_working_day`  TINYINT(1) NOT NULL DEFAULT 1,
    `start_time`      TIME NOT NULL DEFAULT '08:00:00',
    `end_time`        TIME NOT NULL DEFAULT '17:00:00',
    `break_start`     TIME NULL,
    `break_end`       TIME NULL,
    `slot_minutes`    SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    `notes`           VARCHAR(255) NULL,
    `updated_by`      INT UNSIGNED NULL,
    `created_at`      DATETIME NOT NULL,
    `updated_at`      DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `availability_day_unique` (`day_of_week`),
    CONSTRAINT `availability_updated_by_fk`
        FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `blocked_times` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `title`       VARCHAR(150) NOT NULL,
    `reason_type` ENUM('leave','travel','conference','personal','official','holiday','other')
                  NOT NULL DEFAULT 'other',
    `start_date`  DATE NOT NULL,
    `end_date`    DATE NOT NULL,
    `start_time`  TIME NULL,
    `end_time`    TIME NULL,
    `is_all_day`  TINYINT(1) NOT NULL DEFAULT 1,
    `notes`       TEXT NULL,
    `created_by`  INT UNSIGNED NULL,
    `created_at`  DATETIME NOT NULL,
    `updated_at`  DATETIME NULL,
    PRIMARY KEY (`id`),
    KEY `blocked_times_range_index` (`start_date`, `end_date`),
    CONSTRAINT `blocked_times_created_by_fk`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `holidays` (
    `id`                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name`                 VARCHAR(150) NOT NULL,
    `holiday_date`         DATE NOT NULL,
    `is_recurring_yearly`  TINYINT(1) NOT NULL DEFAULT 1,
    `notes`                VARCHAR(255) NULL,
    `created_at`           DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `holidays_date_index` (`holiday_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `meeting_rooms` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name`       VARCHAR(120) NOT NULL,
    `code`       VARCHAR(30)  NULL,
    `location`   VARCHAR(180) NULL,
    `capacity`   SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    `facilities` VARCHAR(500) NULL,
    `room_type`  ENUM('physical','virtual') NOT NULL DEFAULT 'physical',
    `status`     ENUM('available','maintenance','retired') NOT NULL DEFAULT 'available',
    `notes`      TEXT NULL,
    `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `meeting_rooms_name_unique` (`name`),
    KEY `meeting_rooms_status_index` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `appointment_categories` (
    `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name`              VARCHAR(120) NOT NULL,
    `slug`              VARCHAR(120) NOT NULL,
    `description`       VARCHAR(255) NULL,
    `colour`            CHAR(7) NOT NULL DEFAULT '#1B3A6B',
    `default_duration`  SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    `requires_approval` TINYINT(1) NOT NULL DEFAULT 1,
    `is_confidential`   TINYINT(1) NOT NULL DEFAULT 0,
    `sort_order`        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `is_active`         TINYINT(1) NOT NULL DEFAULT 1,
    `created_at`        DATETIME NOT NULL,
    `updated_at`        DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `appointment_categories_slug_unique` (`slug`),
    KEY `appointment_categories_active_index` (`is_active`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Reference table describing the workflow states. Kept in the database so the
-- UI colours/labels are configurable and reports can join against it.
CREATE TABLE IF NOT EXISTS `appointment_statuses` (
    `slug`        VARCHAR(30) NOT NULL,
    `name`        VARCHAR(60) NOT NULL,
    `description` VARCHAR(255) NULL,
    `colour`      CHAR(7) NOT NULL DEFAULT '#64748B',
    `is_active`   TINYINT(1) NOT NULL DEFAULT 1,
    `is_terminal` TINYINT(1) NOT NULL DEFAULT 0,
    `blocks_slot` TINYINT(1) NOT NULL DEFAULT 0,
    `sort_order`  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `recurring_appointments` (
    `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `title`            VARCHAR(180) NOT NULL,
    `purpose`          VARCHAR(255) NULL,
    `category_id`      INT UNSIGNED NULL,
    `room_id`          INT UNSIGNED NULL,
    `frequency`        ENUM('daily','weekly','monthly','custom') NOT NULL DEFAULT 'weekly',
    `interval_value`   TINYINT UNSIGNED NOT NULL DEFAULT 1,
    -- CSV of day numbers (0-6) for weekly/custom recurrence
    `days_of_week`     VARCHAR(20) NULL,
    `day_of_month`     TINYINT UNSIGNED NULL,
    `start_date`       DATE NOT NULL,
    `end_date`         DATE NULL,
    `start_time`       TIME NOT NULL,
    `duration_minutes` SMALLINT UNSIGNED NOT NULL DEFAULT 60,
    `is_private`       TINYINT(1) NOT NULL DEFAULT 0,
    `status`           ENUM('active','paused','ended') NOT NULL DEFAULT 'active',
    `last_generated`   DATE NULL,
    `created_by`       INT UNSIGNED NULL,
    `created_at`       DATETIME NOT NULL,
    `updated_at`       DATETIME NULL,
    PRIMARY KEY (`id`),
    KEY `recurring_status_index` (`status`, `start_date`),
    CONSTRAINT `recurring_category_fk`
        FOREIGN KEY (`category_id`) REFERENCES `appointment_categories` (`id`) ON DELETE SET NULL,
    CONSTRAINT `recurring_room_fk`
        FOREIGN KEY (`room_id`) REFERENCES `meeting_rooms` (`id`) ON DELETE SET NULL,
    CONSTRAINT `recurring_created_by_fk`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
