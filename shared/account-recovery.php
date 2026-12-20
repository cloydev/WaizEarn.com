<?php
declare(strict_types=1);
/**
 * Receipt emails + account recovery (owner, 2026-11-28) — the part Learnify, Hearnify and Pald Earn share.
 *
 *   Receipts: every redeem / withdrawal request needs an email. The request may carry one (receipt_email); otherwise
 *   the account's saved email is used; with neither, the app answers RECEIPT_EMAIL_REQUIRED and the app's screen asks
 *   for it (shared/account-recovery.js) and sends the same request again. Every email an account uses is remembered
 *   (waiz_acct_emails) — that is what lets the account be recovered later.
 *
 *   Recovery (Settings › About › Recover my old account): a player who lost a Telegram account (deleted, or banned by
 *   Telegram) opens the app on a new Telegram account, enters the email the old account used, receives a 6-digit
 *   code and enters it. The OLD account then opens on the NEW Telegram account — all its points, cash and history
 *   exactly as they were — and whatever the fresh account had is added to it with ledger rows on both sides; the
 *   fresh account closes. Each app's adapter does that in its own database, in one transaction (see WzrAdapter).
 *
 * Rules (decided 2026-11-28, see the report): an account the team suspended, a dummy, a staff account or one already
 * merged is never restored; an old account is restored at most once in 7 days; recovery runs from a FRESH account
 * (made in the last 30 days, no cash-out in progress); a code works 10 minutes, 5 tries; one code a minute, 5 a day
 * per Telegram account and 5 a day per email. Codes are stored hashed and sent through shared/account-mail.php.
 *
 * Tables (MAIN database, every app reaches it through waizMainPdo): waiz_acct_emails, waiz_acct_recovery.
 */

require_once __DIR__ . '/account-mail.php';

const WZR_CODE_TTL = 600;
const WZR_CODE_TRIES = 5;
const WZR_RESEND_GAP = 60;
const WZR_DAY_CODES_TG = 5;
const WZR_DAY_CODES_EMAIL = 5;
const WZR_VERIFIED_TTL = 900;
const WZR_OLD_COOLDOWN = 7 * 86400;
const WZR_FRESH_DAYS = 30;
const WZR_DAY_EMAIL_SAVES = 6;

final class WzrError extends DomainException
{
    public function __construct(public readonly string $key, public readonly array $vars = [])
    {
        parent::__construct($key);
    }
}

/**
 * One app's side of a recovery. Every method reads or writes that app's own database only.
 */
interface WzrAdapter
{
    /** learnify | hearnify | paldearn */
    public function app(): string;

    /**
     * One account as recovery sees it, or null. Keys: id, tg_id, name, username, created (unix), seen (unix),
     * state (active | suspended | merged | dummy | staff), balances ([[key, label, amount, text], ...] non-zero only).
     */
    public function account(int $id): ?array;

    /**
     * What a merge would move out of this (fresh) account, in the same shape as account()['balances']: balances
     * capped at what their own ledgers explain — the screen shows exactly what will arrive.
     */
    public function movable(int $id): array;

    /** Accounts whose own sign-in email is $email (Learnify's website accounts); [] in the other apps. */
    public function accountsWithEmail(string $email): array;

    /** Cash-outs of this account still in progress (requested, in review, being sent). */
    public function openCashouts(int $id): int;

    /** The account this Telegram id opens today, 0 when none. */
    public function telegramAccount(int $tgId): int;

    /**
     * The old account now opens on $ctx['tg_id']; the fresh account ($freshId, 0 = none) folds into it and closes.
     * One transaction in the app's database; a repeat answers already = true. Returns ['moved' => balances, 'already' => bool].
     */
    public function merge(int $oldId, int $freshId, array $ctx): array;

    /** This request's session now belongs to the restored account. */
    public function signIn(int $oldId, array $ctx): void;
}

/* =================================================================== emails */

/** Lower-case, trimmed, no "mailto:", no spaces or invisible characters. */
function wzrEmailClean(string $raw): string
{
    $e = (string) preg_replace('/[\s\x{200B}-\x{200D}\x{FEFF}]+/u', '', $raw);
    $e = (string) preg_replace('/^mailto:/i', '', $e);
    return strtolower(trim($e, " \t\n\r\0\x0B<>\"'.,;"));
}

function wzrEmailHash(string $email): string { return hash('sha256', wzrEmailClean($email)); }

/** "ju•••@gmail.com" — enough for the owner to recognise, not enough to read off a screen. */
function wzrEmailMask(string $email): string
{
    [$a, $d] = array_pad(explode('@', wzrEmailClean($email), 2), 2, '');
    $keep = mb_strlen($a) <= 3 ? 1 : 2;
    return mb_substr($a, 0, $keep) . '•••@' . $d;
}

