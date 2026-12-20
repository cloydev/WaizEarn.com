-- Funded ranking prizes as one Gold total split over places 1–N with the ranking weights (2026-10-23),
-- and weekly plans that publish the same prizes for the following week, one week ahead.
ALTER TABLE pe_rank_prizes_v2
 ADD COLUMN IF NOT EXISTS mode VARCHAR(8) NOT NULL DEFAULT 'top3',
 ADD COLUMN IF NOT EXISTS pool_milli BIGINT NOT NULL DEFAULT 0,
 ADD COLUMN IF NOT EXISTS places SMALLINT NOT NULL DEFAULT 3,
 ADD COLUMN IF NOT EXISTS repeat_weekly TINYINT NOT NULL DEFAULT 0;
