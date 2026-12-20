<?php
declare(strict_types=1);

require_once __DIR__.'/BotManagementService.php';

final class AnnouncementManagementService
{
    /**
     * Company bot posts carry at least one button. Its links may go anywhere (owner, 2026-11-26: "admin can put a link or
     * @") — telegramAnnouncementButtonsFromInput already checks each one is a valid web link; links and @usernames in
     * the text were never limited.
     */
    private static function validateCompanyPostButtons(array $buttons): void
    {
        if (!$buttons) throw new DomainException('@waizearn_bot announcements need at least one button.');
    }

    public static function snapshot(string $section = 'overview'): array
    {
        $db=getDB();
        /* A dashboard GET must never run CREATE/ALTER checks. Those operations
           can wait on metadata locks and were making every management screen
           time out while a worker was writing announcements. Schema creation
           remains on the write/setup paths; this page is strictly a reader. */
        if (!defined('WAIZ_DASHBOARD_READ_ONLY') || !WAIZ_DASHBOARD_READ_ONLY) {
            ensureAnnouncementSchema($db);ensureBotBroadcastChatsSchema($db);ensureTelegramAnnouncementsSchema($db);ensureTelegramBotSubscribersSchema($db);
        }
        require_once dirname(__DIR__,2).'/telegram_user_notifications.php';
        $counts=self::subscriberCounts($db, 'learnify');$counts['eligible']=self::recipientCount($db, 'learnify');
        $hearnify=[];
        if($section==='broadcasts' && hfHasDatabase())$hearnify=getHearnifyDB()->query('SELECT id,title,body,enabled,starts_at,ends_at,created_at FROM hf_announcements ORDER BY id DESC LIMIT 30')->fetchAll(PDO::FETCH_ASSOC)?:[];
        // Tracearn keeps its own announcements in its own database (tr_*), so
        // this is a read through Tracearn's own connection rather than a join.
        // Wrapped because an unconnected fourth app must not take down the
        // Announcements page for the other three.
        $tracearn=[];
        if($section==='broadcasts') try{
            require_once dirname(__DIR__,2).'/shared/app-paths.php';if(!is_file(waizAppPath('tracearn').'/bootstrap.php'))throw new RuntimeException('Tracearn is not installed on this server.');require_once waizAppPath('tracearn').'/bootstrap.php';
            $tracearn=\Tracearn\DB::all('SELECT id,title,body,enabled,starts_at,ends_at,created_at FROM tr_announcements ORDER BY id DESC LIMIT 30');
        }catch(Throwable $e){error_log('Tracearn announcements unavailable: '.$e->getMessage());}
        self::botIncludes();
        $bots=[];
        foreach(waizBotRegistry() as $slug=>$meta){
            $bots[]=['slug'=>$slug,'label'=>(string)$meta['label'],'username'=>(string)$meta['username'],'ready'=>waizBotToken($slug)!==''];
        }
        $destinations=in_array($section,['overview','destinations','schedules'],true)?getBotBroadcastChats():[];
        $schedules=in_array($section,['overview','schedules'],true)?listTelegramAnnouncements(100):[];
        return ['popup'=>in_array($section,['overview','content'],true)?getAnnouncement():[],'subscriber_counts'=>$counts,
            'waiz_broadcasts'=>$section==='broadcasts'?waizListTelegramUserBroadcasts():[],
            'pald_broadcasts'=>$section==='broadcasts'?BotManagementService::paldHistory():[],
            'hearnify_announcements'=>$hearnify,'tracearn_announcements'=>$tracearn,'bots'=>$bots,
            'default_bot'=>waizBotDefaultSlug(),'destinations'=>$destinations,'schedules'=>$schedules,
            'scheduler'=>in_array($section,['overview','schedules'],true)?telegramAnnouncementSchedulerHealth():[],
            'redeem_receipts'=>[]];
    }

