<?php
declare(strict_types=1);
require_once __DIR__ . '/ad-management.php';

/* Learnify's AdsGram Task blocks. The official <adsgram-task> component reports completion with its `reward` event;
   the signed-in app posts that event to the one-use claim endpoint. AdsGram's optional Reward URL is also supported.
     task-56836 — the single displayed Task block, +50 Points, up to 5 a day, 120 s apart.
     Bonus and Daily Mission share it: AdsGram supports one Task block per app.
     task-55914 — callback-only once-per-account block, retained for previously armed visits; no second card is mounted.
   AdsGram sends no completion ID, so every payment consumes one task "armed" when its card was shown: a callback
   retry or a replayed URL can never pay twice. */
const WAIZ_LEARNIFY_TASK_BLOCK = 'task-56836';
const WAIZ_LEARNIFY_TASK_POINTS = 50;
const WAIZ_LEARNIFY_TASKS = [
    'task-55914' => ['points' => 50, 'mode' => 'once', 'place' => 'Callback only (previously armed)'],
    'task-56836' => ['points' => 50, 'mode' => 'daily', 'daily' => 5, 'gap' => 120, 'place' => 'Bonus and Daily Mission'],
];

/** Cooldowns belong to the individual task entry point; daily totals remain shared. */
function waizLearnifyTaskScope(string $scope): string
{
    return in_array($scope, ['bonus', 'daily_mission', 'cash_task', 'bonus_bubble', 'conversion_hold'], true) ? $scope : 'bonus';
}

function waizAdsgramTaskBlock(string $block): string
{
    return isset(WAIZ_LEARNIFY_TASKS[$block]) ? $block : WAIZ_LEARNIFY_TASK_BLOCK;
}

function waizAdsgramTaskSecret(string $block = WAIZ_LEARNIFY_TASK_BLOCK): string
{
    $secret = (string) (waizAdSettings('learnify')['adsgram_secret'] ?? '');
    return strlen($secret) >= 32 ? hash_hmac('sha256', 'learnify:task:' . waizAdsgramTaskBlock($block), $secret) : '';
}

/** Display this URL only in the authenticated operator dashboard. */
function waizAdsgramTaskRewardUrl(string $block = WAIZ_LEARNIFY_TASK_BLOCK): string
{
    $block = waizAdsgramTaskBlock($block);
    $secret = waizAdsgramTaskSecret($block);
    return $secret === '' ? '' : waizAdPublicOrigin() . '/learnify/adsgram_task_reward.php?userid=[userId]&block_id='
        . $block . '&secret=' . $secret;
}

