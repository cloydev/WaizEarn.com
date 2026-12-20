-- @run-on-existing
-- The Boost is a RUSH now (operator, 2026-09-22): one reward break makes listening
-- progress count double for 3 minutes, instead of doubling the next claim.
ALTER TABLE hf_user_boosts MODIFY boost_type ENUM('encore','shield','rush') NOT NULL DEFAULT 'encore';
INSERT INTO hf_reward_settings (setting_key, setting_value, value_type, updated_at) VALUES ('boost_window_minutes', '3', 'int', NOW()) ON DUPLICATE KEY UPDATE setting_value = '3', updated_at = NOW();
UPDATE hf_beat_missions SET title='Use Boost 3 times', subtitle='Each completed ad activates 2× listening progress', icon_key='boost' WHERE mission_key='boost_3';
