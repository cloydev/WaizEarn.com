<?php
declare(strict_types=1);

/** Read-only notification catalogue. Each source fails independently.
 * ID cursors detect arrivals even when an older queue item was resolved in the
 * same polling interval. User messages are counted even after an auto-reply.
 * No schema maintenance, credentials, message bodies or payout details here.
 */
final class DashboardNotificationService
{
    public static function catalogue(): array
    {
        // app, label, destination, event table, event filter, display detail,
        // optional outstanding-work table + predicate.
        return [
            'learnify-redeem' => ['waizearn','Redeem requests','waizearn-redeem-requests','redeem_transactions','1=1','status', ['redeem_transactions',"status='pending'"]],
            'learnify-tasks' => ['waizearn','Task submissions','waizearn-task-requests','task_submissions','1=1','status', ['task_submissions',"status='pending'"]],
            'learnify-feedback' => ['waizearn','Support & feedback','waizearn-support','support_messages',"sender_type='user'",null, ['support_threads',"status='open'"]],
            'learnify-rank-rewards' => ['waizearn','Ranking rewards','waizearn-rankings','waiz_rank_payouts','1=1','status', ['waiz_rank_payouts',"status='held'"]],
            'learnify-members' => ['waizearn','New users','waizearn-users','users','1=1',null],
            'learnify-cash' => ['waizearn','Cash activity','waizearn-rewards','waiz_cash_transactions','1=1','type'],
            'company-activity' => ['company','Dashboard activity','company-users','dashboard_activity_logs','1=1','action_type'],
            'company-announcements' => ['company','Announcement activity','announcements','waiz_telegram_announcements','1=1','status', ['waiz_telegram_announcements',"status='failed'"]],
            'paldearn-redeem' => ['paldearn','Redeem requests','paldearn-redemptions','pe_redeem','1=1','status', ['pe_redeem',"status='pending'"]],
            'paldearn-feedback' => ['paldearn','Support & feedback','waizearn-support','pe_feedback_messages',"sender_type='user'",null, ['pe_feedback_threads',"status='open'"]],
            'paldearn-members' => ['paldearn','New users','paldearn-users','pe_users','1=1',null],
            'paldearn-activity' => ['paldearn','Earning activity','paldearn-overview','pe_log','1=1','type'],
            'hearnify-redeem' => ['hearnify','Redeem requests','hearnify-redemptions','hf_redemptions','1=1','status', ['hf_redemptions',"status IN ('pending','reviewing')"]],
            'hearnify-cash' => ['hearnify','Hearn Cash requests','hearnify-hearn-cash','hf_cash_queue','1=1','status', ['hf_cash_queue',"status='queued'"]],
            'hearnify-feedback' => ['hearnify','Support & feedback','waizearn-support','hf_feedback_messages',"sender_type='user'",null, ['hf_feedback_threads',"status='open'"]],
            'hearnify-members' => ['hearnify','New users','hearnify-users','hf_users','1=1',null],
            'hearnify-security' => ['hearnify','Security events','hearnify-fraud','hf_security_events','1=1','event_type'],
            'hearnify-activity' => ['hearnify','Reward activity','hearnify-rewards','hf_point_ledger','1=1','event_type'],
            'tracearn-redeem' => ['tracearn','Withdrawals','tracearn-withdrawals','tr_redemptions','1=1','status', ['tr_redemptions',"status='pending'"]],
            'tracearn-members' => ['tracearn','New players','tracearn-users','tr_users','1=1',null],
            'tracearn-security' => ['tracearn','Security events','tracearn-security','tr_security_events','1=1','kind'],
            'tracearn-activity' => ['tracearn','Reward activity','tracearn-economy','tr_point_ledger','1=1','event_type'],
            'tracearn-cash' => ['tracearn','Cash activity','tracearn-economy','tr_cash_ledger','1=1','event_type'],
            'tracearn-admin' => ['tracearn','Admin activity','tracearn-diagnostics','tr_admin_logs','1=1','action'],
            // Promoters (rebuilt 2026-11-19). Times are stored UTC (readSource treats this app as UTC).
            'promoters-profiles' => ['promoters','TikTok checks','promoters-reviews','pm_tiktok_checks',"status <> 'draft'",'status', ['pm_tiktok_checks',"status='admin'"], 'COALESCE(submitted_at,created_at)'],
            'promoters-clips' => ['promoters','Clip reviews','promoters-reviews','pm_clips','1=1','status', ['pm_clips',"status IN ('review','recount')"]],
            'promoters-agent-apps' => ['promoters','Agent applications','promoters-agents','pm_agent_apps','1=1','status', ['pm_agent_apps',"status='pending'"]],
            'promoters-payouts' => ['promoters','Payouts','promoters-payouts','pm_payouts','1=1','status', ['pm_payouts',"status IN ('scheduled','review','processing')"]],
            'promoters-members' => ['promoters','New members','promoters-members','pm_members','1=1',null],
            'promoters-support' => ['promoters','Support messages','promoters-support','pm_support',"author='member'",'topic', ['pm_support_threads',"status='open'"]],
            'promoters-invites' => ['promoters','Invites','promoters-agents','pm_invites','1=1','source'],
            'promoters-activity' => ['promoters','Programme activity','promoters-settings','pm_events','1=1','action'],
        ];
    }

