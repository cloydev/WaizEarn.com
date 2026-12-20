-- @run-on-existing
-- 2026-09-22: ranking prizes can pay Hearn Cash AND points, the monthly league
-- pays places 11-30 (the app promised it; there were no rows), no per-place
-- requirements in the league, and the weekly board pays ONE prize.
ALTER TABLE hf_chart_rewards ADD COLUMN cash_amount DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER reward_amount;
ALTER TABLE hf_ranking_rewards ADD COLUMN cash_amount DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER reward_amount;
ALTER TABLE hf_rank_payouts ADD COLUMN cash_amount DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER reward_amount;
INSERT IGNORE INTO hf_ranking_rewards (rank_position,requirement_invites,requirement_listen_minutes,reward_type,reward_amount,icon_key,active) VALUES
(11,0,0,'points',500,'points',1),
(12,0,0,'points',500,'points',1),
(13,0,0,'points',500,'points',1),
(14,0,0,'points',500,'points',1),
(15,0,0,'points',500,'points',1),
(16,0,0,'points',500,'points',1),
(17,0,0,'points',500,'points',1),
(18,0,0,'points',500,'points',1),
(19,0,0,'points',500,'points',1),
(20,0,0,'points',500,'points',1),
(21,0,0,'points',300,'points',1),
(22,0,0,'points',300,'points',1),
(23,0,0,'points',300,'points',1),
(24,0,0,'points',300,'points',1),
(25,0,0,'points',300,'points',1),
(26,0,0,'points',300,'points',1),
(27,0,0,'points',300,'points',1),
(28,0,0,'points',300,'points',1),
(29,0,0,'points',300,'points',1),
(30,0,0,'points',300,'points',1);
UPDATE hf_ranking_rewards SET requirement_invites = 0, requirement_listen_minutes = 0;
-- The operator example for first place: 10,000 points and P1,200 Hearn Cash.
UPDATE hf_chart_rewards SET reward_type = 'points', reward_amount = 10000, cash_amount = 1200 WHERE tier_key = 'r1' AND cash_amount = 0;
UPDATE hf_ranking_rewards SET reward_type = 'points', reward_amount = 10000, cash_amount = 1200 WHERE rank_position = 1 AND cash_amount = 0;
-- Weekly board: Daily regular becomes Collect 6 streaks, Get Codes 20 -> 10,
-- a Reward breaks task, the invite card is the big bonus, one completion prize.
UPDATE hf_task_definitions SET metric = 'checkins', title = 'Collect 6 streaks', target_value = 6, icon_key = 'streak' WHERE scope = 'season' AND metric IN ('daily_tasks_completed','checkins');
UPDATE hf_task_definitions SET title = 'Collect 10 Get Codes', target_value = 10 WHERE scope = 'season' AND metric = 'get_codes' AND target_value = 20;
INSERT INTO hf_task_definitions (scope,task_key,title,metric,target_value,reward_type,reward_amount,icon_key,sort_order,active)
  SELECT 'season','weekly_reward_breaks','Watch 20 reward breaks','reward_breaks',20,'points',0,'gift',35,1 FROM DUAL
  WHERE NOT EXISTS (SELECT 1 FROM hf_task_definitions WHERE scope = 'season' AND metric = 'reward_breaks');
UPDATE hf_task_definitions SET reward_type = 'cash', reward_amount = 100 WHERE scope = 'season' AND metric = 'invites' AND reward_amount <= 5;
UPDATE hf_weekly_progress_rewards SET active = 0 WHERE percent IN (25,50,75);
UPDATE hf_weekly_progress_rewards SET label = 'Finish every weekly task', active = 1 WHERE percent = 100;
