<?php
declare(strict_types=1);
return [
 'version'=>2,'effective_week'=>'2026-10-19',
 'energy'=>['cap'=>15,'refill_seconds'=>600,'ad_grants'=>10,'cost'=>1],
 'ads'=>['attempts'=>15,'cooldown_seconds'=>0,'button_cooldown_seconds'=>90,'energy_cooldown_seconds'=>90,'tools_per_day'=>3,'credit_hours'=>24,'value_per_ad_nano'=>600000,'global_score'=>1000,'star_ads'=>10],
 'chests'=>['daily_claims'=>30],
 'common'=>['chest_score_target'=>1000,'reward_flow_version'=>2,'min_rewarded_s'=>0,'max_finish_s'=>600,'deadline_grace_ms'=>1000,'max_actions'=>2400,'min_action_gap_ms'=>0,'starts_per_minute'=>3,'version'=>2,
  'caps'=>['rewarded_per_game'=>5,'rewarded_total'=>20,'ranked_per_game'=>20,'xp_runs'=>40,'practice_tools_per_day'=>3]],
 'games'=>[
  'trace-trail'=>['duration_s'=>50,'normalizer'=>2700,'ad_score'=>2700,'tools'=>['wider'=>'Wider path','guide'=>'Show guide'],'category'=>'Quick','score_name'=>'Trail score','duration_label'=>'50 sec'],
  'pop-quiz'=>['duration_s'=>130,'normalizer'=>2080,'ad_score'=>2000,'tools'=>['correct'=>'Correct','double'=>'×2 score'],'category'=>'Quick','score_name'=>'Quiz score','duration_label'=>'10 questions · 12s each'],
  'piano-rush'=>['duration_s'=>50,'normalizer'=>12600,'ad_score'=>12600,'tools'=>['slow'=>'Slow notes','revive'=>'Continue song'],'category'=>'Rhythm','score_name'=>'Rhythm score','duration_label'=>'50 sec · 4 lanes'],
  'pair-peek'=>['duration_s'=>52,'normalizer'=>4300,'ad_score'=>4300,'tools'=>['peek'=>'Peek','find'=>'Find pair'],'category'=>'Puzzle','score_name'=>'Memory score','duration_label'=>'50 sec · 8 pairs'],
  'hue-hunt'=>['duration_s'=>52,'normalizer'=>3000,'ad_score'=>3000,'tools'=>['time'=>'More time','narrow'=>'Narrow choices'],'category'=>'Quick','score_name'=>'Search score','duration_label'=>'20 timed grids'],
  'stack-snap'=>['duration_s'=>50,'normalizer'=>12350,'ad_score'=>12300,'tools'=>['slow'=>'Slow block','width'=>'Restore width'],'category'=>'Quick','score_name'=>'Stack score','duration_label'=>'50 sec · 3 lives'],
  'orbit-tap'=>['duration_s'=>45,'normalizer'=>10550,'ad_score'=>10500,'tools'=>['wider'=>'Wider target','slow'=>'Slow orbit'],'category'=>'Quick','score_name'=>'Timing score','duration_label'=>'45 sec · 36 gates'],
  'slide-path'=>['duration_s'=>60,'normalizer'=>2400,'ad_score'=>2400,'tools'=>['next'=>'Next move','undo'=>'Undo 3'],'category'=>'Puzzle','score_name'=>'Path score','duration_label'=>'60 sec · 3 puzzles'],
 ],
];
