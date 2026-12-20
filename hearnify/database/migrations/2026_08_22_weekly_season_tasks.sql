USE hearnify;

ALTER TABLE hf_task_definitions
  ADD COLUMN IF NOT EXISTS secondary_metric VARCHAR(40) NULL AFTER target_value,
  ADD COLUMN IF NOT EXISTS secondary_target INT UNSIGNED NOT NULL DEFAULT 0 AFTER secondary_metric;

CREATE TABLE IF NOT EXISTS hf_weekly_progress_rewards (
  percent TINYINT UNSIGNED PRIMARY KEY,
  reward_type ENUM('points','cash','tickets') NOT NULL DEFAULT 'points',
  reward_amount DECIMAL(14,2) UNSIGNED NOT NULL DEFAULT 0,
  label VARCHAR(60) NOT NULL DEFAULT '', active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;
INSERT IGNORE INTO hf_weekly_progress_rewards(percent,reward_type,reward_amount,label) VALUES
 (25,'points',500,'First track'),(50,'points',1500,'Half set'),
 (75,'tickets',1,'Nearly there'),(100,'cash',5,'Weekly complete');

CREATE TABLE IF NOT EXISTS hf_weekly_progress_claims (
  user_id BIGINT UNSIGNED NOT NULL, week_key VARCHAR(20) NOT NULL, percent TINYINT UNSIGNED NOT NULL,
  claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(user_id,week_key,percent), CONSTRAINT fk_hfwpc_user FOREIGN KEY(user_id) REFERENCES hf_users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

UPDATE hf_task_definitions SET target_value=50,secondary_metric='friends_listen_minutes',secondary_target=300,title='Invite 50 friends · crew listens 300 min'
WHERE scope='season' AND task_key='invite_5';
