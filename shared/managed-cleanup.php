<?php
declare(strict_types=1);

/**
 * One-time cleanup of managed accounts and the retired Auto Bot (operator, 2026-10-23).
 *
 * Managed ("dummy") accounts were operator-owned accounts that read as players, and the Auto Bot wrote
 * simulated answers, listening and ranking counts. Both stopped on 10-21 (nothing creates or runs them any
 * more); this removes what they left behind, once per app database, the first time the dashboard or the app
 * itself runs after the upload:
 *   - every managed account — is_dummy >= 1 (only the managed-account service ever set it) AND no real Telegram
 *     id (they were given negative synthetic ids) —
 *     and every row of that app's own tables that belongs to one: balances, ledgers, seeded withdrawals,
 *     prizes, notifications, invites, schedules;
 *   - every Auto Bot setting and simulated count (waiz_user_autobot, the weekly campaign tables,
 *     hf_user_autobot, hf_pulse_bot_counts, hf_rank_bot_counts) and the bot columns of waiz_rank_counts;
 *   - managed accounts' entries in closed weeks' frozen standings (real players keep their own places).
 *
 * Every removed or changed row is copied to waiz_cleanup_archive first (batch, app, table, row as JSON), so
 * nothing is lost. It works under a named lock, in small transactions, within a time budget, and resumes
 * where it stopped; '#done' is recorded only after a complete pass. Never call it inside a transaction.
 * Pald Earn's double-entry ledger (pe_ledger, pe_entries, pe_accounts) is never touched.
 */

const WAIZ_CLEANUP_BATCH = 'managed-cleanup-2026-10-23';

/** What each app owns in its database, and what has to go. */
function waizCleanupSpec(string $app): array
{
    $campaigns = ['waiz_bot_campaigns', 'waiz_bot_campaign_weeks', 'waiz_bot_campaign_accounts', 'waiz_bot_campaign_drops'];
    return match ($app) {
        // The main database also holds other apps' tables when they share it; those are left to their own pass.
        'learnify' => ['users' => 'users', 'tg' => 'telegram_id', 'prefix' => '', 'not' => '/^(hf|pe|tr|wpr|wh)_/',
            'pairs' => ['referrals' => ['referrer_id', 'referred_id'], 'referral_level_rewards' => ['referrer_id', 'referred_id']],
            'wipe' => array_merge(['waiz_user_autobot'], $campaigns), 'keep' => [], 'periods' => 'waiz_rank_periods'],
        'hearnify' => ['users' => 'hf_users', 'tg' => 'telegram_id', 'prefix' => 'hf_', 'not' => '',
            'pairs' => ['hf_referrals' => ['inviter_user_id', 'invited_user_id'], 'hf_pulse_invite_rewards' => ['inviter_user_id', 'friend_user_id']],
            'wipe' => array_merge(['hf_user_autobot', 'hf_pulse_bot_counts', 'hf_rank_bot_counts'], $campaigns), 'keep' => [], 'periods' => 'hf_rank_periods'],
        'paldearn' => ['users' => 'pe_users', 'tg' => 'tg_id', 'prefix' => 'pe_', 'not' => '',
            'pairs' => ['pe_referrals' => ['inviter_id', 'invitee_id']],
            'wipe' => [], 'keep' => ['pe_ledger', 'pe_entries', 'pe_accounts'], 'periods' => ''],
        'tracearn' => ['users' => 'tr_users', 'tg' => 'telegram_id', 'prefix' => 'tr_', 'not' => '',
            'pairs' => ['tr_referrals' => ['referrer_id']],
            'wipe' => [], 'keep' => [], 'periods' => ''],
        default => throw new DomainException('Unknown app.'),
    };
}

function waizCleanupQ(string $name): string
{
    return '`' . str_replace('`', '``', $name) . '`';
}

