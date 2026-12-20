-- All PaldEarn task features now use one AdsGram Task block. Save the reward slot on the arm so the shared callback
-- can retain the slot-specific Points, daily cap and goal behavior. Historical custom IDs remain NULL and are resolved
-- against the saved per-slot settings by the callback.
ALTER TABLE pe_partner_tasks ADD COLUMN IF NOT EXISTS task_slot TINYINT UNSIGNED NULL AFTER block_id;

UPDATE pe_partner_tasks SET task_slot=CASE block_id
 WHEN 'task-56534' THEN 1
 WHEN 'task-56795' THEN 2
 WHEN 'task-56796' THEN 3
 ELSE task_slot END
WHERE task_slot IS NULL;
