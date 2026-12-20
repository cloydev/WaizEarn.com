<?php
/**
 * ============================================================================
 *  WAIZ 1v1 QUIZ BATTLE + FRIENDS SYSTEM
 * ============================================================================
 * Self-contained module (own file, required once from index.php) covering:
 *   1) Friends (mutual add/accept, no rewards, search by username/ID)
 *   2) Matchmaking lobby ("atmosphere") per quiz-length card, live user counts
 *   3) Direct invite-to-match (from the atmosphere OR from a friend)
 *   4) 60-second pre-match chat (auto-purged after the window closes)
 *   5) Live synced 1v1 match: same question set, same order, independent
 *      per-player pace, ad-every-3-questions gate, Freeze power-up
 *   6) Win/lose/tie payout (150% of the equivalent solo-quiz reward) + battle
 *      rank ladder (10 titles, cosmetic only — no reward)
 *
 * All settings are admin-tunable via the SAME getRewardSetting/saveRewardSetting
 * mechanism used across the app (key: 'battle_1v1'). Everything here reuses the
 * core quiz primitives from functions.php (quizPickQuestionIds, quizGetQuestionById,
 * quizClientQuestion, quizNormalizeAnswer, quizShuffleChoices) so battle questions
 * are drawn from the SAME easy quiz banks and graded identically to the solo quiz.
 *
 * No WebSocket layer exists in this codebase — every "live" surface here (lobby
 * counts, incoming invites, opponent progress, chat) is designed to be polled by
 * the client every ~2-2.5s while the relevant modal/page is open, matching the
 * house style (see notification polling in index.php).
 */