    /** Count recipients in SQL; never hydrate the entire audience just to paint a number. */
    private static function recipientCount(PDO $db, string $bot): int
    {
        try {
            $sql = "SELECT COUNT(*) FROM ("
                 . "SELECT COALESCE(telegram_id,tg_user_id,0) AS telegram_id FROM users WHERE COALESCE(telegram_id,tg_user_id,0)>0 "
                 . "UNION SELECT telegram_id FROM waiz_telegram_bot_subscribers WHERE active=1 AND bot=?"
                 . ") AS dashboard_recipients";
            $q=$db->prepare($sql);$q->execute([$bot]);return (int)$q->fetchColumn();
        } catch (Throwable $e) { return (int)($db->query('SELECT COUNT(*) FROM waiz_telegram_bot_subscribers WHERE active=1')->fetchColumn() ?: 0); }
    }

    private static function subscriberCounts(PDO $db, string $bot): array
    {
        try {
            $q=$db->prepare('SELECT COUNT(*) total, COALESCE(SUM(active=1),0) active, COALESCE(SUM(active=0),0) inactive FROM waiz_telegram_bot_subscribers WHERE bot=?');
            $q->execute([$bot]);$row=$q->fetch(PDO::FETCH_ASSOC)?:[];
            $known=(int)$db->query('SELECT COUNT(DISTINCT COALESCE(NULLIF(telegram_id,0),NULLIF(tg_user_id,0))) FROM users WHERE COALESCE(telegram_id,tg_user_id,0)>0')->fetchColumn();
            return ['tracked'=>(int)($row['total']??0),'active'=>(int)($row['active']??0),'inactive'=>(int)($row['inactive']??0),'known_users'=>$known];
        } catch (Throwable $e) { return ['tracked'=>0,'active'=>0,'inactive'=>0,'known_users'=>0]; }
    }

