<?php
declare(strict_types=1);
/*
 * Pald Earn artwork manifest (data only). Resolved by paldAssetManifest() in bootstrap-free index.php code and
 * by bin/asset-manifest.php (writes docs/ASSET_MANIFEST.json).
 *
 * The operator drops generated PNGs into paldearn/images/icons/ (or images/games/) using EXACTLY these file names.
 * Every key resolves at request time: its own PNG -> other members of its family (in order) -> family fallback SVG
 * (assets/fallback/*.svg) -> null. A null key renders the code fallback registered with registerArt() on the client,
 * or a neutral placeholder; art(key) never requests a missing file.
 *
 * Sources: Pald_Earn_Icon_and_Image_Prompts.md (v1 names), Pald_Earn_New_Icon_and_Image_Prompts.md and the
 * "### `*.png`" names at the end of Pald_Earn_Redesign_Complete_Prompts.md (v2 names, identical lists).
 * Shared file: edit only your own family rows (exact-match Edit), never rewrite wholesale.
 */
$games=['trace-trail','pop-quiz','piano-rush','pair-peek','hue-hunt','stack-snap','orbit-tap','slide-path'];
$v1=['pald-earn-logo-3d','pald-earn-logo-small','pald-earn-app-icon','pald-earn-wordmark-dark','pald-earn-wordmark-light','pald-earn-splash-mark',
 'points','golddiamond','bluediamond','irons',
 'daily-checkin','daily-missions','weekly-missions','weekly-ranking','league-ranking','player-level','xp','league-star',
 'invite','friends','chat','profile','notifications','wallet','history','shopoints','other-apps','rewarded-ad','watch-lounge',
 'convert-points-gold','convert-gold-blue','piggy-boink','piggy-team','piggy-contribution','piggy-shared-reward','piggy-vote',
 'chest-closed','chest-open','chest-locked','welcome-gift','checkin-day-seven',
 'boost-hint','boost-skip','boost-time','boost-shield','boost-score',
 'level-i','level-ii','level-iii','level-iv','level-v','level-vi',
 'notice-ranking-entered','notice-ranking-reward','notice-withdrawal-approved','notice-gold-reward','notice-level-unlocked','notice-league-promoted',
 'pald-earn-banner','telegram-description','pald-earn-story','invite-share','ranking-banner','piggy-boink-banner','shopoints-banner','league-banner',
 'waiz-other-apps','telegram-miniapp-preview','splash-background-dark','splash-background-light',
 'empty-ranking','empty-chat','empty-wallet-history','state-connection','state-maintenance',
 'pair-peek-moon','pair-peek-leaf','pair-peek-shell','pair-peek-flower','pair-peek-cloud','pair-peek-comet','pair-peek-card-front','pair-peek-card-back',
 'ui-back','ui-forward','ui-close','ui-chevron-down','ui-external-link','ui-play','ui-pause','ui-retry','ui-copy','ui-share','ui-add','ui-edit','ui-delete',
 'ui-settings','ui-language','ui-volume-on','ui-volume-off','ui-theme-light','ui-theme-dark','ui-help','ui-info','ui-lock','ui-unlock','ui-success',
 'ui-pending','ui-search','ui-filter','ui-attachment','ui-image','ui-emoji','ui-send','ui-friend-add','ui-friend-remove','ui-team-join','ui-team-leave',
 'ui-vote-yes','ui-vote-no','ui-report','ui-history','ui-withdraw','ui-convert','ui-bookmark','ui-download','ui-overview','ui-analytics',
 'ui-ad-management','ui-security','ui-support','ui-rewards-settings','ui-announcements','ui-transactions'];
foreach(['a','b','c','d'] as $l)for($i=5;$i>=1;$i--)$v1[]='league-'.$l.$i;
foreach($games as $g)array_push($v1,$g.'-icon',$g.'-cover',$g.'-stage');
$v2=['energy-v2','timer-v2','hint-v2','score-boost-v2','accuracy-v2','streak-v2','ranked-play-v2','practice-v2','daily-goals-v2','check-in-v2',
 'chest-closed-v2','chest-open-v2','help-v2','notifications-read-v2','rewarded-ad-v2','history-v2',
 'level-i-v2','level-ii-v2','level-iii-v2','level-iv-v2','level-v-v2','level-vi-v2','league-d-v2','league-c-v2','league-b-v2','league-a-v2',
 'convert-points-gold-v2','convert-gold-blue-v2','shopoints-v2','piggy-team-hero-v2',
 'trophy-v2','pald-raffle'];   // 2026-10-20: the new trophy (Rankings) and the Pald Raffle ticket