/** A well-known mailbox the address is one or two typing slips away from ("gmial.com" → "gmail.com"). */
function wzrEmailSuggest(string $email): string
{
    [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
    if ($local === '' || $domain === '') return '';
    $known = ['gmail.com', 'yahoo.com', 'yahoo.com.ph', 'outlook.com', 'hotmail.com', 'icloud.com', 'live.com', 'ymail.com',
              'mail.com', 'aol.com', 'msn.com', 'protonmail.com', 'proton.me', 'gmx.com', 'me.com', 'rocketmail.com'];
    if (in_array($domain, $known, true)) return '';
    $best = ''; $bestD = 3;
    foreach ($known as $k) {
        $d = levenshtein($domain, $k);
        if ($d < $bestD) { $best = $k; $bestD = $d; }
    }
    // gmail.co / gmail.con / gmail.cmo: same name, broken ending
    if ($best === '' && preg_match('/^(gmail|yahoo|outlook|hotmail|icloud)\.(co|con|cm|cmo|om|comm|vom|xom|c0m)$/', $domain, $m)) $best = $m[1] . '.com';
    return $best !== '' && $bestD <= 2 ? $local . '@' . $best : '';
}

/**
 * ['ok' => true, 'email' => …] or ['ok' => false, 'key' => EMAIL_REQUIRED | EMAIL_INVALID | EMAIL_TYPO, 'suggest' => …].
 * $confirmed: the player already saw the suggestion and kept their own spelling.
 */
function wzrEmailCheck(string $raw, bool $confirmed = false): array
{
    $e = wzrEmailClean($raw);
    if ($e === '') return ['ok' => false, 'key' => 'EMAIL_REQUIRED'];
    if (strlen($e) > 190 || !filter_var($e, FILTER_VALIDATE_EMAIL) || substr_count($e, '@') !== 1) return ['ok' => false, 'key' => 'EMAIL_INVALID'];
    [$local, $domain] = explode('@', $e, 2);
    if (strlen($local) > 64 || !preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*\.[a-z]{2,24}$/', $domain)
        || preg_match('/(^|\.)(example\.(com|org|net)|test|invalid|localhost)$/', $domain)) return ['ok' => false, 'key' => 'EMAIL_INVALID'];
    if (!$confirmed && ($s = wzrEmailSuggest($e)) !== '') return ['ok' => false, 'key' => 'EMAIL_TYPO', 'suggest' => $s];
    return ['ok' => true, 'email' => $e];
}

/* =================================================================== schema */

function wzrDb(): PDO
{
    $db = wzrMainDb();
    if (!$db) throw new WzrError('RECOVERY_UNAVAILABLE');
    wzrSchema($db);
    return $db;
}

function wzrSchema(PDO $db): void
{
    static $done = [];
    if (isset($done[spl_object_id($db)]) || $db->inTransaction()) return;
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_acct_emails (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        app VARCHAR(12) NOT NULL,
        user_id BIGINT UNSIGNED NOT NULL,
        email VARCHAR(190) NOT NULL,
        email_hash CHAR(64) NOT NULL,
        source VARCHAR(12) NOT NULL DEFAULT 'receipt',
        uses INT UNSIGNED NOT NULL DEFAULT 0,
        first_at INT UNSIGNED NOT NULL DEFAULT 0,
        last_at INT UNSIGNED NOT NULL DEFAULT 0,
        UNIQUE KEY uq_app_user_email (app, user_id, email_hash),
        KEY idx_app_email (app, email_hash),
        KEY idx_app_user (app, user_id, last_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_acct_recovery (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        app VARCHAR(12) NOT NULL,
        tg_id BIGINT NOT NULL,
        target_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        email VARCHAR(190) NOT NULL,
        email_hash CHAR(64) NOT NULL,
        code_hash VARCHAR(255) NOT NULL,
        tries TINYINT UNSIGNED NOT NULL DEFAULT 0,
        status VARCHAR(12) NOT NULL DEFAULT 'sent',
        candidates VARCHAR(500) NOT NULL DEFAULT '',
        chosen_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        result_json TEXT NULL,
        created_at INT UNSIGNED NOT NULL DEFAULT 0,
        expires_at INT UNSIGNED NOT NULL DEFAULT 0,
        verified_at INT UNSIGNED NOT NULL DEFAULT 0,
        done_at INT UNSIGNED NOT NULL DEFAULT 0,
        KEY idx_app_tg (app, tg_id, created_at),
        KEY idx_app_email (app, email_hash, created_at),
        KEY idx_app_done (app, status, chosen_user_id, done_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done[spl_object_id($db)] = true;
}

/* ============================================================ email links */

/** Remember that this account uses this email (a cash-out, the email sheet, a recovery). */
function wzrLinkEmail(string $app, int $uid, string $email, string $source = 'receipt', bool $use = false): void
{
    if ($uid <= 0 || $email === '') return;
    $db = wzrDb();
    $now = time();
    $db->prepare('INSERT INTO waiz_acct_emails (app, user_id, email, email_hash, source, uses, first_at, last_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                  ON DUPLICATE KEY UPDATE uses = uses + VALUES(uses), last_at = VALUES(last_at)')
       ->execute([$app, $uid, $email, wzrEmailHash($email), $source, $use ? 1 : 0, $now, $now]);
}

/** The email this account used last, '' when none. */
function wzrSavedEmail(string $app, int $uid): string
{
    if ($uid <= 0) return '';
    try {
        $q = wzrDb()->prepare('SELECT email FROM waiz_acct_emails WHERE app = ? AND user_id = ? ORDER BY last_at DESC, id DESC LIMIT 1');
        $q->execute([$app, $uid]);
        return (string) ($q->fetchColumn() ?: '');
    } catch (Throwable $e) { error_log('wzrSavedEmail: ' . $e->getMessage()); return ''; }
}

/** The email sheet (and Settings): save the account's receipt email. Returns the masked address. */
function wzrSaveEmail(string $app, int $uid, string $raw, bool $confirmed = false): array
{
    $chk = wzrEmailCheck($raw, $confirmed);
    if (!$chk['ok']) throw new WzrError($chk['key'], ['suggest' => $chk['suggest'] ?? '']);
    $db = wzrDb();
    $q = $db->prepare('SELECT COUNT(*) FROM waiz_acct_emails WHERE app = ? AND user_id = ? AND first_at >= ? AND email_hash <> ?');
    $q->execute([$app, $uid, time() - 86400, wzrEmailHash($chk['email'])]);
    if ((int) $q->fetchColumn() >= WZR_DAY_EMAIL_SAVES) throw new WzrError('EMAIL_DAY_LIMIT');
    wzrLinkEmail($app, $uid, $chk['email'], 'settings');
    return ['email' => wzrEmailMask($chk['email'])];
}

/**
 * The address a cash-out's receipt goes to — call it BEFORE the cash-out changes anything.
 * $provided: the request's receipt_email ('' when the screen sent none). $accountEmail: the account's own sign-in
 * email (Learnify website accounts), used only when nothing else is known. Throws RECEIPT_EMAIL_REQUIRED /
 * EMAIL_INVALID / EMAIL_TYPO, which the app turns into its usual error answer.
 */
function wzrReceiptEmail(string $app, int $uid, string $provided = '', bool $confirmed = false, string $accountEmail = ''): string
{
    if (trim($provided) !== '') {
        $chk = wzrEmailCheck($provided, $confirmed);
        if (!$chk['ok']) throw new WzrError($chk['key'], ['suggest' => $chk['suggest'] ?? '']);
        wzrLinkEmail($app, $uid, $chk['email'], 'receipt');
        return $chk['email'];
    }
    $saved = wzrSavedEmail($app, $uid);
    if ($saved !== '') return $saved;
    if ($accountEmail !== '') {
        $chk = wzrEmailCheck($accountEmail, true);
        if ($chk['ok']) { wzrLinkEmail($app, $uid, $chk['email'], 'account'); return $chk['email']; }
    }
    throw new WzrError('RECEIPT_EMAIL_REQUIRED');
}

/**
 * Queue the receipt of a request that is now saved. Never throws: a request is never undone because of an email.
 * $d: ref (W-123 / HF-… / public id), kind (redeem|withdraw), receive, spent?, gross?, fee?, method, to, holder?, auto?
 * Returns what the app adds to its answer: ['to' => masked address] (the screen shows it and asks for it to be sent now).
 */
function wzrQueueReceipt(string $app, int $uid, string $email, array $d): array
{
    try {
        if ($email === '' || (string) ($d['ref'] ?? '') === '') return [];
        wzrMailQueue($app, 'receipt', 'receipt:' . $app . ':' . $d['ref'], $email, $d + ['ts' => time()]);
        wzrLinkEmail($app, $uid, $email, 'receipt', true);
        return ['to' => wzrEmailMask($email)];
    } catch (Throwable $e) { error_log('wzrQueueReceipt(' . $app . '): ' . $e->getMessage()); return []; }
}

/* ================================================================ recovery */

/** English for every refusal; the apps translate the same phrases (shared/translations/96-recovery.php, Pald Earn's pack). */
function wzrMessage(string $key): string
{
    return [
        'EMAIL_REQUIRED' => 'Enter your email address.',
        'EMAIL_INVALID' => 'Check your email address. It does not look right.',
        'EMAIL_TYPO' => 'Check your email address. Did you mean the one below?',
        'EMAIL_DAY_LIMIT' => 'You changed your email many times today. Try again tomorrow.',
        'RECEIPT_EMAIL_REQUIRED' => 'Add your email to get a receipt for this request.',
        'RECOVERY_NOT_FOUND' => 'No account here uses this email. Enter the email your old account used for withdrawal receipts.',
        'RECOVERY_WAIT' => 'Please wait a moment before asking for another code.',
        'RECOVERY_DAY_LIMIT' => 'You asked for 5 codes today. Try again tomorrow.',
        'RECOVERY_EMAIL_LIMIT' => 'This email got 5 codes today. Try again tomorrow.',
        'RECOVERY_CODE_FORMAT' => 'Enter the 6 digits from the email.',
        'RECOVERY_CODE_WRONG' => 'That code is not right. Check the email and try again.',
        'RECOVERY_CODE_EXPIRED' => 'This code has expired. Ask for a new one.',
        'RECOVERY_CODE_LOCKED' => 'Too many wrong tries. Ask for a new code.',
        'RECOVERY_NO_REQUEST' => 'Start again: enter your email to get a new code.',
        'RECOVERY_OLD_SUSPENDED' => 'That account was closed by our team, so it cannot be restored. Please contact support.',
        'RECOVERY_OLD_PROTECTED' => 'That account cannot be restored here. Please contact support.',
        'RECOVERY_OLD_MERGED' => 'That account was already moved into another account.',
        'RECOVERY_OLD_RECENT' => 'That account was restored less than 7 days ago. Please contact support.',
        'RECOVERY_SAME' => 'This is already your account.',
        'RECOVERY_TARGET_OLD' => 'Recovery works from a new account made in the last 30 days. Please contact support.',
        'RECOVERY_TARGET_PENDING' => 'This account has a withdrawal in progress. Recover after it is paid or declined.',
        'RECOVERY_TARGET_RESTORED' => 'This account was already used for a recovery. Please contact support.',
        'RECOVERY_TARGET_BLOCKED' => 'This account cannot recover another account. Please contact support.',
        'RECOVERY_TG_TAKEN' => 'This Telegram account already has an account here. Open Settings › About to recover from there.',
        'RECOVERY_FAILED' => 'Your account could not be restored right now. Nothing was changed. Please try again.',
        'RECOVERY_UNAVAILABLE' => 'Account recovery is not available right now. Please try again later.',
    ][$key] ?? 'That did not work. Please try again.';
}

/** The answer every app sends back for a refusal: code, English message and the extras the screen needs. */
function wzrErrorPayload(Throwable $e): array
{
    if ($e instanceof WzrError) {
        return ['code' => $e->key, 'message' => wzrMessage($e->key)] + array_filter($e->vars, static fn($v) => $v !== '' && $v !== null);
    }
    error_log('account recovery: ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine());
    return ['code' => 'RECOVERY_FAILED', 'message' => wzrMessage('RECOVERY_FAILED')];
}

function wzrRecent(PDO $db, string $sql, array $args): int
{
    $q = $db->prepare($sql);
    $q->execute($args);
    return (int) $q->fetchColumn();
}

/** Why this old account cannot be restored into $ctx, '' when it can. */
function wzrOldProblem(WzrAdapter $a, PDO $db, ?array $old, array $ctx): string
{
    if (!$old) return 'RECOVERY_NOT_FOUND';
    if ((int) $old['tg_id'] === (int) $ctx['tg_id'] || (int) $old['id'] === (int) ($ctx['user_id'] ?? 0)) return 'RECOVERY_SAME';
    $state = (string) ($old['state'] ?? 'active');
    if ($state === 'suspended') return 'RECOVERY_OLD_SUSPENDED';
    if ($state === 'merged') return 'RECOVERY_OLD_MERGED';
    if ($state !== 'active') return 'RECOVERY_OLD_PROTECTED';
    if (wzrRecent($db, "SELECT COUNT(*) FROM waiz_acct_recovery WHERE app = ? AND status = 'done' AND chosen_user_id = ? AND done_at >= ?",
                  [$a->app(), (int) $old['id'], time() - WZR_OLD_COOLDOWN]) > 0) return 'RECOVERY_OLD_RECENT';
    return '';
}

/** Why the account asking (fresh, or none in gate mode) cannot receive a recovery, '' when it can. */
function wzrTargetProblem(WzrAdapter $a, PDO $db, array $ctx): string
{
    $uid = (int) ($ctx['user_id'] ?? 0);
    $tg = (int) $ctx['tg_id'];
    if (wzrRecent($db, "SELECT COUNT(*) FROM waiz_acct_recovery WHERE app = ? AND status = 'done' AND tg_id = ? AND done_at >= ?",
                  [$a->app(), $tg, time() - WZR_OLD_COOLDOWN]) > 0) return 'RECOVERY_TARGET_RESTORED';
    if ($uid <= 0) return $a->telegramAccount($tg) > 0 ? 'RECOVERY_TG_TAKEN' : '';
    $me = $a->account($uid);
    if (!$me || (string) $me['state'] !== 'active' || (int) $me['tg_id'] !== $tg) return 'RECOVERY_TARGET_BLOCKED';
    if ((int) $me['created'] < time() - WZR_FRESH_DAYS * 86400) return 'RECOVERY_TARGET_OLD';
    if (wzrRecent($db, "SELECT COUNT(*) FROM waiz_acct_recovery WHERE app = ? AND status = 'done' AND chosen_user_id = ? AND done_at >= ?",
                  [$a->app(), $uid, time() - WZR_FRESH_DAYS * 86400]) > 0) return 'RECOVERY_TARGET_RESTORED';
    if ($a->openCashouts($uid) > 0) return 'RECOVERY_TARGET_PENDING';
    return '';
}

/**
 * "Join to continue" (shared/social-membership.php) remembers joins per (account, Telegram id). The new Telegram account
 * already joined as the fresh account: its verified joins and onboarding move to the restored account (replacing the
 * lost Telegram account's), so the player is not asked to join again; the social rewards it already claimed are
 * recorded on the restored account too, so the same task never pays twice. Runs inside the adapter's transaction
 * (no DDL); an app that never used social tasks has no tables — nothing to move.
 */
function wzrCarrySocial(PDO $db, int $freshId, int $oldId, int $tg): void
{
    if ($freshId <= 0 || $oldId <= 0 || $tg <= 0) return;
    try {
        $q = $db->prepare('SELECT task_key, telegram_id, state, checked_at, verified_bot, target_chat FROM waiz_social_members WHERE user_id = ? AND telegram_id = ?');
        $q->execute([$freshId, $tg]);
        $up = $db->prepare('INSERT INTO waiz_social_members (user_id, task_key, telegram_id, state, checked_at, verified_bot, target_chat) VALUES (?, ?, ?, ?, ?, ?, ?)
                            ON DUPLICATE KEY UPDATE telegram_id = VALUES(telegram_id), state = VALUES(state), checked_at = VALUES(checked_at),
                                                    verified_bot = VALUES(verified_bot), target_chat = VALUES(target_chat)');
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) $up->execute([$oldId, $r['task_key'], $r['telegram_id'], $r['state'], $r['checked_at'], $r['verified_bot'], $r['target_chat']]);
        $o = $db->prepare('SELECT completed_at, requirements_json FROM waiz_social_onboarding WHERE user_id = ? AND telegram_id = ?');
        $o->execute([$freshId, $tg]);
        if ($row = $o->fetch(PDO::FETCH_ASSOC)) {
            $db->prepare('INSERT IGNORE INTO waiz_social_onboarding (user_id, telegram_id, completed_at, requirements_json) VALUES (?, ?, ?, ?)')
               ->execute([$oldId, $tg, $row['completed_at'], $row['requirements_json']]);
        }
        $c = $db->prepare('SELECT task_key, points, telegram_id, claimed_at FROM waiz_social_claims WHERE user_id = ?');
        $c->execute([$freshId]);
        $ins = $db->prepare('INSERT IGNORE INTO waiz_social_claims (user_id, task_key, points, telegram_id, claimed_at) VALUES (?, ?, ?, ?, ?)');
        foreach ($c->fetchAll(PDO::FETCH_ASSOC) as $r) $ins->execute([$oldId, $r['task_key'], $r['points'], $r['telegram_id'], $r['claimed_at']]);
    } catch (PDOException $e) {
        if ($e->getCode() !== '42S02') throw $e;
    }
}

/** Accounts of this app linked to the email (receipts, the email sheet, Learnify's sign-in email). */
function wzrCandidates(WzrAdapter $a, PDO $db, string $email): array
{
    $q = $db->prepare('SELECT DISTINCT user_id FROM waiz_acct_emails WHERE app = ? AND email_hash = ? ORDER BY user_id');
    $q->execute([$a->app(), wzrEmailHash($email)]);
    $ids = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
    foreach ($a->accountsWithEmail($email) as $id) $ids[] = (int) $id;
    return array_values(array_unique(array_filter($ids, static fn($i) => $i > 0)));
}

/** The card the screen shows for an account (no internal ids beyond the one the screen sends back). */
function wzrPublicAccount(array $acct): array
{
    $fmt = static function (int $ts): string {
        if ($ts <= 0) return '';
        try { return (new DateTimeImmutable('@' . $ts))->setTimezone(new DateTimeZone('Asia/Manila'))->format('M Y'); } catch (Throwable $e) { return ''; }
    };
    return ['id' => (int) $acct['id'], 'name' => (string) $acct['name'], 'username' => (string) ($acct['username'] ?? ''),
            'since' => $fmt((int) ($acct['created'] ?? 0)), 'seen' => $fmt((int) ($acct['seen'] ?? 0)),
            'balances' => array_values(array_map(static fn($b) => ['key' => (string) $b['key'], 'label' => (string) $b['label'], 'text' => (string) $b['text']], (array) ($acct['balances'] ?? [])))];
}

/** The open request of this Telegram id (for the screen to resume). */
function wzrState(WzrAdapter $a, array $ctx): array
{
    $out = ['email' => '', 'step' => 'email'];
    $uid = (int) ($ctx['user_id'] ?? 0);
    try {
        if ($uid > 0) { $saved = wzrSavedEmail($a->app(), $uid); if ($saved !== '') $out['email'] = wzrEmailMask($saved); }
        $db = wzrDb();
        $q = $db->prepare("SELECT id, email, status, created_at, expires_at FROM waiz_acct_recovery WHERE app = ? AND tg_id = ? AND target_user_id = ?
                           AND status IN ('sent','verified') ORDER BY id DESC LIMIT 1");
        $q->execute([$a->app(), (int) $ctx['tg_id'], $uid]);
        $r = $q->fetch(PDO::FETCH_ASSOC);
        if ($r && (int) $r['expires_at'] > time()) {
            $out += ['request' => (int) $r['id'], 'to' => wzrEmailMask((string) $r['email']), 'expires_in' => (int) $r['expires_at'] - time(),
                     'resend_in' => max(0, (int) $r['created_at'] + WZR_RESEND_GAP - time())];
            $out['step'] = $r['status'] === 'verified' ? 'pick' : 'code';
        }
        $out['blocked'] = wzrTargetProblem($a, $db, $ctx);
        if ($out['blocked'] !== '') $out['blocked_message'] = wzrMessage($out['blocked']);
    } catch (Throwable $e) { error_log('wzrState: ' . $e->getMessage()); }
    return $out;
}

/** Step 1: send a code to the email (only when an account here uses it). */
function wzrStart(WzrAdapter $a, array $ctx, string $raw, bool $confirmed = false): array
{
    $chk = wzrEmailCheck($raw, $confirmed);
    if (!$chk['ok']) throw new WzrError($chk['key'], ['suggest' => $chk['suggest'] ?? '']);
    $email = $chk['email'];
    $app = $a->app();
    $tg = (int) $ctx['tg_id'];
    $uid = (int) ($ctx['user_id'] ?? 0);
    if ($tg <= 0) throw new WzrError('RECOVERY_UNAVAILABLE');
    $db = wzrDb();
    if (($p = wzrTargetProblem($a, $db, $ctx)) !== '') throw new WzrError($p);
    $now = time();
    $last = wzrRecent($db, 'SELECT COALESCE(MAX(created_at), 0) FROM waiz_acct_recovery WHERE app = ? AND tg_id = ?', [$app, $tg]);
    if ($last > $now - WZR_RESEND_GAP) throw new WzrError('RECOVERY_WAIT', ['resend_in' => $last + WZR_RESEND_GAP - $now]);
    if (wzrRecent($db, 'SELECT COUNT(*) FROM waiz_acct_recovery WHERE app = ? AND tg_id = ? AND created_at >= ?', [$app, $tg, $now - 86400]) >= WZR_DAY_CODES_TG)
        throw new WzrError('RECOVERY_DAY_LIMIT');
    if (wzrRecent($db, 'SELECT COUNT(*) FROM waiz_acct_recovery WHERE app = ? AND email_hash = ? AND created_at >= ?', [$app, wzrEmailHash($email), $now - 86400]) >= WZR_DAY_CODES_EMAIL)
        throw new WzrError('RECOVERY_EMAIL_LIMIT');

    // Old accounts behind this email. Say why when every one of them is refused (suspended, already moved …).
    $ids = []; $why = '';
    foreach (wzrCandidates($a, $db, $email) as $id) {
        if ($id === $uid) continue;
        $p = wzrOldProblem($a, $db, $a->account($id), $ctx);
        if ($p === '') $ids[] = $id; elseif ($why === '' || $p !== 'RECOVERY_SAME') $why = $p;
    }
    if (!$ids) throw new WzrError($why !== '' ? $why : 'RECOVERY_NOT_FOUND');

    $db->prepare("UPDATE waiz_acct_recovery SET status = 'replaced' WHERE app = ? AND tg_id = ? AND status IN ('sent','verified')")->execute([$app, $tg]);
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $db->prepare('INSERT INTO waiz_acct_recovery (app, tg_id, target_user_id, email, email_hash, code_hash, status, candidates, created_at, expires_at)
                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
       ->execute([$app, $tg, $uid, $email, wzrEmailHash($email), password_hash($code, PASSWORD_DEFAULT), 'sent',
                  implode(',', array_slice($ids, 0, 40)), $now, $now + WZR_CODE_TTL]);
    $rid = (int) $db->lastInsertId();
    $queued = wzrMailQueue($app, 'code', 'code:' . $app . ':' . $rid, $email,
        ['code' => $code, 'minutes' => (int) (WZR_CODE_TTL / 60), 'asked_by' => (string) ($ctx['tg_name'] ?? ''), 'ts' => $now], WZR_CODE_TTL);
    if ($queued <= 0) {
        $db->prepare("UPDATE waiz_acct_recovery SET status = 'failed' WHERE id = ?")->execute([$rid]);
        throw new WzrError('RECOVERY_UNAVAILABLE');
    }
    return ['request' => $rid, 'to' => wzrEmailMask($email), 'expires_in' => WZR_CODE_TTL, 'resend_in' => WZR_RESEND_GAP, 'send' => true];
}

/** The request of this player, locked; refuses one made from another account or Telegram id. */
function wzrRequestRow(PDO $db, WzrAdapter $a, array $ctx, int $rid): array
{
    $q = $db->prepare('SELECT * FROM waiz_acct_recovery WHERE id = ? FOR UPDATE');
    $q->execute([$rid]);
    $r = $q->fetch(PDO::FETCH_ASSOC);
    if (!$r || $r['app'] !== $a->app() || (int) $r['tg_id'] !== (int) $ctx['tg_id'] || (int) $r['target_user_id'] !== (int) ($ctx['user_id'] ?? 0))
        throw new WzrError('RECOVERY_NO_REQUEST');
    return $r;
}

/** Step 2: check the code; answers the account(s) found and what this account adds. */
function wzrVerify(WzrAdapter $a, array $ctx, int $rid, string $code): array
{
    $code = (string) preg_replace('/\D/', '', $code);
    if (strlen($code) !== 6) throw new WzrError('RECOVERY_CODE_FORMAT');
    $db = wzrDb();
    $db->beginTransaction();
    try {
        $r = wzrRequestRow($db, $a, $ctx, $rid);
        $status = (string) $r['status'];
        if ($status === 'locked') throw new WzrError('RECOVERY_CODE_LOCKED');
        if ($status !== 'sent' && $status !== 'verified') throw new WzrError('RECOVERY_NO_REQUEST');
        if ($status === 'sent' && (int) $r['expires_at'] < time()) throw new WzrError('RECOVERY_CODE_EXPIRED');
        if ($status === 'verified' && (int) $r['verified_at'] < time() - WZR_VERIFIED_TTL) throw new WzrError('RECOVERY_CODE_EXPIRED');
        if (!password_verify($code, (string) $r['code_hash'])) {
            $tries = (int) $r['tries'] + 1;
            $db->prepare('UPDATE waiz_acct_recovery SET tries = ?, status = ? WHERE id = ?')
               ->execute([$tries, $tries >= WZR_CODE_TRIES ? 'locked' : $status, $rid]);
            $db->commit();
            throw new WzrError($tries >= WZR_CODE_TRIES ? 'RECOVERY_CODE_LOCKED' : 'RECOVERY_CODE_WRONG', ['tries_left' => max(0, WZR_CODE_TRIES - $tries)]);
        }
        if ($status === 'sent') $db->prepare("UPDATE waiz_acct_recovery SET status = 'verified', verified_at = ? WHERE id = ?")->execute([time(), $rid]);
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }

    $accounts = [];
    foreach (array_filter(array_map('intval', explode(',', (string) $r['candidates']))) as $id) {
        $acct = $a->account($id);
        if (wzrOldProblem($a, $db, $acct, $ctx) === '') $accounts[] = wzrPublicAccount($acct);
    }
    if (!$accounts) throw new WzrError('RECOVERY_NOT_FOUND');
    $uid = (int) ($ctx['user_id'] ?? 0);
    $adds = $uid > 0 ? array_values(array_map(static fn($b) => ['key' => (string) $b['key'], 'label' => (string) $b['label'], 'text' => (string) $b['text']], $a->movable($uid))) : [];
    return ['request' => $rid, 'accounts' => $accounts, 'adds' => $adds, 'gate' => $uid <= 0];
}

/** Step 3: restore the chosen account. Idempotent: a repeat answers the stored result. */
function wzrMerge(WzrAdapter $a, array $ctx, int $rid, int $oldId): array
{
    $db = wzrDb();
    $db->beginTransaction();
    try {
        $r = wzrRequestRow($db, $a, $ctx, $rid);
        if ($r['status'] === 'done' && (int) $r['chosen_user_id'] === $oldId) {
            $db->commit();
            $prev = json_decode((string) $r['result_json'], true) ?: [];
            unset($prev['audit']);
            $a->signIn($oldId, $ctx);
            return $prev + ['already' => true];
        }
        $stuck = $r['status'] === 'merging' && (int) $r['verified_at'] < time() - 120;   // a pass that died: try again
        if ($r['status'] !== 'verified' && !$stuck) throw new WzrError('RECOVERY_NO_REQUEST');
        if ((int) $r['verified_at'] < time() - WZR_VERIFIED_TTL - 300) throw new WzrError('RECOVERY_CODE_EXPIRED');
        if (!in_array($oldId, array_map('intval', explode(',', (string) $r['candidates'])), true)) throw new WzrError('RECOVERY_NO_REQUEST');
        $db->prepare("UPDATE waiz_acct_recovery SET status = 'merging', verified_at = ? WHERE id = ?")->execute([time(), $rid]);
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }

    $back = static function () use ($db, $rid) { $db->prepare("UPDATE waiz_acct_recovery SET status = 'verified' WHERE id = ? AND status = 'merging'")->execute([$rid]); };
    try {
        if (($p = wzrOldProblem($a, $db, $a->account($oldId), $ctx)) !== '') throw new WzrError($p);
        if (($p = wzrTargetProblem($a, $db, $ctx)) !== '') throw new WzrError($p);
        $old = $a->account($oldId);
        $res = $a->merge($oldId, (int) ($ctx['user_id'] ?? 0), $ctx);
    } catch (WzrError $e) { $back(); throw $e; }
    catch (Throwable $e) { $back(); error_log('wzrMerge(' . $a->app() . '): ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine()); throw new WzrError('RECOVERY_FAILED'); }

    $result = ['restored' => wzrPublicAccount($old), 'moved' => array_values((array) ($res['moved'] ?? [])), 'gate' => (int) ($ctx['user_id'] ?? 0) <= 0];
    try {
        // Support can see which Telegram id the old account had and which account closed (never sent to the screen).
        $audit = ['old_tg' => (int) ($res['old_tg'] ?? 0), 'fresh_user_id' => (int) ($ctx['user_id'] ?? 0), 'new_tg' => (int) $ctx['tg_id']];
        $db->prepare("UPDATE waiz_acct_recovery SET status = 'done', chosen_user_id = ?, done_at = ?, result_json = ? WHERE id = ?")
           ->execute([$oldId, time(), json_encode($result + ['audit' => $audit], JSON_UNESCAPED_UNICODE), $rid]);
        // The restored account keeps the email that proved it, and every email the fresh account had saved.
        wzrLinkEmail($a->app(), $oldId, (string) $r['email'], 'recovery');
        $fresh = (int) ($ctx['user_id'] ?? 0);
        if ($fresh > 0) {
            $db->prepare("INSERT IGNORE INTO waiz_acct_emails (app, user_id, email, email_hash, source, uses, first_at, last_at)
                          SELECT app, ?, email, email_hash, 'merged', 0, first_at, last_at FROM waiz_acct_emails WHERE app = ? AND user_id = ?")
               ->execute([$oldId, $a->app(), $fresh]);
        }
        wzrMailQueue($a->app(), 'recovered', 'recovered:' . $a->app() . ':' . $rid, (string) $r['email'], [
            'old_name' => (string) $old['name'] . ((string) ($old['username'] ?? '') !== '' ? ' (@' . $old['username'] . ')' : ''),
            'old_since' => $result['restored']['since'] !== '' ? 'Since ' . $result['restored']['since'] : '',
            'new_name' => (string) ($ctx['tg_name'] ?? ''),
            'moved' => array_map(static fn($m) => (string) $m['text'] . ' ' . (string) $m['label'], $result['moved']),
            'ts' => time(),
        ]);
    } catch (Throwable $e) { error_log('wzrMerge bookkeeping: ' . $e->getMessage()); }
    try { $a->signIn($oldId, $ctx); } catch (Throwable $e) { error_log('wzrMerge signIn: ' . $e->getMessage()); }
    return $result + ['send' => true];
}
