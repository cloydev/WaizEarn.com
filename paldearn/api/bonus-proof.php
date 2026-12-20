<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
use PaldEarn\{DB,Schema,IdentityService,CampaignService};
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
try {
 if(($_SERVER['REQUEST_METHOD']??'')!=='POST')throw new RuntimeException('POST required.',405);
 Schema::ensure();$uid=IdentityService::requireUser();DB::rate('bonus-proof:'.$uid,10);
 if((int)($_SERVER['CONTENT_LENGTH']??0)>27*1048576||empty($_FILES['proof']))throw new DomainException('Choose a screenshot under 10 MB or recording under 25 MB.');
 echo DB::json(['ok'=>true,'data'=>CampaignService::submit($uid,(int)($_POST['bonus_id']??0),$_FILES['proof'])]);
}catch(Throwable $e){$status=$e instanceof DomainException?409:(in_array($e->getCode(),[401,403,405,429],true)?$e->getCode():500);http_response_code($status);if($status===500)error_log('Paldearn proof: '.$e->getMessage());echo json_encode(['ok'=>false,'error'=>['message'=>$status===500?'Proof upload could not finish. Please retry.':$e->getMessage()]]);}
