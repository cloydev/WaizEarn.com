USE hearnify;

-- Daily-task progress rewards (25/50/75/100%), admin editable.
CREATE TABLE IF NOT EXISTS hf_daily_progress_rewards (
  percent TINYINT UNSIGNED PRIMARY KEY,
  reward_type ENUM('points','cash','tickets') NOT NULL DEFAULT 'points',
  reward_amount DECIMAL(14,2) UNSIGNED NOT NULL DEFAULT 0,
  label VARCHAR(60) NOT NULL DEFAULT '',
  active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;
INSERT IGNORE INTO hf_daily_progress_rewards(percent,reward_type,reward_amount,label) VALUES
 (25,'points',500,'Warm up'),(50,'points',1500,'Halfway'),
 (75,'tickets',1,'Almost there'),(100,'points',5000,'Daily complete');

-- Streak badges/ranks with their own rewards (replaces the ranking prize ladder).
CREATE TABLE IF NOT EXISTS hf_streak_badges (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  days SMALLINT UNSIGNED NOT NULL,
  name VARCHAR(60) NOT NULL,
  icon_key VARCHAR(40) NOT NULL DEFAULT 'streak',
  reward_type ENUM('points','cash','tickets') NOT NULL DEFAULT 'points',
  reward_amount DECIMAL(14,2) UNSIGNED NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_hfsb_days (days)
) ENGINE=InnoDB;
INSERT IGNORE INTO hf_streak_badges(days,name,icon_key,reward_type,reward_amount) VALUES
 (3,'Tuned In','streak','points',750),
 (7,'Frequent Listener','record','points',2500),
 (14,'Sound Keeper','golden','tickets',2),
 (30,'Echo Master','rank','points',15000),
 (60,'Resonance Legend','golden','cash',25);

-- Ranking rewards gain ticket/streak payout types.
ALTER TABLE hf_ranking_rewards
  MODIFY COLUMN reward_type ENUM('points','cash','tickets','streak') NOT NULL DEFAULT 'points';

-- Admin-editable upload reward type (amount stays points_per_audio_upload).
INSERT INTO hf_reward_settings(setting_key,setting_value,value_type) VALUES
 ('upload_reward_type','points','string'),
 ('withdraw_feed_enabled','1','int'),
 ('withdraw_feed_interval','30','int')
ON DUPLICATE KEY UPDATE setting_key=setting_key;
