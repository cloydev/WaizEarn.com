<?php
declare(strict_types=1);
namespace Tracearn;
use DomainException;
require_once __DIR__.'/CaseRules.php';

final class District {
    public static function calendar(): array {
        return DB::one("SELECT CURDATE() day, DATE_SUB(CURDATE(),INTERVAL WEEKDAY(CURDATE()) DAY) monday,
            DATE_FORMAT(CURDATE(),'%Y-%m-01') month");
    }
    public static function players(): array {
        return DB::all('SELECT id,display_name,username,demo_slot FROM tr_users WHERE demo_slot IS NOT NULL ORDER BY id');
    }
    public static function player(string $slot): int {
        $u=DB::one('SELECT id FROM tr_users WHERE demo_slot=?',[$slot]);
        if(!$u)throw new DomainException('Choose a Demo Center player.');
        return (int)$u['id'];
    }
    private static function text(string $value,int $max): string {
        $value=trim($value);
        if($value===''||mb_strlen($value)>$max||preg_match('/[\x00-\x1F\x7F<>]/u',$value))
            throw new DomainException("Use 1–$max characters of plain text.");
        return $value;
    }
    private static function profile(array $in,int $id=0): array {
        $name=self::text((string)($in['name']??''),32);
        $handle=strtolower(ltrim(trim((string)($in['username']??'')),'@'));
        if(!preg_match('/^[a-z][a-z0-9_]{2,19}$/D',$handle))throw new DomainException('Use 3–20 letters, numbers or underscores. Start with a letter.');
        if(DB::one('SELECT id FROM tr_users WHERE username=? AND id<>? LIMIT 1 FOR UPDATE',[$handle,$id]))
            throw new DomainException('This username is taken.');
        return [$name,$handle];
    }
    public static function tramCount(): int {
        return (int)DB::one('SELECT COUNT(*) n FROM tr_stamps WHERE monday=DATE_SUB(CURDATE(),INTERVAL WEEKDAY(CURDATE()) DAY)')['n'];
    }
    public const RANK_LEVEL=60;
    public const WINS_PER_CASE=4;
    public const WIN_POINTS=25, WIN_CASH=5, WIN_XP=5;

    // One immutable row per rewarded round. Spending Points never changes level.
    public static function progress(int $id,array $cal): array {
        $level=(int)DB::one('SELECT COUNT(*) n FROM tr_win_awards WHERE user_id=?',[$id])['n'];
        $wins=[0,0,0,0,0];
        foreach(DB::all('SELECT case_id,COUNT(*) n FROM tr_win_awards WHERE user_id=? AND play_day=? GROUP BY case_id',[$id,$cal['day']]) as $r){
            $wins[(int)$r['case_id']]=(int)$r['n'];
        }
        $joined=$level>=self::RANK_LEVEL && DB::one('SELECT joined_at FROM tr_league_members WHERE user_id=?',[$id])!==null;
        $ranked=$joined?array_map('intval',array_column(DB::all(
            'SELECT case_id FROM tr_league_scores WHERE user_id=? AND play_day=? ORDER BY case_id',[$id,$cal['day']]),'case_id')):[];
        $score=$joined?(int)DB::one('SELECT COUNT(*) n FROM tr_league_scores WHERE user_id=? AND play_day BETWEEN ? AND ?',[$id,$cal['month'],$cal['day']])['n']:0;
        $lanterns=(int)DB::one("SELECT COUNT(*) n FROM tr_point_ledger WHERE user_id=? AND event_type='lantern'
            AND created_at>=? AND created_at<DATE_ADD(?,INTERVAL 1 DAY)",[$id,$cal['day'],$cal['day']])['n'];
        return ['claimed'=>$lanterns,'level'=>$level,'xp'=>$level*self::WIN_XP,'wins'=>$wins,'joined'=>$joined,'ranked'=>$ranked,'score'=>$score,
                'goal'=>self::RANK_LEVEL,'limit'=>self::WINS_PER_CASE,'perWin'=>['points'=>self::WIN_POINTS,'cash'=>self::WIN_CASH,'xp'=>self::WIN_XP]];
    }
    public static function standings(): array {
        return DB::all("SELECT u.username,COUNT(*) score FROM tr_league_scores s
            JOIN tr_users u ON s.user_id=u.id JOIN tr_league_members m ON m.user_id=u.id
            WHERE s.play_day BETWEEN DATE_FORMAT(CURDATE(),'%Y-%m-01') AND CURDATE() AND u.status='active'
            GROUP BY u.id,u.username ORDER BY score DESC,u.id LIMIT 30");
    }
    private static function receipt(string $ref,string $result): array {
        $receipt=DB::one('SELECT EXISTS(SELECT 1 FROM tr_win_awards WHERE run_ref=?) paid,
            EXISTS(SELECT 1 FROM tr_league_scores WHERE run_ref=?) ranked',[$ref,$ref]);
        return ['label'=>$result,'paid'=>(bool)$receipt['paid'],'ranked'=>(bool)$receipt['ranked']];
    }
    // Called with the account row locked, in the same transaction as the result and both wallet entries.
    private static function award(int $uid,int $case,string $day,string $ref): string {
        $n=(int)DB::one('SELECT COUNT(*) n FROM tr_win_awards WHERE user_id=? AND play_day=? AND case_id=?',[$uid,$day,$case])['n'];
        $paid=$n<self::WINS_PER_CASE;
        if($paid){
            DB::query('INSERT INTO tr_win_awards(user_id,play_day,case_id,slot_no,run_ref,created_at) VALUES(?,?,?,?,?,NOW())',
                [$uid,$day,$case,$n+1,$ref]);
            EconomyService::change($uid,self::WIN_POINTS,'case_win','win-'.$ref);
            EconomyService::cash($uid,self::WIN_CASH,'case_win','cash-'.$ref);
        }
        $ranked=false;
        if(DB::one('SELECT joined_at FROM tr_league_members WHERE user_id=?',[$uid]) &&
           !DB::one('SELECT run_ref FROM tr_league_scores WHERE user_id=? AND play_day=? AND case_id=?',[$uid,$day,$case])){
            DB::query('INSERT INTO tr_league_scores(user_id,play_day,case_id,run_ref,created_at) VALUES(?,?,?,?,NOW())',[$uid,$day,$case,$ref]);
            $ranked=true;
        }
        return $paid?'Case solved':($ranked?'Ranked win':'Practice complete');
    }
    public static function history(int $id,int $offset=0): array {
        $offset=max(0,min($offset,1000000));
        return DB::all("(SELECT id,event_type,amount,balance_after,created_at,'Points' unit FROM tr_point_ledger WHERE user_id=?)
            UNION ALL (SELECT id,event_type,amount,balance_after,created_at,'Trace Cash' unit FROM tr_cash_ledger WHERE user_id=?)
            ORDER BY created_at DESC,unit,id DESC LIMIT 5 OFFSET $offset",[$id,$id]);
    }
    public static function state(int $id): array {
        Express::settle();
        $u=DB::user($id);$calendar=self::calendar();
        if(!$u['demo_slot'])throw new DomainException('Open a demo identity.');
        DB::query('UPDATE tr_users SET last_seen=NOW() WHERE id=?',[$id]);
        $solved=[];
        foreach(DB::all('SELECT play_day,case_id FROM tr_solves WHERE user_id=? AND play_day>=LEAST(?,?) ORDER BY created_at',
            [$id,$calendar['monday'],$calendar['month']]) as $s)$solved[$s['play_day']][]=(int)$s['case_id'];
        // Daily side games share a cosmetic badge. They never add currency or ranking points.
        $sideGames=array_map('intval',array_column(DB::all(
            "SELECT DISTINCT case_id FROM tr_demo_runs WHERE user_id=? AND play_day=?
             AND case_id IN (5,6) AND finished_at IS NOT NULL ORDER BY case_id",
            [$id,$calendar['day']]),'case_id'));
        $stamps=array_column(DB::all('SELECT monday FROM tr_stamps WHERE user_id=? ORDER BY monday',[$id]),'monday');
        $finals=(int)DB::one("SELECT COUNT(*) n FROM tr_point_ledger WHERE user_id=? AND event_type='finale'",[$id])['n'];
        $messages=DB::all("(SELECT id,title,body,created_at FROM tr_notifications WHERE user_id=?)
            UNION ALL (SELECT id,title,body,created_at FROM tr_announcements WHERE enabled=1
            AND (starts_at IS NULL OR starts_at<=NOW()) AND (ends_at IS NULL OR ends_at>NOW()))
            ORDER BY created_at DESC,id DESC LIMIT 20",[$id]);
        $orders=DB::all('SELECT id,amount,status,note,created_at FROM tr_demo_orders WHERE user_id=? ORDER BY id DESC LIMIT 12',[$id]);
        return ['name'=>$u['display_name'],'username'=>$u['username'],'avatar'=>$u['avatar_url'],'id'=>$id,'status'=>$u['status'],
            'points'=>(int)$u['points'],'cash'=>(float)$u['trace_cash'],'total'=>(int)$u['total_routes'],
            'progress'=>self::progress($id,$calendar),'calendar'=>$calendar,'sideGames'=>$sideGames,'solved'=>(object)$solved,'stamps'=>$stamps,'finals'=>$finals?range(1,$finals):[],
            'tram'=>self::tramCount(),'crew'=>DB::one('SELECT COUNT(*) invited,COALESCE(SUM(total_routes>0),0) qualified FROM tr_users WHERE referrer_id=?',[$id]),
            'settings'=>Settings::all(),'cases'=>DB::all('SELECT * FROM tr_cases ORDER BY id'),
            'history'=>self::history($id),'orders'=>$orders,'messages'=>$messages,'leaders'=>self::standings(),
            'express'=>Express::view($id),'ride'=>Express::tram($id,$calendar['monday']),'partner'=>Express::partner($id),
            'support'=>DB::one('SELECT message,reply FROM tr_tickets WHERE user_id=? ORDER BY id DESC LIMIT 1',[$id])];
    }

    // Demo outcomes model the operator workflow. This endpoint cannot authorize production earnings.
    public static function play(int $uid,array $in): array {
        if(in_array($in['action']??'',['expressStart','expressPick','previewStart','previewClaim'],true))return Express::action($uid,$in);
        return DB::transaction(static function()use($uid,$in){
            $u=DB::user($uid,true);
            $op=$in['action']??'';
            if(!$u['demo_slot'])throw new DomainException('Demo accounts only.');
            $settings=Settings::all();
            if($op==='support'){
                if(!$settings['support'])throw new DomainException('Support is currently closed.');
                if(DB::one('SELECT id FROM tr_tickets WHERE user_id=? AND reply IS NULL',[$uid]))throw new DomainException('A ticket is already open.');
                DB::query('INSERT INTO tr_tickets(user_id,message,created_at) VALUES(?,?,NOW())',[$uid,self::text($in['message']??'',160)]);
                return [];
            }
            if($u['status']!=='active')throw new DomainException('Your account is '.$u['status'].'. Open Profile for support.');
            if($op==='profile'){
                [$name,$handle]=self::profile($in,$uid);
                DB::query('UPDATE tr_users SET display_name=?,username=? WHERE id=?',[$name,$handle,$uid]);
                AdminService::log((DB::players()?'player#':'demo#').$uid,'profile',['username'=>$u['username']],['username'=>$handle]);
                return [];
            }
            if($settings['paused'])throw new DomainException('The district is paused. Your progress is saved.');
            $ref=(string)($in['ref']??'');
            if($op==='redeem'){
                if(!$settings['tickets'])throw new DomainException('Requests are paused.');
                if(!preg_match('/^[a-f0-9]{32}$/D',$ref))throw new DomainException('Reopen the wallet.');
                if(DB::one('SELECT id FROM tr_demo_orders WHERE reference=? AND user_id=?',[$ref,$uid]))return [];
                $size=(int)$settings['ticket_size'];
                if((int)($in['amount']??0)!==$size||$size<1)throw new DomainException('The amount changed. Reopen the wallet.');
                if(DB::one("SELECT id FROM tr_demo_orders WHERE user_id=? AND status='pending'",[$uid]))throw new DomainException('A request is under review.');
                EconomyService::change($uid,-$size,'demo_hold','hold-'.$ref);
                DB::query('INSERT INTO tr_demo_orders(user_id,reference,amount,created_at) VALUES(?,?,?,NOW())',[$uid,$ref,$size]);
                return [];
            }
            $cal=self::calendar();
            if($op==='partner'){
                $team=Express::partner($uid);
                if($team['claimed'])return [];
                if($u['is_dummy']||$team['best']<12||self::progress($uid,$cal)['level']<12)
                    throw new DomainException('Both detectives need the first badge.');
                EconomyService::change($uid,250,'partner_badge',"partner-$uid");
                return [];
            }
            if($op==='lantern'){
                $p=self::progress($uid,$cal);
                $slot=filter_var($in['slotNo']??null,FILTER_VALIDATE_INT);
                if(($in['day']??null)!==$cal['day']||$slot===false||$slot<1||$slot>$p['claimed']+1||$slot>intdiv(array_sum($p['wins']),5))
                    throw new DomainException('Open today’s Lantern Trail to check your progress.');
                if($slot>$p['claimed']){
                    EconomyService::change($uid,25,'lantern','lantern-'.$uid.'-'.$cal['day'].'-'.$slot);
                }
                return [];
            }
            if($op==='join'){
                $p=self::progress($uid,$cal);
                if($p['level']<self::RANK_LEVEL)throw new DomainException('Reach Level '.self::RANK_LEVEL.' to join.');
                if(!$p['joined'])DB::query('INSERT INTO tr_league_members(user_id,joined_at) VALUES(?,NOW())',[$uid]);
                return [];
            }
            if($op==='begin'){
                $case=filter_var($in['case']??null,FILTER_VALIDATE_INT);
                if($case===false||!DB::one('SELECT id FROM tr_cases WHERE id=? AND enabled=1',[$case]))throw new DomainException('This case is paused.');
                $ref=bin2hex(random_bytes(16));
                DB::query('INSERT INTO tr_demo_runs(ref,user_id,case_id,play_day,started_at) VALUES(?,?,?,CURDATE(),NOW())',[$ref,$uid,$case]);
                return ['ref'=>$ref]+(DB::players()?['variant'=>CaseRules::issue($uid,$case,$ref,$cal)]:[]);
            }
            if($op!=='finish')throw new DomainException('Unknown action.');
            $run=DB::one('SELECT * FROM tr_demo_runs WHERE user_id=? AND ref=? FOR UPDATE',[$uid,$ref]);
            if(!$run)throw new DomainException('Reopen this case.');
            if($run['finished_at'])return self::receipt($ref,$run['result']);
            if($run['play_day']!==$cal['day'])throw new DomainException('A new Manila day has started. Reopen the case.');
            $case=(int)$run['case_id'];
            if(DB::players())CaseRules::check($uid,$ref,$case,$in['moves']??null);
            if(!DB::one('SELECT id FROM tr_cases WHERE id=? AND enabled=1',[$case]))throw new DomainException('This case is paused.');
            if($case===6){
                // A locking read keeps two simultaneous finishers from spending the last seat twice.
                DB::one("SELECT setting_key FROM tr_settings WHERE setting_key='weekly' FOR UPDATE");
                $week=$cal['monday'];
                $already=DB::all("SELECT user_id FROM tr_point_ledger WHERE event_type='tram_ride' AND reference LIKE ? FOR UPDATE",["tram-%-$week"]);
                if(count($already)<50&&!in_array($uid,array_map('intval',array_column($already,'user_id')),true)
                    &&self::tramCount()>=50&&DB::one('SELECT user_id FROM tr_stamps WHERE user_id=? AND monday=?',[$uid,$week])){
                    EconomyService::change($uid,100,'tram_ride',"tram-$uid-$week");
                    $ride=true;
                }
            }
            $result=$case<5?self::award($uid,$case,$cal['day'],$ref):(!empty($ride)?'Tram ride complete':'Practice complete');
            if($case<5&&DB::query('INSERT IGNORE INTO tr_solves VALUES(?,CURDATE(),?,NOW())',[$uid,$case])->rowCount()){
                DB::query('UPDATE tr_users SET total_routes=total_routes+1,last_route_day=CURDATE() WHERE id=?',[$uid]);
                $n=DB::one('SELECT COUNT(DISTINCT case_id) n FROM tr_solves WHERE user_id=? AND play_day>=?',[$uid,$cal['monday']])['n'];
                if($n==5&&DB::query('INSERT IGNORE INTO tr_stamps VALUES(?,?,NOW())',[$uid,$cal['monday']])->rowCount()){
                    EconomyService::change($uid,(int)$settings['weekly'],'weekly_stamp','stamp-'.$uid.'-'.$cal['monday']);
                    $result='Stamp earned';
                }
            }elseif($case===5){
                $sets=intdiv((int)DB::one('SELECT COUNT(*) n FROM tr_stamps WHERE user_id=?',[$uid])['n'],5);
                $done=(int)DB::one("SELECT COUNT(*) n FROM tr_point_ledger WHERE user_id=? AND event_type='finale'",[$uid])['n'];
                if($sets>$done){
                    EconomyService::change($uid,(int)$settings['finale'],'finale','finale-'.$uid.'-'.($done+1));
                    $result='Finale solved';
                }
            }
            DB::query('UPDATE tr_demo_runs SET finished_at=NOW(),result=? WHERE ref=?',[$result,$ref]);
            return self::receipt($ref,$result);
        });
    }

    public static function manage(string $admin,array $in): void {
        DB::transaction(static function()use($admin,$in){
            $action=$in['action']??'';$id=(int)($in['id']??0);
            $before=[];$after=['id'=>$id];
            switch($action){
                case 'access':
                    if(!DB::players()||!in_array($in['status']??'',['active','suspended'],true))
                        throw new DomainException('Choose a player status.');
                    $u=DB::user($id,true);$before=['status'=>$u['status']];$after+=['status'=>$in['status'],'reason'=>self::text($in['reason']??'',96)];
                    DB::query('UPDATE tr_users SET status=? WHERE id=?',[$after['status'],$id]);
                    NotificationService::send($id,'access-'.bin2hex(random_bytes(10)),'Account '.$after['status'],$after['reason']);
                    break;
                case 'edit_player':
                    $u=DB::user($id,true);
                    [$name,$handle]=self::profile($in,$id);
                    $before=['name'=>$u['display_name'],'username'=>$u['username']];
                    DB::query('UPDATE tr_users SET display_name=?,username=? WHERE id=?',[$name,$handle,$id]);
                    $after+=['name'=>$name,'username'=>$handle];
                    break;
                case 'message':
                    DB::user($id,true);
                    NotificationService::send($id,'personal-'.bin2hex(random_bytes(10)),self::text($in['title']??'',40),self::text($in['body']??'',146));
                    break;
                case 'create_player':
                    if(DB::players())throw new DomainException('Players register in the game.');
                    [$name,$handle]=self::profile($in);
                    $slot=bin2hex(random_bytes(8));
                    $by=(int)($in['referrer']??0);
                    if($by&&!DB::one("SELECT id FROM tr_users WHERE id=? AND status='active' AND demo_slot IS NOT NULL",[$by]))throw new DomainException('Choose an active demo player.');
                    DB::query('INSERT INTO tr_users(display_name,username,demo_slot,referrer_id) VALUES(?,?,?,?)',[$name,$handle,$slot,$by?:null]);
                    $after=['id'=>self::player($slot),'username'=>$handle,'referrer'=>$by?:null];
                    break;
                case 'setting':
                    $key=$in['key']??'';
                    $range=match($key){
                        'paused','tickets','support','dispatch','sponsors'=>[0,1],
                        'weekly','finale','ticket_size'=>[1,1000000],
                        'express_pool'=>[0,1000],
                        default=>throw new DomainException('Unknown setting.')
                    };
                    $value=filter_var($in['value']??'',FILTER_VALIDATE_INT);
                    if($value===false||$value<$range[0]||$value>$range[1])throw new DomainException('Choose a value in range.');
                    $before=DB::one('SELECT * FROM tr_settings WHERE setting_key=? FOR UPDATE',[$key]);
                    DB::query('UPDATE tr_settings SET setting_value=?,updated_at=NOW() WHERE setting_key=?',[$value,$key]);
                    $after=[$key=>$value];
                    break;
                case 'case':
                    $before=DB::one('SELECT * FROM tr_cases WHERE id=? FOR UPDATE',[$id])??throw new DomainException('Unknown case.');
                    $after+=['title'=>self::text($in['title']??'',24),'hint'=>self::text($in['hint']??'',86),
                        'enabled'=>$id<6?1:(int)!empty($in['enabled'])];
                    DB::query('UPDATE tr_cases SET title=?,hint=?,enabled=? WHERE id=?',[$after['title'],$after['hint'],$after['enabled'],$id]);
                    break;
                case 'notice':
                    $after=['title'=>self::text($in['title']??'',40),'body'=>self::text($in['body']??'',146)];
                    DB::query('INSERT INTO tr_announcements(title,body,created_at) VALUES(?,?,NOW())',array_values($after));
                    break;
                case 'archive':
                    if(!DB::query('UPDATE tr_announcements SET enabled=0 WHERE id=? AND enabled=1',[$id])->rowCount())throw new DomainException('Notice already inactive.');
                    break;
                case 'reply':
                    $ticket=DB::one('SELECT * FROM tr_tickets WHERE id=? AND reply IS NULL FOR UPDATE',[$id])??throw new DomainException('Ticket already answered.');
                    $reply=self::text($in['reply']??'',150);
                    DB::query('UPDATE tr_tickets SET reply=?,closed_at=NOW() WHERE id=?',[$reply,$id]);
                    NotificationService::send((int)$ticket['user_id'],'reply-'.$id,'Support reply',$reply);
                    break;
                case 'decide':
                    $order=DB::one("SELECT * FROM tr_demo_orders WHERE id=? AND status='pending' FOR UPDATE",[$id])??throw new DomainException('Request already resolved.');
                    $uid=(int)$order['user_id'];
                    $status=$in['decision']??'';
                    if(!in_array($status,['approved','returned'],true))throw new DomainException('Invalid decision.');
                    $note=self::text($in['note']??'',90);
                    if($status==='returned')EconomyService::change($uid,(int)$order['amount'],'demo_return','return-'.$id);
                    DB::query('UPDATE tr_demo_orders SET status=?,note=?,resolved_at=NOW() WHERE id=?',[$status,$note,$id]);
                    NotificationService::send($uid,'demo-order-'.$id,(DB::players()?'Souvenir pass ':'Demo request ').$status,$note);
                    $before=['status'=>'pending','user'=>$uid];$after+=['status'=>$status,'note'=>$note];
                    break;
                default:throw new DomainException('Unknown operation.');
            }
            AdminService::log($admin,'district_'.$action,$before,$after);
        });
    }
}
