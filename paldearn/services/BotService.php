<?php
declare(strict_types=1);
namespace PaldEarn;

/**
 * @paldearn_bot automations (V3.1).
 *
 * Business events queue Telegram messages in pe_bot_outbox inside their own database transaction, so a message exists
 * if and only if the event happened. Delivery runs after the response (BotService::kick), from Maintenance, or from the
 * dashboard; each row is tried up to 3 times and never sent twice (dedupe key per event × chat). A local machine
 * (localhost / CLI) never delivers automatically: only an operator's explicit "Send test" or "Process queue" does.
 *
 * Every event has an editable template (dashboard › Pald Earn › Bot updates): HTML text with {placeholders}, an optional
 * image and rows of URL buttons. Channel/group events go to the destinations the operator picked from @paldearn_bot's
 * verified chats; *_dm events go to one player's private chat.
 */
final class BotService {
 public const EVENTS=[
  // Monday's update (owner, 2026-11-26: "Start Finishing Weekly Task to Join Pald Raffle with the exact reward like $1
  // updated by admin in dashboard"): {prize} is the exact prize of one winner in dollars, from Pald Raffle › settings.
  'raffle_open'=>['label'=>'Raffle opens (start of the week)','audience'=>'channels','enabled'=>true,'image'=>'images/loading-bg.jpg',
   'text'=>"🎟 <b>Start finishing your Weekly Tasks to join the Pald Raffle!</b>\n\nFinish this week’s tasks and you join free. <b>{winners} winners</b> win <b>{prize}</b> each.\n\n🔴 Live draw: <b>{draw_day} {lobby_time}</b> (Manila)\n🎬 Bonus: +1 entry every {ads_per_ticket} raffle videos (up to +{max_bonus})\n🔒 Draw fingerprint: <code>{seed_hash_short}</code>",
   'buttons'=>[[['text'=>'🎟 Join the raffle','type'=>'raffle']],[['text'=>'🎮 Play Pald Earn','type'=>'app'],['text'=>'🏆 Rankings','type'=>'rankings']]],
   'vars'=>['winners','prize','prize_blue','prize_usd','prize_php','draw_day','draw_time','lobby_time','entries','seed_hash_short','ads_per_ticket','max_bonus']],
  'raffle_reminder'=>['label'=>'One hour before entries close','audience'=>'channels','enabled'=>true,'image'=>'',
   'text'=>"⏰ <b>1 hour left to join the Pald Raffle</b>\n\n<b>{entries}</b> players are in. Finish your weekly goals and join before <b>{lobby_time}</b>.\n{winners} × {prize_blue} Blue (≈ {prize_php})",
   'buttons'=>[[['text'=>'🎟 Join now','type'=>'raffle']]],'vars'=>['entries','lobby_time','winners','prize','prize_blue','prize_php','draw_time']],
  // Saturday (owner, 2026-11-29: "the saturday auto update of paldearn Pald Raffle … that box in pald raffle page which is the
  // users inside and the claw and the title Reminder Finish your Weekly Task to Join Pald Raffle"): Saturday 10:00 AM Manila
  // while entries are open (RaffleService::saturday). Image "auto:raffle" = the crystal box drawn when it is sent.
  'raffle_saturday'=>['label'=>'Saturday reminder · picture of the raffle box','audience'=>'channels','enabled'=>true,'image'=>'auto:raffle',
   'text'=>"⏰ <b>Reminder: Finish your Weekly Task to Join Pald Raffle</b>\n\n<b>{entries}</b> players are already in the box. Finish this week’s tasks and you join free — <b>{winners} winners</b> win <b>{prize}</b> each.\n\n🔴 Live draw: <b>{draw_day} {lobby_time}</b> (Manila)\n🎬 Bonus: +1 ticket every {ads_per_ticket} raffle videos (up to +{max_bonus})",
   'buttons'=>[[['text'=>'🎟 Join the raffle','type'=>'raffle']],[['text'=>'🎮 Play Pald Earn','type'=>'app']]],
   'vars'=>['entries','winners','prize','prize_blue','prize_usd','prize_php','draw_day','lobby_time','draw_time','ads_per_ticket','max_bonus']],
  'raffle_live'=>['label'=>'Live draw starts','audience'=>'channels','enabled'=>true,'image'=>'',
   'text'=>"🔴 <b>LIVE NOW: Pald Raffle draw</b>\n\n<b>{entries}</b> players · <b>{winners}</b> prizes of {prize_blue} Blue. One winner every minute until {draw_time}.\n\nFair-draw hash: <code>{seed_hash_short}</code>",
   'buttons'=>[[['text'=>'🔴 Watch the draw','type'=>'raffle']]],'vars'=>['entries','winners','prize','prize_blue','draw_time','seed_hash_short']],
  'raffle_live_dm'=>['label'=>'To each participant when the draw starts','audience'=>'participant','enabled'=>true,'image'=>'',
   'text'=>"🔴 <b>Your raffle draw is live!</b>\n\nYou are entry <b>#{entry_no}</b> of {entries}. Open Pald Earn to watch the winners appear.",
   'buttons'=>[[['text'=>'🔴 Watch live','type'=>'raffle']]],'vars'=>['entry_no','entries','draw_time']],
  'raffle_winner_dm'=>['label'=>'To each winner','audience'=>'winner','enabled'=>true,'image'=>'',
   'text'=>"🎉 <b>You won the Pald Raffle!</b>\n\n<b>{prize_blue} Blue</b> (≈ {prize_usd}) is in your wallet. You can withdraw from 100 Blue.",
   'buttons'=>[[['text'=>'💎 Open wallet','type'=>'wallet']]],'vars'=>['prize','prize_blue','prize_usd','prize_php','draw_no']],
  'raffle_winners'=>['label'=>'Winners announced','audience'=>'channels','enabled'=>true,'image'=>'images/loading-bg.jpg',
   'text'=>"🏆 <b>Pald Raffle winners</b>\n\n{winners_list}\n\nEach won <b>{prize_blue} Blue</b> (≈ {prize_usd}). Next draw: <b>{next_draw}</b>.\nFair-draw seed: <code>{seed_short}</code>",
   'buttons'=>[[['text'=>'🎟 Join next week','type'=>'raffle'],['text'=>'🎮 Play','type'=>'app']]],'vars'=>['winners_list','prize','prize_blue','prize_usd','prize_php','next_draw','seed_short','entries']],
  // 2026-10-29 crystal box: the one-time upgrade announcement (operator presses "Announce" in the dashboard) and
  // reminders to the people who joined. Templates stay editable like the others.
  'raffle_update'=>['label'=>'Raffle upgrade · channel post (sent by Announce)','audience'=>'channels','enabled'=>true,'image'=>'images/loading-bg.jpg',
   'text'=>"🎟 <b>The Pald Raffle got an upgrade!</b>\n\n💎 Crystal box: every ticket is a capsule with a player’s face.\n🎬 Bonus tickets: +1 every {ads_per_ticket} raffle videos (up to +{max_bonus}).\n🦾 Live claw draw starts: <b>{draw_day} {lobby_time}</b> (Manila) · {winners} × {prize_blue} Blue\n🔒 Provably fair: the fingerprint is public first, the drand beacon is mixed in at the close, and every phone re-checks the winners.",
   'buttons'=>[[['text'=>'🎟 Open the raffle','type'=>'raffle']]],'vars'=>['ads_per_ticket','max_bonus','draw_day','draw_time','lobby_time','winners','prize','prize_blue','prize_usd','prize_php']],
  'raffle_update_dm'=>['label'=>'Raffle upgrade · every player (sent by Announce)','audience'=>'subscribers','enabled'=>true,'image'=>'',
   'text'=>"🎟 <b>New: the Pald Raffle crystal box</b>\n\nFinish your weekly goals and join free. Every {ads_per_ticket} raffle videos add +1 ticket — your face goes into the box again. The live claw picks <b>{winners} winners of {prize_blue} Blue</b> starting {draw_day} {lobby_time} (Manila).",
   'buttons'=>[[['text'=>'🎟 Open the raffle','type'=>'raffle']]],'vars'=>['ads_per_ticket','max_bonus','draw_day','draw_time','lobby_time','winners','prize','prize_blue','prize_php']],
  'raffle_update_you'=>['label'=>'Raffle upgrade · players who joined before (sent by Announce)','audience'=>'participant','enabled'=>true,'image'=>'',
   'text'=>"🎟 <b>You played the Pald Raffle — it just got better!</b>\n\n💎 Your face now goes into a crystal box, and every {ads_per_ticket} raffle videos add +1 ticket (up to +{max_bonus}).\n🦾 Watch the live claw: <b>{draw_day} {lobby_time}</b> (Manila).\n🔒 Your phone re-checks every winner.",
   'buttons'=>[[['text'=>'🎟 Join this week','type'=>'raffle']]],'vars'=>['ads_per_ticket','max_bonus','draw_day','draw_time','lobby_time','winners','prize','prize_blue']],
  'raffle_reminder_dm'=>['label'=>'One hour before entries close (each participant)','audience'=>'participant','enabled'=>true,'image'=>'',
   'text'=>"⏰ <b>Your capsules are in the crystal box</b>\n\nTickets: <b>{tickets}</b>. Bonus videos close at {bonus_close_time}, the live room opens at {lobby_time} and the claw draws until <b>{draw_time}</b> (Manila).",
   'buttons'=>[[['text'=>'🎬 Add bonus tickets','type'=>'raffle']]],'vars'=>['tickets','bonus_close_time','lobby_time','draw_time']],
  'raffle_replay_dm'=>['label'=>'After the draw (each participant who did not win)','audience'=>'participant','enabled'=>true,'image'=>'',
   'text'=>"🦾 <b>The claw picked this week’s winners</b>\n\n{winners_list}\n\nRewatch each pick and see the fairness check in the app. Next draw: {next_draw}.",
   'buttons'=>[[['text'=>'▶ Rewatch the draw','type'=>'raffle']]],'vars'=>['winners_list','next_draw']],
  'withdrawal_paid_dm'=>['label'=>'Payment receipt to the player','audience'=>'player','enabled'=>true,'image'=>'',
   'text'=>"✅ <b>Payment sent</b>\n\n{amount_blue} Blue → <b>{method}</b> {destination}\nAmount: <b>{amount_local}</b>\nReference: <code>{reference}</code>\nDate: {date}",
   'buttons'=>[[['text'=>'💎 Wallet','type'=>'wallet']]],'vars'=>['amount_blue','amount_usd','amount_local','method','destination','reference','date']],
  'withdrawal_paid_post'=>['label'=>'Payment proof in channels/groups','audience'=>'channels','enabled'=>true,'image'=>'',
   'text'=>"💸 <b>Payout sent</b>\n\nApp: PaldEarn\n{player} received <b>{amount_local}</b> via {method}.\n\nPlay, earn and withdraw from 100 Blue.",
   'buttons'=>[[['text'=>'🎮 Play Pald Earn','type'=>'app']]],'vars'=>['player','amount_local','amount_usd','method','date']],
  'ranking_results'=>['label'=>'Weekly rankings settled','audience'=>'channels','enabled'=>true,'image'=>'',
   'text'=>"🏆 <b>Weekly rankings are settled</b> ({week})\n\n{top_list}\n\nPrizes are in the winners’ Gold balances. A new week has started!",
   'buttons'=>[[['text'=>'🏆 This week’s rankings','type'=>'rankings']]],'vars'=>['week','top_list','paid_players']],
 ];
 public const BUTTON_TYPES=['app'=>'Open Pald Earn','raffle'=>'Raffle page','rankings'=>'Rankings','wallet'=>'Wallet','withdraw'=>'Withdraw','bot'=>'Bot chat','url'=>'Web link (https)'];
 /** Channel updates that ALSO reach every subscriber privately unless the operator turns it off (owner, 2026-11-15: "send for group and for subscriber"). */
 public const SUBSCRIBER_DEFAULTS=['raffle_open'=>true,'raffle_reminder'=>true,'raffle_live'=>true,'raffle_winners'=>true,'ranking_results'=>true];
 private static bool $dirty=false;
 private static bool $kicked=false;

