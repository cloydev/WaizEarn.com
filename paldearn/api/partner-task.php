<?php
declare(strict_types=1);
// Signed AdsGram Reward URL for PaldEarn's one Task block: partner tasks pay Points, Obsidian records mining work,
// and Room Ranking confirms the currently armed key. The secret URL is never logged.
//
// Routing (2026-11-18): a block can be lent to another area for one step — Obsidian mining and Room Ranking may open
// any PaldEarn task block when AdsGram would show their own block's cached "done" (AdsGram refreshes a block at most
// every 2 minutes). So a callback goes to the area where THIS player armed THIS block most recently (every area
// re-arms when its card opens). With no armed step anywhere it falls back to the block's own area, exactly as before.
require dirname(__DIR__).'/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

try {
 if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){header('Allow: GET');throw new RuntimeException('GET required',405);}
 if(strlen($_SERVER['QUERY_STRING']??'')>4096)throw new DomainException('Request too large');
 \PaldEarn\Schema::ensure();
 $block=(string)($_GET['block_id']??'');
 // Every PaldEarn task block shares one key scheme (HMAC of the postback secret and the block ID); the secret is
 // checked before anything is looked up for the player.
 $known=preg_match('/^task-[1-9][0-9]{0,11}$/D',$block)&&(\PaldEarn\PartnerTaskService::isBlock($block)
  ||in_array($block,\PaldEarn\ObsidianService::policy()['task_block_ids']??[],true)||in_array($block,\PaldEarn\RoomService::config()['key_task_blocks']??[],true)
  ||\PaldEarn\ObsidianService::isTaskBlock($block)||\PaldEarn\RoomService::isKeyTaskBlock($block));
 $secret=$known?\PaldEarn\PartnerTaskService::secret($block):'';
 if($secret===''||!is_string($_GET['secret']??null)||!hash_equals($secret,$_GET['secret']))throw new RuntimeException('Unauthorized',403);
 $tg=(string)($_GET['userid']??'');
 $user=preg_match('/^[1-9][0-9]{0,18}$/D',$tg)?\PaldEarn\DB::one('SELECT id FROM pe_users WHERE tg_id=?',[$tg]):null;
 if($user&&!\PaldEarn\PartnerTaskService::claimCallback((int)$user['id'],$block)){
  echo '{"ok":true,"matched":false,"reason":"duplicate_callback"}';
  exit;
 }
 try{
  $owner=\PaldEarn\PartnerTaskService::owner($block,$tg);
  $result=match($owner){
   'mining'=>\PaldEarn\ObsidianService::rewardCallback($_GET),
   'room'=>\PaldEarn\RoomService::keyTaskCallback($_GET),
   'partner'=>\PaldEarn\PartnerTaskService::callback($_GET),
   default=>['status'=>200,'ok'=>true,'matched'=>false,'reason'=>'unknown_block'],
  };
  if((int)($result['status']??200)>=500&&$user)\PaldEarn\PartnerTaskService::releaseCallback((int)$user['id'],$block);
 }catch(Throwable $e){if($user)\PaldEarn\PartnerTaskService::releaseCallback((int)$user['id'],$block);throw $e;}
 http_response_code((int)$result['status']);unset($result['status']);
 echo json_encode($result);
} catch(Throwable $e) {
 $code=in_array($e->getCode(),[403,405],true)?$e->getCode():($e instanceof DomainException?400:500);
 if($code===500)error_log('Pald partner task callback: '.$e->getMessage());
 http_response_code($code);
 echo '{"ok":false}';
}
