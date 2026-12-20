<?php
declare(strict_types=1);
require_once __DIR__ . '/app-dbs.php';

/** Scheduled marketing/reminders only. Receipts and Hearnify's hf_* account
 * warnings/releases are transactional and retain their existing delivery. */
function waizBotRoutineEvent(string $event): bool
{
    return (bool) preg_match('/^(auto_|autorun_|rem_|brainpass_full_)/', $event);
}

/** Only these built-in weekly boundaries bypass the inactivity requirement. */
function waizBotWeeklyNotice(string $bot, string $event): array
{
    $events = [
        'learnify' => ['weekly_start'=>'start','monthly_start'=>'start','weekly_last'=>'last','monthly_last'=>'last'],
        'hearnify' => ['pulse_start'=>'start','pulse_last'=>'last'],
        'paldearn' => ['week_start'=>'start','week_last'=>'last'],
        'tracearn' => ['week_start'=>'start','week_last'=>'last'],
    ];
    foreach ($events[$bot] ?? [] as $key => $kind) {
        $prefix = 'auto_' . $bot . '_' . $key . '_';
        if (str_starts_with($event,$prefix)) return [$kind,substr($event,strlen($prefix))];
    }
    if ($bot === 'learnify' && preg_match('/^rem_week_(start|last)_learnify_(.+)$/',$event,$m)) return [$m[1],$m[2]];
    return ['', ''];
}

/** Last activity across the app and its bot, as epoch seconds. Unknown or
 * unavailable activity never qualifies a chat for a routine reminder. */
