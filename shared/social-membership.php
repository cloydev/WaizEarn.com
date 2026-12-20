<?php
declare(strict_types=1);

/** Shared onboarding and task verification. Identity always comes from app auth. */
final class WaizSocial
{
    private static array $ready=[];
    public static function schema(PDO $db): void
    {
        $key=spl_object_id($db);if(isset(self::$ready[$key]))return;
        if($db->inTransaction())throw new LogicException('Initialize social tasks before starting a transaction.');
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_social_members (
            user_id BIGINT NOT NULL, task_key VARCHAR(80) NOT NULL, telegram_id BIGINT NOT NULL,
            state VARCHAR(20) NOT NULL, checked_at BIGINT NOT NULL, verified_bot VARCHAR(32) NOT NULL DEFAULT '', target_chat VARCHAR(80) NOT NULL DEFAULT '',
            PRIMARY KEY(user_id,task_key)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_social_claims (
            user_id BIGINT NOT NULL, task_key VARCHAR(80) NOT NULL, points INT NOT NULL,
            telegram_id BIGINT NOT NULL, claimed_at DATETIME NOT NULL,
            PRIMARY KEY(user_id,task_key)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_social_onboarding (
            user_id BIGINT NOT NULL, telegram_id BIGINT NOT NULL, completed_at DATETIME NOT NULL, requirements_json TEXT NULL,
            PRIMARY KEY(user_id,telegram_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        if(!$db->query("SHOW COLUMNS FROM waiz_social_members LIKE 'target_chat'")->fetchColumn())$db->exec("ALTER TABLE waiz_social_members ADD COLUMN target_chat VARCHAR(80) NOT NULL DEFAULT ''");
        if(!$db->query("SHOW COLUMNS FROM waiz_social_onboarding LIKE 'requirements_json'")->fetchColumn()) {
            try { $db->exec('ALTER TABLE waiz_social_onboarding ADD COLUMN requirements_json TEXT NULL'); }
            catch(PDOException $e) { if((int)($e->errorInfo[1]??0)!==1060)throw $e; }
        }
        self::$ready[$key]=true;
    }

    private static function main(): ?PDO
    {
        if(isset($GLOBALS['waiz_social_main']))return $GLOBALS['waiz_social_main'];
        require_once __DIR__.'/app-dbs.php';return waizMainPdo();
    }

    public static function channels(): array
    {
        $cash=(string)(getenv('WAIZ_CASHOUTS_CHAT_ID')?:'');
        $file=dirname(__DIR__).'/protected/social-channels.php';
        // CLI fixtures must not inherit the installation's private channel.
        if(PHP_SAPI==='cli'&&array_key_exists('waiz_social_config_file',$GLOBALS))$file=(string)$GLOBALS['waiz_social_config_file'];
        if(is_file($file)){$cfg=require $file;$cash=(string)($cfg['cashouts_chat_id']??$cash);}
        if($cash===''){
            try{$main=self::main();if($main)$cash=(string)($main->query("SELECT chat_id FROM waiz_social_config WHERE id=1")->fetchColumn()?:'');}
            catch(PDOException $e){if((int)($e->errorInfo[1]??0)!==1146)throw $e;}
        }
        if(!preg_match('/^-100\d{6,}$/D',$cash)){
            $cash='';
            try{$db=self::main();if($db){$ids=$db->query("SELECT DISTINCT chat_id FROM waiz_bot_broadcast_chats WHERE active=1 AND UPPER(TRIM(title))='CASHOUTS' AND chat_id<0")->fetchAll(PDO::FETCH_COLUMN);if(count($ids)===1)$cash=(string)$ids[0];}}
            catch(Throwable $e){error_log('Social channel lookup: '.$e->getMessage());}
        }
        /* "gate" = the card's place in Join to continue (owner, 2026-11-26: exactly three cards — Waiz Earn Community,
           SlumberLoot, then "Select your chat language"); 0 = a Social task only (its Points reward stays as it was).
           "social" false = not a Social task either: PAYOUTS (owner, 2026-11-26 — formerly CASHOUTS, proof of payouts) is
           never required and appears only in each app's Settings and on its redeem/withdraw page, so it is neither listed
           nor claimable here. The order of this list is kept (Dashboard › Destinations reads it by the key "cashouts"). */
        return [
            ['key'=>'community','title'=>'Waiz Earn Community','sub'=>'Updates about Learnify, Hearnify, Pald Earn and more','url'=>'https://t.me/waizearn','logo'=>'images/logo.png','chat'=>'@waizearn','points'=>150,'kind'=>'channel','gate'=>1],
            ['key'=>'paldearn_channel','title'=>'PALDEARN','url'=>'https://t.me/paldearn','logo'=>'paldearn/images/logo.png','chat'=>'@paldearn','points'=>150,'kind'=>'channel','gate'=>0],
            ['key'=>'cashouts','title'=>'PAYOUTS','url'=>'https://t.me/+WrL7WGJPEqdhM2U1','logo'=>'images/CASHOUTS.png','chat'=>$cash,'points'=>150,'kind'=>'channel','gate'=>0,'social'=>false],
            // "channel" tasks cover verified Telegram memberships, including groups.
            // The WaizEarn Chat (owner, 2026-11-24; topics 2026-11-26): the member picks a language topic of @waizearnchat;
            // being in the group — or in any language chat the bots can check — counts (member()).
            ['key'=>'waizearn_chat','title'=>'Select your chat language','sub'=>'Chat with members in your language','url'=>'https://t.me/waizearnchat','logo'=>'images/waizearnchat.png','chat'=>self::MAIN_CHAT,'points'=>150,'kind'=>'channel','chat_type'=>'supergroup','verification_bot'=>'company','gate'=>3],
            // Upcoming partner (owner, 2026-11-26): @waizearn_bot is an admin there, so it verifies the join. No Points.
            ['key'=>'slumberloot','title'=>'SlumberLoot','sub'=>'Upcoming partner · 2027','url'=>'https://t.me/SlumberLoot','logo'=>self::partnerLogo('slumberloot',''),'chat'=>'@SlumberLoot','points'=>0,'kind'=>'channel','verification_bot'=>'company','gate'=>2],
        ];
    }

    /** The WaizEarn Chat (@waizearnchat): the global chat and its language topics are one Telegram group. */
    public const MAIN_CHAT='-1004416172735';

    /** Join to continue: the required cards, in their order. */
    private static function gate(): array
    {
        $gate=array_values(array_filter(self::channels(),static fn($t)=>!empty($t['gate'])));
        usort($gate,static fn($a,$b)=>$a['gate']<=>$b['gate']);
        return $gate;
    }

    /** A partner's picture: one the owner saved in images/partners (png, jpg or webp), else the channel's own Telegram
        picture that refreshPartnerLogos() saved in uploads/partners, else $fallback (the card then shows its initial). */
    private static function partnerLogo(string $name,string $fallback): string
    {
        foreach(['png','jpg','webp'] as $ext)if(is_file(dirname(__DIR__)."/images/partners/$name.$ext"))return "images/partners/$name.$ext";
        if(is_file(dirname(__DIR__)."/uploads/partners/$name.jpg"))return "uploads/partners/$name.jpg?v=".(int)filemtime(dirname(__DIR__)."/uploads/partners/$name.jpg");
        return $fallback;
    }

    /** The minute scheduler (live server): saves each partner channel's Telegram picture once, through @waizearn_bot (an
        admin there). While the file is missing it tries at most once every 6 hours; a development computer never asks
        Telegram unless the local test double is configured. */
    public static function refreshPartnerLogos(): array
    {
        $out=[];
        foreach(['slumberloot'=>'@SlumberLoot'] as $name=>$chat){
            $dir=dirname(__DIR__).'/uploads/partners';$file="$dir/$name.jpg";
            if(self::partnerLogo($name,'')!==''){$out[$name]='ok';continue;}
            if(PHP_OS_FAMILY==='Windows'&&!defined('WAIZ_TELEGRAM_API_BASE')){$out[$name]='local';continue;}
            $clock=sys_get_temp_dir().'/waiz-partner-logo-'.md5(__DIR__.$name);
            if(is_file($clock)&&filemtime($clock)>time()-21600){$out[$name]='waiting';continue;}
            @touch($clock);
            require_once dirname(__DIR__).'/learnify/bot_functions.php';
            $c=waizBotApiFor('company','getChat',['chat_id'=>$chat],6);
            $id=is_array($c)?(string)($c['photo']['big_file_id']??''):'';
            $f=$id!==''?waizBotApiFor('company','getFile',['file_id'=>$id],6):null;
            $path=is_array($f)?(string)($f['file_path']??''):'';
            if($path===''||!preg_match('#^[A-Za-z0-9_./-]{1,200}$#D',$path)||str_contains($path,'..')){$out[$name]='no picture';continue;}
            $token=waizBotToken('company');
            if($token===''){$out[$name]='no token';continue;}
            $base=defined('WAIZ_TELEGRAM_API_BASE')?rtrim((string)WAIZ_TELEGRAM_API_BASE,'/'):'https://api.telegram.org';
            $ch=curl_init($base.'/file/bot'.$token.'/'.$path);
            curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>8,CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_FOLLOWLOCATION=>false]);
            $bytes=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
            $size=is_string($bytes)?strlen($bytes):0;
            $img=$size>0?@getimagesizefromstring($bytes):false;
            if($code!==200||$size<200||$size>3000000||!$img||!in_array($img[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP],true)){$out[$name]='download failed';continue;}
            if(!is_dir($dir))@mkdir($dir,0755,true);
            $out[$name]=@file_put_contents("$file.tmp",$bytes)!==false&&@rename("$file.tmp",$file)?'saved':'not writable';
        }
        return $out;
    }

    public static function tasks(string $app): array
    {
        $tasks=array_values(array_filter(self::channels(),static fn($t)=>($t['social']??true)!==false));
        $tasks[]=['key'=>'tiktok','title'=>'Waiz Earn on TikTok','url'=>'https://www.tiktok.com/@waizearn','logo'=>'images/logo.png','kind'=>'visit','points'=>0];
        try{
            $db=self::main();
            $rows=$db?$db->query("SELECT slug,name,bot_username,logo_url FROM wh_apps WHERE is_active=1 AND (status='active' OR (status_until>0 AND status_until<=UNIX_TIMESTAMP())) ORDER BY sort_order,id")->fetchAll(PDO::FETCH_ASSOC):[];
            require_once __DIR__.'/app-links.php';
            foreach($rows as $r){
                $slug=(string)$r['slug'];if($slug===$app)continue;
                $bot=ltrim((string)$r['bot_username'],'@');if(!preg_match('/^[a-zA-Z0-9_]{5,64}$/D',$bot))continue;
                $known=in_array($slug,['learnify','hearnify','paldearn','tracearn','promoters'],true);
                $logo=(string)$r['logo_url'];if(str_starts_with($logo,'assets/img/'))$logo='app/'.$logo;
                if($slug==='paldearn')$logo='paldearn/images/logo.png';
                $tasks[]=['key'=>'app_'.$slug,'title'=>(string)$r['name'],'url'=>waizAppDeepLink($slug,$bot),'logo'=>$logo,'kind'=>$known?'app':'visit','target_app'=>$slug,'points'=>$known?100:0];
            }
        }catch(Throwable $e){error_log('Social app directory: '.$e->getMessage());}
        return $tasks;
    }

    public static function configureCashouts(PDO $db,string $chat): void
    {
        if(!preg_match('/^-100\d{6,}$/D',$chat))throw new DomainException('Choose the numeric PAYOUTS channel ID.');
        $q=$db->prepare('SELECT 1 FROM waiz_bot_broadcast_chats WHERE chat_id=? AND active=1 AND can_post=1 LIMIT 1');$q->execute([$chat]);
        if(!$q->fetchColumn())throw new DomainException('First connect and verify PAYOUTS with a bot that can post there.');
        $db->exec('CREATE TABLE IF NOT EXISTS waiz_social_config(id TINYINT PRIMARY KEY,chat_id BIGINT NOT NULL,updated_at DATETIME NOT NULL) ENGINE=InnoDB');
        $db->prepare('INSERT INTO waiz_social_config(id,chat_id,updated_at) VALUES(1,?,NOW()) ON DUPLICATE KEY UPDATE chat_id=VALUES(chat_id),updated_at=NOW()')->execute([$chat]);
    }

    public static function isMember(array $result): bool
    {
        return in_array($result['status']??'',['creator','administrator','member'],true)
            || (($result['status']??'')==='restricted'&&!empty($result['is_member']));
    }

    /** "Join a Chat": the global chat, then every language chat the bots can check — one membership is enough. */
    private static function member(string $app,int $tg,array $task): array
    {
        $r=self::memberOne($app,$tg,$task);
        if(($task['key']??'')!=='waizearn_chat'||$r['state']==='joined')return $r;
        // Language topics of the same group were just checked with it: each other chat is asked once.
        $seen=[strtolower((string)$task['chat'])=>true];
        foreach(self::chatLanguages() as $c){
            $chat=strtolower((string)$c['chat']);
            if($c['key']==='global'||$chat===''||isset($seen[$chat]))continue;
            $seen[$chat]=true;
            $x=self::memberOne($app,$tg,['chat'=>$c['chat']]+$task);
            if($x['state']==='joined')return $x;
        }
        return $r;
    }

    /** The language chats of "Join a Chat" (owner, 2026-11-24). Links are saved in Dashboard › Announcements ›
        Destinations; Global and Tagalog have defaults, English / Indo / Russian appear once their link is saved.
        A link may be a topic of the WaizEarn Chat (https://t.me/waizearnchat/3866, owner 2026-11-26). */
    public static function chatLanguages(): array
    {
        $out=[];
        foreach(self::chatLinks() as $k=>$u){
            if($u==='')continue;
            [$label,,$flag,$name,$sub]=self::CHAT_LANGS[$k];
            $out[]=['key'=>$k,'label'=>$label,'flag'=>$flag,'name'=>$name,'sub'=>$sub,'url'=>$u,'chat'=>$k==='global'?self::MAIN_CHAT:self::chatOfLink($u)];
        }
        return $out;
    }
    /** What the app's language sheet shows (Join to continue): no chat ids. */
    public static function chatPicker(): array
    {
        return array_map(static fn($c)=>['key'=>$c['key'],'label'=>$c['label'],'flag'=>$c['flag'],'name'=>$c['name'],'sub'=>$c['sub'],'url'=>$c['url']],self::chatLanguages());
    }
    /** Every language's link (saved, else its default; '' = not shown yet), for the dashboard form. */
    public static function chatLinks(): array
    {
        $saved=[];
        try{$db=self::main();if($db){self::chatSchema($db);$saved=$db->query('SELECT lang,url FROM waiz_social_chats')->fetchAll(PDO::FETCH_KEY_PAIR)?:[];}}
        catch(Throwable $e){error_log('Social chats: '.$e->getMessage());}
        $out=[];
        foreach(self::CHAT_LANGS as $k=>[,$url])$out[$k]=array_key_exists($k,$saved)?(string)$saved[$k]:$url;
        return $out;
    }
    /** language => [bot button label, default link, flag, name, short line] (the app's language sheet shows the last three). */
    public const CHAT_LANGS=['global'=>['🌐 GLOBAL CHAT · WaizEarn','https://t.me/waizearnchat','🌐','Global chat','GLOBAL · English'],
        'tagalog'=>['🇵🇭 TAGALOG CHAT','https://t.me/WaizEarn_Tagalog','🇵🇭','Tagalog chat','PH CHAT · Filipino'],
        'english'=>['🇬🇧 ENGLISH CHAT','','🇬🇧','English chat','EN CHAT · English'],'indo'=>['🇮🇩 INDO CHAT','','🇮🇩','Indo chat','ID CHAT · Bahasa Indonesia'],
        'russian'=>['🇷🇺 RUSSIAN CHAT','','🇷🇺','Russian chat','RU CHAT · Русский']];
    /** The chat a t.me link belongs to: a public chat (t.me/name), one of its topics or posts (t.me/name/3866), or a private
        supergroup's topic (t.me/c/4416172735/3866). The WaizEarn Chat and its topics are checked by the group's id.
        An invite link cannot be checked, so it returns ''. */
    private static function chatOfLink(string $url): string
    {
        if(preg_match('#^https://t\.me/c/(\d{5,15})(?:/\d{1,10}){1,2}/?$#D',$url,$m))return '-100'.$m[1];
        if(!preg_match('#^https://t\.me/([A-Za-z][A-Za-z0-9_]{4,31})(?:/\d{1,10}){0,2}/?$#D',$url,$m))return '';
        return strtolower($m[1])==='waizearnchat'?self::MAIN_CHAT:'@'.$m[1];
    }
    private static function chatSchema(PDO $db): void
    {
        static $done=false;if($done)return;$done=true;
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_social_chats(lang VARCHAR(12) NOT NULL PRIMARY KEY,url VARCHAR(190) NOT NULL DEFAULT '',updated_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    /** Dashboard: save the chat links (https://t.me/…, a topic link such as https://t.me/waizearnchat/3866, or @username;
        empty hides that language). */
    public static function saveChatLanguages(PDO $db,array $links): array
    {
        self::chatSchema($db);
        $up=$db->prepare('INSERT INTO waiz_social_chats(lang,url,updated_at) VALUES(?,?,NOW()) ON DUPLICATE KEY UPDATE url=VALUES(url),updated_at=NOW()');
        foreach(self::CHAT_LANGS as $k=>$def){
            if(!array_key_exists($k,$links))continue;
            $v=trim((string)$links[$k]);
            if($v!==''&&preg_match('/^@?([A-Za-z][A-Za-z0-9_]{4,31})$/D',$v,$m))$v='https://t.me/'.$m[1];
            // A link copied from Telegram without https:// (t.me/waizearnchat/3866) is the same link.
            if($v!==''&&preg_match('#^(?:https?://)?(?:www\.)?(?:t|telegram)\.me/([^\s]+)$#iD',$v,$m))$v='https://t.me/'.$m[1];
            if($v!==''&&!preg_match('#^https://t\.me/(\+[A-Za-z0-9_-]{8,}|[A-Za-z][A-Za-z0-9_]{4,31}(?:/\d{1,10}){0,2}|c/\d{5,15}(?:/\d{1,10}){1,2})/?$#D',$v))throw new DomainException('Use a Telegram link (https://t.me/…), a topic link (https://t.me/waizearnchat/3866) or @username for '.$def[0].'.');
            if($k==='global'&&$v==='')$v=$def[1];
            $up->execute([$k,$v]);
        }
        return self::chatLinks();
    }
    /** The bot writes first, like /start: this app's own bot sends the chat language picker to the member. */
    public static function chatMenu(string $app,int $tg): array
    {
        $chats=self::chatLanguages();
        $list=array_map(static fn($c)=>['key'=>$c['key'],'label'=>$c['label'],'url'=>$c['url']],$chats);
        $bot=['learnify'=>'learnify','hearnify'=>'hearnify','paldearn'=>'paldearn'][$app]??'learnify';
        $sent=false;$username='';
        if($tg>0){
            require_once dirname(__DIR__).'/learnify/bot_functions.php';
            require_once __DIR__.'/ratelimit.php';
            $username=(string)(waizBotRegistry()[$bot]['username']??'');
            // At most 3 picker messages per member per 10 minutes, so the button can never be used to spam a chat.
            if(waizRateLimitHit('social_chat:'.$app.':'.$tg,3,600)){
                $payload=['chat_id'=>$tg,'parse_mode'=>'HTML','disable_web_page_preview'=>true,
                    'text'=>"💬 <b>Select your group chat language</b>\nJoin the chat for your language — or the global WaizEarn chat. One chat is enough to continue.",
                    'reply_markup'=>['inline_keyboard'=>array_map(static fn($c)=>[['text'=>$c['label'],'url'=>$c['url']]],$list)]];
                $r=isset($GLOBALS['waiz_social_transport'])?($GLOBALS['waiz_social_transport'])($bot,'sendMessage',$payload)
                    :(waizBotToken($bot)!==''?waizBotApiFor($bot,'sendMessage',$payload,5):null);
                $sent=is_array($r)&&isset($r['message_id']);
            }
        }
        return ['ok'=>true,'sent'=>$sent,'bot'=>$username,'chats'=>$list];
    }

    /** Read-only Telegram calls only. An API failure is never a joined verdict. */
    private static function memberOne(string $app,int $tg,array $task): array
    {
        if($tg<=0||$task['chat']==='')return ['state'=>'unavailable','bot'=>''];
        $bots=[$task['verification_bot']??$app,$app,'learnify','company','paldearn','hearnify'];
        $deadline=microtime(true)+3;
        foreach(array_unique($bots) as $bot){
            if(microtime(true)>$deadline)break;
            if(isset($GLOBALS['waiz_social_transport']))$r=($GLOBALS['waiz_social_transport'])($bot,'getChatMember',['chat_id'=>$task['chat'],'user_id'=>$tg]);
            else{
                require_once dirname(__DIR__).'/learnify/bot_functions.php';
                if(waizBotToken($bot)==='')continue;
                $r=waizBotApiFor($bot,'getChatMember',['chat_id'=>$task['chat'],'user_id'=>$tg],2);
            }
            if(is_array($r)&&isset($r['status']))return ['state'=>self::isMember($r)?'joined':'not_joined','bot'=>$bot];
        }
        return ['state'=>'unavailable','bot'=>''];
    }

    /** A real authenticated account in the destination app, never a link click. */
    private static function appJoined(string $target,int $tg): bool
    {
        if($tg<=0)return false;
        if(isset($GLOBALS['waiz_social_app_check']))return (bool)($GLOBALS['waiz_social_app_check'])($target,$tg);
        require_once __DIR__.'/app-dbs.php';
        $db=match($target){'learnify'=>self::main(),'hearnify'=>waizHearnifyPdo(),'paldearn'=>waizPaldearnPdo(),'tracearn'=>waizTracearnPdo(),'promoters'=>waizPromotersPdo(),default=>null};
        if(!$db)throw new RuntimeException('The destination app could not be checked. Try again later.');
        [$table,$ids,$seen]=match($target){
            'learnify'=>['users',['telegram_id','tg_user_id'],'last_seen'],
            'hearnify'=>['hf_users',['telegram_id'],'last_seen_at'],
            'paldearn'=>['pe_users',['tg_id'],'last_seen'],
            'tracearn'=>['tr_users',['telegram_id'],'last_seen'],
            'promoters'=>['pm_members',['telegram_id'],'last_seen_at'],
        };
        $cols=array_column($db->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_ASSOC),'Field');
        $ids=array_values(array_intersect($ids,$cols));if(!$ids||!in_array($seen,$cols,true))return false;
        $where=implode(' OR ',array_map(static fn($col)=>"`$col`=?",$ids));
        $sql="SELECT 1 FROM `$table` WHERE ($where) AND `$seen` IS NOT NULL";
        if(in_array('is_dummy',$cols,true))$sql.=' AND COALESCE(is_dummy,0)=0';
        $q=$db->prepare($sql.' LIMIT 1');$q->execute(array_fill(0,count($ids),$tg));return (bool)$q->fetchColumn();
    }

    /** Completion belongs to verified chat targets, not a permanently unlocked account. */
    private static function completed(PDO $db,int $uid,int $tg,?array &$verified=null): bool
    {
        $verified=[];
        if($uid<=0||$tg<=0)return false;
        $q=$db->prepare('SELECT requirements_json FROM waiz_social_onboarding WHERE user_id=? AND telegram_id=?');$q->execute([$uid,$tg]);
        $saved=$q->fetch(PDO::FETCH_ASSOC);
        $snapshot=$saved?json_decode((string)($saved['requirements_json']??''),true):null;
        if(is_array($snapshot))foreach($snapshot as $key=>$chat)if(is_string($key)&&is_string($chat))$verified[$key]=$chat;
        // Carry forward actual verified proofs, including the original three channels.
        // A legacy completion row alone must never approve a newly added chat.
        $q=$db->prepare("SELECT task_key,target_chat FROM waiz_social_members WHERE user_id=? AND telegram_id=? AND state='joined'");
        $q->execute([$uid,$tg]);$proofs=$q->fetchAll(PDO::FETCH_KEY_PAIR);
        $complete=true;
        foreach(self::gate() as $task){
            if($task['chat']!==''&&($proofs[$task['key']]??'')===$task['chat'])$verified[$task['key']]=$task['chat'];
            if($task['chat']===''||($verified[$task['key']]??'')!==$task['chat'])$complete=false;
        }
        $encoded=json_encode($verified,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        if(($complete||$saved)&&(!$saved||$encoded!==($saved['requirements_json']??''))) {
            $db->prepare('INSERT INTO waiz_social_onboarding(user_id,telegram_id,completed_at,requirements_json) VALUES(?,?,NOW(),?) ON DUPLICATE KEY UPDATE requirements_json=VALUES(requirements_json)')->execute([$uid,$tg,$encoded]);
        }
        return $complete;
    }

    public static function state(PDO $db,string $app,int $uid,int $tg): array
    {
        self::schema($db);
        $verified=[];$completed=self::completed($db,$uid,$tg,$verified);
        $q=$db->prepare('SELECT * FROM waiz_social_members WHERE user_id=? AND telegram_id=?');$q->execute([$uid,$tg]);$checks=array_column($q->fetchAll(PDO::FETCH_ASSOC),null,'task_key');
        $q=$db->prepare('SELECT task_key,points FROM waiz_social_claims WHERE user_id=?');$q->execute([$uid]);$claims=array_column($q->fetchAll(PDO::FETCH_ASSOC),null,'task_key');
        $rows=[];$left=0;
        foreach(self::tasks($app) as $task){
            $key=$task['key'];$c=$checks[$key]??[];
            $required=!empty($task['gate']);
            $done=$required&&$task['chat']!==''&&($verified[$key]??'')===$task['chat'];
            $joined=$done||(($c['state']??'')==='joined'&&(int)($c['checked_at']??0)>time()-3600&&(!$required||($c['target_chat']??'')===$task['chat']));
            if($required&&!$joined)$left++;
            unset($task['chat'],$task['verification_bot']);
            $rows[]=$task+['required'=>$required,'joined'=>$joined,'completed_for_onboarding'=>$done,'claimed'=>isset($claims[$key]),'state'=>$done?'joined':($c['state']??'unchecked')];
        }
        return ['ok'=>true,'app'=>$app,'required_left'=>$completed?0:$left,'unlocked'=>$completed,'onboarding_completed'=>$completed,'telegram_connected'=>$tg>0,'tasks'=>$rows,'chats'=>$completed?[]:self::chatPicker()];
    }

    public static function verify(PDO $db,string $app,int $uid,int $tg): array
    {
        self::schema($db);
        $verified=[];if(self::completed($db,$uid,$tg,$verified))return self::state($db,$app,$uid,$tg);
        $channels=array_values(array_filter(self::gate(),static fn($t)=>$t['chat']===''||($verified[$t['key']]??'')!==$t['chat']));
        $pairs=[];$args=[$uid,$tg];
        foreach($channels as $task){$pairs[]='(task_key=? AND target_chat=?)';$args[]=$task['key'];$args[]=$task['chat'];}
        $where=implode(' OR ',$pairs);
        $q=$db->prepare("SELECT COUNT(*) checked_count,MIN(checked_at) oldest_check FROM waiz_social_members WHERE user_id=? AND telegram_id=? AND ($where)");$q->execute($args);$recent=$q->fetch(PDO::FETCH_ASSOC);
        if((int)$recent['checked_count']===count($channels)&&(int)$recent['oldest_check']>time()-3)return self::state($db,$app,$uid,$tg);
        foreach($channels as $task){$r=self::member($app,$tg,$task);self::remember($db,$uid,$tg,$task['key'],$r['state'],$r['bot'],$task['chat']);}
        return self::state($db,$app,$uid,$tg);
    }

    private static function remember(PDO $db,int $uid,int $tg,string $key,string $state,string $bot='',string $chat=''): void
    {
        $db->prepare('INSERT INTO waiz_social_members(user_id,task_key,telegram_id,state,checked_at,verified_bot,target_chat) VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE telegram_id=VALUES(telegram_id),state=VALUES(state),checked_at=VALUES(checked_at),verified_bot=VALUES(verified_bot),target_chat=VALUES(target_chat)')->execute([$uid,$key,$tg,$state,time(),$bot,$chat]);
    }

    public static function allowed(PDO $db,int $uid,int $tg): bool
    {
        self::schema($db);return self::completed($db,$uid,$tg);
    }

    public static function claim(PDO $db,string $app,int $uid,int $tg,string $key,callable $credit): array
    {
        self::schema($db);if(!self::allowed($db,$uid,$tg))return ['ok'=>false,'join_required'=>true,'msg'=>'Join all required chats before claiming Social rewards.'];
        $old=$db->prepare('SELECT 1 FROM waiz_social_claims WHERE user_id=? AND task_key=?');$old->execute([$uid,$key]);
        if($old->fetchColumn())return ['ok'=>true,'already_claimed'=>true,'points'=>0,'msg'=>'Already claimed.'];
        $tasks=array_column(self::tasks($app),null,'key');$task=$tasks[$key]??null;
        if(!$task||$task['points']<=0)return ['ok'=>false,'msg'=>'This link has no automatically verifiable reward.'];
        $r=$task['kind']==='channel'?self::member($app,$tg,$task):['state'=>self::appJoined((string)$task['target_app'],$tg)?'joined':'not_joined','bot'=>''];
        self::remember($db,$uid,$tg,$key,$r['state'],$r['bot'],(string)($task['chat']??''));
        if($r['state']!=='joined')return ['ok'=>false,'msg'=>$r['state']==='unavailable'?'Verification is unavailable. Your reward is unclaimed; try again.':($task['kind']==='app'?'Open the app and finish signing in with this Telegram account, then check again.':'Telegram has not confirmed your membership yet. Join the chat, then check again.')];
        $db->beginTransaction();
        try{
            $q=$db->prepare('INSERT IGNORE INTO waiz_social_claims(user_id,task_key,points,telegram_id,claimed_at) VALUES(?,?,?,?,NOW())');$q->execute([$uid,$key,$task['points'],$tg]);
            if($q->rowCount()!==1){$db->commit();return ['ok'=>true,'already_claimed'=>true,'points'=>0,'msg'=>'Already claimed.'];}
            $credit((int)$task['points'],'social:'.$uid.':'.$key);
            $db->commit();return ['ok'=>true,'points'=>$task['points'],'msg'=>'+'.$task['points'].' Points added.'];
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }

    public static function dispatch(PDO $db,string $app,array $user,array $input): array
    {
        $uid=(int)($user['id']??$user['user_id']??0);
        $tg=(int)(($user['telegram_id']??0)?:($user['tg_id']??0)?:($user['tg_user_id']??0));
        if($uid<=0)throw new RuntimeException('Sign in first.',401);
        $operation=(string)($input['operation']??'status');
        $lock='social_'.substr(hash('sha256',(string)$db->query('SELECT DATABASE()')->fetchColumn().':'.$app.':'.$uid),0,48);
        $q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);
        if((int)$q->fetchColumn()!==1)return ['ok'=>false,'msg'=>'Your membership is already being checked. Please wait a moment.'];
        try{return match($operation){
            'status'=>self::state($db,$app,$uid,$tg),
            'verify'=>self::verify($db,$app,$uid,$tg),
            'chat_menu'=>self::chatMenu($app,$tg),
            'claim'=>self::claim($db,$app,$uid,$tg,(string)($input['task_key']??''),static function(int $points,string $ref)use($db,$app,$uid):void{
                if($app==='paldearn'){\PaldEarn\LedgerService::reward($uid,$ref,'social_reward',['points'=>$points]);return;}
                if($app==='learnify'){
                    $db->prepare('SELECT id FROM users WHERE id=? FOR UPDATE')->execute([$uid]);
                    $db->prepare('UPDATE users SET points=points+? WHERE id=?')->execute([$points,$uid]);
                    if(!insertPointsHistory($db,['user_id'=>$uid,'source'=>'Social & apps','points'=>$points,'status'=>'success','reason_detail'=>$ref]))throw new RuntimeException('The reward ledger could not be written.');
                    return;
                }
                $db->prepare('SELECT id FROM hf_users WHERE id=? FOR UPDATE')->execute([$uid]);
                $db->prepare('UPDATE hf_users SET points_balance=points_balance+? WHERE id=?')->execute([$points,$uid]);
                $q=$db->prepare('SELECT points_balance FROM hf_users WHERE id=?');$q->execute([$uid]);
                $db->prepare("INSERT INTO hf_point_ledger(user_id,direction,points,balance_after,event_type,reference_id,created_at) VALUES(?,'credit',?,?,'social_reward',?,NOW())")->execute([$uid,$points,(int)$q->fetchColumn(),$ref]);
            }),
            default=>throw new DomainException('Unknown Social action.'),
        };}finally{$db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
    }

    /** Local previews show real cards without inventing joins or paying claims. */
    public static function preview(string $app,array $input): array
    {
        if(($input['operation']??'status')==='claim')return ['ok'=>false,'msg'=>'Open this app in Telegram to verify and claim this reward.'];
        if(($input['operation']??'')==='chat_menu')return ['ok'=>true,'sent'=>false,'bot'=>'','chats'=>array_map(static fn($c)=>['key'=>$c['key'],'label'=>$c['label'],'url'=>$c['url']],self::chatLanguages())];
        $tasks=array_map(static function($t){unset($t['chat'],$t['verification_bot']);return $t+['required'=>!empty($t['gate']),'joined'=>false,'claimed'=>false,'state'=>'unchecked'];},self::tasks($app));
        return ['ok'=>true,'demo'=>true,'unlocked'=>true,'required_left'=>0,'tasks'=>$tasks,'chats'=>self::chatPicker()];
    }

    /** New activity is protected server-side; status reads and payout recovery stay available. */
    public static function protects(string $app,string $action,array $input=[]): bool
    {
        if($app==='paldearn')return in_array($action,['heartbeat','game.prepare','game.ack','game.start','game.boost','game.reward','chest.claim','energy.claim','arcade.ad','tool.activate','raffle.join','mission.claim','welcome.claim','reward.prepare','ad.attempt'],true);
        if($app==='hearnify')return in_array($action,['listen-start','claim','spin','tasks','daily-progress','boost','energy','gift','tour','pulse','get-code','bonus'],true);
        return (bool)preg_match('/^(claim_|quiz_answer|quiz_start|battle_(answer|start|join)|spin_(wheel|claim)|bp_(start|answer|claim)|wcj_watch|rank_boost|daily_ad_watch|hero_drag|partner_app_claim|start_waiz_code|redeem_waiz_code|code_(start|page|claim))/', $action);
    }
}
