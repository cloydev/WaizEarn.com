<?php
declare(strict_types=1);

final class BotManagementService
{
    private static int $paldRetryAfter = 60;
    private static string $paldLastError = 'Telegram rejected delivery.';
    private static bool $paldPermanentError = false;

    public static function waizMetrics(): array
    {
        $db=getDB();
        require_once dirname(__DIR__,2).'/telegram_user_notifications.php';
        ensureTelegramBotSubscribersSchema($db);
        waizEnsureTelegramUserBroadcastSchema($db);
        waizEnsureTelegramUserNotificationSchema($db);
        return [
            'subscribers'=>dashQueryInt($db,"SELECT COUNT(*) FROM waiz_telegram_bot_subscribers WHERE active=1"),
            'online'=>dashQueryInt($db,"SELECT COUNT(*) FROM users WHERE last_seen>=DATE_SUB(NOW(),INTERVAL 5 MINUTE)"),
            'users'=>dashQueryInt($db,"SELECT COUNT(*) FROM users"),
            'ads_today'=>dashQueryInt($db,"SELECT COALESCE(SUM(ad_gov_count),0) FROM users WHERE ad_gov_day=CURDATE()"),
            'queued'=>dashQueryInt($db,"SELECT COUNT(*) FROM waiz_telegram_user_notifications WHERE status='pending'"),
            'sent_today'=>dashQueryInt($db,"SELECT COUNT(*) FROM waiz_telegram_user_notifications WHERE status='sent' AND sent_at>=CURDATE()"),
        ];
    }

    public static function waizHistory(): array
    {
        require_once dirname(__DIR__,2).'/telegram_user_notifications.php';
        return waizListTelegramUserBroadcasts();
    }

    public static function paldDb(): PDO
    {
        require_once (require_once dirname(__DIR__,2).'/shared/app-paths.php') ? waizAppPath('paldearn').'/functions.php' : '';
        static $ready = false;
        $db=peDB();
        if(!$ready){self::ensurePaldSchema($db);$ready=true;}
        return $db;
    }