    public static function createCampaign(array $input,array $files=[]):array
    {
        // Each target maps to exactly ONE bot. 'waizearn' = the Learnify app bot
        // (@learnifyapp_bot); 'company' = the company bot (@waizearn_bot). They are
        // separate rows here so one send can never go out through both.
        $apps=array_values(array_intersect(['waizearn','company','paldearn','hearnify','tracearn'],array_map('strval',(array)($input['apps']??[]))));
        $title=mb_substr(trim((string)($input['title']??'')),0,160);$message=mb_substr(trim((string)($input['message']??'')),0,3000);if(!$apps||$title===''||$message==='')throw new DomainException('Choose at least one app and enter a title and message.');
        $scheduled=trim((string)($input['scheduled_at']??''));if($scheduled!==''&&!strtotime($scheduled))throw new DomainException('Choose a valid delivery date and time.');
        /* Buttons come from the SAME parser a scheduled post uses, so a campaign
           and a schedule accept the same things: two named buttons, more as
           "label | https://link" lines, and an optional Share button that opens
           Telegram's share chooser. This used to read a single button_text /
           button_url pair, so a campaign could never carry more than one button
           while a schedule could carry eight. */
        try { $buttons=telegramAnnouncementButtonsFromInput($input); }
        catch (Throwable $e) { throw new DomainException($e->getMessage()); }
        if (in_array('company', $apps, true)) self::validateCompanyPostButtons($buttons);
        /* PaldEarn and Tracearn store exactly one call-to-action on their own
           announcement rows, so they take the first button. Telegram gets all of
           them. Dropping the rest silently is correct here — the alternative is
           refusing a campaign because a second app cannot show a second button. */
        $buttonText=mb_substr((string)($buttons[0]['text']??''),0,64);
        $buttonUrl=(string)($buttons[0]['url']??'');
        // The company-only path uses the same optional media and CTA payload as
        // a Learnify campaign. Initialise them before branching so it remains a
        // valid standalone campaign instead of depending on Learnify being ticked.
        $media=self::uploads($files,'media');
        $results=[];
        if(in_array('waizearn',$apps,true)){
            require_once dirname(__DIR__,2).'/telegram_user_notifications.php';
            $r=waizCreateTelegramUserBroadcast(['bot'=>'learnify','title'=>$title,'message'=>$message,'scheduled_at'=>$scheduled,'buttons'=>$buttons,'media_items'=>$media]);if(empty($r['success']))throw new DomainException((string)($r['message']??'Learnify broadcast failed.'));if($scheduled===''){waizProcessTelegramUserBroadcasts(1,(int)$r['id']);$batch=waizProcessTelegramUserNotifications($media?20:100,'broadcast_'.(int)$r['id']);$r['delivered_now']=(int)($batch['sent']??0);}$results['waizearn']=$r;
        }
        if(in_array('company',$apps,true)){
            // Company announcement: same composer, but delivered by @waizearn_bot to
            // its own verified destinations. Never reuses the Learnify subscriber list.
            self::botIncludes();
            // Destinations are per bot: only chats where @waizearn_bot itself is a
            // verified poster. Previously this reused the Learnify bot's list, so a
            // company post could be aimed at a channel it has no access to.
            $targets=[];
            foreach(getBotBroadcastChats('company') as $d){
                if(!empty($d['active'])&&!empty($d['can_post']))$targets[]=(int)$d['chat_id'];
            }
            if(!$targets)throw new DomainException('Add and verify a destination for @waizearn_bot first.');
            $r=telegramAnnouncementSendPayload(['bot'=>'company','title'=>$title,'description'=>$message,'target_ids'=>$targets,'buttons'=>$buttons,'media_items'=>$media]);
            if(empty($r['success']))throw new DomainException((string)($r['message']??'Company broadcast failed.'));
            $results['company']=$r;
        }
        if(in_array('paldearn',$apps,true)){$r=BotManagementService::createPald(compact('title','message')+['button_text'=>$buttonText,'button_url'=>$buttonUrl,'scheduled_at'=>$scheduled]);if(empty($r['success']))throw new DomainException((string)($r['message']??'PaldEarn broadcast failed.'));if($scheduled==='')$r=array_merge($r,BotManagementService::drainPaldBroadcasts(15.0,(int)$r['id'],1500));$results['paldearn']=$r;}
        if(in_array('hearnify',$apps,true)){
            if(!hfHasDatabase())throw new DomainException('Hearnify database is not connected.');$start=$scheduled!==''?date('Y-m-d H:i:s',strtotime($scheduled)):null;$db=getHearnifyDB();$db->prepare('INSERT INTO hf_announcements(title,body,enabled,starts_at,ends_at,created_at) VALUES(?,?,1,?,NULL,NOW())')->execute([$title,$message,$start]);$results['hearnify']=['success'=>true,'id'=>(int)$db->lastInsertId()];
        }
        if(in_array('tracearn',$apps,true)){
            // §51: Tracearn shows at most ONE announcement, and only if unseen,
            // so this is an in-app card rather than a bot push. The button is
            // carried through because the app renders one if it is set.
            try{require_once dirname(__DIR__,2).'/shared/app-paths.php';if(!is_file(waizAppPath('tracearn').'/bootstrap.php'))throw new RuntimeException('Tracearn is not installed on this server.');require_once waizAppPath('tracearn').'/bootstrap.php';}
            catch(Throwable $e){throw new DomainException('Tracearn is not connected.');}
            $start=$scheduled!==''?date('Y-m-d H:i:s',strtotime($scheduled)):null;
            \Tracearn\DB::query('INSERT INTO tr_announcements(icon,title,body,button_text,button_url,image_url,enabled,starts_at,ends_at,created_at) VALUES(?,?,?,?,?,\'\',1,?,NULL,NOW())',
                ['mail',$title,mb_substr($message,0,400),mb_substr($buttonText,0,60),mb_substr($buttonUrl,0,400),$start]);
            $results['tracearn']=['success'=>true,'id'=>(int)\Tracearn\DB::connection()->lastInsertId()];
        }
        return ['success'=>true,'message'=>$scheduled!==''?'Campaign scheduled for '.count($results).' app'.(count($results)===1?'':'s').'.':'Campaign queued across '.count($results).' app'.(count($results)===1?'':'s').'.','results'=>$results];
    }

