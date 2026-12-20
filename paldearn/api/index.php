<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require_once dirname(__DIR__,2).'/shared/adblock-guard.php';
use PaldEarn\{DB,IdentityService,ProductService,LedgerService,GameService,ProgressionService,ReferralService,RankingService,TeamService,SocialService,WalletService,AdService};
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');$requestId=DB::id();
try{
 if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST')throw new RuntimeException('POST required.',405);
 // QR screenshots are base64 JSON (up to 2.5 MB decoded); ordinary actions keep their small limit.
 $uploadLimit=4*1024*1024;
 if((int)($_SERVER['CONTENT_LENGTH']??0)>$uploadLimit)throw new RuntimeException('Choose a QR screenshot under 2.5 MB.',413);
 $raw=file_get_contents('php://input',false,null,0,$uploadLimit+1);
 if(strlen($raw)>$uploadLimit)throw new RuntimeException('Choose a QR screenshot under 2.5 MB.',413);
 $in=json_decode($raw,true,32,JSON_THROW_ON_ERROR);if(!is_array($in))throw new DomainException('Invalid request.');$route=(string)($in['action']??'');
 if(!in_array($route,['wallet.save','team.image'],true)&&strlen($raw)>65536)throw new RuntimeException('Request too large.',413);
 unset($raw);\PaldEarn\Schema::ensure();
 // waizearn.com sits behind Hostinger's CDN, so many players arrive from one edge address: that address only gets a
 // flood ceiling; the real sign-in limit is per verified Telegram account (the same fix Promoters needed on 10-07).
 if($route==='auth'){DB::rate('auth:ip:'.($_SERVER['REMOTE_ADDR']??''),600);$raw=(string)($in['init_data']??'');DB::rate('auth:tg:'.(int)(IdentityService::verify($raw)['user']['id']??0),20);$out=IdentityService::login($raw);}
 elseif($route==='demo.auth'){DB::rate('auth:'.($_SERVER['REMOTE_ADDR']??''),30);$out=IdentityService::demo((string)($in['as']??''));}
 else {$uid=IdentityService::requireUser();
 if($route==='adguard.report'){DB::rate('adguard:'.$uid,30);$out=waizAdGuardRecordVerdict('paldearn',$in,(string)$uid);$out['message']=waizAdGuardMessage('PaldEarn');echo DB::json(['ok'=>true,'data'=>$out,'request_id'=>$requestId]);exit;}
 if(!in_array($route,['adguard.report','bootstrap'],true)&&waizAdGuardBlocked('paldearn',(string)$uid,IdentityService::demoContext()))throw new DomainException('Supported ad providers could not be reached from this connection. Check your connection and any DNS or VPN filters, then try again.');
 \PaldEarn\InviteGuardService::seen($uid);/* invite guard (2026-11-13): this request's device */
 require_once dirname(__DIR__,2).'/shared/social-membership.php';
 if($route==='social'){
  DB::rate('social:'.$uid,20);
  $out=IdentityService::demoContext()?WaizSocial::preview('paldearn',$in):WaizSocial::dispatch(DB::get(),'paldearn',['id'=>$uid,'tg_id'=>DB::profile($uid)['tg_id']],$in);
  echo DB::json(['ok'=>true,'data'=>$out,'request_id'=>$requestId]);exit;
 }
 if(!IdentityService::demoContext()&&WaizSocial::protects('paldearn',$route,$in)&&!WaizSocial::allowed(DB::get(),$uid,(int)DB::profile($uid)['tg_id'])){
  http_response_code(403);echo DB::json(['ok'=>false,'join_required'=>true,'error'=>['code'=>'JOIN_REQUIRED','message'=>'Join the three channels to continue.']]);exit;
 }
 // A completed game is a natural weekly close checkpoint. Keep the high-rate
 // in-round/ad polling routes cheap, but let game.finish run the due ranking
 // settlement so a missing host cron cannot leave Monday's prizes waiting for
 // someone to open the ranking screen.
 if(!in_array($route,['game.action','game.reward','ad.complete','ad.status','reward.prepare'],true))\PaldEarn\MaintenanceService::tick();DB::rate('user:'.$uid.':'.($route==='game.action'?'game':'general'),$route==='game.action'?600:120);$peer=(int)($in['peer']??0);$team=(int)($in['team']??0);
 // Receipt email (2026-11-28): a withdrawal quote, redeem or legacy withdrawal needs one before it changes anything (services/RecoveryService.php).
 if(\PaldEarn\RecoveryService::startsCashout($route,$in))\PaldEarn\RecoveryService::needEmail($uid,$in);
 $out=match($route){
  'progress.state'=>ProgressionService::summary($uid), 'ui.preferences'=>ProductService::uiPreferences($uid,$in), 'bootstrap'=>ProductService::bootstrap($uid), 'preferences'=>ProductService::preferences($uid,$in), 'bot.updates'=>ProductService::botUpdates($uid,$in),
  'campaigns'=>\PaldEarn\CampaignService::state($uid), 'campaign.ack'=>\PaldEarn\CampaignService::acknowledge($uid,(int)($in['id']??0)),
  'heartbeat'=>ProgressionService::heartbeat($uid,!empty($in['active']),!empty($in['goals'])),
  'mission.state'=>ProgressionService::missions($uid),
  'game.prepare'=>\PaldEarn\ArcadeRunService::prepare($uid,(string)($in['game']??''),(string)($in['mode']??'ranked')),
  'game.ack'=>\PaldEarn\ArcadeRunService::start($uid,(string)($in['preparation']??'')),
  'game.refund'=>\PaldEarn\ArcadeRunService::refund($uid,(string)($in['id']??'')),
  'game.chest.resolve'=>\PaldEarn\ArcadeRunService::resolveChest($uid,(string)($in['run_id']??''),(string)($in['chest_id']??''),(string)($in['decision']??'')),
  'game.slots'=>\PaldEarn\ArcadeRunService::slots($uid,(string)($in['game']??'')), 'game.current'=>['run'=>\PaldEarn\ArcadeRunService::current($uid)], 'game.stats'=>\PaldEarn\ArcadeRunService::stats($uid,(string)($in['game']??'')),
  'energy'=>\PaldEarn\EnergyService::state($uid),'energy.claim'=>\PaldEarn\RewardClaimService::execute($uid,$route,$in,fn()=>\PaldEarn\EnergyService::claim($uid)),
  'arcade.ad'=>\PaldEarn\ArcadeAdService::attempt($uid,(string)($in['placement']??''),(string)($in['run_id']??''),(string)($in['tool']??''),(string)($in['game']??'')),
  'tool.activate'=>\PaldEarn\ArcadeAdService::activate($uid,(string)($in['run_id']??''),(string)($in['credit']??'')),
  'tool.resume'=>\PaldEarn\ArcadeAdService::resume($uid,(string)($in['run_id']??'')),
  'tool.status'=>\PaldEarn\ArcadeAdService::tools($uid,(string)($in['game']??'')),
  'game.start'=>GameService::start($uid,(string)($in['game']??''),(string)($in['mode']??'ranked')),
  'game.action'=>GameService::action($uid,(string)($in['id']??''),(array)($in['input']??[])),
  'game.boost'=>GameService::boost($uid,(string)($in['id']??'')),
  'game.finish'=>!empty($in['abandon'])?GameService::finish($uid,(string)($in['id']??''),true):\PaldEarn\RewardClaimService::execute($uid,$route,$in,fn()=>GameService::finish($uid,(string)($in['id']??''),false)),
  'game.result'=>\PaldEarn\ArcadeRunService::result($uid,(string)($in['id']??'')),
  'game.reward'=>\PaldEarn\RewardClaimService::execute($uid,$route,$in,fn()=>\PaldEarn\ArcadeRunService::claimReward($uid,(string)($in['id']??''))),
  'chest.claim'=>\PaldEarn\RewardClaimService::execute($uid,$route,$in,fn()=>GameService::claim($uid,(string)($in['id']??''))), 'chest.forfeit'=>GameService::forfeit($uid,(string)($in['id']??'')), 'suggest'=>ProductService::suggest($uid,$in), 'locale.auto'=>ProductService::autoLocale($uid), 'raffle'=>\PaldEarn\RaffleService::state($uid), 'raffle.join'=>\PaldEarn\RaffleService::join($uid), 'rooms'=>\PaldEarn\RoomService::state($uid), 'room.join'=>\PaldEarn\RoomService::join($uid), 'room.ad'=>\PaldEarn\RoomService::adAttempt($uid), 'team.rank'=>\PaldEarn\TeamRankService::state($uid,!empty($in['previous'])), 'raffle.ad'=>\PaldEarn\RaffleService::adAttempt($uid), 'raffle.draw'=>\PaldEarn\RaffleService::draw((string)($in['week']??''),$uid), 'ad.boost'=>RankingService::adBoost($uid),
  'mission.claim'=>($in['kind']??'')==='checkin'?ProgressionService::claim($uid,'checkin'):\PaldEarn\RewardClaimService::execute($uid,$route,$in,fn()=>ProgressionService::claim($uid,(string)($in['kind']??''))),
  'welcome.claim'=>\PaldEarn\RewardClaimService::execute($uid,$route,$in,fn()=>\PaldEarn\RewardClaimService::welcome($uid)),
  'reward.prepare'=>\PaldEarn\RewardClaimService::prepare($uid,(string)($in['claim_action']??''),(array)($in['claim_input']??[])),
  'ranking'=>RankingService::view($uid,(string)($in['board']??'global'),(($in['period']??'')==='previous'||!empty($in['previous']))),
  'referrals'=>ReferralService::state($uid), 'history'=>ProductService::history($uid,(int)($in['before']??PHP_INT_MAX)),
  'withdrawals.live'=>['withdrawals'=>WalletService::live()],
  'wallet'=>['live_withdrawals'=>WalletService::live(),'money_rules'=>WalletService::rules(),'allowance'=>WalletService::allowanceState($uid),'held_blue'=>(int)(DB::one("SELECT COALESCE(SUM(blue_micro),0) n FROM pe_withdrawals_v2 WHERE user_id=? AND status NOT IN ('paid','rejected','cancelled','refunded')",[$uid])['n']??0),'balances'=>LedgerService::balances($uid),'fx'=>ProductService::fx(DB::profile($uid)['currency']),'wallets'=>WalletService::wallets($uid),'withdrawals'=>WalletService::history($uid),'methods'=>WalletService::methods(),'selected'=>DB::profile($uid)['selected_method']],
  'wallet.select'=>selfSelect($uid,(string)($in['method']??'')), 'wallet.remove'=>WalletService::remove($uid,(string)($in['id']??'')), 'wallet.save'=>WalletService::save($uid,$in),
  'quote'=>WalletService::quote($uid,(string)($in['kind']??''),$in), 'shop.state'=>WalletService::shopState($uid), 'demo.tool'=>\PaldEarn\DemoService::tool($uid,(string)($in['op']??''),$in), 'quote.confirm'=>WalletService::confirm($uid,(string)($in['id']??'')),
  'withdraw.cancel'=>cancelWithdrawal($uid,(string)($in['id']??'')), 'legacy.withdraw'=>WalletService::legacyRequest($uid,$in),
  'legacy.holds'=>['holds'=>\PaldEarn\LegacyService::holds($uid)], 'legacy.release'=>\PaldEarn\LegacyService::refund($uid,(int)($in['id']??0)),
  'team'=>TeamService::state($uid), 'team.create'=>TeamService::create($uid,(string)($in['name']??'')), 'team.join'=>TeamService::join($uid,(string)($in['code']??'')), 'team.leave'=>TeamService::leave($uid), 'team.kick'=>TeamService::kick($uid,(int)($in['target']??0)),'team.vote'=>TeamService::vote($uid,$in), 'team.manage'=>TeamService::manage($uid,(string)($in['name']??''),!empty($in['rotate'])), 'team.image'=>TeamService::image($uid,(string)($in['image']??'')), 'team.view'=>TeamService::profile($uid,(int)($in['id']??0)),
  'friends'=>SocialService::friends($uid), 'friend'=>SocialService::friend($uid,(string)($in['operation']??''),$in),
  'messages'=>SocialService::messages($uid,$peer,$team,(int)($in['after']??0),(int)($in['before']??0)), 'message.send'=>SocialService::send($uid,$peer,$team,(string)($in['body']??'')), 'message.hide'=>SocialService::hideMessage($uid,(int)($in['id']??0)), 'conversation.mute'=>SocialService::mute($uid,$peer,!empty($in['muted'])), 'notification.manage'=>manageNotification($uid,$in), 'conversation.delete'=>SocialService::delete($uid,$peer),
  'ad.attempt'=>AdService::attempt($uid,isset($in['chest_id'])?(string)$in['chest_id']:null,(string)($in['game']??''),(string)($in['button']??'')),
  'ad.complete'=>AdService::complete($uid,(string)($in['id']??''),(array)($in['proof']??[])),
  'ad.failed'=>AdService::fail($uid,(string)($in['id']??''),(string)($in['reason']??'sdk_error')),
  'ad.rebind'=>AdService::rebind($uid,(string)($in['id']??''),(string)($in['from']??'adsgram')),
  'ad.demo_postback'=>AdService::demoPostback($uid,(string)($in['id']??'')),
  'ad.status'=>\PaldEarn\ArcadeAdService::status($uid,(string)($in['id']??'')),
  'wheel'=>\PaldEarn\WheelService::state($uid), 'wheel.ad'=>\PaldEarn\WheelService::adAttempt($uid), 'wheel.spin'=>wheelSpin($uid,(string)($in['id']??'')),
  'redeem'=>\PaldEarn\RedeemService::state($uid), 'redeem.request'=>\PaldEarn\RedeemService::request($uid,(string)($in['option']??''),(array)($in['details']??[])),
  'task'=>\PaldEarn\PartnerTaskService::state($uid,false,(int)($in['slot']??1),(string)($in['scope']??'watch_lounge')), 'task.arm'=>\PaldEarn\PartnerTaskService::state($uid,true,(int)($in['slot']??1),(string)($in['scope']??'watch_lounge')), 'task.demo'=>\PaldEarn\PartnerTaskService::demoComplete($uid,(int)($in['slot']??1)), 'task.ad'=>\PaldEarn\PartnerTaskService::fallbackAdAttempt($uid,(int)($in['slot']??1),(string)($in['scope']??'watch_lounge')),
  'room.task.arm'=>\PaldEarn\RoomService::armKeyTask($uid,(array)($in['avoid']??[])), 'room.task.demo'=>\PaldEarn\RoomService::demoKeyTask($uid,(string)($in['block_id']??'')), 'room.task.ad'=>\PaldEarn\RoomService::fallbackKeyTaskAdAttempt($uid),
  // Obsidian Mining (2026-11-12): the server owns every amount, timer and requirement (ObsidianService).
  'obs.state'=>\PaldEarn\ObsidianService::state($uid), 'obs.quote'=>\PaldEarn\ObsidianService::quote($uid),
  'obs.ad'=>\PaldEarn\ObsidianService::adAttempt($uid,(string)($in['purpose']??'base')), 'obs.task'=>\PaldEarn\ObsidianService::taskArm($uid,(string)($in['purpose']??'base'),(array)($in['avoid']??[])), 'obs.task.ad'=>\PaldEarn\ObsidianService::taskAdAttempt($uid,(string)($in['purpose']??'base')),
  'obs.task.demo'=>\PaldEarn\ObsidianService::taskDemo($uid,(string)($in['block_id']??'')), 'obs.commit'=>\PaldEarn\ObsidianService::commit($uid,(string)($in['quote']??'')),
  'obs.boost.prepare'=>\PaldEarn\ObsidianService::boostPrepare($uid), 'obs.boost.activate'=>\PaldEarn\ObsidianService::boostActivate($uid,(string)($in['ticket']??'')),
  'obs.history'=>\PaldEarn\ObsidianService::history($uid),
  'obs.convert.quote'=>\PaldEarn\ObsidianService::convertQuote($uid,(string)($in['asset']??''),$in['amount']??null), 'obs.convert.confirm'=>\PaldEarn\ObsidianService::convertConfirm($uid,(string)($in['id']??'')),
  'obs.wallet'=>\PaldEarn\ObsidianService::wallet($uid), 'obs.wallet.save'=>\PaldEarn\ObsidianService::walletSave($uid,$in),
  'obs.withdraw.quote'=>\PaldEarn\ObsidianService::withdrawQuote($uid,$in['units']??null,$in), 'obs.withdraw.confirm'=>\PaldEarn\ObsidianService::withdrawConfirm($uid,(string)($in['id']??'')),
  'notifications'=>notifications($uid), 'support'=>support($uid,$in), 'report'=>report($uid,$in),
  'logout'=>logout(), 'recovery'=>\PaldEarn\RecoveryService::dispatch($uid,$in), default=>throw new DomainException('Unknown action.')};
 // The receipt of a saved withdrawal / redeem (2026-11-28).
 if(is_array($out))$out=\PaldEarn\RecoveryService::afterCashout($uid,$route,$out);}
 echo DB::json(['ok'=>true,'data'=>$out,'request_id'=>$requestId]);\PaldEarn\BotService::kick();
}catch(Throwable $e){$status=$e instanceof DomainException?409:(in_array($e->getCode(),[401,403,405,413,429,503],true)?$e->getCode():500);http_response_code($status);if($status===500)\PaldEarn\ErrorLog::record($e,(string)($route??''),$requestId,isset($uid)?(int)$uid:null);$wzr=$e instanceof \WzrError?wzrErrorPayload($e):null;/* account recovery / receipt email refusals keep their code (2026-11-28) *//* payout refusals (2026-12-16) also carry a stable reason code and the numbers behind it */echo json_encode(['ok'=>false,'error'=>$wzr??(['code'=>$status===500?'SERVER_ERROR':'REQUEST_REJECTED','message'=>$status===500?'This action could not finish. Retry safely in a moment.':$e->getMessage()]+($e instanceof \PaldEarn\PayoutRefusal?['reason'=>$e->reason,'detail'=>$e->detail]:[])),'request_id'=>$requestId]+($wzr&&$wzr['code']==='RECEIPT_EMAIL_REQUIRED'?['receipt_email_required'=>true]:[]));}
function wheelSpin(int $uid,string $id): array {DB::rate('wheel-spin:'.$uid,40);return \PaldEarn\WheelService::spin($uid,$id);}
function selfSelect(int $uid,string $method): array {if(!array_key_exists($method,WalletService::methods()))throw new DomainException('Choose a wallet method.');DB::run('UPDATE pe_profiles SET selected_method=? WHERE user_id=?',[$method,$uid]);return ['selected'=>$method];}
function cancelWithdrawal(int $uid,string $id): array {$w=DB::one("SELECT id FROM pe_withdrawals_v2 WHERE public_id=? AND user_id=? AND status='requested'",[$id,$uid]);if(!$w)throw new DomainException('This request can no longer be cancelled.');return WalletService::transition((int)$w['id'],'cancelled','','Cancelled by account holder','user:'.$uid);}
function notifications(int $uid): array {return ['notifications'=>DB::all('SELECT id,title,body,created_at,read_at IS NOT NULL is_read FROM pe_notifications_v2 WHERE user_id=? ORDER BY id DESC LIMIT 50',[$uid])];}
function support(int $uid,array $in): array {if(isset($in['message'])){$subject=trim((string)($in['subject']??''));$message=trim((string)$in['message']);if(mb_strlen($subject)<3||mb_strlen($subject)>120||mb_strlen($message)<10||mb_strlen($message)>2000)throw new DomainException('Enter a subject and 10–2,000 characters of detail.');if((int)DB::one('SELECT COUNT(*) n FROM pe_support_v2 WHERE user_id=? AND created_at>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY)',[$uid])['n']>=5)throw new DomainException('You can open five support tickets a day.');DB::run('INSERT INTO pe_support_v2(user_id,subject,message,created_at) VALUES(?,?,?,UTC_TIMESTAMP())',[$uid,$subject,$message]);}return ['tickets'=>DB::all('SELECT * FROM pe_support_v2 WHERE user_id=? ORDER BY id DESC LIMIT 20',[$uid])];}
function report(int $uid,array $in): array {$type=(string)($in['type']??'user');$reason=trim((string)($in['reason']??''));if(!in_array($type,['user','message','team'],true)||mb_strlen($reason)<5||mb_strlen($reason)>2000)throw new DomainException('Describe the issue in 5–2,000 characters.');DB::run('INSERT INTO pe_reports_v2(user_id,target_type,target_id,reason,created_at) VALUES(?,?,?,?,UTC_TIMESTAMP())',[$uid,$type,(int)($in['target']??0),$reason]);return ['received'=>true];}
function logout(): array {$h=IdentityService::authorization();DB::run('DELETE FROM pe_sessions WHERE token_hash=?',[hash('sha256',substr($h,7))]);return ['logged_out'=>true];}

function manageNotification(int $uid,array $in): array {$id=(int)($in['id']??0);$op=(string)($in['operation']??'read');if($op==='remove')DB::run('DELETE FROM pe_notifications_v2 WHERE id=? AND user_id=?',[$id,$uid]);elseif($op==='read')DB::run('UPDATE pe_notifications_v2 SET read_at=UTC_TIMESTAMP() WHERE id=? AND user_id=? AND read_at IS NULL',[$id,$uid]);elseif($op==='read_all')DB::run('UPDATE pe_notifications_v2 SET read_at=UTC_TIMESTAMP() WHERE user_id=? AND read_at IS NULL',[$uid]);else throw new DomainException('Choose a notification action.');return ['saved'=>true];}
