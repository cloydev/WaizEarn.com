-- @run-on-existing
-- Make Pulse the tracked daily run objective, update the weekly target, and
-- keep invite ladders available as optional extras rather than core missions.
UPDATE hf_beat_missions
SET title='Play Pulse 15x',
    subtitle='Finish 15 Pulse runs; the reward is optional',
    metric='pulse',
    target=15,
    is_bonus=0,
    icon_key='pulse',
    goto_key='pulse',
    sort_order=2,
    active=1
WHERE mission_key='songs_15';

UPDATE hf_beat_missions
SET title='Listen for 30 minutes',
    subtitle='Any track counts while it plays',
    metric='listen_minutes',
    target=30,
    is_bonus=0,
    sort_order=1,
    active=1
WHERE mission_key='listen_30';

UPDATE hf_beat_missions
SET is_bonus=1,
    sort_order=6,
    title='Invite friends for streak',
    subtitle='Each rung pays streak you can spend',
    icon_key='streak',
    goto_key='invite',
    active=1
WHERE mission_key='invite_streak';

UPDATE hf_beat_missions SET active=0 WHERE mission_key='pulse_3';

UPDATE hf_task_definitions
SET title='Play Pulse 30x', metric='pulse_runs', target_value=30, active=1
WHERE scope='season' AND task_key='pulse_20';

-- Keep the weekly cards and their unit labels aligned with the live goals.
-- The old self-heal used to overwrite the 10-code board with a 20-code row.
UPDATE hf_task_definitions
SET title='Collect 10 Get Codes', metric='get_codes', target_value=10, active=1
WHERE scope='season' AND metric='get_codes';

UPDATE hf_task_definitions
SET title='Season listener', metric='listen_minutes', target_value=300, active=1
WHERE scope='season' AND task_key='listen_300';

UPDATE hf_task_definitions
SET title='Collect 6 streaks', metric='checkins', target_value=6, active=1
WHERE scope='season' AND (metric IN ('daily_tasks_completed','checkins') OR task_key='streaks_6');

UPDATE hf_task_definitions
SET title='Invite 50 friends · crew listens 300 min', metric='invites', target_value=50,
    secondary_metric='friends_listen_minutes', secondary_target=300,
    reward_type='points', reward_amount=100000, active=1
WHERE scope='season' AND task_key='invite_5';

INSERT INTO hf_task_definitions(scope,task_key,title,metric,target_value,reward_type,reward_amount,icon_key,sort_order,active)
VALUES ('season','bonus_tasks_30','Complete 30 bonus tasks or view tasks','bonus_tasks',30,'points',0,'golden',6,1)
ON DUPLICATE KEY UPDATE title=VALUES(title),metric=VALUES(metric),target_value=VALUES(target_value),active=1;

INSERT INTO hf_task_definitions(scope,task_key,title,metric,target_value,reward_type,reward_amount,icon_key,sort_order,active)
VALUES ('season','weekly_reward_breaks','Watch 20 reward breaks','reward_breaks',20,'points',0,'gift',35,1)
ON DUPLICATE KEY UPDATE title=VALUES(title),metric=VALUES(metric),target_value=VALUES(target_value),active=1;

-- Ensure the 15-run daily goal is reachable; keep operator values above these
-- minimums unchanged.
UPDATE hf_reward_settings SET setting_value='10', updated_at=NOW()
WHERE setting_key='pulse_daily_runs' AND CAST(setting_value AS UNSIGNED)<10;
UPDATE hf_reward_settings SET setting_value='5', updated_at=NOW()
WHERE setting_key='pulse_extra_runs' AND CAST(setting_value AS UNSIGNED)<5;

UPDATE hf_weekly_progress_rewards
SET label='Finish every weekly task', active=1
WHERE percent=100;
