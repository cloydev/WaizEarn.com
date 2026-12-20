-- ============================================================================
--  Hearnify — song energy, the Get Songs funnel, and the Bonus card board.
--  2026-09-06
--
--  Safe to run more than once: every statement is IF NOT EXISTS / INSERT IGNORE
--  or an idempotent UPDATE.
-- ============================================================================

-- ---------------------------------------------------------------------------
--  1. Extra song energy earned back through the Get Songs funnel.
--
--  The daily cap is `daily_max_reward_cycles`. Energy bought back with ads is
--  counted SEPARATELY rather than by lowering the used count, so the two
--  numbers stay auditable: valid_cycles is always "songs actually claimed
--  today" and bonus_cycles is always "extra slots the listener earned".
-- ---------------------------------------------------------------------------
ALTER TABLE hf_daily_progress
  ADD COLUMN IF NOT EXISTS bonus_cycles SMALLINT UNSIGNED NOT NULL DEFAULT 0
  AFTER valid_cycles;

-- ---------------------------------------------------------------------------
--  2. The Get Songs funnel — one row per run, so a run cannot be replayed and
--     the daily grant cap is enforced on data rather than on a session.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS hf_energy_runs (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id       BIGINT UNSIGNED NOT NULL,
  run_uuid      CHAR(32)        NOT NULL,
  step          TINYINT UNSIGNED NOT NULL DEFAULT 1,
  steps_total   TINYINT UNSIGNED NOT NULL DEFAULT 4,
  ads_watched   TINYINT UNSIGNED NOT NULL DEFAULT 0,
  status        ENUM('open','granted','abandoned') NOT NULL DEFAULT 'open',
  granted_date  DATE            NULL,
  created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_run (run_uuid),
  KEY idx_user_status (user_id, status),
  KEY idx_user_granted (user_id, granted_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
--  3. Bonus cards — the Drop board that replaced the spin wheel.
--
--  A card states a real objective and pays a real reward. `metric` names the
--  counter it watches; `threshold` is where it pays. Progress is never stored
--  per card: it is measured from the ledgers the app already writes, so a card
--  can be added or retired without migrating anybody's progress.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS hf_bonus_cards (
  id            INT UNSIGNED    NOT NULL AUTO_INCREMENT,
  card_key      VARCHAR(48)     NOT NULL,
  title         VARCHAR(120)    NOT NULL,
  subtitle      VARCHAR(190)    NOT NULL DEFAULT '',
  app           VARCHAR(24)     NOT NULL DEFAULT 'hearnify',
  metric        VARCHAR(40)     NOT NULL,
  threshold     INT UNSIGNED    NOT NULL DEFAULT 1,
  reward_type   ENUM('points','tickets','cash') NOT NULL DEFAULT 'points',
  reward_amount INT UNSIGNED    NOT NULL DEFAULT 0,
  accent        VARCHAR(16)     NOT NULL DEFAULT 'violet',
  icon          VARCHAR(24)     NOT NULL DEFAULT 'gift',
  repeatable    TINYINT(1)      NOT NULL DEFAULT 0,
  sort_order    SMALLINT        NOT NULL DEFAULT 0,
  is_active     TINYINT(1)      NOT NULL DEFAULT 1,
  created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_card (card_key),
  KEY idx_active (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One claim per card per listener (per cycle, for repeatable cards).
CREATE TABLE IF NOT EXISTS hf_bonus_claims (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     BIGINT UNSIGNED NOT NULL,
  card_key    VARCHAR(48)     NOT NULL,
  cycle       VARCHAR(16)     NOT NULL DEFAULT 'once',
  reward_type VARCHAR(12)     NOT NULL,
  amount      INT UNSIGNED    NOT NULL DEFAULT 0,
  claimed_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_claim (user_id, card_key, cycle),
  KEY idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
--  4. Settings.
--
--  daily_max_reward_cycles drops from 100 to 15: fifteen rewarded songs a day.
--  This one is an UPDATE, not an INSERT IGNORE, because the row already exists
--  and the old value is the thing being corrected.
-- ---------------------------------------------------------------------------
UPDATE hf_reward_settings SET setting_value = '15'
 WHERE setting_key = 'daily_max_reward_cycles';

INSERT IGNORE INTO hf_reward_settings (setting_key, setting_value, value_type) VALUES
  ('daily_max_reward_cycles', '15',  'int'),
  -- Seven minutes. Measured from the file's own headers by AudioProbe.
  ('max_upload_seconds',      '420', 'int'),
  -- The Get Songs funnel: ads per run, and how many songs a run gives back.
  ('energy_run_steps',        '4',   'int'),
  ('energy_run_grant',        '1',   'int'),
  -- How many extra songs a listener can earn back in one day. Keeps the
  -- fifteen meaningful: the ceiling is 15 + this.
  ('energy_daily_max',        '5',   'int'),
  -- Boost: what one ad-funded boost now does.
  ('boost_daily_limit',       '3',   'int');

-- ---------------------------------------------------------------------------
--  5. The starting Bonus board.
--
--  Every reward here is funded by rewarded ads the listener has already
--  watched to reach the objective, so none of these can outrun ad revenue.
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO hf_bonus_cards
  (card_key, title, subtitle, app, metric, threshold, reward_type, reward_amount, accent, icon, repeatable, sort_order) VALUES
  ('learnify_300', 'Learnify Bonus', 'Answer 300 questions correctly in Learnify.',
   'learnify', 'learnify_correct', 300, 'points', 5000, 'cyan',   'gift',   0, 10),
  ('listen_150',   'Century Listener', 'Claim 150 listening rewards in Hearnify.',
   'hearnify', 'listen_cycles',   150, 'points', 3000, 'violet', 'beat',   0, 20),
  ('invite_5',     'Bring the Crowd',  'Bring 5 friends who each listen for real.',
   'hearnify', 'qualified_invites',  5, 'points', 6000, 'gold',   'invite', 0, 30),
  ('upload_10',    'Studio Regular',   'Upload 10 tracks that stay in the catalogue.',
   'hearnify', 'uploads',           10, 'points', 2500, 'mint',   'record', 0, 40),
  ('streak_7',     'Seven Straight',   'Open Hearnify seven days in a row.',
   'hearnify', 'login_streak',       7, 'tickets',    3, 'rose',   'streak', 0, 50),
  ('paldearn_pal', 'PaldEarn Crossover', 'Reach 20,000 points in PaldEarn.',
   'paldearn', 'paldearn_points', 20000, 'points', 4000, 'peach',  'gift',   0, 60);
