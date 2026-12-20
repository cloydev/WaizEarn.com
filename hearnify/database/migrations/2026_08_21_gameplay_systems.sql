USE hearnify;

ALTER TABLE hf_users
  ADD COLUMN IF NOT EXISTS cash_balance DECIMAL(14,2) UNSIGNED NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS last_login_date DATE NULL,
  ADD COLUMN IF NOT EXISTS login_streak SMALLINT UNSIGNED NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS hf_activity_daily (
  user_id BIGINT UNSIGNED NOT NULL, activity_date DATE NOT NULL,
  listen_seconds INT UNSIGNED NOT NULL DEFAULT 0, ads_watched INT UNSIGNED NOT NULL DEFAULT 0,
  uploads INT UNSIGNED NOT NULL DEFAULT 0, invites INT UNSIGNED NOT NULL DEFAULT 0,
  logins INT UNSIGNED NOT NULL DEFAULT 0, daily_tasks_completed INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY(user_id,activity_date), CONSTRAINT fk_hfad_user FOREIGN KEY(user_id) REFERENCES hf_users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS hf_task_definitions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, scope ENUM('daily','season') NOT NULL,
  task_key VARCHAR(60) NOT NULL, title VARCHAR(100) NOT NULL, metric VARCHAR(40) NOT NULL,
  target_value INT UNSIGNED NOT NULL, reward_type ENUM('points','cash') NOT NULL DEFAULT 'points',
  reward_amount DECIMAL(14,2) UNSIGNED NOT NULL DEFAULT 0, icon_key VARCHAR(40) NOT NULL DEFAULT 'daily',
  sort_order SMALLINT NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_hftd_scope_key(scope,task_key)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS hf_seasons (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL,
  starts_at DATETIME NOT NULL, ends_at DATETIME NOT NULL, active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX idx_hfs_active(active,starts_at,ends_at)
) ENGINE=InnoDB;
INSERT INTO hf_seasons(name,starts_at,ends_at,active)
SELECT 'Mixtape Season 1',NOW(),DATE_ADD(NOW(),INTERVAL 30 DAY),1
WHERE NOT EXISTS(SELECT 1 FROM hf_seasons);

CREATE TABLE IF NOT EXISTS hf_task_claims (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL,
  task_id BIGINT UNSIGNED NOT NULL, period_key VARCHAR(40) NOT NULL,
  reward_type ENUM('points','cash') NOT NULL, reward_amount DECIMAL(14,2) UNSIGNED NOT NULL,
  claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_hftc_claim(user_id,task_id,period_key),
  CONSTRAINT fk_hftc_user FOREIGN KEY(user_id) REFERENCES hf_users(id) ON DELETE CASCADE,
  CONSTRAINT fk_hftc_task FOREIGN KEY(task_id) REFERENCES hf_task_definitions(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS hf_cash_ledger (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,
  direction ENUM('credit','debit') NOT NULL,amount DECIMAL(14,2) UNSIGNED NOT NULL,
  balance_after DECIMAL(14,2) UNSIGNED NOT NULL,event_type VARCHAR(50) NOT NULL,
  reference_id VARCHAR(100) NOT NULL UNIQUE,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_hfcl_user FOREIGN KEY(user_id) REFERENCES hf_users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS hf_user_boosts (
  user_id BIGINT UNSIGNED NOT NULL, boost_type ENUM('encore') NOT NULL DEFAULT 'encore',
  multiplier DECIMAL(5,2) UNSIGNED NOT NULL DEFAULT 2, remaining_uses SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  activated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, expires_at DATETIME NOT NULL,
  PRIMARY KEY(user_id,boost_type), CONSTRAINT fk_hfub_user FOREIGN KEY(user_id) REFERENCES hf_users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS hf_ranking_rewards (
  rank_position TINYINT UNSIGNED PRIMARY KEY, requirement_invites INT UNSIGNED NOT NULL DEFAULT 0,
  requirement_listen_minutes INT UNSIGNED NOT NULL DEFAULT 0,
  reward_type ENUM('points','cash') NOT NULL DEFAULT 'points', reward_amount DECIMAL(14,2) UNSIGNED NOT NULL DEFAULT 0,
  icon_key VARCHAR(40) NOT NULL DEFAULT 'points', active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS hf_user_uploads (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(140) NOT NULL, artist VARCHAR(140) NOT NULL, object_key VARCHAR(500) NOT NULL,
  public_url VARCHAR(1000) NOT NULL, mime_type VARCHAR(100) NOT NULL, size_bytes BIGINT UNSIGNED NOT NULL,
  duration_seconds INT UNSIGNED NULL, status ENUM('processing','ready','rejected','deleted') NOT NULL DEFAULT 'ready',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_hfuu_user FOREIGN KEY(user_id) REFERENCES hf_users(id) ON DELETE CASCADE,
  INDEX idx_hfuu_user_created(user_id,created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS hf_storage_settings (
  id TINYINT UNSIGNED PRIMARY KEY DEFAULT 1, driver ENUM('local','r2') NOT NULL DEFAULT 'local',
  account_id VARCHAR(120) NULL, bucket_name VARCHAR(120) NULL, endpoint_url VARCHAR(500) NULL,
  public_base_url VARCHAR(500) NULL, access_key_id VARCHAR(255) NULL, secret_access_key_encrypted TEXT NULL,
  max_upload_mb SMALLINT UNSIGNED NOT NULL DEFAULT 25, updated_at DATETIME NULL
) ENGINE=InnoDB;
INSERT IGNORE INTO hf_storage_settings(id,driver,max_upload_mb) VALUES(1,'local',25);

INSERT INTO hf_task_definitions(scope,task_key,title,metric,target_value,reward_type,reward_amount,icon_key,sort_order) VALUES
('daily','login','Daily login','logins',1,'points',25,'streak',10),
('daily','listen','Listen today','listen_minutes',30,'points',100,'record',20),
('daily','ads','Reward breaks','ads_watched',3,'points',50,'golden',30),
('season','get_codes_20','Collect 20 Get Codes','get_codes',20,'points',5000,'record',5),
('season','listen_300','Season listener','listen_minutes',300,'points',1000,'record',10),
('season','invite_5','Invite crew','invites',5,'cash',5,'invite',20),
('season','upload_20','Creator','uploads',20,'points',1500,'playlist',30),
('season','daily_5','Daily regular','daily_tasks_completed',5,'cash',10,'daily',40)
ON DUPLICATE KEY UPDATE task_key=VALUES(task_key);

INSERT IGNORE INTO hf_ranking_rewards(rank_position,requirement_invites,requirement_listen_minutes,reward_type,reward_amount,icon_key)
VALUES (1,10,300,'cash',100,'cash'),(2,8,240,'cash',60,'cash'),(3,5,180,'cash',30,'cash'),
(4,4,120,'points',2500,'points'),(5,4,100,'points',2000,'points'),(6,3,90,'points',1500,'points'),
(7,3,75,'points',1200,'points'),(8,2,60,'points',900,'points'),(9,2,45,'points',700,'points'),(10,1,30,'points',500,'points');

INSERT INTO hf_reward_settings(setting_key,setting_value,value_type) VALUES
('upload_cooldown_seconds','300','int'),('points_per_audio_upload','250','int'),('currency_display','PHP','string'),('daily_login_points','25','int'),
('cash_to_points_rate','10000','int'),('cash_conversion_fee_percent','10','float'),('cash_conversion_minimum','1','float'),('cash_conversion_daily_limit','100','float'),('encore_boost_cash_cost','5','float'),('encore_boost_multiplier','2','float')
ON DUPLICATE KEY UPDATE setting_key=setting_key;
