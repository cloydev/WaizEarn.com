<?php
declare(strict_types=1);

/**
 * Learnify's converted Waiz Cash is held outside the spendable points balance.
 * Every move is serialized by the users row lock so cash-outs, conversions and
 * hold releases cannot spend the same points twice.
 */
function waizLearnifyPointsHoldEnsure(PDO $db): void
{
    static $ready = [];
    $key = spl_object_id($db);
    if (isset($ready[$key])) return;
    if ($db->inTransaction()) throw new RuntimeException('Points hold schema must be prepared before a transaction.');
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_points_hold (
        user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        held_points BIGINT UNSIGNED NOT NULL DEFAULT 0,
        migrated_at DATETIME NULL,
        action_day DATE NULL,
        ads_today TINYINT UNSIGNED NOT NULL DEFAULT 0,
        tasks_today TINYINT UNSIGNED NOT NULL DEFAULT 0,
        mission_day DATE NULL,
        last_ad_at DATETIME NULL,
        last_task_at DATETIME NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_points_hold_events (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id BIGINT UNSIGNED NOT NULL,
        event_type VARCHAR(24) NOT NULL,
        amount BIGINT UNSIGNED NOT NULL,
        reference_id VARCHAR(100) NOT NULL,
        created_at DATETIME NOT NULL,
        UNIQUE KEY uq_wph_reference (user_id, reference_id),
        KEY idx_wph_user_day (user_id, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $ready[$key] = true;
}

/**
 * Points one release pays (owner, 2026-11-30: "adjust … the release on hold amount per complete ads and daily mission"):
 * 'mission' once a day, 'ad' / 'task' per completed ad or task. Dashboard: Learnify › Rewards › Held points release
 * (reward setting points_hold); defaults fit the ad income (3,000 ads ≈ $1; it was 500 each).
 */
function waizLearnifyPointsHoldAmount(string $action): int
{
    $c = function_exists('getRewardSetting') ? getRewardSetting('points_hold') : null;
    $key = $action === 'mission' ? 'mission' : 'ad';
    $v = is_array($c) && is_numeric($c[$key] ?? null) ? (int) $c[$key] : ($key === 'mission' ? 100 : 10);
    return max(1, min(100000, $v));
}

function waizLearnifyPointsHoldToday(): string
{
    return gmdate('Y-m-d', time() + 8 * 3600);
}

/** Converted points still attributable to unspent conversion credits (oldest credits spend first). */
function waizLearnifyConvertedPointsRemaining(PDO $db, int $uid): int
{
    $q = $db->prepare("SELECT id, points, source FROM points_history
        WHERE user_id=? AND points<>0
          AND (points<0 OR status IS NULL OR status NOT IN ('pending','rejected','failed'))
        ORDER BY created_at ASC, id ASC");
    $q->execute([$uid]);
    $pools = [];
    $cursor = 0;
    $converted = 0;
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $points = (int) $row['points'];
        if ($points > 0) {
            $isConversion = in_array(strtolower(trim((string) $row['source'])), [
                'waiz cash converted to points', 'hearn cash converted to points',
            ], true);
            $pools[] = ['remaining' => $points, 'converted' => $isConversion];
            if ($isConversion) $converted += $points;
            continue;
        }
        $spent = -$points;
        while ($spent > 0 && isset($pools[$cursor])) {
            $take = min($spent, $pools[$cursor]['remaining']);
            $pools[$cursor]['remaining'] -= $take;
            if ($pools[$cursor]['converted']) $converted -= $take;
            $spent -= $take;
            if ($pools[$cursor]['remaining'] <= 0) $cursor++;
        }
    }
    return max(0, $converted);
}

/** Caller holds users.id FOR UPDATE; the one-time transfer is safe to run alongside a cash-out. */
function waizLearnifyPointsHoldMigrateLocked(PDO $db, int $uid, int $availablePoints): array
{
    $db->prepare('INSERT IGNORE INTO waiz_points_hold (user_id) VALUES (?)')->execute([$uid]);
    $q = $db->prepare('SELECT * FROM waiz_points_hold WHERE user_id=? FOR UPDATE');
    $q->execute([$uid]);
    $hold = $q->fetch(PDO::FETCH_ASSOC) ?: [];
    if ($hold && $hold['migrated_at'] === null) {
        $amount = min(max(0, $availablePoints), waizLearnifyConvertedPointsRemaining($db, $uid));
        if ($amount > 0) {
            $move = $db->prepare('UPDATE users SET points=points-? WHERE id=? AND points>=?');
            $move->execute([$amount, $uid, $amount]);
            if ($move->rowCount() !== 1) throw new RuntimeException('Available points changed during the conversion hold migration.');
            $db->prepare('UPDATE waiz_points_hold SET held_points=held_points+?, migrated_at=NOW() WHERE user_id=?')
               ->execute([$amount, $uid]);
            if (function_exists('insertPointsHistory') && !insertPointsHistory($db, [
                'user_id' => $uid, 'source' => 'Converted cash points placed on hold', 'points' => -$amount,
                'status' => 'success', 'reason_detail' => 'Existing converted balance moved to the separate hold balance.',
                'created_at' => date('Y-m-d H:i:s'),
            ])) throw new RuntimeException('The points hold transfer could not be recorded.');
            $db->prepare("INSERT INTO waiz_points_hold_events(user_id,event_type,amount,reference_id,created_at)
                          VALUES(?,'migration',?,'legacy-conversions',NOW()) ON DUPLICATE KEY UPDATE reference_id=VALUES(reference_id)")
               ->execute([$uid, $amount]);
        } else {
            $db->prepare('UPDATE waiz_points_hold SET migrated_at=NOW() WHERE user_id=?')->execute([$uid]);
        }
        $q->execute([$uid]);
        $hold = $q->fetch(PDO::FETCH_ASSOC) ?: $hold;
    }
    return $hold;
}

function waizLearnifyPointsHoldAddConversionLocked(PDO $db, int $uid, int $points, string $reference): void
{
    if ($points <= 0) return;
    $u = $db->prepare('SELECT points FROM users WHERE id=? FOR UPDATE');
    $u->execute([$uid]);
    $available = (int) $u->fetchColumn();
    $hold = waizLearnifyPointsHoldMigrateLocked($db, $uid, $available);
    $check = $db->prepare('SELECT 1 FROM waiz_points_hold_events WHERE user_id=? AND reference_id=?');
    $check->execute([$uid, $reference]);
    if ($check->fetchColumn()) return;
    $db->prepare('UPDATE waiz_points_hold SET held_points=held_points+? WHERE user_id=?')->execute([$points, $uid]);
    $db->prepare("INSERT INTO waiz_points_hold_events(user_id,event_type,amount,reference_id,created_at)
                  VALUES(?,'conversion',?,?,NOW())")->execute([$uid, $points, $reference]);
    if (function_exists('insertPointsHistory') && !insertPointsHistory($db, [
        'user_id' => $uid, 'source' => 'Converted cash points placed on hold', 'points' => -$points,
        'status' => 'success', 'reason_detail' => 'New cash conversion added to the separate hold balance.',
        'created_at' => date('Y-m-d H:i:s'),
    ])) throw new RuntimeException('The converted points hold could not be recorded.');
}

function waizLearnifyPointsHoldCooldown(PDO $db, int $uid, string $column): int
{
    if (!in_array($column, ['last_ad_at', 'last_task_at'], true)) return 0;
    $q = $db->prepare('SELECT GREATEST(0,120-TIMESTAMPDIFF(SECOND,' . $column . ',UTC_TIMESTAMP())) FROM waiz_points_hold WHERE user_id=?');
    $q->execute([$uid]);
    return (int) ($q->fetchColumn() ?: 0);
}

function waizLearnifyPointsHoldStateLocked(PDO $db, int $uid, array $hold): array
{
    $today = waizLearnifyPointsHoldToday();
    $actionDay = (string) ($hold['action_day'] ?? '');
    $ads = $actionDay === $today ? (int) $hold['ads_today'] : 0;
    $tasks = $actionDay === $today ? (int) $hold['tasks_today'] : 0;
    $held = (int) ($hold['held_points'] ?? 0);
    $adWait = waizLearnifyPointsHoldCooldown($db, $uid, 'last_ad_at');
    $taskWait = waizLearnifyPointsHoldCooldown($db, $uid, 'last_task_at');
    return [
        'held_points' => $held,
        'release_amount' => min(waizLearnifyPointsHoldAmount('ad'), $held),
        'release_ad' => min(waizLearnifyPointsHoldAmount('ad'), $held),
        'release_mission' => min(waizLearnifyPointsHoldAmount('mission'), $held),
        'mission_done' => (string) ($hold['mission_day'] ?? '') === $today,
        'ads_today' => $ads, 'ads_limit' => 3, 'ad_cooldown_seconds' => $adWait,
        'tasks_today' => $tasks, 'tasks_limit' => 3, 'task_cooldown_seconds' => $taskWait,
        'total_today' => $ads + $tasks, 'total_limit' => 5,
        'ad_available' => $held > 0 && $ads < 3 && $ads + $tasks < 5 && $adWait === 0,
        'task_available' => $held > 0 && $tasks < 3 && $ads + $tasks < 5 && $taskWait === 0,
    ];
}

/** Read state and perform the idempotent legacy conversion transfer once. */
function waizLearnifyPointsHoldState(PDO $db, int $uid): array
{
    waizLearnifyPointsHoldEnsure($db);
    // Fast path (2026-11-24): every app refresh reads this. Once the player's one-time transfer is done, reading needs
    // no row lock and no write — a new Manila day simply reads as 0 releases; the locked release path resets the
    // counters and enforces every limit.
    $fast = $db->prepare('SELECT * FROM waiz_points_hold WHERE user_id=?');
    $fast->execute([$uid]);
    $hold = $fast->fetch(PDO::FETCH_ASSOC);
    if ($hold && $hold['migrated_at'] !== null) {
        if ((string) ($hold['action_day'] ?? '') !== waizLearnifyPointsHoldToday()) { $hold['ads_today'] = 0; $hold['tasks_today'] = 0; }
        return waizLearnifyPointsHoldStateLocked($db, $uid, $hold);
    }
    $db->beginTransaction();
    try {
        $u = $db->prepare('SELECT points FROM users WHERE id=? FOR UPDATE');
        $u->execute([$uid]);
        $available = $u->fetchColumn();
        if ($available === false) throw new DomainException('Sign in again to view your points.');
        $hold = waizLearnifyPointsHoldMigrateLocked($db, $uid, (int) $available);
        $today = waizLearnifyPointsHoldToday();
        if ((string) ($hold['action_day'] ?? '') !== $today) {
            $db->prepare('UPDATE waiz_points_hold SET action_day=?,ads_today=0,tasks_today=0 WHERE user_id=?')->execute([$today, $uid]);
            $q = $db->prepare('SELECT * FROM waiz_points_hold WHERE user_id=?'); $q->execute([$uid]); $hold = $q->fetch(PDO::FETCH_ASSOC) ?: $hold;
        }
        $state = waizLearnifyPointsHoldStateLocked($db, $uid, $hold);
        $db->commit();
        return $state;
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
}

/** The users row lock serializes daily releases with the app's point redemptions. */
function waizLearnifyPointsHoldRelease(PDO $db, int $uid, string $action): array
{
    waizLearnifyPointsHoldEnsure($db);
    if (!in_array($action, ['mission', 'ad', 'task'], true)) throw new DomainException('Unknown hold release action.');
    $own = !$db->inTransaction();
    if ($own) $db->beginTransaction();
    try {
        $u = $db->prepare('SELECT points FROM users WHERE id=? FOR UPDATE');
        $u->execute([$uid]);
        $available = $u->fetchColumn();
        if ($available === false) throw new DomainException('Sign in again to release points.');
        $hold = waizLearnifyPointsHoldMigrateLocked($db, $uid, (int) $available);
        $today = waizLearnifyPointsHoldToday();
        if ((string) ($hold['action_day'] ?? '') !== $today) {
            $db->prepare('UPDATE waiz_points_hold SET action_day=?,ads_today=0,tasks_today=0 WHERE user_id=?')->execute([$today, $uid]);
            $q = $db->prepare('SELECT * FROM waiz_points_hold WHERE user_id=?'); $q->execute([$uid]); $hold = $q->fetch(PDO::FETCH_ASSOC) ?: $hold;
        }
        $state = waizLearnifyPointsHoldStateLocked($db, $uid, $hold);
        if ((int) $state['held_points'] <= 0) { if ($own) $db->commit(); return ['ok'=>false,'msg'=>'There are no converted points on hold.','state'=>$state]; }
        if ($action === 'mission' && $state['mission_done']) { if ($own) $db->commit(); return ['ok'=>true,'released'=>0,'duplicate'=>true,'state'=>$state]; }
        if ($action === 'ad' && empty($state['ad_available'])) { if ($own) $db->commit(); return ['ok'=>false,'msg'=>'The watch-ad release is cooling down or has reached today’s limit.','state'=>$state]; }
        if ($action === 'task' && empty($state['task_available'])) { if ($own) $db->commit(); return ['ok'=>false,'msg'=>'The AdsGram task release is cooling down or has reached today’s limit.','state'=>$state]; }

        $amount = min(waizLearnifyPointsHoldAmount($action), (int) $state['held_points']);
        $credit = $db->prepare('UPDATE users SET points=points+? WHERE id=?');
        $credit->execute([$amount, $uid]);
        if ($action === 'mission') {
            $db->prepare('UPDATE waiz_points_hold SET held_points=held_points-?,mission_day=? WHERE user_id=? AND held_points>=?')
               ->execute([$amount, $today, $uid, $amount]);
        } elseif ($action === 'ad') {
            $next = (int) $state['ads_today'] + 1;
            $db->prepare('UPDATE waiz_points_hold SET held_points=held_points-?,ads_today=?,last_ad_at=UTC_TIMESTAMP() WHERE user_id=? AND held_points>=?')
               ->execute([$amount, $next, $uid, $amount]);
        } else {
            $next = (int) $state['tasks_today'] + 1;
            $db->prepare('UPDATE waiz_points_hold SET held_points=held_points-?,tasks_today=?,last_task_at=UTC_TIMESTAMP() WHERE user_id=? AND held_points>=?')
               ->execute([$amount, $next, $uid, $amount]);
        }
        $reference = 'release:' . $action . ':' . $today . ':' . ($action === 'ad' ? (int)$state['ads_today'] + 1 : ($action === 'task' ? (int)$state['tasks_today'] + 1 : 'once'));
        $db->prepare('INSERT INTO waiz_points_hold_events(user_id,event_type,amount,reference_id,created_at) VALUES(?,?,?,?,NOW())')
           ->execute([$uid, $action, $amount, $reference]);
        if (function_exists('insertPointsHistory') && !insertPointsHistory($db, [
            'user_id'=>$uid, 'source'=>'Converted cash points released', 'points'=>$amount, 'status'=>'success',
            'reason_detail'=>'Hold release: ' . $action, 'created_at'=>date('Y-m-d H:i:s'),
        ])) throw new RuntimeException('The released points could not be recorded.');
        $q = $db->prepare('SELECT * FROM waiz_points_hold WHERE user_id=?'); $q->execute([$uid]); $hold = $q->fetch(PDO::FETCH_ASSOC) ?: $hold;
        $nextState = waizLearnifyPointsHoldStateLocked($db, $uid, $hold);
        if ($own) $db->commit();
        return ['ok'=>true,'released'=>$amount,'state'=>$nextState];
    } catch (Throwable $e) { if ($own && $db->inTransaction()) $db->rollBack(); throw $e; }
}

/** One-use verified rewarded-video release. Task fallback stays in the task counter, never the watch-ad counter. */
function waizLearnifyPointsHoldAdClaim(PDO $db, int $uid, string $action, string $token = '', string $proof = ''): array
{
    if (!in_array($action, ['ad','task'], true) || $uid <= 0) return ['ok'=>false,'msg'=>'Invalid held-points ad action.'];
    waizLearnifyPointsHoldEnsure($db);
    if ($action === 'task') {
        require_once __DIR__ . '/adsgram-tasks.php';
        waizEnsureAdsgramTasks($db);
    }
    $placement = $action === 'task' ? 'points_hold_task_ad' : 'points_hold_ad';
    $availableKey = $action === 'task' ? 'task_available' : 'ad_available';
    if ($token === '') {
        $state = waizLearnifyPointsHoldState($db, $uid);
        if (empty($state[$availableKey])) return ['ok'=>false,'msg'=>'This held-points release is cooling down or has reached today’s limit.','state'=>$state];
        if (!waizLearnifyAvailableRewardNetworks($placement)) return ['ok'=>false,'ads_unavailable'=>true,'msg'=>'Rewarded ads are unavailable right now.'];
        if (($limit = waizLearnifyAdDayLimit($uid)) !== null) return $limit;
        return ['ok'=>false,'ads_required'=>true] + waizIssueAdClaim($uid, $placement)
            + ['msg'=>$action === 'task' ? 'Watch a rewarded video to complete this task release.' : 'Watch a rewarded video to release held points.'];
    }

    ensureMonetagAppSchema($db);
    $db->beginTransaction();
    try {
        $lock=$db->prepare('SELECT points FROM users WHERE id=? FOR UPDATE');$lock->execute([$uid]);$available=$lock->fetchColumn();
        if($available===false)throw new DomainException('Sign in again to release points.');
        $duplicate=$db->prepare("SELECT 1 FROM monetag_app_claims WHERE user_id=? AND claim_type=? AND token=? AND status='consumed' LIMIT 1");
        $duplicate->execute([$uid,$placement,$token]);
        if($duplicate->fetchColumn()){
            $hold=waizLearnifyPointsHoldMigrateLocked($db,$uid,(int)$available);
            $state=waizLearnifyPointsHoldStateLocked($db,$uid,$hold);
            $db->commit();return ['ok'=>true,'released'=>0,'already_released'=>true,'state'=>$state];
        }
        $hold=waizLearnifyPointsHoldMigrateLocked($db,$uid,(int)$available);
        $state=waizLearnifyPointsHoldStateLocked($db,$uid,$hold);
        if(empty($state[$availableKey])){ $db->commit();return ['ok'=>false,'msg'=>'This held-points release is cooling down or has reached today’s limit.','state'=>$state]; }
        if(!monetagConsumePendingClaim($uid,$placement,$token,$proof)){
            $blocked=monetagBlockedAdResponse();$db->commit();
            return $blocked??(['ok'=>false,'ads_required'=>true]+waizIssueAdClaim($uid,$placement)+['msg'=>'The rewarded ad could not be confirmed. Please try again.']);
        }
        $released=waizLearnifyPointsHoldRelease($db,$uid,$action);
        if(empty($released['ok']))throw new DomainException($released['msg']??'The held points could not be released.');
        if ($action === 'task') {
            $db->prepare("UPDATE adsgram_task_log SET credited_at=UTC_TIMESTAMP(),day=?,points=0
                WHERE user_id=? AND task_scope='conversion_hold' AND credited_at IS NULL
                  AND armed_at>=UTC_TIMESTAMP()-INTERVAL 1 DAY")
               ->execute([waizAdsgramTaskToday(), $uid]);
        }
        $db->commit();return ['ok'=>true,'released'=>(int)$released['released'],'state'=>$released['state']];
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($e instanceof DomainException)return ['ok'=>false,'msg'=>$e->getMessage()];throw $e;}
}
