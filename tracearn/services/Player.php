<?php
declare(strict_types=1);
namespace Tracearn;
use DomainException;
final class Player {
    public static function telegram(string $raw,string $bot): array {
        $data=[];
        foreach(explode('&',$raw) as $pair){
            [$k,$v]=array_pad(explode('=',$pair,2),2,'');
            $k=urldecode($k);
            if(!preg_match('/^[a-z_0-9]+$/D',$k)||isset($data[$k]))throw new DomainException('Invalid launch.');
            $data[$k]=urldecode($v);
        }
        $hash=$data['hash']??'';unset($data['hash']);ksort($data,SORT_STRING);
        $lines=[];foreach($data as $k=>$v)$lines[]=$k.'='.$v;
        $expected=hash_hmac('sha256',implode("\n",$lines),hash_hmac('sha256',$bot,'WebAppData',true));
        $age=time()-(int)($data['auth_date']??0);
        $user=json_decode($data['user']??'',true);
        if(!$bot||!hash_equals($expected,$hash)||$age>600||$age< -30||!is_int($user['id']??null)||$user['id']<=0)
            throw new DomainException('Reopen the game in Telegram to verify your account.');
        return [$user['id'],$data['start_param']??''];
    }
    public static function login(string $identity,?int $tg,string $invite): int {
        if(!DB::players())throw new DomainException('Player database required.');
        return DB::transaction(static function()use($identity,$tg,$invite){
            $key=hash('sha256',$identity);
            $old=DB::one('SELECT user_id FROM tr_identity WHERE identity_hash=?',[$key]);
            if($old)return (int)$old['user_id'];
            $by=preg_match('/^[a-f0-9]{16}$/D',$invite)?DB::one("SELECT u.id FROM tr_identity i JOIN tr_users u ON i.user_id=u.id WHERE i.invite=? AND u.status='active' AND u.is_dummy=0",[$invite]):null;
            $tag=bin2hex(random_bytes(5));
            DB::query("INSERT INTO tr_users(display_name,username,demo_slot,telegram_id,referrer_id) VALUES(?,?,?,?,?)",
                ['Detective '.strtoupper(substr($tag,0,4)),'sleuth_'.$tag,bin2hex(random_bytes(10)),$tg,$by['id']??null]);
            $id=(int)DB::connection()->lastInsertId();
            DB::query('INSERT INTO tr_identity(user_id,identity_hash,invite) VALUES(?,?,?)',[$id,$key,bin2hex(random_bytes(8))]);
            return $id;
        });
    }
    public static function extra(int $id): array {
        $code=DB::one('SELECT invite FROM tr_identity WHERE user_id=?',[$id])['invite'];
        $bot=getenv('TRACEARN_BOT_USERNAME')?:'';
        $passes=DB::one("SELECT COUNT(*) n,MAX(id) latest FROM tr_demo_orders WHERE user_id=? AND status='approved'",[$id]);
        return ['passes'=>$passes,'link'=>DB::hosted()?(preg_match('/^[a-zA-Z0-9_]{4,29}bot$/iD',$bot)?"https://t.me/$bot?startapp=$code":''):'?invite='.$code,
            'telegram'=>DB::user($id)['telegram_id']!==null,'dispatch'=>Dispatch::view($id),'sponsors'=>Sponsor::view($id)];
    }
    public static function run(int $uid,array $in): array {
        $op=$in['action']??'';
        if($op==='state')return [];
        if(in_array($op,['previewStart','previewClaim'],true))throw new DomainException('Preview is only for test profiles.');
        if($op==='history')return ['rows'=>District::history($uid,(int)($in['offset']??0))];
        if(in_array($op,['merge','chest'],true))return Dispatch::play($uid,$in);
        if($op==='sponsor')return Sponsor::start($uid,$in);
        return District::play($uid,$in);
    }
}