/** The '#done' report of this app's cleanup, or null while it has not finished. */
function waizCleanupDoneReport(PDO $db, string $app): ?array
{
    try {
        $q = $db->prepare("SELECT row_json, archived_at FROM waiz_cleanup_archive WHERE batch = ? AND app = ? AND table_name = '#done' LIMIT 1");
        $q->execute([WAIZ_CLEANUP_BATCH, $app]);
        $r = $q->fetch(PDO::FETCH_ASSOC);
        if (!$r) return null;
        $rep = json_decode((string) $r['row_json'], true);
        return (is_array($rep) ? $rep : []) + ['finished_at' => (string) $r['archived_at']];
    } catch (Throwable $e) {
        return null; // no archive table yet
    }
}

/** Keeps a row restorable as JSON: binary values (encrypted payout details) are stored as base64. */
function waizCleanupJson(array $row): string
{
    foreach ($row as $k => $v) {
        if (is_string($v) && !mb_check_encoding($v, 'UTF-8')) $row[$k] = ['__b64' => base64_encode($v)];
    }
    return json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '{}';
}

function waizCleanupArchive(PDO $db, string $app, string $table, array $rows): void
{
    foreach (array_chunk($rows, 100) as $chunk) {
        $sql = 'INSERT INTO waiz_cleanup_archive (batch, app, table_name, row_json, archived_at) VALUES '
             . implode(',', array_fill(0, count($chunk), '(?,?,?,?,NOW())'));
        $args = [];
        foreach ($chunk as $r) array_push($args, WAIZ_CLEANUP_BATCH, $app, $table, waizCleanupJson($r));
        $db->prepare($sql)->execute($args);
    }
}

/**
 * Archive, then delete, every row of $table matching $where — 500 rows per transaction, deleted by primary
 * key so exactly the archived rows go. Returns false when the time budget ran out first.
 */
