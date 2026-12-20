<?php
declare(strict_types=1);

/** Durable per-recipient receipts. One failed channel must not block the player's DM. */
function waizEnsureReceiptOutbox(PDO $db): void
{
    if ($db->inTransaction()) return;
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_payout_receipt_outbox (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        app VARCHAR(16) NOT NULL, redeem_id BIGINT UNSIGNED NOT NULL,
        kind VARCHAR(24) NOT NULL, bot VARCHAR(32) NOT NULL, chat_id BIGINT NOT NULL,
        payload_json MEDIUMTEXT NOT NULL, status VARCHAR(16) NOT NULL DEFAULT 'pending',
        attempts INT UNSIGNED NOT NULL DEFAULT 0, next_attempt_at DATETIME NULL,
        locked_at DATETIME NULL, sent_at DATETIME NULL, detail VARCHAR(1000) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY receipt_recipient (app,redeem_id,kind,chat_id),
        KEY receipt_due (status,next_attempt_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function waizQueueReceipt(PDO $db, string $app, int $redeemId, string $kind, string $bot, int $chat, array $payload): void
{
    if ($chat === 0 || $redeemId <= 0) return;
    $db->prepare('INSERT IGNORE INTO waiz_payout_receipt_outbox(app,redeem_id,kind,bot,chat_id,payload_json) VALUES(?,?,?,?,?,?)')
        ->execute([$app,$redeemId,$kind,$bot,$chat,json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
}

/** Repair the disabled private receipt switches once; retain an audit backup and later admin choices. */
function waizRestorePrivateReceiptSettings(PDO $db): void
{
    if($db->inTransaction())return;
    $db->exec('CREATE TABLE IF NOT EXISTS waiz_payout_receipt_repairs(revision VARCHAR(64) PRIMARY KEY,previous_json TEXT NOT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
    $db->beginTransaction();
    try{
        $old=$db->query('SELECT * FROM waiz_telegram_redeem_receipt_settings WHERE id=1 FOR UPDATE')->fetch(PDO::FETCH_ASSOC);
        if(!$old){$db->commit();return;}
        $q=$db->prepare("INSERT IGNORE INTO waiz_payout_receipt_repairs(revision,previous_json) VALUES('private_receipts_20261022',?)");
        $q->execute([json_encode($old,JSON_THROW_ON_ERROR)]);
        if($q->rowCount()===1)$db->exec('UPDATE waiz_telegram_redeem_receipt_settings SET group_enabled=1,user_enabled=1,decline_enabled=1 WHERE id=1');
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}

/**
 * The channels one app's PUBLIC receipt goes to (2026-10-23), as [['bot'=>…,'chat'=>…], …]:
 *  1. the app's own receipt channels when it has any (Redeem Center › Bot receipt), each through its chosen bot;
 *  2. otherwise every channel whose "Payout receipts" switch is ON — in ANY bot's Groups & channels — posted by the
 *     bot that channel is connected to. This used to read only the shared receipt bot's channels, so a channel
 *     switched on under the Hearnify, Pald Earn or Tracearn bot never received a receipt;
 * Every selected destination must have its receipt switch ON; saved lists never override OFF.
 * $all = the receipt settings' "group receipts" switch: off, only channels switched on one by one receive receipts.
 * A channel connected to several bots gets one copy, through the app's own bot when that is one of them.
 */
function waizReceiptChannelTargets(PDO $db, array $settings, string $app, bool $all = true): array
{
    $appBot=['waiz'=>'learnify','hear'=>'hearnify','pald'=>'paldearn','trace'=>'tracearn','promo'=>'promoters'][$app]??'';
    // Keep enabled destinations even while permission is temporarily missing:
    // the worker retries them instead of losing the receipt before it is queued.
    try{$rows=$db->query('SELECT bot,chat_id,receipt_enabled FROM waiz_bot_broadcast_chats WHERE active=1 AND chat_id<0 ORDER BY bot,chat_id')->fetchAll(PDO::FETCH_ASSOC)?:[];}
    catch(Throwable $e){throw new RuntimeException('Receipt destinations could not be read.',0,$e);}
    $ok=[];foreach($rows as $r)if(!empty($r['receipt_enabled']))$ok[$r['bot'].'|'.$r['chat_id']]=true;
    $out=[];
    $add=static function(string $bot,int $chat)use(&$out,$appBot):void{if(!isset($out[$chat])||$bot===$appBot)$out[$chat]=['bot'=>$bot,'chat'=>$chat];};
    $map=json_decode((string)($settings['app_targets_json']??''),true);
    foreach((array)($map[$app]??[]) as $t){$b=(string)($t['bot']??'');$c=(int)($t['chat']??0);if($b!==''&&$c<0&&isset($ok[$b.'|'.$c]))$add($b,$c);}
    // A saved app route is deliberate, even when the legacy group toggle is off.
    if(!empty($map[$app]))return array_values($out);
    // Owner, 2026-12-08: "why all is the bot learnifyapp_bot even though the withdrawal request is from paldearn … send …
    // to specific group/channel". An app's receipts go to ITS OWN bot's receipt channels, posted by that bot (so the
    // picture carries that app's logo and colours); only an app whose bot has no receipt channel falls back to the
    // shared ones below.
    if($appBot!==''){
        $own=[];foreach($rows as $r)if(!empty($r['receipt_enabled'])&&(string)$r['bot']===$appBot)$own[(int)$r['chat_id']]=['bot'=>$appBot,'chat'=>(int)$r['chat_id']];
        if($own)return array_values($own);
    }
    // The fallback is the shared receipt bot's channels (Redeem Center › Bot receipt), so one app's own channel never
    // receives another app's receipts; with none of those, every receipt channel, as before.
    $shared=(string)($settings['bot']??'')!==''?(string)$settings['bot']:'learnify';
    foreach($rows as $r)if(!empty($r['receipt_enabled'])&&(string)$r['bot']===$shared)$add($shared,(int)$r['chat_id']);
    if($out)return array_values($out);
    foreach($rows as $r)if(!empty($r['receipt_enabled']))$add((string)$r['bot'],(int)$r['chat_id']);
    // Never revive a channel whose receipt switch is OFF through a legacy saved list.
    return array_values($out);
}

/** A payout is announced publicly ONCE — at approval or at payment, whichever comes first — with its true status. */
function waizReceiptGroupQueued(PDO $db, string $app, int $redeemId): bool
{
    $q=$db->prepare("SELECT 1 FROM waiz_payout_receipt_outbox WHERE app=? AND redeem_id=? AND kind LIKE 'group\\_%' LIMIT 1");
    $q->execute([$app,$redeemId]);
    return (bool)$q->fetchColumn();
}

/** PaldEarn's committed outbox and Promoters forward their public receipts through the same channel choice. */
function waizQueueCommonReceipt(string $app, int $redeemId, array $payload, string $kind='group_paid'): int
{
    require_once __DIR__.'/app-dbs.php';
    $db=waizMainPdo();if(!$db)return 0;
    $settings=$db->query('SELECT * FROM waiz_telegram_redeem_receipt_settings WHERE id=1')->fetch(PDO::FETCH_ASSOC)?:[];
    $targets=waizReceiptChannelTargets($db,$settings,$app,!empty($settings['group_enabled']));
    if(!$targets)return -1; // intentionally disabled; the forwarding worker can acknowledge it
    waizEnsureReceiptOutbox($db);
    if(waizReceiptGroupQueued($db,$app,$redeemId))return count($targets);
    foreach($targets as $t)waizQueueReceipt($db,$app,$redeemId,$kind==='group_approved'?'group_approved':'group_paid',$t['bot'],$t['chat'],$payload);
    return count($targets);
}

/** Transport can be replaced in tests; the normal worker always uses the owning app's bot. */
function waizFlushReceiptOutbox(PDO $db, int $limit = 5, ?callable $transport = null, ?array $receipt = null, float $budgetSeconds = 15): array
{
    waizEnsureReceiptOutbox($db);
    $transport ??= static fn($bot,$payload) => waizBotApiFor($bot,'sendMessage',$payload);
    $scope=$receipt!==null?' AND app=? AND redeem_id=?':'';
    $query=$db->prepare("SELECT * FROM waiz_payout_receipt_outbox
        WHERE ((status IN ('pending','retry') AND (next_attempt_at IS NULL OR next_attempt_at<=NOW()))
           OR (status='sending' AND locked_at<DATE_SUB(NOW(),INTERVAL 5 MINUTE)))".$scope."
        ORDER BY id LIMIT " . max(1,min(30,$limit)));
    $query->execute($receipt!==null?[(string)$receipt['app'],(int)$receipt['redeem_id']]:[]);
    $rows=$query->fetchAll(PDO::FETCH_ASSOC);
    $sent=0;$retry=0;$deadline=microtime(true)+max(1,$budgetSeconds);
    foreach($rows as $row){
        if(microtime(true)>$deadline)break;
        $claim=$db->prepare("UPDATE waiz_payout_receipt_outbox SET status='sending',locked_at=NOW(),attempts=attempts+1
            WHERE id=? AND ((status IN ('pending','retry') AND (next_attempt_at IS NULL OR next_attempt_at<=NOW()))
                OR (status='sending' AND locked_at<DATE_SUB(NOW(),INTERVAL 5 MINUTE)))");
        $claim->execute([(int)$row['id']]);if($claim->rowCount()!==1)continue;
        $ok=false;$detail='Telegram could not deliver this receipt.';
        try{
            // Recheck switches at delivery time. Temporary connection/DB failures
            // retry independently; they must not discard a receipt or block the DM.
            if(str_starts_with((string)$row['kind'],'group_')){
                $q=$db->prepare('SELECT receipt_enabled,active,can_post FROM waiz_bot_broadcast_chats WHERE bot=? AND chat_id=?');
                $q->execute([$row['bot'],$row['chat_id']]);$destination=$q->fetch(PDO::FETCH_ASSOC);
                if($destination&&!empty($destination['receipt_enabled'])&&!empty($destination['active'])&&empty($destination['can_post']))throw new RuntimeException('The connected bot cannot post here. Check its channel permissions and reconnect.');
                $settings=$db->query('SELECT * FROM waiz_telegram_redeem_receipt_settings WHERE id=1')->fetch(PDO::FETCH_ASSOC)?:[];
                $targets=waizReceiptChannelTargets($db,$settings,(string)$row['app'],!empty($settings['group_enabled']));
                $allowed=false;foreach($targets as $t)if($t['bot']===$row['bot']&&(int)$t['chat']===(int)$row['chat_id']){$allowed=true;break;}
                if(!$allowed){$db->prepare("UPDATE waiz_payout_receipt_outbox SET status='cancelled',locked_at=NULL,detail='Receipt destination is disabled or disconnected.' WHERE id=?")->execute([$row['id']]);continue;}
            }
            $payload=json_decode($row['payload_json'],true,512,JSON_THROW_ON_ERROR);
            $payload['chat_id']=(string)$row['chat_id'];
            $GLOBALS['waizBotLastError']='';
            $result=$transport((string)$row['bot'],$payload);
            $ok=is_array($result)&&isset($result['message_id']);
            if($ok)$detail='Telegram message '.(string)$result['message_id'];
            // Telegram's own words (2026-10-23) — "bot is not a member of the channel chat", "chat not found" … — so the
            // dashboard can say why a channel got nothing. Never contains the token.
            elseif((string)($GLOBALS['waizBotLastError']??'')!=='')$detail=mb_substr((string)$GLOBALS['waizBotLastError'],0,1000);
            elseif(function_exists('waizBotToken')&&waizBotToken((string)$row['bot'])==='')$detail='The '.(string)$row['bot'].' bot has no API token on this server.';
        }catch(Throwable $e){$detail=mb_substr($e->getMessage(),0,1000);}
        $delay=min(21600,60*(2**min(8,(int)$row['attempts'])));
        $db->prepare("UPDATE waiz_payout_receipt_outbox SET status=?,detail=?,locked_at=NULL,
            sent_at=IF(?,NOW(),NULL),next_attempt_at=IF(?,NULL,DATE_ADD(NOW(),INTERVAL ? SECOND)) WHERE id=?")
            ->execute([$ok?'sent':'retry',$detail,$ok?1:0,$ok?1:0,$delay,(int)$row['id']]);
        if($ok)$sent++;else $retry++;
    }
    return ['sent'=>$sent,'retry'=>$retry];
}

function waizScheduleReceiptOutbox(PDO $db): void
{
    static $registered=false;
    if($registered||PHP_SAPI==='cli')return;$registered=true;
    register_shutdown_function(static function()use($db):void{
        if(function_exists('fastcgi_finish_request'))fastcgi_finish_request();
        elseif(function_exists('litespeed_finish_request'))litespeed_finish_request();
        else return; // The minute worker handles ordinary Apache without delaying the payment response.
        try{waizFlushReceiptOutbox($db,3);}catch(Throwable $e){error_log('Receipt outbox: '.$e->getMessage());}
    });
}