 public static function username(): string {return (string)($GLOBALS['pald_config']['bot_username']??'paldearn_bot')?:'paldearn_bot';}
 private static function token(): string {return (string)($GLOBALS['pald_config']['bot_token']??'');}
 public static function local(): bool {return PHP_SAPI==='cli'||(bool)preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/i',(string)($_SERVER['HTTP_HOST']??''));}

 /** Earlier default texts. A saved template still equal to one of them was never edited by the operator, so it follows the
  *  current default (2026-11-26: Monday's raffle update now leads with the weekly tasks and the exact prize). */
 private const OLD_DEFAULTS=['raffle_open'=>["🎟 <b>Pald Raffle is open!</b>\n\nFinish this week’s goals and join free. <b>{winners} winners</b> get <b>{prize_blue} Blue</b> (≈ {prize_usd} · {prize_php}) each.\n\n🔴 Live draw starts: <b>{draw_day} {lobby_time}</b> (Manila)\n🎬 Bonus: +1 entry every {ads_per_ticket} raffle videos (up to +{max_bonus})\n🔒 Draw fingerprint: <code>{seed_hash_short}</code>"]];
 /** Saved automation settings merged over the defaults (events keep working before anything is saved). */
 public static function settings(): array {
  self::groupsOnly();
  $s=(array)ProductService::setting('bot_auto',[]);$events=[];
  $dest=[];foreach((array)($s['destinations']??[]) as $d)if(is_array($d)&&preg_match('/^-?\d{5,20}$/D',(string)($d['id']??'')))$dest[]=['id'=>(string)$d['id'],'title'=>mb_substr((string)($d['title']??''),0,120),'type'=>(string)($d['type']??'')];
  $destIds=array_column($dest,'id');
  foreach(self::EVENTS as $k=>$d){$e=(array)($s['events'][$k]??[]);
   $text=array_key_exists('text',$e)?(string)$e['text']:$d['text'];if(in_array($text,self::OLD_DEFAULTS[$k]??[],true))$text=$d['text'];
   $events[$k]=['label'=>$d['label'],'audience'=>$d['audience'],'vars'=>array_values(array_unique(array_merge($d['vars'],['date']))),/* {date} everywhere (2026-11-29) */'enabled'=>array_key_exists('enabled',$e)?(bool)$e['enabled']:$d['enabled'],
    'text'=>$text,'image'=>array_key_exists('image',$e)?self::cleanImage((string)$e['image']):$d['image'],
    'buttons'=>self::cleanButtons(array_key_exists('buttons',$e)?(array)$e['buttons']:$d['buttons']),
    'subscribers'=>$d['audience']==='channels'&&(array_key_exists('subscribers',$e)?(bool)$e['subscribers']:(self::SUBSCRIBER_DEFAULTS[$k]??false)),
    // Which of the chosen channels & groups this update goes to (2026-11-26): [] = all of them.
    'chats'=>$d['audience']==='channels'?array_values(array_intersect(array_map('strval',(array)($e['chats']??[])),$destIds)):[]];}
  return ['destinations'=>$dest,'events'=>$events];
 }
 /** Validate and store the operator's templates and destinations. */
 public static function save(array $in,string $actor,string $reason): array {
  $cur=self::settings();$events=[];
  foreach(self::EVENTS as $k=>$d){$e=(array)($in['events'][$k]??$cur['events'][$k]);$text=trim((string)($e['text']??''));
   if(mb_strlen($text)<3||mb_strlen($text)>3500)throw new \DomainException(self::EVENTS[$k]['label'].': enter 3–3,500 characters of text.');
   if(@simplexml_load_string('<x>'.preg_replace('/&(?!(amp|lt|gt|quot|#\d+);)/','&amp;',strtr($text,array_fill_keys(array_map(fn($v)=>'{'.$v.'}',$d['vars']),''))).'</x>')===false)throw new \DomainException(self::EVENTS[$k]['label'].': close every <b>, <i>, <u>, <code> tag.');
   $image=self::cleanImage((string)($e['image']??''));$buttons=self::cleanButtons((array)($e['buttons']??[]));
   if($image!==''&&mb_strlen(strip_tags($text))>1024)throw new \DomainException(self::EVENTS[$k]['label'].': with an image the text must stay under 1,024 characters.');
   $events[$k]=['enabled'=>!empty($e['enabled']),'text'=>$text,'image'=>$image,'buttons'=>$buttons,
    'subscribers'=>array_key_exists('subscribers',$e)?!empty($e['subscribers']):(bool)($cur['events'][$k]['subscribers']??false),
    'chats'=>array_key_exists('chats',$e)?array_values(array_unique(array_filter(array_map('strval',(array)$e['chats']),fn($id)=>preg_match('/^-?\d{5,20}$/D',$id)===1))):(array)($cur['events'][$k]['chats']??[])];}
  $dest=[];foreach((array)($in['destinations']??$cur['destinations']) as $d)if(is_array($d)&&preg_match('/^-?\d{5,20}$/D',(string)($d['id']??'')))$dest[(string)$d['id']]=['id'=>(string)$d['id'],'title'=>mb_substr((string)($d['title']??''),0,120),'type'=>mb_substr((string)($d['type']??''),0,20)];
  // An update's own chats must be among the chosen channels & groups; none left means all of them.
  foreach($events as $k=>$e)$events[$k]['chats']=self::EVENTS[$k]['audience']==='channels'?array_values(array_intersect($e['chats'],array_keys($dest))):[];
  ProductService::set('bot_auto',['events'=>$events,'destinations'=>array_values($dest)],$actor,$reason);
  return self::settings();
 }
 /** Owner, 2026-11-29: "off all auto update user subscribers … paldearn" — once, on the first run after the upload: no
  *  channel update sends a private copy to every subscriber any more, and the automatic reminders to each raffle participant
  *  (draw live, 1 hour left, replay) are switched off. Winner notices and payment receipts stay. Afterwards every switch is
  *  the operator's again (Dashboard › Pald Earn › Bot updates). */
 /*  Later the same day: "please minimal only auto update for subscriber … update only users when its user redeem request
  *  approve or not like only the reciept will on" — a second one-time pass (bot_dm_receipts_only) switches the same off
  *  again (so it holds where the first pass already ran) and the winner notice too: a player's private chat gets the
  *  payment receipt only. Winners are still named in the channel post. */
 public static function groupsOnly(): void {
  static $checked=false;if($checked)return;$checked=true;
  try{
   $first=ProductService::setting('bot_auto_groups_only',null)===null;$second=ProductService::setting('bot_dm_receipts_only',null)===null;
   if(!$first&&!$second)return;
   $s=(array)ProductService::setting('bot_auto',[]);$events=(array)($s['events']??[]);
   foreach(self::EVENTS as $k=>$d){$e=(array)($events[$k]??[]);
    if($d['audience']==='channels')$e['subscribers']=false;
    if(in_array($k,['raffle_live_dm','raffle_reminder_dm','raffle_replay_dm','raffle_winner_dm'],true))$e['enabled']=false;
    if($e)$events[$k]=$e;}
   ProductService::set('bot_auto',['events'=>$events,'destinations'=>(array)($s['destinations']??[])],'system:groups-only','Automatic updates go to channels & groups only; private chats get payment receipts only (owner, 2026-11-29)');
   if($first)ProductService::set('bot_auto_groups_only',['at'=>gmdate('c')],'system:groups-only','One-time switch applied (owner, 2026-11-29)');
   if($second)ProductService::set('bot_dm_receipts_only',['at'=>gmdate('c')],'system:groups-only','One-time switch applied: private messages = receipts only (owner, 2026-11-29)');
  }catch(\Throwable $e){error_log('Pald bot groups-only switch: '.$e->getMessage());}
 }
 private static function cleanImage(string $path): string {$path=trim($path);if($path==='')return '';if($path==='auto:raffle')return $path;if(preg_match('/^live:rank:(paldearn|learnify|hearnify)$/D',$path))return $path;if(preg_match('~^https://[^\s"\']{8,500}$~i',$path))return $path;return preg_match('~^(uploads/bot/(?:raffle/)?[a-f0-9]{40}\.(?:jpe?g|png)|images/[A-Za-z0-9._-]+\.(?:jpe?g|png))$~',$path)&&is_file(PALDEARN_ROOT.'/'.$path)?$path:'';}
 /** "auto:raffle": the picture of this week's crystal box (shared/rank-images.php) — players' capsules, the claw, the
  *  reminder — drawn now into uploads/bot/raffle (the newest few kept). '' when this server cannot draw it: the update
  *  then goes as text. Drawn once per run. */
 public static function rafflePicture(bool $fresh=false): string {
  static $done=null;if($done!==null&&!$fresh)return $done;
  try{
   require_once dirname(__DIR__,2).'/shared/rank-images.php';
   $dir=PALDEARN_ROOT.'/uploads/bot/raffle';$out=\wzriMakeRaffle(RaffleService::picture(),$dir);
   if(!$out['ok']){error_log('Pald raffle picture: '.$out['error']);return $done='';}
   if(!is_file($dir.'/index.html'))@file_put_contents($dir.'/index.html','');
   \wzriPrune($dir,'*.jpg',6);
   return $done='uploads/bot/raffle/'.basename((string)$out['file']);
  }catch(\Throwable $e){error_log('Pald raffle picture: '.$e->getMessage());return $done='';}
 }
 /** Rows of buttons: at most 6 rows × 4 buttons, label 1–40 chars, a known type, https for web links. */
 public static function cleanButtons(array $rows): array {
  $out=[];foreach(array_slice($rows,0,6) as $row){$r=[];foreach(array_slice((array)$row,0,4) as $b){if(!is_array($b))continue;$text=trim((string)($b['text']??''));$type=(string)($b['type']??'url');$url=trim((string)($b['url']??''));
    if($text===''||mb_strlen($text)>40||!isset(self::BUTTON_TYPES[$type]))continue;if($type==='url'&&!preg_match('~^https://[^\s"\']{4,500}$~i',$url))continue;$r[]=['text'=>$text,'type'=>$type]+($type==='url'?['url'=>$url]:[]);}
   if($r)$out[]=$r;}
  return $out;
 }
 private static function buttonUrl(array $b): string {$bot='https://t.me/'.self::username();return match($b['type']??''){'app'=>$bot.'?startapp','raffle'=>$bot.'?startapp=raffle','rankings'=>$bot.'?startapp=rankings','wallet'=>$bot.'?startapp=wallet','withdraw'=>$bot.'?startapp=withdraw','bot'=>$bot,'url'=>(string)($b['url']??''),default=>''};}

 /** The Telegram payload an event would send with these values (also used for the dashboard preview and tests). */
 public static function render(string $event,array $vars,?array $settings=null,?array $template=null): ?array {
  $e=$template??(($settings??self::settings())['events'][$event]??null);if(!$e)return null;
  // {date} (2026-11-29): the day it is sent, "Aug 17, 2026" — an event that brings its own date (a receipt) keeps it.
  require_once dirname(__DIR__,2).'/shared/live-media.php';$vars+=['date'=>\waizTokenDate()];
  $html=[];$plain=[];foreach($vars as $k=>$v){$v=(string)$v;$plain['{'.$k.'}']=$v;$html['{'.$k.'}']=str_contains($k,'_list')?$v:htmlspecialchars($v,ENT_QUOTES|ENT_HTML5,'UTF-8');}
  $rows=[];foreach(self::cleanButtons((array)($e['buttons']??[])) as $row){$r=[];foreach($row as $b){$url=self::buttonUrl($b);if($url!=='')$r[]=['text'=>mb_substr(strtr($b['text'],$plain),0,64),'url'=>$url];}if($r)$rows[]=$r;}
  $p=['text'=>strtr((string)$e['text'],$html),'buttons'=>$rows];$img=self::cleanImage((string)($e['image']??''));if($img==='auto:raffle')$img=self::rafflePicture();
  // A live ranking picture ("live:rank:<app>", 2026-11-29): drawn now (or the one from the last 10 minutes); none when it cannot be.
  elseif(\waizLiveMediaIs($img)){$rel=\waizLiveMediaPath($img);$img=$rel!==null?\waizLiveMediaUrl($rel):'';}
  if($img!=='')$p['photo']=$img;return $p;
 }
 /** Queue one event for every chosen channel/group. Returns how many deliveries were queued. */
 public static function queue(string $event,array $vars,string $dedupe,?int $expires=null): int {
  $s=self::settings();$e=$s['events'][$event]??null;if(!$e||!$e['enabled']||$e['audience']!=='channels')return 0;$p=self::render($event,$vars,$s);if(!$p)return 0;if($expires)$p['expires']=$expires;$n=0;
  // Only the chats picked for this update, or every chosen channel & group when none is picked (2026-11-26).
  $only=array_flip((array)($e['chats']??[]));
  foreach($s['destinations'] as $d){if($only&&!isset($only[(string)$d['id']]))continue;if(DB::run('INSERT IGNORE INTO pe_bot_outbox(dedupe,event,chat_id,payload,created_at) VALUES(?,?,?,?,UTC_TIMESTAMP())',[$dedupe.'@'.$d['id'],$event,(int)$d['id'],DB::json($p)])->rowCount())$n++;}
  if($n)self::$dirty=true;
  if(!empty($e['subscribers']))$n+=self::fanout($event,$p,$dedupe);
  return $n;
 }
 /**
  * A private copy of a channel update for every @paldearn_bot subscriber and active player (2026-11-15). It rides the shared
  * subscriber queue in the main database — the one broadcasts use: it delivers thousands a minute, skips chats that blocked
  * the bot, and never sends one key to one chat twice. Entrants who receive their own message for this event are left out.
  */
 private static function fanout(string $event,array $p,string $dedupe): int {
  try{
   require_once dirname(__DIR__,2).'/shared/app-dbs.php';
   $main=function_exists('waizMainPdo')?waizMainPdo():null;if(!$main instanceof \PDO)return 0;
   $skip=[];$own=['raffle_reminder'=>['raffle_reminder_dm'],'raffle_live'=>['raffle_live_dm'],'raffle_winners'=>['raffle_winner_dm','raffle_replay_dm']];
   if(isset($own[$event])&&preg_match('/:([^:@]+)$/',$dedupe,$m)){
    $s=self::settings();$personal=false;foreach($own[$event] as $k)if(!empty($s['events'][$k]['enabled']))$personal=true;
    if($personal)foreach(DB::all('SELECT DISTINCT u.tg_id FROM pe_raffle_entries e JOIN pe_raffles r ON r.id=e.raffle_id JOIN pe_users u ON u.id=e.user_id WHERE r.week=? AND u.tg_id>0',[$m[1]]) as $r)$skip[(int)$r['tg_id']]=true;}
   $chats=[];$refused=[];
   // Settings › Notifications off (2026-11-26): members who switched Pald Earn's updates off get no private copy.
   require_once dirname(__DIR__,2).'/shared/bot-update-prefs.php';$refused+=\waizBotUpdatesOff($main,'paldearn');
   foreach($main->query("SELECT telegram_id,active FROM waiz_telegram_bot_subscribers WHERE bot='paldearn'")->fetchAll(\PDO::FETCH_ASSOC) as $r){$tg=(int)$r['telegram_id'];if($tg<=0||isset($refused[$tg]))continue;if((int)$r['active'])$chats[$tg]=true;else $refused[$tg]=true;}
   foreach(DB::all("SELECT u.tg_id FROM pe_users u JOIN pe_profiles p ON p.user_id=u.id WHERE p.status='active' AND u.tg_id>0 AND COALESCE(u.is_dummy,0)=0") as $r){$tg=(int)$r['tg_id'];if(!isset($refused[$tg]))$chats[$tg]=true;}
   $buttons=[];$cols=1;foreach((array)($p['buttons']??[]) as $row){$cols=max($cols,count((array)$row));foreach((array)$row as $b)if(!empty($b['url']))$buttons[]=['text'=>(string)$b['text'],'url'=>(string)$b['url']];}
   $media=[];if(!empty($p['photo'])){$u=(string)$p['photo'];if(!preg_match('~^https://~i',$u))$u='https://waizearn.com/paldearn/'.ltrim($u,'/');$media[]=['url'=>$u,'kind'=>'image'];}
   $key=mb_substr('pald_'.$event.'_'.preg_replace('/[^A-Za-z0-9_-]+/','-',$dedupe),0,120);
   $ins=$main->prepare("INSERT IGNORE INTO waiz_telegram_user_notifications (event_key,user_id,telegram_id,message,buttons_json,button_columns,media_json,bot,status,created_at,updated_at) VALUES (?,0,?,?,?,?,?,'paldearn','pending',NOW(),NOW())");
   $n=0;$bj=json_encode($buttons,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);$mj=json_encode($media,JSON_UNESCAPED_SLASHES);
   foreach($chats as $tg=>$_){if(isset($skip[$tg]))continue;$ins->execute([$key,$tg,(string)$p['text'],$bj,min(4,$cols),$mj]);$n+=$ins->rowCount();}
   return $n;
  }catch(\Throwable $e){error_log('Pald bot subscriber copies ('.$event.'): '.$e->getMessage());return 0;}
 }
 /** Raffle reminders a player can switch off in Settings › Notifications (2026-11-26). A winner notice and a payment
  *  receipt always go out. */
 public const OPTIONAL_DM=['raffle_live_dm','raffle_reminder_dm','raffle_replay_dm','raffle_update_dm','raffle_update_you'];
 /** Queue a private message to one player (their Telegram id is their private chat id). */
 public static function queueDm(string $event,int $uid,array $vars,string $dedupe,?int $expires=null): bool {
  $s=self::settings();$e=$s['events'][$event]??null;if(!$e||!$e['enabled']||$e['audience']==='channels')return false;
  $tg=(int)(DB::one('SELECT tg_id FROM pe_users WHERE id=?',[$uid])['tg_id']??0);if($tg<=0)return false;
  if(in_array($event,self::OPTIONAL_DM,true)){require_once dirname(__DIR__,2).'/shared/bot-update-prefs.php';if(!\waizBotUpdatesOn('paldearn',$tg))return false;}
  $p=self::render($event,$vars,$s);if(!$p)return false;if($expires)$p['expires']=$expires;
  // True only when this call queued a new message (the dedupe key already present = nothing sent twice).
  $new=DB::run('INSERT IGNORE INTO pe_bot_outbox(dedupe,event,chat_id,payload,created_at) VALUES(?,?,?,?,UTC_TIMESTAMP())',[$dedupe,$event,$tg,DB::json($p)])->rowCount()>0;if($new)self::$dirty=true;return $new;
 }
 /** After the response is sent, deliver a few queued messages (live servers only). */
 public static function kick(): void {
  if(!self::$dirty||self::$kicked||self::local())return;self::$kicked=true;
  register_shutdown_function(static function(){if(function_exists('fastcgi_finish_request'))@fastcgi_finish_request();elseif(function_exists('litespeed_finish_request'))@litespeed_finish_request();try{self::flush(6);}catch(\Throwable $e){error_log('Pald bot flush: '.$e->getMessage());}});
 }
 public static function pending(): int {return (int)(DB::one("SELECT COUNT(*) n FROM pe_bot_outbox WHERE status IN ('pending','retry')")['n']??0);}
 /** Deliver queued messages in order. $force lets an operator send from any machine; automatic runs never send locally. */
 public static function flush(int $limit=10,bool $force=false): array {
  if(self::local()&&!$force&&!isset($GLOBALS['pald_bot_transport']))return ['held'=>'local','sent'=>0,'failed'=>0,'pending'=>self::pending()];
  $lock=DB::one("SELECT GET_LOCK('pald_bot_outbox',0) ok");if(empty($lock['ok']))return ['busy'=>true,'sent'=>0,'failed'=>0,'pending'=>self::pending()];
  $sent=0;$failed=0;$skipped=0;$deadline=microtime(true)+8;
  try{foreach(DB::all("SELECT * FROM pe_bot_outbox WHERE status IN ('pending','retry') AND (next_attempt_at IS NULL OR next_attempt_at<=UTC_TIMESTAMP()) ORDER BY id LIMIT ".max(1,min(50,$limit))) as $m){
    if(microtime(true)>$deadline)break;$p=json_decode((string)$m['payload'],true)?:[];
    if(!empty($p['expires'])&&time()>(int)$p['expires']){DB::run("UPDATE pe_bot_outbox SET status='expired' WHERE id=?",[$m['id']]);$skipped++;continue;}
    if(isset($p['common_receipt'])){
     try{require_once dirname(__DIR__,2).'/shared/payout-receipt-outbox.php';
      $count=waizQueueCommonReceipt((string)$p['common_receipt']['app'],(int)$p['common_receipt']['redeem_id'],['text'=>$p['text'],'parse_mode'=>'HTML'],(string)($p['common_receipt']['kind']??'group_paid'));
      $r=['ok'=>$count!==0,'error'=>'The shared receipt database is unavailable.'];
     }catch(\Throwable $e){$r=['ok'=>false,'error'=>$e->getMessage()];}
    }else $r=self::deliver((int)$m['chat_id'],$p);
    $n=(int)$m['attempts']+1;
    if($r['ok']){DB::run("UPDATE pe_bot_outbox SET status='sent',attempts=?,error=NULL,next_attempt_at=NULL,sent_at=UTC_TIMESTAMP() WHERE id=?",[$n,$m['id']]);if(!empty($r['message_id']))self::rememberMessage((int)$m['id'],(int)$r['message_id']);$sent++;}
    else{$receipt=in_array($m['event'],['withdrawal_paid_dm','withdrawal_paid_post','withdrawal_approved_dm','withdrawal_approved_post'],true);$again=$receipt||($n<3&&empty($r['permanent']));$delay=isset($p['common_receipt'])?60:max((int)($r['retry_after']??0),min(21600,60*(2**min(8,$n-1))));
     DB::run('UPDATE pe_bot_outbox SET status=?,attempts=?,error=?,next_attempt_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL ? SECOND) WHERE id=?',[$again?'retry':'failed',min(120,$n),mb_substr((string)$r['error'],0,250),$delay,$m['id']]);$failed++;}}}
  finally{DB::one("SELECT RELEASE_LOCK('pald_bot_outbox') r");}
  return ['sent'=>$sent,'failed'=>$failed,'expired'=>$skipped,'pending'=>self::pending()];
 }
 /** One Telegram delivery: photo (caption ≤ 1,024 characters, otherwise photo then text) or text, with inline URL buttons. */
 public static function deliver(int $chat,array $p): array {
  $markup=!empty($p['buttons'])?['inline_keyboard'=>$p['buttons']]:null;$text=(string)($p['text']??'');
  // A correction of a post already in the chat (the *_edit rows queued by refreshRafflePosts).
  if(!empty($p['edit'])){$mid=(int)$p['edit']['message_id'];$cap=!empty($p['edit']['caption']);
   $params=['chat_id'=>$chat,'message_id'=>$mid,'parse_mode'=>'HTML'];if($cap)$params['caption']=$text;else{$params['text']=$text;$params['link_preview_options']=['is_disabled'=>true];}
   if($markup)$params['reply_markup']=$markup;$r=self::call($cap?'editMessageCaption':'editMessageText',$params);
   // Bot pictures (2026-11-30, shared/bot-art.php): a post that went out as a picture is edited with a fresh picture of the
   // new words (no caption: the picture carries them); only when no picture can be drawn, by its caption.
   if(!$r['ok']&&!$cap&&stripos((string)$r['error'],'no text in the message')!==false){try{require_once dirname(__DIR__,2).'/shared/bot-art.php';$ed=\waizBotArtEditPayloads('paldearn',$params);
    if($ed&&$ed['media']){$r=self::call('editMessageMedia',$ed['media']);}elseif($ed&&$ed['caption']){$r=self::call('editMessageCaption',$ed['caption']);}}catch(\Throwable $e){error_log('Pald Earn picture edit: '.$e->getMessage());}}
   // Telegram refuses an edit that changes nothing: the post already shows these values.
   return !$r['ok']&&stripos((string)$r['error'],'message is not modified')!==false?['ok'=>true,'message_id'=>$mid]:$r;}
  if(!empty($p['photo'])){$fits=mb_strlen(strip_tags($text))<=1024;$params=['chat_id'=>$chat,'parse_mode'=>'HTML'];if($fits){$params['caption']=$text;if($markup)$params['reply_markup']=$markup;}
   $r=self::call('sendPhoto',$params,(string)$p['photo']);if(!$r['ok']||$fits)return $r;}
  $params=['chat_id'=>$chat,'text'=>$text,'parse_mode'=>'HTML','link_preview_options'=>['is_disabled'=>true]];if($markup)$params['reply_markup']=$markup;
  if(empty($p['photo'])){$card=self::card($params);if($card!==null)return $card;}   // after its photo, a post's words stay text
  return self::call('sendMessage',$params);
 }
 /** Bot pictures (owner, 2026-11-30): a text message as a picture card (shared/bot-art.php) with the words as its caption and
  *  the same buttons, sent through call() (so a test's fake transport stays in charge). null = send the text as before. */
 private static function card(array $params): ?array {
  try{require_once dirname(__DIR__,2).'/shared/bot-art.php';$key=\waizBotArtTokenKey(self::token());
   $a=\waizBotArtPayload('paldearn',$key,$params);if(!$a)return null;
   if($a['method']==='sendMessage'){$r=self::call('sendMessage',$a['payload']);return $r['ok']?$r:null;}   // longer than a caption: the card is its preview
   $p=$a['payload'];$photo=$p['photo'];unset($p['photo']);$rel='../'.\WAIZ_BOT_ART_DIR.'/'.basename($a['file']);
   $r=self::call('sendPhoto',$p,is_string($photo)?$photo:$rel);
   if(!$r['ok']&&is_string($photo)){\waizBotArtForget($key,$a['hash']);$r=self::call('sendPhoto',$p,$rel);}
   if(!$r['ok'])return null;\waizBotArtRemember($key,$a['hash'],$r['result']??null);return $r;
  }catch(\Throwable $e){error_log('Pald Earn bot picture: '.$e->getMessage());return null;}
 }
 private static function call(string $method,array $params,string $photo=''): array {
  if(isset($GLOBALS['pald_bot_transport']))return ($GLOBALS['pald_bot_transport'])($method,$params,$photo);
  $token=self::token();if(!preg_match('/^\d+:[A-Za-z0-9_-]{30,100}$/D',$token))return ['ok'=>false,'error'=>'The Pald Earn bot token is not configured.','permanent'=>true];
  $ch=curl_init('https://api.telegram.org/bot'.$token.'/'.$method);
  // CURLOPT_POST first (2026-11-30): set after a multipart CURLOPT_POSTFIELDS it empties the body, so every picture uploaded
  // from disk (bot pictures, the raffle box) reached Telegram without its fields and fell back to text.
  curl_setopt($ch,CURLOPT_POST,true);
  $hasFile=false;foreach($params as $v)if($v instanceof \CURLFile)$hasFile=true;
  if($hasFile){foreach($params as $k=>$v){if(is_array($v))$params[$k]=json_encode($v,JSON_UNESCAPED_UNICODE);elseif(is_bool($v))$params[$k]=$v?'true':'false';}curl_setopt($ch,CURLOPT_POSTFIELDS,$params);}
  elseif($photo!==''&&!preg_match('~^https://~i',$photo)&&!preg_match('~^[A-Za-z0-9_\-]{20,255}$~D',$photo)){$file=PALDEARN_ROOT.'/'.$photo;if(!is_file($file))return ['ok'=>false,'error'=>'Image file is missing.','permanent'=>true];$params['photo']=new \CURLFile($file);foreach($params as $k=>$v)if(is_array($v))$params[$k]=json_encode($v,JSON_UNESCAPED_UNICODE);curl_setopt($ch,CURLOPT_POSTFIELDS,$params);}
  else{if($photo!=='')$params['photo']=$photo;curl_setopt_array($ch,[CURLOPT_POSTFIELDS=>json_encode($params,JSON_UNESCAPED_UNICODE),CURLOPT_HTTPHEADER=>['Content-Type: application/json']]);}
  curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>12]);
  $raw=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$err=curl_error($ch);curl_close($ch);$j=json_decode((string)$raw,true);
  if($code===200&&!empty($j['ok'])){
   // Chat cleanup (2026-11-29): a private message @paldearn_bot sent is remembered by its id (shared/bot-dm-tools.php).
   if((int)($params['chat_id']??0)>0){try{require_once dirname(__DIR__,2).'/shared/bot-dm-tools.php';\waizDmLogApi('paldearn',$method,$params,$j['result']??null);}catch(\Throwable $e){}}
   return ['ok'=>true,'message_id'=>(int)($j['result']['message_id']??0),'result'=>$j['result']??null];}
  return ['ok'=>false,'error'=>(string)($j['description']??($err!==''?$err:'HTTP '.$code)),'permanent'=>in_array($code,[400,403],true),'retry_after'=>(int)($j['parameters']['retry_after']??0)];
 }

 // ---------- values for each event ----------
 /** A public name (2026-10-30): first letter, ***, last letter — "J***s" (one or two letters: "J*"). */
 public static function mask(string $name): string {$c=mb_str_split(trim($name)?:'Player');$n=count($c);return $n<=2?$c[0].'*':$c[0].'***'.$c[$n-1];}
 private static function manila(int $ts,string $format): string {return (new \DateTimeImmutable('@'.$ts))->setTimezone(new \DateTimeZone('Asia/Manila'))->format($format);}
 /** usd "$1.00" · php "₱60.00" · clean: the exact dollar amount as people write it — "$1", "$2.50" (2026-11-26, {prize}). */
 public static function money(int $nano): array {$usd=$nano/1e9;$php=ProductService::fx('PHP');$rate=!empty($php['usable'])?(int)$php['rate_million']/1e6:60;$cents=(int)round($usd*100);
  return ['usd'=>'$'.number_format($usd,2),'php'=>'₱'.number_format($usd*$rate,$usd*$rate>=100?0:2),'clean'=>'$'.($cents%100===0?number_format(intdiv($cents,100)):number_format($cents/100,2))];}
 public static function raffleVars(array $r): array {
  $lobby=strtotime($r['lobby_at'].' UTC');$draw=strtotime($r['draw_at'].' UTC');$prizeNano=(int)$r['prize_blue_micro']*LedgerService::VALUE['blue'];$m=self::money($prizeNano);
  $next=RaffleService::drawTime((new \DateTimeImmutable($r['week']))->modify('+7 days')->format('Y-m-d'),RaffleService::config());
  $list=[];foreach(DB::all('SELECT w.draw_no,u.username FROM pe_raffle_winners w JOIN pe_users u ON u.id=w.user_id WHERE w.raffle_id=? AND w.reveal_at<=UTC_TIMESTAMP() ORDER BY w.draw_no',[$r['id']]) as $w)$list[]=(['🥇','🥈','🥉'][$w['draw_no']-1]??'🏅').' '.htmlspecialchars(self::mask((string)$w['username']),ENT_QUOTES,'UTF-8');
  return ['winners'=>(string)(int)$r['winners'],'prize'=>$m['clean'],'prize_blue'=>number_format((int)$r['prize_blue_micro']/1000000),'prize_usd'=>$m['usd'],'prize_php'=>$m['php'],'draw_day'=>self::manila($draw,'l'),'draw_time'=>self::manila($draw,'g:i A'),'lobby_time'=>self::manila($lobby,'g:i A'),
   'entries'=>(string)(int)$r['entries'],'seed_hash_short'=>substr((string)$r['seed_hash'],0,16),'seed_short'=>substr((string)$r['seed'],0,16),'winners_list'=>$list?implode("\n",$list):'—','next_draw'=>self::manila($next,'l, M j · g:i A'),'week'=>(string)$r['week'],
   'ads_per_ticket'=>(string)RaffleService::config()['ads_per_ticket'],'max_bonus'=>(string)RaffleService::config()['max_bonus'],'beacon_round'=>(string)($r['beacon_round']??'')];
 }
 /** Values for the dashboard preview and "Send test" (2026-11-06): the raffle the next raffle post describes, so an
  *  operator who changes the prize, the winners or the bonus rules sees each update with those numbers. This week's
  *  raffle while it is open or drawing; otherwise the next one, built from the settings the way current() builds it.
  *  What a raffle does not have yet (fingerprint, winners list, entries) keeps the generic sample. */
 public static function previewVars(): array {
  try{
   $c=RaffleService::config();$r=DB::one('SELECT * FROM pe_raffles WHERE week=?',[peWeekMonday()]);$real=$r&&in_array($r['status'],['open','locked'],true);
   if(!$real){$week=$r?(new \DateTimeImmutable(peWeekMonday()))->modify('+7 days')->format('Y-m-d'):peWeekMonday();$lobby=RaffleService::drawTime($week,$c);
    $r=['id'=>0,'week'=>$week,'lobby_at'=>gmdate('Y-m-d H:i:s',$lobby),'draw_at'=>gmdate('Y-m-d H:i:s',$lobby+$c['winners']*$c['gap_seconds']),'prize_blue_micro'=>$c['prize_blue']*1000000,'winners'=>$c['winners'],'entries'=>0,'seed_hash'=>'','seed'=>'','beacon_round'=>null];}
   $v=self::raffleVars($r);
   foreach(['seed_hash_short','seed_short'] as $k)if($v[$k]==='')unset($v[$k]);
   if($v['winners_list']==='—')unset($v['winners_list']);if(!$real)unset($v['entries']);
   return $v;
  }catch(\Throwable $e){error_log('Pald bot preview values: '.$e->getMessage());return [];}
 }
 /** The Telegram message a delivered row became (migration 036), so a raffle post can be corrected in place later. */
 private static function rememberMessage(int $id,int $messageId): void {try{DB::run('UPDATE pe_bot_outbox SET message_id=? WHERE id=?',[$messageId,$id]);}catch(\Throwable $e){}}
 /** The operator changed this week's raffle after its channel posts went out (prize, winners, schedule, bonus rules):
  *  each "Raffle is open" and "1 hour left" post is corrected in place with the same template, and posts still
  *  waiting to be sent go out with the new values. Posts delivered before message ids were kept cannot be edited.
  *  Returns how many posts were refreshed or queued for a correction. */
 public static function refreshRafflePosts(array $r): int {
  $s=self::settings();$vars=self::raffleVars($r);$week=(string)$r['week'];$expires=strtotime($r['lobby_at'].' UTC');$n=0;
  foreach(['raffle_open','raffle_reminder'] as $event){
   $p=self::render($event,$vars,$s);if(!$p)continue;
   foreach(DB::all('SELECT * FROM pe_bot_outbox WHERE dedupe LIKE ? ORDER BY id',[$event.':'.$week.'@%']) as $m){
    $old=json_decode((string)$m['payload'],true)?:[];$new=$p;if(!empty($old['expires']))$new['expires']=(int)$old['expires'];
    if(in_array($m['status'],['pending','retry'],true)){
     if(($old['text']??null)!==$new['text']||($old['buttons']??null)!==$new['buttons']){DB::run('UPDATE pe_bot_outbox SET payload=? WHERE id=?',[DB::json($new),$m['id']]);$n++;}
     continue;}
    $mid=(int)($m['message_id']??0);if($m['status']!=='sent'||$mid<=0)continue;
    $chat=(int)$m['chat_id'];$prefix=$event.'_edit:'.$week.'@'.$chat.':';
    // A newer correction replaces one still waiting; then compare with what the chat shows now.
    DB::run("UPDATE pe_bot_outbox SET status='expired' WHERE dedupe LIKE ? AND status IN ('pending','retry')",[$prefix.'%']);
    $shown=DB::one("SELECT payload FROM pe_bot_outbox WHERE dedupe LIKE ? AND status='sent' ORDER BY sent_at DESC,id DESC LIMIT 1",[$prefix.'%']);
    $shown=$shown?(json_decode((string)$shown['payload'],true)?:[]):$old;
    if(($shown['text']??null)===$new['text']&&($shown['buttons']??null)===$new['buttons'])continue;
    $edit=['text'=>$new['text'],'buttons'=>$new['buttons'],'edit'=>['message_id'=>$mid,'caption'=>!empty($old['photo'])&&mb_strlen(strip_tags((string)($old['text']??'')))<=1024],'expires'=>$expires];
    DB::run("INSERT INTO pe_bot_outbox(dedupe,event,chat_id,payload,created_at) VALUES(?,?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE payload=VALUES(payload),status='pending',attempts=0,error=NULL,next_attempt_at=NULL,sent_at=NULL,created_at=UTC_TIMESTAMP()",
     [$prefix.substr(sha1($new['text'].json_encode($new['buttons'])),0,16),$event.'_edit',$chat,DB::json($edit)]);$n++;
   }
  }
  if($n)self::$dirty=true;return $n;
 }
 /** A group receipt names its app on the line under the title ("App: PaldEarn"), as Learnify's and Hearnify's do. */
 private static function withApp(string $text): string {
  if(stripos($text,'App: PaldEarn')!==false)return $text;
  $parts=explode("\n",$text,2);
  return $parts[0]."\n\nApp: PaldEarn".(isset($parts[1])&&trim($parts[1])!==''?"\n".ltrim($parts[1],"\n"):'');
 }
 /** An approval receipt uses the same durable delivery as payment receipts, with its actual status. */
 public static function withdrawalApproved(array $w): void {
  $u=DB::one('SELECT username,tg_id FROM pe_users WHERE id=?',[(int)$w['user_id']]);
  $esc=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_HTML5,'UTF-8');
  // The payout's own currency (2026-10-31): ₱ only for a peso payout, never for a PayPal/TON player abroad.
  $cur=strtoupper((string)($w['currency']??'PHP'));$v=number_format((int)$w['payout_minor']/100,2);$amount=['PHP'=>'₱','USD'=>'$','EUR'=>'€','GBP'=>'£'][$cur]??'';$amount=$amount!==''?$amount.$v:$cur.' '.$v;
  $item=json_decode((string)($w['item_json']??''),true);
  // Game rewards (2026-10-29) name the item; cash keeps the amount and method.
  $text=is_array($item)?"✅ <b>Redeem approved</b>\n\nReceipt #".(int)$w['redeem_id']."\n".$esc(self::mask((string)$u['username']))." · <b>".$esc((string)($item['label']??''))."</b>\nPaid with: ".number_format((int)$w['blue_micro']/1000000)." Blue\nStatus: Approved\nDate: ".self::manila(time(),'M j, Y · g:i A')
   :"✅ <b>Redeem approved</b>\n\nReceipt #".(int)$w['redeem_id']."\n".$esc(self::mask((string)$u['username']))." · <b>".$amount."</b>\nMethod: ".$esc((string)$w['method'])."\nStatus: Approved\nDate: ".self::manila(time(),'M j, Y · g:i A');
  $groupText=$text;
  $payload=['text'=>$text,'buttons'=>[]];
  // Cash receipts carry the signed one-time review offer for the user's full approved cash-payout total.
  if(!is_array($item))try{
   require_once dirname(__DIR__,2).'/shared/app-dbs.php';
   require_once dirname(__DIR__,2).'/shared/payout-reviews.php';
   require_once dirname(__DIR__,2).'/shared/bot-update-buttons.php';
   $main=\waizMainPdo();$uid=(int)$w['user_id'];
   if($main&&$uid>0){
    $total=\waizPayoutReviewApprovedTotal($main,'paldearn',$uid);
    if($total){
     $offer=\waizPayoutReviewOffer($main,'paldearn',$uid,(int)$total['redeem_id'],(float)$total['php']);
     if($offer){
      $text.="\n\n⭐ ".\waizPayoutReviewOfferText($offer);
      $reviewButton=[['text'=>'⭐ Rate & review · +'.number_format((int)$offer['points']).' points back','url'=>$offer['url']]];
      $payload=['text'=>$text,'buttons'=>\waizBotUpdateKeyboard('paldearn',[$reviewButton])];
     }
    }
   }
  }catch(\Throwable $e){error_log('PaldEarn review receipt: '.$e->getMessage());}
  if((int)($u['tg_id']??0)>0)DB::run('INSERT IGNORE INTO pe_bot_outbox(dedupe,event,chat_id,payload,created_at) VALUES(?,?,?,?,UTC_TIMESTAMP())',['withdrawal_approved_dm:'.$w['public_id'],'withdrawal_approved_dm',(int)$u['tg_id'],DB::json($payload)]);
  // The group copy names the app, like every other app's receipt (owner, 2026-11-13: "add App: PaldEarn").
  $groupPayload=['text'=>self::withApp($groupText),'buttons'=>[],'common_receipt'=>['app'=>'pald','redeem_id'=>(int)$w['redeem_id'],'kind'=>'group_approved']];
  DB::run('INSERT IGNORE INTO pe_bot_outbox(dedupe,event,chat_id,payload,created_at) VALUES(?,?,0,?,UTC_TIMESTAMP())',['withdrawal_approved_common:'.$w['public_id'],'withdrawal_approved_post',DB::json($groupPayload)]);self::$dirty=true;
 }
 /** Player receipt + optional public proof when a withdrawal is marked paid. */
 public static function withdrawalPaid(array $w,string $ref): void {
  $u=DB::one('SELECT username FROM pe_users WHERE id=?',[(int)$w['user_id']]);$m=self::money((int)$w['usd_nano']);$local=$w['currency']==='PHP'?'₱'.number_format((int)$w['payout_minor']/100,2):$m['usd'];
  $item=json_decode((string)($w['item_json']??''),true);
  $vars=['amount_blue'=>number_format((int)$w['blue_micro']/1000000,2),'amount_usd'=>$m['usd'],'amount_local'=>$local,'method'=>is_array($item)?(string)($item['label']??$w['method']):(string)$w['method'],'destination'=>(string)$w['destination_masked'],'reference'=>$ref,'date'=>self::manila(time(),'M j, Y · g:i A'),'player'=>self::mask((string)($u['username']??''))];
  $paidDedupe='withdrawal_paid_dm:'.$w['public_id'];
  $paidQueued=self::queueDm('withdrawal_paid_dm',(int)$w['user_id'],$vars,$paidDedupe);
  if($paidQueued&&!is_array($item))try{
   require_once dirname(__DIR__,2).'/shared/app-dbs.php';
   require_once dirname(__DIR__,2).'/shared/payout-reviews.php';
   require_once dirname(__DIR__,2).'/shared/bot-update-buttons.php';
   $main=\waizMainPdo();$uid=(int)$w['user_id'];
   if($main&&$uid>0){
    $total=\waizPayoutReviewApprovedTotal($main,'paldearn',$uid);
    if($total){
     $offer=\waizPayoutReviewOffer($main,'paldearn',$uid,(int)$total['redeem_id'],(float)$total['php']);
     if($offer){
      $queuedRow=DB::one('SELECT id,chat_id,payload FROM pe_bot_outbox WHERE dedupe=? AND event=\'withdrawal_paid_dm\' LIMIT 1',[$paidDedupe]);
      if($queuedRow){
       $payload=json_decode((string)$queuedRow['payload'],true)?:[];
       $payload['text']=(string)($payload['text']??'')."\n\n⭐ ".\waizPayoutReviewOfferText($offer);
       $reviewButton=[['text'=>'⭐ Rate & review · +'.number_format((int)$offer['points']).' points back','url'=>$offer['url']]];
       $payload['buttons']=\waizBotUpdateKeyboard('paldearn',array_merge((array)($payload['buttons']??[]),[$reviewButton]));
       DB::run('UPDATE pe_bot_outbox SET payload=? WHERE id=?',[DB::json($payload),(int)$queuedRow['id']]);
      }
     }
    }
   }
  }catch(\Throwable $e){error_log('PaldEarn paid review receipt: '.$e->getMessage());}
  $redeemId=(int)($w['redeem_id']??0);if($redeemId<=0)return;
  // Every public payout uses the receipt destination switches, including PaldEarn.
  {
   $s=self::settings();$event=$s['events']['withdrawal_paid_post']??null;
   if($event&&!empty($event['enabled'])){
    $p=self::render('withdrawal_paid_post',$vars,$s);
    $p['text']=self::withApp((string)$p['text']);   // even when a saved template predates the "App:" line
    $p['common_receipt']=['app'=>'pald','redeem_id'=>$redeemId];
    DB::run('INSERT IGNORE INTO pe_bot_outbox(dedupe,event,chat_id,payload,created_at) VALUES(?,?,0,?,UTC_TIMESTAMP())',['withdrawal_paid_common:'.$w['public_id'],'withdrawal_paid_post',DB::json($p)]);self::$dirty=true;
   }
  }
 }
 /** Public post when a week's boards are settled: the global top 3 with their Gold. */
 /** A ranking prize as it was paid: Gold, or Gold + Iron on a board with the Iron split (RankingService::splitPrize). */
 private static function prizeText(int $goldMilli,bool $ironSplit): string {if(!$ironSplit)return number_format($goldMilli/1000,1).' Gold';$s=RankingService::splitPrize($goldMilli);return number_format($s['gold_milli']/1000,1).' Gold'.($s['iron']>0?' + '.number_format($s['iron']).' Iron':'');}
 public static function rankingResults(string $period,array $boards): void {
  $top=[];foreach(array_slice((array)($boards['global']['rows']??[]),0,3) as $i=>$r){$gold=(int)(DB::one("SELECT gold_milli FROM pe_awards_v2 WHERE period_id=? AND board='global' AND user_id=?",['weekly:'.$period,(int)$r['user_id']])['gold_milli']??0);$top[]=(['🥇','🥈','🥉'][$i]).' '.htmlspecialchars(self::mask((string)$r['username']),ENT_QUOTES,'UTF-8').' · '.number_format((int)$r['score']).($gold?' · '.self::prizeText($gold,!empty($boards['global']['iron_split'])):'');}
  $paid=(int)(DB::one('SELECT COUNT(DISTINCT user_id) n FROM pe_awards_v2 WHERE period_id=?',['weekly:'.$period])['n']??0);
  self::queue('ranking_results',['week'=>$period,'top_list'=>$top?implode("\n",$top):'—','paid_players'=>(string)$paid],'ranking_results:'.$period);
 }

 // ---------- live commands (@paldearn_bot /raffle /balance /rank) ----------
 /** Reply to a player's command with live data. Called from the shared webhook for bot 'paldearn'. */
 public static function command(string $cmd,int $telegramId,int $chatId): bool {
  $cmd=strtolower($cmd);if(!in_array($cmd,['raffle','balance','rank'],true))return false;
  $u=DB::one('SELECT id,username FROM pe_users WHERE tg_id=?',[$telegramId]);$open=[[['text'=>'🎮 Open Pald Earn','url'=>'https://t.me/'.self::username().'?startapp']]];
  if(!$u){self::deliver($chatId,['text'=>"Open <b>Pald Earn</b> once to create your account, then try /{$cmd} again.",'buttons'=>$open]);return true;}
  $uid=(int)$u['id'];
  if($cmd==='balance'){$b=LedgerService::balances($uid);$m=self::money((int)$b['blue']*LedgerService::VALUE['blue']);
   self::deliver($chatId,['text'=>"💎 <b>Your balances</b>\n\nPoints: <b>".number_format($b['points'])."</b>\nGold: <b>".number_format($b['gold']/1000,3)."</b>\nBlue: <b>".number_format($b['blue']/1000000,2)."</b> (≈ {$m['usd']} · {$m['php']})\nIrons: <b>".number_format($b['iron'])."</b>",'buttons'=>[[['text'=>'💎 Wallet','url'=>'https://t.me/'.self::username().'?startapp=wallet']]]]);return true;}
  if($cmd==='rank'){$v=RankingService::view($uid,'global');$p=$v['personal'];$need=max(0,10-(int)($p['rounds']??0));
   $text="🏆 <b>Global ranking · this week</b>\n\n".($p['rank']?'Your place: <b>#'.(int)$p['rank']."</b>\n":'').'Score: <b>'.number_format((int)($p['score']??0)).'</b>'.(!empty($p['ad_score'])?' (ads +'.number_format((int)$p['ad_score']).')':'')."\nRanked rounds: <b>".(int)($p['rounds']??0).'</b>'.($need?"\n\nPlay {$need} more ranked rounds to join.":'');
   self::deliver($chatId,['text'=>$text,'buttons'=>[[['text'=>'🏆 Rankings','url'=>'https://t.me/'.self::username().'?startapp=rankings']]]]);return true;}
  $s=RaffleService::state($uid);
  if(empty($s['enabled'])){self::deliver($chatId,['text'=>'🎟 The Pald Raffle is closed right now. Check back soon!','buttons'=>$open]);return true;}
  $vars=self::raffleVars(DB::one('SELECT * FROM pe_raffles WHERE id=?',[(int)$s['id']]));
  $me=$s['joined']?'✅ You are in — entry <b>#'.(int)$s['entry_no'].'</b>':($s['eligible']?'👉 You can join now.':'Finish this week’s goals to join ('.(int)$s['weekly']['done'].'/'.(int)$s['weekly']['total'].' tasks).');
  self::deliver($chatId,['text'=>"🎟 <b>Pald Raffle</b>\n\n{$vars['winners']} × <b>{$vars['prize_blue']} Blue</b> (≈ {$vars['prize_php']})\nLive draw: <b>{$vars['draw_day']} {$vars['lobby_time']}</b>\nPlayers in: <b>{$vars['entries']}</b>\n\n{$me}",'buttons'=>[[['text'=>'🎟 Open the raffle','url'=>'https://t.me/'.self::username().'?startapp=raffle']]]]);return true;
 }
}
