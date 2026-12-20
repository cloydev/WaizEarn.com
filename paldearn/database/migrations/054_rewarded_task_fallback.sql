-- A completed rewarded video can fill the exact AdsGram task slot it replaced.
-- Keep task attribution separate from ordinary ad progress and preserve the existing requirement purpose.
ALTER TABLE pe_obs_ads
  ADD COLUMN IF NOT EXISTS requirement_kind VARCHAR(8) NOT NULL DEFAULT 'ad' AFTER pair_id,
  ADD COLUMN IF NOT EXISTS fallback_task_id BIGINT UNSIGNED NULL AFTER requirement_kind;

-- Partner task slots pay the same Points and goal progress when completed by a verified rewarded video.
CREATE TABLE IF NOT EXISTS pe_partner_task_ads (
  attempt_id CHAR(32) NOT NULL PRIMARY KEY,
  user_id INT NOT NULL,
  task_id BIGINT UNSIGNED NOT NULL,
  pair_id CHAR(32) NULL,
  credited_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  KEY idx_partner_task_ads_task (task_id,credited_at),
  KEY idx_partner_task_ads_user (user_id,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Room key tasks use the same video providers but credit a room key instead of Points.
CREATE TABLE IF NOT EXISTS pe_room_task_ads (
  attempt_id CHAR(32) NOT NULL PRIMARY KEY,
  user_id INT NOT NULL,
  room_id INT NOT NULL,
  key_no INT NOT NULL,
  pair_id CHAR(32) NULL,
  credited_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  KEY idx_room_task_ads_task (room_id,user_id,key_no,credited_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
