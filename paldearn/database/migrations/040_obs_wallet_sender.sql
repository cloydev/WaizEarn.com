-- Built-in TON payout sender (2026-11-13): what was signed for each payout, so a message that never landed can be
-- PROVEN dead (its seqno and valid-until) and the chain of transactions found again (our USDT jetton wallet).
ALTER TABLE pe_obs_payouts ADD COLUMN IF NOT EXISTS seqno BIGINT NULL, ADD COLUMN IF NOT EXISTS valid_until BIGINT NULL, ADD COLUMN IF NOT EXISTS from_jw VARCHAR(80) NULL;
