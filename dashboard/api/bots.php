<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/auth.php';
require dirname(__DIR__).'/services/BotManagementService.php';

$input=($_SERVER['REQUEST_METHOD']??'GET')==='POST'?dashInput():$_GET;
$app=(string)($input['app']??'waizearn');
if(!in_array($app,['waizearn','paldearn'],true))dashJson(['success'=>false,'message'=>'Unknown application.'],422);
try{
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        dashRequireCsrf($input);$action=(string)($input['action']??'');
        if($action==='create'){
            if($app==='waizearn'){
                require_once dirname(__DIR__,2).'/telegram_user_notifications.php';
                require_once dirname(__DIR__,2).'/learnify/bot_functions.php';
                $buttons=waizTelegramSubscriberButtonsFromInput(isset($input['buttons'])?['buttons_json'=>$input['buttons']]:$input);
                $result=waizCreateTelegramUserBroadcast(['bot'=>'learnify','title'=>$input['title']??'','message'=>$input['message']??'','scheduled_at'=>$input['scheduled_at']??'','buttons'=>$buttons,'button_columns'=>$input['button_columns']??1,'media_items'=>[]]);
                if(!empty($result['success'])&&empty($input['scheduled_at'])){waizProcessTelegramUserBroadcasts(1,(int)$result['id']);$delivery=waizProcessTelegramUserNotifications(80,'broadcast_'.(int)$result['id']);waizDrainAfterResponse('broadcast_'.(int)$result['id']);$result['delivered_now']=(int)($delivery['sent']??0);}
            }else{$result=BotManagementService::createPald($input);if(!empty($result['success'])&&empty($input['scheduled_at']))$result=array_merge($result,BotManagementService::drainPaldBroadcasts(15.0,(int)$result['id'],1500));}
            dashJson($result,!empty($result['success'])?200:422);
        }
        if($action==='process'){
            if($app==='waizearn'){require_once dirname(__DIR__,2).'/telegram_user_notifications.php';waizProcessTelegramUserBroadcasts(3);$result=waizProcessTelegramUserNotifications(100);}else{$result=BotManagementService::drainPaldBroadcasts(20.0,isset($input['id'])?(int)$input['id']:null,3000);}
            dashJson($result);
        }
        dashJson(['success'=>false,'message'=>'Unknown action.'],422);
    }
    $metrics=$app==='waizearn'?BotManagementService::waizMetrics():BotManagementService::paldMetrics();
    $history=$app==='waizearn'?BotManagementService::waizHistory():BotManagementService::paldHistory();
    dashJson(['success'=>true,'metrics'=>$metrics,'history'=>$history]);
}catch(InvalidArgumentException $e){dashJson(['success'=>false,'message'=>$e->getMessage()],422);}
catch(Throwable $e){error_log('Bot dashboard API: '.$e->getMessage());dashJson(['success'=>false,'message'=>'The bot operation could not be completed safely.'],500);}
