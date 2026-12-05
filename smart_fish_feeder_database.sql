-- AquaFeed / smart fish feeder database
-- Import this file in phpMyAdmin before using the dashboard.
-- It creates aquafeed_db and the seven tables used by the application.
-- Importing is non-destructive: existing databases/tables are left untouched.

CREATE DATABASE IF NOT EXISTS `aquafeed_db`
  DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `aquafeed_db`;

-- Accounts (passwords are PHP password_hash() values)
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `email` VARCHAR(100) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Shared device registry (the original schema has no per-user device ownership)
CREATE TABLE IF NOT EXISTS `devices` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `device_name` VARCHAR(100) NOT NULL,
  `device_code` VARCHAR(50) NOT NULL,
  `status` VARCHAR(16) NOT NULL DEFAULT 'offline',
  `last_seen` DATETIME NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_devices_code` (`device_code`),
  CONSTRAINT `chk_devices_status` CHECK (`status` IN ('online', 'offline'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sensor readings posted by the ESP32
CREATE TABLE IF NOT EXISTS `sensor_readings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `device_id` INT UNSIGNED NOT NULL,
<<<<<<< HEAD
  `water_level` DECIMAL(5,2) NULL DEFAULT NULL,
=======
  `water_level` DECIMAL(5,2) NOT NULL,
>>>>>>> ac23a01fe795d67f3bd671e9e7d93db5066f1d06
  `temperature` DECIMAL(5,2) NOT NULL,
  `ph_level` DECIMAL(4,2) NULL DEFAULT NULL,
  `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sensor_readings_device_time` (`device_id`, `recorded_at`),
  CONSTRAINT `chk_sensor_water_level` CHECK (`water_level` >= 0 AND `water_level` <= 100),
  CONSTRAINT `chk_sensor_temperature` CHECK (`temperature` >= -55 AND `temperature` <= 125),
  CONSTRAINT `chk_sensor_ph` CHECK (`ph_level` IS NULL OR (`ph_level` >= 0 AND `ph_level` <= 14))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Daily feeding plans saved by each account
CREATE TABLE IF NOT EXISTS `feeding_schedules` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `device_id` INT UNSIGNED NOT NULL,
  `feeding_time` TIME NOT NULL,
  `food_amount` DECIMAL(6,2) NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_feeding_schedules_user` (`user_id`),
  KEY `idx_feeding_schedules_device` (`device_id`),
  CONSTRAINT `chk_schedule_amount` CHECK (`food_amount` > 0 AND `food_amount` <= 999.99)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Completed and failed feeding events
CREATE TABLE IF NOT EXISTS `feeding_history` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `device_id` INT UNSIGNED NOT NULL,
  `schedule_id` INT UNSIGNED NULL DEFAULT NULL,
  `feeding_type` VARCHAR(20) NOT NULL DEFAULT 'manual',
  `food_amount` DECIMAL(6,2) NOT NULL,
  `status` VARCHAR(16) NOT NULL DEFAULT 'success',
  `fed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_feeding_history_user_time` (`user_id`, `fed_at`),
  KEY `idx_feeding_history_device` (`device_id`),
  CONSTRAINT `chk_history_type` CHECK (`feeding_type` IN ('manual', 'scheduled')),
  CONSTRAINT `chk_history_status` CHECK (`status` IN ('success', 'failed'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Account notifications
CREATE TABLE IF NOT EXISTS `notifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `device_id` INT UNSIGNED NOT NULL,
  `type` VARCHAR(50) NOT NULL DEFAULT 'info',
  `title` VARCHAR(150) NOT NULL,
  `message` TEXT NOT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notifications_user_time` (`user_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Feed command queue. Created here and by the app on first use (CREATE TABLE IF NOT EXISTS).
CREATE TABLE IF NOT EXISTS `device_commands` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `device_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `command` VARCHAR(32) NOT NULL DEFAULT 'feed',
  `food_amount` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  `status` VARCHAR(16) NOT NULL DEFAULT 'pending',
  `created_at` DATETIME NOT NULL,
  `sent_at` DATETIME NULL DEFAULT NULL,
  `completed_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_device_commands_device_status` (`device_id`, `status`, `id`),
  CONSTRAINT `chk_command_status` CHECK (`status` IN ('pending', 'sent', 'done', 'failed'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
