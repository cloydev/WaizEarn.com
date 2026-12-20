<?php
declare(strict_types=1);
require_once __DIR__ . '/ad-management.php';
require_once __DIR__ . '/bonus-popup.php';

/* AdsGram supports one Task block in this app. New tasks use task-59764.
   task-59765 remains callback-valid only so an already armed task can settle. */
const WAIZ_HEARNIFY_ADSGRAM_TASK_ACTIVE_BLOCK = 'task-59764';
const WAIZ_HEARNIFY_ADSGRAM_TASK_LEGACY_BLOCKS = ['task-59765'];
const WAIZ_HEARNIFY_ADSGRAM_TASK_BLOCKS = ['task-59764', 'task-59765'];
const WAIZ_HEARNIFY_ADSGRAM_TASK_GAP_SECONDS = 120;
const WAIZ_HEARNIFY_ADSGRAM_TASK_TTL_MINUTES = 20;

function waizHearnifyAdsgramTaskBlock(string $block): string
{
    return in_array($block, WAIZ_HEARNIFY_ADSGRAM_TASK_BLOCKS, true) ? $block : '';
}

function waizHearnifyAdsgramTaskScope(string $scope): string
{
    return in_array($scope, ['bonus', 'bonus_bubble', 'hc_run', 'hc_boost', 'conversion_hold'], true) ? $scope : 'bonus';
}

function waizHearnifyAdsgramTaskSecret(string $block): string
{
    $block = waizHearnifyAdsgramTaskBlock($block);
    if ($block === '') return '';

    // AdsGram issues a distinct callback capability for each task platform.
    // Keep those values in protected local config; never ship them to a client.
    $secretFile = dirname(__DIR__) . '/protected/hearnify-adsgram-tasks.local.php';
    if (is_file($secretFile)) {
        try {
            $secrets = require $secretFile;
            $provided = is_array($secrets) ? ($secrets[$block] ?? '') : '';
            if (is_string($provided) && preg_match('/^[a-f0-9]{64}$/iD', $provided)) return $provided;
        } catch (Throwable $e) {
            error_log('Hearnify AdsGram task configuration could not be loaded.');
        }
    }
    $secret = (string) (waizAdSettings('hearnify')['adsgram_secret'] ?? '');
    return strlen($secret) >= 32
        ? hash_hmac('sha256', 'hearnify:task:' . $block, $secret)
        : '';
}

function waizHearnifyAdsgramTaskRewardUrl(string $block): string
{
    $block = waizHearnifyAdsgramTaskBlock($block);
    $secret = $block !== '' ? waizHearnifyAdsgramTaskSecret($block) : '';
    return $secret === '' ? '' : waizAdPublicOrigin() . '/hearnify/adsgram_task_reward.php?userid=[userId]&block_id='
        . rawurlencode($block) . '&secret=' . $secret;
}

function waizEnsureHearnifyAdsgramTaskSchema(PDO $db): void
{
    static $ready = [];
    $key = spl_object_id($db);
    if (isset($ready[$key]) || $db->inTransaction()) return;
    $db->exec("CREATE TABLE IF NOT EXISTS hf_adsgram_task_log (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id BIGINT UNSIGNED NOT NULL, block_id VARCHAR(32) NOT NULL,
        task_scope VARCHAR(24) NOT NULL DEFAULT 'bonus',
        armed_at DATETIME NOT NULL, credited_at DATETIME NULL,
        KEY idx_hf_adsgram_task_user (user_id,credited_at,id),
        KEY idx_hf_adsgram_task_pending (user_id,block_id,credited_at,armed_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $scopeColumn = $db->query("SHOW COLUMNS FROM hf_adsgram_task_log LIKE 'task_scope'")->fetch(PDO::FETCH_ASSOC);
    if (!$scopeColumn) {
        try {
            // Existing records remain part of the established Daily/Weekly bonus history.
            $db->exec("ALTER TABLE hf_adsgram_task_log ADD COLUMN task_scope VARCHAR(24) NOT NULL DEFAULT 'bonus' AFTER block_id");
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) !== 1060) throw $e;
        }
    }
    $ready[$key] = true;
}

function waizHearnifyAdsgramTasksEnabled(): bool
{
    try {
        $s = waizAdSettings('hearnify');
        return !empty($s['ads_enabled']) && !empty($s['adsgram_enabled'])
            && waizHearnifyAdsgramTaskSecret(WAIZ_HEARNIFY_ADSGRAM_TASK_ACTIVE_BLOCK) !== '';
    } catch (Throwable $e) { return false; }
}

