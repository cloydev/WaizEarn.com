<?php
declare(strict_types=1);
namespace Tracearn;
use DomainException;

final class Sponsor {
    const KEYS=['monetag'=>'MONETAG','video'=>'ADSGRAM','task'=>'ADSGRAM_TASK'];
    public static function config(string $name):?array {
        if(!isset(self::KEYS[$name]))return null;
        $prefix='TRACEARN_'.self::KEYS[$name];
        $secret=getenv($prefix.'_SECRET')?:'';
        $block=getenv($prefix.'_BLOCK')?:'';
        if(strlen($secret)<32||!preg_match($name==='task'?'/^task-[0-9]+$/D':'/^[0-9]+$/D',$block))return null;
        return ['block'=>$block,'secret'=>$secret];
    }
    public static function view(int $uid): array {
        $data=DB::one("SELECT COUNT(CASE WHEN placement<>'task' THEN 1 END) videos,
            COUNT(CASE WHEN credited_at>=CURDATE() THEN 1 END) today FROM tr_sponsor_sessions
            WHERE user_id=? AND credited_at IS NOT NULL",[$uid]);
        $blocks=[];
        if(DB::hosted()&&Settings::get('sponsors')&&DB::user($uid)['telegram_id']){
            foreach(self::KEYS as $name=>$key){
                $c=self::config($name);
                if($c)$blocks[$name]=$c['block'];
            }
        }
        return ['videos'=>(int)$data['videos'],'today'=>(int)$data['today'],'blocks'=>(object)$blocks];
    }
    public static function start(int $uid,array $in):array {
        return DB::transaction(static function()use($uid,$in){
            $u=DB::user($uid,true);$place=(string)($in['placement']??'');
            $data=self::view($uid);
            if($u['status']!=='active'||Settings::get('paused')||!isset($data['blocks']->$place)||$data['today']>=10)
                throw new DomainException('No bonus is available right now.');
            $last=DB::one("SELECT id,placement,credited_at,TIMESTAMPDIFF(SECOND,started_at,NOW()) age FROM tr_sponsor_sessions
                WHERE user_id=? ORDER BY started_at DESC LIMIT 1",[$uid]);
            if($last&&$last['age']<60)throw new DomainException('Wait a minute between attempts.');
            if($place!=='monetag'&&DB::one("SELECT id FROM tr_sponsor_sessions WHERE user_id=? AND placement=? AND started_at>=CURDATE()",[$uid,$place]))
                throw new DomainException('One AdsGram attempt per placement each day.');
            $id=bin2hex(random_bytes(16));
            DB::query("INSERT INTO tr_sponsor_sessions(id,user_id,placement,started_at) VALUES(?,?,?,NOW())",[$id,$uid,$place]);
            return ['receipt'=>$id];
        });
    }
    // Only the HTTPS callback calls this method. A client SDK promise cannot grant Points.
    public static function callback(array $args):bool {
        $name=(string)($args['placement']??'');
        $c=self::config($name);
        if(!$c||!hash_equals($c['secret'],(string)($args['secret']??''))||$c['block']!==($args['block']??'')||
            !preg_match('/^[1-9][0-9]{0,17}$/D',(string)($args['tg']??'')))return false;
        if($name==='monetag'&&(($args['reward']??'')!=='valued'||($args['event']??'')!=='impression'||
            !preg_match('/^[a-f0-9]{32}$/D',(string)($args['ymid']??''))))return false;
        return DB::transaction(static function()use($name,$args){
            $u=DB::one("SELECT id,status FROM tr_users WHERE telegram_id=? FOR UPDATE",[$args['tg']]);
            if(!$u||$u['status']!=='active'||Settings::get('paused')||!Settings::get('sponsors'))return false;
            $id=(int)$u['id'];
            $values=[$id,$name];$filter='';if($name==='monetag'){$filter=' AND id=?';$values[]=$args['ymid'];}
            $row=DB::one("SELECT * FROM tr_sponsor_sessions WHERE user_id=? AND placement=? AND started_at>=CURDATE()
                AND started_at>=DATE_SUB(NOW(),INTERVAL 10 MINUTE) $filter ORDER BY started_at DESC LIMIT 1 FOR UPDATE",$values);
            if(!$row)return false;
            if($row['credited_at'])return true;
            $data=self::view($id);
            if($data['today']>=10)return false;
            $amt=$name!=='task'&&$data['videos']>=1000?11:10;
            DB::query("UPDATE tr_sponsor_sessions SET amount=?,credited_at=NOW() WHERE id=?",[$amt,$row['id']]);
            EconomyService::change($id,$amt,$name==='task'?'bonus_task':'sponsor_video','sponsor-'.$row['id']);
            return true;
        });
    }
}
