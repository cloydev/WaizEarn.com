CREATE TABLE IF NOT EXISTS pe_reward_claims (
 attempt_id CHAR(32) PRIMARY KEY,
 user_id INT NOT NULL,
 action VARCHAR(32) NOT NULL,
 target VARCHAR(120) NOT NULL,
 result_json LONGTEXT NULL,
 consumed_at DATETIME NULL,
 created_at DATETIME NOT NULL,
 KEY pe_claim_target(user_id,action,target)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Operator requested both approved rewarded providers on 2026-10-21.
-- Append once; later dashboard changes continue to take precedence.
INSERT INTO pe_config_v2(scope,payload,actor,reason,created_at)
SELECT 'adsgram_rewarded', JSON_SET(COALESCE(
 (SELECT payload FROM pe_config_v2 WHERE scope='adsgram_rewarded' ORDER BY id DESC LIMIT 1),
 '{"block_id":"55203","require_callback":false}'),
 '$.enabled',JSON_EXTRACT('true','$'),'$.approved',JSON_EXTRACT('true','$')),
 'migration:019','Enable approved Adsgram with shared alternating rewarded ads',UTC_TIMESTAMP();
INSERT INTO pe_config_v2(scope,payload,actor,reason,created_at)
VALUES('ads_live','{"on":true}','migration:019','Enable alternating rewarded ads for PaldEarn claims',UTC_TIMESTAMP());
