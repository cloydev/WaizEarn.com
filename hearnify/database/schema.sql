CREATE DATABASE IF NOT EXISTS hearnify CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE hearnify;

CREATE TABLE hf_users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  telegram_id BIGINT NOT NULL UNIQUE,
  username VARCHAR(64) NULL, first_name VARCHAR(128) NOT NULL, last_name VARCHAR(128) NULL,
  photo_url VARCHAR(500) NULL, language_code VARCHAR(12) NULL, country_code CHAR(2) NULL, currency_code CHAR(3) NULL,
  points_balance BIGINT UNSIGNED NOT NULL DEFAULT 0, tickets_balance INT UNSIGNED NOT NULL DEFAULT 0, cash_balance DECIMAL(14,2) UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('active','restricted','suspended') NOT NULL DEFAULT 'active', is_dummy TINYINT(1) NOT NULL DEFAULT 0, risk_score SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, last_seen_at DATETIME NULL,
  INDEX idx_hf_users_seen (last_seen_at), INDEX idx_hf_users_status (status)
) ENGINE=InnoDB;

CREATE TABLE hf_listen_sessions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, session_uuid CHAR(32) NOT NULL UNIQUE, user_id BIGINT UNSIGNED NOT NULL,
  provider VARCHAR(30) NOT NULL, track_id VARCHAR(191) NOT NULL, last_audio_position DECIMAL(10,3) NOT NULL DEFAULT 0,
  valid_seconds DECIMAL(10,3) NOT NULL DEFAULT 0, status ENUM('active','ready','closed','expired','rejected') NOT NULL DEFAULT 'active',
  heartbeat_hash CHAR(64) NOT NULL, started_at DATETIME(3) NOT NULL, last_heartbeat_at DATETIME(3) NULL, closed_at DATETIME(3) NULL,
  CONSTRAINT fk_hfls_user FOREIGN KEY(user_id) REFERENCES hf_users(id), INDEX idx_hfls_active(user_id,status)
) ENGINE=InnoDB;

CREATE TABLE hf_listen_cycles (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, cycle_uuid CHAR(32) NOT NULL UNIQUE, user_id BIGINT UNSIGNED NOT NULL,
  session_id BIGINT UNSIGNED NOT NULL, cycle_seconds SMALLINT UNSIGNED NOT NULL, reward_points INT UNSIGNED NOT NULL,
  reward_eligible TINYINT(1) NOT NULL DEFAULT 0, golden TINYINT(1) NOT NULL DEFAULT 0,
  status ENUM('listening','ready','claimed','rejected') NOT NULL DEFAULT 'listening', ready_at DATETIME(3) NULL, claimed_at DATETIME(3) NULL,
  CONSTRAINT fk_hflc_user FOREIGN KEY(user_id) REFERENCES hf_users(id), CONSTRAINT fk_hflc_session FOREIGN KEY(session_id) REFERENCES hf_listen_sessions(id), INDEX idx_hflc_user_date(user_id,claimed_at)
) ENGINE=InnoDB;

CREATE TABLE hf_point_ledger (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, direction ENUM('credit','debit') NOT NULL,
  points BIGINT UNSIGNED NOT NULL, balance_after BIGINT UNSIGNED NOT NULL, event_type VARCHAR(50) NOT NULL,
  reference_id VARCHAR(80) NOT NULL UNIQUE, metadata_json JSON NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_hfpl_user FOREIGN KEY(user_id) REFERENCES hf_users(id), INDEX idx_hfpl_user_created(user_id,created_at)
) ENGINE=InnoDB;

CREATE TABLE hf_ticket_ledger (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, direction ENUM('credit','debit') NOT NULL,
  tickets INT UNSIGNED NOT NULL, balance_after INT UNSIGNED NOT NULL, event_type VARCHAR(50) NOT NULL, reference_id VARCHAR(80) NOT NULL UNIQUE,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, CONSTRAINT fk_hftl_user FOREIGN KEY(user_id) REFERENCES hf_users(id)
) ENGINE=InnoDB;