foreach($games as $g)array_push($v2,$g.'-v2',$g.'-cover-v2');

// Families: semantic key => [members in preference order (newest art first)], fallback SVG (relative to app root) or null.
// Every member is ALSO resolvable by its own name; an exact-name key prefers its own file, then the family order.
$families=[
 'logo'=>[['pald-earn-logo-small','pald-earn-logo-3d','pald-earn-app-icon','pald-earn-splash-mark'],'assets/fallback/logo.svg'],
 'points'=>[['points'],'assets/fallback/points.svg'],
 'gold'=>[['golddiamond'],'assets/fallback/gold.svg'],
 'blue'=>[['bluediamond'],'assets/fallback/blue.svg'],
 'iron'=>[['irons'],'assets/fallback/iron.svg'],
 'chest'=>[['chest-closed-v2','chest-closed'],'assets/fallback/chest.svg'],
 'chest-open'=>[['chest-open-v2','chest-open'],'assets/fallback/chest.svg'],
 'chest-locked'=>[['chest-locked'],'assets/fallback/chest.svg'],
 'piggy'=>[['piggy-boink','piggy-team-hero-v2','piggy-team'],'assets/fallback/piggy.svg'],
 'piggy-hero'=>[['piggy-team-hero-v2','piggy-team','piggy-boink'],'assets/fallback/piggy.svg'],
 'trophy'=>[['trophy-v2','weekly-ranking','league-ranking','ranking-banner'],'assets/fallback/trophy.svg'],
 'raffle'=>[['pald-raffle'],null],
 'energy'=>[['energy-v2'],null],
 'timer'=>[['timer-v2','boost-time'],null],
 'hint'=>[['hint-v2','boost-hint'],null],
 'score-boost'=>[['score-boost-v2','boost-score'],null],
 'accuracy'=>[['accuracy-v2'],null],
 'streak'=>[['streak-v2'],null],
 'ranked-play'=>[['ranked-play-v2'],null],
 'practice'=>[['practice-v2'],null],
 'daily-goals'=>[['daily-goals-v2','daily-missions'],null],
 'check-in'=>[['check-in-v2','daily-checkin'],null],
 'help'=>[['help-v2','ui-help'],null],
 'notifications'=>[['notifications-read-v2','notifications'],null],
 'rewarded-ad'=>[['rewarded-ad-v2','rewarded-ad'],null],
 'history'=>[['history-v2','history','ui-history'],null],
 'convert-points-gold'=>[['convert-points-gold-v2','convert-points-gold'],'assets/fallback/gold.svg'],
 'convert-gold-blue'=>[['convert-gold-blue-v2','convert-gold-blue'],'assets/fallback/blue.svg'],
 'shopoints'=>[['shopoints-v2','shopoints'],'assets/fallback/iron.svg'],
 'wallet'=>[['wallet'],'assets/fallback/blue.svg'],
];
foreach(['i','ii','iii','iv','v','vi'] as $r)$families['level-'.$r]=[['level-'.$r.'-v2','level-'.$r],null];
foreach(['a','b','c','d'] as $l){$families['league-'.$l]=[array_merge(['league-'.$l.'-v2'],array_map(fn($i)=>'league-'.$l.$i,[1,2,3,4,5])),null];}
foreach($games as $g){
 $families[$g]=[[$g.'-v2',$g.'-icon'],'assets/fallback/'.$g.'.svg'];
 $families[$g.'-cover']=[[$g.'-cover-v2',$g.'-cover'],'assets/fallback/'.$g.'.svg'];
 $families[$g.'-stage']=[[$g.'-stage'],null];
}
return [
 'version'=>2,
 'folders'=>['images/icons','images/games'],
 'extensions'=>['png','webp','ico'],
 'games'=>$games,
 'files_v1'=>$v1,
 'files_v2'=>$v2,
 'families'=>$families,
];
