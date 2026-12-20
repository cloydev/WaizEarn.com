<?php
declare(strict_types=1);
require_once __DIR__ . '/rewarded-providers.php';

function waizBonusPopupTable(string $app): string
{
    if (!in_array($app, ['learnify', 'hearnify'], true)) throw new InvalidArgumentException('Unknown task app.');
    return $app === 'hearnify' ? 'hf_bonus_popup_claims' : 'waiz_bonus_popup_claims';
}

function waizBonusPopupSchema(PDO $db, string $app = 'learnify'): void
{
    $table = waizBonusPopupTable($app);
    static $ready = [];
    $key = spl_object_id($db) . ':' . $app;
    if (isset($ready[$key]) || $db->inTransaction()) return;
    $db->exec("CREATE TABLE IF NOT EXISTS {$table} (
        token CHAR(64) PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, completed_at DATETIME NULL,
        started_at DATETIME NULL, abandoned_at DATETIME NULL,
        KEY bonus_user (user_id,completed_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $columns = $db->query("SHOW COLUMNS FROM {$table}")->fetchAll(PDO::FETCH_COLUMN);
    foreach (['started_at', 'abandoned_at'] as $column) {
        if (in_array($column, $columns, true)) continue;
        try { $db->exec("ALTER TABLE {$table} ADD {$column} DATETIME NULL"); }
        catch (PDOException $e) { if ((int) ($e->errorInfo[1] ?? 0) !== 1060) throw $e; }
    }
    $ready[$key] = true;
}

/** Only authenticated sponsor events complete tasks, even if the app was closed.
 * Preserve Monetag's ~38-hour callback retry window and the first confirmation's
 * timestamp. No DDL: mission reads can already be inside a reward transaction. */
function waizBonusPopupReconcile(PDO $db, string $app, ?int $uid = null, string $token = ''): int
{
    $table = waizBonusPopupTable($app);
    $events = $app === 'hearnify' ? 'hf_popup_confirmations' : 'monetag_popup_confirmations';
    if ($token !== '' && !preg_match('/^[a-f0-9]{64}$/D', $token)) return 0;
    if ($uid === null && $token === '') return 0;
    $where = ''; $args = [];
    if ($uid !== null) { $where .= ' AND c.user_id=?'; $args[] = $uid; }
    if ($token !== '') { $where .= ' AND c.token=?'; $args[] = $token; }
    try {
        $q = $db->prepare("UPDATE {$table} c SET completed_at=(
            SELECT MIN(e.created_at) FROM {$events} e WHERE e.token=c.token
            AND e.event_type IN ('impression','click') AND e.created_at>=c.created_at-INTERVAL 5 SECOND
        ) WHERE c.completed_at IS NULL AND c.created_at>=NOW()-INTERVAL 40 HOUR {$where}
          AND EXISTS (SELECT 1 FROM {$events} e WHERE e.token=c.token
            AND e.event_type IN ('impression','click') AND e.created_at>=c.created_at-INTERVAL 5 SECOND)");
        $q->execute($args);
        return $q->rowCount();
    } catch (PDOException $e) {
        if ($e->getCode() !== '42S02') throw $e;
        return 0; // Not installed yet; never hide an actual database failure.
    }
}

/** Bounds are Manila wall time; AdsGram task timestamps are stored in UTC. */
function waizBonusTaskCount(PDO $db, int $uid, string $from, ?string $until = null, bool $adsgramOnly = false, string $app = 'learnify'): int
{
    if (!in_array($app, ['learnify', 'hearnify'], true) || $uid <= 0) return 0;
    if ($app === 'hearnify') {
        // Hearnify's task table also feeds Hearn Cash, so ensure the scope
        // column exists before counting only Daily/Weekly bonus completions.
        require_once __DIR__ . '/adsgram-hearnify-tasks.php';
        if (!$db->inTransaction()) waizEnsureHearnifyAdsgramTaskSchema($db);
    }
    $count = 0;
    // Monetag's user-initiated popup tasks are retired. Keep this argument for
    // older callers, but every current task metric now counts AdsGram Task ads.
    $tables = $app === 'hearnify' ? ['hf_adsgram_task_log'] : ['adsgram_task_log','adsgram_task_rewards'];
    foreach ($tables as $table) {
        $column = in_array($table, ['waiz_bonus_popup_claims','hf_bonus_popup_claims'], true) ? 'completed_at' : 'credited_at';
        try {
            $bound = $column === 'credited_at' ? 'DATE_SUB(?,INTERVAL 8 HOUR)' : '?';
            $scopeFilter = $app === 'hearnify' ? " AND task_scope IN ('bonus','bonus_bubble')"
                : ($table === 'adsgram_task_log' ? " AND task_scope<>'conversion_hold'" : '');
            $q = $db->prepare("SELECT COUNT(*) FROM {$table} WHERE user_id=? AND {$column}>={$bound}{$scopeFilter}" . ($until ? " AND {$column}<{$bound}" : ''));
            $q->execute($until ? [$uid,$from,$until] : [$uid,$from]);
            $count += (int) $q->fetchColumn();
        } catch (PDOException $e) {
            if ($e->getCode() === '42S02') continue;
            // If a caller is inside a transaction before the DDL self-heal can
            // run, fail closed instead of mixing Hearn Cash records into tasks.
            if ($app === 'hearnify' && $e->getCode() === '42S22') return 0;
            throw $e;
        }
    }
    return $count;
}

/** Preparation is serialized across tabs. Starting/checking are hints, never reward proofs. */
function waizBonusPopup(PDO $db, string $app, int $uid, string $operation, string $token = ''): array
{
    if ($uid <= 0 || !in_array($app, ['learnify','hearnify'], true)) return ['ok'=>false,'msg'=>'Sign in to view tasks.'];
    return ['ok'=>true,'available'=>false,'daily'=>0,'weekly'=>0,
        'msg'=>'Monetag sponsor tasks have been retired. Use the AdsGram sponsor tasks in the app.'];
}
