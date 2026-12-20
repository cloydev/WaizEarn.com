<?php
declare(strict_types=1);
namespace Tracearn;
use DomainException;

// Separate player and demo schemas. Amounts are virtual Points.
final class Express {
    public const SPLIT=[25,18,14,11,9,7,6,5,3,2];
    public static function period(): array {
        $r=DB::one("SELECT TIMESTAMP(CURDATE(),MAKETIME(3*FLOOR(HOUR(NOW())/3),0,0)) start,
             10800-MOD(TIME_TO_SEC(CURTIME()),10800) remaining");
        return [$r['start'],(int)$r['remaining']];
    }
    public static function shares(int $pool): array {
        if($pool<0||$pool>1000)throw new DomainException('Pool outside the demo limit.');
        return array_map(static fn(int $n)=>intdiv($pool*$n,100),self::SPLIT);
    }
    private static function board(int $number=0,int $last=-1): string {
        do{$target=random_int(0,4);}while($target===$last);
        $pieces=[$target,$target,$target];
        while(count($pieces)<[9,12,16][$number]){
            $icon=random_int(0,4);
            if($icon!==$target)$pieces[]=$icon;
        }
        shuffle($pieces);
        return $target.implode('',$pieces);
    }
    private static function leaders(string $start): array {
        return DB::all("SELECT e.user_id,u.username,e.score,e.cleared FROM tr_express_entries e
            JOIN tr_users u ON e.user_id=u.id WHERE e.starts_at=? AND e.score>0 AND u.status='active'
            AND u.is_dummy=0 AND u.demo_slot IS NOT NULL ORDER BY e.score DESC,e.scored_at,e.user_id LIMIT 10",[$start]);
    }
    // Settle under one round lock. Reopening after a break also catches up missed windows.
    public static function settle(): void {
        [$now]=self::period();
        foreach(DB::all("SELECT starts_at FROM tr_express_rounds WHERE closed_at IS NULL AND starts_at<? ORDER BY starts_at LIMIT 16",[$now]) as $row){
            DB::transaction(static function()use($row){
                $start=$row['starts_at'];
                $round=DB::one('SELECT * FROM tr_express_rounds WHERE starts_at=? FOR UPDATE',[$start]);
                if(!$round||$round['closed_at']!==null)return;
                $shares=self::shares((int)$round['pool']);$spent=0;
                foreach(self::leaders($start) as $i=>$winner){
                    $uid=(int)$winner['user_id'];$award=$shares[$i];$place=$i+1;
                    $ref='express-'.str_replace(['-',':',' '],'',$start).'-'.$place;
                    if($award>0)EconomyService::change($uid,$award,'night_express',$ref);
                    DB::query('UPDATE tr_express_entries SET place_no=?,award=? WHERE starts_at=? AND user_id=?',[$place,$award,$start,$uid]);
                    NotificationService::send($uid,$ref,'Night Express · #'.$place,$start.' Manila · '.$winner['score'].' score · +'.$award.' Points.');
                    $spent+=$award;
                }
                if($spent>$round['pool'])throw new DomainException('Check round allocation.');
                DB::query('UPDATE tr_express_rounds SET closed_at=NOW(),awarded=? WHERE starts_at=?',[$spent,$start]);
            });
        }
    }
    public static function overview(): array {
        [$start,$remain]=self::period();
        $pool=(int)(DB::one('SELECT pool FROM tr_express_rounds WHERE starts_at=?',[$start])['pool']??Settings::get('express_pool')??0);
        $leaders=self::leaders($start);
        return ['start'=>$start,'remaining'=>$remain,'pool'=>$pool,'shares'=>self::shares($pool),
            'count'=>(int)DB::one('SELECT COUNT(*) n FROM tr_express_entries WHERE starts_at=?',[$start])['n'],
            'leaders'=>array_map(static fn($p)=>['name'=>$p['username'],'score'=>(int)$p['score']],$leaders)];
    }
    private static function previewRef(int $id,string $start): string {
        return 'preview-'.$id.'-'.substr($start,0,10);
    }
    public static function view(int $uid): array {
        $out=self::overview();$start=$out['start'];
        $out['entry']=DB::one('SELECT board,picks,cleared,score FROM tr_express_entries WHERE starts_at=? AND user_id=?',[$start,$uid]);
        $out['last']=DB::one('SELECT e.starts_at,e.place_no,e.award,e.score FROM tr_express_entries e
            JOIN tr_express_rounds r ON r.starts_at=e.starts_at WHERE e.user_id=? AND r.closed_at IS NOT NULL ORDER BY e.starts_at DESC LIMIT 1',[$uid]);
        $out['previewDone']=DB::one('SELECT id FROM tr_point_ledger WHERE reference=?',[self::previewRef($uid,$start)])!==null;
        return $out;
    }
    // Every pick addresses one board in one period. A repeated tap cannot score twice.
    public static function action(int $uid,array $in): array {
        return DB::transaction(static function()use($uid,$in){
            [$start]=self::period();
            if(($in['period']??'')!==$start)throw new DomainException('Round ended. Open the new Night Express.');
            $op=$in['action'];
            if($op==='expressStart'){
                $pool=(int)Settings::get('express_pool');
                self::shares($pool);
                DB::query('INSERT INTO tr_express_rounds(starts_at,pool) VALUES(?,?) ON DUPLICATE KEY UPDATE starts_at=VALUES(starts_at)',[$start,$pool]);
            }
            $r=DB::one('SELECT * FROM tr_express_rounds WHERE starts_at=? FOR UPDATE',[$start]);
            $u=DB::user($uid,true);
            if(!$r||$r['closed_at']!==null||self::period()[0]!==$start)throw new DomainException('Refresh the current round.');
            if(!$u['demo_slot']||$u['status']!=='active'||$u['is_dummy']||Settings::get('paused'))throw new DomainException('Play is paused.');
            if(!DB::one('SELECT user_id FROM tr_league_members WHERE user_id=?',[$uid])||
                (int)DB::one('SELECT COUNT(*) n FROM tr_win_awards WHERE user_id=?',[$uid])['n']<District::RANK_LEVEL)
                throw new DomainException('Collect all five badges and join rankings first.');
            $e=DB::one('SELECT *,TIMESTAMPDIFF(SECOND,preview_at,NOW()) watched FROM tr_express_entries WHERE starts_at=? AND user_id=? FOR UPDATE',[$start,$uid]);
            if($op==='expressStart'){
                if(!$e)DB::query('INSERT INTO tr_express_entries(starts_at,user_id,board) VALUES(?,?,?)',[$start,$uid,self::board()]);
                return [];
            }
            if(!$e)throw new DomainException('Start a board first.');
            $n=(int)$e['cleared'];
            if($op==='previewStart'||$op==='previewClaim'){
                // A local tutorial fixture. Never counted as provider traffic, money or score.
                if($n!==3)throw new DomainException('Complete the three boards first.');
                $ref=self::previewRef($uid,$start);
                if(DB::one('SELECT id FROM tr_point_ledger WHERE reference=?',[$ref]))return [];
                if($op==='previewStart'){
                    DB::query('UPDATE tr_express_entries SET preview_at=NOW() WHERE starts_at=? AND user_id=?',[$start,$uid]);
                }else{
                    if($e['watched']===null||$e['watched']<5||$e['watched']>90)throw new DomainException('Replay the demo preview.');
                    EconomyService::change($uid,25,'demo_preview',$ref);
                }
                return [];
            }
            $k=$in['tile']??null;$turn=$in['turn']??null;
            if($op!=='expressPick'||!is_int($k)||$k<0||$k>15||!is_int($turn)||$turn<0||$turn>2||$turn>$n)
                throw new DomainException('Choose a tile on this board.');
            $mask=(int)$e['picks'];
            if($turn<$n)return [];
            if($k>=strlen($e['board'])-1)throw new DomainException('Choose a tile on this board.');
            if($mask&(1<<$k))return [];
            $mask|=1<<$k;$right=$wrong=$gain=0;$board=$e['board'];
            for($i=0;$i<strlen($board)-1;$i++)if($mask&(1<<$i)){
                if($board[$i+1]===$board[0])$right++;else $wrong++;
            }
            if($right===3){
                $gain=max(1,10-$wrong);$mask=0;$n++;$board=$n===3?'':self::board($n,(int)$board[0]);
            }
            DB::query('UPDATE tr_express_entries SET board=?,picks=?,cleared=?,score=score+?,scored_at=IF(? > 0,NOW(6),scored_at)
                WHERE starts_at=? AND user_id=?',[$board,$mask,$n,$gain,$gain,$start,$uid]);
            return ['gain'=>$gain];
        });
    }
    public static function tram(int $uid,string $monday): array {
        $count=(int)DB::one("SELECT COUNT(*) n FROM tr_point_ledger WHERE event_type='tram_ride' AND reference LIKE ?",["tram-%-$monday"])['n'];
        $stamp=DB::one('SELECT user_id FROM tr_stamps WHERE user_id=? AND monday=?',[$uid,$monday]);
        return ['eligible'=>$stamp&&District::tramCount()>=50&&$count<50,'seats'=>max(0,50-$count),
            'claimed'=>DB::one('SELECT id FROM tr_point_ledger WHERE reference=?',["tram-$uid-$monday"])!==null];
    }
    public static function partner(int $uid): array {
        $row=DB::one("SELECT COUNT(*) invited,COALESCE(MAX((SELECT COUNT(*) FROM tr_win_awards w WHERE w.user_id=u.id)),0) best
            FROM tr_users u WHERE u.referrer_id=? AND u.id<>? AND u.status='active' AND u.demo_slot IS NOT NULL AND u.is_dummy=0",[$uid,$uid]);
        return ['invited'=>(int)$row['invited'],'best'=>min(12,(int)$row['best']),
            'claimed'=>DB::one('SELECT id FROM tr_point_ledger WHERE reference=?',["partner-$uid"])!==null];
    }
}
