-- Keep the Telegram message id of every delivered bot post (2026-11-06), so a raffle post already in a channel can be
-- corrected in place when the operator changes the prize, the winners or the schedule after it went out.
ALTER TABLE pe_bot_outbox ADD COLUMN IF NOT EXISTS message_id BIGINT NULL