// ============================================================================
//  SCHEMA
// ============================================================================
function ensureBattleSchema(?PDO $db = null): void {
    static $done = false;
    if ($done) return;
    $db = $db ?: getDB();
    if ($db->inTransaction()) return; // DDL implicit-commits — never inside a caller's txn
    $done = true;

    // ---- Friends ----
    $db->exec("CREATE TABLE IF NOT EXISTS user_friendships (
        id INT(11) NOT NULL AUTO_INCREMENT,
        requester_id INT(11) NOT NULL,
        addressee_id INT(11) NOT NULL,
        status VARCHAR(12) NOT NULL DEFAULT 'pending',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        responded_at DATETIME DEFAULT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uniq_friend_pair (requester_id, addressee_id),
        KEY idx_friend_addressee (addressee_id, status),
        KEY idx_friend_requester (requester_id, status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // ---- Matchmaking queue ("who's finding a match", per quiz-length card) ----
    $db->exec("CREATE TABLE IF NOT EXISTS battle_queue (
        user_id INT(11) NOT NULL,
        card_key VARCHAR(20) NOT NULL,
        joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        last_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (user_id),
        KEY idx_battle_queue_card (card_key, last_seen)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // ---- Invites (from atmosphere tap OR from a friend) ----
    $db->exec("CREATE TABLE IF NOT EXISTS battle_invites (
        id INT(11) NOT NULL AUTO_INCREMENT,
        from_user_id INT(11) NOT NULL,
        to_user_id INT(11) NOT NULL,
        card_key VARCHAR(20) NOT NULL,
        status VARCHAR(12) NOT NULL DEFAULT 'pending',
        match_id INT(11) DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        responded_at DATETIME DEFAULT NULL,
        PRIMARY KEY (id),
        KEY idx_battle_invite_to (to_user_id, status),
        KEY idx_battle_invite_from (from_user_id, status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // ---- Matches ----
    $db->exec("CREATE TABLE IF NOT EXISTS battle_matches (
        id INT(11) NOT NULL AUTO_INCREMENT,
        card_key VARCHAR(20) NOT NULL,
        tier VARCHAR(20) NOT NULL DEFAULT 'easy',
        player1_id INT(11) NOT NULL,
        player2_id INT(11) NOT NULL,
        question_ids_json LONGTEXT NOT NULL,
        status VARCHAR(16) NOT NULL DEFAULT 'prep',
        prep_ends_at DATETIME NOT NULL,
        started_at DATETIME DEFAULT NULL,
        finished_at DATETIME DEFAULT NULL,
        p1_index INT(11) NOT NULL DEFAULT 0,
        p2_index INT(11) NOT NULL DEFAULT 0,
        p1_correct INT(11) NOT NULL DEFAULT 0,
        p2_correct INT(11) NOT NULL DEFAULT 0,
        p1_since_ad INT(11) NOT NULL DEFAULT 0,
        p2_since_ad INT(11) NOT NULL DEFAULT 0,
        p1_freeze_available TINYINT(1) NOT NULL DEFAULT 0,
        p2_freeze_available TINYINT(1) NOT NULL DEFAULT 0,
        p1_frozen_until DATETIME DEFAULT NULL,
        p2_frozen_until DATETIME DEFAULT NULL,
        p1_streak INT(11) NOT NULL DEFAULT 0,
        p2_streak INT(11) NOT NULL DEFAULT 0,
        p1_left TINYINT(1) NOT NULL DEFAULT 0,
        p2_left TINYINT(1) NOT NULL DEFAULT 0,
        p1_last_seen DATETIME DEFAULT NULL,
        p2_last_seen DATETIME DEFAULT NULL,
        winner_id INT(11) DEFAULT NULL,
        is_tie TINYINT(1) NOT NULL DEFAULT 0,
        reward_points INT(11) NOT NULL DEFAULT 0,
        payout_done TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_battle_match_players (player1_id, player2_id),
        KEY idx_battle_match_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // ---- Pre-match chat (purged automatically once prep ends) ----
    $db->exec("CREATE TABLE IF NOT EXISTS battle_chat_messages (
        id INT(11) NOT NULL AUTO_INCREMENT,
        match_id INT(11) NOT NULL,
        sender_id INT(11) NOT NULL,
        message VARCHAR(300) NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_battle_chat_match (match_id, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // ---- Battle stats (wins/losses/ties → rank title) ----
    $db->exec("CREATE TABLE IF NOT EXISTS battle_stats (
        user_id INT(11) NOT NULL,
        wins INT(11) NOT NULL DEFAULT 0,
        losses INT(11) NOT NULL DEFAULT 0,
        ties INT(11) NOT NULL DEFAULT 0,
        updated_at DATETIME DEFAULT NULL,
        PRIMARY KEY (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // ---- AFK / anti-spam columns (added post-launch; safe if already present) ----
    // p*_afk counts CONSECUTIVE non-answers (timeout or blank). Reaching the
    // threshold voids the match: no reward, no win/loss recorded — the deterrent
    // against farming friend-vs-friend matches with one side going AFK.
    foreach ([
        'p1_afk' => "ALTER TABLE battle_matches ADD COLUMN p1_afk INT(11) NOT NULL DEFAULT 0",
        'p2_afk' => "ALTER TABLE battle_matches ADD COLUMN p2_afk INT(11) NOT NULL DEFAULT 0",
        'voided' => "ALTER TABLE battle_matches ADD COLUMN voided TINYINT(1) NOT NULL DEFAULT 0",
        'void_reason' => "ALTER TABLE battle_matches ADD COLUMN void_reason VARCHAR(60) DEFAULT NULL",
        'p1_last_seen' => "ALTER TABLE battle_matches ADD COLUMN p1_last_seen DATETIME DEFAULT NULL",
        'p2_last_seen' => "ALTER TABLE battle_matches ADD COLUMN p2_last_seen DATETIME DEFAULT NULL",
    ] as $col => $sql) {
        try {
            $has = $db->query("SHOW COLUMNS FROM battle_matches LIKE '{$col}'")->fetch();
            if (!$has) $db->exec($sql);
        } catch (Throwable $e) {}
    }

    // Put pre-migration waiters into the single shared pool. Completed and
    // active match rows keep their keys and are handled by the legacy resolver.
    try { $db->exec("UPDATE battle_queue SET card_key = 'battle' WHERE card_key <> 'battle'"); } catch (Throwable $e) {}
    try { $db->exec("UPDATE battle_invites SET card_key = 'battle' WHERE status = 'pending' AND card_key <> 'battle'"); } catch (Throwable $e) {}
    // Backfill the presence markers so pre-migration matches are evaluated from
    // their real age instead of becoming immortal resumable rows.
    try {
        $db->exec("UPDATE battle_matches SET p1_last_seen = COALESCE(p1_last_seen, created_at), p2_last_seen = COALESCE(p2_last_seen, created_at) WHERE status IN ('prep','active')");
    } catch (Throwable $e) {}
}

// Consecutive non-answers before a match is voided (admin-tunable).
function battleAfkLimit(): int {
    // Five consecutive questions with no submitted choice is a reliable AFK
    // signal while still allowing an occasional missed timer.
    return 5;
}

// ============================================================================
//  SEND POINTS TO A FRIEND  (admin-tunable minimum; own reward-setting group so
//  the dashboard can edit it independently of the battle numbers)
// ============================================================================
function friendsSendSettings(): array {
    $cfg = getRewardSetting('friends_send');
    $num = static function (string $k, int $def, int $min, int $max) use ($cfg): int {
        $v = (is_array($cfg) && isset($cfg[$k]) && is_numeric($cfg[$k])) ? (int) $cfg[$k] : $def;
        return max($min, min($max, $v));
    };
    $flag = static function (string $k, bool $def) use ($cfg): bool {
        if (!is_array($cfg) || !array_key_exists($k, $cfg)) return $def;
        return (int) $cfg[$k] === 1;
    };
    return [
        'enabled'    => $flag('enabled', true),
        'min_amount' => $num('min_amount', 100, 1, 100000000),
        'max_amount' => $num('max_amount', 5000000, 1, 1000000000),
    ];
}

function friendsMinSendPoints(): int {
    return friendsSendSettings()['min_amount'];
}

// Atomic peer-to-peer points transfer between two confirmed friends.
// No fee (a straight gift). Both sides get a points_history ledger entry.
function friendsSendPoints(int $selfId, int $friendId, int $amount): array {
    $amount = (int) $amount;
    if ($selfId <= 0) return ['ok' => false, 'msg' => 'Please log in first.'];
    if ($friendId <= 0 || $friendId === $selfId) return ['ok' => false, 'msg' => 'Pick a friend to send points to.'];

    $cfg = friendsSendSettings();
    if (!$cfg['enabled']) return ['ok' => false, 'msg' => 'Sending points is currently turned off.'];
    if ($amount < $cfg['min_amount']) {
        return ['ok' => false, 'msg' => 'Minimum you can send is ' . number_format($cfg['min_amount']) . ' points.'];
    }
    if ($amount > $cfg['max_amount']) {
        return ['ok' => false, 'msg' => 'Maximum you can send is ' . number_format($cfg['max_amount']) . ' points.'];
    }
    if (!friendsAreFriends($selfId, $friendId)) {
        return ['ok' => false, 'msg' => 'You can only send points to your friends.'];
    }

    $db = getDB();
    ensureBattleSchema($db);
    waizLearnifyPointsHoldEnsure($db);
    try {
        $db->beginTransaction();
        // Lock the sender row and re-check the balance INSIDE the transaction so
        // two simultaneous sends can't overdraw the account.
        $st = $db->prepare("SELECT points FROM users WHERE id = ? FOR UPDATE");
        $st->execute([$selfId]);
        $bal = $st->fetchColumn();
        if ($bal === false) { $db->rollBack(); return ['ok' => false, 'msg' => 'Account not found.']; }
        waizLearnifyPointsHoldMigrateLocked($db, $selfId, (int) $bal);
        $freshBalance = $db->prepare('SELECT points FROM users WHERE id=?');
        $freshBalance->execute([$selfId]);
        $bal = $freshBalance->fetchColumn();
        if ((int) $bal < $amount) {
            $db->rollBack();
            return ['ok' => false, 'msg' => 'Not enough points. Your balance is ' . number_format((int) $bal) . '.'];
        }
        // Confirm the recipient still exists.
        $rc = $db->prepare("SELECT username FROM users WHERE id = ? LIMIT 1");
        $rc->execute([$friendId]);
        $friendName = $rc->fetchColumn();
        if ($friendName === false) { $db->rollBack(); return ['ok' => false, 'msg' => 'That friend no longer exists.']; }

        $senderName = (string) ($db->query("SELECT username FROM users WHERE id = " . (int) $selfId)->fetchColumn() ?: 'A friend');

        $db->prepare("UPDATE users SET points = points - ? WHERE id = ?")->execute([$amount, $selfId]);
        $db->prepare("UPDATE users SET points = points + ? WHERE id = ?")->execute([$amount, $friendId]);

        $now = date('Y-m-d H:i:s');
        insertPointsHistory($db, [
            'user_id'    => $selfId,
            'source'     => 'Sent to ' . $friendName,
            'points'     => -$amount,
            'status'     => 'approved',
            'created_at' => $now,
        ]);
        insertPointsHistory($db, [
            'user_id'    => $friendId,
            'source'     => 'Received from ' . $senderName,
            'points'     => $amount,
            'status'     => 'approved',
            'created_at' => $now,
        ]);
        $db->commit();

        $newBal = (int) $bal - $amount;
        return [
            'ok'      => true,
            'msg'     => 'Sent ' . number_format($amount) . ' points to ' . $friendName . '.',
            'balance' => $newBal,
        ];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        return ['ok' => false, 'msg' => 'Could not send points right now. Please try again.'];
    }
}

// ============================================================================
//  ADMIN-TUNABLE SETTINGS (getRewardSetting/saveRewardSetting — same pattern
//  used for the other reward settings in this app)
// ============================================================================
function battle1v1SettingsLegacy(): array {
    $cfg = getRewardSetting('battle_1v1');
    $num = static function (string $k, int $def, int $min, int $max) use ($cfg): int {
        $v = (is_array($cfg) && isset($cfg[$k]) && is_numeric($cfg[$k])) ? (int) $cfg[$k] : $def;
        return max($min, min($max, $v));
    };
    $flag = static function (string $k, bool $def) use ($cfg): bool {
        if (!is_array($cfg) || !array_key_exists($k, $cfg)) return $def;
        return (int) $cfg[$k] === 1;
    };
    return [
        'enabled'            => $flag('enabled', true),
        'time_per_question'  => $num('time_per_question', 10, 5, 60),
        'ads_every'          => 2,
        'ad_time_bonus_sec'  => $num('ad_time_bonus_sec', 20, 5, 60),
        'ad_time_bonus_enabled' => $flag('ad_time_bonus_enabled', true),
        'freeze_enabled'     => $flag('freeze_enabled', true),
        'freeze_streak_needed' => $num('freeze_streak_needed', 10, 1, 50),
        'freeze_duration_sec'  => $num('freeze_duration_sec', 10, 3, 60),
        'prep_seconds'       => $num('prep_seconds', 60, 10, 300),
        'queue_stale_sec'    => $num('queue_stale_sec', 20, 5, 120),
        'afk_limit'          => 5,
        // Per-card win/lose/tie rewards. Multiplier system removed — admin now
        // edits the exact payout for each battle card and each outcome.
        'card_rewards'       => battleCardRewards($cfg),
        // Per-card question count (0 = follow the solo quiz card's length).
        'card_questions'     => battleCardQuestions($cfg),
    ];
}

// Per-card, per-outcome reward table. Each card key maps to win/lose/tie, each
// holding {points, wc, xp, tickets}. Admin-editable; sensible defaults.
function battleCardRewardDefaults(): array {
    // Scales gently with card length (quick5 → marathon200).
    return [
        'quick5'       => ['win' => ['points' => 300,  'wc' => 0, 'xp' => 20, 'tickets' => 0], 'lose' => ['points' => 50,  'wc' => 0, 'xp' => 10, 'tickets' => 0], 'tie' => ['points' => 150,  'wc' => 0, 'xp' => 15, 'tickets' => 0]],
        'starter10'    => ['win' => ['points' => 700,  'wc' => 0, 'xp' => 30, 'tickets' => 1], 'lose' => ['points' => 100, 'wc' => 0, 'xp' => 20, 'tickets' => 0], 'tie' => ['points' => 350,  'wc' => 0, 'xp' => 25, 'tickets' => 0]],
        'challenger30' => ['win' => ['points' => 1500, 'wc' => 0, 'xp' => 50, 'tickets' => 1], 'lose' => ['points' => 200, 'wc' => 0, 'xp' => 30, 'tickets' => 0], 'tie' => ['points' => 750,  'wc' => 0, 'xp' => 40, 'tickets' => 0]],
        'marathon200'  => ['win' => ['points' => 3000, 'wc' => 0, 'xp' => 100,'tickets' => 2], 'lose' => ['points' => 300, 'wc' => 0, 'xp' => 50, 'tickets' => 0], 'tie' => ['points' => 1500, 'wc' => 0, 'xp' => 75, 'tickets' => 0]],
    ];
}

function battleCardRewards($cfg = null): array {
    if ($cfg === null) $cfg = getRewardSetting('battle_1v1');
    $stored = (is_array($cfg) && isset($cfg['card_rewards']) && is_array($cfg['card_rewards'])) ? $cfg['card_rewards'] : [];
    $defs = battleCardRewardDefaults();
    $out = [];
    foreach ($defs as $key => $def) {
        $out[$key] = [];
        foreach (['win', 'lose', 'tie'] as $oc) {
            $src = (isset($stored[$key][$oc]) && is_array($stored[$key][$oc])) ? $stored[$key][$oc] : [];
            $out[$key][$oc] = [
                'points'  => max(0, (int) ($src['points']  ?? $def[$oc]['points'])),
                'wc'      => max(0, (float) ($src['wc']     ?? $def[$oc]['wc'])),
                'xp'      => max(0, (int) ($src['xp']       ?? $def[$oc]['xp'])),
                'tickets' => max(0, (int) ($src['tickets']  ?? $def[$oc]['tickets'])),
            ];
        }
    }
    return $out;
}

// Per-card QUESTION COUNT. Admin-editable and INDEPENDENT of the solo quiz:
// a stored value > 0 wins; 0 (or missing) means "follow the solo quiz card's
// length" (the historical behaviour). Clamped to a sane playable range.
function battleCardQuestionDefaults(): array {
    // Same lengths the solo quiz cards ship with — used only as the fallback
    // label/seed; the live default still tracks the solo quiz when no override.
    return ['quick5' => 5, 'starter10' => 10, 'challenger30' => 30, 'marathon200' => 200];
}

function battleCardQuestions($cfg = null): array {
    if ($cfg === null) $cfg = getRewardSetting('battle_1v1');
    $stored = (is_array($cfg) && isset($cfg['card_questions']) && is_array($cfg['card_questions'])) ? $cfg['card_questions'] : [];
    $out = [];
    foreach (array_keys(battleCardQuestionDefaults()) as $key) {
        $v = (isset($stored[$key]) && is_numeric($stored[$key])) ? (int) $stored[$key] : 0;
        $out[$key] = max(0, min(500, $v)); // 0 = "use the solo quiz card's length"
    }
    return $out;
}

function saveBattle1v1SettingsLegacy(array $in): bool {
    $cur = battle1v1Settings();
    // Booleans: an ABSENT key means "leave unchanged" (the reward settings'
    // save pattern) — treating "key not sent" the same as "explicitly off"
    // silently disabled the whole feature the first time any partial payload
    // was saved (e.g. a payload built without every checkbox present).
    $flag = static fn($v, bool $fallback): int => ($v === null ? ($fallback ? 1 : 0) : ((!empty($v) && $v !== '0' && $v !== 'false') ? 1 : 0));
    // Sanitize the per-card reward table (fall back to current on missing keys).
    $rewardsIn = (isset($in['card_rewards']) && is_array($in['card_rewards'])) ? $in['card_rewards'] : [];
    $rewards = [];
    foreach (battleCardRewardDefaults() as $key => $def) {
        foreach (['win', 'lose', 'tie'] as $oc) {
            $src = (isset($rewardsIn[$key][$oc]) && is_array($rewardsIn[$key][$oc])) ? $rewardsIn[$key][$oc] : ($cur['card_rewards'][$key][$oc] ?? $def[$oc]);
            $rewards[$key][$oc] = [
                'points'  => max(0, (int) ($src['points']  ?? 0)),
                'wc'      => max(0, (float) ($src['wc']     ?? 0)),
                'xp'      => max(0, (int) ($src['xp']       ?? 0)),
                'tickets' => max(0, (int) ($src['tickets']  ?? 0)),
            ];
        }
    }
    // Per-card question-count overrides (0 = follow the solo quiz card length).
    $qIn = (isset($in['card_questions']) && is_array($in['card_questions'])) ? $in['card_questions'] : [];
    $curQ = battleCardQuestions();
    $questions = [];
    foreach (array_keys(battleCardQuestionDefaults()) as $key) {
        $v = isset($qIn[$key]) && is_numeric($qIn[$key]) ? (int) $qIn[$key] : (int) ($curQ[$key] ?? 0);
        $questions[$key] = max(0, min(500, $v));
    }
    $payload = [
        'enabled' => $flag($in['enabled'] ?? null, $cur['enabled']),
        'time_per_question' => max(5, min(60, (int) ($in['time_per_question'] ?? $cur['time_per_question']))),
        'ads_every' => 2,
        'ad_time_bonus_sec' => max(5, min(60, (int) ($in['ad_time_bonus_sec'] ?? $cur['ad_time_bonus_sec']))),
        'ad_time_bonus_enabled' => $flag($in['ad_time_bonus_enabled'] ?? null, $cur['ad_time_bonus_enabled']),
        'freeze_enabled' => $flag($in['freeze_enabled'] ?? null, $cur['freeze_enabled']),
        'freeze_streak_needed' => max(1, min(50, (int) ($in['freeze_streak_needed'] ?? $cur['freeze_streak_needed']))),
        'freeze_duration_sec' => max(3, min(60, (int) ($in['freeze_duration_sec'] ?? $cur['freeze_duration_sec']))),
        'prep_seconds' => max(10, min(300, (int) ($in['prep_seconds'] ?? $cur['prep_seconds']))),
        'queue_stale_sec' => max(5, min(120, (int) ($in['queue_stale_sec'] ?? $cur['queue_stale_sec']))),
        'afk_limit' => 5,
        'card_rewards' => $rewards,
        'card_questions' => $questions,
    ];
    return saveRewardSetting('battle_1v1', $payload);
}

// The 4 battle cards mirror the solo quiz length tiers 1:1 (same question
// counts as getQuizDifficulties(), always drawn from the EASY bank per spec).
function battleCardsLegacy(): array {
    $solo = getQuizDifficulties();
    $rewards = battleCardRewards();
    $qOverride = battleCardQuestions(); // admin per-card counts (0 = follow solo length)
    $out = [];
    foreach (['quick5' => 'Short Quiz', 'starter10' => 'Medium Quiz', 'challenger30' => 'Hard Quiz', 'marathon200' => 'Long Quiz'] as $key => $label) {
        $card = $solo[$key] ?? null;
        if (!$card) continue;
        $r = $rewards[$key] ?? ['win' => ['points' => 0, 'wc' => 0, 'xp' => 0, 'tickets' => 0], 'lose' => ['points' => 0, 'wc' => 0, 'xp' => 0, 'tickets' => 0], 'tie' => ['points' => 0, 'wc' => 0, 'xp' => 0, 'tickets' => 0]];
        // Admin-editable question count per battle card; falls back to the solo
        // quiz card's length when the admin leaves it at 0 (default).
        $qCount = ((int) ($qOverride[$key] ?? 0)) > 0 ? (int) $qOverride[$key] : (int) $card['questions'];
        $out[$key] = [
            'key' => $key,
            'label' => $label,
            'questions' => max(1, $qCount),
            // What the card advertises = the winner's reward.
            'battle_reward' => (int) ($r['win']['points'] ?? 0),
            'reward_win' => $r['win'],
            'reward_lose' => $r['lose'],
            'reward_tie' => $r['tie'],
        ];
    }
    return $out;
}

function battleResolveCardLegacy(string $key): ?array {
    $cards = battleCardsLegacy();
    return $cards[$key] ?? null;
}

// Unified 1v1 configuration. Legacy helpers above are intentionally retained
// under private compatibility names so old saved settings can be migrated
// without affecting the new one-click matchmaking flow.
/**
 * MARATHON PAYOUT RULE — read before raising any of these numbers.
 *
 * The 1v1 is a 200-question marathon (battle1v1Settings()['questions']). A full
 * match runs 20–33 minutes, so it FEELS like it should pay thousands of Points.
 * It must not. Every Point here is funded by the rewarded ads watched inside the
 * match. The configured answer cadence requests ten rewarded ad beats in a
 * full match, within the per-player limit of 200 ads a day. Keep prizes grounded
 * in the mode's actual reward and ad economics.
 *
 * What makes the marathon worth 30 minutes is therefore NOT the Points. It is
 * the XP (rank progress), the Easy Tickets, and the win that moves the player up
 * the battle ladder and the Top-10 board. Non-cash rewards cost the operator
 * nothing and are the same lever PaldEarn's world economy runs on.
 *
 * If you raise `points`, raise `ads_every` frequency or lower it somewhere else.
 * Every value here is dashboard-editable — change it there, not in code.
 */
function battleRewardDefaults(): array {
    return [
        'win'  => ['points' => 250, 'wc' => 0, 'xp' => 150, 'tickets' => 2],
        'lose' => ['points' => 30,  'wc' => 0, 'xp' => 60,  'tickets' => 0],
        'tie'  => ['points' => 120, 'wc' => 0, 'xp' => 100, 'tickets' => 1],
    ];
}

function battleRewards($cfg = null): array {
    if ($cfg === null) $cfg = getRewardSetting('battle_1v1');
    $stored = is_array($cfg['rewards'] ?? null) ? $cfg['rewards'] : [];
    $out = [];
    foreach (battleRewardDefaults() as $outcome => $def) {
        $src = is_array($stored[$outcome] ?? null) ? $stored[$outcome] : [];
        $out[$outcome] = [
            'points' => max(0, (int) ($src['points'] ?? $def['points'])),
            'wc' => max(0, (float) ($src['wc'] ?? $def['wc'])),
            'xp' => max(0, (int) ($src['xp'] ?? $def['xp'])),
            'tickets' => max(0, (int) ($src['tickets'] ?? $def['tickets'])),
        ];
    }
    return $out;
}

function battle1v1Settings(): array {
    $cfg = getRewardSetting('battle_1v1');
    $num = static function (string $key, int $def, int $min, int $max) use ($cfg): int {
        $value = is_array($cfg) && isset($cfg[$key]) && is_numeric($cfg[$key]) ? (int) $cfg[$key] : $def;
        return max($min, min($max, $value));
    };
    $flag = static function (string $key, bool $def) use ($cfg): bool {
        return !is_array($cfg) || !array_key_exists($key, $cfg) ? $def : (int) $cfg[$key] === 1;
    };
    return [
        'enabled' => $flag('enabled', true),
        'time_per_question' => $num('time_per_question', 10, 5, 60),
        // Per-match rewarded ad cadence. A full 200-answer match asks once per
        // 20 answers, for ten ad beats; this is independent of other buttons.
        'ads_every' => $num('ads_every', 20, 0, 200),
        'ad_time_bonus_sec' => $num('ad_time_bonus_sec', 20, 5, 60),
        'ad_time_bonus_enabled' => $flag('ad_time_bonus_enabled', true),
        'freeze_enabled' => $flag('freeze_enabled', true),
        // A 200-question marathon needs a higher streak gate than a 10-question
        // card or Freeze would be handed out a dozen times per match.
        'freeze_streak_needed' => $num('freeze_streak_needed', 15, 1, 50),
        'freeze_duration_sec' => $num('freeze_duration_sec', 10, 3, 60),
        'prep_seconds' => $num('prep_seconds', 60, 10, 300),
        'queue_stale_sec' => $num('queue_stale_sec', 20, 5, 120),
        'cooldown_seconds' => $num('cooldown_seconds', 300, 0, 86400),
        // THE MARATHON. 200 questions is the mode; see battleRewardDefaults()
        // for why the payout stays small while the XP and tickets stay large.
        'questions' => $num('questions', 200, 0, 500),
        // Checkpoint every N answered questions. Purely a progress landmark —
        // it pays nothing, it just gives a 30-minute match visible milestones
        // so the player always knows how far they are ("3 checkpoints to go").
        'checkpoint_every' => $num('checkpoint_every', 25, 0, 500),
        'afk_limit' => 5,
        'rewards' => battleRewards($cfg),
    ];
}

function saveBattle1v1Settings(array $in): bool {
    $cur = battle1v1Settings();
    $flag = static fn($v, bool $fallback): int => $v === null ? ($fallback ? 1 : 0) : ((!empty($v) && $v !== '0' && $v !== 'false') ? 1 : 0);
    $rewardsIn = is_array($in['rewards'] ?? null) ? $in['rewards'] : [];
    $rewards = [];
    foreach (battleRewardDefaults() as $outcome => $def) {
        $src = is_array($rewardsIn[$outcome] ?? null) ? $rewardsIn[$outcome] : $cur['rewards'][$outcome];
        $rewards[$outcome] = [
            'points' => max(0, (int) ($src['points'] ?? $def['points'])),
            'wc' => max(0, (float) ($src['wc'] ?? $def['wc'])),
            'xp' => max(0, (int) ($src['xp'] ?? $def['xp'])),
            'tickets' => max(0, (int) ($src['tickets'] ?? $def['tickets'])),
        ];
    }
    return saveRewardSetting('battle_1v1', [
        'enabled' => $flag($in['enabled'] ?? null, $cur['enabled']),
        'time_per_question' => max(5, min(60, (int) ($in['time_per_question'] ?? $cur['time_per_question']))),
        // 0 disables the in-match ad beat entirely.
        'ads_every' => max(0, min(200, (int) ($in['ads_every'] ?? $cur['ads_every']))),
        'checkpoint_every' => max(0, min(500, (int) ($in['checkpoint_every'] ?? $cur['checkpoint_every']))),
        'ad_time_bonus_sec' => max(5, min(60, (int) ($in['ad_time_bonus_sec'] ?? $cur['ad_time_bonus_sec']))),
        'ad_time_bonus_enabled' => $flag($in['ad_time_bonus_enabled'] ?? null, $cur['ad_time_bonus_enabled']),
        'freeze_enabled' => $flag($in['freeze_enabled'] ?? null, $cur['freeze_enabled']),
        'freeze_streak_needed' => max(1, min(50, (int) ($in['freeze_streak_needed'] ?? $cur['freeze_streak_needed']))),
        'freeze_duration_sec' => max(3, min(60, (int) ($in['freeze_duration_sec'] ?? $cur['freeze_duration_sec']))),
        'prep_seconds' => max(10, min(300, (int) ($in['prep_seconds'] ?? $cur['prep_seconds']))),
        'queue_stale_sec' => max(5, min(120, (int) ($in['queue_stale_sec'] ?? $cur['queue_stale_sec']))),
        'cooldown_seconds' => max(0, min(86400, (int) ($in['cooldown_seconds'] ?? $cur['cooldown_seconds']))),
        'questions' => max(0, min(500, (int) ($in['questions'] ?? $cur['questions']))),
        'afk_limit' => 5,
        'rewards' => $rewards,
    ]);
}

function battleCards(): array {
    $cfg = battle1v1Settings();
    $r = $cfg['rewards'];
    $solo = getQuizDifficulties();
    // Fallback follows the MARATHON card (200), not starter10 — the 1v1 is the
    // marathon mode now, so an admin who blanks the field gets 200, not 10.
    $questions = $cfg['questions'] > 0 ? $cfg['questions'] : max(1, (int) ($solo['marathon200']['questions'] ?? 200));
    $checkpoint = (int) $cfg['checkpoint_every'];
    return ['battle' => [
        'key' => 'battle',
        'label' => '1v1 Quiz Marathon',
        'questions' => $questions,
        // Progress landmarks the client draws along the match bar.
        'checkpoint_every' => $checkpoint,
        'checkpoints' => ($checkpoint > 0) ? (int) floor($questions / $checkpoint) : 0,
        'time_per_question' => (int) $cfg['time_per_question'],
        // Worst-case wall-clock for the whole match, so the lobby can warn the
        // player what they are committing to BEFORE they queue.
        'est_minutes' => (int) max(1, ceil(($questions * (int) $cfg['time_per_question']) / 60)),
        'battle_reward' => (int) $r['win']['points'],
        'reward_win' => $r['win'],
        'reward_lose' => $r['lose'],
        'reward_tie' => $r['tie'],
    ]];
}

function battleResolveCard(string $key): ?array {
    return in_array($key, ['battle', 'quick5', 'starter10', 'challenger30', 'marathon200'], true)
        ? battleCards()['battle'] : null;
}

// ============================================================================
//  RANK LADDER (cosmetic only — no reward, purely a title based on wins)
// ============================================================================
function battleRankTiers(): array {
    // Highest → lowest. Threshold = wins needed to hold that title.
    return [
        ['key' => 'omniscient',  'name' => 'Omniscient',  'suffix' => '👑', 'wins' => 200],
        ['key' => 'genius',      'name' => 'Genius',      'suffix' => '',   'wins' => 120],
        ['key' => 'mastermind',  'name' => 'Mastermind',  'suffix' => '',   'wins' => 80],
        ['key' => 'visionary',   'name' => 'Visionary',   'suffix' => '',   'wins' => 50],
        ['key' => 'savant',      'name' => 'Savant',      'suffix' => '',   'wins' => 30],
        ['key' => 'intellectual','name' => 'Intellectual','suffix' => '',   'wins' => 18],
        ['key' => 'scholar',     'name' => 'Scholar',     'suffix' => '',   'wins' => 10],
        ['key' => 'mindful',     'name' => 'Mindful',     'suffix' => '',   'wins' => 5],
        ['key' => 'thinker',     'name' => 'Thinker',     'suffix' => '',   'wins' => 2],
        ['key' => 'learner',     'name' => 'Learner',     'suffix' => '🌱', 'wins' => 0],
    ];
}

function battleRankForWins(int $wins): array {
    foreach (battleRankTiers() as $tier) {
        if ($wins >= $tier['wins']) return $tier;
    }
    $tiers = battleRankTiers();
    return end($tiers);
}

function battleGetStats(int $userId): array {
    $db = getDB();
    ensureBattleSchema($db);
    $st = $db->prepare("SELECT wins, losses, ties FROM battle_stats WHERE user_id = ?");
    $st->execute([$userId]);
    $row = $st->fetch(PDO::FETCH_ASSOC) ?: ['wins' => 0, 'losses' => 0, 'ties' => 0];
    $wins = (int) $row['wins'];
    $rank = battleRankForWins($wins);
    return [
        'wins' => $wins, 'losses' => (int) $row['losses'], 'ties' => (int) $row['ties'],
        'rank_key' => $rank['key'], 'rank_name' => trim($rank['name'] . ' ' . $rank['suffix']),
    ];
}

// Top 3 by wins (for the 3D podium display) — cosmetic only.
function battleTopTen(): array {
    $db = getDB();
    ensureBattleSchema($db);
    $rows = $db->query("
        SELECT b.user_id, b.wins, b.losses, b.ties, u.username, u.avatar
        FROM battle_stats b
        JOIN users u ON u.id = b.user_id
        WHERE b.wins > 0
        ORDER BY b.wins DESC, b.losses ASC, b.user_id ASC
        LIMIT 3
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $out = [];
    foreach ($rows as $i => $r) {
        $rank = battleRankForWins((int) $r['wins']);
        $out[] = [
            'position' => $i + 1,
            'username' => (string) $r['username'],
            'avatar' => waizNormalizeAvatarForClient($r['avatar'] ?? 'default'),
            'wins' => (int) $r['wins'],
            'rank_name' => trim($rank['name'] . ' ' . $rank['suffix']),
        ];
    }
    return $out;
}

function battleRecordResult(PDO $db, int $userId, string $result): void {
    // result: 'win' | 'loss' | 'tie'
    $col = $result === 'win' ? 'wins' : ($result === 'loss' ? 'losses' : 'ties');
    $db->prepare("INSERT INTO battle_stats (user_id, {$col}, updated_at) VALUES (?, 1, NOW())
                  ON DUPLICATE KEY UPDATE {$col} = {$col} + 1, updated_at = NOW()")
       ->execute([$userId]);
}

// ============================================================================
//  FRIENDS
// ============================================================================
function friendsSearchUsers(int $selfId, string $query): array {
    $query = trim($query);
    if ($query === '' || $selfId <= 0) return [];
    $db = getDB();
    ensureBattleSchema($db);
    $like = '%' . $query . '%';
    $st = $db->prepare("
        SELECT id, username, user_code, avatar
        FROM users
        WHERE (username LIKE ? OR user_code LIKE ?)
          AND id != ?
          AND COALESCE(status, 'active') != 'suspended'
          AND COALESCE(is_admin, 0) = 0
        ORDER BY username ASC
        LIMIT 20
    ");
    $st->execute([$like, $like, $selfId]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if (!$rows) return [];

    $ids = array_map(static fn($r) => (int) $r['id'], $rows);
    $statusByUser = friendsStatusMap($db, $selfId, $ids);
    $out = [];
    foreach ($rows as $r) {
        $uid = (int) $r['id'];
        $out[] = [
            'id' => $uid,
            'username' => (string) $r['username'],
            'user_code' => (string) ($r['user_code'] ?? ''),
            'avatar' => waizNormalizeAvatarForClient($r['avatar'] ?? 'default'),
            'friend_status' => $statusByUser[$uid] ?? 'none', // none|pending_out|pending_in|friends
        ];
    }
    return $out;
}

// Returns [user_id => 'none'|'pending_out'|'pending_in'|'friends'] for a list of ids.
function friendsStatusMap(PDO $db, int $selfId, array $ids): array {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($v) => $v > 0)));
    if (!$ids) return [];
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $st = $db->prepare("
        SELECT requester_id, addressee_id, status
        FROM user_friendships
        WHERE (requester_id = ? AND addressee_id IN ($ph))
           OR (addressee_id = ? AND requester_id IN ($ph))
    ");
    $st->execute(array_merge([$selfId], $ids, [$selfId], $ids));
    $map = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $other = (int) $row['requester_id'] === $selfId ? (int) $row['addressee_id'] : (int) $row['requester_id'];
        if ((string) $row['status'] === 'accepted') { $map[$other] = 'friends'; continue; }
        if ((string) $row['status'] === 'pending') {
            $map[$other] = ((int) $row['requester_id'] === $selfId) ? 'pending_out' : 'pending_in';
        }
    }
    return $map;
}

function friendsSendRequest(int $selfId, int $targetId): array {
    if ($selfId <= 0 || $targetId <= 0 || $selfId === $targetId) {
        return ['ok' => false, 'msg' => 'Invalid user.'];
    }
    $db = getDB();
    ensureBattleSchema($db);
    $target = getUserById($targetId);
    if (!$target || ($target['status'] ?? '') === 'suspended') {
        return ['ok' => false, 'msg' => 'User not found.'];
    }
    $existing = friendsStatusMap($db, $selfId, [$targetId]);
    $status = $existing[$targetId] ?? 'none';
    if ($status === 'friends') return ['ok' => false, 'msg' => 'You are already friends.'];
    if ($status === 'pending_out') return ['ok' => false, 'msg' => 'Friend request already sent.'];
    if ($status === 'pending_in') return ['ok' => false, 'msg' => 'This user already sent you a request — accept it instead.'];
    try {
        $db->prepare("INSERT INTO user_friendships (requester_id, addressee_id, status, created_at) VALUES (?, ?, 'pending', NOW())")
           ->execute([$selfId, $targetId]);
        return ['ok' => true, 'msg' => 'Friend request sent.'];
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'Could not send the request.'];
    }
}

function friendsRespond(int $selfId, int $requesterId, bool $accept): array {
    $db = getDB();
    ensureBattleSchema($db);
    $st = $db->prepare("SELECT id FROM user_friendships WHERE requester_id = ? AND addressee_id = ? AND status = 'pending' LIMIT 1");
    $st->execute([$requesterId, $selfId]);
    $id = (int) ($st->fetchColumn() ?: 0);
    if ($id <= 0) return ['ok' => false, 'msg' => 'Request not found.'];
    $db->prepare("UPDATE user_friendships SET status = ?, responded_at = NOW() WHERE id = ?")
       ->execute([$accept ? 'accepted' : 'declined', $id]);
    return ['ok' => true, 'msg' => $accept ? 'Friend added!' : 'Request declined.'];
}

function friendsRemove(int $selfId, int $otherId): array {
    $db = getDB();
    ensureBattleSchema($db);
    $db->prepare("DELETE FROM user_friendships WHERE status = 'accepted' AND ((requester_id = ? AND addressee_id = ?) OR (requester_id = ? AND addressee_id = ?))")
       ->execute([$selfId, $otherId, $otherId, $selfId]);
    return ['ok' => true, 'msg' => 'Friend removed.'];
}

function friendsPendingIncomingCount(int $selfId): int {
    if ($selfId <= 0) return 0;
    try {
        $db = getDB();
        ensureBattleSchema($db);
        $st = $db->prepare("SELECT COUNT(*) FROM user_friendships WHERE addressee_id = ? AND status = 'pending'");
        $st->execute([$selfId]);
        return (int) $st->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

function friendsList(int $selfId): array {
    $db = getDB();
    ensureBattleSchema($db);
    $st = $db->prepare("
        SELECT u.id, u.username, u.avatar, u.last_seen,
               COALESCE(bs.wins, 0) AS wins
        FROM user_friendships f
        JOIN users u ON u.id = (CASE WHEN f.requester_id = ? THEN f.addressee_id ELSE f.requester_id END)
        LEFT JOIN battle_stats bs ON bs.user_id = u.id
        WHERE f.status = 'accepted' AND (f.requester_id = ? OR f.addressee_id = ?)
        ORDER BY u.username ASC
    ");
    $st->execute([$selfId, $selfId, $selfId]);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
        $online = !empty($r['last_seen']) && (time() - strtotime((string) $r['last_seen'])) <= 300;
        $rank = battleRankForWins((int) $r['wins']);
        $out[] = [
            'id' => (int) $r['id'],
            'username' => (string) $r['username'],
            'avatar' => waizNormalizeAvatarForClient($r['avatar'] ?? 'default'),
            'online' => $online,
            'rank_name' => trim($rank['name'] . ' ' . $rank['suffix']),
        ];
    }
    return $out;
}

function friendsIncomingRequests(int $selfId): array {
    $db = getDB();
    ensureBattleSchema($db);
    $st = $db->prepare("
        SELECT f.requester_id, u.username, u.avatar, f.created_at
        FROM user_friendships f
        JOIN users u ON u.id = f.requester_id
        WHERE f.addressee_id = ? AND f.status = 'pending'
        ORDER BY f.created_at DESC
        LIMIT 50
    ");
    $st->execute([$selfId]);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
        $out[] = [
            'user_id' => (int) $r['requester_id'],
            'username' => (string) $r['username'],
            'avatar' => waizNormalizeAvatarForClient($r['avatar'] ?? 'default'),
            'created_at' => (string) $r['created_at'],
        ];
    }
    return $out;
}

function friendsAreFriends(int $a, int $b): bool {
    if ($a <= 0 || $b <= 0) return false;
    $db = getDB();
    ensureBattleSchema($db);
    $st = $db->prepare("SELECT 1 FROM user_friendships WHERE status = 'accepted' AND ((requester_id = ? AND addressee_id = ?) OR (requester_id = ? AND addressee_id = ?)) LIMIT 1");
    $st->execute([$a, $b, $b, $a]);
    return (bool) $st->fetchColumn();
}

// ============================================================================
//  MATCHMAKING QUEUE ("atmosphere" — who's finding a match, per card)
// ============================================================================
function battleCooldownState(int $userId): array {
    $total = (int) battle1v1Settings()['cooldown_seconds'];
    if ($userId <= 0 || $total <= 0) return ['ready' => true, 'remaining_seconds' => 0, 'total_seconds' => $total];
    $db = getDB();
    ensureBattleSchema($db);
    // Cancelled/disconnected matches have no result and must not punish either
    // participant with the normal post-battle cooldown.
    $st = $db->prepare("SELECT UNIX_TIMESTAMP(finished_at) FROM battle_matches WHERE status = 'finished' AND finished_at IS NOT NULL AND COALESCE(voided, 0) = 0 AND (player1_id = ? OR player2_id = ?) ORDER BY finished_at DESC LIMIT 1");
    $st->execute([$userId, $userId]);
    $finishedAt = (int) ($st->fetchColumn() ?: 0);
    $remaining = $finishedAt > 0 ? max(0, ($finishedAt + $total) - time()) : 0;
    return ['ready' => $remaining === 0, 'remaining_seconds' => $remaining, 'total_seconds' => $total];
}

function battleQueueJoin(int $userId, string $cardKey): array {
    $cardKey = 'battle';
    if (!battle1v1Settings()['enabled']) return ['ok' => false, 'msg' => '1v1 Quiz Battle is temporarily unavailable.'];
    $db = getDB();
    ensureBattleSchema($db);
    // A user already in an active match cannot join the queue.
    if (battleActiveMatchForUser($userId)) {
        return ['ok' => false, 'msg' => 'You are already in a match.'];
    }
    $cooldown = battleCooldownState($userId);
    if (!$cooldown['ready']) {
        return ['ok' => false, 'msg' => 'Your next battle is available after the cooldown.', 'cooldown' => $cooldown];
    }
    $db->prepare("INSERT INTO battle_queue (user_id, card_key, joined_at, last_seen) VALUES (?, ?, NOW(), NOW())
                  ON DUPLICATE KEY UPDATE card_key = VALUES(card_key), last_seen = NOW()")
       ->execute([$userId, $cardKey]);
    return ['ok' => true];
}

function battleQueueLeave(int $userId): void {
    try {
        $db = getDB();
        ensureBattleSchema($db);
        $db->prepare("DELETE FROM battle_queue WHERE user_id = ?")->execute([$userId]);
    } catch (Throwable $e) {}
}

function battleQueueHeartbeat(int $userId, string $cardKey): void {
    try {
        $db = getDB();
        ensureBattleSchema($db);
        $db->prepare("UPDATE battle_queue SET last_seen = NOW() WHERE user_id = ? AND card_key = 'battle'")->execute([$userId]);
    } catch (Throwable $e) {}
}

// Counts of users currently finding a match, per card (for the 4 lobby-picker cards).
function battleQueueCounts(): array {
    $db = getDB();
    ensureBattleSchema($db);
    $staleSec = battle1v1Settings()['queue_stale_sec'];
    battleQueuePurgeStale($db, $staleSec);
    $rows = $db->query("SELECT card_key, COUNT(*) AS c FROM battle_queue GROUP BY card_key")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
    $out = [];
    foreach (array_keys(battleCards()) as $key) $out[$key] = (int) ($rows[$key] ?? 0);
    return $out;
}

function battleQueuePurgeStale(PDO $db, int $staleSec): void {
    try {
        $db->prepare("DELETE FROM battle_queue WHERE last_seen < NOW() - INTERVAL ? SECOND")->execute([$staleSec]);
    } catch (Throwable $e) {}
}

// The floating "atmosphere" list — other users currently finding a match on
// THIS card (excludes self). Capped for a readable visual.
function battleAtmosphereUsers(int $selfId, string $cardKey): array {
    $db = getDB();
    ensureBattleSchema($db);
    $staleSec = battle1v1Settings()['queue_stale_sec'];
    battleQueuePurgeStale($db, $staleSec);
    $st = $db->prepare("
        SELECT u.id, u.username, u.avatar
        FROM battle_queue q
        JOIN users u ON u.id = q.user_id
        WHERE q.card_key = ? AND q.user_id != ?
        ORDER BY q.joined_at ASC
        LIMIT 24
    ");
    $st->execute([$cardKey, $selfId]);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
        $out[] = [
            'id' => (int) $r['id'],
            'username' => (string) $r['username'],
            'avatar' => waizNormalizeAvatarForClient($r['avatar'] ?? 'default'),
        ];
    }
    return $out;
}

// ============================================================================
//  INVITES (atmosphere tap OR friend invite)
// ============================================================================
function battleInviteSend(int $fromId, int $toId, string $cardKey): array {
    if ($fromId <= 0 || $toId <= 0 || $fromId === $toId) return ['ok' => false, 'msg' => 'Invalid target.'];
    $cardKey = 'battle';
    if (!battle1v1Settings()['enabled']) return ['ok' => false, 'msg' => '1v1 Quiz Battle is temporarily unavailable.'];
    $db = getDB();
    ensureBattleSchema($db);
    if (battleActiveMatchForUser($fromId)) return ['ok' => false, 'msg' => 'You are already in a match.'];
    if (battleActiveMatchForUser($toId)) return ['ok' => false, 'msg' => 'That player is already in a match.'];
    $fromCooldown = battleCooldownState($fromId);
    if (!$fromCooldown['ready']) return ['ok' => false, 'msg' => 'Your next battle is available after the cooldown.', 'cooldown' => $fromCooldown];
    $toCooldown = battleCooldownState($toId);
    if (!$toCooldown['ready']) return ['ok' => false, 'msg' => 'That player is still on a battle cooldown.'];
    $target = getUserById($toId);
    if (!$target || ($target['status'] ?? '') === 'suspended') return ['ok' => false, 'msg' => 'Player not found.'];

    // Only one pending invite per (from,to) pair at a time — refresh instead of stacking.
    $existing = $db->prepare("SELECT id FROM battle_invites WHERE from_user_id = ? AND to_user_id = ? AND status = 'pending' LIMIT 1");
    $existing->execute([$fromId, $toId]);
    if ($eid = (int) ($existing->fetchColumn() ?: 0)) {
        $db->prepare("UPDATE battle_invites SET card_key = ?, created_at = NOW() WHERE id = ?")->execute([$cardKey, $eid]);
        return ['ok' => true, 'msg' => 'Invite sent.'];
    }
    $db->prepare("INSERT INTO battle_invites (from_user_id, to_user_id, card_key, status, created_at) VALUES (?, ?, ?, 'pending', NOW())")
       ->execute([$fromId, $toId, $cardKey]);
    return ['ok' => true, 'msg' => 'Invite sent.'];
}

// Invites waiting for ME to respond to (drives the "X wants to match with you" popup).
function battleInvitesIncoming(int $selfId): array {
    $db = getDB();
    ensureBattleSchema($db);
    battleInvitesPurgeStale($db);
    $st = $db->prepare("
        SELECT bi.id, bi.from_user_id, bi.card_key, bi.created_at, u.username, u.avatar
        FROM battle_invites bi
        JOIN users u ON u.id = bi.from_user_id
        WHERE bi.to_user_id = ? AND bi.status = 'pending'
        ORDER BY bi.created_at DESC
        LIMIT 5
    ");
    $st->execute([$selfId]);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
        $card = battleResolveCard((string) $r['card_key']);
        $out[] = [
            'invite_id' => (int) $r['id'],
            'from_user_id' => (int) $r['from_user_id'],
            'username' => (string) $r['username'],
            'avatar' => waizNormalizeAvatarForClient($r['avatar'] ?? 'default'),
            'card_key' => (string) $r['card_key'],
            'card_label' => $card['label'] ?? $r['card_key'],
            'reward' => $card['battle_reward'] ?? 0,
        ];
    }
    return $out;
}

function battleInvitesPurgeStale(PDO $db): void {
    try {
        $db->prepare("UPDATE battle_invites SET status = 'expired' WHERE status = 'pending' AND created_at < NOW() - INTERVAL 45 SECOND")->execute();
    } catch (Throwable $e) {}
}

// Sender polls this to know if their sent invite was accepted (→ match_id) or declined.
function battleInviteStatus(int $inviteId, int $selfId): array {
    $db = getDB();
    ensureBattleSchema($db);
    $st = $db->prepare("SELECT * FROM battle_invites WHERE id = ? AND from_user_id = ? LIMIT 1");
    $st->execute([$inviteId, $selfId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) return ['ok' => false, 'msg' => 'Invite not found.'];
    return ['ok' => true, 'status' => (string) $row['status'], 'match_id' => $row['match_id'] ? (int) $row['match_id'] : null];
}

function battleInviteCancel(int $inviteId, int $selfId): void {
    try {
        $db = getDB();
        ensureBattleSchema($db);
        $db->prepare("UPDATE battle_invites SET status = 'cancelled' WHERE id = ? AND from_user_id = ? AND status = 'pending'")->execute([$inviteId, $selfId]);
    } catch (Throwable $e) {}
}

function battleInviteAccept(int $inviteId, int $selfId): array {
    if (!battle1v1Settings()['enabled']) return ['ok' => false, 'msg' => '1v1 Quiz Battle is temporarily unavailable.'];
    $db = getDB();
    ensureBattleSchema($db);
    // Resolve the question set BEFORE opening the transaction — quizPickQuestionIds
    // can run DDL (ensureQuizTables), which would otherwise implicitly commit
    // this transaction mid-flight and make the final commit() throw.
    $st0 = $db->prepare("SELECT card_key FROM battle_invites WHERE id = ? AND to_user_id = ? AND status = 'pending' LIMIT 1");
    $st0->execute([$inviteId, $selfId]);
    $cardKeyPeek = (string) ($st0->fetchColumn() ?: '');
    if ($cardKeyPeek === '') {
        return ['ok' => false, 'msg' => 'This invite is no longer available.'];
    }
    $selfCooldown = battleCooldownState($selfId);
    if (!$selfCooldown['ready']) return ['ok' => false, 'msg' => 'Your next battle is available after the cooldown.', 'cooldown' => $selfCooldown];
    $questionIds = battlePickQuestionSet($selfId, $cardKeyPeek);
    try {
        $db->beginTransaction();
        $st = $db->prepare("SELECT * FROM battle_invites WHERE id = ? AND to_user_id = ? AND status = 'pending' FOR UPDATE");
        $st->execute([$inviteId, $selfId]);
        $inv = $st->fetch(PDO::FETCH_ASSOC);
        if (!$inv) {
            $db->commit();
            return ['ok' => false, 'msg' => 'This invite is no longer available.'];
        }
        $fromId = (int) $inv['from_user_id'];
        if (battleActiveMatchForUser($fromId) || battleActiveMatchForUser($selfId)) {
            $db->prepare("UPDATE battle_invites SET status = 'expired' WHERE id = ?")->execute([$inviteId]);
            $db->commit();
            return ['ok' => false, 'msg' => 'One of you is already in a match.'];
        }
        if (!battleCooldownState($fromId)['ready']) {
            $db->prepare("UPDATE battle_invites SET status = 'expired' WHERE id = ?")->execute([$inviteId]);
            $db->commit();
            return ['ok' => false, 'msg' => 'That player is still on a battle cooldown.'];
        }
        $match = battleCreateMatch($db, $fromId, $selfId, 'battle', $questionIds);
        $db->prepare("UPDATE battle_invites SET status = 'accepted', match_id = ?, responded_at = NOW() WHERE id = ?")
           ->execute([$match['id'], $inviteId]);
        // Both players leave the queue once matched.
        $db->prepare("DELETE FROM battle_queue WHERE user_id IN (?, ?)")->execute([$fromId, $selfId]);
        $db->commit();
        return ['ok' => true, 'match_id' => (int) $match['id']];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('battleInviteAccept error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => 'Could not start the match.'];
    }
}

function battleInviteDecline(int $inviteId, int $selfId): array {
    $db = getDB();
    ensureBattleSchema($db);
    $db->prepare("UPDATE battle_invites SET status = 'declined', responded_at = NOW() WHERE id = ? AND to_user_id = ? AND status = 'pending'")
       ->execute([$inviteId, $selfId]);
    return ['ok' => true];
}

// ============================================================================
//  AUTO-MATCHMAKING: two people in the same card's queue get auto-paired.
//  Called opportunistically (from the queue-status poll) — no cron needed.
// ============================================================================
function battleTryAutoMatch(int $userId, string $cardKey): ?int {
    $cardKey = 'battle';
    $db = getDB();
    ensureBattleSchema($db);
    if (battleActiveMatchForUser($userId) || !battleCooldownState($userId)['ready']) return null;
    // Resolve the question set BEFORE opening the transaction (see the comment
    // on battlePickQuestionSet / battleInviteAccept — DDL inside a txn is fatal).
    $questionIds = battlePickQuestionSet($userId, $cardKey);
    try {
        $db->beginTransaction();
        // Lock and grab the oldest OTHER waiting user on this card.
        $st = $db->prepare("SELECT user_id FROM battle_queue WHERE card_key = ? AND user_id != ? ORDER BY joined_at ASC LIMIT 1 FOR UPDATE");
        $st->execute([$cardKey, $userId]);
        $opponentId = (int) ($st->fetchColumn() ?: 0);
        if ($opponentId <= 0 || battleActiveMatchForUser($opponentId)) {
            $db->commit();
            return null;
        }
        if (!battleCooldownState($opponentId)['ready']) {
            $db->prepare("DELETE FROM battle_queue WHERE user_id = ?")->execute([$opponentId]);
            $db->commit();
            return null;
        }
        $match = battleCreateMatch($db, $userId, $opponentId, $cardKey, $questionIds);
        $db->prepare("DELETE FROM battle_queue WHERE user_id IN (?, ?)")->execute([$userId, $opponentId]);
        $db->commit();
        return (int) $match['id'];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('battleTryAutoMatch error: ' . $e->getMessage());
        return null;
    }
}

// ============================================================================
//  MATCH LIFECYCLE
// ============================================================================
function battleDisconnectGraceSeconds(): int {
    // Match screens poll every 1.4-1.5 seconds. Keep enough room for a mobile ad
    // WebView or a brief network handoff; fresh app launches are cleaned up
    // explicitly, so this is only the last-resort hard-disconnect fallback.
    return 90;
}

function battleExpireDisconnectedMatches(PDO $db, ?int $userId = null): void {
    try {
        $sql = "SELECT id FROM battle_matches
                WHERE status IN ('prep','active')
                  AND (COALESCE(p1_last_seen, created_at) < NOW() - INTERVAL ? SECOND
                    OR COALESCE(p2_last_seen, created_at) < NOW() - INTERVAL ? SECOND)";
        $args = [battleDisconnectGraceSeconds(), battleDisconnectGraceSeconds()];
        if ($userId !== null && $userId > 0) {
            $sql .= " AND (player1_id = ? OR player2_id = ?)";
            $args[] = $userId;
            $args[] = $userId;
        }
        $st = $db->prepare($sql);
        $st->execute($args);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) ?: [] as $matchId) {
            battleVoidMatch($db, (int) $matchId, 'disconnected');
        }
    } catch (Throwable $e) {
        error_log('battleExpireDisconnectedMatches error: ' . $e->getMessage());
    }
}

function battleActiveMatchForUser(int $userId): ?int {
    if ($userId <= 0) return null;
    $db = getDB();
    ensureBattleSchema($db);
    // Never advertise an abandoned row as resumable. This is the server-side
    // fallback for hard app/phone termination, where no unload request exists.
    battleExpireDisconnectedMatches($db, $userId);
    $st = $db->prepare("
        SELECT id FROM battle_matches
        WHERE (player1_id = ? OR player2_id = ?)
          AND status IN ('prep', 'active')
        ORDER BY id DESC LIMIT 1
    ");
    $st->execute([$userId, $userId]);
    $id = (int) ($st->fetchColumn() ?: 0);
    return $id > 0 ? $id : null;
}

// Picks the question set for a card — MUST be called BEFORE beginTransaction()
// (quizPickQuestionIds → ensureQuizTables can run DDL, which implicitly commits
// any open transaction in MySQL and later throws "no active transaction" on
// commit — the exact hazard quizSubmitAnswer's own warm-up comment describes).
function battlePickQuestionSet(int $p1, string $cardKey): array {
    $card = battleResolveCard($cardKey) ?: battleResolveCard('battle');
    $questionIds = quizPickQuestionIds((int) $card['questions'], waizQuizBankFor($p1, 'easy'));
    if (count($questionIds) < (int) $card['questions']) {
        // Top up from the fallback local_easy bank if the region bank is short.
        $more = quizPickQuestionIds((int) $card['questions'] - count($questionIds), 'local_easy');
        $questionIds = array_values(array_unique(array_merge($questionIds, $more)));
    }
    return array_values($questionIds);
}

// Inserts the match row. $questionIds must already be resolved (see
// battlePickQuestionSet) — this function itself is txn-safe (no DDL).
function battleCreateMatch(PDO $db, int $p1, int $p2, string $cardKey, ?array $questionIds = null): array {
    $questionIds = $questionIds ?? battlePickQuestionSet($p1, $cardKey);
    $settings = battle1v1Settings();
    $prepEnds = date('Y-m-d H:i:s', time() + (int) $settings['prep_seconds']);
    $db->prepare("
        INSERT INTO battle_matches
            (card_key, tier, player1_id, player2_id, question_ids_json, status, prep_ends_at, p1_last_seen, p2_last_seen, created_at)
        VALUES (?, 'easy', ?, ?, ?, 'prep', ?, NOW(), NOW(), NOW())
    ")->execute([$cardKey, $p1, $p2, json_encode($questionIds), $prepEnds]);
    $matchId = (int) $db->lastInsertId();
    return ['id' => $matchId];
}

// Full match state for one player's screen — auto-transitions prep→active→finished.
function battleMatchState(int $matchId, int $selfId): array {
    $db = getDB();
    ensureBattleSchema($db);
    $st = $db->prepare("SELECT * FROM battle_matches WHERE id = ? LIMIT 1");
    $st->execute([$matchId]);
    $m = $st->fetch(PDO::FETCH_ASSOC);
    if (!$m) return ['ok' => false, 'msg' => 'Match not found.'];
    if ((int) $m['player1_id'] !== $selfId && (int) $m['player2_id'] !== $selfId) {
        return ['ok' => false, 'msg' => 'Not your match.'];
    }

    $isP1 = (int) $m['player1_id'] === $selfId;
    $opponentId = $isP1 ? (int) $m['player2_id'] : (int) $m['player1_id'];

    // A state poll is the authoritative presence heartbeat. Refresh the caller
    // first, then void the match if the other participant disappeared.
    if (in_array((string) $m['status'], ['prep', 'active'], true)) {
        $seenCol = $isP1 ? 'p1_last_seen' : 'p2_last_seen';
        $db->prepare("UPDATE battle_matches SET {$seenCol} = NOW() WHERE id = ? AND status IN ('prep','active')")
           ->execute([$matchId]);
        battleExpireDisconnectedMatches($db, $selfId);
        $st->execute([$matchId]);
        $m = $st->fetch(PDO::FETCH_ASSOC) ?: $m;
    }

    // Auto-advance prep → active once the timer elapses.
    if ($m['status'] === 'prep' && strtotime((string) $m['prep_ends_at']) <= time()) {
        $db->prepare("UPDATE battle_matches SET status = 'active', started_at = NOW() WHERE id = ? AND status = 'prep'")->execute([$matchId]);
        battleChatPurge($db, $matchId); // storage hygiene — chat is prep-only
        $m['status'] = 'active';
    }

    // If either side has left for too long, auto-finish (the one who stayed wins).
    if ($m['status'] === 'active') {
        battleMaybeAutoFinishOnAbandon($db, $m);
        $st->execute([$matchId]);
        $m = $st->fetch(PDO::FETCH_ASSOC) ?: $m;
    }

    $opponent = getUserById($opponentId);
    $card = battleResolveCard((string) $m['card_key']);
    $questionIds = json_decode((string) $m['question_ids_json'], true) ?: [];
    $total = count($questionIds);

    $myIndex = $isP1 ? (int) $m['p1_index'] : (int) $m['p2_index'];
    $oppIndex = $isP1 ? (int) $m['p2_index'] : (int) $m['p1_index'];
    $myCorrect = $isP1 ? (int) $m['p1_correct'] : (int) $m['p2_correct'];
    $oppCorrect = $isP1 ? (int) $m['p2_correct'] : (int) $m['p1_correct'];
    $myFrozenUntil = $isP1 ? $m['p1_frozen_until'] : $m['p2_frozen_until'];
    $myFreezeAvail = $isP1 ? (int) $m['p1_freeze_available'] : (int) $m['p2_freeze_available'];
    $myStreak = $isP1 ? (int) $m['p1_streak'] : (int) $m['p2_streak'];
    $mySinceAd = $isP1 ? (int) $m['p1_since_ad'] : (int) $m['p2_since_ad'];
    $bSettings = battle1v1Settings();
    $adsEvery = (int) $bSettings['ads_every'];

    // ---- Marathon progress -------------------------------------------------
    // A 200-question match is 20–33 minutes long. Without landmarks the player
    // has no idea whether they are near the end, which is the single biggest
    // reason someone abandons a long match. The server computes these (never the
    // client) so both sides always agree on how far along the match is.
    $checkEvery = (int) $bSettings['checkpoint_every'];
    $checkTotal = ($checkEvery > 0 && $total > 0) ? (int) floor($total / $checkEvery) : 0;
    $checkDone  = $checkEvery > 0 ? (int) floor($myIndex / $checkEvery) : 0;
    $oppCheckDone = $checkEvery > 0 ? (int) floor($oppIndex / $checkEvery) : 0;
    $progress = [
        'percent'            => $total > 0 ? (int) floor($myIndex / $total * 100) : 0,
        'opponent_percent'   => $total > 0 ? (int) floor($oppIndex / $total * 100) : 0,
        'remaining'          => max(0, $total - $myIndex),
        'checkpoint_every'   => $checkEvery,
        'checkpoints_total'  => $checkTotal,
        'checkpoints_done'   => min($checkTotal, $checkDone),
        'opponent_checkpoints_done' => min($checkTotal, $oppCheckDone),
        // Questions left until the next landmark — this is the number the UI
        // shows as "12 to next checkpoint", the thing that keeps a player going.
        'to_next_checkpoint' => ($checkEvery > 0 && $myIndex < $total)
            ? max(1, $checkEvery - ($myIndex % $checkEvery)) : 0,
        // True on exactly the answer that crossed a landmark, so the client can
        // fire the checkpoint animation once and not on every poll.
        'at_checkpoint'      => $checkEvery > 0 && $myIndex > 0 && $myIndex % $checkEvery === 0 && $myIndex < $total,
        // Who is physically ahead in the question list (not who has more
        // correct) — the "lead" chip during a long match.
        'lead'               => $myIndex === $oppIndex ? 'even' : ($myIndex > $oppIndex ? 'me' : 'opponent'),
    ];

    $out = [
        'ok' => true,
        'match_id' => $matchId,
        'status' => (string) $m['status'],
        'card_key' => (string) $m['card_key'],
        'card_label' => $card['label'] ?? '',
        'total_questions' => $total,
        'prep_seconds_left' => max(0, strtotime((string) $m['prep_ends_at']) - time()),
        'time_per_question' => battle1v1Settings()['time_per_question'],
        'my_index' => $myIndex,
        'opponent_index' => $oppIndex,
        'my_correct' => $myCorrect,
        'opponent_correct' => $oppCorrect,
        'my_frozen_seconds' => ($myFrozenUntil && strtotime($myFrozenUntil) > time()) ? (strtotime($myFrozenUntil) - time()) : 0,
        'my_freeze_available' => $myFreezeAvail === 1,
        'my_streak' => $myStreak,
        'answers_since_ad' => $mySinceAd,
        'ads_every' => $adsEvery,
        // At the per-player daily ad limit the beat is skipped, not blocked.
        'answer_ad_due' => $adsEvery > 0 && $mySinceAd >= $adsEvery && waizLearnifyAdDayLimit($selfId) === null,
        'freeze_streak_needed' => $bSettings['freeze_streak_needed'],
        'progress' => $progress,
        'opponent' => $opponent ? [
            'id' => $opponentId,
            'username' => (string) $opponent['username'],
            'avatar' => waizNormalizeAvatarForClient($opponent['avatar'] ?? 'default'),
        ] : null,
    ];

    if ($m['status'] === 'active' && $myIndex < $total) {
        $q = quizGetQuestionById((int) $questionIds[$myIndex]);
        if ($q) $out['question'] = quizClientQuestion($q, $myIndex + 1, $total, $selfId);
    }

    if ($m['status'] === 'finished') {
        if ((int) ($m['voided'] ?? 0) === 1) {
            $out['result'] = 'voided';
            $out['void_reason'] = (string) ($m['void_reason'] ?? 'inactivity');
            $out['reward_points'] = 0;
            $out['final_my_correct'] = $myCorrect;
            $out['final_opponent_correct'] = $oppCorrect;
            return $out;
        }
        $out['winner_id'] = $m['winner_id'] ? (int) $m['winner_id'] : null;
        $out['is_tie'] = (int) $m['is_tie'] === 1;
        $out['result'] = $out['is_tie'] ? 'tie' : (((int) $m['winner_id'] === $selfId) ? 'win' : 'loss');
        $out['reward_points'] = (int) $m['reward_points'];
        // The exact reward THIS player received (points/WC/xp/tickets), so the
        // result screen can show every reward, not just points.
        $ocKey = $out['is_tie'] ? 'tie' : ($out['result'] === 'win' ? 'win' : 'lose');
        $out['reward_bundle'] = $card['reward_' . $ocKey] ?? ['points' => 0, 'wc' => 0, 'xp' => 0, 'tickets' => 0];
        $out['final_my_correct'] = $myCorrect;
        $out['final_opponent_correct'] = $oppCorrect;
    }

    return $out;
}

function battleMaybeAutoFinishOnAbandon(PDO $db, array $m): void {
    // If EITHER player leaves/bypasses during the live match, the whole match is
    // VOIDED — no winner, no loser, no reward, no stat change. Quitting must
    // never hand the other side a free win (that would be a farming vector and
    // isn't what "one of us quit" should mean).
    $p1Left = (int) $m['p1_left'] === 1;
    $p2Left = (int) $m['p2_left'] === 1;
    if (!$p1Left && !$p2Left) return;
    battleVoidMatch($db, (int) $m['id'], 'left');
}

function battleMarkLeft(int $matchId, int $userId): void {
    try {
        $db = getDB();
        ensureBattleSchema($db);
        $st = $db->prepare("SELECT player1_id, player2_id, status FROM battle_matches WHERE id = ? LIMIT 1");
        $st->execute([$matchId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) return;
        if ((int) $row['player1_id'] !== $userId && (int) $row['player2_id'] !== $userId) return;
        // Leaving during the LIVE match voids it immediately (no win/lose) — same
        // as an abandon detected by polling, but instant so the opponent's next
        // poll shows the void without waiting for the heartbeat grace window.
        if ((string) $row['status'] === 'active' || (string) $row['status'] === 'prep') {
            battleVoidMatch($db, $matchId, 'left');
            return;
        }
        $col = ((int) $row['player1_id'] === $userId) ? 'p1_left' : 'p2_left';
        $db->prepare("UPDATE battle_matches SET {$col} = 1 WHERE id = ? AND status IN ('prep','active')")->execute([$matchId]);
    } catch (Throwable $e) {}
}

// Cancel a match the user is in while it is still in PREP (the 60s window).
// Voids it so both sides drop cleanly back to the hub — no win/lose.
function battleCancelPrep(int $matchId, int $userId): array {
    try {
        $db = getDB();
        ensureBattleSchema($db);
        $st = $db->prepare("SELECT player1_id, player2_id, status FROM battle_matches WHERE id = ? LIMIT 1");
        $st->execute([$matchId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) return ['ok' => true];
        if ((int) $row['player1_id'] !== $userId && (int) $row['player2_id'] !== $userId) return ['ok' => false, 'msg' => 'Not your match.'];
        if (in_array((string) $row['status'], ['prep', 'active'], true)) {
            battleVoidMatch($db, $matchId, 'cancelled');
        }
        return ['ok' => true];
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'Could not cancel.'];
    }
}

// Player submits an answer (or a timeout/skip) for their CURRENT question.
function battleSubmitAnswer(int $userId, int $matchId, string $answer, bool $timedOut, string $adToken = '', string $adProofRaw = ''): array {
    $db = getDB();
    ensureBattleSchema($db);
    ensureMonetagAppSchema($db);
    $settings = battle1v1Settings();

    $st = $db->prepare("SELECT * FROM battle_matches WHERE id = ? LIMIT 1");
    $st->execute([$matchId]);
    $m = $st->fetch(PDO::FETCH_ASSOC);
    if (!$m) return ['ok' => false, 'msg' => 'Match not found.'];
    if ((int) $m['player1_id'] !== $userId && (int) $m['player2_id'] !== $userId) return ['ok' => false, 'msg' => 'Not your match.'];
    if ((string) $m['status'] !== 'active') return ['ok' => false, 'msg' => 'Match is not active.'];

    $isP1 = (int) $m['player1_id'] === $userId;
    $indexCol = $isP1 ? 'p1_index' : 'p2_index';
    $correctCol = $isP1 ? 'p1_correct' : 'p2_correct';
    $sinceAdCol = $isP1 ? 'p1_since_ad' : 'p2_since_ad';
    $freezeAvailCol = $isP1 ? 'p1_freeze_available' : 'p2_freeze_available';
    $streakCol = $isP1 ? 'p1_streak' : 'p2_streak';
    $frozenUntilCol = $isP1 ? 'p1_frozen_until' : 'p2_frozen_until';

    $questionIds = json_decode((string) $m['question_ids_json'], true) ?: [];
    $total = count($questionIds);
    $myIndex = (int) $m[$indexCol];
    if ($myIndex >= $total) return ['ok' => false, 'msg' => 'You already finished your questions.'];

    // Determine inactivity before the ad gate. A timeout/blank must always reach
    // the AFK counter; requiring an ad from an inactive player would leave the
    // question frozen forever and prevent the match from being voided.
    $isNonAnswer = $timedOut || trim($answer) === '';

    // Ad gate: every N questions ANSWERED (correct or not — battles pay no
    // per-question reward, so the gate is purely a pacing/monetization beat,
    // distinct from the solo quiz's "every N correct" gate).
    $adsEvery = (int) $settings['ads_every'];
    $sinceAd = (int) $m[$sinceAdCol];
    if (!$isNonAnswer && $adsEvery > 0) {
        // At the daily ad limit no new ad is asked for; an ad already watched still counts.
        if ($sinceAd >= $adsEvery && ($adToken !== '' || waizLearnifyAdDayLimit($userId) === null)) {
            if (!monetagConsumePendingClaim($userId, 'battle_answer', $adToken, $adProofRaw)) {
                if ($adToken !== '' && ($blocked = monetagBlockedAdResponse())) return $blocked;
                return [
                    'ok' => false, 'ads_required' => true,
                    'msg' => 'Watch a short ad to continue the battle.',
                ] + waizIssueAdClaim($userId, 'battle_answer');
            }
            $sinceAd = 0;
        }
    }

    $q = quizGetQuestionById((int) $questionIds[$myIndex]);
    $isCorrect = false;
    // A "non-answer" = timed out OR a blank submission (e.g. empty identification
    // text). Consecutive non-answers accrue toward the AFK limit; any real
    // submission resets the counter.
    if (!$isNonAnswer && $q) {
        if ($q['type'] === 'multiple_choice') {
            $sh = quizShuffleChoices($q['choices'] ?? [], $userId, (int) $q['id']);
            $origLetter = $sh['display_to_orig'][strtoupper(trim($answer))] ?? null;
            $isCorrect = $origLetter !== null && strtoupper($origLetter) === strtoupper(trim((string) $q['answer']));
        } else {
            $isCorrect = quizNormalizeAnswer($answer) === quizNormalizeAnswer((string) ($q['answer_text'] ?? $q['answer'] ?? ''));
        }
    }

    $afkCol = $isP1 ? 'p1_afk' : 'p2_afk';
    $newAfk = $isNonAnswer ? ((int) ($m[$afkCol] ?? 0) + 1) : 0;
    $afkLimit = battleAfkLimit();

    $newStreak = $isCorrect ? ((int) $m[$streakCol] + 1) : 0;
    $freezeNeeded = (int) $settings['freeze_streak_needed'];
    $earnedFreeze = $settings['freeze_enabled'] && $newStreak > 0 && $newStreak % $freezeNeeded === 0;

    $sets = [
        "$indexCol = $indexCol + 1",
        "$correctCol = $correctCol + " . ($isCorrect ? 1 : 0),
        "$sinceAdCol = " . ($adsEvery > 0 ? (($sinceAd ?? 0) + 1) : 0),
        "$streakCol = ?",
        "$afkCol = ?",
    ];
    $params = [$newStreak, $newAfk];
    if ($earnedFreeze) { $sets[] = "$freezeAvailCol = 1"; }
    $advance = $db->prepare("UPDATE battle_matches SET " . implode(', ', $sets) . "
                             WHERE id = ? AND {$indexCol} = ? AND status = 'active'");
    $advance->execute(array_merge($params, [$matchId, $myIndex]));
    if ($advance->rowCount() !== 1) {
        return ['ok' => false, 'already_processed' => true, 'msg' => 'This question was already processed.'];
    }

    // AFK void: this player went silent for too many questions in a row. The
    // match is voided for BOTH — no reward, no win/loss — killing the incentive
    // to farm friend matches by having one side stand idle.
    if ($newAfk >= $afkLimit) {
        battleVoidMatch($db, $matchId, 'afk');
        return ['ok' => true, 'correct' => false, 'earned_freeze' => false, 'streak' => 0, 'voided' => true, 'msg' => 'Match voided — inactivity detected.'];
    }

    // Last question for this player? Check if BOTH are done → finish the match.
    if ($myIndex + 1 >= $total) {
        $st2 = $db->prepare("SELECT * FROM battle_matches WHERE id = ? LIMIT 1");
        $st2->execute([$matchId]);
        $fresh = $st2->fetch(PDO::FETCH_ASSOC);
        $p1Done = (int) $fresh['p1_index'] >= $total;
        $p2Done = (int) $fresh['p2_index'] >= $total;
        if ($p1Done && $p2Done) {
            battleFinishFromRow($db, $fresh);
        }
    }

    return ['ok' => true, 'correct' => $isCorrect, 'earned_freeze' => $earnedFreeze, 'streak' => $newStreak];
}

// Void a match with no payout and no stat change — used for AFK/inactivity.
function battleVoidMatch(PDO $db, int $matchId, string $reason): void {
    $own = !$db->inTransaction();
    if ($own) $db->beginTransaction();
    try {
        $st = $db->prepare("SELECT id FROM battle_matches WHERE id = ? AND status != 'finished' FOR UPDATE");
        $st->execute([$matchId]);
        if (!$st->fetchColumn()) { if ($own) $db->commit(); return; }
        $db->prepare("UPDATE battle_matches SET status = 'finished', finished_at = NOW(), voided = 1, void_reason = ?, payout_done = 1 WHERE id = ?")
           ->execute([mb_substr($reason, 0, 60), $matchId]);
        battleChatPurge($db, $matchId);
        if ($own) $db->commit();
    } catch (Throwable $e) {
        if ($own && $db->inTransaction()) $db->rollBack();
        error_log('battleVoidMatch error: ' . $e->getMessage());
    }
}

function battleFinishFromRow(PDO $db, array $m): void {
    $p1c = (int) $m['p1_correct'];
    $p2c = (int) $m['p2_correct'];
    if ($p1c === $p2c) {
        battleFinishMatch($db, (int) $m['id'], null, true);
    } else {
        $winner = $p1c > $p2c ? (int) $m['player1_id'] : (int) $m['player2_id'];
        battleFinishMatch($db, (int) $m['id'], $winner, false);
    }
}

// Credit one outcome's full reward bundle (points, WC, xp, easy tickets) to a
// user, writing a points_history row for the points portion.
function battleGrantReward(PDO $db, int $uid, array $r, string $label): void {
    $pts = (int) ($r['points'] ?? 0);
    $wc  = (float) ($r['wc'] ?? 0);
    $xp  = (int) ($r['xp'] ?? 0);
    $tk  = (int) ($r['tickets'] ?? 0);
    // Waiz Cash v2: busy-day rate + daily cap (no-op until the dashboard's fresh start).
    if ($wc > 0 && function_exists('lwcEarn')) $wc = lwcEarn($db, $uid, $wc, $label)['wc'];
    if ($pts !== 0 || $wc != 0 || $xp !== 0) {
        $db->prepare("UPDATE users SET points = points + ?, waiz_cash = waiz_cash + ?, xp = xp + ? WHERE id = ?")
           ->execute([$pts, $wc, $xp, $uid]);
    }
    if ($pts !== 0) {
        insertPointsHistory($db, ['user_id' => $uid, 'source' => $label, 'points' => $pts, 'status' => 'success', 'created_at' => date('Y-m-d H:i:s')]);
    }
    if ($wc > 0 && function_exists('insertWaizCashTransaction')) {
        try { insertWaizCashTransaction($db, $uid, $wc, 'earn', $label); } catch (Throwable $e) {}
    }
    $tk = 0; // Easy Tickets retired
    if ($tk > 0 && function_exists('grantEasyTickets')) {
        try { grantEasyTickets($uid, $tk, $label); } catch (Throwable $e) {}
    }
}

function battleFinishMatch(PDO $db, int $matchId, ?int $winnerId, bool $isTie): void {
    // Warm up lazily-created reward tables BEFORE we open a transaction. MySQL
    // implicitly commits on DDL, so an ensure*Table() fired mid-settlement would
    // end our transaction. Pre-touching them here keeps things clean. The
    // settlement is idempotent regardless (status != 'finished' FOR UPDATE +
    // payout_done), so even if a first-call schema repair still auto-commits, a
    // match can never pay out twice.
    if (function_exists('ensureEasyTicketTable')) { try { ensureEasyTicketTable($db); } catch (Throwable $e) {} }
    if (function_exists('ensureWaizCashTables')) { try { ensureWaizCashTables($db); } catch (Throwable $e) {} }
    $st = $db->prepare("SELECT * FROM battle_matches WHERE id = ? AND status != 'finished' FOR UPDATE");
    $own = !$db->inTransaction();
    if ($own) $db->beginTransaction();
    try {
        $st->execute([$matchId]);
        $m = $st->fetch(PDO::FETCH_ASSOC);
        if (!$m) { if ($own) $db->commit(); return; }
        $card = battleResolveCard((string) $m['card_key']);
        $winR  = $card['reward_win']  ?? ['points' => 0, 'wc' => 0, 'xp' => 0, 'tickets' => 0];
        $loseR = $card['reward_lose'] ?? ['points' => 0, 'wc' => 0, 'xp' => 0, 'tickets' => 0];
        $tieR  = $card['reward_tie']  ?? ['points' => 0, 'wc' => 0, 'xp' => 0, 'tickets' => 0];
        $p1 = (int) $m['player1_id'];
        $p2 = (int) $m['player2_id'];

        $db->prepare("UPDATE battle_matches SET status = 'finished', finished_at = NOW(), winner_id = ?, is_tie = ?, reward_points = ?, payout_done = 1 WHERE id = ?")
           ->execute([$winnerId, $isTie ? 1 : 0, (int) ($winR['points'] ?? 0), $matchId]);

        if ($isTie) {
            foreach ([$p1, $p2] as $uid) {
                battleGrantReward($db, $uid, $tieR, 'Quiz Battle (tie)');
                battleRecordResult($db, $uid, 'tie');
            }
        } else {
            $loserId = ($winnerId === $p1) ? $p2 : $p1;
            battleGrantReward($db, $winnerId, $winR, 'Quiz Battle (win)');
            battleGrantReward($db, $loserId, $loseR, 'Quiz Battle (loss)');
            battleRecordResult($db, $winnerId, 'win');
            battleRecordResult($db, $loserId, 'loss');
        }
        battleChatPurge($db, $matchId);
        if ($own) $db->commit();
    } catch (Throwable $e) {
        if ($own && $db->inTransaction()) $db->rollBack();
        error_log('battleFinishMatch error: ' . $e->getMessage());
    }
}

// Player uses their earned Freeze on the opponent.
function battleUseFreeze(int $userId, int $matchId): array {
    $db = getDB();
    ensureBattleSchema($db);
    $settings = battle1v1Settings();
    if (empty($settings['freeze_enabled'])) return ['ok' => false, 'msg' => 'Freeze is disabled.'];
    try {
        $db->beginTransaction();
        $st = $db->prepare("SELECT * FROM battle_matches WHERE id = ? FOR UPDATE");
        $st->execute([$matchId]);
        $m = $st->fetch(PDO::FETCH_ASSOC);
        if (!$m || (string) $m['status'] !== 'active') { $db->rollBack(); return ['ok' => false, 'msg' => 'Match is not active.']; }
        $isP1 = (int) $m['player1_id'] === $userId;
        if ((int) $m['player1_id'] !== $userId && (int) $m['player2_id'] !== $userId) { $db->rollBack(); return ['ok' => false, 'msg' => 'Not your match.']; }
        $myAvailCol = $isP1 ? 'p1_freeze_available' : 'p2_freeze_available';
        if ((int) $m[$myAvailCol] !== 1) { $db->rollBack(); return ['ok' => false, 'msg' => 'No Freeze available.']; }
        $oppFrozenCol = $isP1 ? 'p2_frozen_until' : 'p1_frozen_until';
        $frozenUntil = date('Y-m-d H:i:s', time() + (int) $settings['freeze_duration_sec']);
        $db->prepare("UPDATE battle_matches SET $myAvailCol = 0, $oppFrozenCol = ? WHERE id = ?")->execute([$frozenUntil, $matchId]);
        $db->commit();
        return ['ok' => true, 'msg' => 'Freeze activated!'];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        return ['ok' => false, 'msg' => 'Could not use Freeze.'];
    }
}

// Watch-ad "+N seconds" — mirrors quiz.php's per-question time-bonus button.
function battleAddTimeWithAd(int $userId, int $matchId, string $adToken, string $adProofRaw = ''): array {
    $settings = battle1v1Settings();
    if (empty($settings['ad_time_bonus_enabled'])) return ['ok' => false, 'msg' => 'Not available.'];
    if (!monetagConsumePendingClaim($userId, 'battle_add_time', $adToken, $adProofRaw)) {
        if ($adToken !== '' && ($blocked = monetagBlockedAdResponse())) return $blocked;
        return ['ok' => false, 'ads_required' => true]
            + waizIssueAdClaim($userId, 'battle_add_time')
            + ['msg' => 'Watch an ad to add time.'];
    }
    return ['ok' => true, 'seconds' => (int) $settings['ad_time_bonus_sec']];
}

// ============================================================================
//  PRE-MATCH CHAT (60s window only — purged the moment prep ends)
// ============================================================================
function battleChatSend(int $userId, int $matchId, string $message): array {
    $message = trim($message);
    if ($message === '') return ['ok' => false, 'msg' => 'Message is empty.'];
    if (mb_strlen($message) > 300) $message = mb_substr($message, 0, 300);
    $db = getDB();
    ensureBattleSchema($db);
    $st = $db->prepare("SELECT player1_id, player2_id, status FROM battle_matches WHERE id = ? LIMIT 1");
    $st->execute([$matchId]);
    $m = $st->fetch(PDO::FETCH_ASSOC);
    if (!$m) return ['ok' => false, 'msg' => 'Match not found.'];
    if ((int) $m['player1_id'] !== $userId && (int) $m['player2_id'] !== $userId) return ['ok' => false, 'msg' => 'Not your match.'];
    if ((string) $m['status'] !== 'prep') return ['ok' => false, 'msg' => 'Chat is only available before the match starts.'];
    $db->prepare("INSERT INTO battle_chat_messages (match_id, sender_id, message, created_at) VALUES (?, ?, ?, NOW())")
       ->execute([$matchId, $userId, $message]);
    return ['ok' => true];
}

function battleChatMessages(int $matchId, int $userId): array {
    $db = getDB();
    ensureBattleSchema($db);
    $st = $db->prepare("SELECT player1_id, player2_id FROM battle_matches WHERE id = ? LIMIT 1");
    $st->execute([$matchId]);
    $m = $st->fetch(PDO::FETCH_ASSOC);
    if (!$m || ((int) $m['player1_id'] !== $userId && (int) $m['player2_id'] !== $userId)) return [];
    $st2 = $db->prepare("SELECT sender_id, message, created_at FROM battle_chat_messages WHERE match_id = ? ORDER BY id ASC LIMIT 100");
    $st2->execute([$matchId]);
    $out = [];
    foreach ($st2->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
        $out[] = ['sender_id' => (int) $r['sender_id'], 'message' => (string) $r['message'], 'created_at' => (string) $r['created_at']];
    }
    return $out;
}

// Hard-deletes chat rows for a match — called the instant prep ends (storage hygiene).
function battleChatPurge(PDO $db, int $matchId): void {
    try {
        $db->prepare("DELETE FROM battle_chat_messages WHERE match_id = ?")->execute([$matchId]);
    } catch (Throwable $e) {}
}

// Periodic sweep (called opportunistically) — purge chat for any match whose
// prep window has already elapsed, in case battleMatchState() wasn't polled
// by either player exactly at the boundary.
function battleChatSweepExpired(): void {
    try {
        $db = getDB();
        ensureBattleSchema($db);
        $ids = $db->query("SELECT id FROM battle_matches WHERE status = 'prep' AND prep_ends_at < NOW()")->fetchAll(PDO::FETCH_COLUMN) ?: [];
        foreach ($ids as $id) battleChatPurge($db, (int) $id);
    } catch (Throwable $e) {}
}