    /** Resolve a requested slug to a bot that exists and holds a token. */
    public static function botSlug(?string $slug):string
    {
        self::botIncludes();
        $slug=(string)$slug;
        if($slug===''||!isset(waizBotRegistry()[$slug]))return waizBotDefaultSlug();
        return $slug;
    }

    public static function addDestination(string $chat,?string $botSlug=null):array
    {
        if(!preg_match('~^(?:-?\d{5,20}|@[A-Za-z0-9_]{5,32})$~',$chat))throw new DomainException('Enter a channel @username or numeric Telegram chat ID.');
        $slug=self::botSlug($botSlug);
        if(waizBotToken($slug)==='')throw new DomainException('That bot has no API token configured yet.');
        $handle='@'.waizBotUsername($slug);
        $info=waizBotApiFor($slug,'getChat',['chat_id'=>$chat]);$bot=waizBotApiFor($slug,'getMe');
        if(!$info||!$bot||!in_array((string)($info['type']??''),['group','supergroup','channel'],true))throw new DomainException('Telegram could not find that group or channel.');
        $member=waizBotApiFor($slug,'getChatMember',['chat_id'=>$info['id'],'user_id'=>$bot['id']]);
        if(!$member)throw new DomainException('Add '.$handle.' as an administrator, then verify again.');
        upsertBotBroadcastChat($info,(string)($member['status']??''),$member,$slug);
        $count=waizBotApiFor($slug,'getChatMemberCount',['chat_id'=>$info['id']]);
        if($count!==null)updateBotBroadcastChatCheck((int)$info['id'],$info,(string)($member['status']??''),$member,(int)$count,$slug);
        $row=self::destination((int)$info['id'],$slug);
        $ready=$row&&!empty($row['active'])&&!empty($row['can_post']);
        return ['success'=>$ready,'message'=>$ready?'Destination verified and ready for '.$handle.'.':'Destination found, but '.$handle.' still needs permission to post.','target'=>$row];
    }

    public static function checkDestination(int $id,?string $botSlug=null):array
    {
        $slug=self::botSlug($botSlug);
        $chat=waizBotApiFor($slug,'getChat',['chat_id'=>$id]);$bot=waizBotApiFor($slug,'getMe');
        $member=($chat&&$bot)?waizBotApiFor($slug,'getChatMember',['chat_id'=>$id,'user_id'=>$bot['id']]):null;
        if(!$chat||!$member){markBotBroadcastChatInactive($id,$slug);throw new DomainException('Telegram could not verify this destination; it was marked inactive for @'.waizBotUsername($slug).'.');}
        $count=waizBotApiFor($slug,'getChatMemberCount',['chat_id'=>$id]);
        updateBotBroadcastChatCheck($id,$chat,(string)($member['status']??''),$member,(int)($count??0),$slug);
        return ['success'=>true,'message'=>'Permissions and member count refreshed.','target'=>self::destination($id,$slug)];
    }

    /** Re-install the webhook for one bot so Telegram delivers its updates here. */
    public static function syncBot(?string $botSlug=null):array
    {
        require_once __DIR__ . '/StartCardService.php';
        $slug=self::botSlug($botSlug);
        if(waizBotToken($slug)==='')throw new DomainException('That bot has no API token configured yet.');
        $hook=function_exists('waizBotWebhookUrl')?waizBotWebhookUrl($slug):rtrim(defined('WAIZ_PUBLIC_ORIGIN')?WAIZ_PUBLIC_ORIGIN:'https://waizearn.com','/').'/app/telegram_bot.php?bot='.rawurlencode($slug);
        $secret=defined('WAIZ_TG_WEBHOOK_SECRET')?WAIZ_TG_WEBHOOK_SECRET:'';
        $payload=['url'=>$hook,'allowed_updates'=>['message','edited_message','channel_post','edited_channel_post','my_chat_member','chat_member','callback_query','inline_query','chat_join_request','poll'],'drop_pending_updates'=>false];
        if($secret!=='')$payload['secret_token']=$secret;
        $set=waizBotApiFor($slug,'setWebhook',$payload);
        $commands=StartCardService::syncCommands($slug);
        $me=waizBotApiFor($slug,'getMe');
        $info=waizBotApiFor($slug,'getWebhookInfo');
        if(!$set)throw new DomainException('Telegram rejected the webhook for @'.waizBotUsername($slug).'.');
        return ['success'=>true,'message'=>'@'.((string)($me['username']??waizBotUsername($slug))).' is connected.',
            'webhook'=>$hook,'commands'=>$commands,'pending'=>(int)($info['pending_update_count']??0),
            'last_error'=>(string)($info['last_error_message']??'')];
    }

