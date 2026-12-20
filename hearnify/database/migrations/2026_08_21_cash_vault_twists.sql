USE hearnify;

-- Cash Vault plot twists: Golden Hour, Vault Fatigue, Streak Shield, Fragment Forge, Vault Interest.
ALTER TABLE hf_user_boosts MODIFY boost_type ENUM('encore','shield') NOT NULL DEFAULT 'encore';
ALTER TABLE hf_users ADD COLUMN IF NOT EXISTS vault_interest_date DATE NULL;

INSERT INTO hf_reward_settings(setting_key,setting_value,value_type) VALUES
('golden_hour_enabled','1','int'),('golden_hour_bonus_percent','25','float'),
('vault_fatigue_fee_step','5','float'),
('streak_shield_cash_cost','3','float'),
('fragment_forge_cash_cost','2','float'),
('vault_interest_percent','1','float'),('vault_interest_daily_cap','5','float')
ON DUPLICATE KEY UPDATE setting_key=setting_key;
