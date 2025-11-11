-- Основные таблицы для работы портала обращений граждан.
CREATE TABLE IF NOT EXISTS `applications` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `tracking_code` VARCHAR(32) NOT NULL UNIQUE,
  `access_token` CHAR(64) DEFAULT NULL,
  `applicant_name` VARCHAR(255) NOT NULL,
  `applicant_phone` VARCHAR(32) DEFAULT NULL,
  `applicant_email` VARCHAR(255) DEFAULT NULL,
  `service_category` VARCHAR(120) NOT NULL,
  `description` TEXT,
  `status` VARCHAR(60) NOT NULL DEFAULT 'Получено',
  `submitted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `idx_app_access_token` (`access_token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `application_updates` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `application_id` INT NOT NULL,
  `status` VARCHAR(60) NOT NULL,
  `comment` TEXT,
  `updated_by` INT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_application_created_at` (`application_id`, `created_at`),
  CONSTRAINT `fk_updates_application`
    FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `application_assignments` (
  `application_id` INT NOT NULL PRIMARY KEY,
  `assigned_to` INT NULL,
  `assigned_role` VARCHAR(60) NOT NULL,
  `priority` ENUM('Низкий','Средний','Высокий','Критический') NOT NULL DEFAULT 'Средний',
  `due_date` DATE NULL,
  `assigned_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_application` (`application_id`),
  INDEX `idx_assigned_to` (`assigned_to`),
  INDEX `idx_priority_due` (`priority`, `due_date`),
  CONSTRAINT `fk_assignment_application`
    FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `application_notes` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `application_id` INT NOT NULL,
  `author_id` INT NULL,
  `note` TEXT NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_application_created` (`application_id`, `created_at`),
  INDEX `idx_author` (`author_id`),
  CONSTRAINT `fk_notes_application`
    FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `application_messages` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `application_id` INT NOT NULL,
  `direction` ENUM('citizen','staff') NOT NULL DEFAULT 'citizen',
  `author_id` INT NULL,
  `author_name` VARCHAR(255) DEFAULT NULL,
  `author_email` VARCHAR(255) DEFAULT NULL,
  `message` TEXT,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_message_created` (`application_id`, `created_at`),
  INDEX `idx_message_direction` (`application_id`, `direction`),
  INDEX `idx_message_author` (`author_id`),
  CONSTRAINT `fk_messages_application`
    FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `application_files` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `message_id` INT NOT NULL,
  `original_name` VARCHAR(255) NOT NULL,
  `stored_name` VARCHAR(255) NOT NULL,
  `mime_type` VARCHAR(120) DEFAULT NULL,
  `size` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_file_message` (`message_id`),
  CONSTRAINT `fk_files_message`
    FOREIGN KEY (`message_id`) REFERENCES `application_messages` (`id`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- После создания таблицы users можно добавить внешние ключи на сотрудников:
-- ALTER TABLE `application_assignments`
--   ADD CONSTRAINT `fk_assignment_user` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE SET NULL;
-- ALTER TABLE `application_notes`
--   ADD CONSTRAINT `fk_notes_author` FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;
-- ALTER TABLE `application_messages`
--   ADD CONSTRAINT `fk_messages_author` FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;
