<?php
declare(strict_types=1);
/**
 * Learnify's side of receipt emails + account recovery (owner, 2026-11-28). The shared rules and the code flow live in
 * shared/account-recovery.php; this file reads and writes Learnify's own tables (users, points_history,
 * waiz_cash_transactions, waiz_points_hold, user_wallets, user_daily_ad_counts — the MAIN database).
 *
 * Restoring: the OLD account takes the new Telegram id (telegram_id + tg_user_id), so the login lookup
 * (telegramMiniAppAuth: newest row with that id) opens it; the fresh account's points, held points and the Waiz Cash
 * its own ledger explains move over with a history / ledger row on both sides; its saved wallets move (users.wallet_number
 * is UNIQUE and "already used by another user" checks user_wallets, so they would otherwise block the restored account);
 * today's ad counts add up (the daily cap stays a daily cap); the fresh account closes as status merged / merged_into.
 *
 * Gate mode: Learnify refuses a second account on a device that already has one, so a player who lost their Telegram
 * account and opens Learnify on the same phone never gets a fresh account. The recovery card on that screen restores
 * the old account straight onto the new Telegram id (verified launch data, no fresh account to fold).
 */

require_once __DIR__ . '/account-recovery.php';

final class LearnifyRecovery implements WzrAdapter
{
    public function app(): string { return 'learnify'; }

    private function db(): PDO { return getDB(); }

    private static function ts($v): int { $t = $v ? strtotime((string) $v) : false; return $t ? (int) $t : 0; }

    private static function wc(float $v): string
    {
        return function_exists('waizCashFormat') ? waizCashFormat($v) : number_format($v, 2);
    }

    private function held(int $id): int
    {
        try {
            $q = $this->db()->prepare('SELECT held_points FROM waiz_points_hold WHERE user_id = ?');
            $q->execute([$id]);
            return (int) ($q->fetchColumn() ?: 0);
        } catch (Throwable $e) { return 0; }
    }

    public function account(int $id): ?array
    {
        if ($id <= 0) return null;
        $q = $this->db()->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
        $q->execute([$id]);
        $u = $q->fetch(PDO::FETCH_ASSOC);
        if (!$u) return null;
        $status = strtolower((string) ($u['status'] ?? 'active'));
        $role = strtolower(trim((string) ($u['dashboard_role'] ?? 'user')));
        $state = 'active';
        if ($status === 'merged' || (int) ($u['merged_into'] ?? 0) > 0) $state = 'merged';
        elseif ($status === 'suspended') $state = 'suspended';
        elseif ((int) ($u['is_dummy'] ?? 0) === 1) $state = 'dummy';
        elseif ((int) ($u['is_admin'] ?? 0) === 1 || ($role !== '' && $role !== 'user')) $state = 'staff';
        $points = (int) ($u['points'] ?? 0);
        $held = $this->held($id);
        $wc = round((float) ($u['waiz_cash'] ?? 0), 2);
        $bal = [];
        if ($points > 0) $bal[] = ['key' => 'points', 'label' => 'Points', 'amount' => $points, 'text' => number_format($points)];
        if ($held > 0) $bal[] = ['key' => 'held', 'label' => 'Points on hold', 'amount' => $held, 'text' => number_format($held)];
        if ($wc >= 0.01) $bal[] = ['key' => 'wc', 'label' => 'Waiz Cash', 'amount' => $wc, 'text' => self::wc($wc)];
        return ['id' => (int) $u['id'], 'tg_id' => (int) ($u['telegram_id'] ?: ($u['tg_user_id'] ?? 0)), 'name' => (string) ($u['username'] ?? 'Player'),
                'username' => '', 'created' => self::ts($u['created_at'] ?? null), 'seen' => self::ts($u['last_seen'] ?? null),
                'state' => $state, 'balances' => $bal];
    }

    public function movable(int $id): array
    {
        $acct = $this->account($id);
        if (!$acct) return [];
        $out = [];
        foreach ($acct['balances'] as $b) {
            if ($b['key'] === 'wc') {
                $q = $this->db()->prepare("SELECT COALESCE(SUM(IF(type = 'credit', amount, -amount)), 0) FROM waiz_cash_transactions WHERE user_id = ?");
                $q->execute([$id]);
                $wc = round(max(0.0, min((float) $b['amount'], (float) $q->fetchColumn())), 2);
                if ($wc < 0.01) continue;
                $b = ['amount' => $wc, 'text' => self::wc($wc)] + $b;
            }
            $out[] = $b;
        }
        return $out;
    }

