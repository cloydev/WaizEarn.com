-- Spin Wheel jackpot rounds (2026-10-30, operator): a round is 1,300 wheel ads. The first 1,000 build the round's
-- jackpot (1,000 ads = $1 = 100 Blue) and it goes live when the 1,000th ad completes; the last 300 are the system's
-- share. jackpot_ads is the round's jackpot part (0 = a round opened under the old 10% rule, upgraded on its next ad),
-- system_nano what the round gave the system, released_at when its jackpot went live.
ALTER TABLE pe_wheel_rounds
 ADD COLUMN IF NOT EXISTS jackpot_ads INT NOT NULL DEFAULT 0,
 ADD COLUMN IF NOT EXISTS system_nano BIGINT NOT NULL DEFAULT 0,
 ADD COLUMN IF NOT EXISTS released_at DATETIME NULL;
