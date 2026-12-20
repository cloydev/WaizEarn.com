<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__).'/auth.php';require_once dirname(__DIR__,2).'/telegram_user_notifications.php';
// waizSaveReminderSettings() validates reminder_bot against waizBotRegistry(),
// which this endpoint never loaded — every save answered "Choose a configured
// bot." (found 2026-09-22 by the Automatic updates UI test).
require_once dirname(__DIR__,2).'/learnify/protected/config.local.php';require_once dirname(__DIR__,2).'/learnify/bot_functions.php';
if(!dashAuthenticated())dashJson(['success'=>false,'message'=>'Authentication required.'],401);
if(($_SERVER['REQUEST_METHOD']??'GET')==='GET')dashJson(['success'=>true,'settings'=>waizReminderSettings()]);
$in=dashInput();dashRequireCsrf($in);try{
    if(isset($_FILES['image'])&&is_array($_FILES['image'])&&(int)($_FILES['image']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){$up=saveAnnouncementMediaUpload($_FILES['image']);if(empty($up['success']))throw new InvalidArgumentException((string)($up['message']??'The image could not be uploaded.'));if(($up['kind']??'')!=='image')throw new InvalidArgumentException('Automatic-update media must be an image.');$in['auto_image_url']=rtrim(defined('WAIZ_PUBLIC_ORIGIN')?WAIZ_PUBLIC_ORIGIN:'https://waizearn.com','/').'/'.ltrim((string)$up['url'],'/');}
    dashJson(['success'=>true,'settings'=>waizSaveReminderSettings($in),'message'=>'Automatic reminder schedule saved.']);
}catch(InvalidArgumentException $e){dashJson(['success'=>false,'message'=>$e->getMessage()],422);}catch(Throwable $e){error_log('Reminder settings: '.$e->getMessage());dashJson(['success'=>false,'message'=>'Reminder settings could not be saved.'],500);}
