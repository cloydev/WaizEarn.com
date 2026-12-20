-- V3 rules (2026-10-19): daily invite-star ladder and 60-second chest unlock timers. Idempotent on MariaDB.
ALTER TABLE pe_daily_v2 ADD COLUMN IF NOT EXISTS invite_stars TINYINT NOT NULL DEFAULT 0;
ALTER TABLE pe_chests ADD COLUMN IF NOT EXISTS unlock_at DATETIME NULL;
CREATE TABLE IF NOT EXISTS pe_suggestions_v2 (id BIGINT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, title VARCHAR(80) NOT NULL, idea VARCHAR(1000) NOT NULL, status VARCHAR(16) NOT NULL DEFAULT 'new', created_at DATETIME NOT NULL, KEY(user_id,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
