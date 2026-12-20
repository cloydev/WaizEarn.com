-- 2026-11-14 (owner): Obsidian payouts an operator pays by hand.
--  * GCash, Maya and PayPal for players on the PH server (minimum 20 pesos) - always sent by hand, never by the system wallet.
--  * Any TON payout an operator pays from their own wallet instead of the system wallet ("manual wallet").
-- method/currency/payout_minor describe what the player receives; paid_by says who paid it (system:ton or operator:<name>).
ALTER TABLE pe_obs_payouts ADD COLUMN IF NOT EXISTS method VARCHAR(12) NOT NULL DEFAULT 'TON' AFTER net_micro;
ALTER TABLE pe_obs_payouts ADD COLUMN IF NOT EXISTS currency CHAR(3) NULL AFTER method;
ALTER TABLE pe_obs_payouts ADD COLUMN IF NOT EXISTS payout_minor BIGINT NULL AFTER currency;
ALTER TABLE pe_obs_payouts ADD COLUMN IF NOT EXISTS account_name VARCHAR(120) NULL AFTER address_masked;
ALTER TABLE pe_obs_payouts ADD COLUMN IF NOT EXISTS paid_by VARCHAR(60) NULL AFTER paid_at;
