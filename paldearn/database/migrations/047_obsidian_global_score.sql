-- Each completed five-minute Obsidian session contributes one persisted score to its Global ranking week.
ALTER TABLE pe_obs_sessions
 ADD COLUMN global_score INT UNSIGNED NOT NULL DEFAULT 0 AFTER xp,
 ADD COLUMN global_score_week DATE NULL AFTER global_score,
 ADD KEY obs_session_global_week (global_score_week,settled_ms,user_id);

-- Keep sessions already running during rollout eligible for their one completion award.
UPDATE pe_obs_sessions SET global_score=3000+FLOOR(RAND()*2001) WHERE settled_ms IS NULL;
