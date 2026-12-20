<?php
declare(strict_types=1);
namespace PaldEarn;
final class ProductService {
 /** Game catalogue with each board's honest first-prize estimate. A board nobody has joined yet has no share of the weekly
  *  pool; it shows a conservative estimate for its first player: 60% of the weekly pool split across every game board
  *  ('potential'; fewer active boards only make the real prize larger). */
 public static function catalog(): array {$games=$GLOBALS['pald_config']['games'];$snaps=[];foreach(array_keys($games) as $key)$snaps[$key]=self::optional(fn()=>self::prizeView($key),'prize:'.$key)??['period'=>peWeekMonday(),'pool_nano'=>0,'status'=>'estimate','rows'=>[]];$withRows=count(array_filter($snaps,fn($x)=>!empty($x['rows'])));$weekly=null;foreach($games as $key=>&$game){$r=ArcadeRunService::rules($key);$snap=$snaps[$key];$first=(int)($snap['rows'][0]['gold_milli']??0);$potential=false;if(!empty($snap['fixed_funded']))$first=(int)($snap['prize_schedule'][0]['total_gold_milli']??0);elseif(!$snap['rows']&&(int)$snap['pool_nano']>0)$first=intdiv((int)$snap['pool_nano'],100);if(!$snap['rows']&&(int)$snap['pool_nano']===0){$weekly??=(int)(self::optional(fn()=>BudgetService::available('weekly',(string)$snap['period']),'weekly-budget')??0);$share=intdiv($weekly-intdiv($weekly*40,100),max($withRows+1,count($games)));if($share>0){$first=intdiv($share,100);$potential=true;}}$game+=['resting'=>in_array($key,(array)self::setting('disabled_games',[]),true),'category'=>$r['category'],'duration_label'=>$r['duration_label'],'score_name'=>$r['score_name'],'tools'=>$r['tools'],'prize_snapshot'=>['board'=>$key,'period'=>$snap['period'],'version'=>ArcadeRunService::active()?2:1,'pool_nano'=>$snap['pool_nano'],'eligible_count'=>count($snap['rows']),'first_gold_milli'=>$first,'total_gold_milli'=>intdiv(max(0,(int)$snap['pool_nano']),100),'potential'=>$potential,'fixed_funded'=>!empty($snap['fixed_funded']),'status'=>(int)$snap['pool_nano']>0?$snap['status']:($potential?'open':'not_funded'),'updated_at'=>gmdate('c')]];$game['top_prize_gold']=$first;}unset($game);return $games;}
 /** Ranking view without personal data, cached for 60 s per board and period (cards read it on every bootstrap). */
 public static function prizeView(string $board): array {$k='prize:'.$board.':'.peWeekMonday();$c=DB::one('SELECT payload FROM pe_cache_v2 WHERE k=? AND expires_at>UTC_TIMESTAMP()',[$k]);if($c)return json_decode($c['payload'],true);$v=RankingService::view(0,$board);$v=['period'=>$v['period'],'pool_nano'=>$v['pool_nano'],'status'=>$v['status'],'fixed_funded'=>$v['fixed_funded'],'prize_schedule'=>$v['prize_schedule'],'rows'=>array_map(fn($r)=>['gold_milli'=>$r['gold_milli']],$v['rows'])];DB::run('INSERT INTO pe_cache_v2(k,payload,expires_at) VALUES(?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 60 SECOND)) ON DUPLICATE KEY UPDATE payload=VALUES(payload),expires_at=VALUES(expires_at)',[$k,DB::json($v)]);return $v;}
 public static function globalPrize(): array {return self::optional(fn()=>self::prizeView('global'),'prize:global')??['period'=>peWeekMonday(),'pool_nano'=>0,'status'=>'estimate','rows'=>[]];}
 /** A game the operator paused (Dashboard › Content): no card in the app and none of its rewards are paid (2026-11-14). */
 public static function gameResting(string $game): bool {return in_array($game,(array)self::setting('disabled_games',[]),true);}
 public static function setting(string $key,mixed $default=null): mixed {$r=DB::one('SELECT payload FROM pe_config_v2 WHERE scope=? ORDER BY id DESC LIMIT 1',[$key]);return $r?json_decode($r['payload'],true):$default;}
 public static function set(string $key,mixed $value,string $actor,string $reason): void {if(mb_strlen(trim($reason))<5)throw new \DomainException('Enter an audit reason.');DB::run('INSERT INTO pe_config_v2(scope,payload,actor,reason,created_at) VALUES(?,?,?,?,UTC_TIMESTAMP())',[$key,DB::json($value),$actor,$reason]);self::audit($actor,'config:'.$key,$reason,['value'=>$value]);}
 public static function audit(string $actor,string $action,string $reason,array $data=[]): void {DB::run('INSERT INTO pe_audit_v2(actor,action,reason,data_json,created_at) VALUES(?,?,?,?,UTC_TIMESTAMP())',[$actor,$action,$reason,DB::json($data)]);}
 /** Settings › Notifications (2026-11-26): @paldearn_bot's automatic updates on/off. on: 0/1 saves, nothing reads. */
 public static function botUpdates(int $uid,array $in=[]): array {require_once dirname(__DIR__,2).'/shared/bot-update-prefs.php';$tg=(int)(DB::one('SELECT tg_id FROM pe_users WHERE id=?',[$uid])['tg_id']??0);
  if(!array_key_exists('on',$in))return ['on'=>\waizBotUpdatesOn('paldearn',$tg)];if($tg<=0)throw new \DomainException('Open Pald Earn from Telegram to change notifications.');return ['on'=>\waizBotUpdatesSet('paldearn',$tg,!empty($in['on']))];}
 public static function notify(int $uid,string $title,string $body): void {DB::run('INSERT INTO pe_notifications_v2(user_id,title,body,created_at) VALUES(?,?,?,UTC_TIMESTAMP())',[$uid,$title,$body]);}
 public static function dayStart(): string {return peNow()->setTime(0,0)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');}
 /** Display and withdrawal quotes share the operator rate or the published Waiz platform rate. */
 public static function fx(string $currency): array {$r=self::settlementFx($currency);if(!$r['usable']&&($w=self::platformRate($currency)))return $w;return $r;}
 /** A missing or stale operator quote uses the published platform rate, snapshotted on each request. */
 public static function settlementFx(string $currency): array {if($currency==='USD')return ['currency'=>'USD','rate_million'=>1000000,'source'=>'USD base','as_of'=>gmdate('c'),'usable'=>true,'stale'=>false];$r=self::setting('fx:'.$currency,[]);$stale=empty($r['as_of'])||strtotime($r['as_of'])<time()-604800;$usable=(int)($r['rate_million']??0)>0&&!$stale;if(!$usable&&($platform=self::platformRate($currency)))return $platform;if(!$usable&&$currency==='PHP')return ['currency'=>'PHP','rate_million'=>60000000,'source'=>'Waiz published rate','as_of'=>gmdate('Y-m-d'),'usable'=>true,'stale'=>false];return array_merge($r,['currency'=>$currency,'rate_million'=>(int)($r['rate_million']??0),'source'=>$r['source']??'No rate available','as_of'=>$r['as_of']??null,'usable'=>$usable,'stale'=>$stale]);}
 public static function announcement(): array {try{$r=DB::one('SELECT * FROM pe_announcement WHERE id=1');return ['enabled'=>!empty($r['enabled']),'title'=>$r['title']??'','layout_mobile'=>json_decode($r['layout_mobile']??'[]',true),'layout_desktop'=>json_decode($r['layout_desktop']??'[]',true),'fx'=>(static function()use($r){require_once dirname(__DIR__,2).'/shared/popup-fx.php';return \waizSanitizePopupFx($r['fx']??null);})(),'version'=>$r['updated_at']??'0'];}catch(\Throwable){return ['enabled'=>false];}}
 /** Points back for a payout review (2026-11-04, ../shared/payout-reviews.php): signed offer percentage, once, for any honest rating
  *  written from the receipt link. Funded like every Pald Earn reward (LedgerService::reward reserves budget, so an empty
  *  budget leaves the claim pending for the next open); the business key makes any retry idempotent. */
 private static function settleReviewPointsBack(int $uid): array {
  require_once dirname(__DIR__,2).'/shared/app-dbs.php';
  require_once dirname(__DIR__,2).'/shared/payout-reviews.php';
  $main=\waizMainPdo();if(!$main)return [];
  $out=[];
  foreach(\waizPayoutReviewPending($main,'paldearn',$uid) as $c){
   $id=(int)$c['id'];$pts=(int)$c['points'];if($pts<=0)continue;
   try{DB::tx(fn()=>LedgerService::reward($uid,'review_points_back:'.$id,'review_points_back',['points'=>$pts],['claim'=>$id,'redeem_id'=>(int)$c['redeem_id']]));}
   catch(\Throwable $e){\waizPayoutReviewMarkFailed($main,$id,$e->getMessage());continue;}
   \waizPayoutReviewMarkCredited($main,$id);
   $out[]=['points'=>$pts,'redeem_id'=>(int)$c['redeem_id']];
  }
  return $out;
 }
 /** The player's own payout review (2026-11-04), shown in the profile; null when there is none. */
 private static function myReview(int $uid): ?array {
  require_once dirname(__DIR__,2).'/shared/app-dbs.php';
  require_once dirname(__DIR__,2).'/shared/payout-reviews.php';
  $main=\waizMainPdo();if(!$main)return null;
  $r=\waizPayoutReviewMine($main,'paldearn',$uid);if(!$r)return null;
  $c=\waizPayoutReviewClaim($main,'paldearn',$uid);
  return ['stars'=>(int)$r['stars'],'title'=>(string)$r['title'],'body'=>(string)$r['body'],'status'=>(string)$r['status'],'date'=>substr((string)$r['created_at'],0,10),'points_back'=>$c?(int)$c['points']:0,'points_state'=>$c?(string)$c['state']:''];
 }
 public static function bootstrap(int $uid): array {self::optional(fn()=>BonusService::recover($uid,10),'bonus-recovery');$reviewBack=self::optional(fn()=>self::settleReviewPointsBack($uid),'review-points-back')??[];$p=DB::profile($uid);$level=(int)$p['level'];$active=DB::one("SELECT id,game,mode,deadline FROM pe_game_runs WHERE user_id=? AND status='playing' AND deadline>UTC_TIMESTAMP()",[$uid]);return ['review_points_back'=>$reviewBack,'my_review'=>self::optional(fn()=>self::myReview($uid),'my-review'),'mining'=>self::optional(fn()=>ObsidianService::homeCard($uid),'mining'),'profile'=>['id'=>$uid,'name'=>$p['username'],'photo_url'=>$p['telegram_photo_url']??null,'status'=>$p['status'],'level'=>$level,'roman'=>ProgressionService::roman($level),'xp'=>(int)$p['xp'],'xp_floor'=>ProgressionService::cumulative($level),'xp_next'=>ProgressionService::cumulative(min(50,$level+1)),'league'=>ProgressionService::LEAGUES[(int)$p['league']],'stars'=>(int)$p['stars'],'next_stars'=>ProgressionService::STARS[(int)$p['league']]??null,'code'=>$p['ref_code'],'legacy_points'=>(int)$p['legacy_points'],'tour_new'=>(strtotime(((string)($p['created_at']??'')).' UTC')?:0)>time()-14*86400],'balances'=>LedgerService::balances($uid),'preferences'=>['language'=>$p['language'],'country'=>$p['country'],'currency'=>$p['currency'],'theme'=>$p['theme'],'lang_auto'=>(int)($p['lang_auto']??1),'country_known'=>($p['country_source']??'default')!=='default'],'fx'=>self::optional(fn()=>self::fx($p['currency']),'fx')??self::settlementFx('USD'),'games'=>self::catalog(),'global_prize'=>self::globalPrize(),'packs'=>$GLOBALS['pald_config']['packs'],'missions'=>self::optional(fn()=>ProgressionService::missions($uid),'missions'),'chests'=>[],'chest_quota'=>ArcadeRunService::chestQuota($uid),'active_run'=>$active,'unread'=>(int)DB::one('SELECT COUNT(*) n FROM pe_notifications_v2 WHERE user_id=? AND read_at IS NULL',[$uid])['n'],'announcement'=>self::announcement(),'raffle'=>self::optional(fn()=>RaffleService::summary($uid)),'rooms'=>self::optional(fn()=>RoomService::summary($uid),'rooms'),'wheel'=>self::optional(fn()=>WheelService::summary($uid),'wheel'),'ad_boost'=>self::optional(fn()=>RankingService::adBoost($uid)),'notices'=>self::optional(fn()=>DB::all('SELECT id,title,body,created_at FROM pe_notifications_v2 WHERE user_id=? AND read_at IS NULL ORDER BY id DESC LIMIT 3',[$uid])),'welcome'=>self::optional(fn()=>BonusService::state($uid,$p),'welcome'),'big_wins'=>self::optional(fn()=>self::bigWins($uid)),'demo'=>IdentityService::demoContext(),'arcade'=>['active'=>ArcadeRunService::active(),'version'=>2,'effective_week'=>ArcadeRunService::config()['effective_week'],'energy'=>EnergyService::state($uid),'rules'=>ArcadeRunService::config()],'ui_preferences'=>self::uiPreferences($uid),'bot_updates'=>self::botUpdates($uid)['on'],'ads_ready'=>(bool)(self::optional(fn()=>AdService::ready(),'ads')??false)||IdentityService::demoContext(),'rewarded_ads'=>self::optional(fn()=>AdService::publicConfig(),'rewarded_providers'),'wallet_ready'=>strlen($GLOBALS['pald_config']['encryption_key'])>0,'money_rules'=>WalletService::rules(),'lounge_funded'=>true,'timezone'=>'Asia/Manila','server_time'=>gmdate('c'),'other_apps'=>[['name'=>'Learnify','url'=>'https://t.me/learnifyapp_bot','bot'=>'learnifyapp_bot','logo'=>'../app/assets/img/apps/learnify.png','description'=>'A little learning, every day.'],['name'=>'Hearnify','url'=>'https://t.me/hearnify_bot','bot'=>'hearnify_bot','logo'=>'../app/assets/img/apps/hearnify.png','description'=>'Make time to listen.']]];}
 /** The Waiz platform rate table (₱60 = $1, plus the operator's overrides) when Pald Earn has no dated rate of its own. */
 /** Social proof from the original brief: single prizes worth at least $1 (ranking, Piggy team, raffle) in the last 48 hours,
  *  masked names, newest first. One shared 60-second cache; each caller only learns which wins are its own. */
 public static function bigWins(int $uid): array {
  $c=DB::one("SELECT payload FROM pe_cache_v2 WHERE k='bigwins' AND expires_at>UTC_TIMESTAMP()");
  if($c)$list=json_decode($c['payload'],true)?:[];
  else{$list=[];
   foreach(DB::all("SELECT l.id,l.user_id,l.kind,l.business_key,l.created_at,u.username FROM pe_ledger l JOIN pe_users u ON u.id=l.user_id WHERE l.kind IN ('ranking_award','team_award','raffle_prize','room_prize','team_rank_prize') ORDER BY l.id DESC LIMIT 60") as $r){
    if(strtotime($r['created_at'].' UTC')<time()-172800)break;
    $nano=0;$amt=[];foreach(DB::all('SELECT asset,delta FROM pe_entries WHERE transaction_id=? AND owner=?',[$r['id'],'user:'.$r['user_id']]) as $e){$nano+=(int)$e['delta']*(LedgerService::VALUE[$e['asset']]??0);$amt[$e['asset']]=($amt[$e['asset']]??0)+(int)$e['delta'];}
    if($nano<1000000000)continue;$key=explode(':',(string)$r['business_key']);
    $list[]=['id'=>(int)$r['id'],'user_id'=>(int)$r['user_id'],'name'=>BotService::mask((string)$r['username']),'kind'=>$r['kind'],'board'=>$r['kind']==='ranking_award'?(string)($key[2]??''):'','gold'=>(int)($amt['gold']??0),'blue'=>(int)($amt['blue']??0),'usd_nano'=>$nano];
    if(count($list)>=5)break;}
   DB::run("INSERT INTO pe_cache_v2(k,payload,expires_at) VALUES('bigwins',?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 60 SECOND)) ON DUPLICATE KEY UPDATE payload=VALUES(payload),expires_at=VALUES(expires_at)",[DB::json($list)]);}
  return array_map(function(array $w)use($uid){$w['self']=(int)$w['user_id']===$uid;unset($w['user_id']);return $w;},$list);
 }
 /** Extras on the home payload must never block the app from opening: a failure is logged and the extra is left out. */
 /** A start-up section that may fail without blocking the app: null instead, recorded in Audit › Server health as degraded. */
 private static function optional(callable $f,string $part='extra'): mixed {try{return $f();}catch(\Throwable $e){ErrorLog::record($e,'bootstrap:'.$part,'',null,'soft');return null;}}
 private static function platformRate(string $currency): ?array {if(!function_exists('waizCurrencyTable')){$f=dirname(__DIR__,2).'/waiz-locale.php';if(!is_file($f))return null;require_once $f;}try{$t=waizCurrencyTable();}catch(\Throwable){return null;}$rate=(float)($t[$currency]['rate']??0);$usd=(float)($t['USD']['rate']??0);if($rate<=0||$usd<=0)return null;return ['currency'=>$currency,'rate_million'=>(int)round($rate/$usd*1000000),'symbol'=>$t[$currency]['symbol']??'','source'=>'Waiz rate (₱60 = $1)','as_of'=>gmdate('Y-m-d'),'usable'=>true,'stale'=>false];}
 /** Country → the language a player sees until they choose one (2026-10-31): the country's own language when the app
  *  has it. The Philippines stays English (its instructions and hints use Filipino); other countries: English. */
 public const COUNTRY_LANG=['ID'=>'id','TH'=>'th','MY'=>'ms','BN'=>'ms'];
 /** Telegram's app language wins when Pald Earn speaks it (an Indonesian living in Malaysia reads Indonesian), then the country. */
 public static function langFor(string $cc,string $tg=''): string {
  $code=strtolower(explode('-',str_replace('_','-',trim($tg)))[0]);
  $lang=['id'=>'id','in'=>'id','th'=>'th','ms'=>'ms','fil'=>'fil','tl'=>'fil'][$code]??(self::COUNTRY_LANG[strtoupper($cc)]??'en');
  return isset($GLOBALS['pald_config']['languages'][$lang])?$lang:'en';
 }
 private static function localeLib(): void {if(!function_exists('waizRequestCountryHint')){$f=dirname(__DIR__,2).'/waiz-locale.php';if(is_file($f))require_once $f;}}
 private static function currencyFor(string $cc): string {$cur=function_exists('waizCurrencyForCountry')?waizCurrencyForCountry($cc):'USD';return in_array($cur,$GLOBALS['pald_config']['currencies'],true)?$cur:'USD';}
 /** At sign-in (2026-10-31): a CDN country header (free, never a network call) fixes a not-yet-known country before the
  *  first screen, so nobody sees pesos or Filipino by default; the language follows Telegram or the country until the
  *  player chooses one in Settings. The IP lookup stays in autoLocale(), after the app is shown. */
 public static function initLocale(int $uid,string $tgLang=''): void {
  $p=DB::one('SELECT language,country,locale_auto,lang_auto,country_source,tg_lang FROM pe_profiles WHERE user_id=?',[$uid]);if(!$p)return;
  $tgLang=mb_substr(trim($tgLang),0,12);$country=$p['country_source']==='default'?'':(string)$p['country'];$set=[];
  if($tgLang!==''&&$tgLang!==(string)$p['tg_lang'])$set['tg_lang']=$tgLang;
  if((int)$p['locale_auto']&&$country===''){self::localeLib();$cc=function_exists('waizRequestCountryHint')?waizRequestCountryHint():'';
   if($cc!==''){$set+=['country'=>$cc,'currency'=>self::currencyFor($cc),'country_source'=>'geo'];$country=$cc;}}
  if((int)$p['lang_auto']){$lang=self::langFor($country,$tgLang!==''?$tgLang:(string)$p['tg_lang']);if($lang!==$p['language'])$set['language']=$lang;}
  if(!$set)return;
  DB::run('UPDATE pe_profiles SET '.implode(',',array_map(fn($k)=>$k.'=?',array_keys($set))).(isset($set['country'])?',geo_checked_at=UTC_TIMESTAMP()':'').' WHERE user_id=?',[...array_values($set),$uid]);
 }
 /** Country + display currency (and, until the player chooses one, the language) follow where the player is, until they pick their own in Settings. Checked weekly (6 h while unknown); never blocks boot (the client calls it after the app is shown). */
 public static function autoLocale(int $uid): array {$p=DB::one('SELECT language,country,currency,locale_auto,lang_auto,country_source,tg_lang,geo_checked_at FROM pe_profiles WHERE user_id=?',[$uid]);if(!$p)throw new \DomainException('Profile not found.');$same=['changed'=>false,'country'=>$p['country'],'currency'=>$p['currency'],'language'=>$p['language'],'country_known'=>$p['country_source']!=='default'];
  if(!(int)$p['locale_auto']||($p['geo_checked_at']&&strtotime($p['geo_checked_at'].' UTC')>time()-604800))return $same;
  self::localeLib();
  $cc=function_exists('waizDetectCountryShared')?waizDetectCountryShared():'';
  if($cc===''){DB::run('UPDATE pe_profiles SET geo_checked_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 162 HOUR) WHERE user_id=?',[$uid]);return $same;}
  $cur=self::currencyFor($cc);$lang=(int)$p['lang_auto']?self::langFor($cc,(string)$p['tg_lang']):(string)$p['language'];
  DB::run("UPDATE pe_profiles SET country=?,currency=?,language=?,country_source='geo',geo_checked_at=UTC_TIMESTAMP() WHERE user_id=? AND locale_auto=1",[$cc,$cur,$lang,$uid]);
  return ['changed'=>$cc!==$p['country']||$cur!==$p['currency']||$lang!==$p['language']||$p['country_source']==='default','country'=>$cc,'currency'=>$cur,'language'=>$lang,'country_known'=>true,'fx'=>self::fx($cur)];}
 /** Settings: a language the player picks stops following the country (lang_auto=0); a country or currency they pick
  *  stops the location check (locale_auto=0, country_source='user'). */
 public static function preferences(int $uid,array $in): array {$p=DB::profile($uid);$lang=(string)($in['language']??$p['language']);$country=(string)($in['country']??$p['country']);$currency=(string)($in['currency']??$p['currency']);$theme=(string)($in['theme']??$p['theme']);if(!isset($GLOBALS['pald_config']['languages'][$lang])||!preg_match('/^[A-Z]{2}$/D',$country)||!in_array($currency,$GLOBALS['pald_config']['currencies'],true)||!in_array($theme,['light','dark','system'],true))throw new \DomainException('Choose valid preferences.');$own=$country!==$p['country']||$currency!==$p['currency'];$ownLang=$lang!==$p['language'];DB::run('UPDATE pe_profiles SET language=?,country=?,currency=?,theme=?'.($own?",locale_auto=0,country_source='user'":'').($ownLang?',lang_auto=0':'').' WHERE user_id=?',[$lang,$country,$currency,$theme,$uid]);return ['saved'=>true,'fx'=>self::fx($currency)];}
 public static function uiPreferences(int $uid,?array $in=null): array {$old=DB::one('SELECT payload FROM pe_ui_preferences WHERE user_id=?',[$uid]);$base=['pins'=>[],'motion'=>'system','sound'=>true,'haptics'=>false,'volume'=>65];$p=$old?json_decode((string)$old['payload'],true):null;$p=is_array($p)?$p+$base:$base;if($in!==null){$p['pins']=array_slice(array_values(array_unique(array_intersect(array_keys($GLOBALS['pald_config']['games']),(array)($in['pins']??$p['pins'])))),0,8);foreach(['sound','haptics'] as $key)if(isset($in[$key]))$p[$key]=(bool)$in[$key];if(isset($in['volume']))$p['volume']=max(0,min(100,(int)$in['volume']));if(isset($in['motion'])&&in_array($in['motion'],['system','reduce','full'],true))$p['motion']=$in['motion'];DB::run('INSERT INTO pe_ui_preferences VALUES(?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE payload=VALUES(payload),updated_at=UTC_TIMESTAMP()',[$uid,DB::json($p)]);}return $p;}
 /** Ledger rows with the exact signed change to this player's own accounts (pe_entries), so every row can show a real amount. */
 /** "Suggest a Game": players send a named idea (3 a day); the dashboard lists them under Support. */
 public static function suggest(int $uid,array $in): array {$title=trim((string)($in['title']??''));$idea=trim((string)($in['idea']??''));if(mb_strlen($title)<3||mb_strlen($title)>80||mb_strlen($idea)<10||mb_strlen($idea)>1000)throw new \DomainException('Name your idea (3–80 characters) and describe it (10–1,000 characters).');if((int)DB::one('SELECT COUNT(*) n FROM pe_suggestions_v2 WHERE user_id=? AND created_at>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY)',[$uid])['n']>=3)throw new \DomainException('You can send 3 ideas a day. Thank you!');DB::run('INSERT INTO pe_suggestions_v2(user_id,title,idea,created_at) VALUES(?,?,?,UTC_TIMESTAMP())',[$uid,$title,$idea]);return ['received'=>true];}
 public static function history(int $uid,int $before=PHP_INT_MAX): array {$tx=DB::all('SELECT id,kind,data_json,created_at FROM pe_ledger WHERE user_id=? AND id<? ORDER BY id DESC LIMIT 30',[$uid,$before]);if($tx){$ids=array_map('intval',array_column($tx,'id'));$deltas=[];foreach(DB::all('SELECT transaction_id,asset,SUM(delta) d FROM pe_entries WHERE owner=? AND transaction_id IN ('.implode(',',$ids).') GROUP BY transaction_id,asset',['user:'.$uid]) as $e)$deltas[(int)$e['transaction_id']][$e['asset']]=(string)$e['d'];foreach($tx as &$t)$t['deltas']=$deltas[(int)$t['id']]??(object)[];unset($t);}return ['transactions'=>$tx,'runs'=>DB::all('SELECT id,game,mode,metric,normalized,valid,finished_at FROM pe_game_runs WHERE user_id=? ORDER BY started_at DESC LIMIT 30',[$uid])];}
}