    /** Both maps are untrusted client watermarks; source names/SQL stay fixed. */
    public static function snapshot(array $after = [], array $seen = []): array
    {
        $labels = ['company'=>'Waiz','waizearn'=>'Learnify','paldearn'=>'PaldEarn','hearnify'=>'Hearnify','tracearn'=>'Tracearn','promoters'=>'Promoters'];
        $connections = [];
        $sources = [];
        $unavailable = [];
        foreach (self::catalogue() as $key => $spec) {
            [$app, $label, $page, $table, $where, $detail] = $spec;
            $connectionKey = $app === 'company' ? 'waizearn' : $app;
            if (!array_key_exists($connectionKey, $connections)) {
                try { $connections[$connectionKey] = self::connection($connectionKey); }
                catch (Throwable $e) { $connections[$connectionKey] = null; }
            }
            $db = $connections[$connectionKey];
            if (!$db) { $unavailable[$app] = $labels[$app]; continue; }
            try {
                $sources[] = self::readSource($db, $key, $spec, $after, $seen) + ['app' => $labels[$app]];
            } catch (Throwable $e) {
                // Missing optional tables and unavailable apps never look like
                // a successful empty queue and never reset browser watermarks.
                $unavailable[$app] = $labels[$app];
            }
        }
        return ['sources'=>$sources, 'unavailable'=>array_values($unavailable)];
    }

    private static function connection(string $app): ?PDO
    {
        switch ($app) {
            case 'waizearn': return getDB();
            case 'paldearn':
                require_once __DIR__ . '/BotManagementService.php';
                return BotManagementService::paldDb();
            case 'hearnify': return hfHasDatabase() ? getHearnifyDB() : null;
            case 'tracearn':
                require_once __DIR__ . '/TracearnAdminService.php';
                return TracearnAdminService::db();
            case 'promoters':
                require_once dirname(__DIR__, 2) . '/promoters/bootstrap.php';
                return \Waiz\Promoters\Lib\Db::pdo();
        }
        return null;
    }

    public static function readSource(PDO $db, string $key, array $spec, array $after, array $seen): array
    {
        [$app, $label, $page, $table, $where, $detail] = $spec;
        // MAX is independent of pending count: one new request replacing one
        // resolved request still advances the cursor.
        $cursor = (int) $db->query("SELECT COALESCE(MAX(id),0) FROM {$table} WHERE {$where}")->fetchColumn();
        $new = self::countAfter($db, $table, $where, $after[$key] ?? null, $cursor);
        $unread = self::countAfter($db, $table, $where, $seen[$key] ?? null, $cursor);
        $pending = 0;
        if (isset($spec[6])) {
            [$queue, $condition] = $spec[6];
            $pending = (int) $db->query("SELECT COUNT(*) FROM {$queue} WHERE {$condition}")->fetchColumn();
        }
        $value = $detail ? "{$detail} AS detail" : "'' AS detail";
        $timestamp = $spec[7] ?? 'created_at';
        $rows = $db->query("SELECT id,{$timestamp} AS created_at,{$value} FROM {$table} WHERE ({$where}) AND id <= {$cursor} ORDER BY id DESC LIMIT 4")->fetchAll(PDO::FETCH_ASSOC);
        $utc = $app === 'promoters';
        $zone = new DateTimeZone($utc ? 'UTC' : 'Asia/Manila');
        $events = array_map(static function ($row) use ($key, $label, $zone) {
            $at = $row['created_at'] ? (new DateTimeImmutable($row['created_at'], $zone))->format(DATE_ATOM) : null;
            return ['id'=>(int)$row['id'], 'title'=>$label, 'detail'=>str_replace('_',' ', (string)$row['detail']), 'at'=>$at];
        }, $rows);
        return ['key'=>$key, 'app_key'=>$app, 'label'=>$label, 'page'=>$page,
            'cursor'=>$cursor, 'pending'=>$pending, 'new_count'=>$new, 'unread'=>$unread,
            'queue'=>isset($spec[6]), 'events'=>$events];
    }

    private static function countAfter(PDO $db, string $table, string $where, mixed $value, int $cursor): int
    {
        if (!is_numeric($value)) return 0; // First visit establishes a baseline.
        $after = max(0, (int)$value);
        if ($after >= $cursor) return 0;
        $q = $db->prepare("SELECT COUNT(*) FROM {$table} WHERE ({$where}) AND id > ? AND id <= ?");
        $q->execute([$after, $cursor]);
        return (int)$q->fetchColumn();
    }
}