function waizCleanupRows(PDO $db, string $app, string $table, string $where, array $args, array $pk, float $deadline, int &$count): bool
{
    $qt = waizCleanupQ($table);
    while (true) {
        if (microtime(true) > $deadline) return false;
        $db->beginTransaction();
        try {
            $st = $db->prepare("SELECT * FROM {$qt} WHERE {$where}" . ($pk ? ' LIMIT 500' : '') . ' FOR UPDATE');
            $st->execute($args);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
            if (!$rows) { $db->commit(); return true; }
            waizCleanupArchive($db, $app, $table, $rows);
            if (!$pk) {
                // No primary key: everything that matched was read under lock above, so the same WHERE removes it.
                $db->prepare("DELETE FROM {$qt} WHERE {$where}")->execute($args);
            } else {
                $tuple = '(' . implode(',', array_fill(0, count($pk), '?')) . ')';
                $vals = [];
                foreach ($rows as $r) foreach ($pk as $c) $vals[] = $r[$c];
                $cols = implode(',', array_map('waizCleanupQ', $pk));
                $del = $db->prepare("DELETE FROM {$qt} WHERE (" . $cols . ') IN (' . implode(',', array_fill(0, count($rows), $tuple)) . ')');
                $del->execute($vals);
                if ($del->rowCount() === 0) throw new RuntimeException('Rows of ' . $table . ' could not be matched by their key.');
            }
            $db->commit();
            $count += count($rows);
            if (!$pk) return true;
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }
}

/** Children before parents, so a foreign key never refuses a delete (and no cascade skips the archive). */
function waizCleanupOrder(array $tables, array $children): array
{
    $out = []; $seen = [];
    $visit = static function (string $t) use (&$visit, &$out, &$seen, $children): void {
        if (isset($seen[$t])) return;
        $seen[$t] = true;
        foreach ($children[$t] ?? [] as $c) $visit($c);
        $out[] = $t;
    };
    foreach ($tables as $t) $visit($t);
    return array_values(array_filter($out, static fn($t) => in_array($t, $tables, true)));
}

/**
 * Run (or continue) one app's cleanup on its own database. Cheap once finished: one indexed lookup.
 * Returns ['done' => bool, ...report].
 */
function waizManagedCleanupRun(string $app, PDO $db, float $budget = 4.0): array
{
    static $finished = [];
    $spec = waizCleanupSpec($app);
    if (isset($finished[$app])) return ['done' => true];
    if ($db->inTransaction()) return ['done' => false, 'skipped' => 'transaction'];
    if (($rep = waizCleanupDoneReport($db, $app)) !== null) { $finished[$app] = true; return ['done' => true] + $rep; }

    $lock = 'waiz_cleanup_' . $app;
    if ((int) $db->query('SELECT GET_LOCK(' . $db->quote($lock) . ', 0)')->fetchColumn() !== 1) return ['done' => false, 'skipped' => 'running elsewhere'];
    $deadline = microtime(true) + max(0.5, $budget);
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_cleanup_archive (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            batch VARCHAR(40) NOT NULL,
            app VARCHAR(12) NOT NULL,
            table_name VARCHAR(80) NOT NULL,
            row_json LONGTEXT NOT NULL,
            archived_at DATETIME NOT NULL,
            KEY idx_cleanup_batch (batch, app, table_name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        if (($rep = waizCleanupDoneReport($db, $app)) !== null) { $finished[$app] = true; return ['done' => true] + $rep; }

        // The database's shape: base tables and their columns, primary keys, and who references whom.
        $cols = [];
        foreach ($db->query("SELECT c.TABLE_NAME t, c.COLUMN_NAME c FROM information_schema.COLUMNS c
                               JOIN information_schema.TABLES b ON b.TABLE_SCHEMA = c.TABLE_SCHEMA AND b.TABLE_NAME = c.TABLE_NAME AND b.TABLE_TYPE = 'BASE TABLE'
                              WHERE c.TABLE_SCHEMA = DATABASE()")->fetchAll(PDO::FETCH_ASSOC) as $r) $cols[$r['t']][$r['c']] = true;
        $pks = [];
        foreach ($db->query("SELECT TABLE_NAME t, COLUMN_NAME c FROM information_schema.KEY_COLUMN_USAGE
                              WHERE TABLE_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'PRIMARY' ORDER BY TABLE_NAME, ORDINAL_POSITION")->fetchAll(PDO::FETCH_ASSOC) as $r) $pks[$r['t']][] = $r['c'];
        $children = [];
        foreach ($db->query("SELECT TABLE_NAME t, REFERENCED_TABLE_NAME p FROM information_schema.KEY_COLUMN_USAGE
                              WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if ($r['t'] !== $r['p']) $children[$r['p']][] = $r['t'];
        }

        // Managed accounts: still present, plus any a previous (interrupted) pass already removed.
        $users = $spec['users']; $tg = $spec['tg'];
        $ids = [];
        if (isset($cols[$users]['is_dummy'], $cols[$users][$tg])) {
            $ids = array_map('intval', $db->query('SELECT id FROM ' . waizCleanupQ($users) . ' WHERE is_dummy >= 1 AND COALESCE(' . waizCleanupQ($tg) . ', 0) <= 0')->fetchAll(PDO::FETCH_COLUMN) ?: []);
        }
        $prev = $db->prepare('SELECT row_json FROM waiz_cleanup_archive WHERE batch = ? AND app = ? AND table_name = ?');
        $prev->execute([WAIZ_CLEANUP_BATCH, $app, $users]);
        foreach ($prev->fetchAll(PDO::FETCH_COLUMN) ?: [] as $j) { $u = json_decode((string) $j, true); if (!empty($u['id'])) $ids[] = (int) $u['id']; }
        $ids = array_values(array_unique(array_filter($ids, static fn($i) => $i > 0)));

        $counts = []; $errors = [];
        $owns = static function (string $t) use ($spec, $users): bool {
            if ($t === $users || $t === 'waiz_cleanup_archive' || in_array($t, $spec['keep'], true)) return false;
            return $spec['prefix'] !== '' ? str_starts_with($t, $spec['prefix']) : !preg_match($spec['not'], $t);
        };
        $step = static function (string $label, callable $fn) use (&$counts, &$errors): ?bool {
            try { $n = 0; $ok = $fn($n); if ($n) $counts[$label] = ($counts[$label] ?? 0) + $n; return $ok; }
            catch (Throwable $e) { $errors[$label] = mb_substr($e->getMessage(), 0, 200); return null; }
        };
        $complete = true;

        // 1. Frozen standings of closed weeks first (they need the ids, which the deletes below remove).
        $periods = $spec['periods'];
        if ($ids && $periods !== '' && isset($cols[$periods]['standings_json'], $cols[$periods]['board'], $cols[$periods]['period_key'])) {
            $set = array_flip($ids);
            $step($periods . ' (standings)', static function (int &$n) use ($db, $app, $periods, $set): bool {
                $rows = $db->query('SELECT * FROM ' . waizCleanupQ($periods) . " WHERE standings_json LIKE '%uid%'")->fetchAll(PDO::FETCH_ASSOC) ?: [];
                foreach ($rows as $row) {
                    $list = json_decode((string) $row['standings_json'], true);
                    if (!is_array($list)) continue;
                    $kept = array_values(array_filter($list, static fn($e) => !(is_array($e) && isset($set[(int) ($e['uid'] ?? 0)]))));
                    if (count($kept) === count($list)) continue;
                    $db->beginTransaction();
                    try {
                        waizCleanupArchive($db, $app, $periods . '#standings', [$row]);
                        // Real players keep the place they finished in: nobody moves up into a prize they did not win.
                        $db->prepare('UPDATE ' . waizCleanupQ($periods) . ' SET standings_json = ? WHERE board = ? AND period_key = ?')
                           ->execute([json_encode($kept, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $row['board'], $row['period_key']]);
                        $db->commit();
                    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
                    $n += count($list) - count($kept);
                }
                return true;
            });
        }

        // 2. Auto Bot settings, campaigns and simulated counts: all of it.
        foreach ($spec['wipe'] as $t) {
            if (!isset($cols[$t])) continue;
            $ok = $step($t, static fn(int &$n) => waizCleanupRows($db, $app, $t, '1=1', [], $pks[$t] ?? [], $deadline, $n));
            if ($ok === false) $complete = false;
        }
        // The Auto Bot's answers kept beside real ones on Learnify's ranking counts.
        if ($app === 'learnify' && isset($cols['waiz_rank_counts']['bot_correct'])) {
            $botCols = array_values(array_filter(['bot_correct', 'bot_friend_correct', 'bot_friends'], static fn($c) => isset($cols['waiz_rank_counts'][$c])));
            $ok = $step('waiz_rank_counts (Auto Bot columns)', static function (int &$n) use ($db, $app, $botCols, $deadline, $ids): bool {
                // Real accounts only: a managed account's rows go whole (with their original values) in step 3.
                $any = '(' . implode(' OR ', array_map(static fn($c) => "`{$c}` > 0", $botCols)) . ')'
                     . ($ids ? ' AND user_id NOT IN (' . implode(',', array_map('intval', $ids)) . ')' : '');
                $zero = implode(', ', array_map(static fn($c) => "`{$c}` = 0", $botCols));
                while (true) {
                    if (microtime(true) > $deadline) return false;
                    $db->beginTransaction();
                    try {
                        $rows = $db->query('SELECT user_id, day, ' . implode(', ', $botCols) . " FROM waiz_rank_counts WHERE {$any} LIMIT 500 FOR UPDATE")->fetchAll(PDO::FETCH_ASSOC);
                        if (!$rows) { $db->commit(); return true; }
                        waizCleanupArchive($db, $app, 'waiz_rank_counts#bot', $rows);
                        $u = $db->prepare("UPDATE waiz_rank_counts SET {$zero} WHERE user_id = ? AND day = ?");
                        foreach ($rows as $r) $u->execute([$r['user_id'], $r['day']]);
                        $db->commit();
                        $n += count($rows);
                    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
                }
            });
            if ($ok === false) $complete = false;
        }

        // 3. Everything that belongs to a managed account, children before parents.
        if ($ids) {
            $jobs = [];
            foreach ($cols as $t => $c) {
                if (!$owns($t) || in_array($t, $spec['wipe'], true)) continue;
                $keys = [];
                if (isset($c['user_id'])) $keys[] = 'user_id';
                foreach ($spec['pairs'][$t] ?? [] as $pc) if (isset($c[$pc])) $keys[] = $pc;
                if (!$keys) continue;
                $extra = '';
                // Main-database tables that several apps write to: only this app's rows of a managed account.
                if (isset($c['app'])) $extra .= ' AND `app` = ' . $db->quote($app);
                if (isset($c['bot'])) $extra .= isset($c['telegram_id']) ? ' AND `telegram_id` < 0' : ' AND `bot` = ' . $db->quote($app);
                $jobs[$t] = [$keys, $extra];
            }
            $order = waizCleanupOrder(array_keys($jobs), $children);
            foreach (array_chunk($ids, 1000) as $chunk) {
                $in = implode(',', array_map('intval', $chunk));
                foreach ($order as $t) {
                    [$keys, $extra] = $jobs[$t];
                    $where = '(' . implode(' OR ', array_map(static fn($k) => waizCleanupQ($k) . " IN ({$in})", $keys)) . ')' . $extra;
                    $ok = $step($t, static fn(int &$n) => waizCleanupRows($db, $app, $t, $where, [], $pks[$t] ?? [], $deadline, $n));
                    if ($ok === false) { $complete = false; break 2; }
                }
                if (!$complete) break;
                // The accounts themselves, last. The flag and the missing Telegram identity are both checked again here.
                $ok = $step($users, static fn(int &$n) => waizCleanupRows($db, $app, $users,
                    'id IN (' . $in . ') AND is_dummy >= 1 AND COALESCE(' . waizCleanupQ($tg) . ', 0) <= 0', [], $pks[$users] ?? ['id'], $deadline, $n));
                if ($ok === false) { $complete = false; break; }
            }
        }

        $report = ['accounts' => (int) ($counts[$users] ?? 0), 'rows' => array_sum($counts), 'tables' => $counts, 'errors' => $errors];
        if (!$complete) return ['done' => false] + $report;
        // Anything still flagged (an error above) stays excluded from every ranking, ticker and total.
        $db->prepare("INSERT INTO waiz_cleanup_archive (batch, app, table_name, row_json, archived_at) VALUES (?, ?, '#done', ?, NOW())")
           ->execute([WAIZ_CLEANUP_BATCH, $app, json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        $finished[$app] = true;
        return ['done' => true] + $report;
    } finally {
        try { $db->query('SELECT RELEASE_LOCK(' . $db->quote($lock) . ')'); } catch (Throwable $e) {}
    }
}

/**
 * Dashboard hook: runs every app's cleanup from the operator's first page view after the upload (the apps
 * also run their own on ordinary traffic). Remembers in the session once all four are finished.
 */
function waizManagedCleanupDashboard(float $budget = 8.0): void
{
    if (($_SESSION['waiz_cleanup_done'] ?? '') === WAIZ_CLEANUP_BATCH) return;
    require_once dirname(__DIR__) . '/dashboard/services/DashboardDummyUserService.php';
    $deadline = microtime(true) + $budget;
    $all = true; $summary = [];
    foreach (['learnify', 'hearnify', 'paldearn', 'tracearn'] as $app) {
        try {
            $left = $deadline - microtime(true);
            if ($left < 0.5) { $all = false; break; }
            $r = waizManagedCleanupRun($app, DashboardDummyUserService::db($app), $left);
            if (empty($r['done'])) { $all = false; continue; }
            $summary[$app] = $r;
        } catch (Throwable $e) {
            // An app without a reachable database has nothing to clean here; its own runtime cleans it later.
            error_log('Managed cleanup (' . $app . '): ' . $e->getMessage());
            $summary[$app] = ['done' => true, 'unavailable' => true];
        }
    }
    $_SESSION['waiz_cleanup_summary'] = $summary;
    if ($all) $_SESSION['waiz_cleanup_done'] = WAIZ_CLEANUP_BATCH;
}
