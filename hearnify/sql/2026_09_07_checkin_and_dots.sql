-- ============================================================================
--  Hearnify — the daily CHECK-IN and persistent notification dots.
--  2026-09-07
--
--  Safe to run more than once.
-- ============================================================================

-- ---------------------------------------------------------------------------
--  1. The check-in.
--
--  The streak used to stamp itself the instant a listener finished their fifth
--  song. It is a deliberate act now: listen to five, then CLAIM the check-in in
--  the streak sheet. A streak you had to reach for is a streak you remember
--  having, which is the entire point of a streak.
-- ---------------------------------------------------------------------------
ALTER TABLE hf_daily_progress
  ADD COLUMN IF NOT EXISTS checkin_at DATETIME NULL AFTER reward_claimed_at;

-- ---------------------------------------------------------------------------
--  2. Notification dots that survive a new session.
--
--  Dots lived in $_SESSION, so "you have been paid" vanished the moment the
--  Telegram WebView dropped the session — which is most reopenings. A dot that
--  disappears on its own is worse than no dot: the listener never learns the
--  decision was made. Seen-state belongs with the account.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS hf_seen_markers (
  user_id  BIGINT UNSIGNED NOT NULL,
  dot_key  VARCHAR(40)     NOT NULL,
  seen_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, dot_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO hf_reward_settings (setting_key, setting_value, value_type) VALUES
  -- Songs to listen to before the check-in unlocks.
  ('checkin_songs_required', '5',  'int'),
  -- What the check-in itself pays, on top of the +1 streak day.
  ('checkin_points',         '25', 'int');
