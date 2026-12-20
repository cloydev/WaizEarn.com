<?php
declare(strict_types=1);
namespace Tracearn;
use DomainException;
// Re-evaluate the board instead of accepting a client win flag. A valid replay
// demonstrates a solution, not proof of personhood or eligibility for a payout.
final class CaseRules {
    public static function issue(int $uid,int $case,string $ref,array $cal):int {
        $v=min(3,District::progress($uid,$cal)['wins'][$case]??0);
        DB::query("INSERT INTO tr_challenges(user_id,ref,variant) VALUES(?,?,?) ON DUPLICATE KEY UPDATE ref=VALUES(ref),variant=VALUES(variant)",[$uid,$ref,$v]);
        return $v;
    }
    public static function check(int $uid,string $ref,int $case,mixed $moves): void {
        $c=DB::one("SELECT c.variant,TIMESTAMPDIFF(SECOND,r.started_at,NOW()) elapsed FROM tr_challenges c
            JOIN tr_demo_runs r ON r.ref=c.ref WHERE c.user_id=? AND c.ref=?",[$uid,$ref]);
        if(!$c||$c['elapsed']>3600)throw new DomainException('This attempt expired. Open the case again.');
        if(!is_array($moves)||!self::valid($case,(int)$c['variant'],$moves))throw new DomainException('The solution did not match this board.');
    }
    public static function valid(int $case,int $v,array $moves): bool {
        if(!array_is_list($moves)||$v<0||$v>3)return false;
        if($case===0){
            if(count($moves)!==9)return false;
            foreach($moves as $d)if(!is_int($d)||$d<0||$d>3)return false;
            $i=0;$entry=3;
            for($n=0;$n<9&&$i>=0&&$i<9;$n++){
                $a=(3+$moves[$i])%4;$b=((in_array($i,[2,3,5,6],true)?2:1)+$moves[$i])%4;
                if($entry!==$a&&$entry!==$b)return false;
                $d=$entry===$a?$b:$a;
                if($i===8&&$d===1)return true;
                if(($d===1&&$i%3===2)||($d===3&&$i%3===0))return false;
                $i+=[-3,1,3,-1][$d];$entry=($d+2)%4;
            }
            return false;
        }
        if($case===1)return $moves===[[1,2,0],[2,0,1],[1,0,2],[2,1,0]][$v];
        if($case===2)return $moves===[[0,2,1,1,0,2,0],[1,2,0,2,0,1,2],[2,0,1,0,2,1,0],[1,0,2,0,1,2,1]][$v];
        if($case===3)return $moves===[[0,2,1],[2,1,0],[0,1,2],[2,0,1]][$v];
        if(count($moves)!==3)return false;
        if($case===4){
            foreach([[0,100,255],[40,180,335],[310,55,195],[355,155,275]][$v] as $i=>$target){
                $a=$moves[$i];
                if(!is_numeric($a)||!is_finite((float)$a)||$a<0||$a>=360||abs(fmod($a-$target+540,360)-180)>[42,36,31][$i]+0.00001)return false;
            }
            return true;
        }
        if($case!==5&&$case!==6)return false;
        $spots=$case===5?[[86,119],[274,205],[145,337]]:[[74,95],[281,185],[231,342]];
        foreach($moves as $i=>$xy){
            if(!is_array($xy)||!is_numeric($xy[0]??null)||!is_numeric($xy[1]??null)||
                hypot($xy[0]-$spots[$i][0],$xy[1]-$spots[$i][1])>($case===5?44.001:41.001))return false;
        }
        return true;
    }
}
