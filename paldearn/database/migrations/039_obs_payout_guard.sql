-- Obsidian payout guard (2026-11-13). The payout address' keyed fingerprint (finds one wallet used by several accounts;
-- never the address itself) and when the wallet last changed (a fresh address waits for an operator review).
ALTER TABLE pe_obs_wallets ADD COLUMN IF NOT EXISTS address_hash CHAR(64) NULL, ADD COLUMN IF NOT EXISTS address_changed_at DATETIME NULL;
ALTER TABLE pe_obs_wallets ADD INDEX IF NOT EXISTS obs_wallet_hash (address_hash);
