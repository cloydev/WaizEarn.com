-- A request cannot be marked paid without recording the payment provider's
-- transfer reference. The public confirmation feed only includes rows with one.
ALTER TABLE hf_redemptions
  ADD COLUMN payment_reference VARCHAR(191) NULL AFTER paid_at;
