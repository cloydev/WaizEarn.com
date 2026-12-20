<?php
declare(strict_types=1);
/**
 * Transactional email outbox (owner, 2026-11-28): withdrawal / redeem receipts, account-recovery codes and the
 * "account restored" notice for Learnify, Hearnify and Pald Earn.
 *
 * How a message travels
 *   1. Any app queues it with wzrMailQueue() — one row in the MAIN database (waiz_email_tx), rendered at once, keyed
 *      by a reference (receipt:learnify:W-123 …) so the same receipt can never be queued twice.
 *   2. It is sent only from the main site, with the Email Broadcast engine's own mail server and transport
 *      (shared/email-broadcast.php): the app asks right away (POST /mail-tx.php, which it never waits for), and the
 *      minute scheduler (telegram_schedule.php) sends whatever is still waiting. Hearnify and Pald Earn never load
 *      the main site's functions.php, so they never send by themselves.
 *   3. A row ends sent, failed (with the mail server's reason) or expired (a recovery code nobody could deliver in time).
 *      The message body is wiped as soon as a row ends — a recovery code never stays in the database.
 *
 * Accuracy rules (the same as the broadcast engine): a row is claimed before it is sent; an email the server did not
 * confirm after it left is "may have arrived" and never sent again; a recipient's own permanent refusal fails that row
 * only; server trouble only delays. A local copy (Windows / localhost) writes .eml files to protected/email-outbox-local/.
 */

require_once __DIR__ . '/app-dbs.php';
require_once __DIR__ . '/db-session.php';
require_once __DIR__ . '/account-mail-view.php';

const WZR_MAIL_PRIORITY = ['code' => 1, 'recovered' => 3, 'receipt' => 5];

/** The main database, with the collation every live connection needs (comparisons of bound values). */
function wzrMainDb(): ?PDO
{
    static $seen = [];
    $db = waizMainPdo();
    if (!$db instanceof PDO) return null;
    $id = spl_object_id($db);
    if (!isset($seen[$id])) { $seen[$id] = true; waizDbSessionInit($db, null); }
    return $db;
}

