-- Pald Earn V3.1b: the confirmed ad that completed a day's league star (10 ads in one Manila day = +1 league star).
-- Idempotent (IF NOT EXISTS) so Schema::ensure() can apply it on a copied live site.
ALTER TABLE pe_ad_scores ADD COLUMN IF NOT EXISTS star TINYINT(1) NOT NULL DEFAULT 0;