/** Authenticated player state. A task cooldown belongs to its UI scope; only one provider task can be pending per user. */
function waizHearnifyAdsgramTaskState(PDO $db, int $uid, string $block, bool $arm = false, string $scope = 'bonus'): array
{
    $block = waizHearnifyAdsgramTaskBlock($block);
    $scope = waizHearnifyAdsgramTaskScope($scope);
    if ($uid <= 0 || $block !== WAIZ_HEARNIFY_ADSGRAM_TASK_ACTIVE_BLOCK) return ['ok' => false, 'msg' => 'Unknown AdsGram task.'];
    waizEnsureHearnifyAdsgramTaskSchema($db);
    if ($scope === 'conversion_hold') PointHoldService::ensureSchema($db);
    $enabled = waizHearnifyAdsgramTasksEnabled();
    if (!$enabled && $scope !== 'conversion_hold') return ['ok'=>true,'available'=>false,'credited'=>false,'msg'=>'AdsGram tasks are unavailable right now.'];

    $own = !$db->inTransaction();
    if (($arm || $scope === 'conversion_hold') && $own) $db->beginTransaction();
    try {
        $holdState = [];
        if ($arm || $scope === 'conversion_hold') {
            $lock = $db->prepare('SELECT id FROM hf_users WHERE id=? FOR UPDATE');
            $lock->execute([$uid]);
            if (!$lock->fetchColumn()) throw new DomainException('Sign in again to load AdsGram tasks.');
            if ($scope === 'conversion_hold') $holdState = PointHoldService::stateLocked($db, $uid);
        }
        if ($arm) {
            $db->prepare('DELETE FROM hf_adsgram_task_log WHERE user_id=? AND credited_at IS NULL AND armed_at < UTC_TIMESTAMP()-INTERVAL ' . WAIZ_HEARNIFY_ADSGRAM_TASK_TTL_MINUTES . ' MINUTE')
               ->execute([$uid]);
        }
        $pendingQ = $db->prepare('SELECT id,block_id,task_scope,armed_at FROM hf_adsgram_task_log
            WHERE user_id=? AND block_id=? AND credited_at IS NULL AND armed_at>=UTC_TIMESTAMP()-INTERVAL ' . WAIZ_HEARNIFY_ADSGRAM_TASK_TTL_MINUTES . ' MINUTE ORDER BY id LIMIT 1' . ($arm ? ' FOR UPDATE' : ''));
        $pendingQ->execute([$uid, $block]);
        $pending = $pendingQ->fetch(PDO::FETCH_ASSOC) ?: null;
        $lastQ = $db->prepare('SELECT MAX(credited_at),GREATEST(0,?-TIMESTAMPDIFF(SECOND,MAX(credited_at),UTC_TIMESTAMP())) FROM hf_adsgram_task_log WHERE user_id=? AND task_scope=?');
        $lastQ->execute([WAIZ_HEARNIFY_ADSGRAM_TASK_GAP_SECONDS, $uid, $scope]);
        [$last, $waitValue] = $lastQ->fetch(PDO::FETCH_NUM) ?: [null, 0];
        $wait = $last ? (int) $waitValue : 0;
        $pendingBlock = $pending ? (string) $pending['block_id'] : '';
        $pendingScope = $pending ? waizHearnifyAdsgramTaskScope((string) $pending['task_scope']) : '';
        $ownPending = $pending !== null && $pendingBlock === $block && $pendingScope === $scope;
        $releaseWait = $scope === 'conversion_hold' ? (int)($holdState['task_cooldown_seconds'] ?? 0) : $wait;
        $canReleaseTask = $scope !== 'conversion_hold' || !empty($holdState['task_available']);
        // Latest tap owns the block (owner, 2026-11-24): a task left open on another card never blocks this one.
        // AdsGram shows one task per block and its callback names no card, so the single open row moves to the card
        // the player just opened — still one row, so a completion can only ever pay once.
        $available = $enabled && $releaseWait === 0 && $canReleaseTask;
        if ($arm && $available && $pending === null) {
            $db->prepare('INSERT INTO hf_adsgram_task_log(user_id,block_id,task_scope,armed_at) VALUES(?,?,?,UTC_TIMESTAMP())')
               ->execute([$uid, $block, $scope]);
            $pending = ['id' => (int) $db->lastInsertId(), 'block_id' => $block, 'task_scope' => $scope];
            $pendingBlock = $block;
            $pendingScope = $scope;
            $ownPending = true;
        } elseif ($arm && $available && !$ownPending) {
            $db->prepare('UPDATE hf_adsgram_task_log SET task_scope=?,armed_at=UTC_TIMESTAMP() WHERE id=? AND credited_at IS NULL')
               ->execute([$scope, (int) $pending['id']]);
            $pendingScope = $scope;
            $ownPending = true;
        }
        $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'));
        $day = $now->setTime(0, 0);
        $week = $day->modify('monday this week');
        $daily = $scope === 'conversion_hold' ? (int)($holdState['tasks_today'] ?? 0)
            : waizBonusTaskCount($db, $uid, $day->format('Y-m-d H:i:s'), $day->modify('+1 day')->format('Y-m-d H:i:s'), false, 'hearnify');
        $weekly = $scope === 'conversion_hold' ? 0
            : waizBonusTaskCount($db, $uid, $week->format('Y-m-d H:i:s'), $week->modify('+7 days')->format('Y-m-d H:i:s'), false, 'hearnify');
        $result = ['ok' => true, 'available' => $available, 'credited' => false, 'block_id' => $block, 'task_scope' => $scope,
            'pending_block' => $pendingBlock, 'pending_scope' => $pendingScope, 'armed' => $ownPending,
            'cooldown_seconds' => $releaseWait, 'last_completed_at' => $last ?: null, 'daily' => $daily, 'weekly' => $weekly,
            'points' => $scope === 'conversion_hold' ? 500 : 1, 'adsgram_available'=>$enabled];
        if ($scope === 'conversion_hold') $result += ['held_points'=>(int)($holdState['held_points']??0),
            'task_release_available'=>!empty($holdState['task_available']), 'tasks_today'=>$daily, 'tasks_limit'=>(int)($holdState['tasks_limit']??3),
            'total_today'=>(int)($holdState['total_today']??0), 'total_limit'=>(int)($holdState['total_limit']??5),
            'task_cooldown_seconds'=>(int)($holdState['task_cooldown_seconds']??0)];
        if ($releaseWait > 0) $result['msg'] = 'Wait for this AdsGram task cooldown.';
        elseif (!$enabled && $scope === 'conversion_hold') $result['msg'] = 'AdsGram has no task right now. Use a rewarded video for this task release.';
        elseif ($scope === 'conversion_hold' && !$canReleaseTask) $result['msg'] = 'No task release is available right now.';
        if ($own && ($arm || $scope === 'conversion_hold')) $db->commit();
        return $result;
    } catch (Throwable $e) {
        if ($own && $db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

/** Complete the current armed task after AdGateService verified one rewarded video. */
function waizHearnifyAdsgramTaskFallbackCredit(PDO $db, int $uid, string $block, string $scope = 'bonus'): array
{
    $block = waizHearnifyAdsgramTaskBlock($block);
    $scope = waizHearnifyAdsgramTaskScope($scope);
    if ($uid <= 0 || $block !== WAIZ_HEARNIFY_ADSGRAM_TASK_ACTIVE_BLOCK) throw new DomainException('Unknown AdsGram task.');
    waizEnsureHearnifyAdsgramTaskSchema($db);
    if ($scope === 'conversion_hold') PointHoldService::ensureSchema($db);
    if (!waizHearnifyAdsgramTasksEnabled() && $scope !== 'conversion_hold') throw new DomainException('Sponsored tasks are unavailable right now.');
    $lock = $db->prepare('SELECT id FROM hf_users WHERE id=? FOR UPDATE');
    $lock->execute([$uid]);
    if (!$lock->fetchColumn()) throw new DomainException('Sign in again to load AdsGram tasks.');
    $q = $db->prepare('SELECT id FROM hf_adsgram_task_log WHERE user_id=? AND block_id=? AND task_scope=? AND credited_at IS NULL
        AND armed_at>=UTC_TIMESTAMP()-INTERVAL ' . WAIZ_HEARNIFY_ADSGRAM_TASK_TTL_MINUTES . ' MINUTE ORDER BY id LIMIT 1 FOR UPDATE');
    $q->execute([$uid, $block, $scope]);
    $taskId = (int) $q->fetchColumn();
    if (!$taskId) throw new DomainException('This task session expired. Open a new task and try again.');
    $q = $db->prepare('SELECT COUNT(*) FROM hf_adsgram_task_log WHERE user_id=? AND task_scope=? AND credited_at>=UTC_TIMESTAMP()-INTERVAL ? SECOND');
    $q->execute([$uid, $scope, WAIZ_HEARNIFY_ADSGRAM_TASK_GAP_SECONDS]);
    if ((int) $q->fetchColumn() > 0) throw new DomainException('Please wait for the next AdsGram task.');
    $released = null;
    if ($scope === 'conversion_hold') {
        $released = PointHoldService::releaseLocked($db, $uid, 'task');
        if (empty($released['ok'])) throw new DomainException($released['msg'] ?? 'The held points could not be released.');
    }
    $update = $db->prepare('UPDATE hf_adsgram_task_log SET credited_at=UTC_TIMESTAMP() WHERE id=? AND credited_at IS NULL');
    $update->execute([$taskId]);
    if ($update->rowCount() !== 1) throw new DomainException('This task was already completed. Refresh your task progress.');
    return ['ok'=>true, 'credited'=>true, 'released'=>$released['released']??null, 'point_hold_state'=>$released['state']??null]
        + waizHearnifyAdsgramTaskState($db, $uid, $block, false, $scope);
}

/** Signed AdsGram GET callback. It can only complete a recently armed task once. */
function waizHearnifyAdsgramTaskCallback(PDO $db, array $query): array
{
    $block = waizHearnifyAdsgramTaskBlock((string) ($query['block_id'] ?? ''));
    $expected = $block !== '' ? waizHearnifyAdsgramTaskSecret($block) : '';
    if ($expected === '' || !is_string($query['secret'] ?? null) || !hash_equals($expected, $query['secret'])) return ['status' => 403, 'ok' => false];
    $tg = (string) ($query['userid'] ?? '');
    if (!preg_match('/^[1-9][0-9]{0,18}$/D', $tg)) return ['status' => 400, 'ok' => false];
    waizEnsureHearnifyAdsgramTaskSchema($db);
    $db->beginTransaction();
    try {
        $q = $db->prepare('SELECT id FROM hf_users WHERE telegram_id=? ORDER BY id LIMIT 2 FOR UPDATE');
        $q->execute([$tg]);
        $users = $q->fetchAll(PDO::FETCH_COLUMN);
        if (count($users) !== 1) { $db->commit(); return ['status' => 200, 'ok' => true, 'matched' => false]; }
        $uid = (int) $users[0];
        $q = $db->prepare('SELECT id,task_scope FROM hf_adsgram_task_log WHERE user_id=? AND block_id=? AND credited_at IS NULL
            AND armed_at>=UTC_TIMESTAMP()-INTERVAL ' . WAIZ_HEARNIFY_ADSGRAM_TASK_TTL_MINUTES . ' MINUTE ORDER BY id LIMIT 1 FOR UPDATE');
        $q->execute([$uid, $block]);
        $task = $q->fetch(PDO::FETCH_ASSOC) ?: null;
        $taskId = $task ? (int) $task['id'] : 0;
        if (!$taskId) { $db->commit(); return ['status' => 200, 'ok' => true, 'matched' => false, 'reason' => 'not_armed']; }
        $scope = waizHearnifyAdsgramTaskScope((string) $task['task_scope']);
        $q = $db->prepare('SELECT COUNT(*) FROM hf_adsgram_task_log WHERE user_id=? AND task_scope=? AND credited_at>=UTC_TIMESTAMP()-INTERVAL ? SECOND');
        $q->execute([$uid, $scope, WAIZ_HEARNIFY_ADSGRAM_TASK_GAP_SECONDS]);
        if ((int) $q->fetchColumn() > 0) { $db->commit(); return ['status' => 200, 'ok' => true, 'matched' => false, 'reason' => 'cooldown']; }
        if ($scope === 'conversion_hold') {
            $released = PointHoldService::releaseLocked($db, $uid, 'task');
            if (empty($released['ok'])) { $db->commit(); return ['status'=>200,'ok'=>true,'matched'=>false,'reason'=>'release_unavailable']; }
        }
        $update = $db->prepare('UPDATE hf_adsgram_task_log SET credited_at=UTC_TIMESTAMP() WHERE id=? AND credited_at IS NULL');
        $update->execute([$taskId]);
        $matched = $update->rowCount();
        $db->commit();
        return ['status' => 200, 'ok' => true, 'matched' => $matched === 1];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}
