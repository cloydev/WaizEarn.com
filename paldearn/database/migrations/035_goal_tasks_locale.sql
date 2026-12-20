-- Goals with AdsGram tasks (2026-10-31, operator). The daily goal "Finish the Bonus task 5 times" counts task slot 1
-- (bonus_tasks), the weekly goal "Complete a bonus task 30 times" counts every task slot (partner_tasks). Both are
-- counted on the Manila day the task's Reward URL credit lands.
ALTER TABLE pe_daily_v2
 ADD COLUMN IF NOT EXISTS bonus_tasks SMALLINT NOT NULL DEFAULT 0,
 ADD COLUMN IF NOT EXISTS partner_tasks SMALLINT NOT NULL DEFAULT 0;

-- Tasks credited before this change count for the day they were prepared (the credit lands the same day in practice).
INSERT INTO pe_daily_v2(user_id,day,partner_tasks,bonus_tasks)
 SELECT user_id,day,COUNT(*),SUM(block_id='task-56534') FROM pe_partner_tasks WHERE credited_at IS NOT NULL GROUP BY user_id,day
 ON DUPLICATE KEY UPDATE partner_tasks=VALUES(partner_tasks),bonus_tasks=VALUES(bonus_tasks);

-- Pald Raffle bonus tickets (2026-10-31): one more ticket needs 20 raffle videos AND 5 AdsGram tasks done after joining.
ALTER TABLE pe_raffle_entries ADD COLUMN IF NOT EXISTS tasks INT NOT NULL DEFAULT 0;

-- Locale (2026-10-31): the language follows the player's country until they choose one (lang_auto), and
-- country_source tells a detected ('geo') or chosen ('user') country from the column default, so a player whose
-- country is not known yet is never treated as Philippine (no pesos, no Filipino instructions).
-- tg_lang keeps Telegram's app language (from the signed launch data), so a later country check does not override it.
ALTER TABLE pe_profiles
 ADD COLUMN IF NOT EXISTS lang_auto TINYINT(1) NOT NULL DEFAULT 1,
 ADD COLUMN IF NOT EXISTS country_source VARCHAR(8) NOT NULL DEFAULT 'default',
 ADD COLUMN IF NOT EXISTS tg_lang VARCHAR(12) NULL;

UPDATE pe_profiles SET country_source=IF(locale_auto=0,'user','geo') WHERE country_source='default' AND (locale_auto=0 OR geo_checked_at IS NOT NULL);
