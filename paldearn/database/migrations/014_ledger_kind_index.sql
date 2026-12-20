-- Pald Earn V3.1b: newest prizes by kind (the "big win" popup reads ranking, Piggy team and raffle awards) without a ledger scan.
-- Idempotent (IF NOT EXISTS) so Schema::ensure() can apply it on a copied live site.
ALTER TABLE pe_ledger ADD INDEX IF NOT EXISTS kind_id (kind,id);
