-- @run-on-existing
-- The weekly prize editor offers Streak days; this column did not allow it on
-- databases installed from the early schema, so a strict server refused the save.
ALTER TABLE hf_weekly_progress_rewards MODIFY reward_type ENUM('points','cash','tickets','streak') NOT NULL DEFAULT 'points';
