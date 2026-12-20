<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__).'/auth.php';require dirname(__DIR__).'/services/BotManagementService.php';
try{
 $input=dashInput();dashRequireCsrf($input);
 $app=(string)($input['app']??'');$id=(int)($input['id']??0);$action=(string)($input['action']??'');
 // Learnify tickets live in the MAIN database behind their own helpers, not the
 // shared companyFeedback* tables. They used to be handled only by the retired
 // console, which is why the unified inbox linked out to it; now they answer here.
 if($app==='waizearn'){
  if($action==='reply')dashJson(supportAdminReply($id,null,(string)($input['message']??'')));
  if($action==='status')dashJson(supportAdminUpdateStatus($id,(string)($input['status']??'')));
  throw new DomainException('Unknown support action.');
 }
 if($app==='paldearn'){$db=BotManagementService::paldDb();$prefix='pe';$name='PaldEarn';}
 elseif($app==='hearnify'){$db=getHearnifyDB();$prefix='hf';$name='Hearnify';}
 else throw new DomainException('Choose a valid application.');
 if($action==='reply')dashJson(companyFeedbackAdminReply($db,$prefix,$name,$id,(string)($input['message']??'')));
 if($action==='status')dashJson(companyFeedbackAdminStatus($db,$prefix,$name,$id,(string)($input['status']??'')));
 throw new DomainException('Unknown support action.');
}catch(DomainException $e){dashJson(['success'=>false,'message'=>$e->getMessage()],422);}catch(Throwable $e){error_log('Support API: '.$e->getMessage());dashJson(['success'=>false,'message'=>'Support action failed safely.'],500);}