    /**
     * Persist (and optionally publish) one Telegram announcement.
     *
     * Buttons go through telegramAnnouncementButtonsFromInput() so the composer
     * supports the same 8-button keyboard the bot can actually render — two
     * primary rows plus a free-form "text | https://link" list — instead of the
     * single button this used to accept.
     *
     * media_existing carries the files an edited schedule already owns. Without
     * it, re-saving a scheduled post silently dropped its media, because
     * updateTelegramAnnouncement only preserves what the payload omits entirely.
     */
    public static function saveSchedule(array $input,array $files=[]):array
    {
        try{$buttons=telegramAnnouncementButtonsFromInput($input);}
        catch(Throwable $e){throw new DomainException($e->getMessage());}
        $bot = self::botSlug((string)($input['bot']??''));
        if ($bot === 'company') self::validateCompanyPostButtons($buttons);

        $data=[
            'bot'=>$bot,
            'title'=>(string)($input['title']??''),
            'description'=>(string)($input['description']??''),
            'target_ids'=>array_map('intval',(array)($input['target_ids']??[])),
            'delivery_mode'=>(string)($input['delivery_mode']??'once'),
            'schedule_type'=>(string)($input['schedule_type']??'once'),
            'scheduled_at'=>(string)($input['scheduled_at']??''),
            'weekly_days'=>array_map('intval',(array)($input['weekly_days']??[])),
            'schedule_time'=>(string)($input['schedule_time']??''),
            'buttons'=>$buttons,
            'share_enabled'=>!empty($input['share_enabled']) ? 1 : 0,
            'share_url'=>(string)($input['share_url']??''),
            'share_text'=>(string)($input['share_text']??''),
            'share_button_text'=>(string)($input['share_button_text']??''),
        ];

        // Media the edited schedule already holds, then anything newly uploaded.
        $keep=$input['media_existing']??null;
        if(is_string($keep))$keep=json_decode($keep,true);
        $hadSelection=array_key_exists('media_existing',$input);
        $media=[];
        require_once dirname(__DIR__,2).'/shared/live-media.php';
        foreach(is_array($keep)?array_slice($keep,0,5):[] as $item){
            $url=trim((string)($item['url']??''));
            // A live ranking picture (2026-11-29): drawn when the post goes out (telegramAnnouncementSendPayload).
            if(waizLiveMediaIs($url)){$media[]=['url'=>$url,'kind'=>'image','mime'=>'image/jpeg'];continue;}
            if($url===''||!filter_var($url,FILTER_VALIDATE_URL))continue;
            $media[]=['url'=>$url,'kind'=>(string)($item['kind']??''),'mime'=>(string)($item['mime']??'')];
        }
        foreach(self::uploads($files,'media',max(0,5-count($media))) as $item){
            $media[]=$item;
        }
        if($hadSelection||$media){
            $data['media_items']=$media;
            $data['media_url']=$media[0]['url']??'';
            $data['media_kind']=$media[0]['kind']??'';
            $data['media_mime']=$media[0]['mime']??'';
        }

        $id=(int)($input['id']??0);
        $result=$id>0?updateTelegramAnnouncement($id,$data,null):createTelegramAnnouncement($data,null);
        if(empty($result['success']))throw new DomainException((string)($result['message']??'Schedule could not be saved.'));

        if((string)($input['delivery_mode']??'')==='now'){
            self::botIncludes();
            processTelegramScheduledAnnouncements(1,(int)$result['id']);
            // Report what Telegram ACTUALLY did. Saying "queued" for a post that
            // failed every destination is how a broken send looks like a success.
            $row=getDB()->prepare('SELECT status,error_text FROM waiz_telegram_announcements WHERE id=?');
            $row->execute([(int)$result['id']]);
            $state=$row->fetch(PDO::FETCH_ASSOC)?:[];
            $sent=(string)($state['status']??'')==='sent';
            $result['success']=$sent;
            $result['status']=(string)($state['status']??'');
            $result['message']=$sent
                ?'Announcement published to Telegram.'
                :trim('Delivery was incomplete. Destinations that succeeded are recorded; the rest retry automatically. '.(string)($state['error_text']??''));
        }
        return $result;
    }

