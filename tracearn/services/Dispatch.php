<?php
declare(strict_types=1);
namespace Tracearn;
use DomainException;
final class Dispatch {
    private static function tiles(): string {
        $a=str_split('11112222');shuffle($a);return implode('',$a);
    }
    public static function view(int $uid):array {
        return DB::transaction(static function()use($uid){
            DB::user($uid,true);
            $d=DB::one('SELECT *,play_day=CURDATE() today FROM tr_dispatch WHERE user_id=? FOR UPDATE',[$uid]);
            if(!$d||!$d['today']){
                DB::query("INSERT INTO tr_dispatch(user_id,tiles,play_day) VALUES(?,?,CURDATE())
                    ON DUPLICATE KEY UPDATE tiles=VALUES(tiles),play_day=CURDATE(),deliveries=0,revision=revision+1",[$uid,self::tiles()]);
                $d=DB::one('SELECT * FROM tr_dispatch WHERE user_id=?',[$uid]);
            }
            return ['tiles'=>$d['tiles'],'revision'=>(int)$d['revision'],'sent'=>(int)$d['deliveries'],'tickets'=>(int)$d['tickets'],'chests'=>(int)$d['chests']];
        });
    }
    public static function play(int $uid,array $in): array {
        return DB::transaction(static function()use($uid,$in){
            $u=DB::user($uid,true);$opt=Settings::all();
            if($u['status']!=='active'||$opt['paused']||!$opt['dispatch'])throw new DomainException('Dispatch is paused.');
            $d=self::view($uid);
            if($d['revision']!==($in['revision']??null))throw new DomainException('Board changed. Try the new board.');
            if($in['action']==='chest'){
                if($d['tickets']<100)throw new DomainException('Collect 100 tickets first.');
                DB::query('UPDATE tr_dispatch SET tickets=tickets-100,chests=chests+1,revision=revision+1 WHERE user_id=?',[$uid]);
                EconomyService::change($uid,800,'ticket_vault',"vault-$uid-".$d['chests']);
                return ['message'=>'+800 Points · Vault opened'];
            }
            $a=$in['a']??null;$b=$in['b']??null;$t=$d['tiles'];
            if($d['sent']>=4||!is_int($a)||!is_int($b)||$a===$b||!isset($t[$a],$t[$b])||min($a,$b)<0||$t[$a]==='0'||$t[$a]!==$t[$b])
                throw new DomainException('Choose two matching seals.');
            $delivery=(int)($t[$a]>='3');
            $t[$b]=$delivery?'0':(string)((int)$t[$a]+2);$t[$a]='0';
            if($t==='00000000'&&$d['sent']<3)$t=self::tiles();
            DB::query('UPDATE tr_dispatch SET tiles=?,deliveries=deliveries+?,tickets=tickets+?,revision=revision+1 WHERE user_id=?',
                [$t,$delivery,$delivery*5,$uid]);
            return ['message'=>$delivery?'Delivered · +5 tickets':''];
        });
    }
}
require_once __DIR__.'/Sponsor.php';