function waizBotNotificationActivity(PDO $main, string $bot): array
{
    $out = ['seen'=>[], 'excluded'=>[], 'ok'=>false, 'off'=>[]];
    // Members who switched this bot's updates off in the app's Settings › Notifications (2026-11-26).
    require_once __DIR__ . '/bot-update-prefs.php';
    $out['off'] = waizBotUpdatesOff($main, $bot);
    try {
        $q = $main->prepare('SELECT telegram_id, active, UNIX_TIMESTAMP(COALESCE(last_seen_at,started_at)) seen
            FROM waiz_telegram_bot_subscribers WHERE bot=?');
        $q->execute([$bot]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $u) {
            $tg=(int)$u['telegram_id'];
            if (!(int)$u['active']) $out['excluded'][$tg]=true;
            if ((int)$u['seen']>0) $out['seen'][$tg]=(int)$u['seen'];
        }
        $sources = [
            'learnify'=>['users','COALESCE(NULLIF(telegram_id,0),tg_user_id)','last_seen'],
            'company'=>['users','COALESCE(NULLIF(telegram_id,0),tg_user_id)','last_seen'],
            'hearnify'=>['hf_users','telegram_id','last_seen_at'],
            'paldearn'=>['pe_users','tg_id','last_seen'],
            'tracearn'=>['tr_users','telegram_id','last_seen'],
            'promoters'=>['pm_members','telegram_id','last_seen_at'],
        ];
        if (!isset($sources[$bot])) return $out;
        [$table,$tgColumn,$seenColumn]=$sources[$bot];
        if ($bot==='learnify'||$bot==='company') $app=$main;
        elseif ($bot==='hearnify' && function_exists('getHearnifyDB')) $app=getHearnifyDB();
        elseif ($bot==='paldearn' && function_exists('peDB')) $app=peDB();
        elseif ($bot==='promoters') {
            require_once dirname(__DIR__) . '/promoters/bootstrap.php';
            $app=\Waiz\Promoters\Lib\Db::pdo();
        } else $app=match($bot) {
            'hearnify'=>waizHearnifyPdo(), 'paldearn'=>waizPaldearnPdo(), 'tracearn'=>waizTracearnPdo(),
        };
        if (!$app instanceof PDO) return $out;
        foreach ($app->query("SELECT {$tgColumn} telegram_id, UNIX_TIMESTAMP(COALESCE({$seenColumn},created_at)) seen FROM {$table}") as $u) {
            $tg=(int)$u['telegram_id']; $seen=(int)$u['seen'];
            if ($tg>0 && $seen>0) $out['seen'][$tg]=max($out['seen'][$tg]??0,$seen);
        }
        $out['ok']=true;
    } catch (Throwable $e) {
        error_log('Bot notification activity (' . $bot . '): ' . $e->getMessage());
    }
    return $out;
}

function waizBotNotificationHistory(PDO $db, string $bot): array
{
    // At most three rows per chat instead of loading years of daily messages.
    $groups=['start'=>[],'last'=>[]]; $examples=['routine'=>'auto_history'];
    foreach (['weekly_start','monthly_start','weekly_last','monthly_last','pulse_start','pulse_last','week_start','week_last'] as $key) {
        $event='auto_'.$bot.'_'.$key.'_'; $kind=waizBotWeeklyNotice($bot,$event)[0];
        if ($kind!=='') { $groups[$kind][]=preg_quote($event,'/'); $examples[$kind]=$event; }
    }
    if ($bot==='learnify') {
        $groups['start'][]='rem_week_start_learnify_'; $groups['last'][]='rem_week_last_learnify_';
    }
    $start=$groups['start']?'^('.implode('|',$groups['start']).')':'^$';
    $last=$groups['last']?'^('.implode('|',$groups['last']).')':'^$';
    $q=$db->prepare("SELECT telegram_id,
        CASE WHEN event_key REGEXP ? THEN 'start' WHEN event_key REGEXP ? THEN 'last' ELSE 'routine' END category,
        MAX(UNIX_TIMESTAMP(COALESCE(sent_at,updated_at))) sent_epoch
        FROM waiz_telegram_user_notifications WHERE bot=? AND event_key REGEXP '^(auto_|autorun_|rem_|brainpass_full_)' AND
        (status='sent' OR (status='failed' AND attempts=5 AND error_text LIKE '%may already have been delivered%'))
        GROUP BY telegram_id,category");
    $q->execute([$start,$last,$bot]); $out=[];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $out[(int)$row['telegram_id']][]=['event_key'=>$examples[$row['category']],'sent_epoch'=>(int)$row['sent_epoch']];
    }
    return $out;
}

/** Empty means deliver. One start and one closing notice per bot/week; other
 * automatic updates go to every active subscriber once per period (2026-11-15).
 * The sender rechecks this after claiming a row. */
function waizBotNotificationSkipReason(string $bot,string $event,int $tg,DateTimeImmutable $now,array $activity,array $history): string
{
    if (!waizBotRoutineEvent($event)) return '';
    if (isset($activity['excluded'][$tg])) return 'Bot subscription is inactive.';
    if (isset($activity['off'][$tg])) return 'The member turned off this bot\'s updates (Settings › Notifications).';
    $now=$now->setTimezone(new DateTimeZone('Asia/Manila'));
    [$kind,$period]=waizBotWeeklyNotice($bot,$event);
    $week=$now->modify('monday this week')->setTime(0,0)->getTimestamp();
    if ($kind!=='') {
        $expected=$now->format('o-\WW-N');
        if ($period!==$expected && $period!==$now->format('Y-m-d')) return 'Weekly notice expired.';
        if (($kind==='start' && $now->format('N')!=='1')
            || ($kind==='last' && ($now->format('N')!=='7' || $now->format('H')!=='23'))) return 'Outside the weekly notice window.';
        foreach ($history[$tg]??[] as $sent) {
            if (waizBotWeeklyNotice($bot,(string)$sent['event_key'])[0]===$kind && (int)$sent['sent_epoch']>=$week)
                return 'This weekly notice was already delivered.';
        }
        return '';
    }
    // Owner, 2026-11-15: "all bots' automatic updates are not working". They were held back for every member who had
    // used the app in the last three days — so active players (and the operator testing) never received one. An update
    // the operator switched on now reaches every active subscriber, once per period (the queue key carries the period).
    // The sender keeps its spam guards: at most WAIZ_AUTO_DAILY_CAP automatic messages per chat per day, and never the
    // same text to the same chat within 20 hours (telegram_user_notifications.php).
    // Only an update written FOR members who stayed away keeps the absence rule (once after 3 days, until they return).
    if (!waizBotInactivityEvent($bot, $event)) return '';
    $seen=(int)($activity['seen'][$tg]??0);
    if (empty($activity['ok']) || $seen<=0) return 'Activity could not be verified.';
    if ($now->getTimestamp()-$seen<3*86400) return 'Member has not been inactive for three days.';
    foreach ($history[$tg]??[] as $sent) {
        if ((int)$sent['sent_epoch']>=$seen && waizBotWeeklyNotice($bot,(string)$sent['event_key'])[0]==='')
            return 'A reminder was already delivered during this absence.';
    }
    return '';
}

/** Updates that exist for members who stayed away (Hearnify's inactive-listener reminder). Everything else goes to every
 * active subscriber. */
function waizBotInactivityEvent(string $bot, string $event): bool
{
    $events = ['hearnify' => ['daily_listen']];
    foreach ($events[$bot] ?? [] as $key) {
        foreach (['auto_', 'autorun_'] as $prefix) if (str_starts_with($event, $prefix . $bot . '_' . $key . '_')) return true;
    }
    return false;
}
