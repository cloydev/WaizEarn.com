-- Keep the task reward slot and goal accounting intact while assigning cooldowns to each task card.
-- Existing history is assigned to the Lounge placement; no other placement inherits its remaining cooldown.
ALTER TABLE pe_partner_tasks ADD COLUMN IF NOT EXISTS task_scope VARCHAR(32) NOT NULL DEFAULT 'watch_lounge' AFTER task_slot;
