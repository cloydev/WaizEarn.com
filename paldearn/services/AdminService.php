<?php
declare(strict_types=1);
namespace PaldEarn;
final class AdminService {
 /** Board 21 overview: last 7 Asia/Manila days vs the 7 before, a daily series, top games by rounds, reward-pool total,
  *  the weekly prize split and the operator queues. Read-only; every figure comes from the same tables the app writes. */
 public static function insights(): array {
  $today=new \DateTimeImmutable(peToday());$days=[];for($i=6;$i>=0;$i--)$days[]=$today->modify("-{$i} day")->format('Y-m-d');
  $from=$days[0];$to=$days[6];$pFrom=$today->modify('-13 day')->format('Y-m-d');$pTo=$today->modify('-7 day')->format('Y-m-d');
  $by=[];foreach(DB::all('SELECT day,COUNT(DISTINCT user_id) players,COUNT(*) rounds FROM pe_game_runs WHERE valid=1 AND day BETWEEN ? AND ? GROUP BY day',[$from,$to]) as $r)$by[(string)$r['day']]=$r;
  $series=array_map(fn($d)=>['day'=>$d,'players'=>(int)($by[$d]['players']??0),'rounds'=>(int)($by[$d]['rounds']??0)],$days);
  $span=fn($a,$b)=>DB::one('SELECT COUNT(DISTINCT user_id) p,COUNT(*) r FROM pe_game_runs WHERE valid=1 AND day BETWEEN ? AND ?',[$a,$b]);
  $cur=$span($from,$to);$prev=$span($pFrom,$pTo);
  $open="status NOT IN ('paid','rejected','cancelled','refunded')";
  $created=fn($a,$b)=>(int)DB::one('SELECT COUNT(*) n FROM pe_withdrawals_v2 WHERE created_at>=? AND created_at<DATE_ADD(?,INTERVAL 1 DAY)',[$a,$b])['n'];
  $pools=(int)DB::one("SELECT COALESCE(SUM(available),0) n FROM pe_budgets WHERE bucket IN ('activity','weekly','league','piggy') OR bucket LIKE 'weekly:%' OR bucket LIKE 'league:%' OR bucket LIKE 'team:%'")['n'];
  $weekly=BudgetService::available('weekly',peWeekMonday());
  return [
   'days'=>$days,'series'=>$series,
   'kpi'=>['players'=>(int)$cur['p'],'players_prev'=>(int)$prev['p'],'rounds'=>(int)$cur['r'],'rounds_prev'=>(int)$prev['r'],
    'pools_gold_milli'=>intdiv($pools,100),'payouts_open'=>(int)DB::one("SELECT COUNT(*) n FROM pe_withdrawals_v2 WHERE {$open}")['n'],
    'payouts_new'=>$created($from,$to),'payouts_new_prev'=>$created($pFrom,$pTo)],
   'split'=>['global'=>40,'games'=>60,'weekly_gold_milli'=>intdiv($weekly,100)],
   'top_games'=>array_map(fn($r)=>['game'=>$r['game'],'name'=>$GLOBALS['pald_config']['games'][$r['game']]['name']??$r['game'],'rounds'=>(int)$r['rounds']],DB::all('SELECT game,COUNT(*) rounds FROM pe_game_runs WHERE valid=1 AND day BETWEEN ? AND ? GROUP BY game ORDER BY rounds DESC LIMIT 4',[$from,$to])),
   'queues'=>['rewards'=>(int)DB::one("SELECT COUNT(*) n FROM pe_ad_attempts_v2 WHERE status='pending' AND created_at>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY)")['n'],
    'recognize'=>(int)DB::one("SELECT COUNT(*) n FROM pe_ad_attempts_v2 WHERE status='credited' AND recognized_nano=0")['n'],
    'payouts'=>(int)DB::one("SELECT COUNT(*) n FROM pe_withdrawals_v2 WHERE status IN ('requested','under_review')")['n'],
    'support'=>(int)DB::one("SELECT COUNT(*) n FROM pe_support_v2 WHERE status='open'")['n']],
  ];
 }
 public static function read(string $section,array $in): array {$offset=(max(1,min(10000,(int)($in['page']??1)))-1)*30;
  return match($section){
   'overview','economy','rewards'=>['reconciliation'=>LedgerService::reconcile(),'metrics'=>['accounts'=>(int)DB::one('SELECT COUNT(*) n FROM pe_profiles')['n'],'valid_rounds_today'=>(int)DB::one('SELECT COUNT(*) n FROM pe_game_runs WHERE day=? AND valid=1',[peToday()])['n'],'valued_ads_today'=>(int)DB::one("SELECT COALESCE(SUM(ad_unit),0) n FROM pe_ad_attempts_v2 WHERE status='credited' AND valued_at>=?",[ProductService::dayStart()])['n'],'estimated_revenue_nano'=>(int)DB::one('SELECT COALESCE(SUM(estimate_nano),0) n FROM pe_ad_attempts_v2')['n'],'open_withdrawals'=>(int)DB::one("SELECT COUNT(*) n FROM pe_withdrawals_v2 WHERE status NOT IN ('paid','rejected','cancelled','refunded')")['n']],'insights'=>self::insights(),'jobs'=>DB::all('SELECT * FROM pe_job_leases'),'deposits'=>DB::all('SELECT reference,amount_nano,actor,reason,created_at FROM pe_deposits ORDER BY id DESC LIMIT 20')],
   'users'=>self::users((string)($in['search']??''),$offset),
   'user'=>self::user((int)($in['user_id']??0)),
   'redemptions'=>['withdraw_fee'=>WalletService::feeConfig(),'catalog'=>RedeemService::catalog(),'catalog_defaults'=>RedeemService::defaults(),'rows'=>DB::all('SELECT w.id,w.public_id,w.user_id,u.username,w.blue_micro,w.usd_nano,w.currency,w.payout_minor,w.destination_masked,w.method,w.kind,w.item_json,w.status,w.payment_ref,w.reason,w.created_at FROM pe_withdrawals_v2 w JOIN pe_users u ON u.id=w.user_id ORDER BY w.id DESC LIMIT 30 OFFSET '.$offset),'legacy'=>DB::all("SELECT r.id,u.username,r.points,r.pesos,r.method,r.acc_number,r.status,r.created_at FROM pe_redeem r JOIN pe_users u ON u.id=r.user_id LEFT JOIN pe_withdrawals_v2 w ON w.redeem_id=r.id WHERE w.id IS NULL ORDER BY r.id DESC LIMIT 30")],
   'wheel'=>WheelService::admin(), 'rooms'=>RoomService::admin(), 'teamrank'=>TeamRankService::admin(), 'mining'=>ObsidianService::admin(),
   'ads'=>['ready'=>AdService::ready(),'setup'=>AdService::setup(),'task'=>PartnerTaskService::admin(),'zone'=>'11249225','rows'=>DB::all('SELECT id,user_id,placement,provider,block_id,status,failure_reason,estimate_nano,recognized_nano,created_at,valued_at FROM pe_ad_attempts_v2 ORDER BY created_at DESC LIMIT 30 OFFSET '.$offset),'postbacks'=>DB::all('SELECT attempt_id,event_type,reward_type,estimate_nano,created_at FROM pe_postbacks_v2 ORDER BY created_at DESC LIMIT 30')],
   'rankings'=>['top_prizes'=>RankPrizeService::admin(),'pools'=>RankingService::basePreview(),'periods'=>DB::all('SELECT id,kind,state,starts_at,ends_at,settled_at FROM pe_periods_v2 ORDER BY ends_at DESC LIMIT 30'),'awards'=>DB::all('SELECT * FROM pe_awards_v2 ORDER BY id DESC LIMIT 30')],
   // Piggy Boink moderation (2026-10-23): names instead of ids, what each team earned, and every removal vote with
   // who proposed it, the conduct note, the count and how it ended.
   'teams'=>['team_rank'=>TeamRankService::admin(),'teams'=>DB::all("SELECT t.id,t.name,t.code,t.owner_id,COALESCE(o.username,'') owner,t.created_at,t.image,
      (SELECT COUNT(*) FROM pe_team_members_v2 m WHERE m.team_id=t.id AND m.end_week IS NULL) members,
      (SELECT COALESCE(SUM(CASE WHEN b.bucket=CONCAT('team:',t.id,':',?) THEN b.available+b.reserved+b.awarded ELSE b.awarded END),0) FROM pe_budgets b WHERE b.bucket LIKE CONCAT('team:',t.id,':%')) earned_nano,
      (SELECT COALESCE(b.available+b.reserved+b.awarded,0) FROM pe_budgets b WHERE b.bucket=CONCAT('team:',t.id,':',?)) pool_nano
     FROM pe_teams_v2 t LEFT JOIN pe_users o ON o.id=t.owner_id ORDER BY earned_nano DESC,t.id DESC LIMIT 30 OFFSET ".$offset,[peWeekMonday(),peWeekMonday()]),
    'votes'=>DB::all("SELECT v.id,v.team_id,COALESCE(t.name,'') team,v.target_id,COALESCE(u.username,'') target,v.proposer_id,COALESCE(p.username,'') proposer,v.reason,v.note,v.status,v.expires_at,v.closed_at,
      (SELECT COALESCE(SUM(yes_vote),0) FROM pe_team_ballots x WHERE x.vote_id=v.id) yes,(SELECT COUNT(*) FROM pe_team_ballots x WHERE x.vote_id=v.id) ballots
     FROM pe_team_votes v LEFT JOIN pe_teams_v2 t ON t.id=v.team_id LEFT JOIN pe_users u ON u.id=v.target_id LEFT JOIN pe_users p ON p.id=v.proposer_id ORDER BY v.id DESC LIMIT 30"),'reports'=>DB::all('SELECT * FROM pe_reports_v2 ORDER BY id DESC LIMIT 30')],
   'content'=>['disabled_games'=>ProductService::setting('disabled_games',[]),'games'=>$GLOBALS['pald_config']['games'],'quiz'=>DB::all('SELECT * FROM pe_quiz_v2 ORDER BY id LIMIT 30 OFFSET '.$offset)],
   'support'=>['tickets'=>DB::all('SELECT s.*,u.username FROM pe_support_v2 s JOIN pe_users u ON u.id=s.user_id ORDER BY s.id DESC LIMIT 30 OFFSET '.$offset),'suggestions'=>DB::all('SELECT g.id,u.username,g.title,g.idea,g.status,g.created_at FROM pe_suggestions_v2 g JOIN pe_users u ON u.id=g.user_id ORDER BY g.id DESC LIMIT 30')],
   'audit'=>['rows'=>DB::all('SELECT * FROM pe_audit_v2 ORDER BY id DESC LIMIT 30 OFFSET '.$offset),'health'=>ErrorLog::health(),'errors'=>ErrorLog::recent(40)],
   'raffle'=>RaffleService::admin(),
   'automations'=>self::botView(),
   'settings'=>['arcade_rules'=>ArcadeRunService::config(),'limits'=>ArcadeRunService::limitValues(),'energy_accounts'=>DB::all('SELECT user_id,energy,owed,cursor_at,initialized_at FROM pe_energy_v2 ORDER BY user_id DESC LIMIT 30'),'tool_credits'=>DB::all('SELECT user_id,game,tool,expires_at,used_run,activated_day FROM pe_tool_credits ORDER BY created_at DESC LIMIT 30'),'fx'=>array_map(fn($c)=>ProductService::settlementFx($c),$GLOBALS['pald_config']['currencies']),'payout_methods'=>WalletService::methods(),'wallet_ready'=>strlen($GLOBALS['pald_config']['encryption_key'])>0,'ads_ready'=>AdService::ready(),'config'=>DB::all('SELECT id,scope,actor,reason,created_at FROM pe_config_v2 ORDER BY id DESC LIMIT 30'),'rates'=>['points_to_gold'=>'10,000 Points = 100 Gold','gold_to_blue'=>'From 1,000 Gold = 10 Blue · 10,000 Gold = 100 Blue = US$1','minimum_withdrawal'=>'200 Blue = US$2','iron_backing'=>'Up to 56 Points per Iron','timezone'=>'Asia/Manila']],
   default=>throw new \DomainException('Unknown management page.')};}
 private static function users(string $search,int $offset): array {$q='%'.mb_substr(trim($search),0,80).'%';return ['rows'=>DB::all('SELECT u.id,u.username,u.tg_id,u.points legacy_points,p.level,p.xp,p.league,p.status,u.last_seen FROM pe_users u JOIN pe_profiles p ON p.user_id=u.id WHERE u.username LIKE ? OR CAST(u.tg_id AS CHAR) LIKE ? ORDER BY u.id DESC LIMIT 30 OFFSET '.$offset,[$q,$q])];}
 private static function user(int $uid): array {return ['profile'=>DB::profile($uid),'energy'=>EnergyService::state($uid),'active_runs'=>DB::all("SELECT id,game,mode,actions,started_at FROM pe_game_runs WHERE user_id=? AND version=2 AND status='playing'",[$uid]),'competition_exclusion'=>DB::one('SELECT reason FROM pe_competition_exclusions_v2 WHERE user_id=?',[$uid]),'balances'=>LedgerService::balances($uid),'history'=>ProductService::history($uid),'referrals'=>ReferralService::state($uid),'team'=>TeamService::state($uid),'wallets'=>DB::all('SELECT method,masked,created_at FROM pe_wallets_v2 WHERE user_id=?',[$uid])];}
 public static function mutate(string $action,array $in,string $actor): array {$reason=mb_substr(trim((string)($in['reason']??'')),0,500);if(mb_strlen($reason)<5)throw new \DomainException('An audit reason of at least five characters is required.');return DB::tx(function()use($action,$in,$actor,$reason){$result=match($action){
  'technical_refund'=>ArcadeRunService::refund(DB::integer($in['user_id']??null,1),(string)($in['run_id']??'')),
  'deposit'=>LedgerService::deposit(AdService::decimalNano((string)($in['usd']??'')),trim((string)($in['reference']??'')),$actor,$reason,(string)($in['source']??'operator')),
  'withdrawal'=>WalletService::transition((int)($in['id']??0),(string)($in['status']??''),(string)($in['reference']??''),$reason,$actor,!empty($in['reconciled'])),
  'reveal'=>self::reveal((int)($in['id']??0),$actor,$reason), 'fx'=>self::fx($in,$actor,$reason),
  'game_toggle'=>self::gameToggle($in,$actor,$reason), 'account_status'=>self::accountStatus($in), 'adjust'=>self::adjust($in,$actor,$reason),
  'competition_status'=>self::competition($in,$actor,$reason),
  'settle'=>RankingService::settle((string)($in['kind']??'weekly'),(string)($in['period']??'')),
  'quiz'=>self::quiz($in), 'support_reply'=>self::support($in), 'report_resolve'=>self::resolveReport($in),
  'ad_recognize'=>self::recognize((string)($in['id']??'')), 'ad_resolve'=>self::resolveAd($in),
  'ads_live'=>AdService::setLive(!empty($in['on']),$actor,$reason),
  'adsgram_settings'=>AdService::setAdsgram($in,$actor,$reason),
  'richads_settings'=>AdService::setRichads($in,$actor,$reason),
  'rank_base'=>RankingService::saveBase($in,$actor,$reason),
  'rank_top_three'=>RankPrizeService::save($in,$actor,$reason),
  'rank_add_gold'=>RankPrizeService::addGold($in,$actor,$reason),
  'rank_fund_adjust'=>RankPrizeService::adjustFunding($in,$actor,$reason),
  'obs_policy'=>ObsidianService::savePolicy($in,$actor,$reason),'obs_fund'=>ObsidianService::fund($in,$actor,$reason),'obs_payout'=>ObsidianService::resolvePayout($in,$actor,$reason),
  // Other apps' payouts on the same wallet (Hearnify's Withdraw now, 2026-11-13): resolve one that cannot settle by itself.
  'ton_job'=>TonJobService::resolve($in,$actor,$reason),
  // Paying by hand (2026-11-14): the full destination of one payout or job, for the operator who sends it. Audited.
  'obs_reveal'=>ObsidianService::revealPayout((int)($in['id']??0),$actor,$reason),'ton_job_reveal'=>TonJobService::reveal((int)($in['id']??0),$actor,$reason),
  // Who pays TON payouts: the system wallet (automatic) or the operator's own wallet (manual) — owner, 2026-11-14.
  'obs_wallet_source'=>Ton\TonPayout::setSource((string)($in['source']??''),$actor,$reason),
  // The system payout wallet (2026-11-13): connect / check / test-or-live / API key / disconnect. The recovery words are
  // used once to derive the key; only the encrypted key is kept.
  'obs_wallet_connect'=>Ton\TonPayout::connect($in,$actor,$reason),'obs_wallet_check'=>Ton\TonPayout::check(),
  'obs_wallet_mode'=>Ton\TonPayout::setMode((string)($in['mode']??'test'),$actor,$reason),'obs_wallet_apikey'=>Ton\TonPayout::setApiKey((string)($in['api_key']??''),$actor,$reason),
  'obs_wallet_disconnect'=>Ton\TonPayout::disconnect($actor,$reason),
  'wheel_settings'=>WheelService::saveConfig((array)($in['config']??[]),$actor,$reason),
  'rooms_settings'=>RoomService::saveConfig((array)($in['config']??$in),$actor,$reason),'rooms_fund'=>RoomService::fund(AdService::decimalNano((string)($in['usd']??'')),$actor,$reason),
  'teamrank_settings'=>TeamRankService::saveConfig((array)($in['config']??$in),$actor,$reason),'teamrank_fund'=>TeamRankService::fund(AdService::decimalNano((string)($in['usd']??'')),$actor,$reason),
  'teamrank_adjust'=>TeamRankService::adjust((string)($in['direction']??''),(string)($in['blue']??''),$actor,$reason),
  'team_image_remove'=>TeamService::adminRemoveImage(DB::integer($in['team_id']??null,1),$actor,$reason),
  'wheel_fund'=>WheelService::fund(AdService::decimalNano((string)($in['usd']??'')),$actor,$reason),
  'wheel_tickets'=>WheelService::adminTickets(DB::integer($in['user_id']??null,1),(int)($in['tickets']??0),$actor,$reason),
  'redeem_catalog'=>RedeemService::saveCatalog((array)($in['catalog']??[]),$actor,$reason),
  'withdraw_fee'=>WalletService::saveFee($in,$actor,$reason),
  'task_settings'=>PartnerTaskService::save($in,$actor,$reason),
  'arcade_limits'=>ArcadeRunService::saveLimits($in,$actor,$reason),
  'raffle_settings'=>RaffleService::saveConfig($in,$actor,$reason), 'raffle_announce'=>RaffleService::announce($actor,$reason),
  'bot_auto'=>BotService::save($in,$actor,$reason),
  default=>throw new \DomainException('Unknown management action.')};ProductService::audit($actor,$action,$reason,['id'=>$in['id']??null]);return $result;});}
 /** Bot updates workspace: templates, chosen destinations, sample values for the preview and the outbox. */
 private static function botView(): array {
  $sample=['winners'=>'3','prize'=>'$2','prize_blue'=>'200','prize_usd'=>'$2.00','prize_php'=>'₱120','draw_day'=>'Sunday','draw_time'=>'7:30 PM','lobby_time'=>'7:30 PM','entries'=>'128','entry_no'=>'42','seed_hash_short'=>'9f2c4e7a1b3d5c6e','seed_short'=>'5ad0c3b19e7f2a44','winners_list'=>"🥇 Ma•••\n🥈 Jo•••\n🥉 Ky•••",'next_draw'=>'Sunday, Nov 1 · 7:30 PM','draw_no'=>'1','ads_per_ticket'=>'20','max_bonus'=>'5','tickets'=>'3','bonus_close_time'=>'7:25 PM',
   'amount_blue'=>'200.00','amount_usd'=>'$2.00','amount_local'=>'₱120.00','method'=>'GCash','destination'=>'•••• 4821','reference'=>'GC-7781203','date'=>'Oct 19, 2026 · 7:05 PM','player'=>'Ma•••','week'=>peWeekMonday(),'top_list'=>"🥇 Ma••• · 42,180 · 300.0 Gold\n🥈 Jo••• · 40,960 · 200.0 Gold\n🥉 Ky••• · 39,415 · 150.0 Gold",'paid_players'=>'50'];
  // The raffle values are the real ones (prize, winners, day, time, bonus rules), so the preview and "Send test"
  // change as soon as the raffle settings do (2026-11-06). Names and payment examples stay samples.
  $sample=array_replace($sample,BotService::previewVars());
  return ['settings'=>BotService::settings(),'types'=>BotService::BUTTON_TYPES,'sample'=>$sample,'username'=>BotService::username(),'local'=>BotService::local(),
   'outbox'=>DB::all('SELECT id,event,chat_id,status,attempts,error,created_at,sent_at FROM pe_bot_outbox ORDER BY id DESC LIMIT 40'),'pending'=>BotService::pending()];
 }
 /* Full payout destinations for the console's Blue redeem list (owner, 2026-12-19: "do not add like reveal full … easy
    to copy account number or address and see user account name"). dashboard/api/paldearn.php calls this for the main
    admin only, the same audience as Waiz Company > Redeem requests. Nothing is written; encryption at rest is unchanged;
    a destination that cannot be read keeps only its masked copy. */
 public static function fullDestinations(array $rows): array {$ids=array_values(array_filter(array_map(static fn($r)=>(int)($r['id']??0),$rows)));if(!$ids)return $rows;$c=[];foreach(DB::all('SELECT id,destination_cipher FROM pe_withdrawals_v2 WHERE id IN ('.implode(',',array_fill(0,count($ids),'?')).')',$ids) as $w)$c[(int)$w['id']]=(string)$w['destination_cipher'];foreach($rows as &$r){$r['destination_full']='';$r['destination_name']='';$x=$c[(int)($r['id']??0)]??'';if($x===''||str_starts_with($x,'method:'))continue;try{$d=WalletService::decrypt($x);$r['destination_full']=(string)($d['account']??'');$r['destination_name']=(string)($d['name']??'');$i=json_decode((string)($r['item_json']??''),true);if(is_array($i)&&(string)($i['label']??'')===$r['destination_name'])$r['destination_name']='';}catch(\Throwable $e){}}unset($r);return $rows;}
 /* The same for Obsidian Mining's payout tables (Obsidian payouts and the other apps' TON jobs on the wallet): the full
    number or address, the name and the memo on each row, so "Show account" / "Show address" are no longer needed. Main
    admin only (dashboard/api/paldearn.php). */
 public static function miningFullDestinations(array $data): array {$ids=static fn(array $rows):array=>array_values(array_filter(array_map(static fn($r)=>(int)($r['id']??0),$rows)));$in=static fn(array $a):string=>implode(',',array_fill(0,count($a),'?'));
  $p=$ids((array)($data['payouts']??[]));if($p){$c=[];try{foreach(DB::all('SELECT * FROM pe_obs_payouts WHERE id IN ('.$in($p).')',$p) as $w)$c[(int)$w['id']]=$w;}catch(\Throwable $e){}foreach($data['payouts'] as &$r){$r['address_full']='';$r['address_name']='';$r['address_memo']='';$w=$c[(int)($r['id']??0)]??null;if(!$w||(string)$w['address_cipher']==='')continue;try{$d=WalletService::decrypt((string)$w['address_cipher']);$m=(string)($w['method']??'TON');if(!empty($d['qr']))continue;$r['address_full']=(string)($m==='TON'?($d['address']??''):($d['account']??''));$r['address_name']=(string)($d['name']??$w['account_name']??'');$r['address_memo']=!empty($w['memo_cipher'])?(string)(WalletService::decrypt((string)$w['memo_cipher'])['memo']??''):'';}catch(\Throwable $e){}}unset($r);}
  $j=$ids((array)($data['jobs']??[]));if($j){$c=[];try{foreach(DB::all('SELECT id,address_cipher,memo FROM pe_ton_jobs WHERE id IN ('.$in($j).')',$j) as $w)$c[(int)$w['id']]=$w;}catch(\Throwable $e){}foreach($data['jobs'] as &$r){$r['address_full']='';$r['address_memo']='';$w=$c[(int)($r['id']??0)]??null;if(!$w)continue;try{$r['address_full']=(string)(WalletService::decrypt((string)$w['address_cipher'])['address']??'');$r['address_memo']=(string)($w['memo']??'');}catch(\Throwable $e){}}unset($r);}
  return $data;}
 private static function reveal(int $id,string $actor,string $reason): array {$w=DB::one('SELECT destination_cipher FROM pe_withdrawals_v2 WHERE id=?',[$id]);if(!$w)throw new \DomainException('Withdrawal not found.');ProductService::audit($actor,'destination_reveal',$reason,['withdrawal'=>$id]);return WalletService::decrypt($w['destination_cipher']);}
 private static function fx(array $in,string $actor,string $reason): array {$c=(string)($in['currency']??'');$rate=(string)($in['rate']??'');if(!in_array($c,['PHP','CAD','IDR','THB','MYR'],true)||!preg_match('/^\d{1,6}(\.\d{1,6})?$/D',$rate))throw new \DomainException('Choose a currency and a positive rate with up to six decimals.');[$whole,$fraction]=array_pad(explode('.',$rate),2,'');$million=(int)$whole*1000000+(int)str_pad($fraction,6,'0');$date=(string)($in['as_of']??'');try{$dateTime=new \DateTimeImmutable($date,new \DateTimeZone('UTC'));}catch(\Exception){throw new \DomainException('Enter a valid UTC rate timestamp.');}$stamp=$dateTime->getTimestamp();$source=mb_substr(trim((string)($in['source']??'')),0,160);if($million<1||strlen($source)<3||$date===''||$stamp>time()+60)throw new \DomainException('Enter the rate source and its actual date.');ProductService::set('fx:'.$c,['currency'=>$c,'rate_million'=>$million,'source'=>$source,'as_of'=>gmdate('c',$stamp)],$actor,$reason);return ['saved'=>true];}
 private static function gameToggle(array $in,string $actor,string $reason): array {$games=array_values(array_intersect(array_keys($GLOBALS['pald_config']['games']),(array)($in['disabled']??[])));ProductService::set('disabled_games',$games,$actor,$reason);return ['disabled'=>$games];}
 private static function accountStatus(array $in): array {$uid=DB::integer($in['user_id']??null,1);$status=(string)($in['status']??'');if(!in_array($status,['active','suspended'],true))throw new \DomainException('Invalid account status.');DB::profile($uid,true);DB::run('UPDATE pe_profiles SET status=? WHERE user_id=?',[$status,$uid]);if($status!=='active')DB::run('DELETE FROM pe_sessions WHERE user_id=?',[$uid]);return ['status'=>$status];}
 private static function competition(array $in,string $actor,string $reason): array {$uid=DB::integer($in['user_id']??null,1);DB::profile($uid,true);$excluded=!empty($in['excluded']);if($excluded)DB::run('INSERT INTO pe_competition_exclusions_v2(user_id,reason,actor,created_at) VALUES(?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE reason=VALUES(reason),actor=VALUES(actor),created_at=VALUES(created_at)',[$uid,$reason,$actor]);else DB::run('DELETE FROM pe_competition_exclusions_v2 WHERE user_id=?',[$uid]);ProductService::notify($uid,$excluded?'Competition access changed':'Competition access restored',$reason);return ['excluded'=>$excluded];}
 private static function adjust(array $in,string $actor,string $reason): array {$uid=DB::integer($in['user_id']??null,1);$asset=(string)($in['asset']??'points');$amount=DB::integer($in['amount']??null,1,1000000000);return AdminBalanceService::adjust($uid,$asset,$amount,$actor,$reason,isset($in['request_id'])?(string)$in['request_id']:null);}
 private static function quiz(array $in): array {$id=DB::integer($in['id']??null,1,100000);$question=trim((string)($in['question']??''));$choices=array_map('strval',(array)($in['choices']??[]));$answer=DB::integer($in['answer']??null,0,3);$explanation=mb_substr(trim((string)($in['explanation']??'')),0,500);if(count($choices)!==4||mb_strlen($question)<5||mb_strlen($question)>300||in_array('',array_map('trim',$choices),true)||count(array_unique($choices))!==4)throw new \DomainException('Enter a question and four distinct answers.');foreach($choices as $c)if(mb_strlen($c)>120)throw new \DomainException('Answer too long.');DB::run('INSERT INTO pe_quiz_v2(id,category,question,choices_json,answer_index,explanation) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE question=VALUES(question),choices_json=VALUES(choices_json),answer_index=VALUES(answer_index),explanation=VALUES(explanation)',[$id,'reviewed',$question,DB::json($choices),$answer,$explanation]);return ['saved'=>true];}
 private static function support(array $in): array {$id=DB::integer($in['id']??null,1);$reply=trim((string)($in['reply']??''));if(mb_strlen($reply)<3||mb_strlen($reply)>2000)throw new \DomainException('Reply must be 3–2,000 characters.');$t=DB::one('SELECT user_id FROM pe_support_v2 WHERE id=?',[$id]);if(!$t)throw new \DomainException('Ticket not found.');DB::run("UPDATE pe_support_v2 SET reply=?,status='replied' WHERE id=?",[$reply,$id]);ProductService::notify((int)$t['user_id'],'Support replied','Open Help & rules to read the reply to ticket #'.$id.'.');return ['replied'=>true];}
 private static function resolveReport(array $in): array {$id=DB::integer($in['id']??null,1);$r=DB::one('SELECT * FROM pe_reports_v2 WHERE id=? FOR UPDATE',[$id]);if(!$r)throw new \DomainException('Report not found.');if(!empty($in['hide'])&&$r['target_type']==='message')DB::run('UPDATE pe_messages_v2 SET hidden=1 WHERE id=?',[$r['target_id']]);DB::run("UPDATE pe_reports_v2 SET status='resolved' WHERE id=?",[$id]);return ['resolved'=>true];}
 public static function recognize(string $id): array {$a=DB::one("SELECT * FROM pe_ad_attempts_v2 WHERE id=? AND status='credited' FOR UPDATE",[$id]);if(!$a)throw new \DomainException('A confirmed valued attempt is required.');if((int)$a['recognized_nano']>0)return ['already_recognized'=>true];$nano=intdiv((int)$a['estimate_nano']*80,100);if(!$nano)throw new \DomainException('No recognized revenue estimate.');$b=DB::one("SELECT available FROM pe_budgets WHERE bucket='operating' FOR UPDATE");if((int)$b['available']<$nano)throw new \DomainException('Recognition requires cleared operating prefunding; estimates cannot create cash.');DB::run("UPDATE pe_budgets SET available=available-? WHERE bucket='operating'",[$nano]);$allocated=0;foreach(['activity'=>30,'weekly'=>20,'league'=>5,'piggy'=>5] as $bucket=>$pct){$share=intdiv($nano*$pct,100);if($bucket==='piggy'&&$a['team_id']){$bucket='team:'.$a['team_id'].':'.$a['week'];DB::run('INSERT INTO pe_budgets(bucket) VALUES(?) ON DUPLICATE KEY UPDATE bucket=bucket',[$bucket]);$snapshot=DB::one('SELECT roster_json FROM pe_ad_rosters_v2 WHERE attempt_id=?',[$a['id']]);$roster=$snapshot?json_decode($snapshot['roster_json'],true):TeamService::roster((int)$a['team_id'],$a['week']);DB::run('INSERT IGNORE INTO pe_team_locks(team_id,week,roster_json) VALUES(?,?,?)',[$a['team_id'],$a['week'],DB::json($roster)]);}BudgetService::add($bucket,$share);$allocated+=$share;}DB::run("UPDATE pe_budgets SET available=available+? WHERE bucket='operating'",[$nano-$allocated]);DB::run('UPDATE pe_ad_attempts_v2 SET recognized_nano=? WHERE id=?',[$nano,$id]);return ['recognized_nano'=>$nano];}
 private static function resolveAd(array $in): array {$id=(string)($in['id']??'');$a=DB::one('SELECT * FROM pe_ad_attempts_v2 WHERE id=? FOR UPDATE',[$id]);if(!$a||$a['status']!=='pending')throw new \DomainException('Only pending attempts can be resolved.');if(empty($in['confirmed_no_reward']))throw new \DomainException('Confirm provider reconciliation found no payable event.');LedgerService::release($a['offer_id']);DB::run("UPDATE pe_ad_attempts_v2 SET status='closed_no_reward' WHERE id=?",[$id]);return ['closed'=>true];}
}