    public function accountsWithEmail(string $email): array
    {
        try {
            $q = $this->db()->prepare('SELECT id FROM users WHERE email = ? LIMIT 5');
            $q->execute([$email]);
            return array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
        } catch (Throwable $e) { return []; }
    }

    public function openCashouts(int $id): int
    {
        $q = $this->db()->prepare("SELECT COUNT(*) FROM redeem_transactions WHERE user_id = ?
                                   AND status NOT IN ('success','paid','declined','rejected','cancelled','refunded','returned','failed')");
        $q->execute([$id]);
        return (int) $q->fetchColumn();
    }

    public function telegramAccount(int $tgId): int
    {
        if ($tgId <= 0) return 0;
        $q = $this->db()->prepare("SELECT id FROM users WHERE (telegram_id = ? OR tg_user_id = ?) AND status <> 'merged' ORDER BY id DESC LIMIT 1");
        $q->execute([$tgId, $tgId]);
        return (int) ($q->fetchColumn() ?: 0);
    }

    public function merge(int $oldId, int $freshId, array $ctx): array
    {
        $db = $this->db();
        $tg = (int) $ctx['tg_id'];
        if ($tg <= 0 || $oldId <= 0 || $oldId === $freshId) throw new WzrError('RECOVERY_FAILED');
        // DDL first: CREATE / ALTER would commit the transaction below.
        if (function_exists('waizEnsureTransferSchema')) waizEnsureTransferSchema($db);
        if (function_exists('waizLearnifyPointsHoldEnsure')) waizLearnifyPointsHoldEnsure($db);
        $db->beginTransaction();
        try {
            $ids = $freshId > 0 ? [min($oldId, $freshId), max($oldId, $freshId)] : [$oldId];
            $lock = $db->prepare('SELECT * FROM users WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY id FOR UPDATE');
            $lock->execute($ids);
            $rows = [];
            foreach ($lock->fetchAll(PDO::FETCH_ASSOC) as $r) $rows[(int) $r['id']] = $r;
            $old = $rows[$oldId] ?? null;
            $fresh = $freshId > 0 ? ($rows[$freshId] ?? null) : null;
            if (!$old || ($freshId > 0 && !$fresh)) throw new WzrError('RECOVERY_NO_REQUEST');
            $oldTg = (int) ($old['telegram_id'] ?: ($old['tg_user_id'] ?? 0));
            // Already done (a repeat after a lost answer): the old account opens on this Telegram id.
            if ($oldTg === $tg && ($freshId <= 0 || (int) ($fresh['merged_into'] ?? 0) === $oldId)) { $db->commit(); return ['moved' => [], 'already' => true]; }
            // Re-checked under the locks.
            if (strtolower((string) $old['status']) !== 'active' || (int) ($old['merged_into'] ?? 0) > 0) throw new WzrError(strtolower((string) $old['status']) === 'suspended' ? 'RECOVERY_OLD_SUSPENDED' : 'RECOVERY_OLD_MERGED');
            if ($fresh) {
                $freshTg = (int) ($fresh['telegram_id'] ?: ($fresh['tg_user_id'] ?? 0));
                if (strtolower((string) $fresh['status']) !== 'active' || (int) ($fresh['merged_into'] ?? 0) > 0 || $freshTg !== $tg) throw new WzrError('RECOVERY_TARGET_BLOCKED');
            }
            // Nobody else may hold this Telegram id (it would win the login lookup).
            $other = $db->prepare("SELECT COUNT(*) FROM users WHERE (telegram_id = ? OR tg_user_id = ?) AND id <> ? AND id <> ? AND status <> 'merged'");
            $other->execute([$tg, $tg, $oldId, $freshId > 0 ? $freshId : 0]);
            if ((int) $other->fetchColumn() > 0) throw new WzrError('RECOVERY_TG_TAKEN');

            $moved = [];
            $ref = 'recovery-' . $oldId . '-' . ($freshId > 0 ? $freshId : 'gate');
            if ($fresh) {
                $now = date('Y-m-d H:i:s');
                // Converted points go to their hold first, on both accounts (the same step every redeem takes).
                if (function_exists('waizLearnifyPointsHoldMigrateLocked')) {
                    waizLearnifyPointsHoldMigrateLocked($db, $freshId, (int) $fresh['points']);
                    waizLearnifyPointsHoldMigrateLocked($db, $oldId, (int) $old['points']);
                }
                $p = $db->prepare('SELECT points, waiz_cash FROM users WHERE id = ?');
                $p->execute([$freshId]);
                $f = $p->fetch(PDO::FETCH_ASSOC) ?: ['points' => 0, 'waiz_cash' => 0];

                // Points
                $pts = max(0, (int) $f['points']);
                if ($pts > 0) {
                    $d = $db->prepare('UPDATE users SET points = points - ? WHERE id = ? AND points >= ?');
                    $d->execute([$pts, $freshId, $pts]);
                    if ($d->rowCount() !== 1) throw new RuntimeException('fresh points changed');
                    $db->prepare('UPDATE users SET points = points + ? WHERE id = ?')->execute([$pts, $oldId]);
                    if (!insertPointsHistory($db, ['user_id' => $freshId, 'source' => 'Account recovery: moved to your restored account', 'points' => -$pts, 'status' => 'success', 'reason_detail' => 'Moved to account #' . $oldId, 'created_at' => $now])
                        || !insertPointsHistory($db, ['user_id' => $oldId, 'source' => 'Account recovery: added from your new account', 'points' => $pts, 'status' => 'success', 'reason_detail' => 'From account #' . $freshId, 'created_at' => $now]))
                        throw new RuntimeException('points history not written');
                    $moved[] = ['key' => 'points', 'label' => 'Points', 'amount' => $pts, 'text' => number_format($pts)];
                }
                // Points on hold
                $h = $db->prepare('SELECT held_points FROM waiz_points_hold WHERE user_id = ? FOR UPDATE');
                $h->execute([$freshId]);
                $held = (int) ($h->fetchColumn() ?: 0);
                if ($held > 0) {
                    $d = $db->prepare('UPDATE waiz_points_hold SET held_points = held_points - ? WHERE user_id = ? AND held_points >= ?');
                    $d->execute([$held, $freshId, $held]);
                    if ($d->rowCount() !== 1) throw new RuntimeException('fresh hold changed');
                    $db->prepare('INSERT IGNORE INTO waiz_points_hold (user_id, migrated_at) VALUES (?, NOW())')->execute([$oldId]);
                    $db->prepare('UPDATE waiz_points_hold SET held_points = held_points + ? WHERE user_id = ?')->execute([$held, $oldId]);
                    $ev = $db->prepare('INSERT INTO waiz_points_hold_events (user_id, event_type, amount, reference_id, created_at) VALUES (?, ?, ?, ?, NOW())');
                    $ev->execute([$freshId, 'recovery_out', $held, $ref]);
                    $ev->execute([$oldId, 'recovery_in', $held, $ref]);
                    $moved[] = ['key' => 'held', 'label' => 'Points on hold', 'amount' => $held, 'text' => number_format($held)];
                }
                // Waiz Cash: only what the fresh account's own ledger explains (the money guard's rule). Any excess stays.
                $bal = round((float) $f['waiz_cash'], 2);
                $lq = $db->prepare("SELECT COALESCE(SUM(IF(type = 'credit', amount, -amount)), 0) FROM waiz_cash_transactions WHERE user_id = ?");
                $lq->execute([$freshId]);
                $wc = round(max(0.0, min($bal, (float) $lq->fetchColumn())), 2);
                if ($wc >= 0.01) {
                    $d = $db->prepare('UPDATE users SET waiz_cash = waiz_cash - ? WHERE id = ? AND waiz_cash >= ?');
                    $d->execute([$wc, $freshId, $wc]);
                    if ($d->rowCount() !== 1) throw new RuntimeException('fresh waiz cash changed');
                    $db->prepare('UPDATE users SET waiz_cash = waiz_cash + ? WHERE id = ?')->execute([$wc, $oldId]);
                    if (!insertWaizCashTransaction($db, $freshId, $wc, 'debit', 'Account recovery: moved to account #' . $oldId)
                        || !insertWaizCashTransaction($db, $oldId, $wc, 'credit', 'Account recovery: from account #' . $freshId))
                        throw new RuntimeException('waiz cash ledger not written');
                    $moved[] = ['key' => 'wc', 'label' => 'Waiz Cash', 'amount' => $wc, 'text' => self::wc($wc)];
                }
                // Saved wallets: free the unique wallet number first, then hand it over.
                $db->prepare('UPDATE users SET wallet_method = NULL, wallet_name = NULL, wallet_number = NULL WHERE id = ?')->execute([$freshId]);
                if (trim((string) ($old['wallet_number'] ?? '')) === '' && trim((string) ($fresh['wallet_number'] ?? '')) !== '') {
                    $db->prepare('UPDATE users SET wallet_method = ?, wallet_name = ?, wallet_number = ? WHERE id = ?')
                       ->execute([$fresh['wallet_method'], $fresh['wallet_name'], $fresh['wallet_number'], $oldId]);
                }
                if (function_exists('tableExists') && tableExists($db, 'user_wallets')) {
                    $hasQr = function_exists('tableHasColumn') && tableHasColumn($db, 'user_wallets', 'qr_path');
                    $db->prepare('INSERT IGNORE INTO user_wallets (user_id, method, acc_name, acc_number' . ($hasQr ? ', qr_path' : '') . ')
                                  SELECT ?, method, acc_name, acc_number' . ($hasQr ? ', qr_path' : '') . ' FROM user_wallets WHERE user_id = ?')->execute([$oldId, $freshId]);
                    $db->prepare('DELETE FROM user_wallets WHERE user_id = ?')->execute([$freshId]);
                }
                // Today's ad counts add up, so the daily caps stay daily.
                if (function_exists('tableExists') && tableExists($db, 'user_daily_ad_counts')) {
                    $c = $db->prepare('SELECT ad_count FROM user_daily_ad_counts WHERE user_id = ? AND count_date = CURDATE()');
                    $c->execute([$freshId]);
                    $ads = (int) ($c->fetchColumn() ?: 0);
                    if ($ads > 0) $db->prepare('INSERT INTO user_daily_ad_counts (user_id, count_date, ad_count, updated_at) VALUES (?, CURDATE(), ?, NOW())
                                                ON DUPLICATE KEY UPDATE ad_count = ad_count + VALUES(ad_count), updated_at = NOW()')->execute([$oldId, $ads]);
                }
                if ((string) ($fresh['ad_gov_day'] ?? '') === date('Y-m-d')) {
                    $db->prepare('UPDATE users SET ad_gov_count = IF(ad_gov_day = ?, ad_gov_count, 0) + ?, ad_gov_day = ? WHERE id = ?')
                       ->execute([date('Y-m-d'), (int) $fresh['ad_gov_count'], date('Y-m-d'), $oldId]);
                }
                // The channels this Telegram account already joined (and the social rewards it claimed) carry over.
                wzrCarrySocial($db, $freshId, $oldId, $tg);
                // The fresh account closes for good.
                $db->prepare("UPDATE users SET telegram_id = NULL, tg_user_id = NULL, status = 'merged', merged_into = ?, last_seen = NOW() WHERE id = ?")
                   ->execute([$oldId, $freshId]);
            }
            $db->prepare('UPDATE users SET telegram_id = ?, tg_user_id = ?, last_seen = NOW() WHERE id = ?')->execute([$tg, $tg, $oldId]);
            $db->commit();
            return ['moved' => $moved, 'already' => false, 'old_tg' => $oldTg];
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    public function signIn(int $oldId, array $ctx): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) return;
        if (function_exists('regenerateSessionForLogin')) regenerateSessionForLogin($oldId);
        $_SESSION['user_id'] = $oldId;
        $_SESSION['waiz_auth_verified'] = 1;
    }
}

/* ======================================================= legacy.php actions */

/** Who is asking: the signed-in account, or (gate mode) the verified Telegram launch with no account. */
function lrcContext(?int $uid): array
{
    $tgName = '';
    $tgId = 0;
    $init = (string) ($_POST['init_data'] ?? '');
    $verified = null;
    if ($init !== '' && function_exists('verifyTelegramMiniAppInitData')) {
        $v = verifyTelegramMiniAppInitData($init);
        if (!empty($v['success'])) $verified = $v['user'];
    }
    if ($verified) $tgName = trim(trim((string) ($verified['first_name'] ?? '') . ' ' . (string) ($verified['last_name'] ?? '')) . (($verified['username'] ?? '') !== '' ? ' (@' . $verified['username'] . ')' : ''));
    if ($uid) {
        $me = (new LearnifyRecovery())->account($uid);
        $tgId = (int) ($me['tg_id'] ?? 0);
        // A launch for a different Telegram account than this session's is not the same person: refuse.
        if ($verified && $tgId > 0 && (int) $verified['id'] !== $tgId) throw new WzrError('RECOVERY_NO_REQUEST');
        if ($tgName === '') $tgName = (string) ($me['name'] ?? '');
        return ['tg_id' => $tgId, 'tg_name' => $tgName, 'user_id' => (int) $uid];
    }
    if (!$verified) throw new WzrError('RECOVERY_UNAVAILABLE');
    return ['tg_id' => (int) $verified['id'], 'tg_name' => $tgName, 'user_id' => 0];
}

/** recovery_state | recovery_start | recovery_verify | recovery_merge | receipt_email_save. Dies with the JSON answer. */
function lrcHandle(string $action, ?int $uid): void
{
    try {
        $a = new LearnifyRecovery();
        if ($action === 'receipt_email_save') {
            if (!$uid) throw new WzrError('RECOVERY_UNAVAILABLE');
            $out = wzrSaveEmail('learnify', (int) $uid, (string) ($_POST['email'] ?? ''), ($_POST['confirmed'] ?? '') === '1');
            die(json_encode(['ok' => true] + $out));
        }
        $ctx = lrcContext($uid);
        $out = match ($action) {
            'recovery_state' => wzrState($a, $ctx),
            'recovery_start' => wzrStart($a, $ctx, (string) ($_POST['email'] ?? ''), ($_POST['confirmed'] ?? '') === '1'),
            'recovery_verify' => wzrVerify($a, $ctx, (int) ($_POST['request'] ?? 0), (string) ($_POST['code'] ?? '')),
            'recovery_merge' => wzrMerge($a, $ctx, (int) ($_POST['request'] ?? 0), (int) ($_POST['account'] ?? 0)),
            default => throw new WzrError('RECOVERY_UNAVAILABLE'),
        };
        die(json_encode(['ok' => true] + $out));
    } catch (Throwable $e) {
        $p = wzrErrorPayload($e);
        die(json_encode(['ok' => false, 'msg' => $p['message']] + $p));
    }
}

/* =============================================================== receipts */

/**
 * The receipt address for a Learnify cash-out (call before anything changes). Dies with the app's usual refusal —
 * plus receipt_email_required, which tells the screen to ask for the email and send the same request again.
 */
function lrcReceiptEmail(int $uid): string
{
    try {
        $acct = '';
        try { $q = getDB()->prepare('SELECT email FROM users WHERE id = ?'); $q->execute([$uid]); $acct = (string) ($q->fetchColumn() ?: ''); } catch (Throwable $e) {}
        return wzrReceiptEmail('learnify', $uid, (string) ($_POST['receipt_email'] ?? ''), ($_POST['receipt_email_ok'] ?? '') === '1', $acct);
    } catch (Throwable $e) {
        $p = wzrErrorPayload($e);
        die(json_encode(['ok' => false, 'msg' => $p['message'], 'receipt_email_required' => true] + $p));
    }
}

/** "•••• 1234", a PayPal email masked, a TON address shortened. */
function lrcMaskDest(string $method, string $acc): string
{
    $acc = trim($acc);
    if ($acc === '' || $acc === 'QR' || str_starts_with($acc, 'qr:')) return 'QR code';
    if (str_contains($acc, '@')) return wzrEmailMask($acc);
    $plain = (string) preg_replace('/\s+/', '', $acc);
    if (strlen($plain) > 20) return substr($plain, 0, 4) . '…' . substr($plain, -4);
    return '•••• ' . substr($plain, -4);
}

function lrcMoney(float $amount, string $currency): string
{
    if (!function_exists('waizDisplayMoney') && is_file(dirname(__DIR__) . '/waiz-locale.php')) require_once dirname(__DIR__) . '/waiz-locale.php';
    if (function_exists('waizDisplayMoney')) { try { return waizDisplayMoney($amount, $currency ?: 'PHP'); } catch (Throwable $e) {} }
    return (strtoupper($currency) === 'USD' ? '$' : '₱') . number_format($amount, 2);
}

/**
 * Queue the receipt of a saved Learnify request (redeem_transactions row $txId). $extra: spent / gross / fee labels the
 * caller already knows. Never throws; returns ['to' => masked] for the answer.
 */
function lrcQueueReceipt(int $uid, string $email, int $txId, array $extra = []): array
{
    try {
        if ($txId <= 0) return [];
        $q = getDB()->prepare('SELECT * FROM redeem_transactions WHERE id = ? AND user_id = ?');
        $q->execute([$txId, $uid]);
        $t = $q->fetch(PDO::FETCH_ASSOC);
        if (!$t) return [];
        $cur = strtoupper((string) ($t['currency'] ?? 'PHP')) ?: 'PHP';
        $method = (string) ($t['method'] ?? '');
        return wzrQueueReceipt('learnify', $uid, $email, $extra + [
            'ref' => 'W-' . $txId, 'kind' => (int) ($t['points'] ?? 0) > 0 ? 'redeem' : 'withdraw',
            'receive' => lrcMoney((float) ($t['pesos'] ?? 0), $cur),
            'method' => $method === 'TON' ? 'USDT on TON' : $method,
            'to' => lrcMaskDest($method, (string) ($t['acc_number'] ?? '')),
            'holder' => mb_substr(trim((string) ($t['acc_name'] ?? '')), 0, 60),
        ]);
    } catch (Throwable $e) { error_log('lrcQueueReceipt: ' . $e->getMessage()); return []; }
}
