-- 2026-11-13 (owner: "when a user redeems or withdraws to a TON wallet, the admin approves and the system wallet sends it").
-- A TON job now records where it came from: 'auto' = Hearnify Withdraw now (no review), 'approved' = an operator approved
-- a TON redeem or withdrawal in the dashboard. Each source has its own limits in services/TonJobService.php.
-- A Pald Earn withdrawal sent by the system wallet remembers its job.
ALTER TABLE pe_ton_jobs ADD COLUMN IF NOT EXISTS source VARCHAR(12) NOT NULL DEFAULT 'auto' AFTER memo;
ALTER TABLE pe_withdrawals_v2 ADD COLUMN IF NOT EXISTS ton_job_id BIGINT NULL;
