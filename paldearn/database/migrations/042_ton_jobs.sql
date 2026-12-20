-- One system TON sender for every app (owner, 2026-11-13: "withdrawing is only on TON, so it auto-sends to the user —
-- no review"). Hearnify's Withdraw now hands its USDT-on-TON payout to the wallet connected in this dashboard as a job;
-- ObsidianService::walletWork() sends it through the same single-flight sender as Obsidian. services/TonJobService.php.
CREATE TABLE IF NOT EXISTS pe_ton_jobs(
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 app VARCHAR(16) NOT NULL,
 ref VARCHAR(64) NOT NULL,
 user_ref VARCHAR(64) NOT NULL DEFAULT '',
 net_micro BIGINT NOT NULL,
 address_cipher TEXT NOT NULL,
 address_masked VARCHAR(40) NOT NULL DEFAULT '',
 memo VARCHAR(120) NOT NULL DEFAULT '',
 status VARCHAR(24) NOT NULL DEFAULT 'queued',
 query_id VARCHAR(24) NOT NULL,
 message_hash VARCHAR(100) NULL,
 seqno BIGINT NULL,
 valid_until BIGINT NULL,
 from_jw VARCHAR(80) NULL,
 tx_hash VARCHAR(100) NULL,
 attempts INT NOT NULL DEFAULT 0,
 next_try_at DATETIME NULL,
 last_error VARCHAR(255) NULL,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 paid_at DATETIME NULL,
 UNIQUE KEY uq_ton_job_ref(app,ref),
 UNIQUE KEY uq_ton_job_query(query_id),
 KEY idx_ton_job_work(status,next_try_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