function waizEnsureAdsgramTasks(PDO $db): void
{
    static $ready = [];
    if (isset($ready[spl_object_id($db)]) || $db->inTransaction()) return;
    waizLearnifyPointsHoldEnsure($db);
    $db->exec("CREATE TABLE IF NOT EXISTS adsgram_task_rewards (
        user_id BIGINT UNSIGNED NOT NULL, block_id VARCHAR(32) NOT NULL,
        armed_at DATETIME NOT NULL, credited_at DATETIME NULL,
        points INT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (user_id, block_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Daily blocks: one row per armed task (2026-10-31).
    $db->exec("CREATE TABLE IF NOT EXISTS adsgram_task_log (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id BIGINT UNSIGNED NOT NULL, block_id VARCHAR(32) NOT NULL, task_scope VARCHAR(32) NOT NULL DEFAULT 'bonus', day DATE NOT NULL,
        armed_at DATETIME NOT NULL, credited_at DATETIME NULL, points INT UNSIGNED NOT NULL DEFAULT 0,
        KEY idx_adsgram_task_log (user_id, block_id, day), KEY idx_adsgram_task_open (user_id, block_id, credited_at),
        KEY idx_adsgram_task_scope (user_id, block_id, task_scope, credited_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $scopeColumn = $db->query("SHOW COLUMNS FROM adsgram_task_log LIKE 'task_scope'")->fetch(PDO::FETCH_ASSOC);
    if (!$scopeColumn) {
        try { $db->exec("ALTER TABLE adsgram_task_log ADD COLUMN task_scope VARCHAR(32) NOT NULL DEFAULT 'bonus' AFTER block_id"); }
        catch (PDOException $e) { if ((int) ($e->errorInfo[1] ?? 0) !== 1060) throw $e; }
    }
    $ready[spl_object_id($db)] = true;
}

function waizAdsgramTaskEnabled(string $block): bool
{
    $s = waizAdSettings('learnify');
    return !empty($s['ads_enabled']) && !empty($s['adsgram_enabled']) && waizAdsgramTaskSecret($block) !== '';
}

function waizAdsgramTaskToday(): string { return gmdate('Y-m-d', time() + 8 * 3600); } // Asia/Manila

function waizAdsgramTaskDoneToday(PDO $db, int $uid, string $block, ?string $scope = null): int
{
    // Held-points task releases have their own 3-a-day counter (waiz_points_hold); they never use up the Bonus tasks.
    $scopeSql = $scope === null ? " AND task_scope<>'conversion_hold'" : ' AND task_scope=?';
    $q = $db->prepare('SELECT COUNT(*) FROM adsgram_task_log WHERE user_id=? AND block_id=?' . $scopeSql . '
        AND credited_at>=DATE_SUB(?,INTERVAL 8 HOUR) AND credited_at<DATE_ADD(DATE_SUB(?,INTERVAL 8 HOUR),INTERVAL 1 DAY)');
    $args = $scope === null ? [$uid,$block,waizAdsgramTaskToday(),waizAdsgramTaskToday()] : [$uid,$block,$scope,waizAdsgramTaskToday(),waizAdsgramTaskToday()];
    $q->execute($args);
    return (int) $q->fetchColumn();
}

function waizAdsgramTaskState(PDO $db, int $uid, bool $arm = false, string $block = WAIZ_LEARNIFY_TASK_BLOCK, string $scope = 'bonus'): array
{
    waizEnsureAdsgramTasks($db);
    $block = waizAdsgramTaskBlock($block);
    $scope = waizLearnifyTaskScope($scope);
    if ($scope === 'conversion_hold') waizLearnifyPointsHoldEnsure($db);
    $enabled = waizAdsgramTaskEnabled($block);
    if ((!$arm && $scope !== 'conversion_hold') || (!$enabled && $scope !== 'conversion_hold'))
        return waizAdsgramTaskStateLocked($db, $uid, false, $block, $enabled, $scope);
    $ownTransaction = !$db->inTransaction();
    if ($ownTransaction) $db->beginTransaction();
    try {
        // The callback takes the same user lock. Two tabs cannot arm two payable tasks at once.
        $lock = $db->prepare('SELECT id,points FROM users WHERE id=? FOR UPDATE');
        $lock->execute([$uid]);
        $user = $lock->fetch(PDO::FETCH_ASSOC);
        if (!$user) throw new DomainException('Sign in again to load tasks.');
        if ($scope === 'conversion_hold') waizLearnifyPointsHoldMigrateLocked($db, $uid, (int) $user['points']);
        $state = waizAdsgramTaskStateLocked($db, $uid, $arm, $block, $enabled, $scope);
        if ($ownTransaction) $db->commit();
        return $state;
    } catch (Throwable $e) { if ($ownTransaction && $db->inTransaction()) $db->rollBack(); throw $e; }
}

function waizAdsgramTaskStateLocked(PDO $db, int $uid, bool $arm, string $block, bool $enabled, string $scope = 'bonus'): array
{
    $scope = waizLearnifyTaskScope($scope);
    $t = WAIZ_LEARNIFY_TASKS[$block];
    if ($t['mode'] === 'daily') {
        $holdState = $scope === 'conversion_hold' ? waizLearnifyPointsHoldStateLocked($db, $uid,
            (function() use ($db,$uid) { $q=$db->prepare('SELECT * FROM waiz_points_hold WHERE user_id=?');$q->execute([$uid]);return $q->fetch(PDO::FETCH_ASSOC)?:[]; })()) : [];
        $done = $scope === 'conversion_hold' ? (int)($holdState['tasks_today']??0) : waizAdsgramTaskDoneToday($db, $uid, $block);
        $q=$db->prepare('SELECT GREATEST(0,?-TIMESTAMPDIFF(SECOND,MAX(credited_at),UTC_TIMESTAMP())) AS wait_seconds,MAX(credited_at) AS last_completed_at FROM adsgram_task_log WHERE user_id=? AND block_id=? AND task_scope=?');
        $q->execute([(int)$t['gap'],$uid,$block,$scope]);$last=$q->fetch(PDO::FETCH_ASSOC);$wait=(int)$last['wait_seconds'];
        if ($scope === 'conversion_hold') $wait = (int)($holdState['task_cooldown_seconds']??0);
        $pendingQ = $db->prepare('SELECT id,task_scope FROM adsgram_task_log WHERE user_id=? AND block_id=? AND credited_at IS NULL AND armed_at >= UTC_TIMESTAMP() - INTERVAL 1 DAY ORDER BY id LIMIT 1' . ($arm ? ' FOR UPDATE' : ''));
        $pendingQ->execute([$uid, $block]);
        $pending = $pendingQ->fetch(PDO::FETCH_ASSOC) ?: null;
        $pendingScope = $pending ? waizLearnifyTaskScope((string)$pending['task_scope']) : '';
        $ownPending = $pending !== null && $pendingScope === $scope;
        $holdAvailable = $scope !== 'conversion_hold' || !empty($holdState['task_available']);
        // Latest tap owns the block (owner, 2026-11-24): a task left open on another card never blocks this one.
        // AdsGram shows one task per block and its callback names no card, so the single open row simply moves to
        // the card the player just opened — still one row, so a completion can only ever pay once.
        $available = $enabled && $done < ($scope === 'conversion_hold' ? (int)($holdState['tasks_limit']??3) : $t['daily']) && !$wait && $holdAvailable;
        if ($arm && $available) {
            if (!$pending) {
                $db->prepare('INSERT INTO adsgram_task_log (user_id,block_id,task_scope,day,armed_at) VALUES (?,?,?,?,UTC_TIMESTAMP())')
                   ->execute([$uid, $block, $scope, waizAdsgramTaskToday()]);
            } elseif (!$ownPending) {
                $db->prepare('UPDATE adsgram_task_log SET task_scope=?,day=?,armed_at=UTC_TIMESTAMP() WHERE id=? AND credited_at IS NULL')
                   ->execute([$scope, waizAdsgramTaskToday(), (int) $pending['id']]);
            }
            $ownPending = true;
            $pendingScope = $scope;
        }
        $dailyLimit = $scope === 'conversion_hold' ? (int)($holdState['tasks_limit']??3) : (int)$t['daily'];
        $result = ['available' => $available, 'credited' => !$available && $done >= $dailyLimit, 'points' => $scope === 'conversion_hold' ? 500 : $t['points'],
            'cooldown_seconds'=>$wait, 'last_completed_at'=>$last['last_completed_at'], 'block_id' => $block, 'task_scope'=>$scope,
            'pending_scope'=>$pendingScope, 'armed'=>$ownPending, 'done_today' => $done, 'daily' => $dailyLimit, 'repeat' => true,
            'adsgram_available'=>$enabled, 'msg'=>''];
        if ($scope === 'conversion_hold') $result += ['held_points'=>(int)($holdState['held_points']??0),
            'task_release_available'=>!empty($holdState['task_available']), 'tasks_today'=>$done, 'tasks_limit'=>$dailyLimit,
            'ads_today'=>(int)($holdState['ads_today']??0), 'total_today'=>(int)($holdState['total_today']??0),
            'total_limit'=>(int)($holdState['total_limit']??5), 'task_cooldown_seconds'=>(int)($holdState['task_cooldown_seconds']??0)];
        if (!$enabled && $scope === 'conversion_hold') $result['msg']='AdsGram has no task right now. Use a rewarded video for this task release.';
        elseif (!$holdAvailable && $scope === 'conversion_hold') $result['msg']='No task release is available right now.';
        return $result;
    }
    if ($arm && $enabled) {
        $db->prepare('INSERT INTO adsgram_task_rewards (user_id,block_id,armed_at) VALUES (?,?,UTC_TIMESTAMP())
            ON DUPLICATE KEY UPDATE armed_at=IF(credited_at IS NULL,UTC_TIMESTAMP(),armed_at)')
           ->execute([$uid, $block]);
    }
    $q = $db->prepare('SELECT credited_at FROM adsgram_task_rewards WHERE user_id=? AND block_id=?');
    $q->execute([$uid, $block]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    return ['available' => $enabled && empty($row['credited_at']), 'credited' => !empty($row['credited_at']),
        'last_completed_at'=>$row['credited_at'] ?? null, 'points' => $t['points'], 'block_id' => $block];
}

/** Credit one provider-confirmed task while the caller holds the user row lock. */
function waizAdsgramTaskCreditLocked(PDO $db, int $uid, string $block, bool $enabled, ?string $scope = null): array
{
    $block = waizAdsgramTaskBlock($block);
    if ($scope !== null) $scope = waizLearnifyTaskScope($scope);
    if (!$enabled) return ['ok'=>false, 'msg'=>'AdsGram tasks are disabled.'];
    $t = WAIZ_LEARNIFY_TASKS[$block];

    if ($t['mode'] === 'daily') {
        $scopeSql = $scope === null ? '' : ' AND task_scope=?';
        $q = $db->prepare('SELECT id,task_scope FROM adsgram_task_log WHERE user_id=? AND block_id=? AND credited_at IS NULL'
            . $scopeSql . ' AND armed_at >= UTC_TIMESTAMP() - INTERVAL 1 DAY ORDER BY id ASC LIMIT 1 FOR UPDATE');
        $q->execute($scope === null ? [$uid, $block] : [$uid, $block, $scope]);
        $task = $q->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$task && $scope !== null) {
            // The card that fired AdsGram's reward event may have handed the block to a card opened after it
            // (latest tap owns the block). There is only ever one open row per block: it is this completion's.
            $q = $db->prepare('SELECT id,task_scope FROM adsgram_task_log WHERE user_id=? AND block_id=? AND credited_at IS NULL
                AND armed_at >= UTC_TIMESTAMP() - INTERVAL 1 DAY ORDER BY id ASC LIMIT 1 FOR UPDATE');
            $q->execute([$uid, $block]);
            $task = $q->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($task) $scope = null;
        }
        $taskId = (int) ($task['id'] ?? 0);
        if ($task && $scope === null) $scope = waizLearnifyTaskScope((string) $task['task_scope']);
        if (!$taskId) {
            $q = $db->prepare('SELECT id FROM adsgram_task_log WHERE user_id=? AND block_id=? AND credited_at >= UTC_TIMESTAMP() - INTERVAL 10 MINUTE ORDER BY id DESC LIMIT 1 FOR UPDATE');
            $q->execute([$uid, $block]);
            if ($q->fetchColumn()) return ['ok'=>true, 'credited'=>true, 'duplicate'=>true, 'points'=>$t['points'], 'block_id'=>$block];
            return ['ok'=>false, 'msg'=>'This task session expired. Open a new task and try again.'];
        }
        $holdState = $scope === 'conversion_hold' ? waizLearnifyPointsHoldStateLocked($db, $uid,
            (function() use ($db,$uid) { $q=$db->prepare('SELECT * FROM waiz_points_hold WHERE user_id=?');$q->execute([$uid]);return $q->fetch(PDO::FETCH_ASSOC)?:[]; })()) : [];
        $dailyDone = $scope === 'conversion_hold' ? (int)($holdState['tasks_today']??0) : waizAdsgramTaskDoneToday($db, $uid, $block);
        $dailyLimit = $scope === 'conversion_hold' ? (int)($holdState['tasks_limit']??3) : (int)$t['daily'];
        if ($dailyDone >= $dailyLimit) {
            return ['ok'=>false, 'msg'=>'You reached today’s AdsGram task limit.'];
        }
        $scope = waizLearnifyTaskScope((string) $scope);
        $q = $db->prepare('SELECT COUNT(*) FROM adsgram_task_log WHERE user_id=? AND block_id=? AND task_scope=?
            AND credited_at >= UTC_TIMESTAMP() - INTERVAL ? SECOND');
        $q->execute([$uid, $block, $scope, (int) $t['gap']]);
        if ((int) $q->fetchColumn() > 0) return ['ok'=>false, 'msg'=>'Please wait for the AdsGram task cooldown.'];
        if ($scope === 'conversion_hold') {
            if (empty($holdState['task_available'])) return ['ok'=>false,'msg'=>'The held task release is cooling down or has reached today’s limit.'];
            $released = waizLearnifyPointsHoldRelease($db, $uid, 'task');
            if (empty($released['ok'])) return ['ok'=>false,'msg'=>$released['msg']??'The held points could not be released.'];
        } else {
            $db->prepare('UPDATE users SET points=points+? WHERE id=?')->execute([$t['points'], $uid]);
            if (!insertPointsHistory($db, ['user_id'=>$uid, 'source'=>'AdsGram Task', 'points'=>$t['points'], 'status'=>'success',
                'reason_detail'=>$block, 'created_at'=>date('Y-m-d H:i:s')])) {
                throw new RuntimeException('Task reward history could not be recorded.');
            }
        }
        $db->prepare('UPDATE adsgram_task_log SET credited_at=UTC_TIMESTAMP(),day=?,points=? WHERE id=?')
            ->execute([waizAdsgramTaskToday(), $scope === 'conversion_hold' ? 0 : $t['points'], $taskId]);
        return ['ok'=>true, 'credited'=>true, 'duplicate'=>false, 'points'=>$scope === 'conversion_hold' ? 0 : $t['points'],
            'released'=>$released['released']??null,'point_hold_state'=>$released['state']??null,'block_id'=>$block];
    }

    $q = $db->prepare('SELECT credited_at, armed_at >= UTC_TIMESTAMP() - INTERVAL 1 DAY AS fresh
        FROM adsgram_task_rewards WHERE user_id=? AND block_id=? FOR UPDATE');
    $q->execute([$uid, $block]);
    $task = $q->fetch(PDO::FETCH_ASSOC);
    if (!empty($task['credited_at'])) return ['ok'=>true, 'credited'=>true, 'duplicate'=>true, 'points'=>$t['points'], 'block_id'=>$block];
    if (!$task || empty($task['fresh'])) return ['ok'=>false, 'msg'=>'This task session expired. Open a new task and try again.'];

    $db->prepare('UPDATE users SET points=points+? WHERE id=?')->execute([$t['points'], $uid]);
    if (!insertPointsHistory($db, ['user_id'=>$uid, 'source'=>'AdsGram Task', 'points'=>$t['points'], 'status'=>'success',
        'reason_detail'=>$block, 'created_at'=>date('Y-m-d H:i:s')])) {
        throw new RuntimeException('Task reward history could not be recorded.');
    }
    $db->prepare('UPDATE adsgram_task_rewards SET credited_at=UTC_TIMESTAMP(),points=? WHERE user_id=? AND block_id=?')
        ->execute([$t['points'], $uid, $block]);
    return ['ok'=>true, 'credited'=>true, 'duplicate'=>false, 'points'=>$t['points'], 'block_id'=>$block];
}

/** AdsGram Task completion arrives as the SDK's `reward` event. The optional GET callback
 * remains supported too; both routes consume the same armed row and are idempotent. */
function waizAdsgramTaskClaim(PDO $db, int $uid, string $block, string $scope = 'bonus'): array
{
    $scope = waizLearnifyTaskScope($scope);
    if ($uid <= 0 || !isset(WAIZ_LEARNIFY_TASKS[$block])) return ['ok'=>false, 'msg'=>'Invalid AdsGram task.'];
    $enabled = waizAdsgramTaskEnabled($block); // Load/repair settings before opening the reward transaction.
    if (!$enabled) return ['ok'=>false, 'msg'=>'AdsGram tasks are disabled.'];
    waizEnsureAdsgramTasks($db); // DDL must happen before the transaction.
    if ($scope === 'conversion_hold') waizLearnifyPointsHoldEnsure($db);
    $db->beginTransaction();
    try {
        $lock = $db->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');
        $lock->execute([$uid]);
        if (!$lock->fetchColumn()) throw new DomainException('Sign in again to load tasks.');
        $result = waizAdsgramTaskCreditLocked($db, $uid, $block, $enabled, $scope);
        if (!empty($result['credited'])) {
            $result['task_state'] = waizAdsgramTaskStateLocked($db, $uid, false, $block, $enabled, $scope);
        }
        $db->commit();
        return $result;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

/** A server-verified rewarded video can complete the task that was armed for this card.
 * The ad claim and task reward share one transaction, so a lost task write cannot burn a watched ad. */
function waizAdsgramTaskFallbackClaim(PDO $db, int $uid, string $block, string $token = '', string $proof = '', string $scope = 'bonus'): array
{
    $scope = waizLearnifyTaskScope($scope);
    if ($uid <= 0 || !isset(WAIZ_LEARNIFY_TASKS[$block])) return ['ok'=>false, 'msg'=>'Invalid AdsGram task.'];
    $enabled = waizAdsgramTaskEnabled($block);
    if (!$enabled) return ['ok'=>false, 'ads_unavailable'=>true, 'msg'=>'Sponsored tasks are unavailable right now.'];
    waizEnsureAdsgramTasks($db);
    if ($scope === 'conversion_hold') waizLearnifyPointsHoldEnsure($db);

    if ($token === '') {
        $state = waizAdsgramTaskState($db, $uid, false, $block, $scope);
        if (empty($state['available']) || empty($state['armed'])) return ['ok'=>false, 'msg'=>$state['msg'] ?? 'Open this task before using a rewarded ad.'] + $state;
        $q = $db->prepare('SELECT id FROM adsgram_task_log WHERE user_id=? AND block_id=? AND task_scope=? AND credited_at IS NULL AND armed_at >= UTC_TIMESTAMP() - INTERVAL 1 DAY LIMIT 1');
        $q->execute([$uid, $block, $scope]);
        if (!$q->fetchColumn()) return ['ok'=>false, 'msg'=>'Open the sponsor task again before using a rewarded ad.'];
        if (!waizLearnifyAvailableRewardNetworks('adsgram_task_fallback')) return ['ok'=>false, 'ads_unavailable'=>true, 'msg'=>'Rewarded ads are unavailable right now. Try again later.'];
        if (($limit = waizLearnifyAdDayLimit($uid)) !== null) return $limit;
        return ['ok'=>false, 'ads_required'=>true]
            + waizIssueAdClaim($uid, 'adsgram_task_fallback', ['block_id'=>$block, 'task_scope'=>$scope])
            + ['msg'=>'Watch a rewarded ad to complete this task.'];
    }

    // Ensure both tables before starting; CREATE TABLE implicitly commits in MySQL.
    ensureMonetagAppSchema($db);
    $db->beginTransaction();
    try {
        $lock = $db->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');
        $lock->execute([$uid]);
        if (!$lock->fetchColumn()) throw new DomainException('Sign in again to load tasks.');
        $q = $db->prepare('SELECT id FROM adsgram_task_log WHERE user_id=? AND block_id=? AND task_scope=? AND credited_at IS NULL AND armed_at >= UTC_TIMESTAMP() - INTERVAL 1 DAY ORDER BY id ASC LIMIT 1 FOR UPDATE');
        $q->execute([$uid, $block, $scope]);
        if (!$q->fetchColumn()) {
            $db->commit();
            return ['ok'=>false, 'msg'=>'This task session expired. Open a new task and try again.'];
        }
        $state = waizAdsgramTaskStateLocked($db, $uid, false, $block, $enabled, $scope);
        if (empty($state['available'])) {
            $db->commit();
            return ['ok'=>false, 'msg'=>'Please wait for the next task to unlock.'] + $state;
        }
        $consumed = monetagConsumePendingClaim($uid, 'adsgram_task_fallback', $token, $proof);
        if (!$consumed) {
            $blocked = monetagBlockedAdResponse();
            $db->commit();
            return $blocked ?? ['ok'=>false, 'ads_required'=>true, 'msg'=>'The rewarded ad could not be confirmed. Please try again.'];
        }
        $result = waizAdsgramTaskCreditLocked($db, $uid, $block, $enabled, $scope);
        if (empty($result['credited'])) throw new DomainException($result['msg'] ?? 'The task could not be completed.');
        $result['task_state'] = waizAdsgramTaskStateLocked($db, $uid, false, $block, $enabled, $scope);
        $db->commit();
        return $result;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

/** AdsGram's optional Reward URL passes [userId] but has no completion ID. */
function waizAdsgramTaskCallback(PDO $db, array $query): array
{
    $block = (string) ($query['block_id'] ?? '');
    if (!isset(WAIZ_LEARNIFY_TASKS[$block])) return ['status' => 400, 'ok' => false];
    $secret = waizAdsgramTaskSecret($block);
    if ($secret === '' || !is_string($query['secret'] ?? null) || !hash_equals($secret, $query['secret'])) return ['status' => 403, 'ok' => false];
    $enabled = waizAdsgramTaskEnabled($block);
    if (!is_scalar($query['userid'] ?? null)) return ['status' => 400, 'ok' => false];
    $tg = (string) ($query['userid'] ?? '');
    if (!preg_match('/^[1-9][0-9]{0,18}$/D', $tg)) return ['status' => 400, 'ok' => false];
    waizEnsureAdsgramTasks($db); // DDL must happen before the transaction.
    $db->beginTransaction();
    try {
        $q = $db->prepare('SELECT id FROM users WHERE telegram_id=? OR tg_user_id=? ORDER BY id LIMIT 2 FOR UPDATE');
        $q->execute([$tg, $tg]);
        $users = $q->fetchAll(PDO::FETCH_COLUMN);
        if (count($users) !== 1) { $db->commit(); return ['status' => 200, 'ok' => true, 'matched' => false]; }
        $uid = (int) $users[0];
        $result = waizAdsgramTaskCreditLocked($db, $uid, $block, $enabled);
        $db->commit();
        return ['status'=>200, 'ok'=>true, 'matched'=>!empty($result['credited']), 'duplicate'=>!empty($result['duplicate'])];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}
