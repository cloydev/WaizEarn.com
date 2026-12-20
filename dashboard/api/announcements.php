<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__).'/auth.php';require dirname(__DIR__).'/services/AnnouncementManagementService.php';
try{
 $method=strtoupper((string)($_SERVER['REQUEST_METHOD']??'GET'));if($method==='GET')dashJson(['success'=>true,'data'=>AnnouncementManagementService::snapshot()]);
 $input=$_POST?:dashInput();dashRequireCsrf($input);$action=(string)($input['action']??'');
 if($action==='campaign_create')dashJson(AnnouncementManagementService::createCampaign($input,$_FILES));
 // Live figures the composer's generated images are drawn from (Keys podium,
 // today's exam roster). Read-only, so it runs before the bot slug is resolved.
 if($action==='compose_snapshot')dashJson(AnnouncementManagementService::composeSnapshot());
 // Every destination action names the bot it applies to; an unknown or missing
 // slug resolves to this app's own bot rather than silently spanning bots.
 $bot=AnnouncementManagementService::botSlug((string)($input['bot']??''));
 if($action==='destination_add')dashJson(AnnouncementManagementService::addDestination(trim((string)($input['chat']??'')),$bot));
 if($action==='destination_check')dashJson(AnnouncementManagementService::checkDestination((int)($input['chat_id']??0),$bot));
 if($action==='destination_cleanup')dashJson(setBotBroadcastAutoClean((int)($input['chat_id']??0),!empty($input['enabled']),$bot));
 if($action==='destination_link_guard')dashJson(setBotBroadcastLinkGuard((int)($input['chat_id']??0),!empty($input['enabled']),$bot));
 if($action==='bot_sync')dashJson(AnnouncementManagementService::syncBot($bot));
 if($action==='scheduler_run'){$run=processTelegramScheduledAnnouncements(5);dashJson(['success'=>true,'processed'=>(int)($run['processed']??0),'message'=>'Scheduler pass complete: '.(int)($run['processed']??0).' announcement(s) handled.']);}
 if($action==='schedule_save')dashJson(AnnouncementManagementService::saveSchedule($input,$_FILES));
 // A published post is still reachable: pin, edit, delete or copy it into more
 // destinations (shared/bot-posts.php). Telegram allows all of it; the
 // dashboard simply never kept the message ids until 2026-09-23.
 if($action==='post_deliveries'){require_once dirname(__DIR__,2).'/shared/bot-posts.php';dashJson(['success'=>true,'deliveries'=>waizPostDeliveries((int)($input['id']??0))]);}
 if($action==='post_action'){
   require_once dirname(__DIR__,2).'/shared/bot-posts.php';
   $opts=['chat_ids'=>json_decode((string)($input['chat_ids']??'[]'),true)?:[],'into'=>json_decode((string)($input['into']??'[]'),true)?:[],
          'title'=>(string)($input['title']??''),'body'=>(string)($input['body']??''),'silent'=>!empty($input['silent'])];
   dashJson(waizPostAct((int)($input['id']??0),(string)($input['post_action']??''),$opts));
 }
 if($action==='schedule_cancel')dashJson(cancelTelegramAnnouncement((int)($input['id']??0)));
 if($action==='schedule_delete')dashJson(deleteTelegramAnnouncement((int)($input['id']??0)));
 if($action==='redeem_receipt_save')dashJson(AnnouncementManagementService::saveRedeemReceipts($input));
 // The snapshot never carried these (it returned []), so the receipts modal
 // always opened blank. Read on demand when the modal opens.
 if($action==='redeem_receipt_get')dashJson(['success'=>true,'settings'=>telegramRedeemReceiptSettings()]);
 if($action==='popup_toggle'){$popup=getAnnouncement();$result=saveAnnouncement(!empty($input['enabled']),(string)($popup['title']??''),$popup['layout_mobile']??[],$popup['layout_desktop']??[]);dashJson($result,!empty($result['success'])?200:422);}
 throw new DomainException('Unknown announcement action.');
}catch(DomainException $e){dashJson(['success'=>false,'message'=>$e->getMessage()],422);}catch(Throwable $e){error_log('Announcement management API: '.$e->getMessage());dashJson(['success'=>false,'message'=>'The announcement action failed safely.'],500);}
