-- Daily beat missions.
-- Every mission pays "beats"; 200 beats fills the daily ring and the 25/50/75/100
-- milestones on hf_daily_progress_rewards become claimable as they are passed.
-- Base missions total exactly 200; the invite mission is a bonus on top.
--   listen 30 min .... 75   (on complete)
--   15 songs ......... 75   (on complete)
--   3 reward breaks .. 30   (10 per break)
--   boost x3 ......... 20   (on complete)
--   ----------------------
--   base ............ 200
--   invite 3 friends . 75   (bonus, excluded from the 200)
--
-- Everything is measured against CURDATE(), so the whole board — boosts and
-- invites included — resets at midnight with no cleanup job.
USE hearnify;

CREATE TABLE IF NOT EXISTS hf_beat_missions (
  mission_key VARCHAR(40) PRIMARY KEY,
  title VARCHAR(80) NOT NULL,
  subtitle VARCHAR(120) NOT NULL DEFAULT '',
  metric VARCHAR(40) NOT NULL,
  target INT UNSIGNED NOT NULL DEFAULT 1,
  beats INT UNSIGNED NOT NULL DEFAULT 0,
  award_mode ENUM('on_complete','per_unit') NOT NULL DEFAULT 'on_complete',
  is_bonus TINYINT(1) NOT NULL DEFAULT 0,
  icon_key VARCHAR(40) NOT NULL DEFAULT 'beat',
  goto_key VARCHAR(24) NOT NULL DEFAULT 'home',
  sort_order TINYINT UNSIGNED NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

INSERT IGNORE INTO hf_beat_missions
  (mission_key,title,subtitle,metric,target,beats,award_mode,is_bonus,icon_key,goto_key,sort_order) VALUES
  ('invite_streak','Invite friends for streak','Each rung pays streak you can spend','invites_total',5,30,'on_complete',0,'streak','invite',0),
  ('listen_30','Listen for 30 minutes','Any track counts while it plays','listen_minutes',30,75,'on_complete',0,'daily','home',1),
  ('songs_15','Play 15 different songs','Each song needs a real listen','songs',15,75,'on_complete',0,'record','home',2),
  ('ads_3','Watch 3 reward breaks','10 beats for every break you finish','ads',3,30,'per_unit',0,'golden','bonus',3),
  ('boost_3','Use Boost 3 times','Each completed ad activates 2× listening progress','boosts',3,20,'on_complete',0,'boost','home',4);

-- Tunables. beat_song_seconds is the minimum listen before a track counts as a
-- song, which is what stops one track on loop from farming the mission.
INSERT INTO hf_reward_settings(setting_key,setting_value,value_type) VALUES
  ('daily_beats_target','200','int'),
  ('beat_song_seconds','30','int')
ON DUPLICATE KEY UPDATE setting_key=VALUES(setting_key);

-- The four claim milestones already exist for older installs; make sure they do.
INSERT IGNORE INTO hf_daily_progress_rewards(percent,reward_type,reward_amount,label) VALUES
  (25,'points',500,'Warm up'),
  (50,'points',1500,'Halfway'),
  (75,'tickets',1,'Almost there'),
  (100,'points',5000,'Daily complete');
