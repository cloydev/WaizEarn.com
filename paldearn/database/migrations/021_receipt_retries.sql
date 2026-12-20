-- Receipt retries have their own schedule. A provider outage must not discard a paid receipt.
ALTER TABLE pe_bot_outbox ADD COLUMN IF NOT EXISTS next_attempt_at DATETIME NULL;
UPDATE pe_bot_outbox SET status='retry',attempts=0,next_attempt_at=NULL
 WHERE status='failed' AND event IN ('withdrawal_paid_dm','withdrawal_paid_post');
