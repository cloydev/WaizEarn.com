-- Weekly progress rewards: retire tickets here too (2026-09-22).
-- sql/2026_09_08_streak_200_no_tickets.sql converted badges, bonus cards and the
-- daily meter at 500 points per ticket, but not hf_weekly_progress_rewards, and
-- the 25/50/75/100 weekly milestones are live again. A tickets milestone would
-- pay into a balance no screen shows.
UPDATE hf_weekly_progress_rewards SET reward_type = 'points', reward_amount = reward_amount * 500 WHERE reward_type = 'tickets';
