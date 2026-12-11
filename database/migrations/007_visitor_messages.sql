-- ---------------------------------------------------------------------------
-- 007  Visitor messages
--
-- A conversation between a visitor and the office, kept against the
-- appointment. Visitors write from their tracking page (for example to accept
-- a time the office suggested) and the office answers from the appointment
-- record. It is the in-system alternative to replying by email, so nothing
-- depends on which mailbox a reply happened to land in.
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `visitor_messages` (
    `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `appointment_id` INT UNSIGNED NOT NULL,
    `sender`         ENUM('visitor','office') NOT NULL DEFAULT 'visitor',
    `user_id`        INT UNSIGNED NULL,
    `author_name`    VARCHAR(160) NOT NULL,
    `kind`           ENUM('message','accepted','declined') NOT NULL DEFAULT 'message',
    `body`           TEXT NOT NULL,
    `is_read`        TINYINT(1) NOT NULL DEFAULT 0,
    `read_by`        INT UNSIGNED NULL,
    `read_at`        DATETIME NULL,
    `ip_address`     VARCHAR(45) NULL,
    `created_at`     DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `visitor_messages_thread` (`appointment_id`, `created_at`),
    KEY `visitor_messages_inbox` (`sender`, `is_read`, `created_at`),
    CONSTRAINT `visitor_messages_appointment_fk`
        FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE CASCADE,
    CONSTRAINT `visitor_messages_user_fk`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `visitor_messages_reader_fk`
        FOREIGN KEY (`read_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