CREATE TABLE hf_cash_ledger (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,
  direction ENUM('credit','debit') NOT NULL,amount DECIMAL(14,2) UNSIGNED NOT NULL,balance_after DECIMAL(14,2) UNSIGNED NOT NULL,
  event_type VARCHAR(50) NOT NULL,reference_id VARCHAR(100) NOT NULL UNIQUE,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_hfcl_user FOREIGN KEY(user_id) REFERENCES hf_users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE hf_user_boosts (
  user_id BIGINT UNSIGNED NOT NULL,boost_type ENUM('encore','shield','rush') NOT NULL DEFAULT 'encore',multiplier DECIMAL(5,2) UNSIGNED NOT NULL DEFAULT 2,
  remaining_uses SMALLINT UNSIGNED NOT NULL DEFAULT 0,activated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,expires_at DATETIME NOT NULL,
  PRIMARY KEY(user_id,boost_type),CONSTRAINT fk_hfub_user FOREIGN KEY(user_id) REFERENCES hf_users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE hf_daily_progress (
  user_id BIGINT UNSIGNED NOT NULL, progress_date DATE NOT NULL, valid_cycles SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  completed_at DATETIME NULL, reward_claimed_at DATETIME NULL, PRIMARY KEY(user_id,progress_date), CONSTRAINT fk_hfdp_user FOREIGN KEY(user_id) REFERENCES hf_users(id)
) ENGINE=InnoDB;

CREATE TABLE hf_streaks (
  user_id BIGINT UNSIGNED PRIMARY KEY, current_days SMALLINT UNSIGNED NOT NULL DEFAULT 0, best_days SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  last_stamp_date DATE NULL, shield_count SMALLINT UNSIGNED NOT NULL DEFAULT 0, CONSTRAINT fk_hfst_user FOREIGN KEY(user_id) REFERENCES hf_users(id)
) ENGINE=InnoDB;

CREATE TABLE hf_record_fragments (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, fragment_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
  mystery_records_unlocked INT UNSIGNED NOT NULL DEFAULT 0, updated_at DATETIME NOT NULL, UNIQUE KEY uq_hfrf_user(user_id), CONSTRAINT fk_hfrf_user FOREIGN KEY(user_id) REFERENCES hf_users(id)
) ENGINE=InnoDB;

CREATE TABLE hf_spin_history (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, spin_uuid CHAR(32) NOT NULL UNIQUE, user_id BIGINT UNSIGNED NOT NULL,
  reward_type VARCHAR(40) NOT NULL, reward_value VARCHAR(80) NOT NULL, probability_snapshot DECIMAL(8,6) NULL, created_at DATETIME NOT NULL,
  CONSTRAINT fk_hfsh_user FOREIGN KEY(user_id) REFERENCES hf_users(id)
) ENGINE=InnoDB;

CREATE TABLE hf_referrals (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, inviter_user_id BIGINT UNSIGNED NOT NULL, invited_user_id BIGINT UNSIGNED NOT NULL UNIQUE,
  qualified_cycles SMALLINT UNSIGNED NOT NULL DEFAULT 0, qualified_at DATETIME NULL, rewarded_at DATETIME NULL, created_at DATETIME NOT NULL,
  CONSTRAINT fk_hfr_inviter FOREIGN KEY(inviter_user_id) REFERENCES hf_users(id), CONSTRAINT fk_hfr_invited FOREIGN KEY(invited_user_id) REFERENCES hf_users(id)
) ENGINE=InnoDB;

CREATE TABLE hf_redemptions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, request_uuid VARCHAR(40) NOT NULL UNIQUE, app_key VARCHAR(24) NOT NULL DEFAULT 'hearnify',
  user_id BIGINT UNSIGNED NOT NULL, points BIGINT UNSIGNED NOT NULL, currency_code CHAR(3) NULL, cash_amount DECIMAL(12,2) NULL,
  method VARCHAR(40) NOT NULL, payout_encrypted TEXT NOT NULL, payout_masked VARCHAR(150) NULL,
  status ENUM('pending','reviewing','approved','paid','rejected','cancelled') NOT NULL DEFAULT 'pending', refund_reference VARCHAR(80) NULL UNIQUE,
  admin_note TEXT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NULL, paid_at DATETIME NULL,
  payment_reference VARCHAR(191) NULL,
  CONSTRAINT fk_hfred_user FOREIGN KEY(user_id) REFERENCES hf_users(id), INDEX idx_hfred_status(status,created_at)
) ENGINE=InnoDB;

CREATE TABLE hf_reward_settings (
  setting_key VARCHAR(80) PRIMARY KEY, setting_value VARCHAR(255) NOT NULL, value_type ENUM('int','float','bool','string','json') NOT NULL DEFAULT 'string',
  updated_by BIGINT UNSIGNED NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO hf_reward_settings(setting_key,setting_value,value_type) VALUES
('listen_cycle_seconds','60','int'),('points_per_listen_cycle','25','int'),('daily_target_cycles','5','int'),
('daily_max_reward_cycles','100','int'),('ph_points_per_php','1666.6667','float'),('intl_points_per_usd','100000','int'),
('minimum_redeem_points','1000000','int'),('golden_minute_rate','0.01','float'),('points_per_audio_upload','250','int'),
('cash_to_points_rate','10000','int'),('cash_conversion_fee_percent','10','float'),('cash_conversion_minimum','1','float'),('cash_conversion_daily_limit','100','float'),('encore_boost_cash_cost','5','float'),('encore_boost_multiplier','2','float')
ON DUPLICATE KEY UPDATE setting_key=VALUES(setting_key);

CREATE TABLE hf_music_cache (
  cache_key CHAR(64) PRIMARY KEY, provider VARCHAR(30) NOT NULL, payload_json JSON NOT NULL, expires_at DATETIME NOT NULL, created_at DATETIME NOT NULL,
  INDEX idx_hfmc_expiry(expires_at)
) ENGINE=InnoDB;

CREATE TABLE hf_favorites (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL,
  provider VARCHAR(30) NOT NULL, track_id VARCHAR(191) NOT NULL, track_json JSON NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_hff_user FOREIGN KEY(user_id) REFERENCES hf_users(id) ON DELETE CASCADE,
  UNIQUE KEY uq_hff_track(user_id,provider,track_id), INDEX idx_hff_user_created(user_id,created_at)
) ENGINE=InnoDB;

CREATE TABLE hf_saved_albums (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL,
  provider VARCHAR(30) NOT NULL, album_id VARCHAR(191) NOT NULL, album_json JSON NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_hfsa_user FOREIGN KEY(user_id) REFERENCES hf_users(id) ON DELETE CASCADE,
  UNIQUE KEY uq_hfsa_album(user_id,provider,album_id), INDEX idx_hfsa_user_created(user_id,created_at)
) ENGINE=InnoDB;

CREATE TABLE hf_playlists (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, name VARCHAR(80) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_hfp_user FOREIGN KEY(user_id) REFERENCES hf_users(id) ON DELETE CASCADE,
  INDEX idx_hfp_user_updated(user_id,updated_at)
) ENGINE=InnoDB;

CREATE TABLE hf_playlist_tracks (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, playlist_id BIGINT UNSIGNED NOT NULL,
  provider VARCHAR(30) NOT NULL, track_id VARCHAR(191) NOT NULL, track_json JSON NOT NULL,
  position INT UNSIGNED NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_hfpt_playlist FOREIGN KEY(playlist_id) REFERENCES hf_playlists(id) ON DELETE CASCADE,
  UNIQUE KEY uq_hfpt_track(playlist_id,provider,track_id), INDEX idx_hfpt_position(playlist_id,position)
) ENGINE=InnoDB;

CREATE TABLE hf_ad_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NULL, provider VARCHAR(30) NOT NULL, placement VARCHAR(60) NOT NULL,
  event_type VARCHAR(40) NOT NULL, provider_event_id VARCHAR(191) NULL, revenue_usd DECIMAL(14,8) NULL, verified TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL, UNIQUE KEY uq_hfae_provider_event(provider,provider_event_id)
) ENGINE=InnoDB;

CREATE TABLE hf_security_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NULL, event_type VARCHAR(60) NOT NULL, severity ENUM('info','watch','high') NOT NULL,
  ip_hash CHAR(64) NULL, details_json JSON NULL, created_at DATETIME NOT NULL, INDEX idx_hfse_review(severity,created_at)
) ENGINE=InnoDB;

CREATE TABLE hf_announcements (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, title VARCHAR(160) NOT NULL, body TEXT NOT NULL, enabled TINYINT(1) NOT NULL DEFAULT 0,
  starts_at DATETIME NULL, ends_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
