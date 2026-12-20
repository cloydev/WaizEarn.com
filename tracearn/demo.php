<?php
declare(strict_types=1);
use Tracearn\District;

require_once __DIR__.'/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
if(!waizLocalDemoRequest() || ($_SERVER['REQUEST_METHOD']??'')!=='POST' ||
   ($_SERVER['HTTP_X_TRACEARN_DEMO']??'')!=='1'||($_SERVER['HTTP_SEC_FETCH_SITE']??'same-origin')!=='same-origin'){
    http_response_code(403);echo '{"error":"Open the local Demo Center."}';exit;
}
try{
    $in=json_decode(file_get_contents('php://input',false,null,0,4096),true,12,JSON_THROW_ON_ERROR);
    session_name('TracearnDistrictDemo');
    session_start(['cookie_httponly'=>true,'use_strict_mode'=>true,'cookie_samesite'=>'Strict','cookie_path'=>dirname($_SERVER['SCRIPT_NAME']).'/']);
    $_SESSION['key']??=bin2hex(random_bytes(24));
    $token=$_SESSION['key'];
    session_write_close();
    $uid=District::player((string)($in['slot']??'default'));
    $reply=[];
    if(($in['action']??'')!=='state'){
        if(!hash_equals($token,(string)($in['token']??'')))throw new DomainException('Reopen your demo session.');
        if($in['action']==='history')$reply=['rows'=>District::history($uid,(int)($in['offset']??0))];
        else $reply=District::play($uid,$in);
    }
    echo json_encode($reply+['token'=>$token,'state'=>District::state($uid)],JSON_THROW_ON_ERROR);
}catch(DomainException $e){http_response_code(422);echo json_encode(['error'=>$e->getMessage()]);}
catch(Throwable $e){error_log('Tracearn demo: '.$e->getMessage());http_response_code(503);echo '{"error":"Demo unavailable. Check Demo Center diagnostics."}';}
