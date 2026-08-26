-- ===========================================================================
-- 003 — Visitors, appointments and everything hanging off an appointment
-- ===========================================================================

CREATE TABLE IF NOT EXISTS `visitors` (
    `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `uuid`           CHAR(36) NOT NULL,
    `full_name`      VARCHAR(160) NOT NULL,
    `email`          VARCHAR(190) NULL,
    `phone`          VARCHAR(40)  NULL,
    -- digits only, for reliable duplicate detection across formats
    `phone_digits`   VARCHAR(20)  NULL,
    `organization`   VARCHAR(180) NULL,
    `position`       VARCHAR(150) NULL,
    `country`        VARCHAR(80)  NULL DEFAULT 'Ghana',
    `address`        VARCHAR(255) NULL,
    `visitor_type`   ENUM('public','staff','student','organisation','government','media','partner')
                     NOT NULL DEFAULT 'public',
    `notes`          TEXT NULL,
    `is_vip`         TINYINT(1) NOT NULL DEFAULT 0,
    `is_blacklisted` TINYINT(1) NOT NULL DEFAULT 0,
    `user_id`        INT UNSIGNED NULL,
    `is_demo`        TINYINT(1) NOT NULL DEFAULT 0,
    `created_by`     INT UNSIGNED NULL,
    `created_at`     DATETIME NOT NULL,
    `updated_at`     DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `visitors_uuid_unique` (`uuid`),
    KEY `visitors_email_index` (`email`),
    KEY `visitors_phone_index` (`phone_digits`),
    KEY `visitors_name_index` (`full_name`),
    KEY `visitors_org_index` (`organization`),
    CONSTRAINT `visitors_user_fk`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `visitors_created_by_fk`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `appointments` (
    `id`                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `reference`           VARCHAR(24) NOT NULL,
    `visitor_id`          INT UNSIGNED NULL,
    `category_id`         INT UNSIGNED NULL,
    `room_id`             INT UNSIGNED NULL,
    `recurring_id`        INT UNSIGNED NULL,
    -- The executive the appointment is with (normally the Vice-Chancellor).
    `assigned_to`         INT UNSIGNED NULL,
    -- Internal staff member who requested it, when the request came from a signed-in user.
    `staff_user_id`       INT UNSIGNED NULL,

    `title`               VARCHAR(200) NOT NULL,
    `purpose`             VARCHAR(255) NULL,
    `description`         TEXT NULL,

    `appointment_date`    DATE NOT NULL,
    `start_time`          TIME NOT NULL,
    `end_time`            TIME NOT NULL,
    `duration_minutes`    SMALLINT UNSIGNED NOT NULL DEFAULT 30,

    `meeting_mode`        ENUM('physical','virtual','telephone') NOT NULL DEFAULT 'physical',
    `location_text`       VARCHAR(200) NULL,
    `virtual_link`        VARCHAR(500) NULL,
    `number_of_visitors`  SMALLINT UNSIGNED NOT NULL DEFAULT 1,

    `status`              ENUM('pending','info_requested','confirmed','rescheduled','checked_in',
                               'completed','declined','cancelled','no_show')
                          NOT NULL DEFAULT 'pending',
    `priority`            ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
    `is_private`          TINYINT(1) NOT NULL DEFAULT 0,
    `source`              ENUM('public','staff','office','recurring') NOT NULL DEFAULT 'public',

    -- What the requester originally asked for (kept even after the office reschedules).
    `preferred_date`      DATE NULL,
    `preferred_time`      TIME NULL,
    `alternative_date`    DATE NULL,
    `alternative_time`    TIME NULL,

    `original_date`       DATE NULL,
    `original_start_time` TIME NULL,
    `reschedule_count`    TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `reschedule_reason`   VARCHAR(500) NULL,

    `approved_by`         INT UNSIGNED NULL,
    `approved_at`         DATETIME NULL,
    `decline_reason`      VARCHAR(500) NULL,
    `declined_by`         INT UNSIGNED NULL,
    `cancelled_by`        INT UNSIGNED NULL,
    `cancelled_at`        DATETIME NULL,
    `cancellation_reason` VARCHAR(500) NULL,
    `cancelled_by_visitor` TINYINT(1) NOT NULL DEFAULT 0,
    `completed_at`        DATETIME NULL,
    `outcome`             ENUM('completed','follow_up_required','referred','rescheduled','resolved','other') NULL,

    -- Secret token used in public tracking links and QR payloads.
    `public_token`        CHAR(40) NOT NULL,
    `reminder_24h_sent`   TINYINT(1) NOT NULL DEFAULT 0,
    `reminder_1h_sent`    TINYINT(1) NOT NULL DEFAULT 0,

    `is_demo`             TINYINT(1) NOT NULL DEFAULT 0,
    `created_by`          INT UNSIGNED NULL,
    `created_at`          DATETIME NOT NULL,
    `updated_at`          DATETIME NULL,

    PRIMARY KEY (`id`),
    UNIQUE KEY `appointments_reference_unique` (`reference`),
    UNIQUE KEY `appointments_token_unique` (`public_token`),
    KEY `appointments_date_status_index` (`appointment_date`, `status`),
    KEY `appointments_slot_index` (`appointment_date`, `start_time`, `end_time`),
    KEY `appointments_status_index` (`status`),
    KEY `appointments_visitor_fk` (`visitor_id`),
    KEY `appointments_category_fk` (`category_id`),
    KEY `appointments_room_fk` (`room_id`),
    KEY `appointments_assigned_fk` (`assigned_to`),
    KEY `appointments_staff_fk` (`staff_user_id`),
    KEY `appointments_recurring_fk` (`recurring_id`),
    KEY `appointments_reminder_index` (`status`, `appointment_date`, `reminder_24h_sent`, `reminder_1h_sent`),
    CONSTRAINT `appointments_visitor_fk`
        FOREIGN KEY (`visitor_id`) REFERENCES `visitors` (`id`) ON DELETE SET NULL,
    CONSTRAINT `appointments_category_fk`
        FOREIGN KEY (`category_id`) REFERENCES `appointment_categories` (`id`) ON DELETE SET NULL,
    CONSTRAINT `appointments_room_fk`
        FOREIGN KEY (`room_id`) REFERENCES `meeting_rooms` (`id`) ON DELETE SET NULL,
    CONSTRAINT `appointments_recurring_fk`
        FOREIGN KEY (`recurring_id`) REFERENCES `recurring_appointments` (`id`) ON DELETE SET NULL,
    CONSTRAINT `appointments_assigned_fk`
        FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `appointments_staff_fk`
        FOREIGN KEY (`staff_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `appointments_created_by_fk`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `appointment_status_history` (
    `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `appointment_id` INT UNSIGNED NOT NULL,
    `from_status`    VARCHAR(30) NULL,
    `to_status`      VARCHAR(30) NOT NULL,
    `from_date`      DATE NULL,
    `from_time`      TIME NULL,
    `to_date`        DATE NULL,
    `to_time`        TIME NULL,
    `reason`         VARCHAR(500) NULL,
    `changed_by`     INT UNSIGNED NULL,
    `changed_by_name` VARCHAR(120) NULL,
    `created_at`     DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `status_history_appointment_index` (`appointment_id`, `created_at`),
    CONSTRAINT `status_history_appointment_fk`
        FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE CASCADE,
    CONSTRAINT `status_history_user_fk`
        FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `appointment_notes` (
    `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `appointment_id` INT UNSIGNED NOT NULL,
    `user_id`        INT UNSIGNED NULL,
    `author_name`    VARCHAR(120) NULL,
    `note`           TEXT NOT NULL,
    `note_type`      ENUM('general','briefing','outcome','internal') NOT NULL DEFAULT 'general',
    `is_private`     TINYINT(1) NOT NULL DEFAULT 1,
    `created_at`     DATETIME NOT NULL,
    `updated_at`     DATETIME NULL,
    PRIMARY KEY (`id`),
    KEY `appointment_notes_index` (`appointment_id`, `created_at`),
    CONSTRAINT `appointment_notes_appointment_fk`
        FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE CASCADE,
    CONSTRAINT `appointment_notes_user_fk`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `appointment_followups` (
    `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `appointment_id` INT UNSIGNED NULL,
    `visitor_id`     INT UNSIGNED NULL,
    `task`           VARCHAR(255) NOT NULL,
    `description`    TEXT NULL,
    `assigned_to`    INT UNSIGNED NULL,
    `due_date`       DATE NOT NULL,
    `priority`       ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
    `status`         ENUM('pending','in_progress','completed','cancelled') NOT NULL DEFAULT 'pending',
    `notes`          TEXT NULL,
    `completed_at`   DATETIME NULL,
    `completed_by`   INT UNSIGNED NULL,
    `created_by`     INT UNSIGNED NULL,
    `created_at`     DATETIME NOT NULL,
    `updated_at`     DATETIME NULL,
    PRIMARY KEY (`id`),
    KEY `followups_status_due_index` (`status`, `due_date`),
    KEY `followups_appointment_fk` (`appointment_id`),
    KEY `followups_assigned_fk` (`assigned_to`),
    CONSTRAINT `followups_appointment_fk`
        FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE CASCADE,
    CONSTRAINT `followups_visitor_fk`
        FOREIGN KEY (`visitor_id`) REFERENCES `visitors` (`id`) ON DELETE SET NULL,
    CONSTRAINT `followups_assigned_fk`
        FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `followups_completed_by_fk`
        FOREIGN KEY (`completed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `followups_created_by_fk`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `attachments` (
    `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `appointment_id` INT UNSIGNED NULL,
    `visitor_id`     INT UNSIGNED NULL,
    `original_name`  VARCHAR(255) NOT NULL,
    `stored_name`    VARCHAR(120) NOT NULL,
    `relative_path`  VARCHAR(255) NOT NULL,
    `mime_type`      VARCHAR(120) NOT NULL,
    `size_bytes`     INT UNSIGNED NOT NULL DEFAULT 0,
    `uploaded_by`    INT UNSIGNED NULL,
    `uploaded_by_visitor` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at`     DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `attachments_stored_unique` (`stored_name`),
    KEY `attachments_appointment_fk` (`appointment_id`),
    CONSTRAINT `attachments_appointment_fk`
        FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE CASCADE,
    CONSTRAINT `attachments_visitor_fk`
        FOREIGN KEY (`visitor_id`) REFERENCES `visitors` (`id`) ON DELETE SET NULL,
    CONSTRAINT `attachments_user_fk`
        FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `check_ins` (
    `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `appointment_id`   INT UNSIGNED NOT NULL,
    `badge_no`         VARCHAR(20) NULL,
    `checked_in_at`    DATETIME NOT NULL,
    `checked_in_by`    INT UNSIGNED NULL,
    `checked_out_at`   DATETIME NULL,
    `checked_out_by`   INT UNSIGNED NULL,
    `party_size`       SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    `notes`            VARCHAR(500) NULL,
    `created_at`       DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `check_ins_appointment_index` (`appointment_id`),
    CONSTRAINT `check_ins_appointment_fk`
        FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE CASCADE,
    CONSTRAINT `check_ins_in_by_fk`
        FOREIGN KEY (`checked_in_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `check_ins_out_by_fk`
        FOREIGN KEY (`checked_out_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `waiting_list` (
    `id`                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `visitor_id`          INT UNSIGNED NOT NULL,
    `category_id`         INT UNSIGNED NULL,
    `purpose`             VARCHAR(255) NULL,
    `preferred_date`      DATE NOT NULL,
    `earliest_time`       TIME NULL,
    `latest_time`         TIME NULL,
    `duration_minutes`    SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    `flexible_dates`      TINYINT(1) NOT NULL DEFAULT 1,
    `notes`               TEXT NULL,
    `status`              ENUM('waiting','notified','converted','expired','cancelled') NOT NULL DEFAULT 'waiting',
    `notified_at`         DATETIME NULL,
    `appointment_id`      INT UNSIGNED NULL,
    `created_at`          DATETIME NOT NULL,
    `updated_at`          DATETIME NULL,
    PRIMARY KEY (`id`),
    KEY `waiting_list_status_index` (`status`, `preferred_date`),
    CONSTRAINT `waiting_list_visitor_fk`
        FOREIGN KEY (`visitor_id`) REFERENCES `visitors` (`id`) ON DELETE CASCADE,
    CONSTRAINT `waiting_list_category_fk`
        FOREIGN KEY (`category_id`) REFERENCES `appointment_categories` (`id`) ON DELETE SET NULL,
    CONSTRAINT `waiting_list_appointment_fk`
        FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
