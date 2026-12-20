<?php
declare(strict_types=1);
use Tracearn\{DB,District,Player};
require_once __DIR__.'/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
DB::usePlayers();
$local=waizLocalDemoRequest();
if((!$local&&!DB::hosted())||($_SERVER['REQUEST_METHOD']??'')!=='POST'||($_SERVER['HTTP_X_TRACEARN_PLAYER']??'')!=='1'||
   ($_SERVER['HTTP_SEC_FETCH_SITE']??'same-origin')!=='same-origin'){
    http_response_code(403);echo '{"error":"Open Tracearn from its Telegram Mini App."}';exit;
}
try{
    $in=json_decode(file_get_contents('php://input',false,null,0,16384),true,12,JSON_THROW_ON_ERROR);
    $path=rtrim(dirname($_SERVER['SCRIPT_NAME']),'/').'/';
    $https=!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off';
    $policy=$https?'None':'Lax';
    session_name('TracearnPlayer');
    session_start(['cookie_httponly'=>true,'use_strict_mode'=>true,'cookie_samesite'=>$policy,'cookie_secure'=>$https,'cookie_path'=>$path]);
    $state=($in['action']??'')==='state';
    if(!$state&&(!isset($_SESSION['token'])||!hash_equals($_SESSION['token'],(string)($in['token']??''))))
        throw new DomainException('Reload the game to resume.');
    if($state&&(!isset($_SESSION['uid'])||isset($in['launch']))){
        $tg=null;
        if(!empty($in['launch'])){
            [$tg,$ref]=Player::telegram($in['launch'],getenv('TRACEARN_BOT_TOKEN')?:'');
            $identity='telegram:'.$tg;
        }elseif($local){
            $guest=$_COOKIE['TracearnDevice']??'';
            if(!preg_match('/^[a-f0-9]{64}$/D',$guest))$guest=bin2hex(random_bytes(32));
            setcookie('TracearnDevice',$guest,['expires'=>time()+31536000,'path'=>$path,'httponly'=>true,'secure'=>$https,'samesite'=>'Lax']);
            $identity='device:'.$guest;$ref=(string)($in['invite']??'');
        }else throw new DomainException('Open Tracearn in Telegram.');
        $id=Player::login($identity,$tg,$ref);
        if(($_SESSION['uid']??null)!==$id){
            session_regenerate_id(true);$_SESSION=['uid'=>$id,'token'=>bin2hex(random_bytes(24))];
        }
    }
    $token=$_SESSION['token'];$uid=$_SESSION['uid'];session_write_close();
    $reply=Player::run($uid,$in);
    echo json_encode($reply+['token'=>$token,'state'=>District::state($uid)+Player::extra($uid)],JSON_THROW_ON_ERROR);
}catch(DomainException $e){http_response_code(422);echo json_encode(['error'=>$e->getMessage()]);}
catch(Throwable $e){error_log('Tracearn player: '.get_class($e).' '.$e->getCode());http_response_code(503);echo '{"error":"Could not sync progress. Please retry."}';}