    /**
     * Live figures the composer draws its generated images from: the current
     * Weekly Ranking podium (own correct answers this week) and today's exam
     * roster.
     */
    public static function composeSnapshot(): array
    {
        $standings=['label'=>'','rows'=>[]];
        try{
            if(function_exists('wlrLiveStandings')){
                $live=wlrLiveStandings('weekly',3);
                $standings['label']=(string)($live['period']['label']??'');
                foreach($live['rows'] as $r)$standings['rows'][]=['pos'=>(int)$r['rank'],'username'=>(string)$r['username'],'score'=>(int)$r['score']];
            }
        }catch(Throwable $e){error_log('Announcement compose standings: '.$e->getMessage());}

        $exam=['success'=>false,'message'=>'Exam management is unavailable on this server.'];
        try{
            require_once dirname(__DIR__,2).'/waiz_exam_admin.php';
            if(function_exists('waizExamAnnouncementSnapshot'))$exam=waizExamAnnouncementSnapshot();
        }catch(Throwable $e){error_log('Announcement compose exam: '.$e->getMessage());}

        return ['success'=>true,'standings'=>$standings,'exam'=>$exam];
    }
    public static function saveRedeemReceipts(array $input): array
    {
        self::botIncludes();
        return saveTelegramRedeemReceiptSettings($input);
    }

    private static function uploads(array $files,string $key,int $limit=5):array
    {
        $limit=max(0,min(5,$limit));if($limit===0||empty($files[$key])||!is_array($files[$key]))return[];$set=$files[$key];$names=is_array($set['name']??null)?$set['name']:[($set['name']??'')];$out=[];foreach(array_slice($names,0,$limit) as $i=>$name){$file=is_array($set['name']??null)?['name'=>$name,'type'=>$set['type'][$i]??'','tmp_name'=>$set['tmp_name'][$i]??'','error'=>$set['error'][$i]??UPLOAD_ERR_NO_FILE,'size'=>$set['size'][$i]??0]:$set;if((int)($file['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)continue;$upload=saveAnnouncementMediaUpload($file);if(empty($upload['success']))throw new DomainException((string)($upload['message']??'Media upload failed.'));$origin=rtrim(defined('WAIZ_PUBLIC_ORIGIN')?WAIZ_PUBLIC_ORIGIN:'https://waizearn.com','/');$out[]=['url'=>$origin.'/'.ltrim((string)$upload['url'],'/'),'kind'=>(string)($upload['kind']??''),'mime'=>(string)($upload['mime']??'')];}return$out;
    }
    // app/ became learnify/ in the migration; these paths no longer existed, so
    // every code path that loaded the bot helpers fataled.
    private static function botIncludes():void
    {
        require_once dirname(__DIR__,2).'/shared/app-paths.php';
        require_once waizAppPath('learnify').'/protected/config.local.php';
        require_once waizAppPath('learnify').'/bot_functions.php';
    }
    private static function destination(int $id,?string $bot=null):?array{foreach(getBotBroadcastChats($bot) as $row)if((int)$row['chat_id']===$id)return$row;return null;}
}
