-- ============================================================================
--  Hearnify — SONG ENERGY as a real pool, and admin-authored Bonus cards.
--  2026-09-07
--
--  Safe to run more than once.
-- ============================================================================

-- ---------------------------------------------------------------------------
--  1. ENERGY.
--
--  The daily cap became a game energy pool: 15 max, one spent per rewarded
--  song, +1 back every 2 hours, +2 from a rewarded ad on a short cooldown.
--
--  Regeneration is NOT a cron job. `last_regen_at` is the anchor and the
--  current value is derived on read — a scheduled task would drift, cost a
--  worker on shared hosting, and hand out energy to accounts nobody is using.
--  Storing the anchor means the maths is identical whether the listener opens
--  the app after two hours or after two weeks.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS hf_energy (
  user_id        BIGINT UNSIGNED NOT NULL,
  energy         SMALLINT UNSIGNED NOT NULL DEFAULT 15,
  -- The moment the CURRENT energy value was last settled. Every regenerated
  -- point advances it by exactly one interval, so partial progress toward the
  -- next point is never lost or double-counted.
  last_regen_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_ad_at     DATETIME        NULL,
  ads_today      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  ads_date       DATE            NULL,
  updated_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
--  2. BONUS CARDS — richer, and authored by the operator.
--
--  A card points at ANOTHER app: "answer 1000 questions correctly in Learnify".
--  Hearnify pays for it, which is what makes it worth opening Learnify for.
-- ---------------------------------------------------------------------------
ALTER TABLE hf_bonus_cards
  ADD COLUMN IF NOT EXISTS description TEXT NULL AFTER subtitle,
  ADD COLUMN IF NOT EXISTS steps_json  TEXT NULL AFTER description,
  ADD COLUMN IF NOT EXISTS cta_label   VARCHAR(60)  NOT NULL DEFAULT '' AFTER steps_json,
  ADD COLUMN IF NOT EXISTS cta_url     VARCHAR(500) NOT NULL DEFAULT '' AFTER cta_label,
  -- from_start = count only what happens AFTER the listener starts the card.
  ADD COLUMN IF NOT EXISTS from_start  TINYINT(1)   NOT NULL DEFAULT 1 AFTER repeatable;

-- ---------------------------------------------------------------------------
--  3. The BASELINE.
--
--  Without this, somebody who already answered 5,000 questions in Learnify
--  opens Hearnify and instantly claims a card meant to take weeks. Starting a
--  card snapshots the counter, and progress is measured from that snapshot —
--  so the card asks for a thousand NEW correct answers, which is what the
--  operator actually wants to pay for.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS hf_bonus_starts (
  user_id    BIGINT UNSIGNED NOT NULL,
  card_key   VARCHAR(48)     NOT NULL,
  baseline   BIGINT          NOT NULL DEFAULT 0,
  started_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, card_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
--  4. Settings.
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO hf_reward_settings (setting_key, setting_value, value_type) VALUES
  ('energy_max',            '15',  'int'),
  -- One free song back every 2 hours.
  ('energy_regen_minutes',  '120', 'int'),
  -- An optional rewarded ad adds one; the listener chooses when to top up.
  ('energy_ad_reward',      '1',   'int'),
  ('energy_ad_cooldown_min','0',   'int'),
  -- Ceiling on ad top-ups per day, so energy stays a pace and not a faucet.
  ('energy_ad_daily_max',   '10',  'int'),
  -- Boost: five doubled songs a day.
  ('boost_daily_limit',     '5',   'int');

UPDATE hf_reward_settings SET setting_value = '5' WHERE setting_key = 'boost_daily_limit';

-- The starting board points OUTWARD, at the other apps.
UPDATE hf_bonus_cards SET is_active = 0
 WHERE card_key IN ('listen_150','upload_10','streak_7');

INSERT IGNORE INTO hf_bonus_cards
  (card_key, title, subtitle, description, app, metric, threshold, reward_type, reward_amount,
   accent, icon, repeatable, from_start, cta_label, cta_url, sort_order) VALUES
  ('learnify_1000',
   'Learnify Scholar',
   'Answer 1,000 questions correctly in Learnify.',
   'Open Learnify and answer questions. Only answers you get right AFTER starting this card count, so everyone starts from zero here.',
   'learnify', 'learnify_correct', 1000, 'points', 8000, 'cyan', 'gift', 0, 1,
   'Open Learnify', '/waiz/learnify/', 10),
  ('paldearn_20k',
   'PaldEarn Explorer',
   'Earn 20,000 points inside PaldEarn.',
   'Points you earn in PaldEarn from the moment you start this card count toward it.',
   'paldearn', 'paldearn_points', 20000, 'points', 6000, 'peach', 'gift', 0, 1,
   'Open PaldEarn', '/waiz/paldearn/', 20);
