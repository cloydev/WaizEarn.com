-- ============================================================================
--  Hearnify — the 200-day streak ladder, and the end of Tickets.
--  2026-09-08
--
--  Safe to run more than once.
-- ============================================================================

-- ---------------------------------------------------------------------------
--  1. THE LADDER — points and cash only, and it has to pay for itself.
--
--  From docs/donotteachme.md: roughly P60 per 1,000 rewarded views, and a
--  payout has to be earned back before it is sent.
--
--  A check-in costs the listener 5 songs, and every song claim is ad-gated, so
--  a day of streak = 5 verified rewarded views. Two hundred days is therefore
--  1,000 views ~= P60 of revenue AT MINIMUM (it ignores the ads they watch for
--  energy top-ups, boosts and uploads, which only add to it).
--
--    day    reward        peso value      (Hearn Coin: 1,500 points = P1)
--      3      250 pts        P0.17
--      7      600 pts        P0.40
--     14    1,200 pts        P0.80
--     30    3,000 pts        P2.00
--     60    6,000 pts        P4.00
--    100         P3          P3.00
--    150         P6          P6.00
--    200        P12         P12.00
--                        --------
--                          P28.37  against P60 backing it  =  53% margin
--
--  The cash rungs sit late on purpose. Reaching day 100 means a hundred days of
--  real listening, which is exactly the "work with me" the operator described —
--  the reward is funded before it is handed over, not after.
-- ---------------------------------------------------------------------------
ALTER TABLE hf_streak_badges
  MODIFY COLUMN reward_type ENUM('points','cash','tickets') NOT NULL DEFAULT 'points';

DELETE FROM hf_streak_badges;
INSERT INTO hf_streak_badges (days, name, icon_key, reward_type, reward_amount, active) VALUES
  (  3, 'Three in a row',   'streak', 'points',   250, 1),
  (  7, 'One week',         'streak', 'points',   600, 1),
  ( 14, 'Two weeks',        'streak', 'points',  1200, 1),
  ( 30, 'One month',        'streak', 'points',  3000, 1),
  ( 60, 'Two months',       'streak', 'points',  6000, 1),
  (100, 'One hundred days', 'streak', 'cash',       3, 1),
  (150, 'Hundred and fifty','streak', 'cash',       6, 1),
  (200, 'Two hundred days', 'streak', 'cash',      12, 1);

-- ---------------------------------------------------------------------------
--  2. TICKETS ARE RETIRED.
--
--  The spin wheel they were spent on is gone, so a Ticket became a currency
--  with nothing to buy. Anything still paying them now pays points instead.
--
--  hf_users.tickets_balance and hf_ticket_ledger are LEFT IN PLACE on purpose:
--  they record what people were actually given, and deleting the evidence of a
--  past award would make the ledger unexplainable. Nothing grants them any more.
-- ---------------------------------------------------------------------------
UPDATE hf_streak_badges       SET reward_type = 'points', reward_amount = reward_amount * 500 WHERE reward_type = 'tickets';
UPDATE hf_bonus_cards         SET reward_type = 'points', reward_amount = reward_amount * 500 WHERE reward_type = 'tickets';
UPDATE hf_daily_progress_rewards SET reward_type = 'points', reward_amount = reward_amount * 500 WHERE reward_type = 'tickets';

-- ---------------------------------------------------------------------------
--  3. THE RESET RULE.
--
--  Miss two days and the streak restarts. One missed day is forgiven, because
--  people lose a day to life and losing a hundred-day streak to it would end
--  the habit rather than reinforce it. Two is the line.
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO hf_reward_settings (setting_key, setting_value, value_type) VALUES
  ('streak_grace_days', '2',   'int'),
  ('streak_max_days',   '200', 'int');
UPDATE hf_reward_settings SET setting_value = '2'   WHERE setting_key = 'streak_grace_days';
UPDATE hf_reward_settings SET setting_value = '200' WHERE setting_key = 'streak_max_days';
