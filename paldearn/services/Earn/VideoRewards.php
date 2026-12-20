<?php
declare(strict_types=1);
namespace PaldEarn;
final class AdService {
 /** Default Adsgram Rewarded block for Pald Earn; the dashboard can change it (Ads › Adsgram). */
 public const ADSGRAM_BLOCK='55203';
 /** The second Rewarded block (owner, 2026-11-20: Pald Earn's 60810). A player's AdsGram videos alternate block 1 /
  *  block 2; Ads › Adsgram can change it, or clear it to play block 1 only. */
 public const ADSGRAM_BLOCK2='60810';
 /** A Rewarded video cannot finish faster than this; an instant "completion" is refused. */
 public const ADSGRAM_MIN_SECONDS=5;
 /** RichAds publisher/app IDs from the supplied Pald Earn tag. */
 public const RICHADS_PUB='1023149';
 public const RICHADS_APP='9640';
 /** Pald Earn's previous app ID; upgrade saved settings that still carry it. */
 private const LEGACY_RICHADS_APP='9402';
 /** A RichAds creative cannot complete faster than this either. */
 public const RICHADS_MIN_SECONDS=5;
 /** When a provider has nothing to show, the same attempt moves to the first of these that is serving. */
 private const FALLBACK=['adsgram'=>['monetag','richads'],'monetag'=>['adsgram','richads'],'richads'=>['monetag','adsgram']];
 public static function liveSwitch(): bool {
  return (bool)(ProductService::setting('ads_live',['on'=>!empty($GLOBALS['pald_config']['ads_enabled'])])['on']??false);
 }
 /** enabled = Adsgram takes every other rewarded ad (it can be on while the block is in moderation: when Adsgram has no
  *  banner the same tap moves to Monetag). approved = the operator's record of Adsgram's decision. require_callback =
  *  pay only after Adsgram's optional server Reward URL also arrives (Adsgram suggests it above ~50k daily users). */
 public static function adsgramConfig(): array {
  $c=array_replace(['enabled'=>true,'approved'=>true,'block_id'=>self::ADSGRAM_BLOCK,'block_id2'=>self::ADSGRAM_BLOCK2,'require_callback'=>false],(array)(ProductService::setting('adsgram_rewarded',[])?:[]));
  if(!preg_match('/^[1-9][0-9]{0,11}$/D',(string)$c['block_id']))$c['block_id']=self::ADSGRAM_BLOCK;
  $c['block_id']=(string)$c['block_id'];$c['enabled']=!empty($c['enabled']);$c['approved']=!empty($c['approved']);$c['require_callback']=!empty($c['require_callback']);
  // Block 2 is optional: empty (or the same ID as block 1) plays block 1 only.
  $c['block_id2']=(string)$c['block_id2'];if(!preg_match('/^[1-9][0-9]{0,11}$/D',$c['block_id2'])||$c['block_id2']===$c['block_id'])$c['block_id2']='';
  return $c;
 }
 /** Every Rewarded block a Pald Earn video may play (block 1, then block 2 when set). Proofs and Reward URL callbacks
  *  accept each; each block has its own signed Reward URL. */
 public static function adsgramBlocks(): array {$c=self::adsgramConfig();return array_values(array_filter([$c['block_id'],$c['block_id2']]));}
 /** The block a new AdsGram video plays (owner, 2026-11-20: "rewarded adsgram ads block 1 then next user click a button
  *  is block 2"): the block after this player's last successfully credited AdsGram video. */
 private static function nextAdsgramBlock(string $attemptId): string {
  $blocks=self::adsgramBlocks();if(count($blocks)<2)return $blocks[0];
  $last=DB::one("SELECT p.block_id FROM pe_ad_attempts_v2 a JOIN pe_ad_attempts_v2 p ON p.user_id=a.user_id
    AND p.provider='adsgram' AND p.status='credited' AND p.client_completed_at IS NOT NULL AND p.id<>a.id
    WHERE a.id=? ORDER BY p.client_completed_at DESC,p.id DESC LIMIT 1",[$attemptId]);
  $i=array_search((string)($last['block_id']??''),$blocks,true);
  return $blocks[$i===false?0:($i+1)%count($blocks)];
 }
 /** The Reward URL secret is bound to the block it was issued for. */
 private static function adsgramSecret(?string $block=null): string {
  $secret=(string)$GLOBALS['pald_config']['postback_secret'];
  return strlen($secret)>=32?hash_hmac('sha256','paldearn:adsgram:'.($block??self::adsgramConfig()['block_id']),$secret):'';
 }
 /** RichAds rewarded (2026-10-24): on by default with the issued IDs; Ads › RichAds can switch it off or change the IDs. */
 public static function richadsConfig(): array {
  $c=array_replace(['enabled'=>true,'pub_id'=>self::RICHADS_PUB,'app_id'=>self::RICHADS_APP],(array)(ProductService::setting('richads_rewarded',[])?:[]));
  if((string)$c['app_id']===self::LEGACY_RICHADS_APP)$c['app_id']=self::RICHADS_APP;
  foreach(['pub_id'=>self::RICHADS_PUB,'app_id'=>self::RICHADS_APP] as $k=>$default)if(!preg_match('/^[1-9][0-9]{0,15}$/D',(string)$c[$k]))$c[$k]=$default;
  return ['enabled'=>!empty($c['enabled']),'pub_id'=>(string)$c['pub_id'],'app_id'=>(string)$c['app_id']];
 }
 public static function providers(): array {
  if(!self::liveSwitch())return [];
  $out=[];$secret=(string)$GLOBALS['pald_config']['postback_secret'];
  if(strlen($secret)>=32&&!empty($GLOBALS['pald_config']['sdk_url']))$out[]='monetag';
  $c=self::adsgramConfig();if($c['enabled']&&(!$c['require_callback']||self::adsgramSecret($c['block_id'])!==''))$out[]='adsgram';
  $rich=self::richadsConfig();if($rich['enabled']&&$rich['pub_id']!==''&&$rich['app_id']!=='')$out[]='richads';
  return $out;
 }
 public static function ready(): bool {return (bool)self::providers();}
 public static function publicConfig(): array {
  $r=self::richadsConfig();
  return ['providers'=>self::providers(),'zone'=>(string)$GLOBALS['pald_config']['zone'],'sdk_url'=>(string)$GLOBALS['pald_config']['sdk_url'],'block_id'=>self::adsgramConfig()['block_id'],'adsgram_sdk_url'=>'https://'.'sad.adsgram.ai/js/sad.min.js','adsgram_min_seconds'=>self::ADSGRAM_MIN_SECONDS,
   'richads_pub_id'=>$r['pub_id'],'richads_app_id'=>$r['app_id'],'richads_min_seconds'=>self::RICHADS_MIN_SECONDS];
 }
 /**
  * The RichAds tag for the page head — the tag RichAds issued (tg-ob.js, then new TelegramAdsController().initialize({pubId,
  * appId})) — loaded from our verified copy of tg-ob.js with richinfo.co as the fallback, exactly as Learnify and Hearnify load
  * it (shared/ad-management.php), then the shared adapter (shared/waiz-richads.js) that plays one rewarded creative and reports
  * its completion. Nothing is loaded while RichAds is not serving. Read from Pald Earn's own settings: no main-database call.
  */
 public static function headTags(string $shared): string {
  if(!in_array('richads',self::providers(),true))return '';
  $c=self::richadsConfig();$base=rtrim($shared,'/');$root=dirname(__DIR__,3).'/shared';
  $copy='';$refresh='';
  try{require_once $root.'/richads-sdk-cache.php';$st=\waizRichAdsSdkState();if(!empty($st['usable']))$copy=$base.'/vendor/tg-ob.js?v='.(int)$st['mtime'];if(!empty($st['due']))$refresh=$base.'/richads-sdk.php';}
  catch(\Throwable $e){error_log('Pald RichAds SDK copy: '.$e->getMessage());}
  $flags=JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT;
  $init=json_encode(['pubId'=>$c['pub_id'],'appId'=>$c['app_id']],$flags);
  $remote='https://'.'richinfo.co/richpartners/telegram/js/tg-ob.js';$first=$copy?:$remote;$fallback=$first===$remote?'':$remote;
  $cfg=['app'=>'paldearn','enabled'=>true,'pubId'=>$c['pub_id'],'appId'=>$c['app_id'],'debug'=>false,'formats'=>['video','playable','mixed','interstitial'],
   'monetag'=>false,'adsgram'=>false,'valuedOnly'=>true,'demo'=>false,'beacon'=>'','confirmationUrl'=>'','copy'=>['nativeHint'=>'Tap the ad to collect your reward'],
   'sdkUrl'=>$copy,'sdkRefresh'=>$refresh];
  $adapter='<'.'script src="'.htmlspecialchars($base.'/waiz-richads.js?v='.(int)@filemtime($root.'/waiz-richads.js'),ENT_QUOTES).'" defer></script>';
  // The operator's own computer never loads a real ad network (invalid traffic). Locally only the config and the adapter
  // are printed: Demo Center's stand-in controller (shared/demo-ads.js, ?demo=1) serves RichAds turns, and any other local
  // page falls back to Monetag. ?real_ads=1 loads the real SDK — the same rule as Learnify and Hearnify.
  require_once $root.'/local-demo.php';
  if(\waizDemoAdsActive()){$cfg['demo']=true;$cfg['sdkUrl']='';$cfg['sdkRefresh']='';return '<script>window.WAIZ_RICHADS_CONFIG='.json_encode($cfg,$flags).';</script>'.$adapter;}
  return '<script>window.waizRichAdsInit=function(){if(document.readyState==="loading"){if(!window.__waizRichDomWaiting){window.__waizRichDomWaiting=true;document.addEventListener("DOMContentLoaded",window.waizRichAdsInit,{once:true});}return;}'
   .'try{if(window.WaizRichAdsController)return;if(typeof window.TelegramAdsController!=="function")throw new Error("SDK constructor missing");'
   .'var c=new window.TelegramAdsController();window.WaizRichAdsController=c;window.__waizRichInit='.$init.';window.__waizRichPromise=Promise.resolve(c.initialize('.$init.'));'
   .'window.__waizRichPromise.catch(function(e){window.__waizRichFailed=String((e&&e.message)||e);});}catch(e){window.__waizRichFailed=String((e&&e.message)||e);}};'
   .'window.waizRichAdsLoadFallback=function(){if(window.__waizRichFallback)return;window.__waizRichFallback=true;var u='.json_encode($fallback).';if(!u){window.__waizRichFailed="load";return;}'
   .'var s=document.createElement("script");s.src=u;s.async=true;s.onload=function(){window.__waizRichSdkSource="richinfo";waizRichAdsInit();};s.onerror=function(){window.__waizRichFailed="load";};document.head.appendChild(s);};'
   .'window.WAIZ_RICHADS_CONFIG='.json_encode($cfg,$flags).';</script>'
   .'<'.'script src="'.htmlspecialchars($first,ENT_QUOTES).'" async onload="window.__waizRichSdkSource=\''.($first===$remote?'richinfo':'copy').'\';if(typeof window.TelegramAdsController===\'function\'){waizRichAdsInit();}else{waizRichAdsLoadFallback();}" onerror="waizRichAdsLoadFallback()"></script>'
   .$adapter;
 }
 public static function setRichads(array $in,string $actor,string $reason): array {
  $c=self::richadsConfig();
  foreach(['pub_id'=>'publisher ID','app_id'=>'app ID'] as $k=>$label)if(array_key_exists($k,$in)){$v=trim((string)$in[$k]);if(!preg_match('/^[1-9][0-9]{0,15}$/D',$v))throw new \DomainException('Enter the RichAds '.$label.' — digits only, from the tag RichAds issued.');$c[$k]=$v;}
  if(array_key_exists('enabled',$in))$c['enabled']=!empty($in['enabled']);
  ProductService::set('richads_rewarded',$c,$actor,$reason);
  return ['richads'=>self::richadsConfig()];
 }
 /** Rotate only through active, configured providers; keep the old adsgram2 value readable. */
 public static function nextTurn(string $last,array $providers): array {
  if($last==='adsgram2')$last='adsgram'; // Migrate the old second AdsGram turn.
  $cycle=array_values(array_intersect(['monetag','adsgram','richads'],$providers));
  if(!$cycle)return ['none','none'];
  $i=array_search($last,$cycle,true);$turn=$cycle[$i===false?0:($i+1)%count($cycle)];
  return [$turn,$turn];
 }
 public static function setLive(bool $on,string $actor,string $reason): array {
  if($on&&strlen((string)$GLOBALS['pald_config']['postback_secret'])<32)throw new \DomainException('Add the private postback secret first (protected/paldearn.local.php).');
  ProductService::set('ads_live',['on'=>$on],$actor,$reason);return ['live'=>$on];
 }
 public static function setAdsgram(array $in,string $actor,string $reason): array {
  $c=self::adsgramConfig();
  if(array_key_exists('block_id',$in)){$block=trim((string)$in['block_id']);if(!preg_match('/^[1-9][0-9]{0,11}$/D',$block))throw new \DomainException('Enter the Adsgram block ID — digits only, from "Copy BlockID" in partner.adsgram.ai (not the bot ID).');$c['block_id']=$block;}
  if(array_key_exists('block_id2',$in)){$block2=trim((string)$in['block_id2']);if($block2!==''&&!preg_match('/^[1-9][0-9]{0,11}$/D',$block2))throw new \DomainException('Enter the second Adsgram block ID — digits only, or leave it empty to play block 1 only.');$c['block_id2']=$block2;}
  foreach(['enabled','approved','require_callback'] as $k)if(array_key_exists($k,$in))$c[$k]=!empty($in[$k]);
  if($c['require_callback']&&self::adsgramSecret($c['block_id'])==='')throw new \DomainException('Requiring the Reward URL needs the private postback secret (protected/paldearn.local.php).');
  ProductService::set('adsgram_rewarded',['enabled'=>$c['enabled'],'approved'=>$c['approved'],'block_id'=>$c['block_id'],'block_id2'=>$c['block_id2'],'require_callback'=>$c['require_callback']],$actor,$reason);
  return ['adsgram'=>self::adsgramConfig()];
 }
 /** Secret URLs are returned only through the authenticated operator dashboard. */
 public static function setup(): array {
  $secret=(string)$GLOBALS['pald_config']['postback_secret'];$ok=strlen($secret)>=32;
  $base='https://waizearn.com/paldearn/api/';
  $path=$base.'monetag-postback.php?secret=';
  $q='&ymid={ymid}&zone_id={zone_id}&event_type={event_type}&reward_event_type={reward_event_type}&estimated_price={estimated_price}&telegram_id={telegram_id}';
  $last=DB::one('SELECT MAX(created_at) t FROM pe_postbacks_v2')['t']??null;
  $today=DB::one("SELECT COUNT(*) n,SUM(reward_type='valued') v FROM pe_postbacks_v2 WHERE created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY)");
  $ag=self::adsgramConfig();$agUrl=$base.'reward-video.php?userid=[userId]&block_id='.$ag['block_id'].'&secret=';
  $agUrl2=$ag['block_id2']!==''?$base.'reward-video.php?userid=[userId]&block_id='.$ag['block_id2'].'&secret=':'';
  return ['secret_ok'=>$ok,'live'=>self::liveSwitch(),'env'=>!empty($GLOBALS['pald_config']['ads_enabled']),
   'providers'=>self::providers(),'postback_url'=>$ok?$path.$secret.$q:'','postback_mask'=>$ok?$path.'••••••••••••'.$q:'Postback secret missing',
   'adsgram'=>$ag+['min_seconds'=>self::ADSGRAM_MIN_SECONDS],'adsgram_reward_url'=>$ok?$agUrl.self::adsgramSecret($ag['block_id']):'','adsgram_reward_mask'=>$ok?$agUrl.'••••••••••••':'Postback secret missing',
   'adsgram_reward_url2'=>$ok&&$agUrl2!==''?$agUrl2.self::adsgramSecret($ag['block_id2']):'','adsgram_reward_mask2'=>$agUrl2===''?'Block 2 is not set':($ok?$agUrl2.'••••••••••••':'Postback secret missing'),
   'richads'=>self::richadsConfig()+['min_seconds'=>self::RICHADS_MIN_SECONDS],
   'last_postback'=>$last,'postbacks_24h'=>(int)($today['n']??0),'valued_24h'=>(int)($today['v']??0),
   'sdk_tag'=>'<'.'script src="'.$GLOBALS['pald_config']['sdk_url'].'" data-zone="'.$GLOBALS['pald_config']['zone'].'" data-sdk="show_'.$GLOBALS['pald_config']['zone'].'"></'.'script>'];
 }
 /** Close the player's videos that stayed pending for 20 minutes (no network will confirm them any more). */
 private static function expireStale(int $uid): void {
  foreach(DB::all("SELECT id FROM pe_ad_attempts_v2 WHERE user_id=? AND status='pending' AND created_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 20 MINUTE)",[$uid]) as $old)self::fail($uid,$old['id'],'expired');
 }
 /** Called while holding the player's profile lock, before a video is issued.
  *  2026-11-18 (owner: "no need user to waiting for that confirmation, user can click again the watch ads button"): a tap
  *  never waits for another video's confirmation — the old "Your previous ad is still awaiting confirmation" refusal is
  *  gone. A video still pending keeps its chance: its network's confirmation credits it whenever it arrives. A button's own
  *  stuck or lost video is replaced by pairPlan(); every button keeps its own cooldown and limits, and the daily limit
  *  below still applies to every NEW ad (the second video of a pair belongs to an ad that already started). */
 public static function beforeAttempt(int $uid,?string $pair=null): void {
  self::expireStale($uid);
  if($pair===null)self::dayCapCheck($uid);
 }
 /** Ad Management's per-player daily limit (2026-11-06: 200 a day; 0 = none), counted in ads — a Monetag + AdsGram pair
  *  is one — started since Manila midnight and not failed. Called for every new ad, games and arcade included. */
 public static function dayCapCheck(int $uid): void {
  require_once dirname(__DIR__,3).'/shared/ad-management.php';
  $cap=\waizAdUserDayCap('paldearn');if($cap<=0)return;
  $n=(int)(DB::one("SELECT COUNT(DISTINCT COALESCE(pair_id,id)) n FROM pe_ad_attempts_v2 WHERE user_id=? AND status IN ('pending','credited') AND created_at>=?",[$uid,ProductService::dayStart()])['n']??0);
  if($n>=$cap)throw new \DomainException(\waizAdUserDayCapMessage($cap));
 }

 // ---------------------------------------------------------------- paired videos (2026-10-30, operator)
 /* One tap on a watch button = two rewarded videos, Monetag and then AdsGram, and the two count as ONE ad: one reward
    and one ad's value (1,000 pairs = $1). Paired buttons: Watch Lounge, the ranking pages, Spin Wheel, Pald Raffle and
    Key Rooms. Game ads (tools, chest bonus, round rewards, energy) stay one video, alternating networks. The reward is
    paid once, when BOTH videos are confirmed, whatever order the confirmations arrive in. A pair stays open
    PAIR_MINUTES: a second tap finishes one that stopped halfway, with no cooldown in between. Since 2026-11-20 a
    player's taps alternate: AdsGram only (a one-video "pair", videos = 1), then the pair (singleTurn). */
 public const PAIR_MINUTES=30;
 /** One ad's value (value_per_ad_nano: $0.0006 = 1,000 ads per $0.60, the Watch Value). Each video of a pair is half of it. */
 public static function adValue(array $a): int {
  $v=max(0,(int)(ArcadeRunService::config()['ads']['value_per_ad_nano']??600000));if(empty($a['pair_id']))return $v;
  if((int)($a['pair_seq']??1)===0)return $v; // the video of a one-video tap (2026-11-20) is a whole ad
  $h=intdiv($v,2);return (int)($a['pair_seq']??1)===2?$v-$h:$h;
 }
 /**
  * The button's open pair and the video its next tap plays (2026-11-18, owner: a tap never waits for a confirmation).
  * A pair needs one confirmed video of each half (seq 1 and seq 2):
  *  · a confirmed half stays and the other half plays. A stuck or lost video of that half — a Monetag postback that never
  *    came, an AdsGram video closed without its report — is REPLACED, so one more video finishes the pair instead of a
  *    new pair of two. A late confirmation of the replaced video still counts: pairCredit() completes a pair exactly
  *    once, a second confirmed video of the same half then only adds its own value (never a second reward);
  *  · nothing confirmed yet but the first video pending: the second plays (or replays) while the first one's
  *    confirmation is on its way — as before;
  *  · nothing confirmed and the first video failed: the pair is void and the tap starts a new one.
  * An AdsGram/RichAds video the player finished and that only waits for AdsGram's server callback ("Require Reward URL")
  * counts as in. Returns null (new pair) or [pair, seq, stale (pending, never finished, of that half), stuck (networks that
  * did not deliver that half), other (the confirmed half's network), last (this video completes the pair)].
  */
 private static function pairPlan(int $uid,string $placement,string $context,bool $lock): ?array {
  $for=$lock?' FOR UPDATE':'';
  $p=DB::one("SELECT * FROM pe_ad_pairs WHERE user_id=? AND placement=? AND context=? AND status='open' AND created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL ".self::PAIR_MINUTES." MINUTE) ORDER BY created_at DESC LIMIT 1".$for,[$uid,$placement,$context]);
  if(!$p)return null;
  if((int)($p['videos']??2)===1)return self::singlePlan($uid,$p,$lock);
  $done=[1=>null,2=>null];$in=[1=>false,2=>false];$open=[1=>[],2=>[]];$stuck=[1=>[],2=>[]];
  foreach(DB::all('SELECT id,pair_seq,status,provider,client_completed_at FROM pe_ad_attempts_v2 WHERE pair_id=? ORDER BY created_at DESC'.$for,[$p['id']]) as $r){
   $s=(int)$r['pair_seq'];if($s!==1&&$s!==2)continue;
   if($r['status']==='credited'){$done[$s]??=$r;$in[$s]=true;continue;}
   if($r['status']==='pending'&&$r['provider']!=='monetag'&&$r['client_completed_at']){$in[$s]=true;continue;}
   if($r['provider']==='monetag')$stuck[$s][]='monetag';
   if($r['status']==='pending')$open[$s][]=$r;
  }
  if($in[1]&&$in[2])return null;   // both halves in: pairCredit() closes the pair; a new tap starts a new one
  if($in[1]||$in[2]){$seq=$in[1]?2:1;return ['pair'=>$p,'seq'=>$seq,'stale'=>$open[$seq],'stuck'=>$stuck[$seq],'other'=>$done[3-$seq]['provider']??null,'last'=>true];}
  if($open[1])return ['pair'=>$p,'seq'=>2,'stale'=>$open[2],'stuck'=>$stuck[2],'other'=>(string)$open[1][0]['provider'],'last'=>false];
  if($lock){
   foreach($open[2] as $r)if($r['provider']!=='monetag')self::fail($uid,(string)$r['id'],'superseded');
   DB::run("UPDATE pe_ad_pairs SET status='void' WHERE id=?",[$p['id']]);
  }
  return null;
 }
 /** A one-video tap (pe_ad_pairs.videos = 1): its video confirmed — or an AdsGram/RichAds video finished that only waits
  *  for AdsGram's callback — means the tap is done (null: the next tap is a new ad); an unfinished video is REPLACED by
  *  the next tap (no new ad, no cooldown — like a pair's stuck half; a replaced Monetag video stays open for its late
  *  postback); every video failed makes the tap void (null). */
 private static function singlePlan(int $uid,array $p,bool $lock): ?array {
  $for=$lock?' FOR UPDATE':'';$open=[];$stuck=[];
  foreach(DB::all('SELECT id,status,provider,client_completed_at FROM pe_ad_attempts_v2 WHERE pair_id=? ORDER BY created_at DESC'.$for,[$p['id']]) as $r){
   if($r['status']==='credited'||($r['status']==='pending'&&$r['provider']!=='monetag'&&$r['client_completed_at']))return null;
   if($r['provider']==='monetag')$stuck[]='monetag';
   if($r['status']==='pending')$open[]=$r;
  }
  if($open)return ['pair'=>$p,'seq'=>0,'stale'=>$open,'stuck'=>$stuck,'other'=>null,'last'=>true,'single'=>true];
  if($lock)DB::run("UPDATE pe_ad_pairs SET status='void' WHERE id=?",[$p['id']]);
  return null;
 }
 /** The network a planned video plays from: the usual Monetag/AdsGram order, but a half whose Monetag video did not
  *  deliver (no postback, non-valued) is replaced from AdsGram (or RichAds) when one is serving, so it can finish now. */
 private static function planProvider(int $seq,?string $other,array $stuck,array $providers): string {
  $provider=self::pairedProvider($seq,$other,$providers);
  if($provider==='monetag'&&in_array('monetag',$stuck,true))foreach(['adsgram','richads'] as $alt)if(in_array($alt,$providers,true))return $alt;
  return $provider;
 }
 /** For a page: the button's pair that stopped halfway (the next tap plays its missing video), or null.
  *  first_done = one of its two videos is confirmed ("video 2 of 2 next"). */
 public static function pairState(int $uid,string $placement,string $context): ?array {
  $plan=self::pairPlan($uid,$placement,$context,false);if(!$plan||!empty($plan['single']))return null; // a one-video tap has no "video 2 of 2"
  $providers=self::providers();if(!$providers&&IdentityService::demoContext())$providers=['monetag'];
  return ['id'=>(string)$plan['pair']['id'],'next'=>$plan['seq'],'first_done'=>$plan['last'],'next_provider'=>$providers?self::planProvider($plan['seq'],$plan['other'],$plan['stuck'],$providers):'none'];
 }
 /** Issue a watch button's next video (inside the caller's transaction, profile locked): the open pair's missing video
  *  (pairPlan), or a new pair's first. $checkNew runs only for a new pair (cooldowns, daily limits); $issue($seq,$pair)
  *  creates the attempt (and its button row) and returns the attempt id. A replaced AdsGram/RichAds video can no longer
  *  be completed (one completable video per half); a replaced Monetag video stays open for its late postback. */
 public static function pairAttempt(int $uid,string $placement,string $context,callable $checkNew,callable $issue): array {
  if(!DB::get()->inTransaction())throw new \LogicException('Paired videos are issued inside the player transaction.');
  self::expireStale($uid);
  $plan=self::pairPlan($uid,$placement,$context,true);
  if($plan){
   $pair=(string)$plan['pair']['id'];$seq=(int)$plan['seq'];
   foreach($plan['stale'] as $r)if($r['provider']!=='monetag')self::fail($uid,(string)$r['id'],'superseded');
   $id=$issue($seq,$pair);
   DB::run($seq===2?'UPDATE pe_ad_pairs SET second_id=? WHERE id=?':'UPDATE pe_ad_pairs SET first_id=? WHERE id=?',[$id,$pair]);
   return self::bindPaired($id,$seq,$pair,$plan['other'],$plan['stuck'],(bool)$plan['last']);
  }
  $checkNew();self::beforeAttempt($uid);
  // A new tap: AdsGram only (seq 0) or the Monetag + AdsGram pair (seq 1, then 2) — the player's turn.
  $single=self::singleTurn($uid);$seq=$single?0:1;
  $pair=DB::id();$id=$issue($seq,$pair);
  DB::run("INSERT INTO pe_ad_pairs(id,user_id,placement,context,first_id,status,created_at".($single?',videos':'').") VALUES(?,?,?,?,?,'open',UTC_TIMESTAMP()".($single?',1':'').")",[$pair,$uid,$placement,$context,$id]);
  return self::bindPaired($id,$seq,$pair,null,[],$single);
 }
 /** Owner, 2026-11-20 ("sometimes the button is adsgram rewarded video only and some times its monetag and adsgram"):
  *  a player's taps on the paired buttons alternate — after a completed Monetag + AdsGram pair the next tap plays
  *  AdsGram ONLY (one video = one ad), after that the pair again. Monetag serves half as many impressions (a higher
  *  Monetag CPM) and every tap still pays one ad. Only a COMPLETED tap moves the turn (a skipped or failed video does
  *  not); a player's first tap is a pair. Needs AdsGram serving, else every tap is a pair as before. */
 private static function singleTurn(int $uid): bool {
  if(!in_array('adsgram',self::providers(),true)||!self::singleReady())return false;
  // pe_profiles.ad_turn: the kind of the last completed tap (2 = pair, 1 = AdsGram only, 0 = none yet), written by
  // pairCredit() under the profile lock this tap also holds.
  return (int)(DB::one('SELECT ad_turn FROM pe_profiles WHERE user_id=?',[$uid])['ad_turn']??0)===2;
 }
 /** Migrations 050 (pe_ad_pairs.videos) and 051 (pe_profiles.ad_turn) are in place — Schema::ensure() applies them
  *  before a request reaches here; until then every tap stays a pair. */
 private static ?bool $singleReady=null;
 private static function singleReady(): bool {
  if(self::$singleReady===null){try{self::$singleReady=(bool)DB::one("SHOW COLUMNS FROM pe_ad_pairs LIKE 'videos'")&&(bool)DB::one("SHOW COLUMNS FROM pe_profiles LIKE 'ad_turn'");}catch(\Throwable $e){self::$singleReady=false;}}
  return self::$singleReady;
 }
 /** Prefer a Monetag/Adsgram pair; use RichAds as the other provider when it is the available alternative. */
 private static function pairedProvider(int $seq,?string $first,array $providers): string {
  $providers=array_values(array_intersect(['monetag','adsgram','richads'],$providers));
  if(!$providers)return 'none';
  $preferred=$seq===1?'monetag':($first==='adsgram'?'monetag':'adsgram');
  if(in_array($preferred,$providers,true))return $preferred;
  if($seq===2)foreach($providers as $provider)if($provider!==$first)return $provider;
  return $providers[0];
 }
 /** Prefer Monetag first, then Adsgram; use RichAds as the other network when needed. pair.last = this video
  *  completes the pair once confirmed (the page plays nothing more on this tap). */
 private static function bindPaired(string $id,int $seq,string $pair,?string $other,array $stuck=[],bool $last=false): array {
  $providers=self::providers();if(!$providers&&IdentityService::demoContext())$providers=['monetag'];
  if(!$providers)throw new \DomainException('Rewarded ads are paused.');
  // seq 0 = a one-video tap: AdsGram (RichAds or Monetag only when AdsGram stopped serving since the tap began).
  $provider=$seq===0?(array_values(array_intersect(['adsgram','richads','monetag'],$providers))[0]??$providers[0]):self::planProvider($seq,$other,$stuck,$providers);
  $block=$provider==='adsgram'?self::nextAdsgramBlock($id):'';
  DB::run('UPDATE pe_ad_attempts_v2 SET provider=?,block_id=?,pair_id=?,pair_seq=?,ad_unit=0 WHERE id=?',[$provider,$block,$pair,$seq,$id]);
  return ['provider'=>$provider,'ymid'=>$id,'block_id'=>$block,'pair'=>['id'=>$pair,'seq'=>max(1,$seq),'of'=>$seq===0?1:2,'last'=>$last||$seq!==1]]+self::publicConfig();
 }
 /** A paired video confirmed: true when it completes its pair (the pair's other video is already confirmed). */
 private static function pairCredit(array &$a): bool {
  $p=DB::one('SELECT * FROM pe_ad_pairs WHERE id=? FOR UPDATE',[$a['pair_id']]);if(!$p)return true;
  $single=(int)($p['videos']??2)===1;
  if($p['status']==='complete'){
   // A late extra video of a one-video tap that is already paid (a replaced Monetag video's postback) counts its own
   // value as half an ad — like a pair's duplicate half — never a whole ad's value a second time.
   if($single&&(int)($a['pair_seq']??1)===0){$a['pair_seq']=1;DB::run('UPDATE pe_ad_attempts_v2 SET pair_seq=1 WHERE id=?',[$a['id']]);}
   return false;
  }
  // A one-video tap is complete with its first confirmed video; a pair needs one of each half.
  if(!$single&&!DB::one("SELECT id FROM pe_ad_attempts_v2 WHERE pair_id=? AND id<>? AND pair_seq<>? AND status='credited' LIMIT 1",[$a['pair_id'],$a['id'],(int)$a['pair_seq']]))return false;
  DB::run("UPDATE pe_ad_pairs SET status='complete',completed_at=UTC_TIMESTAMP() WHERE id=?",[$p['id']]);
  DB::run('UPDATE pe_ad_attempts_v2 SET ad_unit=1 WHERE id=?',[$a['id']]);$a['ad_unit']=1;
  // The player's next new tap takes the other kind (singleTurn).
  if(self::singleReady())DB::run('UPDATE pe_profiles SET ad_turn=? WHERE user_id=?',[$single?1:2,(int)$a['user_id']]);
  return true;
 }
 /** One server-owned turn across lounge, chest, energy, tools and round rewards.
  * Holding the profile lock prevents simultaneous attempts; only credit() advances
  * the last completed provider. The legacy preference argument is ignored. */
 public static function bindAttempt(int $uid,string $id,?string $prefer=null): array {
  $providers=self::providers();if(!$providers&&IdentityService::demoContext())$providers=['monetag'];
  if(!$providers)throw new \DomainException('Rewarded ads are paused.');
  $last=DB::one('SELECT rewarded_provider FROM pe_profiles WHERE user_id=?',[$uid])['rewarded_provider']??'';
  if(count($providers)>1){[$provider,$turn]=self::nextTurn((string)$last,$providers);}
  else{$provider=$providers[0];$turn=$provider;}
  $block=$provider==='adsgram'?self::nextAdsgramBlock($id):'';
  DB::run('UPDATE pe_ad_attempts_v2 SET provider=?,block_id=? WHERE id=?',[$provider,$block,$id]);
  // Advance only when a provider confirms a completed watch, never on a tap.
  return ['provider'=>$provider,'ymid'=>$id,'block_id'=>$block]+self::publicConfig();
 }
 /** The provider had nothing to show (Adsgram: no banner — e.g. a block in moderation — or its SDK failed before a video
  *  started; RichAds or Monetag: no fill). The same server-issued attempt moves to the next serving provider (FALLBACK),
  *  so the tap still ends in a video. Once per attempt, and never after a completion. */
 public static function rebind(int $uid,string $id,string $from='adsgram'): array {
  return DB::tx(function()use($uid,$id,$from){
   DB::profile($uid,true);$a=DB::one('SELECT * FROM pe_ad_attempts_v2 WHERE id=? AND user_id=? FOR UPDATE',[$id,$uid]);
   if(!$a||$a['status']!=='pending')throw new \DomainException('Ad request not found.');
   if(!isset(self::FALLBACK[$from]))throw new \DomainException('Unknown video provider.');
   if($a['provider']!==$from)return ['provider'=>(string)$a['provider'],'ymid'=>$id,'block_id'=>(string)$a['block_id']]+self::publicConfig();
   if($a['client_completed_at']||$a['callback_confirmed_at'])throw new \DomainException('This video is already awaiting confirmation.');
   if(str_starts_with((string)($a['failure_reason']??''),'fallback:'))throw new \DomainException('Both video providers are unavailable.');
   $providers=self::providers();if(!$providers&&IdentityService::demoContext())$providers=['monetag'];
   $next=null;foreach(self::FALLBACK[$from] as $p)if(in_array($p,$providers,true)){$next=$p;break;}
   if($next===null)throw new \DomainException('No video is available right now. Please try again in a moment.');
   $block=$next==='adsgram'?self::nextAdsgramBlock($id):'';
   DB::run('UPDATE pe_ad_attempts_v2 SET provider=?,block_id=?,failure_reason=? WHERE id=?',[$next,$block,'fallback:'.$from,$id]);
   // A no-fill changes this attempt, not the last completed provider.
   return ['provider'=>$next,'ymid'=>$id,'block_id'=>$block]+self::publicConfig();
  });
 }
 public static function fail(int $uid,string $id,string $reason): array {
  return DB::tx(function()use($uid,$id,$reason){
   DB::profile($uid,true);$a=DB::one('SELECT * FROM pe_ad_attempts_v2 WHERE id=? AND user_id=? FOR UPDATE',[$id,$uid]);
   if(!$a)throw new \DomainException('Ad request not found.');
   if($a['status']!=='pending')return ['status'=>$a['status'],'credited'=>$a['status']==='credited'];
   ArcadeAdService::cancelAttempt($a);RewardClaimService::resumeGame($uid,$id);LedgerService::release($a['offer_id']);
   DB::run("UPDATE pe_ad_attempts_v2 SET status=?,failure_reason=?,chest_id=NULL WHERE id=?",[$reason==='expired'?'expired':'failed',substr($reason,0,80),$id]);
   return ['status'=>$reason==='expired'?'expired':'failed','credited'=>false];
  });
 }
 public static function authorizeAdsgram(array $in): void {
  $block=(string)($in['block_id']??'');
  $secret=preg_match('/^[1-9][0-9]{0,11}$/D',$block)?self::adsgramSecret($block):'';
  if($secret===''||!hash_equals($secret,(string)($in['secret']??'')))throw new \RuntimeException('Unauthorized callback.',403);
  if(!in_array($block,self::adsgramBlocks(),true)||!preg_match('/^[1-9][0-9]{0,18}$/D',(string)($in['userid']??'')))throw new \DomainException('Invalid callback.');
 }
 public static function adsgramCallback(array $in): array {
  self::authorizeAdsgram($in);
  // Several AdsGram videos may be open at once since 2026-11-18 (a tap never waits): the one the player finished and
  // that still waits for this callback goes first, then the newest as before.
  $a=DB::one("SELECT a.id,a.user_id FROM pe_ad_attempts_v2 a JOIN pe_users u ON u.id=a.user_id WHERE u.tg_id=? AND a.provider='adsgram' AND a.block_id=? AND a.status IN ('pending','credited') AND a.created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 20 MINUTE) ORDER BY (a.status='pending' AND a.client_completed_at IS NOT NULL AND a.callback_confirmed_at IS NULL) DESC,a.created_at DESC,(a.status='pending') DESC,a.id DESC LIMIT 1",[$in['userid'],(string)$in['block_id']]);
  if(!$a)return ['matched'=>false];
  return DB::tx(function()use($a){
   DB::profile((int)$a['user_id'],true);$watch=DB::one('SELECT * FROM pe_ad_attempts_v2 WHERE id=? FOR UPDATE',[$a['id']]);
   if($watch['status']==='credited')return ['credited'=>true,'duplicate'=>true];
   if($watch['status']!=='pending')return ['matched'=>false];
   DB::run('UPDATE pe_ad_attempts_v2 SET callback_confirmed_at=COALESCE(callback_confirmed_at,UTC_TIMESTAMP()) WHERE id=?',[$a['id']]);
   return self::credit(['ymid'=>$a['id'],'provider'=>'adsgram','event_type'=>'impression','reward_event_type'=>'valued'],0);
  });
 }
 /** Adsgram's show() resolves {done:true,error:false} only after a Rewarded video was watched to the end. That completion,
  *  on a single-use server-issued attempt for the same block, pays once. With "Require Reward URL" on, the payment waits
  *  for Adsgram's server callback as well. */
 public static function completeAdsgram(int $uid,string $id,array $proof): array {
  if(($proof['done']??null)!==true||($proof['error']??null)!==false)throw new \DomainException('The rewarded video was not completed.');
  $cfg=self::adsgramConfig();
  return DB::tx(function()use($uid,$id,$proof,$cfg){
   DB::profile($uid,true);$a=DB::one('SELECT * FROM pe_ad_attempts_v2 WHERE id=? AND user_id=? FOR UPDATE',[$id,$uid]);
   if(!$a||$a['provider']!=='adsgram'||(string)$a['block_id']!==(string)($proof['block_id']??''))throw new \DomainException('Ad request not found.');
   if($a['status']==='credited')return ['credited'=>true,'duplicate'=>true];
   if($a['status']!=='pending'||strtotime($a['created_at'].' UTC')<time()-1200)throw new \DomainException('Ad request expired.');
   if(strtotime($a['created_at'].' UTC')>time()-self::ADSGRAM_MIN_SECONDS)throw new \DomainException('The rewarded video was not completed.');
   DB::run('UPDATE pe_ad_attempts_v2 SET client_completed_at=COALESCE(client_completed_at,UTC_TIMESTAMP()) WHERE id=?',[$id]);
   if($cfg['require_callback']&&!$a['callback_confirmed_at'])return ['credited'=>false,'status'=>'pending'];
   return self::credit(['ymid'=>$id,'provider'=>'adsgram','event_type'=>'impression','reward_event_type'=>'valued'],0);
  });
 }
 /** A completion the client reports (Adsgram or RichAds), routed by the provider the server bound the attempt to. */
 public static function complete(int $uid,string $id,array $proof): array {
  $p=(string)(DB::one('SELECT provider FROM pe_ad_attempts_v2 WHERE id=? AND user_id=?',[$id,$uid])['provider']??'');
  return $p==='richads'?self::completeRichads($uid,$id,$proof):self::completeAdsgram($uid,$id,$proof);
 }
 /** RichAds has no server callback. Its SDK finishing a creative it drew (WaizRichAds.showRewarded → filled, after the
  *  creative's own timer) on a single-use attempt our server issued at least RICHADS_MIN_SECONDS earlier pays once — the
  *  Adsgram rule. The confirmed watch then funds Pald Earn like every other ad: credit() → BudgetService::allocateAd. */
 public static function completeRichads(int $uid,string $id,array $proof): array {
  if(($proof['filled']??null)!==true||($proof['format']??null)!=='video'||(int)($proof['duration_ms']??0)<self::RICHADS_MIN_SECONDS*1000)throw new \DomainException('The rewarded video was not completed.');
  return DB::tx(function()use($uid,$id){
   DB::profile($uid,true);$a=DB::one('SELECT * FROM pe_ad_attempts_v2 WHERE id=? AND user_id=? FOR UPDATE',[$id,$uid]);
   if(!$a||$a['provider']!=='richads')throw new \DomainException('Ad request not found.');
   if($a['status']==='credited')return ['credited'=>true,'duplicate'=>true];
   if($a['status']!=='pending'||strtotime($a['created_at'].' UTC')<time()-1200)throw new \DomainException('Ad request expired.');
   if(strtotime($a['created_at'].' UTC')>time()-self::RICHADS_MIN_SECONDS)throw new \DomainException('The rewarded video was not completed.');
   DB::run('UPDATE pe_ad_attempts_v2 SET client_completed_at=COALESCE(client_completed_at,UTC_TIMESTAMP()) WHERE id=?',[$id]);
   return self::credit(['ymid'=>$id,'provider'=>'richads','event_type'=>'impression','reward_event_type'=>'valued'],0);
  });
 }
 /** Ranking videos (2026-10-30): 10 a day with ranking_gap_seconds between them (Pald Earn: 2 minutes, like the wheel),
  *  outside the shared optional-ad limit, and the network the next one plays from (Monetag ↔ AdsGram). */
 public static function rankingState(int $uid): array {
  require_once dirname(__DIR__,3).'/shared/ranking-ad-cooldown.php';
  $gap=max(30,min(3600,(int)(ArcadeRunService::config()['ads']['ranking_gap_seconds']??120)));
  return \waizRankingAdState(DB::get(),'paldearn',$uid,$gap)+['next_provider'=>self::nextProvider($uid)];
 }
 /** The network the player's next rewarded video comes from on the shared turn (a no-fill still moves to the other). */
 public static function nextProvider(int $uid): string {
  $providers=self::providers();if(!$providers)return IdentityService::demoContext()?'monetag':'none';
  if(count($providers)===1)return $providers[0];
  return self::nextTurn((string)(DB::one('SELECT rewarded_provider FROM pe_profiles WHERE user_id=?',[$uid])['rewarded_provider']??''),$providers)[0];
 }
 /** Called inside the existing per-user profile transaction at issue AND credit (a paired ranking video is held to
  *  the daily cap at credit too, 2026-10-31: a pair started before the cap filled cannot complete an 11th watch). */
 public static function checkRanking(int $uid): array {
  $state=self::rankingState($uid);
  if($state['daily_remaining']<=0)throw new \DomainException('All 10 ranking videos are used today. New watches unlock at midnight (Manila).');
  if($state['cooldown_seconds']>0)throw new \DomainException('This button is ready in '.$state['cooldown_seconds'].' seconds.');
  return $state;
 }
 public static function buttonCooldown(int $uid,string $game=''): int {
  if($game!=='')return self::rankingState($uid)['cooldown_seconds'];
  $gap=max(0,(int)(ArcadeRunService::config()['ads']['button_cooldown_seconds']??90));
  $last=DB::one("SELECT MAX(created_at) t FROM pe_ad_attempts_v2 WHERE user_id=? AND placement='lounge' AND COALESCE(ranking_game,'')=? AND status IN ('pending','credited')",[$uid,$game])['t']??null;
  return $last?max(0,$gap-(time()-strtotime($last.' UTC'))):0;
 }
 public static function attempt(int $uid,?string $chest,string $game='',string $button=''): array {
  if($game!==''&&!isset($GLOBALS['pald_config']['games'][$game]))throw new \DomainException('Choose a ranking game.');
  $scope=$game!==''?$game:($button==='ranking:global'?'global':'');
  return DB::tx(function()use($uid,$chest,$scope){
   $profile=DB::profile($uid,true);
   if($profile['status']!=='active')throw new \DomainException('New ad rewards are paused for this account. Your earned balances remain available.');
   if(!self::ready()&&!IdentityService::demoContext())throw new \DomainException('Rewarded ads are awaiting provider setup. Base chests remain available.');
   // The shared optional attempts count ads (a pair once). Ranking videos have their own 10 a day instead.
   $cap=(int)(ArcadeRunService::config()['ads']['attempts']??15);
   $capCheck=function()use($uid,$cap){$n=(int)DB::one("SELECT COUNT(DISTINCT COALESCE(pair_id,id)) n FROM pe_ad_attempts_v2 WHERE user_id=? AND placement NOT IN ('claim','wheel','raffle','room') AND COALESCE(ranking_game,'')='' AND status NOT IN ('failed','expired') AND created_at>=?",[$uid,ProductService::dayStart()])['n'];
    if($n>=$cap)throw new \DomainException('Today’s '.$cap.' optional ad attempts are complete.');};
   $issue=function(int $seq=0,?string $pair=null)use($uid,$chest,$scope){
    $offer=LedgerService::reserve($uid,'ad',0);$team=TeamService::current($uid);$id=DB::id();
    DB::run('INSERT INTO pe_ad_attempts_v2(id,user_id,placement,chest_id,team_id,week,offer_id,ranking_game,created_at) VALUES(?,?,?,?,?,?,?,?,UTC_TIMESTAMP())',[$id,$uid,$chest?'chest':'lounge',$chest,$team['id']??null,peWeekMonday(),$offer,$scope!==''?$scope:null]);
    if($team)DB::run('INSERT INTO pe_ad_rosters_v2(attempt_id,roster_json) VALUES(?,?)',[$id,DB::json(TeamService::roster((int)$team['id'],peWeekMonday()))]);
    return $id;};
   if($chest){
    // A chest bonus belongs to the game: one video, alternating networks.
    self::beforeAttempt($uid);$capCheck();
    $c=DB::one('SELECT id FROM pe_chests WHERE id=? AND user_id=? AND ad_eligible=1 AND expires_at>UTC_TIMESTAMP()',[$chest,$uid]);
    if(!$c)throw new \DomainException('This chest has no ad bonus.');
    if(DB::one('SELECT id FROM pe_ad_attempts_v2 WHERE chest_id=?',[$chest]))throw new \DomainException('This chest’s ad offer was already started.');
    return self::bindAttempt($uid,$issue())+['points'=>25,'button_cooldown_seconds'=>0];
   }
   // Watch Lounge and the ranking pages: one tap = Monetag + AdsGram = one ad.
   $out=self::pairAttempt($uid,'lounge',$scope!==''?'ranking:'.$scope:'lounge',function()use($uid,$scope,$capCheck){
    if($scope!==''){self::checkRanking($uid);return;}
    $capCheck();if(($wait=self::buttonCooldown($uid,''))>0)throw new \DomainException('This button is ready in '.$wait.' seconds. Other ad buttons remain available.');
   },$issue);
   return $out+['points'=>25,'button_cooldown_seconds'=>$scope!==''?0:90]+($scope!==''?['ranking_ads'=>self::rankingState($uid)]:[]);
  });
 }
 public static function decimalNano(string $value): int {if(!preg_match('/^(\d{1,5})(?:\.(\d{1,9}))?$/D',$value,$m))throw new \DomainException('Invalid estimated price.');return (int)$m[1]*1000000000+(int)str_pad($m[2]??'',9,'0');}
 public static function callback(array $in): array {$secret=$GLOBALS['pald_config']['postback_secret'];if(strlen($secret)<32||!hash_equals($secret,(string)($in['secret']??'')))throw new \RuntimeException('Unauthorized callback.',403);if(($in['zone_id']??'')!=='11249225'||!preg_match('/^[a-f0-9]{32}$/D',(string)($in['ymid']??''))||!in_array($in['event_type']??'',['impression','click'],true)||!in_array($in['reward_event_type']??'',['valued','non_valued'],true))throw new \DomainException('Invalid callback.');$price=trim((string)($in['estimated_price']??''));$estimate=$price===''?0:self::decimalNano($price);return self::credit($in,$estimate);}
 /** Local demo only: Demo Center's 3-second stand-in ad has no Monetag server, so this sends the valued postback Monetag would send, through the same crediting path. */
 public static function demoPostback(int $uid,string $id): array {if(!IdentityService::demoContext())throw new \RuntimeException('Not found.',404);if(!DB::one('SELECT id FROM pe_ad_attempts_v2 WHERE id=? AND user_id=?',[$id,$uid]))throw new \DomainException('Unknown ad attempt.');if(!DB::one('SELECT id FROM pe_ad_attempts_v2 WHERE id=? AND created_at<=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 3 SECOND)',[$id]))throw new \DomainException('The local demo ad is still playing.');DB::run('UPDATE pe_ad_attempts_v2 SET client_completed_at=UTC_TIMESTAMP(),callback_confirmed_at=UTC_TIMESTAMP() WHERE id=?',[$id]);$provider=DB::one('SELECT provider FROM pe_ad_attempts_v2 WHERE id=?',[$id])['provider'];return self::credit(['ymid'=>$id,'provider'=>$provider,'event_type'=>'impression','reward_event_type'=>'valued'],0);}
 private static function credit(array $in,int $estimate): array {return DB::tx(function()use($in,$estimate){$owner=DB::one('SELECT user_id FROM pe_ad_attempts_v2 WHERE id=?',[$in['ymid']]);if(!$owner)throw new \DomainException('Unknown ad attempt.');$p=DB::profile((int)$owner['user_id'],true);$a=DB::one('SELECT * FROM pe_ad_attempts_v2 WHERE id=? FOR UPDATE',[$in['ymid']]);if($a['provider']!==($in['provider']??'monetag'))throw new \DomainException('Provider mismatch.');if(in_array($a['provider'],['adsgram','richads'],true)&&(!$a['client_completed_at']||($a['provider']==='adsgram'&&self::adsgramConfig()['require_callback']&&!$a['callback_confirmed_at'])))return ['credited'=>false,'status'=>'pending'];if(!empty($in['telegram_id'])&&(string)$p['tg_id']!==(string)$in['telegram_id'])throw new \DomainException('Account mismatch.');$fingerprint=hash('sha256',implode('|',[$a['id'],$a['provider'],$in['event_type'],$in['reward_event_type'],$estimate]));DB::run('INSERT IGNORE INTO pe_postbacks_v2(fingerprint,attempt_id,event_type,reward_type,estimate_nano,created_at) VALUES(?,?,?,?,?,UTC_TIMESTAMP())',[$fingerprint,$a['id'],$in['event_type'],$in['reward_event_type'],$estimate]);if($a['status']==='credited')return ['credited'=>true,'duplicate'=>true];if($in['reward_event_type']==='valued'&&$a['placement']==='lounge'&&!empty($a['ranking_game'])){if(empty($a['pair_id']))self::checkRanking((int)$a['user_id']);elseif(self::rankingState((int)$a['user_id'])['daily_remaining']<=0)throw new \DomainException('All 10 ranking videos are used today. New watches unlock at midnight (Manila).');}if($in['reward_event_type']!=='valued'){DB::run("UPDATE pe_ad_attempts_v2 SET status='non_valued' WHERE id=? AND status='pending'",[$a['id']]);ArcadeAdService::cancelAttempt($a);RewardClaimService::resumeGame((int)$a['user_id'],$a['id']);LedgerService::release($a['offer_id']);return ['credited'=>false,'status'=>'non_valued'];}
  if($a['provider']==='monetag'&&in_array($a['status'],['failed','expired'],true)){
   $replacement=LedgerService::reserve((int)$a['user_id'],'late-confirmed-ad',0);
   if(!$replacement)throw new \LogicException('Unable to reopen the confirmed ad attempt.');
   LedgerService::release($a['offer_id']);$a['offer_id']=$replacement;$a['status']='pending';
   DB::run("UPDATE pe_ad_attempts_v2 SET status='pending',offer_id=? WHERE id=?",[$replacement,$a['id']]);
  }
  if($a['status']!=='pending')throw new \DomainException('Resolved attempt requires reconciliation.');DB::run('UPDATE pe_profiles SET rewarded_provider=? WHERE user_id=?',[$a['provider'],(int)$a['user_id']]);
  // A paired video pays its button's reward only when it completes the pair (both videos confirmed = one ad).
  $unit=empty($a['pair_id'])||self::pairCredit($a);
  if(DB::one('SELECT attempt_id FROM pe_room_task_ads WHERE attempt_id=?',[$a['id']]))return RoomService::grantTaskFallbackAd($a,$estimate,$unit);
  if(DB::one('SELECT attempt_id FROM pe_partner_task_ads WHERE attempt_id=?',[$a['id']]))return PartnerTaskService::grantFallbackAd($a,$estimate,$unit);
  // Obsidian Mining (2026-11-12): its own requirement ledger; the pair counts once toward the quote or boost ticket.
  if(DB::one('SELECT attempt_id FROM pe_obs_ads WHERE attempt_id=?',[$a['id']]))return ObsidianService::grantAd($a,$estimate,$unit);
  if(DB::one('SELECT attempt_id FROM pe_wheel_ads WHERE attempt_id=?',[$a['id']]))return WheelService::grantAd($a,$estimate,$unit);if(DB::one('SELECT attempt_id FROM pe_raffle_ads WHERE attempt_id=?',[$a['id']]))return RaffleService::grantAd($a,$estimate,$unit);if(DB::one('SELECT attempt_id FROM pe_room_ads WHERE attempt_id=?',[$a['id']]))return RoomService::grantAd($a,$estimate,$unit);if(DB::one('SELECT attempt_id FROM pe_reward_claims WHERE attempt_id=?',[$a['id']]))return RewardClaimService::confirm($a,$estimate);if(DB::one('SELECT attempt_id FROM pe_arcade_ads WHERE attempt_id=?',[$a['id']]))return ArcadeAdService::grant($a,$estimate);// A pending watch reserves no money. Only a qualifying provider confirmation accrues ad income.
  // Credit status, revenue allocation, Points and referral backing commit together or all roll back.
  DB::run("UPDATE pe_ad_attempts_v2 SET status='credited',estimate_nano=?,valued_at=UTC_TIMESTAMP() WHERE id=?",[$estimate,$a['id']]);
  BudgetService::allocateAd($a['id']);
  // The first half of a pair: its value is counted, the Points and ranking boost come with the second video.
  if(!$unit){LedgerService::release($a['offer_id']);return ['credited'=>true,'pair'=>'half'];}
  $reserved=DB::one('SELECT amount_nano,status FROM pe_offers WHERE id=? AND user_id=? FOR UPDATE',[$a['offer_id'],(int)$a['user_id']]);
  if(($reserved['status']??'')!=='reserved')throw new \DomainException('This ad reward offer is no longer available.');
  // 25 Points plus the 3% referral backing they can trigger, at the current Points value.
  $bonusNano=25*LedgerService::VALUE['points']+intdiv(25*3*LedgerService::VALUE['points']+99,100);
  if((int)$reserved['amount_nano']<$bonusNano){
   LedgerService::release($a['offer_id']);
   $fundedOffer=LedgerService::reservePromotion((int)$a['user_id'],'ad',$bonusNano);
   if(!$fundedOffer)throw new \LogicException('The confirmed ad allocation cannot cover its Points reward.');
   $a['offer_id']=$fundedOffer;DB::run('UPDATE pe_ad_attempts_v2 SET offer_id=? WHERE id=?',[$fundedOffer,$a['id']]);
  }
  DB::run('UPDATE pe_offers SET expires_at=GREATEST(expires_at,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 1 DAY)) WHERE id=? AND status=\'reserved\'',[$a['offer_id']]);
  LedgerService::grant($a['offer_id'],(int)$a['user_id'],'ad:'.$a['id'],'ad_bonus',['points'=>25]);RankingService::creditAd($a['id']);DB::run('INSERT INTO pe_daily_v2(user_id,day,ads) VALUES(?,?,1) ON DUPLICATE KEY UPDATE ads=ads+1',[$a['user_id'],peToday()]);if($a['chest_id'])ReferralService::commission((int)$a['user_id'],25,'ad:'.$a['id']);
  ProgressionService::autoDaily((int)$a['user_id']);
  // The configured per-ad accrual is a receivable; it never inserts a cleared cash deposit.
  return ['credited'=>true];});}
}
