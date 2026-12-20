USE hearnify;

-- Admin-managed invite-league auto bots (hourly growth applied lazily on read).
CREATE TABLE IF NOT EXISTS hf_ranking_bots (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  username VARCHAR(60) NOT NULL DEFAULT '',
  photo_file VARCHAR(160) NOT NULL DEFAULT '',
  invites DECIMAL(12,3) UNSIGNED NOT NULL DEFAULT 0,
  listen_minutes DECIMAL(12,3) UNSIGNED NOT NULL DEFAULT 0,
  invites_per_hour DECIMAL(8,3) UNSIGNED NOT NULL DEFAULT 0,
  minutes_per_hour DECIMAL(8,3) UNSIGNED NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  last_tick_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO hf_reward_settings(setting_key,setting_value,value_type) VALUES ('ranking_bots_enabled','0','int')
ON DUPLICATE KEY UPDATE setting_key=setting_key;
