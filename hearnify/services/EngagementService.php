<?php
declare(strict_types=1);

/**
 * Daily-task progress rewards, streak badges, and the public withdrawal feed.
 * Every claim is idempotent through the point/ticket ledger reference.
 */
final class EngagementService
{
    private static bool $boostSchemaEnsured = false;
    private static function table(PDO $db, string $sql): void { try { $db->exec($sql); } catch (Throwable $e) {} }

    public static function ensureSchema(): void
    {
        if (!hfHasDatabase()) return;
        $db = getHearnifyDB();
        self::table($db, "CREATE TABLE IF NOT EXISTS hf_daily_progress_rewards (
            percent TINYINT UNSIGNED PRIMARY KEY,
            reward_type ENUM('points','cash','tickets','streak') NOT NULL DEFAULT 'points',
            reward_amount DECIMAL(14,2) UNSIGNED NOT NULL DEFAULT 0,
            label VARCHAR(60) NOT NULL DEFAULT '', active TINYINT(1) NOT NULL DEFAULT 1) ENGINE=InnoDB");
        self::table($db, "INSERT IGNORE INTO hf_daily_progress_rewards(percent,reward_type,reward_amount,label) VALUES
            (25,'points',500,'Warm up'),(50,'points',1500,'Halfway'),(75,'tickets',1,'Almost there'),(100,'points',5000,'Daily complete')");
        self::table($db, "ALTER TABLE hf_daily_progress_rewards MODIFY COLUMN reward_type ENUM('points','cash','tickets','streak') NOT NULL DEFAULT 'points'");
        self::table($db, "CREATE TABLE IF NOT EXISTS hf_streak_badges (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, days SMALLINT UNSIGNED NOT NULL,
            name VARCHAR(60) NOT NULL, icon_key VARCHAR(40) NOT NULL DEFAULT 'streak',
            reward_type ENUM('points','cash','tickets') NOT NULL DEFAULT 'points',
            reward_amount DECIMAL(14,2) UNSIGNED NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1,
            UNIQUE KEY uq_hfsb_days (days)) ENGINE=InnoDB");
        self::table($db, "INSERT IGNORE INTO hf_streak_badges(days,name,icon_key,reward_type,reward_amount) VALUES
            (3,'Three in a row','streak','points',250),
            (7,'One week','streak','points',600),
            (14,'Two weeks','streak','points',1200),
            (30,'One month','streak','points',3000),
            (60,'Two months','streak','points',6000),
            (100,'One hundred days','streak','cash',3),
            (150,'Hundred and fifty','streak','cash',6),
            (200,'Two hundred days','streak','cash',12)");
        /*
         * The ladder above stops at 200 because that is where the DAY counter
         * stops (streak_max_days). Streak is a spendable balance now, and the
         * balance keeps climbing long after the day counter has capped — the
         * invite ladder alone pays 174 streak by its tenth rung — so the badge
         * ladder continues into that range and finishes on the operator's
         * 10,000 = 6,000,000 points.
         *
         * Every rung is a row, so the whole thing is editable from the
         * dashboard; INSERT IGNORE means an operator who has already retuned one
         * of these keeps their value on the next deploy.
         */
        self::table($db, "ALTER TABLE hf_streak_badges MODIFY COLUMN days INT UNSIGNED NOT NULL");
        self::table($db, "INSERT IGNORE INTO hf_streak_badges(days,name,icon_key,reward_type,reward_amount) VALUES
            (300,'Three hundred','streak','points',30000),
            (500,'Five hundred','streak','points',75000),
            (750,'Seven fifty','streak','points',150000),
            (1000,'One thousand','streak','points',250000),
            (1500,'Fifteen hundred','streak','points',450000),
            (2000,'Two thousand','streak','points',700000),
            (3000,'Three thousand','streak','points',1200000),
            (5000,'Five thousand','streak','points',2400000),
            (7500,'Seven and a half','streak','points',4000000),
            (10000,'Ten thousand','streak','points',6000000)");
        // Daily beat missions. Each one pays beats; 200 beats fills the day.
        self::table($db, "CREATE TABLE IF NOT EXISTS hf_beat_missions (
            mission_key VARCHAR(40) PRIMARY KEY,
            title VARCHAR(80) NOT NULL, subtitle VARCHAR(120) NOT NULL DEFAULT '',
            metric VARCHAR(40) NOT NULL, target INT UNSIGNED NOT NULL DEFAULT 1,
            beats INT UNSIGNED NOT NULL DEFAULT 0,
            award_mode ENUM('on_complete','per_unit') NOT NULL DEFAULT 'on_complete',
            is_bonus TINYINT(1) NOT NULL DEFAULT 0,
            icon_key VARCHAR(40) NOT NULL DEFAULT 'beat', goto_key VARCHAR(24) NOT NULL DEFAULT 'home',
            sort_order TINYINT UNSIGNED NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1) ENGINE=InnoDB");
        self::table($db, "INSERT IGNORE INTO hf_beat_missions
            (mission_key,title,subtitle,metric,target,beats,award_mode,is_bonus,icon_key,goto_key,sort_order) VALUES
            ('listen_30','Listen for 30 minutes','Any track counts while it plays','listen_minutes',30,75,'on_complete',0,'record','home',1),
            ('songs_15','Play Pulse 15x','Collect 15 finished Pulse runs','pulse',15,75,'on_complete',0,'pulse','pulse',2)");
        self::table($db, "UPDATE hf_beat_missions
                           SET title='Listen for 30 minutes',subtitle='Any track counts while it plays',metric='listen_minutes',target=30,is_bonus=0,sort_order=1,active=1
                         WHERE mission_key='listen_30'");
        // Keep the key stable for existing installations, but point this slot
        // at the requested server-counted Pulse activity.
        self::table($db, "UPDATE hf_beat_missions SET title='Play Pulse 15x',subtitle='Finish 15 Pulse runs; the reward is optional',metric='pulse',target=15,is_bonus=0,icon_key='pulse',goto_key='pulse',sort_order=2,active=1 WHERE mission_key='songs_15'");
        self::table($db, "INSERT IGNORE INTO hf_beat_missions
            (mission_key,title,subtitle,metric,target,beats,award_mode,is_bonus,icon_key,goto_key,sort_order) VALUES
            ('ads_3','Watch 3 reward breaks','10 beats for every break you finish','ads',3,30,'per_unit',0,'golden','bonus',3),
            ('boost_3','Use Boost 3 times','Each listening minute during Rush earns 2× progress and Points','boosts',3,20,'on_complete',0,'boost','home',4)");
        // Reverse the one-time ad-network moderation data change. The marker keeps
        // this migration from undoing an operator's later On/Off choices.
        try {
            $restored = $db->prepare("SELECT setting_value FROM hf_reward_settings WHERE setting_key='rewarded_features_restored_v1'");
            $restored->execute();
            if ($restored->fetchColumn() === false) {
                $adMetrics = "'ads','ads_watched','ad_watched','ad_views','rewarded_ads','reward_breaks','boost','boosts','listen_boost','listen_boosts'";
                $db->exec("UPDATE hf_beat_missions SET active=1 WHERE metric IN ({$adMetrics}) OR mission_key IN ('ads_3','boost_3')");
                $db->exec("UPDATE hf_beat_missions SET title='Use Boost 3 times',subtitle='Each listening minute during Rush earns 2× progress and Points',icon_key='boost' WHERE mission_key='boost_3'");
                $db->exec("UPDATE hf_task_definitions SET active=1 WHERE metric IN ({$adMetrics}) OR secondary_metric IN ({$adMetrics})");
                $db->prepare("INSERT INTO hf_reward_settings(setting_key,setting_value,value_type,updated_at) VALUES('getcode_require_ad','1','int',NOW()) ON DUPLICATE KEY UPDATE setting_value='1',value_type='int',updated_at=NOW()")->execute();
                try {
                    $db->exec("UPDATE hf_tricks SET short_desc='Check in and invite friends to earn streak, then convert 5 streak into ₱110 Hearn Cash.',blocks='[{\"type\":\"heading\",\"text\":\"Where it comes from\"},{\"type\":\"text\",\"text\":\"Checking in pays streak. The Daily mission invite ladder also pays streak as you reach each rung.\"},{\"type\":\"heading\",\"text\":\"What it buys\"},{\"type\":\"text\",\"text\":\"Convert 5 streak into ₱110 Hearn Cash. Streak does not change payout review order.\"}]',updated_at=NOW() WHERE title='Streak is spendable'");
                } catch (Throwable $e) {}
                $db->prepare("INSERT INTO hf_reward_settings(setting_key,setting_value,value_type,updated_at) VALUES('rewarded_features_restored_v1','1','int',NOW())")->execute();
            }
        } catch (Throwable $e) { error_log('Hearnify rewarded-feature restore: ' . $e->getMessage()); }
        if (!self::$boostSchemaEnsured) {
            try {
                $column = $db->query("SHOW COLUMNS FROM hf_user_boosts LIKE 'boost_type'")->fetch(PDO::FETCH_ASSOC);
                if ($column && !str_contains(strtolower((string) ($column['Type'] ?? '')), 'rush')) {
                    $db->exec("ALTER TABLE hf_user_boosts MODIFY boost_type ENUM('encore','shield','rush') NOT NULL DEFAULT 'encore'");
                }
                self::$boostSchemaEnsured = true;
            } catch (Throwable $e) { error_log('Hearnify Boost schema: ' . $e->getMessage()); }
        }
        /*
         * The invite LADDER mission. Unlike every other row here its target is
         * not fixed: it is whichever rung of hf_streak_invite_ladder the
         * listener has not claimed yet, so the card reads "5" until they claim
         * it and "20" straight afterwards. `invites_total` is lifetime, not
         * today — a ladder that reset at midnight could never reach its second
         * rung, let alone its tenth.
         */
        self::table($db, "INSERT IGNORE INTO hf_beat_missions
            (mission_key,title,subtitle,metric,target,beats,award_mode,is_bonus,icon_key,goto_key,sort_order) VALUES
            ('invite_streak','Invite friends for streak','Each rung pays streak you can spend','invites_total',5,30,'on_complete',1,'streak','invite',6)");
        // The lifetime streak ladder is an optional extra rather than a
        // required daily mission.
        self::table($db, "UPDATE hf_beat_missions SET active=0 WHERE mission_key='invite_3'");
        self::table($db, "UPDATE hf_beat_missions
                           SET is_bonus=1, sort_order=6, title='Invite friends for streak',
                               subtitle='Each rung pays streak you can spend', icon_key='streak', goto_key='invite'
                         WHERE mission_key='invite_streak'");
        self::table($db, "UPDATE hf_beat_missions SET active=0 WHERE mission_key='pulse_3'");
    }

    /** 200 beats fills the daily ring. */
    public const BEAT_TARGET = 200;

    private static function beatTarget(): int
    {
        return max(1, (int) (hfSettings()['daily_beats_target'] ?? self::BEAT_TARGET));
    }

    private static function beatRows(): array
    {
        if (hfHasDatabase()) {
            try {
                $rows = getHearnifyDB()->query('SELECT * FROM hf_beat_missions WHERE active=1 ORDER BY sort_order,mission_key')->fetchAll(PDO::FETCH_ASSOC) ?: [];
                $rows[]=['mission_key'=>'bonus_tasks_5','title'=>'Complete 5 AdsGram sponsor tasks','subtitle'=>'Confirmed AdsGram Task completions','metric'=>'bonus_tasks','target'=>5,'beats'=>20,'award_mode'=>'on_complete','is_bonus'=>0,'icon_key'=>'golden','goto_key'=>'daily-task'];
                return $rows;
            }
            catch (Throwable $e) {}
        }
        return [
            ['mission_key'=>'invite_streak','title'=>'Invite friends for streak','subtitle'=>'Each rung pays streak you can spend','metric'=>'invites_total','target'=>5,'beats'=>30,'award_mode'=>'on_complete','is_bonus'=>1,'icon_key'=>'streak','goto_key'=>'invite'],
            ['mission_key'=>'listen_30','title'=>'Listen for 30 minutes','subtitle'=>'Any track counts while it plays','metric'=>'listen_minutes','target'=>30,'beats'=>75,'award_mode'=>'on_complete','is_bonus'=>0,'icon_key'=>'record','goto_key'=>'home'],
            ['mission_key'=>'songs_15','title'=>'Play Pulse 15x','subtitle'=>'Finish 15 Pulse runs; the reward is optional','metric'=>'pulse','target'=>15,'beats'=>75,'award_mode'=>'on_complete','is_bonus'=>0,'icon_key'=>'pulse','goto_key'=>'pulse'],
            ['mission_key'=>'ads_3','title'=>'Watch 3 reward breaks','subtitle'=>'10 beats for every break you finish','metric'=>'ads','target'=>3,'beats'=>30,'award_mode'=>'per_unit','is_bonus'=>0,'icon_key'=>'golden','goto_key'=>'bonus'],
            ['mission_key'=>'boost_3','title'=>'Use Boost 3 times','subtitle'=>'Each listening minute during Rush earns 2× progress and Points','metric'=>'boosts','target'=>3,'beats'=>20,'award_mode'=>'on_complete','is_bonus'=>0,'icon_key'=>'boost','goto_key'=>'home'],
        ];
    }

    /**
     * Today's raw counters. Everything is scoped to CURDATE(), which is what
     * makes the whole board — boosts and invites included — reset at midnight.
     */
    private static function beatMetrics(int $uid): array
    {
        // invites_total is the one LIFETIME metric on this board: the streak
        // ladder counts every friend ever, not today's.
        $out = ['listen_minutes'=>0,'songs'=>0,'ads'=>0,'boosts'=>0,'invites'=>0,'pulse'=>0,
                'invites_total'=>StreakService::inviteCount($uid)];
        if (!hfHasDatabase()) {
            $demo = (array) ($_SESSION['hf_demo'] ?? []);
            return ['listen_minutes'=>(int)($demo['beat_listen_minutes'] ?? 18),'songs'=>(int)($demo['beat_songs'] ?? 9),
                    'ads'=>0,'boosts'=>0,
                    'pulse'=>(int)($demo['beat_pulse'] ?? 7),
                    'invites'=>(int)($demo['beat_invites'] ?? 0),
                    'invites_total'=>(int)($demo['beat_invites_total'] ?? 0)];
        }
        $db = getHearnifyDB();
        require_once dirname(__DIR__,2).'/shared/bonus-popup.php';
        $out['bonus_tasks']=waizBonusTaskCount($db,$uid,date('Y-m-d').' 00:00:00',null,false,'hearnify');
        try {
            $q = $db->prepare('SELECT listen_seconds,ads_watched,invites FROM hf_activity_daily WHERE user_id=? AND activity_date=CURDATE()');
            $q->execute([$uid]);
            if ($row = $q->fetch(PDO::FETCH_ASSOC)) {
                $out['listen_minutes'] = (int) floor(((int) $row['listen_seconds']) / 60);
                $out['ads'] = (int) $row['ads_watched'];
                $out['invites'] = (int) $row['invites'];
            }
        } catch (Throwable $e) {}
        // Server-verified session seconds include partial minutes; completed
        // cycle rows recover older progress and interrupted aggregate writes.
        if (class_exists('ProgressionService')) {
            $seconds = ProgressionService::listenSecondsBetween($db, $uid, date('Y-m-d 00:00:00'), date('Y-m-d', strtotime('tomorrow')) . ' 00:00:00');
            if ($seconds !== null) $out['listen_minutes'] = (int) floor($seconds / 60);
        }
        try {
            $q = $db->prepare("SELECT COUNT(*) FROM hf_ad_claims WHERE user_id=? AND status='consumed' AND consumed_at>=CURDATE()");
            $q->execute([$uid]);
            $out['ads'] = (int) $q->fetchColumn();
        } catch (Throwable $e) {}
        try {
            $q = $db->prepare("SELECT COUNT(*) FROM hf_ad_claims WHERE user_id=? AND placement='listen_boost' AND status='consumed' AND consumed_at>=CURDATE()");
            $q->execute([$uid]);
            $out['boosts'] = (int) $q->fetchColumn();
        } catch (Throwable $e) {}
        // Collected Pulse runs today (each one behind a rewarded ad).
        if (class_exists('PulseService')) $out['pulse'] = PulseService::runsToday($db, $uid);
        // A song counts once per track per day, and only after a real listen,
        // so looping one track cannot farm the mission.
        try {
            $min = max(1, (int) (hfSettings()['beat_song_seconds'] ?? 30));
            $q = $db->prepare('SELECT COUNT(DISTINCT provider,track_id) FROM hf_track_plays WHERE user_id=? AND played_at>=CURDATE() AND seconds>=?');
            $q->execute([$uid, $min]);
            $out['songs'] = (int) $q->fetchColumn();
        } catch (Throwable $e) {}
        return $out;
    }

    /** Today's missions, the beats each has earned, and the day's total. */
    public static function beatMissions(array $user): array
    {
        self::ensureSchema();
        $metrics = self::beatMetrics((int) ($user['id'] ?? 0));
        $target = self::beatTarget();
        $missions = []; $earned = 0; $bonusEarned = 0; $baseAvailable = 0; $bonusAvailable = 0;
        // The rung the invite ladder is currently offering. Read once, because
        // it costs a COUNT and the mission loop would otherwise ask per row.
        $rung = StreakService::inviteRungState($user);

        foreach (self::beatRows() as $row) {
            $key = (string) $row['mission_key'];
            $isLadder = $key === 'invite_streak';
            $goal = max(1, (int) ($isLadder ? ($rung['target'] ?: $rung['invites']) : $row['target']));
            $raw = (int) ($metrics[(string) $row['metric']] ?? 0);
            $progress = min($goal, $raw);
            $beats = (int) $row['beats'];
            $perUnit = (string) $row['award_mode'] === 'per_unit';
            $unit = $perUnit ? intdiv($beats, $goal) : 0;
            // The ladder pays its beats PER CLAIM, not for standing at the
            // target — two rungs cleared in one day are worth sixty beats, and
            // an unclaimed rung is worth nothing until it is tapped.
            $got = $isLadder
                ? (int) $rung['beats_today']
                : ($perUnit ? $unit * $progress : ($progress >= $goal ? $beats : 0));
            $bonus = (int) $row['is_bonus'] === 1;

            $missions[] = [
                'key' => $key, 'title' => (string) $row['title'],
                'subtitle' => (string) ($row['subtitle'] ?? ''), 'metric' => (string) $row['metric'],
                'icon' => (string) ($row['icon_key'] ?: 'beat'), 'goto' => (string) ($row['goto_key'] ?: 'home'),
                'progress' => $progress, 'target' => $goal,
                'percent' => min(100, (int) floor($progress / $goal * 100)),
                'beats' => $beats, 'beats_earned' => $got,
                'beats_per_unit' => $perUnit ? $unit : 0, 'per_unit' => $perUnit,
                'bonus' => $bonus, 'optional' => $isLadder,
                'done' => $isLadder ? (bool) $rung['complete'] : $progress >= $goal,
            ] + ($isLadder ? [
                'claimable'     => (bool) $rung['claimable'],
                'rung'          => (int) $rung['rung'],
                'streak_reward' => (int) $rung['streak_reward'],
                'rungs_claimed' => (int) $rung['rungs_claimed'],
            ] : []);
            $earned += $got;
            if ($bonus) { $bonusEarned += $got; $bonusAvailable += $beats; }
            else $baseAvailable += $beats;
        }

        return [
            'missions' => $missions, 'beats' => $earned, 'beats_target' => $target,
            'base_beats' => $earned - $bonusEarned, 'bonus_beats' => $bonusEarned,
            'base_available' => $baseAvailable, 'bonus_available' => $bonusAvailable,
            'percent' => min(100, (int) floor($earned / $target * 100)),
        ];
    }

    /** Percent of today's beat goal that is complete. */
    private static function dailyPercent(array $user): array
    {
        $board = self::beatMissions($user);
        return [$board['percent'], $board['beats'], $board['beats_target'], $board];
    }

    /**
     * Hearn Cash v2 (owner, 2026-11-20): a reward set as cash is shown and paid as running minutes (the dashboard's
     * "Other Hearn Cash rewards = minutes"), so no reward pays pesos the ads did not fund.
     */
    private static function v2Reward(string $type, float $amount): array
    {
        if ($type === 'cash' && class_exists('HearnRunService') && HearnRunService::on()) return ['hc_minutes', (float) HearnRunService::minutesFor('other')];
        return [$type, $amount];
    }

    private static function claimedSet(int $uid, string $prefix): array
    {
        if (!hfHasDatabase()) return (array) ($_SESSION['hf_demo_engage'] ?? []);
        $refs = [];
        foreach (['hf_point_ledger', 'hf_ticket_ledger', 'hf_cash_ledger'] as $t) {
            try {
                $q = getHearnifyDB()->prepare("SELECT reference_id FROM {$t} WHERE user_id = ? AND reference_id LIKE ?");
                $q->execute([$uid, $prefix . '%']);
                foreach ($q->fetchAll(PDO::FETCH_COLUMN) ?: [] as $r) $refs[$r] = true;
            } catch (Throwable $e) {}
        }
        // Hearn Cash rewards are running minutes since v2 (HearnRunService::rewardMinutes).
        if (class_exists('HearnRunService')) $refs += HearnRunService::grantedRefs(getHearnifyDB(), $uid, $prefix);
        return $refs;
    }

    public static function dailyState(array $user): array
    {
        self::ensureSchema();
        $uid = (int) ($user['id'] ?? 0);
        [$percent, $done, $target, $board] = self::dailyPercent($user);
        if ($percent >= 100 && $uid > 0 && hfHasDatabase()) PointHoldService::releaseMissionIfComplete($uid, $percent);
        $day = date('Y-m-d');
        $claimed = self::claimedSet($uid, 'daily-progress-' . $uid . '-' . $day . '-');
        $rows = [];
        if (hfHasDatabase()) $rows = getHearnifyDB()->query('SELECT * FROM hf_daily_progress_rewards WHERE active=1 ORDER BY percent')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        else $rows = [['percent'=>25,'reward_type'=>'points','reward_amount'=>500,'label'=>'Warm up'],['percent'=>50,'reward_type'=>'points','reward_amount'=>1500,'label'=>'Halfway'],['percent'=>75,'reward_type'=>'tickets','reward_amount'=>1,'label'=>'Almost there'],['percent'=>100,'reward_type'=>'points','reward_amount'=>5000,'label'=>'Daily complete']];
        $steps = [];
        foreach ($rows as $r) {
            $p = (int) $r['percent'];
            $isClaimed = isset($claimed['daily-progress-' . $uid . '-' . $day . '-' . $p]);
            [$rType, $rAmount] = self::v2Reward((string) $r['reward_type'], (float) $r['reward_amount']);
            $steps[] = ['percent'=>$p,'label'=>(string)$r['label'],'reward_type'=>$rType,
                'reward_amount'=>$rAmount,'reached'=>$percent>=$p,
                'claimed'=>$isClaimed,'claimable'=>$percent>=$p && !$isClaimed];
        }
        return [
            'percent'=>$percent,
            'beats'=>$board['beats'], 'beats_target'=>$board['beats_target'],
            'base_beats'=>$board['base_beats'], 'bonus_beats'=>$board['bonus_beats'],
            'base_available'=>$board['base_available'], 'bonus_available'=>$board['bonus_available'],
            'missions'=>$board['missions'],
            // Legacy keys: older clients read the day as a cycle count.
            'cycles_done'=>$done, 'cycles_target'=>$target,
            'steps'=>$steps,
            'ready'=>count(array_filter($steps, fn($s)=>$s['claimable'])),
            'resets_in'=>strtotime('tomorrow midnight') - time(),
        ];
    }

    public static function streakState(array $user): array
    {
        self::ensureSchema();
        $uid = (int) ($user['id'] ?? 0);
        $streak = 0;
        if (hfHasDatabase()) {
            $q = getHearnifyDB()->prepare('SELECT login_streak FROM hf_users WHERE id=?');
            $q->execute([$uid]); $streak = (int) ($q->fetchColumn() ?: 0);
        } else $streak = (int) ($_SESSION['hf_demo']['streak'] ?? 4);
        /*
         * The badge ladder measures STREAK EARNED, not days on the counter.
         *
         * login_streak is capped at streak_max_days (200), so every rung above
         * that would have been unreachable forever if this still read the day
         * count alone. Lifetime earned keeps climbing — the daily check-in pays
         * one a day and the invite ladder pays in chunks — and spending streak
         * on a queue jump must not un-earn a badge, which is why this is the
         * earned total and not the spendable balance. max() of the two keeps
         * every badge anyone already holds exactly where it was.
         */
        $streak = max($streak, StreakService::lifetimeEarned($uid));
        $claimed = self::claimedSet($uid, 'streak-badge-' . $uid . '-');
        $rows = [];
        if (hfHasDatabase()) $rows = getHearnifyDB()->query('SELECT * FROM hf_streak_badges WHERE active=1 ORDER BY days')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        else $rows = [['days'=>3,'name'=>'Three in a row','icon_key'=>'streak','reward_type'=>'points','reward_amount'=>250],['days'=>7,'name'=>'One week','icon_key'=>'streak','reward_type'=>'points','reward_amount'=>600],['days'=>14,'name'=>'Two weeks','icon_key'=>'streak','reward_type'=>'points','reward_amount'=>1200],['days'=>30,'name'=>'One month','icon_key'=>'streak','reward_type'=>'points','reward_amount'=>3000],['days'=>60,'name'=>'Two months','icon_key'=>'streak','reward_type'=>'points','reward_amount'=>6000],['days'=>100,'name'=>'One hundred days','icon_key'=>'streak','reward_type'=>'cash','reward_amount'=>3],['days'=>150,'name'=>'Hundred and fifty','icon_key'=>'streak','reward_type'=>'cash','reward_amount'=>6],['days'=>200,'name'=>'Two hundred days','icon_key'=>'streak','reward_type'=>'cash','reward_amount'=>12]];
        $badges = []; $current = null; $currentRow = null; $next = null;
        foreach ($rows as $r) {
            $d = (int) $r['days'];
            $isClaimed = isset($claimed['streak-badge-' . $uid . '-' . $d]);
            $reached = $streak >= $d;
            if ($reached) {$current = (string) $r['name']; $currentRow=$r;}
            if (!$reached && $next === null) $next = ['days'=>$d,'name'=>(string)$r['name'],'left'=>max(0,$d-$streak)];
            [$rType, $rAmount] = self::v2Reward((string) $r['reward_type'], (float) $r['reward_amount']);
            $badges[] = ['days'=>$d,'name'=>(string)$r['name'],'icon'=>(string)$r['icon_key'],
                'reward_type'=>$rType,'reward_amount'=>$rAmount,
                'reached'=>$reached,'claimed'=>$isClaimed,'claimable'=>$reached && !$isClaimed,
                'percent'=>min(100,(int)floor($streak / max(1,$d) * 100))];
        }
        $rankDays=(int)($currentRow['days']??0);
        $tier=$rankDays>=60?'Legend':($rankDays>=30?'Gold':($rankDays>=14?'Silver':($rankDays>=10?'Mixtape':($rankDays>=7?'Bronze':'Starter'))));
        $checkin = self::checkinState($user);
        return ['streak'=>$streak,'badge'=>$current,'next'=>$next,'badges'=>$badges,
                'checkin'=>$checkin,
                // The spendable side of the streak and the Hearn Cash converter.
                'balance'=>StreakService::balance($uid),
                'converter'=>StreakService::converter($user),
                'invite_rung'=>StreakService::inviteRungState($user),
                'absence'=>['warn_days'=>StreakService::absenceWarnDays(),
                            'reset_days'=>StreakService::absenceResetDays()],
                'rank'=>['name'=>$current?:'Fresh Listener','days'=>$rankDays,'tier'=>$tier,'icon'=>(string)($currentRow['icon_key']??'streak')],
                // Short on purpose. A streak rule people cannot recite is a
                // rule they cannot follow.
                'rule'=>['grace_days'=>max(1,(int)(hfSettings()['streak_grace_days'] ?? 2)),
                         'max_days'=>max(1,(int)(hfSettings()['streak_max_days'] ?? 200)),
                         'text'=>'Check in every day. Miss '
                                 . max(1,(int)(hfSettings()['streak_grace_days'] ?? 2))
                                 . ' days in a row and your streak starts over.'],
                'ready'=>count(array_filter($badges, fn($b)=>$b['claimable'])) + ($checkin['claimable'] ? 1 : 0)];
    }

    /** Pay one reward of any type, idempotent by reference. */
    private static function pay(array $user, string $type, float $amount, string $reference): void
    {
        $uid = (int) $user['id'];
        if (!hfHasDatabase()) {
            $set = (array) ($_SESSION['hf_demo_engage'] ?? []);
            if (isset($set[$reference])) throw new DomainException('REWARD_ALREADY_CLAIMED');
            $set[$reference] = true; $_SESSION['hf_demo_engage'] = $set;
            if ($type === 'points') $_SESSION['hf_demo']['points'] = (int)($_SESSION['hf_demo']['points'] ?? 0) + (int)$amount;
            if ($type === 'tickets') $_SESSION['hf_demo']['tickets'] = (int)($_SESSION['hf_demo']['tickets'] ?? 0) + (int)$amount;
            return;
        }
        $db = getHearnifyDB();
        if ($type === 'points') {
            try { $_SESSION['hf_user']['points'] = (new PointService())->credit($uid, (int) $amount, 'engagement_reward', $reference); }
            catch (DomainException $e) { throw new DomainException($e->getMessage() === 'DUPLICATE_REFERENCE' ? 'REWARD_ALREADY_CLAIMED' : $e->getMessage()); }
            return;
        }
        if ($type === 'hc_minutes') {
            if (!class_exists('HearnRunService') || HearnRunService::rewardMinutes($db, $uid, $reference, (int) $amount) <= 0) throw new DomainException('REWARD_ALREADY_CLAIMED');
            return;
        }
        $db->beginTransaction();
        try {
            if ($type === 'streak') {
                // Streak days are added straight onto the listener's login streak.
                $db->prepare('UPDATE hf_users SET login_streak = login_streak + ? WHERE id = ?')->execute([(int) $amount, $uid]);
                $db->prepare("INSERT INTO hf_point_ledger(user_id,direction,points,balance_after,event_type,reference_id,created_at)
                    VALUES(?,'credit',0,0,'streak_days_reward',?,NOW())")->execute([$uid, $reference]);
            } elseif ($type === 'tickets') {
                $db->prepare('UPDATE hf_users SET tickets_balance = tickets_balance + ? WHERE id = ?')->execute([(int) $amount, $uid]);
                $balance = (int) $db->query('SELECT tickets_balance FROM hf_users WHERE id=' . $uid)->fetchColumn();
                $db->prepare("INSERT INTO hf_ticket_ledger(user_id,direction,tickets,balance_after,event_type,reference_id,created_at) VALUES(?,'credit',?,?,'engagement_reward',?,NOW())")
                   ->execute([$uid, (int) $amount, $balance, $reference]);
                $_SESSION['hf_user']['tickets'] = $balance;
            } else {
                // Hearn Cash: the hidden stack (tempo, encore, first-payout)
                // decides what actually lands. boost() only computes — the write
                // stays here so this transaction is not nested.
                $held = (float) $db->query('SELECT cash_balance FROM hf_users WHERE id=' . $uid)->fetchColumn();
                $amount = class_exists('HearnCashService') ? HearnCashService::configuredAmount((float) $amount) : $amount;
                $db->prepare('UPDATE hf_users SET cash_balance = cash_balance + ? WHERE id = ?')->execute([$amount, $uid]);
                $balance = (float) $db->query('SELECT cash_balance FROM hf_users WHERE id=' . $uid)->fetchColumn();
                $db->prepare("INSERT INTO hf_cash_ledger(user_id,direction,amount,balance_after,event_type,reference_id) VALUES(?,'credit',?,?,'engagement_reward',?)")
                   ->execute([$uid, $amount, $balance, $reference]);
                $_SESSION['hf_user']['cash_balance'] = $balance;
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            if (str_contains($e->getMessage(), 'Duplicate')) throw new DomainException('REWARD_ALREADY_CLAIMED');
            throw $e;
        }
    }

    public static function claimDaily(array $user, int $percent): array
    {
        $state = self::dailyState($user);
        foreach ($state['steps'] as $step) {
            if ($step['percent'] !== $percent) continue;
            if (!$step['claimable']) throw new DomainException($step['claimed'] ? 'REWARD_ALREADY_CLAIMED' : 'REWARD_NOT_READY');
            self::pay($user, $step['reward_type'], $step['reward_amount'], 'daily-progress-' . (int) $user['id'] . '-' . date('Y-m-d') . '-' . $percent);
            // Completing the 100% Daily Mix counts as finishing today's mission
            // for the three-day streak grace rule.
            if ($percent === 100) ProgressionService::activity((int)$user['id'], 'daily_tasks_completed', 1);
            return ['reward_type'=>$step['reward_type'],'reward_amount'=>$step['reward_amount'],'state'=>self::dailyState($user)];
        }
        throw new DomainException('REWARD_NOT_FOUND');
    }

    public static function claimStreak(array $user, int $days): array
    {
        $state = self::streakState($user);
        foreach ($state['badges'] as $badge) {
            if ($badge['days'] !== $days) continue;
            if (!$badge['claimable']) throw new DomainException($badge['claimed'] ? 'REWARD_ALREADY_CLAIMED' : 'REWARD_NOT_READY');
            self::pay($user, $badge['reward_type'], $badge['reward_amount'], 'streak-badge-' . (int) $user['id'] . '-' . $days);
            return ['reward_type'=>$badge['reward_type'],'reward_amount'=>$badge['reward_amount'],'state'=>self::streakState($user)];
        }
        throw new DomainException('REWARD_NOT_FOUND');
    }

    /** State for the optional, three-minute double-progress Boost. */
    public static function boostState(array $user): array
    {
        $limit = max(0, min(10, (int) (hfSettings()['boost_daily_limit'] ?? 5)));
        $window = max(1, min(10, (int) (hfSettings()['boost_window_minutes'] ?? 3)));
        $enabled = hfHasDatabase() && AdGateService::limits('listen_boost')['enabled'];
        $used = 0;
        if (hfHasDatabase()) {
            self::ensureSchema();
            try {
                $q = getHearnifyDB()->prepare("SELECT COUNT(*) FROM hf_ad_claims WHERE user_id=? AND placement='listen_boost' AND status='consumed' AND consumed_at>=CURDATE()");
                $q->execute([(int) ($user['id'] ?? 0)]);
                $used = (int) $q->fetchColumn();
            } catch (Throwable $e) { error_log('Hearnify Boost state: ' . $e->getMessage()); }
        }
        $armed = self::activeRush($user);
        return ['limit'=>$limit,'used'=>$used,'left'=>max(0,$limit-$used),
                'available'=>$enabled && $used<$limit,'ads_enabled'=>$enabled,
                'multiplier'=>2.0,'window_minutes'=>$window,'armed'=>$armed,
                'disabled'=>!$enabled];
    }

    /** Activate a single, server-timed double-progress window. */
    public static function useBoost(array $user): array
    {
        if (!hfHasDatabase()) throw new DomainException('AD_BONUS_DISABLED');
        $db = getHearnifyDB();
        $uid = (int) ($user['id'] ?? 0);
        $limit = max(0, min(10, (int) (hfSettings()['boost_daily_limit'] ?? 5)));
        $window = max(1, min(10, (int) (hfSettings()['boost_window_minutes'] ?? 3)));
        if ($uid <= 0 || $limit < 1) throw new DomainException('BOOST_LIMIT_REACHED');
        $db->beginTransaction();
        try {
            $lock = $db->prepare('SELECT id FROM hf_users WHERE id=? FOR UPDATE');
            $lock->execute([$uid]);
            $q = $db->prepare("SELECT COUNT(*) FROM hf_ad_claims WHERE user_id=? AND placement='listen_boost' AND status='consumed' AND consumed_at>=CURDATE()");
            $q->execute([$uid]);
            // This ad is already marked consumed before this callback runs;
            // allow the last in-limit activation and reject only an excess.
            if ((int) $q->fetchColumn() > $limit) throw new DomainException('BOOST_LIMIT_REACHED');
            $db->exec("INSERT INTO hf_user_boosts(user_id,boost_type,multiplier,remaining_uses,activated_at,expires_at)
                       VALUES(" . $uid . ",'rush',2.00,1,NOW(),DATE_ADD(NOW(),INTERVAL " . $window . " MINUTE))
                       ON DUPLICATE KEY UPDATE multiplier=2.00,remaining_uses=1,activated_at=NOW(),
                         expires_at=DATE_ADD(NOW(),INTERVAL " . $window . " MINUTE)");
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        return ['active'=>true,'state'=>self::boostState($user)];
    }

    /** Current double-progress window, if one is still active. */
    public static function activeRush(array $user): ?array
    {
        if (!hfHasDatabase() || (int) ($user['id'] ?? 0) <= 0) return null;
        try {
            $q = getHearnifyDB()->prepare("SELECT multiplier,TIMESTAMPDIFF(SECOND,NOW(),expires_at) AS seconds_left
                                             FROM hf_user_boosts WHERE user_id=? AND boost_type='rush'
                                               AND remaining_uses>0 AND expires_at>NOW()");
            $q->execute([(int) $user['id']]);
            $row = $q->fetch(PDO::FETCH_ASSOC);
            return $row ? ['multiplier'=>max(1.0,(float)$row['multiplier']),
                           'seconds_left'=>max(0,(int)$row['seconds_left'])] : null;
        } catch (Throwable $e) { return null; }
    }
    public static function armedEncore(array $user): ?array
    {
        $uid=(int)($user['id']??0);
        if($uid<=0||!hfHasDatabase())return null;
        try{
            $q=getHearnifyDB()->prepare("SELECT multiplier,TIMESTAMPDIFF(SECOND,NOW(),expires_at) AS seconds_left
                                           FROM hf_user_boosts
                                          WHERE user_id=? AND boost_type='encore'
                                            AND remaining_uses>0 AND expires_at>NOW()");
            $q->execute([$uid]);
            $row=$q->fetch(PDO::FETCH_ASSOC);
            if(!$row)return null;
            return ['multiplier'=>(float)$row['multiplier'],
                    'seconds_left'=>max(0,(int)$row['seconds_left'])];
        }catch(Throwable $e){ return null; }
    }

    /* =====================================================================
     *  THE DAILY CHECK-IN
     *
     * The streak used to stamp itself the moment a listener happened to finish
     * their fifth song — invisible, automatic, and therefore worth nothing to
     * anybody. It is a deliberate act now: listen to five songs, then come to
     * the streak sheet and claim it. A streak you reached for is a streak you
     * remember having.
     *
     * Songs are counted with CURDATE() — the DATABASE's today — because that is
     * the same boundary every other daily counter in this app uses, and PHP and
     * MySQL run on different clocks on this host.
     * ===================================================================== */

    public static function checkinRequirement(): int
    {
        return max(1, (int) (hfSettings()['checkin_songs_required'] ?? 5));
    }

    public static function checkinState(array $user): array
    {
        $need = self::checkinRequirement();
        $uid  = (int) ($user['id'] ?? 0);
        $done = 0; $claimed = false;

        if (hfHasDatabase() && $uid > 0) {
            try {
                $q = getHearnifyDB()->prepare('SELECT valid_cycles, checkin_at FROM hf_daily_progress
                                                WHERE user_id = ? AND progress_date = CURDATE()');
                $q->execute([$uid]);
                $row     = $q->fetch(PDO::FETCH_ASSOC) ?: [];
                $done    = (int) ($row['valid_cycles'] ?? 0);
                $claimed = !empty($row['checkin_at']);
            } catch (Throwable $e) { error_log('Checkin state: ' . $e->getMessage()); }
        } else {
            $done    = (int) ($_SESSION['hf_demo']['cycles_today'] ?? 0);
            $claimed = !empty($_SESSION['hf_demo']['checkin']);
        }

        $have = min($need, $done);
        return [
            'required'  => $need,
            'progress'  => $have,
            'percent'   => (int) floor($have / $need * 100),
            'claimed'   => $claimed,
            'claimable' => !$claimed && $done >= $need,
            'points'    => max(0, (int) (hfSettings()['checkin_points'] ?? 5)),
        ];
    }

    /**
     * Claim today's check-in: +1 streak day, plus the check-in points.
     *
     * Everything happens under one transaction with the day's row locked, so a
     * double tap cannot stamp the streak twice — `checkin_at IS NULL` in the
     * UPDATE is the real guard, and rowCount() tells us whether we won it.
     */
    public static function claimCheckin(array $user): array
    {
        $uid  = (int) ($user['id'] ?? 0);
        $need = self::checkinRequirement();
        $pts  = max(0, (int) (hfSettings()['checkin_points'] ?? 5));
        // The day counter and the spendable balance both move on this one act,
        // and only on this act — that is what makes the balance something a
        // listener decided to earn rather than something that accrued.
        $streakPay = max(0, (int) (hfSettings()['checkin_streak'] ?? 1));

        if (!hfHasDatabase()) {
            if ((int) ($_SESSION['hf_demo']['cycles_today'] ?? 0) < $need) throw new DomainException('CHECKIN_NOT_READY');
            if (!empty($_SESSION['hf_demo']['checkin'])) throw new DomainException('CHECKIN_DONE');
            $_SESSION['hf_demo']['checkin'] = true;
            $_SESSION['hf_demo']['streak']  = (int) ($_SESSION['hf_demo']['streak'] ?? 0) + 1;
            $_SESSION['hf_demo']['streak_balance']  = (int) ($_SESSION['hf_demo']['streak_balance'] ?? 0) + $streakPay;
            $_SESSION['hf_demo']['streak_lifetime'] = (int) ($_SESSION['hf_demo']['streak_lifetime'] ?? 0) + $streakPay;
            return ['claimed'=>true,'streak'=>(int) $_SESSION['hf_demo']['streak'],'points_awarded'=>$pts,
                    'streak_awarded'=>$streakPay,'balance_streak'=>(int) $_SESSION['hf_demo']['streak_balance']];
        }
        if ($uid <= 0) throw new DomainException('AUTH_REQUIRED');

        // Outside the transaction on purpose: MySQL commits implicitly on DDL,
        // so creating the streak ledger below would silently end the transaction
        // that the double-tap guard depends on.
        StreakService::ensureSchema();

        $db = getHearnifyDB();
        $db->beginTransaction();
        try {
            $q = $db->prepare('SELECT valid_cycles, checkin_at FROM hf_daily_progress
                                WHERE user_id = ? AND progress_date = CURDATE() FOR UPDATE');
            $q->execute([$uid]);
            $row = $q->fetch(PDO::FETCH_ASSOC);
            if (!$row || (int) $row['valid_cycles'] < $need) throw new DomainException('CHECKIN_NOT_READY');
            if (!empty($row['checkin_at']))                  throw new DomainException('CHECKIN_DONE');

            $stamp = $db->prepare('UPDATE hf_daily_progress SET checkin_at = NOW()
                                    WHERE user_id = ? AND progress_date = CURDATE() AND checkin_at IS NULL');
            $stamp->execute([$uid]);
            if ($stamp->rowCount() < 1) throw new DomainException('CHECKIN_DONE');

            // The streak itself. Yesterday continues it, today leaves it alone,
            // anything older restarts it — the same rule the old automatic
            // stamp used, now attached to a decision.
            $grace = max(1, (int) (hfSettings()['streak_grace_days'] ?? 2));
            $maxSt = max(1, (int) (hfSettings()['streak_max_days'] ?? 200));
            $db->prepare('INSERT INTO hf_streaks(user_id,current_days,best_days,last_stamp_date)
                          VALUES(?,1,1,CURDATE())
                          ON DUPLICATE KEY UPDATE
                            current_days = LEAST(?,
                              IF(last_stamp_date = CURDATE(), current_days,
                              IF(last_stamp_date >= CURDATE() - INTERVAL ? DAY, current_days + 1, 1))),
                            best_days    = GREATEST(best_days, current_days),
                            last_stamp_date = CURDATE()')->execute([$uid, $maxSt, $grace]);
            $days = (int) $db->query('SELECT current_days FROM hf_streaks WHERE user_id = ' . $uid)->fetchColumn();
            $db->prepare('UPDATE hf_users SET login_streak = ? WHERE id = ?')->execute([$days, $uid]);

            $balance = 0;
            if ($pts > 0) {
                $db->prepare('UPDATE hf_users SET points_balance = points_balance + ? WHERE id = ?')->execute([$pts, $uid]);
                $balance = (int) $db->query('SELECT points_balance FROM hf_users WHERE id = ' . $uid)->fetchColumn();
                // reference_id is UNIQUE, so one row per user per day — a second
                // credit for the same day cannot be written even in a race.
                $db->prepare("INSERT INTO hf_point_ledger(user_id,direction,points,balance_after,event_type,reference_id,created_at)
                              VALUES(?,'credit',?,?,'daily_checkin',?,NOW())")
                   ->execute([$uid, $pts, $balance, 'checkin-' . $uid . '-' . date('Ymd')]);
                $_SESSION['hf_user']['points'] = $balance;
            }

            // Same transaction as the stamp, so the balance cannot be credited
            // for a day the stamp lost the race on.
            $streakBalance = $streakPay > 0
                ? StreakService::creditIn($db, $uid, $streakPay, 'daily_checkin', 'streak-checkin-' . $uid . '-' . date('Ymd'))
                : StreakService::balance($uid);

            $db->commit();
            return ['claimed'=>true,'streak'=>$days,'points_awarded'=>$pts,'balance'=>$balance,
                    'streak_awarded'=>$streakPay,'balance_streak'=>$streakBalance];
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /** Recent successful withdrawals for the home ticker (names masked). */
    public static function withdrawFeed(int $limit = 20, ?array $viewer = null): array
    {
        if (!hfHasDatabase()) return [];
        hfLocaleEngine();
        $viewerCountry = $viewer !== null ? hfUserCountry($viewer) : waizDetectCountryShared();
        $displayCurrency = waizResolveAppLocale('', $viewerCountry)['currency'];
        try {
            // Real players' payouts only (2026-10-23): APPROVED (being sent) and PAID (sent, with the provider's
            // reference — the only ones called confirmed). Managed (dummy) accounts and seeded rows never appear.
            // Names are masked the same way as the public receipts (j******a); photos and references stay private.
            $q = getHearnifyDB()->prepare("SELECT r.points, r.cash_amount, r.net_amount, r.currency_code, r.status,
                       r.paid_at, r.updated_at, r.method, r.payment_reference,
                       u.username, u.first_name, '' AS photo_url
                FROM hf_redemptions r JOIN hf_users u ON u.id = r.user_id
                WHERE (r.status = 'approved' OR (r.status = 'paid' AND r.paid_at IS NOT NULL AND TRIM(COALESCE(r.payment_reference,'')) <> ''))
                  AND COALESCE(u.is_dummy,0) = 0 AND COALESCE(r.request_uuid,'') NOT LIKE 'HF-SEED-%'
                ORDER BY COALESCE(r.paid_at, r.updated_at) DESC LIMIT ?");
            // Three times the rows: the smallest payouts are left out below, and the feed should still be full.
            $q->bindValue(1, max(1, min(50, $limit)) * 3, PDO::PARAM_INT);
            $q->execute();
            $rate = max(1.0, (float) hfSettings()['ph_points_per_php']);
            $out = [];
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                if (count($out) >= max(1, min(50, $limit))) break;
                require_once dirname(__DIR__, 2) . '/shared/public-names.php';
                $mask = waizPublicRowName($r, false, 'Listener');
                $paid = (string) $r['status'] === 'paid';
                $ts = strtotime((string) ($paid ? $r['paid_at'] : $r['updated_at'])) ?: time();
                $diff = max(60, time() - $ts);
                $unit = static fn(int $v, string $w): string => $v . ' ' . $w . ($v === 1 ? '' : 's') . ' ago';
                $ago = $diff < 3600 ? $unit((int) floor($diff / 60), 'minute') : ($diff < 86400 ? $unit((int) floor($diff / 3600), 'hour') : $unit((int) floor($diff / 86400), 'day'));
                /*
                 * A Hearn Cash payout carries NO points — it is money, and the
                 * amount lives in cash_amount. Dividing points by the rate made
                 * every one of them read "0", which is the same bug the payout
                 * queue had. Prefer the money; fall back to the points rate.
                 */
                // "0.00" is a non-empty string — truthy — so `?:` never fell back to cash_amount.
                $cash = (float) $r['net_amount'] > 0 ? (float) $r['net_amount'] : (float) $r['cash_amount'];
                $amount = $cash > 0 ? $cash : round((int) $r['points'] / $rate, 2);
                $sourceCurrency = $cash > 0 ? (string) ($r['currency_code'] ?: 'PHP') : 'PHP';
                // Owner, 2026-12-08: only payouts above ₱10 on the PH server, above $0.10 abroad, show in the live feed.
                $cur = strtoupper($sourceCurrency);
                $php = $cur === 'PHP' ? $amount : ($cur === 'USD' ? $amount * 60 : (function_exists('waizConvertToPhp') ? (float) waizConvertToPhp($amount, $cur) : $amount));
                if ($cur === 'USD' ? $amount <= 0.10 : $php <= 10) continue;
                $display = waizMoneyDisplay($amount, $sourceCurrency, $displayCurrency);
                $photo = (string) ($r['photo_url'] ?? '');
                $avatar = (filter_var($photo, FILTER_VALIDATE_URL) || str_starts_with($photo, '/')) ? $photo : null;
                $reference = trim((string) ($r['payment_reference'] ?? ''));
                $out[] = ['name'=>$mask,'avatar'=>$avatar,'amount'=>$amount,
                          'currency'=>$sourceCurrency,
                          'amount_label'=>$display['label'], 'display_currency'=>$display['currency'],
                          'display_amount'=>$display['amount'], 'source_amount_label'=>$display['source_label'],
                          'method'=>(string) $r['method'],'paid_at'=>(string) ($r['paid_at'] ?? ''),
                          'approved_at'=>(string) ($r['updated_at'] ?? ''),
                          'status_label'=>$paid ? 'Paid' : 'Approved · awaiting transfer',
                          'state'=>$paid ? 'paid' : 'approved',
                          'confirmed'=>$paid && $reference !== '',
                          'reference'=>'','ago'=>$ago];
            }
            return $out;
        } catch (Throwable $e) { error_log('Withdraw feed: ' . $e->getMessage()); return []; }
    }
}
