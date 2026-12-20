-- Spin Wheel (2026-10-29): tickets earned with paired rewarded videos (Monetag + AdsGram) or goals,
-- one spin per ticket, a 10-spin big-reward guarantee, a jackpot funded by wheel-page ads in rounds of
-- confirmed videos, and a 3-day draw of any unclaimed jackpot among that window's spinners.
CREATE TABLE IF NOT EXISTS pe_wheel_users (
 user_id INT NOT NULL PRIMARY KEY,
 tickets INT NOT NULL DEFAULT 0,
 spins INT NOT NULL DEFAULT 0,
 pity INT NOT NULL DEFAULT 0,
 cycle_no INT NOT NULL DEFAULT 0,
 cycle_pos TINYINT NOT NULL DEFAULT 0,
 ad_progress SMALLINT NOT NULL DEFAULT 0,
 ads_day DATE NULL,
 ad_tickets_today SMALLINT NOT NULL DEFAULT 0,
 updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS pe_wheel_tickets (
 id BIGINT AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 business_key VARCHAR(120) NOT NULL,
 source VARCHAR(16) NOT NULL,
 delta INT NOT NULL,
 backing_nano BIGINT NOT NULL DEFAULT 0,
 created_at DATETIME NOT NULL,
 UNIQUE KEY uq_wheel_ticket_key (business_key),
 KEY idx_wheel_ticket_user (user_id,id),
 KEY idx_wheel_ticket_day (created_at,source)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS pe_wheel_ads (
 attempt_id CHAR(32) NOT NULL PRIMARY KEY,
 user_id INT NOT NULL,
 round_id INT NULL,
 provider VARCHAR(12) NULL,
 created_at DATETIME NOT NULL,
 credited_at DATETIME NULL,
 KEY idx_wheel_ads_user (user_id,created_at),
 KEY idx_wheel_ads_credited (credited_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS pe_wheel_spins (
 id BIGINT AUTO_INCREMENT PRIMARY KEY,
 public_id CHAR(32) NOT NULL,
 user_id INT NOT NULL,
 slot TINYINT NOT NULL,
 slice_key VARCHAR(24) NOT NULL,
 prize_kind VARCHAR(12) NOT NULL,
 asset VARCHAR(8) NULL,
 amount BIGINT NOT NULL DEFAULT 0,
 value_nano BIGINT NOT NULL DEFAULT 0,
 outcome VARCHAR(12) NOT NULL DEFAULT 'drawn',
 big TINYINT NOT NULL DEFAULT 0,
 window_id INT NOT NULL,
 seed CHAR(64) NOT NULL,
 created_at DATETIME NOT NULL,
 UNIQUE KEY uq_wheel_spin_public (public_id),
 KEY idx_wheel_spin_window (window_id,user_id),
 KEY idx_wheel_spin_user (user_id,id),
 KEY idx_wheel_spin_big (big,id),
 KEY idx_wheel_spin_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS pe_wheel_rounds (
 id INT AUTO_INCREMENT PRIMARY KEY,
 target INT NOT NULL,
 ads INT NOT NULL DEFAULT 0,
 jackpot_nano BIGINT NOT NULL DEFAULT 0,
 opened_at DATETIME NOT NULL,
 filled_at DATETIME NULL,
 KEY idx_wheel_round_open (filled_at,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS pe_wheel_draws (
 window_id INT NOT NULL PRIMARY KEY,
 starts_at DATETIME NOT NULL,
 ends_at DATETIME NOT NULL,
 pool_blue_micro BIGINT NOT NULL DEFAULT 0,
 winner_id INT NULL,
 winner_spins INT NOT NULL DEFAULT 0,
 spins_total INT NOT NULL DEFAULT 0,
 entrants INT NOT NULL DEFAULT 0,
 seed CHAR(64) NULL,
 status VARCHAR(12) NOT NULL DEFAULT 'settled',
 settled_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Redeem with Blue (2026-10-29): cash keeps the native payout flow, game items (MLBB, CODM, Roblox) use the
-- same Blue hold, approval, refund and receipts, with the chosen item recorded on both payout rows.
ALTER TABLE pe_withdrawals_v2
 ADD COLUMN IF NOT EXISTS kind VARCHAR(12) NOT NULL DEFAULT 'cash',
 ADD COLUMN IF NOT EXISTS item_json TEXT NULL;
ALTER TABLE pe_redeem ADD COLUMN IF NOT EXISTS item_label VARCHAR(160) NULL;
-- Partner tasks (2026-10-29): AdsGram Task block. A player's open task is armed before it is shown and the
-- signed Reward URL callback pays the configured Points once per armed task, within a daily limit.
CREATE TABLE IF NOT EXISTS pe_partner_tasks (
 id BIGINT AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 block_id VARCHAR(32) NOT NULL,
 day DATE NOT NULL,
 armed_at DATETIME NOT NULL,
 credited_at DATETIME NULL,
 points INT NOT NULL DEFAULT 0,
 KEY idx_partner_task_open (user_id,block_id,credited_at,armed_at),
 KEY idx_partner_task_day (day,credited_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
