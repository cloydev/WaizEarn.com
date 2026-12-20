-- Existing offers retain their promised reward when the wallet rates change.
-- New reservations already use the current asset values.
ALTER TABLE pe_offers ADD COLUMN IF NOT EXISTS valuation_version TINYINT UNSIGNED NOT NULL DEFAULT 1;
ALTER TABLE pe_offers ALTER COLUMN valuation_version SET DEFAULT 2;
