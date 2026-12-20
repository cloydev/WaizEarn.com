USE hearnify;

-- Listener rank milestones. Admins can edit rewards in Rewards Manager.
INSERT IGNORE INTO hf_streak_badges(days,name,icon_key,reward_type,reward_amount) VALUES
 (1,'First Note','streak','points',100),
 (10,'Mixtape Ace','rank','points',4000);