    private static function ensurePaldSchema(PDO $db): void
    {
        $db->exec("CREATE TABLE IF NOT EXISTS pe_bot_broadcasts (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,title VARCHAR(160) NOT NULL,message TEXT NOT NULL,
            button_text VARCHAR(64) DEFAULT NULL,button_url VARCHAR(500) DEFAULT NULL,
            buttons_json TEXT DEFAULT NULL,button_columns TINYINT UNSIGNED NOT NULL DEFAULT 1,
            status ENUM('scheduled','sending','sent','failed','cancelled') NOT NULL DEFAULT 'scheduled',
            scheduled_at DATETIME NOT NULL,recipients_seeded TINYINT(1) NOT NULL DEFAULT 0,sent_count INT NOT NULL DEFAULT 0,failed_count INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME DEFAULT NULL,
            KEY idx_pe_broadcast_status(status,scheduled_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $columns=$db->query('SHOW COLUMNS FROM pe_bot_broadcasts')->fetchAll(PDO::FETCH_COLUMN)?:[];
        if(!in_array('buttons_json',$columns,true))$db->exec('ALTER TABLE pe_bot_broadcasts ADD COLUMN buttons_json TEXT DEFAULT NULL');
        if(!in_array('button_columns',$columns,true))$db->exec('ALTER TABLE pe_bot_broadcasts ADD COLUMN button_columns TINYINT UNSIGNED NOT NULL DEFAULT 1');
        if(!in_array('recipients_seeded',$columns,true))$db->exec('ALTER TABLE pe_bot_broadcasts ADD COLUMN recipients_seeded TINYINT(1) NOT NULL DEFAULT 0');
        $db->exec("CREATE TABLE IF NOT EXISTS pe_bot_deliveries (
            id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,broadcast_id INT NOT NULL,user_id INT NOT NULL,tg_id BIGINT NOT NULL,
            status ENUM('pending','sending','sent','failed') NOT NULL DEFAULT 'pending',attempts TINYINT NOT NULL DEFAULT 0,
            error_text VARCHAR(500) DEFAULT NULL,sent_at DATETIME DEFAULT NULL,next_try_at DATETIME DEFAULT NULL,updated_at DATETIME DEFAULT NULL,
            UNIQUE KEY uniq_pe_broadcast_chat(broadcast_id,tg_id),KEY idx_pe_delivery(status,broadcast_id,next_try_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $deliveryColumns=$db->query('SHOW COLUMNS FROM pe_bot_deliveries')->fetchAll(PDO::FETCH_COLUMN)?:[];
        if(!in_array('next_try_at',$deliveryColumns,true))$db->exec('ALTER TABLE pe_bot_deliveries ADD COLUMN next_try_at DATETIME DEFAULT NULL AFTER sent_at');
        $indexes=$db->query('SHOW INDEX FROM pe_bot_deliveries')->fetchAll(PDO::FETCH_ASSOC)?:[];
        $indexNames=array_values(array_unique(array_map(static fn(array $i):string=>(string)$i['Key_name'],$indexes)));
        $oldUnique=[];$grouped=[];
        foreach($indexes as $index){$name=(string)$index['Key_name'];$grouped[$name][(int)$index['Seq_in_index']]=(string)$index['Column_name'];if((int)$index['Non_unique']===0&&$name!=='PRIMARY')$oldUnique[$name]=true;}
        foreach(array_keys($oldUnique) as $name){$cols=$grouped[$name]??[];ksort($cols);if(array_values($cols)===['broadcast_id','user_id']){
            $db->exec('DELETE older FROM pe_bot_deliveries older JOIN pe_bot_deliveries newer ON newer.broadcast_id=older.broadcast_id AND newer.tg_id=older.tg_id AND newer.id<older.id');
            $db->exec('ALTER TABLE pe_bot_deliveries DROP INDEX `'.str_replace('`','',$name).'`');
        }}
        $db->exec('DELETE older FROM pe_bot_deliveries older JOIN pe_bot_deliveries newer ON newer.broadcast_id=older.broadcast_id AND newer.tg_id=older.tg_id AND newer.id<older.id');
        $indexes=$db->query('SHOW INDEX FROM pe_bot_deliveries')->fetchAll(PDO::FETCH_ASSOC)?:[];
        $indexNames=array_values(array_unique(array_map(static fn(array $i):string=>(string)$i['Key_name'],$indexes)));
        if(!in_array('uniq_pe_broadcast_chat',$indexNames,true))$db->exec('ALTER TABLE pe_bot_deliveries ADD UNIQUE KEY uniq_pe_broadcast_chat(broadcast_id,tg_id)');
        $statusType='';foreach($db->query("SHOW COLUMNS FROM pe_bot_deliveries LIKE 'status'")->fetchAll(PDO::FETCH_ASSOC)?:[] as $c)$statusType=(string)($c['Type']??'');
        if($statusType!==''&&!str_contains($statusType,"'sending'"))$db->exec("ALTER TABLE pe_bot_deliveries MODIFY status ENUM('pending','sending','sent','failed') NOT NULL DEFAULT 'pending'");
        $db->exec("UPDATE pe_bot_deliveries SET status='failed',next_try_at=DATE_ADD(NOW(),INTERVAL 1 MINUTE),error_text='Delivery worker recovered an interrupted send.' WHERE status='sending' AND updated_at<DATE_SUB(NOW(),INTERVAL 10 MINUTE)");
    }

    public static function paldMetrics(): array
    {
        $db=self::paldDb();
        require_once dirname(__DIR__,2).'/telegram_user_notifications.php';
        require_once dirname(__DIR__,2).'/learnify/bot_functions.php';
        $subscriberCount=count(waizTelegramBroadcastRecipients(getDB(),'paldearn',true));
        return [
            'subscribers'=>$subscriberCount,
            'online'=>dashQueryInt($db,"SELECT COUNT(*) FROM pe_users WHERE last_seen>=DATE_SUB(NOW(),INTERVAL 5 MINUTE)"),
            'users'=>dashQueryInt($db,'SELECT COUNT(*) FROM pe_users'),
            'ads_today'=>dashQueryInt($db,"SELECT ".(dashColumnExists($db,'pe_ad_attempts_v2','ad_unit')?'COALESCE(SUM(ad_unit),0)':'COUNT(*)')." FROM pe_ad_attempts_v2 WHERE status='credited' AND valued_at>=CONVERT_TZ(CONCAT(DATE(CONVERT_TZ(UTC_TIMESTAMP(),'+00:00','+08:00')),' 00:00:00'),'+08:00','+00:00')"),
            'queued'=>dashQueryInt($db,"SELECT COUNT(*) FROM pe_bot_deliveries WHERE status='pending' OR (status='failed' AND attempts<5) OR status='sending'"),
            'sent_today'=>dashQueryInt($db,"SELECT COUNT(*) FROM pe_bot_deliveries WHERE status='sent' AND sent_at>=CURDATE()"),
        ];
    }

    public static function paldHistory(): array
    {
        $db=self::paldDb();
        return $db->query("SELECT id,title,status,scheduled_at,sent_count,failed_count,created_at,(SELECT COUNT(*) FROM pe_bot_deliveries d WHERE d.broadcast_id=b.id AND (d.status IN('pending','sending') OR (d.status='failed' AND d.attempts<5))) pending_count FROM pe_bot_broadcasts b ORDER BY id DESC LIMIT 30")->fetchAll(PDO::FETCH_ASSOC)?:[];
    }

    public static function createPald(array $input): array
    {
        $db=self::paldDb();$title=mb_substr(trim((string)($input['title']??'')),0,160);$message=mb_substr(trim((string)($input['message']??'')),0,3000);
        if($title===''||$message==='')return ['success'=>false,'message'=>'Title and message are required.'];
        if(isset($input['buttons'])){
            require_once dirname(__DIR__,2).'/telegram_user_notifications.php';
            require_once dirname(__DIR__,2).'/learnify/bot_functions.php';
            $buttons=waizTelegramSubscriberButtonsFromInput(['buttons_json'=>$input['buttons']]);
        }else{
            $buttonText=mb_substr(trim((string)($input['button_text']??'')),0,64);$buttonUrl=trim((string)($input['button_url']??''));
            if(($buttonText==='')!==($buttonUrl==='')||($buttonUrl!==''&&(!filter_var($buttonUrl,FILTER_VALIDATE_URL)||!preg_match('~^https://~i',$buttonUrl))))return ['success'=>false,'message'=>'Provide both a button name and a valid HTTPS URL.'];
            $buttons=$buttonText!==''?[['type'=>'link','text'=>$buttonText,'url'=>$buttonUrl]]:[];
        }
        $raw=trim((string)($input['scheduled_at']??''));$at=$raw?strtotime($raw):time();if(!$at)return ['success'=>false,'message'=>'Choose a valid delivery time.'];
        if($raw&&$at<=time())return ['success'=>false,'message'=>'Scheduled time must be in the future.'];
        $columns=max(1,min(4,(int)($input['button_columns']??1)));
        $db->prepare("INSERT INTO pe_bot_broadcasts(title,message,buttons_json,button_columns,status,scheduled_at,created_at,updated_at) VALUES(?,?,?,?,'scheduled',?,NOW(),NOW())")->execute([$title,$message,json_encode($buttons,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),$columns,date('Y-m-d H:i:s',$at)]);
        return ['success'=>true,'id'=>(int)$db->lastInsertId(),'message'=>$raw?'Announcement scheduled.':'Announcement queued for delivery.'];
    }

    private static function paldBotApi(string $method,array $params): ?array
    {
        self::$paldRetryAfter=60;self::$paldLastError='Telegram rejected delivery.';self::$paldPermanentError=false;
        if(!defined('PE_BOT_TOKEN')||PE_BOT_TOKEN===''){self::$paldLastError='PaldEarn bot token is not configured.';self::$paldPermanentError=true;return null;}
        // Bot pictures (owner, 2026-11-30, shared/bot-art.php): a text message goes out as a picture card with the words as its
        // caption; whatever fails, the text below goes as before.
        if($method==='sendMessage'){
            require_once dirname(__DIR__,2).'/shared/bot-art.php';
            $art=waizBotArtSendVia('paldearn','https://api.telegram.org/bot'.PE_BOT_TOKEN,PE_BOT_TOKEN,$params,20);
            if($art!==null){
                if((int)($params['chat_id']??0)>0){try{require_once dirname(__DIR__,2).'/shared/bot-dm-tools.php';waizDmLogApi('paldearn','sendPhoto',$params,$art['result']??null);}catch(Throwable $e){}}
                return $art;
            }
        }
        $ch=curl_init('https://api.telegram.org/bot'.PE_BOT_TOKEN.'/'.$method);curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($params),CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>1,CURLOPT_TIMEOUT=>2]);$raw=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$curlError=(string)curl_error($ch);curl_close($ch);$out=json_decode((string)$raw,true);
        if($code===200&&!empty($out['ok'])){
            // Bot pictures: the text that follows this media to the same chat is its own words (no second picture).
            if($method!=='sendMessage'){require_once dirname(__DIR__,2).'/shared/bot-art.php';waizBotArtNoteSend($method,$params);}
            // Chat cleanup (2026-11-29): a private message @paldearn_bot sent is remembered by its id (shared/bot-dm-tools.php).
            if((int)($params['chat_id']??0)>0){try{require_once dirname(__DIR__,2).'/shared/bot-dm-tools.php';waizDmLogApi('paldearn',$method,$params,$out['result']??null);}catch(Throwable $e){}}
            return $out;
        }
        $error=(string)($out['description']??'');if($error==='')$error=$curlError!==''?$curlError:'Telegram rejected delivery.';
        self::$paldLastError=mb_substr(trim($error),0,500);
        if((int)($out['error_code']??$code)===429)self::$paldRetryAfter=max(1,min(3600,(int)($out['parameters']['retry_after']??60)));
        elseif($code>=400&&$code<500){self::$paldPermanentError=true;self::$paldRetryAfter=0;}
        return null;
    }

    /** Build the same ordered Telegram grid used by command cards. */
    public static function paldKeyboard(array $broadcast,int $telegramId,int $userId): array
    {
        require_once dirname(__DIR__,2).'/learnify/bot_functions.php';
        require_once dirname(__DIR__,2).'/shared/bot-update-buttons.php';
        $buttons=json_decode((string)($broadcast['buttons_json']??''),true);
        if(!is_array($buttons))$buttons=!empty($broadcast['button_text'])&&!empty($broadcast['button_url'])?[['type'=>'link','text'=>$broadcast['button_text'],'url'=>$broadcast['button_url']]]:[];
        $invite=waizBotStartAppUrl($userId>0?peRefCodeFor($userId):'', 'paldearn');$flat=[];
        foreach(array_slice($buttons,0,16) as $button){
            $label=mb_substr(trim((string)($button['text']??'')),0,64);if($label==='')continue;
            $type=(string)($button['type']??'link');$entry=['text'=>$label];
            if($type==='share_invite'||$type==='forward'){
                // Telegram's Share Message dialog via share-launch.php — people only.
                require_once dirname(__DIR__,2).'/shared/bot-share.php';
                $entry=$type==='forward'?waizBotShareButton($label,'paldearn','pald',(string)(int)$broadcast['id']):waizBotShareButton($label,'paldearn','invite');
            }elseif($type==='tutorial'){
                $entry['url']=function_exists('waizTutorialLink')?waizTutorialLink((string)($button['target_app']??'')):'';if($entry['url']==='')continue;
            }elseif($type==='open_app'){
                $target=trim((string)($button['target_app']??''))?:'paldearn';
                $entry['url']=$target==='paldearn'?$invite:waizBotUserInviteLink($telegramId,$target);
            }else{
                $url=trim((string)($button['url']??''));if(!filter_var($url,FILTER_VALIDATE_URL)||!preg_match('~^https://~i',$url))continue;$entry['url']=$url;
            }
            $flat[]=$entry;
        }
        return array_chunk($flat,max(1,min(4,(int)($broadcast['button_columns']??1))));
    }

    public static function processPald(?int $onlyId=null,int $limit=40): array
    {
        $db=self::paldDb();$db->beginTransaction();
        try{
            // A broadcast may have no remaining eligible rows after the final send (or no audience at all). If the
            // worker stops before updating the parent row, still select it once to settle its final counts/status.
            // Delayed retries and rows actively held by another worker do not qualify for this reconciliation path.
            $where="((status='scheduled' AND scheduled_at<=NOW()) OR (status='sending' AND scheduled_at<=NOW() AND (EXISTS (SELECT 1 FROM pe_bot_deliveries due WHERE due.broadcast_id=pe_bot_broadcasts.id AND (due.status='pending' OR (due.status='failed' AND due.attempts<5 AND (due.next_try_at IS NULL OR due.next_try_at<=NOW())))) OR NOT EXISTS (SELECT 1 FROM pe_bot_deliveries open WHERE open.broadcast_id=pe_bot_broadcasts.id AND (open.status IN('pending','sending') OR (open.status='failed' AND open.attempts<5))))))";$params=[];if($onlyId){$where.=' AND id=?';$params[]=$onlyId;}
            $st=$db->prepare("SELECT * FROM pe_bot_broadcasts WHERE {$where} ORDER BY scheduled_at,id LIMIT 1 FOR UPDATE");$st->execute($params);$b=$st->fetch(PDO::FETCH_ASSOC);
            if(!$b){$db->commit();return ['success'=>true,'sent'=>0,'pending'=>0,'message'=>'Nothing is due.'];}
            $id=(int)$b['id'];
            if($b['status']==='scheduled'){
                $db->prepare("UPDATE pe_bot_broadcasts SET status='sending',updated_at=NOW() WHERE id=?")->execute([$id]);
            }
            if(empty($b['recipients_seeded'])){
                require_once dirname(__DIR__,2).'/telegram_user_notifications.php';
                require_once dirname(__DIR__,2).'/learnify/bot_functions.php';
                $recipients=waizTelegramBroadcastRecipients(getDB(),'paldearn',true);
                $ins=$db->prepare("INSERT IGNORE INTO pe_bot_deliveries(broadcast_id,user_id,tg_id,status,updated_at) VALUES(?,?,?,'pending',NOW())");
                foreach($recipients as $recipient){$tg=(int)($recipient['telegram_id']??0);if($tg>0)$ins->execute([$id,max(0,(int)($recipient['user_id']??0)),$tg]);}
                $db->prepare('UPDATE pe_bot_broadcasts SET recipients_seeded=1,updated_at=NOW() WHERE id=?')->execute([$id]);
            }
            $q=$db->prepare("SELECT * FROM pe_bot_deliveries WHERE broadcast_id=? AND (status='pending' OR (status='failed' AND attempts<5 AND (next_try_at IS NULL OR next_try_at<=NOW()))) ORDER BY id LIMIT ".max(1,min(100,$limit)).' FOR UPDATE');$q->execute([$id]);$rows=$q->fetchAll(PDO::FETCH_ASSOC)?:[];
            $claim=$db->prepare("UPDATE pe_bot_deliveries SET status='sending',attempts=attempts+1,updated_at=NOW() WHERE id=? AND status IN('pending','failed')");
            foreach($rows as &$row){$claim->execute([(int)$row['id']]);$row['attempts']=(int)$row['attempts']+1;}unset($row);
            $db->commit();
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
        $sent=0;
        foreach($rows as $d){
            // {date} / {week} (2026-11-29): the announcement's own day — a scheduled one shows its scheduled day.
            require_once dirname(__DIR__,2).'/shared/live-media.php';
            try{$day=new DateTimeImmutable((string)($b['scheduled_at']?:'now'),new DateTimeZone('Asia/Manila'));}catch(Throwable $e){$day=null;}
            $text='<b>'.htmlspecialchars(waizDateTokens((string)$b['title'],$day),ENT_QUOTES,'UTF-8')."</b>\n\n".htmlspecialchars(waizDateTokens((string)$b['message'],$day),ENT_QUOTES,'UTF-8');
            $payload=['chat_id'=>(int)$d['tg_id'],'text'=>$text,'parse_mode'=>'HTML','link_preview_options'=>['is_disabled'=>true]];
            $keyboard=self::paldKeyboard($b,(int)$d['tg_id'],(int)$d['user_id']);if($keyboard)$payload['reply_markup']=['inline_keyboard'=>$keyboard];
            $ok=self::paldBotApi('sendMessage',$payload)!==null;$attempt=(int)$d['attempts'];$retry=self::$paldPermanentError?0:max(self::$paldRetryAfter,min(900,30*(2**max(0,$attempt-1))));
            $terminal=(self::$paldPermanentError||$attempt>=5)?1:0;$retrySql=$ok||$retry===0?'NULL':'DATE_ADD(NOW(),INTERVAL '.(int)$retry.' SECOND)';
            $db->prepare("UPDATE pe_bot_deliveries SET status=?,error_text=?,sent_at=?,next_try_at={$retrySql},attempts=IF(?=1,5,attempts),updated_at=NOW() WHERE id=? AND status='sending'")
                ->execute([$ok?'sent':'failed',$ok?null:self::$paldLastError,$ok?date('Y-m-d H:i:s'):null,$terminal,(int)$d['id']]);
            if($ok)$sent++;
        }
        $c=$db->prepare("SELECT COALESCE(SUM(status='sent'),0) sent,COALESCE(SUM(status='failed' AND attempts>=5),0) failed,COALESCE(SUM(status='pending'),0) pending,COALESCE(SUM(status='sending'),0) sending,COALESCE(SUM(status='failed' AND attempts<5),0) retryable FROM pe_bot_deliveries WHERE broadcast_id=?");$c->execute([$id]);$counts=$c->fetch(PDO::FETCH_ASSOC)?:[];
        $pending=(int)$counts['pending']+(int)$counts['sending']+(int)$counts['retryable'];$failed=(int)$counts['failed'];$status=$pending>0?'sending':($failed>0?'failed':'sent');
        $db->prepare('UPDATE pe_bot_broadcasts SET status=?,sent_count=?,failed_count=?,updated_at=NOW() WHERE id=?')->execute([$status,(int)$counts['sent'],$failed,$id]);
        return ['success'=>true,'sent'=>$sent,'attempted'=>count($rows),'pending'=>$pending,'message'=>$pending?'Batch processed; more deliveries remain.':'Delivery run completed.'];
    }

    public static function drainPaldBroadcasts(float $seconds=20.0,?int $onlyId=null,int $maxDeliveries=6000): array
    {
        $until=microtime(true)+max(0.5,min(45.0,$seconds));$sent=0;$passes=0;$remaining=0;
        do{$result=self::processPald($onlyId,5);$passes++;$sent+=(int)($result['sent']??0);$remaining=(int)($result['pending']??0);if(($result['message']??'')==='Nothing is due.'||(int)($result['attempted']??0)===0||$remaining===0)break;if($sent>=$maxDeliveries||microtime(true)>=$until)break;}while($passes<100);
        return ['success'=>true,'sent'=>$sent,'pending'=>$remaining,'passes'=>$passes,'message'=>$remaining?'Delivery continues in the scheduled worker.':'Delivery run completed.'];
    }
}
