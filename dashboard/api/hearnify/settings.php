<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/bootstrap.php';require dirname(__DIR__,2).'/auth.php';
if(!dashAuthenticated())dashJson(['success'=>false,'message'=>'Authentication required.'],401);$input=dashInput();if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST')dashJson(['success'=>false,'message'=>'POST required.'],405);dashRequireCsrf($input);$op=(string)($input['operation']??'');
try{$db=getHearnifyDB();
if($op==='save_core'){$allowed=['listen_cycle_seconds'=>[30,600,'int'],'points_per_listen_cycle'=>[0,1000000,'int'],'daily_target_cycles'=>[1,1000,'int'],'daily_max_reward_cycles'=>[1,5000,'int'],'minimum_redeem_points'=>[1,1000000000,'int'],'ph_points_per_php'=>[0.01,100000000,'float'],'intl_points_per_usd'=>[0.01,100000000,'float'],'golden_minute_rate'=>[0,1,'float']];$save=$db->prepare('INSERT INTO hf_reward_settings(setting_key,setting_value,value_type,updated_at) VALUES(?,?,?,NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),value_type=VALUES(value_type),updated_at=NOW()');foreach($allowed as $key=>[$min,$max,$type]){$value=max($min,min($max,(float)($input[$key]??$min)));$save->execute([$key,$type==='int'?(string)(int)$value:(string)$value,$type]);}}
elseif($op==='save_task'){$db->exec("ALTER TABLE hf_task_definitions ADD COLUMN IF NOT EXISTS secondary_metric VARCHAR(40) NULL, ADD COLUMN IF NOT EXISTS secondary_target INT UNSIGNED NOT NULL DEFAULT 0");$db->exec("ALTER TABLE hf_task_definitions MODIFY reward_type ENUM('points','cash','tickets','streak') NOT NULL DEFAULT 'points'");$db->exec("ALTER TABLE hf_task_claims MODIFY reward_type ENUM('points','cash','tickets','streak') NOT NULL DEFAULT 'points'");$id=(int)($input['id']??0);$scope=in_array(($input['scope']??''),['daily','season'],true)?$input['scope']:'daily';$reward=in_array(($input['reward_type']??''),['points','cash','tickets','streak'],true)?$input['reward_type']:'points';/* The metrics a weekly/daily card may be scored on. This list is the one the
   page's dropdown is built from; 'get_codes' was in the dropdown but not
   here, so choosing it saved 'listen_minutes' instead and said nothing —
   an operator edited a card and got a different card back. Keep the two
   in step: ProgressionService::metricValue() is what actually scores them. */
$allowed=['logins','listen_minutes','invites','friends_listen_minutes','daily_tasks_completed','get_codes','ads_watched','reward_breaks','boosts'];$metric=in_array(($input['metric']??''),$allowed,true)?$input['metric']:'listen_minutes';$secondary=in_array(($input['secondary_metric']??''),$allowed,true)?$input['secondary_metric']:null;$args=[$scope,preg_replace('/[^a-z0-9_]/','_',strtolower((string)($input['task_key']??''))),mb_substr(trim((string)($input['title']??'')),0,100),$metric,max(1,(int)($input['target_value']??1)),$secondary,max(0,(int)($input['secondary_target']??0)),$reward,max(0,(float)($input['reward_amount']??0)),preg_replace('/[^a-z0-9_-]/','',(string)($input['icon_key']??'daily')),max(0,(int)($input['sort_order']??0)),!empty($input['active'])?1:0];if($id){$args[]=$id;$db->prepare('UPDATE hf_task_definitions SET scope=?,task_key=?,title=?,metric=?,target_value=?,secondary_metric=?,secondary_target=?,reward_type=?,reward_amount=?,icon_key=?,sort_order=?,active=? WHERE id=?')->execute($args);}else{$db->prepare('INSERT INTO hf_task_definitions(scope,task_key,title,metric,target_value,secondary_metric,secondary_target,reward_type,reward_amount,icon_key,sort_order,active) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)')->execute($args);}}
elseif($op==='save_weekly_reward'){$db->exec("CREATE TABLE IF NOT EXISTS hf_weekly_progress_rewards (percent TINYINT UNSIGNED PRIMARY KEY,reward_type ENUM('points','cash','tickets','streak') NOT NULL DEFAULT 'points',reward_amount DECIMAL(14,2) UNSIGNED NOT NULL DEFAULT 0,label VARCHAR(60) NOT NULL DEFAULT '',active TINYINT(1) NOT NULL DEFAULT 1) ENGINE=InnoDB");$db->exec("ALTER TABLE hf_weekly_progress_rewards MODIFY reward_type ENUM('points','cash','tickets','streak') NOT NULL DEFAULT 'points'");$p=(int)($input['percent']??0);if(!in_array($p,[25,50,75,100],true))throw new DomainException('Weekly reward must be 25, 50, 75, or 100 percent.');$type=in_array(($input['reward_type']??''),['points','cash','tickets','streak'],true)?$input['reward_type']:'points';$db->prepare('INSERT INTO hf_weekly_progress_rewards(percent,reward_type,reward_amount,label,active) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE reward_type=VALUES(reward_type),reward_amount=VALUES(reward_amount),label=VALUES(label),active=VALUES(active)')->execute([$p,$type,max(0,(float)($input['reward_amount']??0)),mb_substr(trim((string)($input['label']??'')),0,60),!empty($input['active'])?1:0]);}
elseif($op==='save_rank'){throw new DomainException('Monthly invite ranking management has been retired. Existing payouts remain available in history.');}
/**
 * The rewarded-ad governor.
 *
 * These are the dials behind AdGateService: how many verified impressions a
 * listener may spend per day, how far apart any two must sit, and the extra
 * spacing the daily reward-break mission and the library-add gate enforce on
 * top of that floor.
 *
 * Wider gaps are a REVENUE lever, not only a safety one — Monetag prices a
 * user's first impressions of the day well above rapid repeats, so spacing them
 * earns more per impression.
 */
elseif($op==='save_ad_gate'){
  $allowed=[
    'ad_gate_enabled'     =>[0,1,'int'],       // 0 turns every gate off at once
    'ad_daily_cap'        =>[0,500,'int'],     // optional extra ceiling (0 = none); Ad Management's per-player limit still applies
    'ad_min_gap_seconds'  =>[0,3600,'int'],    // global floor between ANY two ads
    'ad_min_watch_ms'     =>[0,60000,'int'],   // client-reported; a weak filter, not the guarantee
    'ad_gap_daily_ads'    =>[0,3600,'int'],    // spacing between daily reward breaks
    'ad_gap_library_add'  =>[0,3600,'int'],    // spacing between ad-gated library saves
    'library_ad_enabled'  =>[0,1,'int'],       // 0 = saving songs never asks for an ad
  ];
  $save=$db->prepare('INSERT INTO hf_reward_settings(setting_key,setting_value,value_type,updated_at) VALUES(?,?,?,NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),value_type=VALUES(value_type),updated_at=NOW()');
  foreach($allowed as $key=>[$min,$max,$type]){
    // Only write keys the form actually sent, so a partial payload cannot
    // silently reset an unrelated dial to its minimum.
    if(!array_key_exists($key,$input))continue;
    $value=max($min,min($max,(float)$input[$key]));
    $save->execute([$key,(string)(int)$value,$type]);
  }
}
/** In-app announcements (the Inbox feed) — create, edit and delete. */
elseif($op==='save_announcement_post'){
  AnnouncementService::adminSave([
    'id'=>(int)($input['id']??0),
    'title'=>(string)($input['title']??''),
    'body'=>(string)($input['body']??''),
    'image_url'=>(string)($input['image_url']??''),
    'button_label'=>(string)($input['button_label']??''),
    'button_url'=>(string)($input['button_url']??''),
    'badge'=>(string)($input['badge']??'NEWS'),
    'pinned'=>!empty($input['pinned']),
    'active'=>!empty($input['active']),
    'publish_at'=>(string)($input['publish_at']??''),
  ]);
}
elseif($op==='delete_announcement_post'){
  AnnouncementService::adminDelete((int)($input['id']??0));
}
else throw new DomainException('Unknown settings operation.');dashJson(['success'=>true,'message'=>'Hearnify settings saved.']);
}catch(DomainException $e){dashJson(['success'=>false,'message'=>$e->getMessage()],422);}catch(Throwable $e){error_log('Hearnify settings admin: '.$e->getMessage());dashJson(['success'=>false,'message'=>'Settings could not be saved safely.'],500);}