function wzrMailSchema(PDO $db): void
{
    static $done = [];
    if (isset($done[spl_object_id($db)]) || $db->inTransaction()) return;   // DDL would commit an open transaction
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_email_tx (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        ref VARCHAR(120) NOT NULL,
        app VARCHAR(12) NOT NULL,
        kind VARCHAR(16) NOT NULL,
        email VARCHAR(190) NOT NULL,
        email_hash CHAR(64) NOT NULL,
        subject VARCHAR(200) NOT NULL,
        html MEDIUMTEXT NOT NULL,
        txt MEDIUMTEXT NOT NULL,
        priority TINYINT UNSIGNED NOT NULL DEFAULT 5,
        status VARCHAR(12) NOT NULL DEFAULT 'pending',
        attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
        next_at INT UNSIGNED NOT NULL DEFAULT 0,
        expires_at INT UNSIGNED NOT NULL DEFAULT 0,
        locked_at INT UNSIGNED NOT NULL DEFAULT 0,
        sent_at INT UNSIGNED NOT NULL DEFAULT 0,
        created_at INT UNSIGNED NOT NULL DEFAULT 0,
        error VARCHAR(255) NOT NULL DEFAULT '',
        UNIQUE KEY uq_ref (ref),
        KEY idx_pick (status, priority, next_at, id),
        KEY idx_email (email_hash, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done[spl_object_id($db)] = true;
}

/**
 * Queue one email. $kind: code | receipt | recovered. Returns the row id (0 when it was already queued or the main
 * database is unreachable — the caller never fails because of an email). $ttl: a recovery code is useless after it.
 */
function wzrMailQueue(string $app, string $kind, string $ref, string $to, array $data, int $ttl = 0): int
{
    try {
        $to = strtolower(trim($to));
        if ($ref === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) return 0;
        $db = wzrMainDb();
        if (!$db) return 0;
        wzrMailSchema($db);
        $msg = wzrMailRender($app, $kind, $data);
        $now = time();
        $q = $db->prepare('INSERT IGNORE INTO waiz_email_tx (ref, app, kind, email, email_hash, subject, html, txt, priority, status, next_at, expires_at, created_at)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $q->execute([mb_substr($ref, 0, 120), $app, $kind, $to, hash('sha256', $to), mb_substr($msg['subject'], 0, 200), $msg['html'], $msg['text'],
                     WZR_MAIL_PRIORITY[$kind] ?? 5, 'pending', 0, $ttl > 0 ? $now + $ttl : 0, $now]);
        return $q->rowCount() === 1 ? (int) $db->lastInsertId() : 0;
    } catch (Throwable $e) {
        error_log('wzrMailQueue(' . $app . ',' . $kind . '): ' . $e->getMessage());
        return 0;
    }
}

/** Is anything waiting to be sent? Cheap — lets /mail-tx.php skip loading the main site when the answer is no. */
function wzrMailDue(): bool
{
    try {
        $db = wzrMainDb();
        if (!$db) return false;
        $q = $db->prepare("SELECT 1 FROM waiz_email_tx WHERE status = 'pending' AND next_at <= ? LIMIT 1");
        $q->execute([time()]);
        return (bool) $q->fetchColumn();
    } catch (Throwable $e) { return false; }   // no table yet: nothing was ever queued
}

/** What became of one queued email (for tests and support). */
function wzrMailRow(string $ref): ?array
{
    $db = wzrMainDb();
    if (!$db) return null;
    $q = $db->prepare('SELECT id, ref, app, kind, email, subject, status, attempts, error, sent_at, created_at FROM waiz_email_tx WHERE ref = ? LIMIT 1');
    $q->execute([$ref]);
    return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}

/**
 * Send what is waiting. MAIN SITE ONLY (functions.php loaded): /mail-tx.php and telegram_schedule.php call it.
 * One pass at a time (GET_LOCK), its own lock so a long broadcast never holds receipts back.
 */
function wzrMailFlush(int $limit = 6, float $budget = 10.0): array
{
    if (!function_exists('getDB')) return ['state' => 'no_platform', 'sent' => 0];
    require_once __DIR__ . '/email-broadcast.php';
    $db = getDB();
    wzrMailSchema($db);
    waizEmailSchema($db);
    if ((int) $db->query("SELECT GET_LOCK('waiz_email_tx', 0)")->fetchColumn() !== 1) return ['state' => 'busy', 'sent' => 0];
    try {
        return wzrMailFlushRun($db, max(1, min(30, $limit)), microtime(true) + max(1.0, min(30.0, $budget)));
    } finally {
        try { $db->query("SELECT RELEASE_LOCK('waiz_email_tx')"); } catch (Throwable $e) {}
    }
}

function wzrMailEnd(PDO $db, int $id, string $status, string $error = ''): void
{
    $db->prepare("UPDATE waiz_email_tx SET status = ?, error = ?, sent_at = ?, locked_at = 0, html = '', txt = '' WHERE id = ?")
       ->execute([$status, mb_substr($error, 0, 250), $status === 'sent' ? time() : 0, $id]);
}

function wzrMailRetry(PDO $db, int $id, int $attempts, string $error): void
{
    if ($attempts >= 5) { wzrMailEnd($db, $id, 'failed', $error); return; }
    $db->prepare("UPDATE waiz_email_tx SET status = 'pending', error = ?, locked_at = 0, next_at = ? WHERE id = ?")
       ->execute([mb_substr($error, 0, 250), time() + 60 * (2 ** max(0, $attempts - 1)), $id]);
}

function wzrMailFlushRun(PDO $db, int $limit, float $deadline): array
{
    $now = time();
    // A pass that died mid-send: the email may have left — never send it again.
    $db->prepare("UPDATE waiz_email_tx SET status = 'failed', error = 'Interrupted while sending; it may have arrived.', html = '', txt = '', locked_at = 0
                  WHERE status = 'sending' AND locked_at < ?")->execute([$now - 600]);
    // A recovery code nobody could deliver in time is useless: drop it (the player asks for a new one).
    $db->prepare("UPDATE waiz_email_tx SET status = 'expired', html = '', txt = '' WHERE status = 'pending' AND expires_at > 0 AND expires_at < ?")->execute([$now]);
    $pick = $db->prepare("SELECT id, ref, app, kind, email, subject, html, txt, attempts FROM waiz_email_tx
                          WHERE status = 'pending' AND next_at <= ? ORDER BY priority, id LIMIT " . $limit);
    $pick->execute([$now]);
    $rows = $pick->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return ['state' => 'idle', 'sent' => 0];

    $srv = waizEmailServer();
    $claim = $db->prepare("UPDATE waiz_email_tx SET status = 'sending', locked_at = ?, attempts = attempts + 1 WHERE id = ? AND status = 'pending'");
    $sent = 0;
    if (!$srv['ready']) {
        // No mail server in the dashboard or the config: the site's own sender (SMTP config, else PHP mail()).
        if ($srv['local'] || !function_exists('sendSystemEmail')) return ['state' => 'no_server', 'sent' => 0];
        foreach ($rows as $r) {
            if (microtime(true) > $deadline) break;
            $claim->execute([time(), (int) $r['id']]);
            if ($claim->rowCount() !== 1) continue;
            $ok = false;
            try { $ok = sendSystemEmail((string) $r['email'], (string) $r['subject'], (string) $r['txt'], (string) $r['html']); } catch (Throwable $e) {}
            if ($ok) { wzrMailEnd($db, (int) $r['id'], 'sent'); $sent++; try { waizEmailLogSent($db, 'tx'); } catch (Throwable $e) {} }
            else wzrMailRetry($db, (int) $r['id'], (int) $r['attempts'] + 1, 'The site mail sender could not send it.');
        }
        return ['state' => 'fallback', 'sent' => $sent];
    }
    // The server's per-minute ceiling is shared with campaigns. Receipts and codes skip the daily campaign cap.
    try { if (waizEmailLimits()['left_minute'] <= 0) return ['state' => 'limit', 'sent' => 0]; } catch (Throwable $e) {}

    $t = waizEmailTransport($srv);
    $err = $t->open();
    if ($err !== null) {
        $ids = implode(',', array_map(static fn($r) => (int) $r['id'], $rows));
        $db->exec('UPDATE waiz_email_tx SET next_at = ' . (time() + 90) . ' WHERE id IN (' . $ids . ") AND status = 'pending'");
        return ['state' => 'server', 'sent' => 0, 'reason' => waizEmailOpenMessage($err)];
    }
    try {
        foreach ($rows as $r) {
            if (microtime(true) > $deadline) break;
            $claim->execute([time(), (int) $r['id']]);
            if ($claim->rowCount() !== 1) continue;
            $one = $srv;
            $one['from_name'] = wzrMailBrand((string) $r['app'])['name'] . ' · WaizEarn';
            $mime = waizEmailMime($one, (string) $r['email'], (string) $r['subject'], (string) $r['html'], (string) $r['txt'],
                                  ['Auto-Submitted: auto-generated', 'X-Waiz-Mail: ' . preg_replace('/[^a-z]/', '', (string) $r['kind'])]);
            $res = $t->send((string) $srv['from_email'], (string) $r['email'], $mime);
            $v = waizEmailVerdict($res);
            $reply = (string) ($res['reply'] ?? '');
            if ($v === 'sent') { wzrMailEnd($db, (int) $r['id'], 'sent'); $sent++; try { waizEmailLogSent($db, 'tx'); } catch (Throwable $e) {} continue; }
            if ($v === 'unknown') { wzrMailEnd($db, (int) $r['id'], 'failed', 'The mail server did not confirm it; it may have arrived.'); continue; }
            if (in_array($v, ['recipient_fail', 'message_reject', 'sender'], true)) { wzrMailEnd($db, (int) $r['id'], 'failed', $reply ?: 'Refused by the mail server.'); continue; }
            if ($v === 'limit') {
                $db->prepare("UPDATE waiz_email_tx SET status = 'pending', attempts = GREATEST(attempts - 1, 0), locked_at = 0, next_at = ?, error = ? WHERE id = ?")
                   ->execute([time() + 900, mb_substr('Mail server limit: ' . $reply, 0, 250), (int) $r['id']]);
                break;
            }
            wzrMailRetry($db, (int) $r['id'], (int) $r['attempts'] + 1, $reply ?: 'Temporary mail server problem.');
            if ($v === 'conn_lost') break;
        }
    } finally { $t->close(); }
    return ['state' => 'ok', 'sent' => $sent];
}
