<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/auth.php';
require dirname(__DIR__).'/services/CompanyUserAdminService.php';

try {
    $method=strtoupper((string)($_SERVER['REQUEST_METHOD']??'GET'));
    if($method==='GET'){
        dashJson(['success'=>true,'data'=>CompanyUserAdminService::account((string)($_GET['app']??''),(int)($_GET['user_id']??0))]);
    }
    $input=dashInput();
    dashRequireCsrf($input);
    $action=(string)($input['action']??'');
    if($action==='approved_withdrawal')$result=CompanyUserAdminService::approvedWithdrawal((string)($input['app']??''),(int)($input['user_id']??0),(string)($input['source']??''),(float)($input['amount']??0),(string)($input['method']??''));
    elseif($action==='save_auto_withdrawal')$result=CompanyUserAdminService::saveSchedule((string)($input['app']??''),(int)($input['user_id']??0),$input);
    elseif($action==='run_auto_withdrawals')$result=['success'=>true,'message'=>'Due schedules checked.']+CompanyUserAdminService::runDueSchedules();
    else throw new DomainException('Unknown action.');
    dashJson(['success'=>true,'message'=>$result['message'],'data'=>$result]);
} catch(DomainException $e){
    dashJson(['success'=>false,'message'=>$e->getMessage()],422);
} catch(Throwable $e){
    error_log('Company user admin API: '.$e->getMessage());
    dashJson(['success'=>false,'message'=>'The administrative action failed safely.'],500);
}
