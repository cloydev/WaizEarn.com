<?php
// Durable, opt-in Telegram delivery for system events. Telegram only permits a
// bot to message a user after that user has started the bot.
require_once __DIR__ . '/shared/bot-share.php';
require_once __DIR__ . '/shared/bot-update-buttons.php';
require_once __DIR__ . '/shared/bot-notification-policy.php';
require_once __DIR__ . '/shared/bot-update-prefs.php';
require_once __DIR__ . '/shared/live-media.php';   // {date} · {week} · live ranking pictures (2026-11-29)
if (!function_exists('waizEnsureTelegramUserNotificationSchema')) {
function waizEnsureTelegramUserNotificationSchema(PDO $db): void {
    // Once per connection: a broadcast queues thousands of rows in one request.
    static $ready = [];
    if (isset($ready[spl_object_id($db)])) return;
    $ready[spl_object_id($db)] = true;
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_telegram_user_notifications (
        id BIGINT NOT NULL AUTO_INCREMENT, event_key VARCHAR(120) NOT NULL, user_id INT NOT NULL,
        telegram_id BIGINT NOT NULL, message TEXT NOT NULL, buttons_json TEXT DEFAULT NULL, status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
        attempts TINYINT NOT NULL DEFAULT 0, error_text VARCHAR(500) DEFAULT NULL, sent_at DATETIME DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME DEFAULT NULL,
        PRIMARY KEY(id), UNIQUE KEY uniq_tg_user_event(event_key,user_id), KEY idx_tg_notice(status,id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    ensureColumns($db, 'waiz_telegram_user_notifications', [
        'buttons_json'=>"ALTER TABLE waiz_telegram_user_notifications ADD COLUMN buttons_json TEXT DEFAULT NULL AFTER message",
        'media_json'=>"ALTER TABLE waiz_telegram_user_notifications ADD COLUMN media_json LONGTEXT DEFAULT NULL AFTER buttons_json",
        // Which bot delivers this row. Rows queued before the multi-bot split
        // belong to the app bot, which is what the default records.
        'bot'=>"ALTER TABLE waiz_telegram_user_notifications ADD COLUMN bot VARCHAR(32) NOT NULL DEFAULT 'learnify' AFTER media_json",
        'button_columns'=>"ALTER TABLE waiz_telegram_user_notifications ADD COLUMN button_columns TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER buttons_json",
        /* Delivery options Telegram offers per message. "Silent" was already a
           switch in Automatic updates but nothing carried it to the send, so it
           promised something it never did. "Protected" stops forwarding and
           saving — for a code or a receipt that should not travel. */
        'silent'=>"ALTER TABLE waiz_telegram_user_notifications ADD COLUMN silent TINYINT(1) NOT NULL DEFAULT 0 AFTER bot",
        'protect'=>"ALTER TABLE waiz_telegram_user_notifications ADD COLUMN protect TINYINT(1) NOT NULL DEFAULT 0 AFTER silent",
        /* 2026-10-03 — no message twice. lease_until: a row is RESERVED by the
           run sending it, so a second run (the minute cron overlapping a slow
           one, or a Dashboard "deliver now") can never pick it up as well.
           msg_hash: what was delivered, so the same automatic text never
           reaches the same chat twice in a day. */
        'lease_until'=>"ALTER TABLE waiz_telegram_user_notifications ADD COLUMN lease_until DATETIME NULL DEFAULT NULL AFTER attempts",
        'msg_hash'=>"ALTER TABLE waiz_telegram_user_notifications ADD COLUMN msg_hash CHAR(16) NULL DEFAULT NULL AFTER lease_until",
    ]);
    try {
        $q = $db->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='waiz_telegram_user_notifications' AND INDEX_NAME='idx_tg_chat_sent'");
        if ((int) $q->fetchColumn() === 0) $db->exec("ALTER TABLE waiz_telegram_user_notifications ADD KEY idx_tg_chat_sent(telegram_id,sent_at)");
    } catch (Throwable $e) { error_log('Telegram notification chat index: ' . $e->getMessage()); }
    /* The dedupe identity is the CHAT, not the account. A subscriber who only
       pressed Start on the bot has no account row, so it used to be given a
       synthetic negative user_id derived from the order rows happened to arrive
       in — which changed between runs and defeated INSERT IGNORE entirely. Those
       rows now carry user_id 0, so keying on user_id would instead collapse every
       bare subscriber into a single row per event. telegram_id is unique for both
       kinds of recipient, which is what makes it the right key.
       MariaDB cannot prepare SHOW, so the index is probed via information_schema. */
    try {
        $has = static function (string $name) use ($db): bool {
            $q = $db->prepare("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='waiz_telegram_user_notifications' AND INDEX_NAME=?");
            $q->execute([$name]); return ((int) $q->fetchColumn()) > 0;
        };
        if (!$has('uniq_tg_event_chat')) {
            $db->exec("DELETE a FROM waiz_telegram_user_notifications a JOIN waiz_telegram_user_notifications b ON a.event_key=b.event_key AND a.telegram_id=b.telegram_id AND a.id>b.id");
            $db->exec("ALTER TABLE waiz_telegram_user_notifications ADD UNIQUE KEY uniq_tg_event_chat(event_key,telegram_id)");
        }
        if ($has('uniq_tg_user_event')) $db->exec("ALTER TABLE waiz_telegram_user_notifications DROP INDEX uniq_tg_user_event");
    } catch (Throwable $e) { error_log('Telegram notification index: ' . $e->getMessage()); }
}
function waizEnsureTelegramUserBroadcastSchema(PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_telegram_user_broadcasts (id INT NOT NULL AUTO_INCREMENT,title VARCHAR(160) NOT NULL,message TEXT NOT NULL,buttons_json TEXT DEFAULT NULL,status ENUM('scheduled','sending','sent','failed','cancelled') NOT NULL DEFAULT 'scheduled',scheduled_at DATETIME DEFAULT NULL,sent_count INT NOT NULL DEFAULT 0,failed_count INT NOT NULL DEFAULT 0,error_text TEXT DEFAULT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME DEFAULT NULL,PRIMARY KEY(id),KEY idx_tg_user_broadcast(status,scheduled_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    ensureColumns($db,'waiz_telegram_user_broadcasts',[
        'media_json'=>"ALTER TABLE waiz_telegram_user_broadcasts ADD COLUMN media_json LONGTEXT DEFAULT NULL AFTER buttons_json",
        'bot'=>"ALTER TABLE waiz_telegram_user_broadcasts ADD COLUMN bot VARCHAR(32) NOT NULL DEFAULT 'learnify' AFTER media_json",
        // NULL = every subscriber of the bot. A telegram id = that one person.
        'target_telegram_id'=>"ALTER TABLE waiz_telegram_user_broadcasts ADD COLUMN target_telegram_id BIGINT NULL DEFAULT NULL AFTER bot",
        'target_label'=>"ALTER TABLE waiz_telegram_user_broadcasts ADD COLUMN target_label VARCHAR(120) NULL DEFAULT NULL AFTER target_telegram_id",
        'button_columns'=>"ALTER TABLE waiz_telegram_user_broadcasts ADD COLUMN button_columns TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER buttons_json",
        // Delivery options the composer offers (see the notification queue).
        'silent'=>"ALTER TABLE waiz_telegram_user_broadcasts ADD COLUMN silent TINYINT(1) NOT NULL DEFAULT 0 AFTER button_columns",
        'protect'=>"ALTER TABLE waiz_telegram_user_broadcasts ADD COLUMN protect TINYINT(1) NOT NULL DEFAULT 0 AFTER silent",
    ]);
}
function waizTelegramSubscriberButtonsFromInput(array $input): array {
    $json=$input['buttons_json']??null;
    if(is_string($json)&&trim($json)!==''){
        $json=json_decode($json,true);
        if(json_last_error()!==JSON_ERROR_NONE||!is_array($json))throw new InvalidArgumentException('Buttons must be a valid list.');
    }
    if(is_array($json)){
        if(count($json)>16)throw new InvalidArgumentException('A broadcast supports at most 16 buttons (4 × 4).');
        $buttons=[];
        foreach(array_slice($json,0,16) as $i=>$raw){
            if(!is_array($raw))continue;
            $type=strtolower((string)($raw['type']??'link'));
            $type=['custom'=>'link','invite_share'=>'share_invite'][$type]??$type;
            if(!in_array($type,['link','open_app','share_invite','forward','tutorial'],true))throw new InvalidArgumentException('Button '.($i+1).' has an unsupported action.');
            if($type==='tutorial'){$target=(string)($raw['target_app']??'');if(!defined('WAIZ_TUTORIAL_TARGETS')||!in_array($target,WAIZ_TUTORIAL_TARGETS,true))throw new InvalidArgumentException('Button '.($i+1).': choose which Tutorial Page it opens.');}
            $text=mb_substr(trim((string)($raw['text']??'')),0,64);
            if($text==='')throw new InvalidArgumentException('Button '.($i+1).' needs a name.');
            $button=['type'=>$type,'text'=>$text];
            if($type==='link'){
                $url=trim((string)($raw['url']??''));
                if(!filter_var($url,FILTER_VALIDATE_URL)||!preg_match('~^https://~i',$url))throw new InvalidArgumentException('Button '.($i+1).' needs a valid HTTPS link.');
                $button['url']=$url;
            }
            if($type==='tutorial')$button['target_app']=(string)($raw['target_app']??'');
            if($type==='open_app'){
                $target=preg_replace('/[^a-z0-9_-]/','',strtolower((string)($raw['target_app']??'')));
                if($target!==''&&(!function_exists('waizBotRegistry')||!isset(waizBotRegistry()[$target])))throw new InvalidArgumentException('Button '.($i+1).' targets an unavailable app.');
                $button['target_app']=$target;
            }
            $buttons[]=$button;
        }
        return $buttons;
    }
    $buttons=[];
    for($i=1;$i<=2;$i++){
        $type=(string)($input['button'.$i.'_type']??'custom');$type=in_array($type,['share_invite','invite_share'],true)?'share_invite':(in_array($type,['open_app','custom','link'],true)?$type:'custom');
        $text=mb_substr(trim((string)($input['button'.$i.'_text']??'')),0,64);$url=trim((string)($input['button'.$i.'_url']??''));
        if($type==='share_invite'){if($text!=='')$buttons[]=['type'=>'share_invite','text'=>$text];continue;}
        if($type==='open_app'){if($text!=='')$buttons[]=['type'=>'open_app','text'=>$text,'target_app'=>(string)($input['button'.$i.'_target_app']??'')];continue;}
        if($text===''&&$url==='')continue;
        if($text===''||!filter_var($url,FILTER_VALIDATE_URL)||!preg_match('~^https://~i',$url))throw new InvalidArgumentException('Each custom button needs a name and valid HTTPS link.');
        $buttons[]=['type'=>'custom','text'=>$text,'url'=>$url];
    }
    $extra=preg_split('/\r\n|\r|\n/',(string)($input['buttons_extra']??''))?:[];
    foreach($extra as $line){if(count($buttons)>=8)break;[$text,$url]=array_pad(explode('|',$line,2),2,'');$text=mb_substr(trim($text),0,64);$url=trim($url);if($text===''&&$url==='')continue;if($text===''||!filter_var($url,FILTER_VALIDATE_URL)||!preg_match('~^https://~i',$url))throw new InvalidArgumentException('Each additional button must be: Button text | https://link');$buttons[]=['type'=>'custom','text'=>$text,'url'=>$url];}
    return $buttons;
}
/** Slugs whose audience is the main user table, resolved from the bot registry. */
function waizBotSharesAppUsers(string $bot): bool {
    if (!function_exists('waizBotRegistry')) return $bot==='learnify'||$bot==='company';
    $row = waizBotRegistry()[$bot] ?? null;
    return is_array($row) && !empty($row['app_users']);
}
/**
 * Everyone the named bot may privately message: the players who pressed Start on
 * that bot, plus — only for a bot the players authenticate through — the accounts
 * that carry a Telegram id. A bot with its own separate audience never inherits
 * the main user table, so a Hearnify broadcast cannot spray Learnify players.
 */
/**
 * The players of a bot's own app (owner, 2026-11-14: "each bot can send to ALL its subscribers"). Hearnify, Pald Earn and
 * Tracearn players open their app through that app's bot, so a broadcast from that bot is for them too — not only for
 * the people the shared webhook happened to record (many only ever opened the Mini App, or started before subscriber
 * tracking). Dummy ranking players are left out. Each app has its own database (shared/app-dbs.php); an unreachable one
 * costs only its own players. Keyed by Telegram id.
 */
function waizBotAppPlayers(string $bot): array {
    require_once __DIR__ . '/shared/app-dbs.php';
    $out = [];
    $add = static function (int $tg, string $name, string $lang, string $country) use (&$out): void {
        if ($tg <= 0 || $tg === 777000111) return;   // 777000111 = the local demo player, never a real chat
        $out[$tg] = ['user_id' => 0, 'telegram_id' => $tg, 'name' => $name !== '' ? $name : 'Ka-Waiz', 'user_code' => '', 'language' => $lang, 'country' => $country];
    };
    try {
        if ($bot === 'hearnify' && ($h = waizHearnifyPdo())) {
            foreach ($h->query("SELECT telegram_id, COALESCE(NULLIF(username,''), first_name, '') AS name, COALESCE(language_code,'') AS lang, COALESCE(country_code,'') AS country
                                FROM hf_users WHERE telegram_id > 0 AND COALESCE(is_dummy, 0) = 0")->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r)
                $add((int) $r['telegram_id'], (string) $r['name'], (string) $r['lang'], (string) $r['country']);
        } elseif ($bot === 'paldearn' && ($p = waizPaldearnPdo())) {
            foreach ($p->query("SELECT u.tg_id, COALESCE(u.username,'') AS name, COALESCE(pr.language, u.language, '') AS lang, COALESCE(pr.country, u.geo_country, '') AS country
                                FROM pe_users u LEFT JOIN pe_profiles pr ON pr.user_id = u.id WHERE u.tg_id > 0 AND COALESCE(u.is_dummy, 0) = 0")->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r)
                $add((int) $r['tg_id'], (string) $r['name'], (string) $r['lang'], (string) $r['country']);
        } elseif ($bot === 'tracearn' && ($t = waizTracearnPdo())) {
            foreach ($t->query('SELECT telegram_id FROM tr_users WHERE telegram_id > 0')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r)
                $add((int) $r['telegram_id'], '', '', '');
        }
    } catch (Throwable $e) { error_log('waizBotAppPlayers(' . $bot . '): ' . $e->getMessage()); }
    return $out;
}
/**
 * Everyone the named bot may privately message (see below). $appPlayers: a manual broadcast also reaches every player of
 * the bot's own app (waizBotAppPlayers) — automatic updates keep their own, narrower audience and pacing.
 */
function waizTelegramBroadcastRecipients(PDO $db, string $bot='learnify', bool $appPlayers = false): array {
    ensureTelegramBotSubscribersSchema($db); $out=[];
    if (waizBotSharesAppUsers($bot)) {
        /* language + geo_country ride along because the reminder worker has no
           request, no session and no geo lookup: whatever personalises a message
           has to come out of this one query or it is simply not available. */
        $users=$db->query("SELECT id,username,user_code,language,geo_country,COALESCE(telegram_id,tg_user_id,0) telegram_id FROM users WHERE COALESCE(telegram_id,tg_user_id,0)>0")->fetchAll(PDO::FETCH_ASSOC)?:[];
        foreach($users as $u){$tg=(int)$u['telegram_id'];if($tg>0)$out[$tg]=['user_id'=>(int)$u['id'],'telegram_id'=>$tg,'name'=>(string)($u['username']??'Ka-Waiz'),'user_code'=>(string)($u['user_code']??''),'language'=>(string)($u['language']??''),'country'=>(string)($u['geo_country']??'')];}
    }
    $excluded = [];
    if ($bot === 'promoters') {
        require_once __DIR__ . '/promoters/bootstrap.php';
        \Waiz\Promoters\App\Schema::ensure();
        // Promoters members (rebuilt 2026-11-19): notifications off, a blocked bot or a banned account are left out.
        foreach (\Waiz\Promoters\Lib\Db::all('SELECT telegram_id, first_name, tg_username, locale, country, bot_status, notify, status FROM pm_members') as $m) {
            $tg = (int) $m['telegram_id'];
            if (!(int) $m['notify'] || $m['bot_status'] === 'blocked' || $m['status'] === 'banned') { $excluded[$tg] = true; continue; }
            if ($m['bot_status'] === 'started') $out[$tg] = ['user_id' => 0, 'telegram_id' => $tg, 'name' => $m['tg_username'] ?: $m['first_name'],
                'user_code' => '', 'language' => $m['locale'], 'country' => $m['country'] ?? ''];
        }
        $blocked = $db->prepare('SELECT telegram_id FROM waiz_telegram_bot_subscribers WHERE bot = ? AND active = 0');
        $blocked->execute([$bot]);
        foreach ($blocked->fetchAll(PDO::FETCH_COLUMN) as $tg) $excluded[(int) $tg] = true;
    }
    $subQ=$db->prepare("SELECT telegram_id,username,first_name FROM waiz_telegram_bot_subscribers WHERE active=1 AND bot=?");
    $subQ->execute([$bot]); $subs=$subQ->fetchAll(PDO::FETCH_ASSOC)?:[];
    /* A bare subscriber has no account row, so its identity is the telegram id.
       The old synthetic -$n key came from the order rows happened to arrive in,
       which changes between runs and defeated the INSERT IGNORE dedupe. */
    foreach($subs as $sub){$tg=(int)$sub['telegram_id'];if($tg<=0)continue;if(!isset($out[$tg]))$out[$tg]=['user_id'=>0,'telegram_id'=>$tg,'name'=>(string)($sub['username']?:$sub['first_name']?:'Ka-Waiz'),'user_code'=>'','language'=>'','country'=>''];else $out[$tg]['name']=(string)($sub['username']?:$sub['first_name']?:$out[$tg]['name']);}
    if ($appPlayers && !waizBotSharesAppUsers($bot) && $bot !== 'promoters') {
        // The app's own players; anyone whose chat refused this bot before (blocked, deleted) stays out.
        $refused = $db->prepare('SELECT telegram_id FROM waiz_telegram_bot_subscribers WHERE bot = ? AND active = 0');
        $refused->execute([$bot]);
        $gone = array_flip(array_map('intval', $refused->fetchAll(PDO::FETCH_COLUMN) ?: []));
        foreach (waizBotAppPlayers($bot) as $tg => $row) if (!isset($out[$tg]) && !isset($gone[$tg])) $out[$tg] = $row;
    }
    foreach ($excluded as $tg => $_) unset($out[$tg]);
    return array_values($out);
}
function waizCreateTelegramUserBroadcast(array $data): array {
    $db=getDB();waizEnsureTelegramUserBroadcastSchema($db);$title=mb_substr(trim((string)($data['title']??'')),0,160);$message=mb_substr(trim((string)($data['message']??'')),0,3000);
    if($title===''||$message==='')return ['success'=>false,'message'=>'Title and message details are required.'];
    $at=trim((string)($data['scheduled_at']??''));$time=$at?strtotime($at):time();if(!$time)return ['success'=>false,'message'=>'Choose a valid date and time.'];if($at&&$time<=time())return ['success'=>false,'message'=>'Scheduled time must be in the future.'];
    $bot=(string)($data['bot']??'learnify');
    if(!function_exists('waizBotRegistry')||!isset(waizBotRegistry()[$bot]))return ['success'=>false,'message'=>'Choose a bot that is configured with a token.'];
    if(waizBotToken($bot)==='')return ['success'=>false,'message'=>'That bot has no API token configured yet.'];
    $media=is_array($data['media_items']??null)?array_values(array_filter($data['media_items'],static fn($item):bool=>is_array($item)&&trim((string)($item['url']??''))!=='')):[];
    if(count($media)>5)return ['success'=>false,'message'=>'A Telegram post can include up to 5 media files.'];
    $targetTg = (int) ($data['target_telegram_id'] ?? 0);
    $targetLabel = mb_substr(trim((string) ($data['target_label'] ?? '')), 0, 120);
    $columns=max(1,min(4,(int)($data['button_columns']??1)));
    $db->prepare("INSERT INTO waiz_telegram_user_broadcasts(title,message,buttons_json,button_columns,media_json,bot,target_telegram_id,target_label,silent,protect,status,scheduled_at,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?, 'scheduled',?,NOW(),NOW())")
       ->execute([$title,$message,json_encode(array_slice((array)($data['buttons']??[]),0,16),JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),$columns,json_encode($media,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),$bot,$targetTg>0?$targetTg:null,$targetTg>0?$targetLabel:null,!empty($data['silent'])?1:0,!empty($data['protect'])?1:0,date('Y-m-d H:i:s',$time)]);
    return ['success'=>true,'id'=>(int)$db->lastInsertId(),'message'=>$at?'Subscriber broadcast scheduled.':'Subscriber broadcast queued.'];
}
function waizListTelegramUserBroadcasts(): array {
    $db=getDB();waizEnsureTelegramUserBroadcastSchema($db);waizEnsureTelegramUserNotificationSchema($db);
    $rows=$db->query("SELECT id,title,message,bot,target_telegram_id,target_label,buttons_json,button_columns,media_json,status,scheduled_at,sent_count,failed_count,created_at FROM waiz_telegram_user_broadcasts ORDER BY id DESC LIMIT 30")->fetchAll(PDO::FETCH_ASSOC)?:[];
    $stats=$db->prepare("SELECT SUM(status='sent') sent,SUM(status='failed') failed,SUM(status='pending') pending FROM waiz_telegram_user_notifications WHERE event_key=?");
    foreach($rows as &$r){$stats->execute(['broadcast_'.(int)$r['id']]);$s=$stats->fetch(PDO::FETCH_ASSOC)?:[];$r['sent_count']=(int)($s['sent']??$r['sent_count']);$r['failed_count']=(int)($s['failed']??$r['failed_count']);$r['pending_count']=(int)($s['pending']??0);if($r['status']==='sending'&&$r['pending_count']===0)$r['status']=$r['failed_count']>0?'sent_with_errors':'sent';}unset($r);return $rows;
}
function waizProcessTelegramUserBroadcasts(int $limit=5, ?int $onlyId=null): array {
    $db=getDB();waizEnsureTelegramUserBroadcastSchema($db);waizEnsureTelegramUserNotificationSchema($db);$where=$onlyId!==null?'status=\'scheduled\' AND scheduled_at IS NOT NULL AND scheduled_at<=NOW() AND id=?':'status=\'scheduled\' AND scheduled_at IS NOT NULL AND scheduled_at<=NOW()';$st=$db->prepare("SELECT * FROM waiz_telegram_user_broadcasts WHERE {$where} ORDER BY scheduled_at ASC LIMIT ?");$bind=1;if($onlyId!==null)$st->bindValue($bind++,$onlyId,PDO::PARAM_INT);$st->bindValue($bind,max(1,min(10,$limit)),PDO::PARAM_INT);$st->execute();$done=0;
    foreach($st->fetchAll(PDO::FETCH_ASSOC) as $b){$claim=$db->prepare("UPDATE waiz_telegram_user_broadcasts SET status='sending',updated_at=NOW() WHERE id=? AND status='scheduled'");$claim->execute([(int)$b['id']]);if(!$claim->rowCount())continue;$bot=(string)($b['bot']??'learnify')?:'learnify';$recipients=waizTelegramBroadcastRecipients($db,$bot,true);$targetTg=(int)($b['target_telegram_id']??0);/* An audience of one: the same pipeline, filtered. */if($targetTg>0){$recipients=array_values(array_filter($recipients,static fn(array $r):bool=>(int)$r['telegram_id']===$targetTg));if(!$recipients)$recipients=[['user_id'=>0,'telegram_id'=>$targetTg,'name'=>(string)($b['target_label']??'Ka-Waiz'),'user_code'=>'']];}$botUser=function_exists('waizBotUsername')?(waizBotUsername($bot)?:'learnifyapp_bot'):'learnifyapp_bot';try{$sendDay=new DateTimeImmutable((string)($b['scheduled_at']?:'now'),new DateTimeZone('Asia/Manila'));}catch(Throwable $e){$sendDay=null;}$ins=$db->prepare("INSERT IGNORE INTO waiz_telegram_user_notifications(event_key,user_id,telegram_id,message,buttons_json,button_columns,media_json,bot,silent,protect,status,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,'pending',NOW(),NOW())");$buttonTemplates=json_decode((string)($b['buttons_json']??'[]'),true)?:[];$botLabel=function_exists('waizBotRegistry')?(string)(waizBotRegistry()[$bot]['label']??'Learnify'):'Learnify';
        foreach($recipients as $u){
            $name=trim((string)$u['name'])?:'Ka-Waiz';$code=trim((string)($u['user_code']??''));$invite='https://t.me/'.$botUser.'?startapp'.($code!==''?'='.rawurlencode($code):'');
            // {date} / {week} (2026-11-29): the broadcast's own day — a scheduled one shows its scheduled day.
            $render=static fn(string $v):string=>waizDateTokens(str_replace(['{username}','{invite_link}'],[$name,$invite],$v),$sendDay);$body='<b>'.htmlspecialchars($render((string)$b['title']),ENT_QUOTES,'UTF-8')."</b>\n\n".htmlspecialchars($render((string)$b['message']),ENT_QUOTES,'UTF-8');
            $personalButtons=[];foreach(array_slice($buttonTemplates,0,16) as $button){$text=mb_substr(trim($render((string)($button['text']??''))),0,64);if($text==='')continue;$type=(string)($button['type']??'link');if($type==='custom')$type='link';if($type==='invite_share')$type='share_invite';$out=['text'=>$text];/* Share buttons open Telegram's Share Message dialog (shared/bot-share.php): people only. */if($type==='share_invite')$out=waizBotShareButton($text,$bot,'invite');elseif($type==='forward')$out=waizBotShareButton($text,$bot,'bc',(string)(int)$b['id']);elseif($type==='tutorial'){$out['url']=function_exists('waizTutorialLink')?waizTutorialLink((string)($button['target_app']??'')):'';}elseif($type==='open_app'){$target=trim((string)($button['target_app']??''))?:$bot;$out['url']=function_exists('waizBotUserInviteLink')?waizBotUserInviteLink((int)$u['telegram_id'],$target):$invite;}else{$out['url']=trim((string)($button['url']??''));}if(isset($out['url'])&&!filter_var($out['url'],FILTER_VALIDATE_URL))continue;$personalButtons[]=$out;}
            $ins->execute(['broadcast_'.(int)$b['id'],(int)$u['user_id'],(int)$u['telegram_id'],$body,json_encode($personalButtons,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),max(1,min(4,(int)($b['button_columns']??1))),(string)($b['media_json']??'[]'),$bot,(int)($b['silent']??0),(int)($b['protect']??0)]);
        }
        $db->prepare("UPDATE waiz_telegram_user_broadcasts SET sent_count=0,failed_count=0,updated_at=NOW() WHERE id=?")->execute([(int)$b['id']]);$done++;}
    return ['success'=>true,'processed'=>$done];
}
function waizQueuePrivateTelegramNotification(int $userId, string $type, string $title, string $message): void {
    /* Receipts only (owner, 2026-11-29: "update only users when its user redeem request approve or not like only the
       reciept will on"): a withdrawal approved / sent or declined still reaches the member in Telegram. Task and bonus
       results ("Task Approved", "Bonus Claimed" …) stay in the app's own notifications, as Get Code already did. */
    if ($userId <= 0 || !in_array($type, ['redeem_approved','redeem_declined'], true)) return;
    // Get Code progress and reward notices are in-app only. This is an
    // unconditional product rule, not a switch that can accidentally be reset.
    if (str_starts_with($title, 'Get Code ')) return;
    try {
        $db = getDB(); waizEnsureTelegramUserNotificationSchema($db);
        $st = $db->prepare("SELECT COALESCE(telegram_id, tg_user_id, 0) FROM users WHERE id = ? LIMIT 1"); $st->execute([$userId]);
        $telegramId = (int)$st->fetchColumn(); if ($telegramId <= 0) return;
        $event = 'private_' . $type . '_' . $userId . '_' . substr(hash('sha256', $title . "\n" . $message), 0, 32);
        $body = "🔔 <b>" . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . "</b>\n\n" . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . "\n\nOpen Learnify for details.";
        $db->prepare("INSERT IGNORE INTO waiz_telegram_user_notifications (event_key,user_id,telegram_id,message,status,created_at,updated_at) VALUES (?,?,?,?, 'pending', NOW(), NOW())")
           ->execute([$event, $userId, $telegramId, $body]);
    } catch (Throwable $e) { error_log('Could not queue private Telegram notification: ' . $e->getMessage()); }
}
/**
 * Deliver queued notifications — never the same message twice (2026-10-03).
 *
 * Why members got doubles: four things drain this queue (the minute cron and
 * three Dashboard buttons), and the old loop SELECTed pending rows and only
 * marked them sent AFTER Telegram answered. A slow run (set_time_limit() does
 * not count network waits on Linux) was still sending when the next minute's
 * run started, and both sent the same rows. A timeout that Telegram had in fact
 * delivered was also retried, and a manual "Send now" plus the scheduled copy
 * of the same update reached the same chat twice in one day.
 *
 *   1. One sender at a time: a MySQL named lock across every caller.
 *   2. Each row is RESERVED (lease_until) by an atomic UPDATE before it is sent.
 *   3. Only failures Telegram never delivered are retried (flood control, no
 *      connection). A read timeout may have delivered, so it is not retried;
 *      neither is a row whose photo already went out.
 *   4. Routine updates require three days away and send once per absence.
 *      Weekly start and final-hour notices send once each per bot/week.
 */
if (!defined('WAIZ_AUTO_DAILY_CAP')) define('WAIZ_AUTO_DAILY_CAP', 3);

/** Automatic (not operator-composed, not transactional) rows: deduped by text. */
function waizTgIsAutomaticEvent(string $eventKey): bool {
    return waizBotRoutineEvent($eventKey);
}

/** How a failed Telegram call should be treated: retry | final | uncertain. */
function waizTgFailureKind(string $error): string {
    $e = strtolower($error);
    if ($e === '') return 'retry';
    // Telegram refused for good: blocked, deleted, no such chat, bad payload.
    if (preg_match('/forbidden|blocked|chat not found|deactivated|user not found|bad request|kicked|not enough rights/', $e)) return 'final';
    // Never left this server, or Telegram asked us to slow down: not delivered.
    if (preg_match("/too many requests|retry after|could not resolve|failed to connect|connection refused|couldn't connect|connection timed out|no token|ssl connect|bad gateway|gateway|internal server error|service unavailable/", $e)) return 'retry';
    // A read timeout / empty reply: Telegram may already have delivered it.
    return 'uncertain';
}

/**
 * Media comes first; the final text owns the keyboard once. Composed messages
 * keep exactly their selected buttons. Built-in automatic notices explicitly
 * request standard navigation. The queue and Send test share this sender.
 * @return array{ok:bool, error:string, parts:int, buttons:int}
 */
function waizTgDeliver(string $bot, int $chatId, string $message, array $buttons, int $columns, array $media, array $delivery = [], bool $automaticNavigation = false): array {
    $clean = [];
    foreach (array_slice($buttons, 0, 16) as $b) {
        if (!is_array($b) || empty($b['text'])) continue;
        if (isset($b['url']) && filter_var($b['url'], FILTER_VALIDATE_URL)) $clean[] = ['text' => $b['text'], 'url' => $b['url']];
        elseif (!empty($b['web_app']['url']) && filter_var($b['web_app']['url'], FILTER_VALIDATE_URL)) $clean[] = ['text' => $b['text'], 'web_app' => ['url' => $b['web_app']['url']]];
        elseif (isset($b['switch_inline_query_chosen_chat'])) $clean[] = ['text' => $b['text'], 'switch_inline_query_chosen_chat' => $b['switch_inline_query_chosen_chat']];
    }
    $keyboard = array_chunk($clean, max(1, min(4, $columns)));
    if ($automaticNavigation) $keyboard = waizBotUpdateKeyboard($bot, $keyboard);
    $markup = ['inline_keyboard' => $keyboard];
    $ok = true; $partsSent = 0; $error = '';
    // A live ranking picture ("live:rank:<app>", 2026-11-29) is drawn now — or the one drawn in the last 10 minutes is
    // used again — and sent as our own file; when it cannot be drawn the words still go.
    $media = waizLiveMediaApply($media, 'url');
    $single = static function (array $item) use ($bot, $chatId, $delivery): bool {
        $url = trim((string) ($item['url'] ?? ''));
        $kind = (string) ($item['kind'] ?? ''); $mime = (string) ($item['mime'] ?? ''); $p = ['chat_id' => $chatId] + $delivery;
        // Every video as a playable VIDEO, never a file to download (waizBotVideoPayload uploads our own clip).
        if ($kind === 'video' || str_starts_with($mime, 'video/')) { $p = function_exists('waizBotVideoPayload') ? waizBotVideoPayload($url, $p) : $p + ['video' => $url, 'supports_streaming' => true]; $method = 'sendVideo'; }
        elseif ($mime === 'image/gif') { $p['animation'] = $url; $method = 'sendAnimation'; }
        elseif (!empty($item['live']) && function_exists('waizBotPhotoPayload')) { $p = waizBotPhotoPayload($url, $p); $method = 'sendPhoto'; }
        elseif (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) || ($mime === '' && $kind === 'image')) { $p['photo'] = $url; $method = 'sendPhoto'; }
        else { $p['document'] = $url; $method = 'sendDocument'; }
        return waizBotApiFor($bot, $method, $p) !== null;
    };
    // Two or more photos / videos go out as ONE album — one post, as the operator sees it in the composer (owner,
    // 2026-11-15: "1 to 5 media in one post of the bot"). A GIF or a file cannot join an album and goes on its own.
    // If Telegram refuses the album, the files go one by one as before, so a post never arrives with less than it did.
    $items = array_values(array_filter(array_slice($media, 0, 5), static fn($i): bool => is_array($i) && trim((string) ($i['url'] ?? '')) !== ''));
    $albumable = static fn(array $i): bool => ($i['kind'] ?? '') === 'video' || str_starts_with((string) ($i['mime'] ?? ''), 'video/')
        || in_array((string) ($i['mime'] ?? ''), ['image/jpeg', 'image/png', 'image/webp'], true) || (($i['mime'] ?? '') === '' && ($i['kind'] ?? '') === 'image');
    $album = array_values(array_filter($items, $albumable));
    $rest = array_values(array_filter($items, static fn(array $i): bool => !$albumable($i)));
    if (count($album) >= 2) {
        if (!function_exists('waizCardAlbumRequest')) require_once __DIR__ . '/shared/bot-cards.php';
        $list = array_map(static fn(array $i): array => ['path' => trim((string) $i['url']),
            'type' => (($i['kind'] ?? '') === 'video' || str_starts_with((string) ($i['mime'] ?? ''), 'video/')) ? 'video' : 'image'], $album);
        [$method, $payload] = waizCardAlbumRequest(['chat_id' => $chatId] + $delivery, $list, '');
        $res = waizBotApiFor($bot, $method, $payload);
        if (is_array($res) && $res) { $partsSent += count($album); $album = []; }
        else error_log('Telegram album refused (' . $bot . ' ' . $chatId . '): ' . (string) ($GLOBALS['waizBotLastError'] ?? '') . ' — sending the files one by one.');
    }
    foreach (array_merge($album, $rest) as $item) {
        if (!$single($item)) { $ok = false; $error = (string) ($GLOBALS['waizBotLastError'] ?? ''); break; }
        $partsSent++;
    }
    if ($ok) {
        $params = ['chat_id' => $chatId, 'text' => $message, 'parse_mode' => 'HTML', 'link_preview_options' => ['is_disabled' => true]] + $delivery;
        if ($keyboard) $params['reply_markup'] = $markup;
        $ok = waizBotApiFor($bot, 'sendMessage', $params) !== null;
        if (!$ok) $error = (string) ($GLOBALS['waizBotLastError'] ?? '');
    }
    return ['ok' => $ok, 'error' => $error, 'parts' => $partsSent, 'buttons' => array_sum(array_map('count', $keyboard))];
}
function waizProcessTelegramUserNotifications(int $limit = 100, ?string $onlyEventKey = null, ?DateTimeImmutable $at = null): array {
    $db = null; $locked = false;
    try {
        $db = getDB(); waizEnsureTelegramUserNotificationSchema($db);
        if (!function_exists('waizBotApiFor')) { @require_once __DIR__ . '/learnify/protected/config.local.php'; @require_once __DIR__ . '/learnify/bot_functions.php'; }
        if (!function_exists('waizBotApiFor')) return ['success'=>false,'sent'=>0,'message'=>'Telegram bot is unavailable.'];

        // 1. One sender at a time. A Dashboard "send now" waits briefly; the
        //    cron simply leaves the queue to the run already working on it.
        $wait = $onlyEventKey !== null ? 5 : 0;
        $lk = $db->prepare('SELECT GET_LOCK(?, ?)');
        $lk->execute([waizTgSendLockName($db), $wait]);
        $locked = (int) $lk->fetchColumn() === 1;
        if (!$locked) return ['success'=>true,'sent'=>0,'busy'=>true,'message'=>'Another delivery run is sending right now; it will deliver these too.'];

        $clock = $at ?? new DateTimeImmutable('now');
        $timestamp = $clock->getTimestamp();
        $now = date('Y-m-d H:i:s', $timestamp);
        $eventWhere = $onlyEventKey !== null ? ' AND event_key=?' : '';
        // Every bot in turn (2026-11-14): the first waiting message of each bot, then the second of each, … so one bot's
        // big broadcast never holds back another bot's. Ranking start / last-call reminders still lead within each bot.
        $prio = "CASE WHEN event_key REGEXP '^auto_(learnify_(weekly|monthly)|hearnify_pulse|paldearn_week|tracearn_week)_(start|last)_' THEN 0 ELSE 1 END";
        $where = "status IN ('pending','failed') AND attempts < 5{$eventWhere} AND (lease_until IS NULL OR lease_until < ?)";
        $pick = static function (string $sql) use ($db, $onlyEventKey, $now, $limit): array {
            $st = $db->prepare($sql);
            $bind = 1;
            if ($onlyEventKey !== null) $st->bindValue($bind++, $onlyEventKey, PDO::PARAM_STR);
            $st->bindValue($bind++, $now, PDO::PARAM_STR);
            $st->bindValue($bind, max(1, min(500, $limit)), PDO::PARAM_INT);
            $st->execute();
            return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        };
        try {
            $rows = $pick("SELECT * FROM (SELECT n.*, ROW_NUMBER() OVER (PARTITION BY n.bot ORDER BY {$prio}, n.id) AS bot_turn
                                            FROM waiz_telegram_user_notifications n WHERE {$where}) q
                           ORDER BY q.bot_turn, {$prio}, q.id LIMIT ?");
        } catch (PDOException $e) {
            // A database without window functions: one queue in order, as before.
            $rows = $pick("SELECT * FROM waiz_telegram_user_notifications WHERE {$where} ORDER BY {$prio}, id ASC LIMIT ?");
        }

        $claim = $db->prepare("UPDATE waiz_telegram_user_notifications SET lease_until=?, updated_at=NOW()
                                WHERE id=? AND status IN ('pending','failed') AND attempts < 5 AND (lease_until IS NULL OR lease_until < ?)");
        $finish = $db->prepare("UPDATE waiz_telegram_user_notifications
                                   SET status=?, attempts=?, error_text=?, sent_at=?, msg_hash=?, lease_until=NULL, updated_at=NOW() WHERE id=?");
        $twice = $db->prepare("SELECT 1 FROM waiz_telegram_user_notifications
                                WHERE telegram_id=? AND bot=? AND msg_hash=? AND status='sent' AND sent_at >= ? AND id<>? LIMIT 1");
        $todayAuto = $db->prepare("SELECT event_key FROM waiz_telegram_user_notifications
                                    WHERE telegram_id=? AND bot=? AND status='sent' AND sent_at >= ? AND msg_hash IS NOT NULL");
        // sent_at is written with PHP's clock, so "today" is measured with it too.
        $dayStart = $clock->setTimezone(new DateTimeZone('Asia/Manila'))->setTime(0,0)
            ->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
        $sent = 0; $skipped = 0; $slowDown = false; $activity = []; $history = []; $updatesOff = [];

        foreach ($rows as $row) {
            if ($slowDown) break;   // Telegram said "too many requests": stop this run.
            $id = (int) $row['id'];
            // 2. Reserve the row. Another caller that already took it wins.
            $claim->execute([date('Y-m-d H:i:s', $timestamp + 900), $id, $now]);
            if ($claim->rowCount() !== 1) continue;

            $attempts = (int) $row['attempts'] + 1;
            $chatId = (int) $row['telegram_id'];
            $rowBot = (string) ($row['bot'] ?? 'learnify') ?: 'learnify';
            $eventKey = (string) $row['event_key'];
            $hash = substr(hash('sha256', $rowBot . "\n" . (string) $row['message'] . "\n" . (string) ($row['media_json'] ?? '')), 0, 16);

            if (preg_match('/<b>Get Code (?:Progress|Reward)<\/b>/i', (string) $row['message'])) {
                $finish->execute(['failed', 5, 'Get Code bot notification disabled.', null, null, $id]);
                continue;
            }
            // Settings › Notifications off (2026-11-26): the private copies of Pald Earn's channel updates (pald_…) skip
            // the member too. Scheduled updates are checked in waizBotNotificationSkipReason just below.
            if (!waizTgIsAutomaticEvent($eventKey) && waizBotUpdatesKey($eventKey)) {
                $updatesOff[$rowBot] ??= waizBotUpdatesOff($db, $rowBot);
                if (isset($updatesOff[$rowBot][$chatId])) { $finish->execute(['failed', 5, 'Skipped: the member turned off this bot\'s updates (Settings › Notifications).', null, null, $id]); $skipped++; continue; }
            }
            // Recheck at delivery: a member may have returned since queueing.
            if (waizTgIsAutomaticEvent($eventKey)) {
                $activity[$rowBot] ??= waizBotNotificationActivity($db,$rowBot);
                $history[$rowBot] ??= waizBotNotificationHistory($db,$rowBot);
                $reason=waizBotNotificationSkipReason($rowBot,$eventKey,$chatId,$clock,$activity[$rowBot],$history[$rowBot]);
                if ($reason!=='') { $finish->execute(['failed',5,'Skipped: '.$reason,null,null,$id]); $skipped++; continue; }
                $twice->execute([$chatId, $rowBot, $hash, date('Y-m-d H:i:s', $timestamp - 20 * 3600), $id]);
                if ($twice->fetchColumn() && waizBotWeeklyNotice($rowBot,$eventKey)[0]==='') { $finish->execute(['failed', 5, 'Skipped: this chat already received the same message today.', null, null, $id]); $skipped++; continue; }
                $todayAuto->execute([$chatId, $rowBot, $dayStart]);
                $autoToday = 0;
                foreach ($todayAuto->fetchAll(PDO::FETCH_COLUMN) ?: [] as $k) if (waizTgIsAutomaticEvent((string) $k)) $autoToday++;
                if ($autoToday >= WAIZ_AUTO_DAILY_CAP && waizBotWeeklyNotice($rowBot,$eventKey)[0]==='') { $finish->execute(['failed', 5, 'Skipped: daily limit of automatic messages for this chat.', null, null, $id]); $skipped++; continue; }
            }

            /* Delivery options Telegram takes on every send: silent means it
               arrives without a sound, protected means it cannot be forwarded
               or saved. Both ride along with the media items too, or a photo
               would ping while its caption did not. */
            $delivery = [];
            if ((int) ($row['silent'] ?? 0) === 1) $delivery['disable_notification'] = true;
            if ((int) ($row['protect'] ?? 0) === 1) $delivery['protect_content'] = true;
            $out = waizTgDeliver($rowBot, $chatId, (string) $row['message'],
                json_decode((string) ($row['buttons_json'] ?? '[]'), true) ?: [], (int) ($row['button_columns'] ?? 1),
                json_decode((string) ($row['media_json'] ?? '[]'), true) ?: [], $delivery, waizTgIsAutomaticEvent($eventKey));
            $ok = $out['ok']; $partsSent = $out['parts']; $error = $out['error'];
            if ($ok) {
                $finish->execute(['sent', $attempts, null, $now, $hash, $id]);
                if (waizTgIsAutomaticEvent($eventKey)) $history[$rowBot][$chatId][]=['event_key'=>$eventKey,'sent_epoch'=>$timestamp];
                $sent++;
                continue;
            }
            // 3. Retry only what Telegram certainly never delivered.
            $kind = waizTgFailureKind($error);
            if ($partsSent > 0) $kind = 'uncertain';      // the photo already reached them
            if (stripos($error, 'too many requests') !== false) $slowDown = true;
            $note = mb_substr(($error !== '' ? $error : 'Telegram rejected the notification or media.')
                . ($kind === 'uncertain' ? ' — not retried: it may already have been delivered.' : ''), 0, 500);
            $finish->execute(['failed', $kind === 'retry' ? $attempts : 5, $note, null, null, $id]);
            if ($kind==='uncertain' && waizTgIsAutomaticEvent($eventKey)) $history[$rowBot][$chatId][]=['event_key'=>$eventKey,'sent_epoch'=>$timestamp];
            if ($kind === 'final' && preg_match('/forbidden|blocked|chat not found|deactivated|kicked/i', $error)) {
                ensureTelegramBotSubscribersSchema($db);
                $db->prepare("UPDATE waiz_telegram_bot_subscribers SET active=0,bot_status='unreachable',blocked_at=NOW() WHERE telegram_id=? AND bot=?")->execute([$chatId, $rowBot]);
            }
        }
        return ['success' => true, 'sent' => $sent, 'skipped' => $skipped, 'picked' => count($rows), 'slow' => $slowDown];
    } catch (Throwable $e) {
        error_log('Telegram user notification error: ' . $e->getMessage());
        return ['success' => false, 'sent' => 0];
    } finally {
        if ($locked && $db instanceof PDO) { try { $db->prepare('SELECT RELEASE_LOCK(?)')->execute([waizTgSendLockName($db)]); } catch (Throwable $e) {} }
    }
}

/**
 * Keep delivering until the queue is empty or the time is up (owner, 2026-11-14: "each bot can send to all its
 * subscribers … even when they are offline"). The old minute worker sent 50 messages a minute, so a broadcast to a few
 * thousand people took hours and later ones waited behind it. Batches of up to 100, every bot in turn; it stops early
 * when Telegram asks to slow down, when another run holds the sender, or when nothing is left.
 */
function waizDrainTelegramUserNotifications(float $seconds, ?string $onlyEventKey = null, int $max = 6000): array {
    $start = microtime(true);
    $sent = 0; $skipped = 0; $runs = 0; $stop = '';
    while (($left = $seconds - (microtime(true) - $start)) > 1.0 && $sent + $skipped < $max) {
        $batch = waizProcessTelegramUserNotifications($left > 20 ? 100 : 25, $onlyEventKey);
        $runs++;
        $sent += (int) ($batch['sent'] ?? 0);
        $skipped += (int) ($batch['skipped'] ?? 0);
        if (empty($batch['success'])) { $stop = 'error'; break; }
        if (!empty($batch['busy'])) { $stop = 'busy'; break; }
        if (!empty($batch['slow'])) { $stop = 'telegram asked to slow down'; break; }
        if ((int) ($batch['picked'] ?? 0) === 0) { $stop = 'queue empty'; break; }
    }
    return ['success' => true, 'sent' => $sent, 'skipped' => $skipped, 'runs' => $runs, 'stopped' => $stop ?: 'time', 'seconds' => round(microtime(true) - $start, 1)];
}

/**
 * After a dashboard "send now" answered the browser, keep delivering THIS broadcast in the same PHP process — on hosts
 * that can finish a request early (PHP-FPM / LiteSpeed). Anything left still goes out with the minute worker.
 */
function waizDrainAfterResponse(string $eventKey, float $seconds = 150.0): void {
    register_shutdown_function(static function () use ($eventKey, $seconds): void {
        if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
        elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
        else return;   // the browser would wait for the whole run; the minute worker delivers the rest instead
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        ignore_user_abort(true);
        @set_time_limit((int) $seconds + 30);
        try { waizDrainTelegramUserNotifications($seconds, $eventKey); } catch (Throwable $e) { error_log('broadcast background delivery: ' . $e->getMessage()); }
    });
}

/** The named lock is per database, so a test DB never blocks the live queue. */
function waizTgSendLockName(PDO $db): string {
    static $name = [];
    $k = spl_object_id($db);
    if (!isset($name[$k])) {
        $schema = '';
        try { $schema = (string) $db->query('SELECT DATABASE()')->fetchColumn(); } catch (Throwable $e) {}
        $name[$k] = 'waiz_tg_send_' . substr(hash('sha256', $schema), 0, 16);
    }
    return $name[$k];
}

/* ─────────────────────────────────────────────────────────────────────────────
   THE RECIPIENT DETECTOR

   A reminder is built by a cron with no request, no session, no cookie and no
   geo lookup, so the only things that can personalise it are the columns
   waizTelegramBroadcastRecipients() carries. learnify/functions.php has richer
   helpers (waizUserRegionInfo / waizRegionMoney) but they read $_SESSION and the
   request's IP and are not even loaded in the worker — calling them here threw on
   every single user, and the catch fell back to a hardcoded peso string. That is
   why every member saw pesos no matter where they were.

   THE FALLBACK IS PHILIPPINES, DELIBERATELY. Of 14,608 accounts, 7,802 carry
   geo_country='PH' and 6,695 carry no country at all; the entire rest of the
   world is a long tail in single digits (IN 20, NG 9, SA 9, SG 7, US 4). A US
   default would quote ~6,700 overwhelmingly Filipino members in dollars, which is
   the exact bug this codebase has already shipped once.
   ───────────────────────────────────────────────────────────────────────────── */
if (!defined('WAIZ_REMINDER_FALLBACK_LANGUAGE')) define('WAIZ_REMINDER_FALLBACK_LANGUAGE', 'english');
if (!defined('WAIZ_REMINDER_FALLBACK_COUNTRY'))  define('WAIZ_REMINDER_FALLBACK_COUNTRY',  'PH');

/** Points → the recipient's own money, as a formatted string. 1000 points = ₱1. */
function waizReminderMoney(array $recipient, int $points): string
{
    $php = $points / 1000;
    $language = trim((string)($recipient['language'] ?? '')) ?: WAIZ_REMINDER_FALLBACK_LANGUAGE;
    $country  = strtoupper(trim((string)($recipient['country'] ?? ''))) ?: WAIZ_REMINDER_FALLBACK_COUNTRY;
    try {
        if (function_exists('waizLocaleEngine')) waizLocaleEngine();
        if (function_exists('waizResolveLocale') && function_exists('waizFormatMoney')) {
            $loc      = waizResolveLocale($language, $country);
            $currency = (string)($loc['currency'] ?? 'PHP');
            /* The RAW rate, never waizConvertFromPhp(): its step rounding is for
               goals and minimums, and a prize is a number we are reporting, not a
               threshold we are enforcing. waizRedeemReceiptText() does the same.
               `rate` is CURRENCY PER PESO (USD is 0.0166… = 1/60), so it
               multiplies — dividing turned a ₱15,000 prize into $900,000. */
            $rate   = (float)($loc['rate'] ?? 1);
            $amount = $rate > 0 ? $php * $rate : $php;
            return waizFormatMoney($amount, $currency);
        }
    } catch (Throwable $e) { error_log('Reminder money: ' . $e->getMessage()); }
    return '₱' . number_format($php, 2);
}



/** The Top 1–3 Monthly prizes, in this recipient's money. */
function waizReminderPrizeList(array $recipient): array
{
    $tiers = [];
    try { $cfg = function_exists('wlrSettings') ? wlrSettings() : []; $tiers = $cfg['monthly']['tiers'] ?? []; }
    catch (Throwable $e) { $tiers = []; }
    $out = [];
    foreach (['r1', 'r2', 'r3'] as $i => $key) {
        $points = (int)($tiers[$key]['points'] ?? 0);
        $money  = waizReminderMoney($recipient, $points);
        /* A currency whose smallest shown unit is a whole one — USD, EUR — renders
           a small prize as "$0", which reads as "you win nothing" rather than as a
           rounding artefact. The points are always true, so drop the money line for
           that recipient instead of quoting them zero. */
        if ($points > 0 && preg_match('/^\D*0(?:[.,]0+)?\D*$/u', $money)) $money = '';
        $out[$i] = ['points' => $points, 'money' => $money];
    }
    return $out;
}

/**
 * The ONE renderer. The cron and the dashboard preview both call this, so a
 * preview cannot drift from what Telegram actually receives.
 */
function waizRenderReminderMessage(string $body, array $recipient, string $bot = 'learnify'): string
{
    $season = static function (): string {
        try {
            $c = waizSeasonTaskSettings();
            return "Season Task requirements this week:\n• " . number_format($c['correct_target']) . ' correct answers in a day on ' . (int)$c['correct_days'] . " days\n• Finish the Daily Mission on " . (int)$c['mission_days'] . " days\n• Take the Wednesday Exam or finish in the Weekly Top 100\n• Collect " . number_format($c['points_target']) . ' points';
        } catch (Throwable $e) { return 'Open the app to review this week’s Season Task requirements.'; }
    };
    $prizes = waizReminderPrizeList($recipient);
    $rewards = [];
    foreach ($prizes as $i => $p) {
        $rewards[] = $p['money'] !== ''
            ? '#' . ($i + 1) . ' ' . $p['money'] . ' (' . number_format($p['points']) . ' points)'
            : '#' . ($i + 1) . ' ' . number_format($p['points']) . ' points';
    }
    $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'));

    return strtr($body, [
        '{username}'  => (string)($recipient['name'] ?? 'Ka-Waiz'),
        '{season}'    => $season(),
        '{rewards}'   => implode("\n", $rewards),
        '{prize1}'    => $prizes[0]['money'] ?? '',
        '{prize2}'    => $prizes[1]['money'] ?? '',
        '{prize3}'    => $prizes[2]['money'] ?? '',
        '{date}'      => waizTokenDate($now),   // "Aug 17, 2026" (2026-11-29)
        '{week}'      => waizTokenWeek($now),   // "Nov 23 to Nov 29"
        '{days_left}' => (string)max(0, (int)$now->format('t') - (int)$now->format('j')),
    ]);
}

function waizReminderSettings(bool $fresh=false): array {
    static $cache=null;if($cache!==null&&!$fresh)return $cache;
    $db=getDB();$db->exec("CREATE TABLE IF NOT EXISTS waiz_bot_reminder_settings(setting_key VARCHAR(40) PRIMARY KEY,setting_value TEXT NOT NULL,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    try{$type=(string)$db->query("SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='waiz_bot_reminder_settings' AND COLUMN_NAME='setting_value'")->fetchColumn();if($type!==''&&$type!=='text')$db->exec("ALTER TABLE waiz_bot_reminder_settings MODIFY setting_value TEXT NOT NULL");}catch(Throwable $e){}
    $defaults=['reminder_bot'=>'learnify','exam_enabled'=>'1','exam_time'=>'07:00','weekly_enabled'=>'1','weekly_start_time'=>'07:00','weekly_last_time'=>'19:00','monthly_enabled'=>'1','monthly_start_time'=>'07:00','monthly_last_time'=>'19:00','brainpass_enabled'=>'0','auto_image_url'=>'','auto_buttons_json'=>'[]','auto_button_columns'=>'2',
      'exam_title'=>'Wednesday Exam','exam_body'=>"Today’s exam has two batches: Batch 1 starts at 12:00 PM; Batch 2 joins from 1:00 PM and starts at 7:30 PM (Philippine time).\n\n{season}",
      'weekly_start_title'=>'Weekly Ranking starts today','weekly_start_body'=>"Participate by answering quizzes correctly. Your own correct answers from Monday through Sunday determine your rank.\n\n{season}",
      'weekly_last_title'=>'Weekly Ranking · last day','weekly_last_body'=>'The Weekly Ranking closes tonight. Open Learnify now and add your final correct answers before the board freezes.',
      'monthly_title'=>'Monthly Ranking starts today','monthly_body'=>"Hi {username}! Invite new friends this month. Their correct answers build your Monthly Ranking score.\n\nTop rewards in your currency:\n{rewards}",
      'monthly_last_title'=>'Monthly Ranking · last day','monthly_last_body'=>"{username}, the Monthly Ranking closes tonight. Last chance to climb.\n\nTop rewards in your currency:\n{rewards}",
      'brainpass_title'=>'BrainPass is full','brainpass_body'=>'{username}, your BrainPass energy is full. Open Learnify now and use it before the next recharge is wasted.'];
    $ins=$db->prepare('INSERT IGNORE INTO waiz_bot_reminder_settings(setting_key,setting_value) VALUES(?,?)');foreach($defaults as $k=>$v)$ins->execute([$k,$v]);
    $rows=$db->query('SELECT setting_key,setting_value FROM waiz_bot_reminder_settings')->fetchAll(PDO::FETCH_KEY_PAIR)?:[];return $cache=$rows+$defaults;
}
function waizSaveReminderSettings(array $in): array {
    $allowed=['reminder_bot','exam_enabled','exam_time','weekly_enabled','weekly_start_time','weekly_last_time','monthly_enabled','monthly_start_time','exam_title','exam_body','weekly_start_title','weekly_start_body','weekly_last_title','weekly_last_body','monthly_title','monthly_body','monthly_last_time','monthly_last_title','monthly_last_body','brainpass_enabled','brainpass_title','brainpass_body','auto_image_url','auto_buttons_json','auto_button_columns'];$db=getDB();waizReminderSettings();/* An upsert, not an UPDATE. waizReminderSettings() seeds rows but returns early
       from its static cache, so a key added after that cache was warmed — every
       monthly_last_* key on the deploy that introduces them — matched zero rows and
       the edit was discarded while the save still reported success. */
    $q=$db->prepare('INSERT INTO waiz_bot_reminder_settings(setting_key,setting_value,updated_at) VALUES(?,?,NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=NOW()');
    foreach($allowed as $k){if(!array_key_exists($k,$in))continue;$v=str_ends_with($k,'_enabled')?(!empty($in[$k])?'1':'0'):trim((string)$in[$k]);if(str_ends_with($k,'_time')&&!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/',$v))throw new InvalidArgumentException('Use a valid 24-hour reminder time.');if(str_ends_with($k,'_title'))$v=mb_substr($v,0,160);if(str_ends_with($k,'_body'))$v=mb_substr($v,0,3000);if($k==='reminder_bot'&&(!function_exists('waizBotRegistry')||!isset(waizBotRegistry()[$v])))throw new InvalidArgumentException('Choose a configured bot.');if($k==='auto_image_url'&&$v!==''&&(!filter_var($v,FILTER_VALIDATE_URL)||!preg_match('~^https://~i',$v)))throw new InvalidArgumentException('Use a valid HTTPS image URL.');if($k==='auto_button_columns')$v=(string)max(1,min(4,(int)$v));if($k==='auto_buttons_json'){try{$list=json_decode($v,true,16,JSON_THROW_ON_ERROR);}catch(Throwable $e){throw new InvalidArgumentException('Automatic-update buttons are invalid.');}if(!is_array($list)||count($list)>16)throw new InvalidArgumentException('Use no more than 16 buttons.');foreach($list as $b)if(!is_array($b)||trim((string)($b['text']??''))===''||!filter_var((string)($b['url']??''),FILTER_VALIDATE_URL)||!preg_match('~^https://~i',(string)($b['url']??'')))throw new InvalidArgumentException('Each button needs a label and HTTPS URL.');}$q->execute([$k,$v]);}
    return waizReminderSettings(true);
}
/** Queue one notice when a linked Learnify member's passive recharge reaches max. */
function waizQueueBrainpassFullReminders(array $settings,string $bot,array $delivery): int {
    if(($settings['brainpass_enabled']??'0')!=='1'||$bot!=='learnify')return 0;
    $db=getDB();waizEnsureTelegramUserNotificationSchema($db);$max=function_exists('brainpassMax')?brainpassMax():25;$seconds=function_exists('brainpassRechargeSeconds')?brainpassRechargeSeconds():3600;$now=time();$recipients=waizTelegramBroadcastRecipients($db,$bot);$lookup=[];foreach($recipients as $u)if((int)($u['user_id']??0)>0)$lookup[(int)$u['user_id']]=$u;if(!$lookup)return 0;
    $ids=array_keys($lookup);$marks=implode(',',array_fill(0,count($ids),'?'));$q=$db->prepare("SELECT id,brainpass,brainpass_recharged_at,created_at FROM users WHERE id IN ({$marks})");$q->execute($ids);$ins=$db->prepare("INSERT IGNORE INTO waiz_telegram_user_notifications(event_key,user_id,telegram_id,message,buttons_json,button_columns,media_json,bot,status,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,'pending',NOW(),NOW())");$n=0;
    foreach($q->fetchAll(PDO::FETCH_ASSOC)?:[] as $row){$uid=(int)$row['id'];$have=max(0,(int)$row['brainpass']);/* A null recharge anchor is common for accounts created at full energy. Use the stable account creation time — using `$now` generated a new dedupe key on every cron minute and spammed the same full-energy notice. */$anchor=strtotime((string)($row['brainpass_recharged_at']??''))?:strtotime((string)($row['created_at']??''))?:1;$due=$have>=$max?$anchor:$anchor+max(0,$max-$have)*$seconds;if($due>$now)continue;$u=$lookup[$uid];$key='brainpass_full_'.$uid.'_'.$due;$title=waizRenderReminderMessage((string)$settings['brainpass_title'],$u);$body=waizRenderReminderMessage((string)$settings['brainpass_body'],$u);$ins->execute([$key,$uid,(int)$u['telegram_id'],'🔋 <b>'.htmlspecialchars($title,ENT_QUOTES,'UTF-8')."</b>\n\n".$body,json_encode($delivery['buttons']??[],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),max(1,min(4,(int)($delivery['columns']??1))),json_encode($delivery['media']??[],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),$bot]);$n+=$ins->rowCount();}
    return $n;
}
/**
 * Superseded 2026-09-23 by shared/bot-autopilot.php: automatic updates are no
 * longer one bot's six fixed reminders but a per-bot event board (Hearnify's
 * chart and league, PaldEarn's and Tracearn's weekly board, plus anything the
 * operator adds). The Learnify settings were copied into the new table once,
 * so this entry point simply hands over — one worker, never two senders.
 */
function waizProcessAutomaticReminders(): array {
    require_once __DIR__.'/shared/bot-autopilot.php';
    return waizAutoRun();
}
}
