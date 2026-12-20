-- Payout QR wallets (2026-10-22): a saved destination can be a QR image (shared/payout-qr.php); every withdrawal
-- keeps its own copy of the path, which the Redeem dashboard shows instead of account details.
ALTER TABLE pe_wallets_v2 ADD COLUMN IF NOT EXISTS qr_path VARCHAR(190) NULL;
ALTER TABLE pe_withdrawals_v2 ADD COLUMN IF NOT EXISTS qr_path VARCHAR(190) NULL;
ALTER TABLE pe_redeem ADD COLUMN IF NOT EXISTS qr_path VARCHAR(190) NULL;
