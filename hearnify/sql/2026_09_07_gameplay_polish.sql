-- Run after the energy_pool_and_bonus_cards and checkin_and_dots migrations.
-- Retire the old generated examples; preserve starts and payment history.
UPDATE hf_bonus_cards SET is_active=0
WHERE card_key IN ('learnify_300','listen_150','invite_5','upload_10','streak_7','paldearn_pal','paldearn_20k');
UPDATE hf_bonus_cards SET icon='record', from_start=1
WHERE card_key='learnify_1000';
UPDATE hf_beat_missions SET icon_key='boost' WHERE metric='boosts';
