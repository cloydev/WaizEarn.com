<?php
declare(strict_types=1);
/**
 * Hearnify's side of receipt emails + account recovery (owner, 2026-11-28). Shared rules and the code flow:
 * shared/account-recovery.php. This class reads and writes Hearnify's database only.
 *
 * Restoring: the OLD listener row takes the new Telegram id (hf_users.telegram_id is UNIQUE and the login upsert keys
 * on it, so the next sign-in opens the old account) and the new Telegram profile (name, photo). The fresh listener's
 * points and Hearn Cash move only as far as its own ledgers explain them (the money guard's rule: excess stays and is
 * reported), with a ledger row on both sides; held points and tickets move with their own records; its running Hearn
 * Cash runs, unclaimed minute grants and today's runs follow (a run pays whoever owns it; the daily run limit stays
 * daily). The fresh listener closes: telegram_id becomes -id (nobody can sign in as it) and status suspended (rankings
 * only count active listeners, so it can never win a prize).
 */

require_once dirname(__DIR__, 2) . '/shared/account-recovery.php';

final class AccountRecoveryService implements WzrAdapter
{
    public function app(): string { return 'hearnify'; }

    private function db(): PDO { return getHearnifyDB(); }

    private static function ts($v): int { $t = $v ? strtotime((string) $v) : false; return $t ? (int) $t : 0; }

    /** Hearn Cash is stored in pesos; the app shows it as Hearn Cash (1,000 = ₱60). */
    private static function hc(float $pesos): string { return number_format(round($pesos / 0.06)); }

    public function account(int $id): ?array
    {
        if ($id <= 0 || !hfHasDatabase()) return null;
        $q = $this->db()->prepare('SELECT * FROM hf_users WHERE id = ? LIMIT 1');
        $q->execute([$id]);
        $u = $q->fetch(PDO::FETCH_ASSOC);
        if (!$u) return null;
        $status = strtolower((string) ($u['status'] ?? 'active'));
        $state = 'active';
        if ((int) $u['telegram_id'] <= 0) $state = 'merged';
        elseif ((int) ($u['is_dummy'] ?? 0) > 0) $state = 'dummy';
        elseif ($status !== 'active') $state = 'suspended';
        $held = 0;
        try { $h = $this->db()->prepare('SELECT held_points FROM hf_points_hold WHERE user_id = ?'); $h->execute([$id]); $held = (int) ($h->fetchColumn() ?: 0); } catch (Throwable $e) {}
        $pts = (int) $u['points_balance']; $cash = round((float) $u['cash_balance'], 2); $tix = (int) $u['tickets_balance'];
        $bal = [];
        if ($pts > 0) $bal[] = ['key' => 'points', 'label' => 'Points', 'amount' => $pts, 'text' => number_format($pts)];
        if ($held > 0) $bal[] = ['key' => 'held', 'label' => 'Points on hold', 'amount' => $held, 'text' => number_format($held)];
        if ($cash >= 0.01) $bal[] = ['key' => 'cash', 'label' => 'Hearn Cash', 'amount' => $cash, 'text' => self::hc($cash)];
        if ($tix > 0) $bal[] = ['key' => 'tickets', 'label' => 'Tickets', 'amount' => $tix, 'text' => number_format($tix)];
        $name = trim((string) ($u['first_name'] ?? '') . ' ' . (string) ($u['last_name'] ?? ''));
        return ['id' => (int) $u['id'], 'tg_id' => max(0, (int) $u['telegram_id']), 'name' => $name !== '' ? $name : 'Listener',
                'username' => (string) ($u['username'] ?? ''), 'created' => self::ts($u['created_at'] ?? null), 'seen' => self::ts($u['last_seen_at'] ?? null),
                'state' => $state, 'balances' => $bal];
    }

    public function movable(int $id): array
    {
        $acct = $this->account($id);
        if (!$acct) return [];
        $db = $this->db();
        $out = [];
        foreach ($acct['balances'] as $b) {
            if ($b['key'] === 'points') {
                $n = (int) max(0, min((int) $b['amount'], (int) floor(self::ledgerSum($db, 'hf_point_ledger', 'points', $id))));
                if ($n <= 0) continue;
                $b = ['amount' => $n, 'text' => number_format($n)] + $b;
            } elseif ($b['key'] === 'cash') {
                $n = round(max(0.0, min((float) $b['amount'], self::ledgerSum($db, 'hf_cash_ledger', 'amount', $id))), 2);
                if ($n < 0.01) continue;
                $b = ['amount' => $n, 'text' => self::hc($n)] + $b;
            }
            $out[] = $b;
        }
        return $out;
    }

    public function accountsWithEmail(string $email): array { return []; }

    public function openCashouts(int $id): int
    {
        $q = $this->db()->prepare("SELECT COUNT(*) FROM hf_redemptions WHERE user_id = ? AND status NOT IN ('paid','declined','rejected','cancelled','refunded','failed','returned')");
        $q->execute([$id]);
        return (int) $q->fetchColumn();
    }

    public function telegramAccount(int $tgId): int
    {
        if ($tgId <= 0) return 0;
        $q = $this->db()->prepare('SELECT id FROM hf_users WHERE telegram_id = ? LIMIT 1');
        $q->execute([$tgId]);
        return (int) ($q->fetchColumn() ?: 0);
    }

    private static function ledgerSum(PDO $db, string $table, string $col, int $uid): float
    {
        $q = $db->prepare("SELECT COALESCE(SUM(IF(direction = 'credit', {$col}, -{$col})), 0) FROM {$table} WHERE user_id = ?");
        $q->execute([$uid]);
        return (float) $q->fetchColumn();
    }

    public function merge(int $oldId, int $freshId, array $ctx): array
    {
        $db = $this->db();
        $tg = (int) $ctx['tg_id'];
        if ($tg <= 0 || $oldId <= 0 || $freshId <= 0 || $oldId === $freshId) throw new WzrError('RECOVERY_FAILED');
        PointHoldService::ensureSchema($db);   // DDL before the transaction
        $db->beginTransaction();
        try {
            $lock = $db->prepare('SELECT * FROM hf_users WHERE id IN (?, ?) ORDER BY id FOR UPDATE');
            $lock->execute([min($oldId, $freshId), max($oldId, $freshId)]);
            $rows = [];
            foreach ($lock->fetchAll(PDO::FETCH_ASSOC) as $r) $rows[(int) $r['id']] = $r;
            $old = $rows[$oldId] ?? null; $fresh = $rows[$freshId] ?? null;
            if (!$old || !$fresh) throw new WzrError('RECOVERY_NO_REQUEST');
            if ((int) $old['telegram_id'] === $tg && (int) $fresh['telegram_id'] === -$freshId) { $db->commit(); return ['moved' => [], 'already' => true]; }
            if ((int) $old['telegram_id'] <= 0) throw new WzrError('RECOVERY_OLD_MERGED');
            if (strtolower((string) $old['status']) !== 'active' || (int) $old['is_dummy'] > 0) throw new WzrError('RECOVERY_OLD_SUSPENDED');
            if ((int) $fresh['telegram_id'] !== $tg || strtolower((string) $fresh['status']) !== 'active') throw new WzrError('RECOVERY_TARGET_BLOCKED');

            $ref = 'recovery-' . $oldId . '-' . $freshId;
            $moved = [];
            // Converted points go to their hold first (the step every Points cash-out takes), on both listeners.
            PointHoldService::migrateLocked($db, $freshId, (int) $fresh['points_balance']);
            PointHoldService::migrateLocked($db, $oldId, (int) $old['points_balance']);
            $re = $db->prepare('SELECT points_balance, cash_balance, tickets_balance FROM hf_users WHERE id = ?');
            $re->execute([$freshId]); $f = $re->fetch(PDO::FETCH_ASSOC);
            $after = static function (PDO $db, string $col, int $uid) { $q = $db->prepare("SELECT {$col} FROM hf_users WHERE id = ?"); $q->execute([$uid]); return $q->fetchColumn(); };

            // Points — only what the ledger explains
            $pts = (int) max(0, min((int) $f['points_balance'], (int) floor(self::ledgerSum($db, 'hf_point_ledger', 'points', $freshId))));
            if ($pts > 0) {
                $d = $db->prepare('UPDATE hf_users SET points_balance = points_balance - ? WHERE id = ? AND points_balance >= ?');
                $d->execute([$pts, $freshId, $pts]);
                if ($d->rowCount() !== 1) throw new RuntimeException('fresh points changed');
                $db->prepare('UPDATE hf_users SET points_balance = points_balance + ? WHERE id = ?')->execute([$pts, $oldId]);
                $l = $db->prepare('INSERT INTO hf_point_ledger (user_id, direction, points, balance_after, event_type, reference_id, metadata_json, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())');
                $l->execute([$freshId, 'debit', $pts, (int) $after($db, 'points_balance', $freshId), 'account_recovery', $ref . '-out', json_encode(['to' => $oldId])]);
                $l->execute([$oldId, 'credit', $pts, (int) $after($db, 'points_balance', $oldId), 'account_recovery', $ref . '-in', json_encode(['from' => $freshId])]);
                $moved[] = ['key' => 'points', 'label' => 'Points', 'amount' => $pts, 'text' => number_format($pts)];
            }
            // Points on hold
            $h = $db->prepare('SELECT held_points FROM hf_points_hold WHERE user_id = ? FOR UPDATE');
            $h->execute([$freshId]);
            $held = (int) ($h->fetchColumn() ?: 0);
            if ($held > 0) {
                $d = $db->prepare('UPDATE hf_points_hold SET held_points = held_points - ? WHERE user_id = ? AND held_points >= ?');
                $d->execute([$held, $freshId, $held]);
                if ($d->rowCount() !== 1) throw new RuntimeException('fresh hold changed');
                $db->prepare('INSERT IGNORE INTO hf_points_hold (user_id, migrated_at) VALUES (?, NOW())')->execute([$oldId]);
                $db->prepare('UPDATE hf_points_hold SET held_points = held_points + ? WHERE user_id = ?')->execute([$held, $oldId]);
                $ev = $db->prepare('INSERT INTO hf_points_hold_events (user_id, event_type, amount, reference_id, created_at) VALUES (?, ?, ?, ?, NOW())');
                $ev->execute([$freshId, 'recovery_out', $held, $ref]);
                $ev->execute([$oldId, 'recovery_in', $held, $ref]);
                $moved[] = ['key' => 'held', 'label' => 'Points on hold', 'amount' => $held, 'text' => number_format($held)];
            }
            // Hearn Cash (pesos) — only what the ledger explains
            $cash = round(max(0.0, min((float) $f['cash_balance'], self::ledgerSum($db, 'hf_cash_ledger', 'amount', $freshId))), 2);
            if ($cash >= 0.01) {
                $d = $db->prepare('UPDATE hf_users SET cash_balance = cash_balance - ? WHERE id = ? AND cash_balance >= ?');
                $d->execute([$cash, $freshId, $cash]);
                if ($d->rowCount() !== 1) throw new RuntimeException('fresh cash changed');
                $db->prepare('UPDATE hf_users SET cash_balance = cash_balance + ? WHERE id = ?')->execute([$cash, $oldId]);
                $l = $db->prepare('INSERT INTO hf_cash_ledger (user_id, direction, amount, balance_after, event_type, reference_id, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())');
                $l->execute([$freshId, 'debit', $cash, (float) $after($db, 'cash_balance', $freshId), 'account_recovery', $ref . '-out']);
                $l->execute([$oldId, 'credit', $cash, (float) $after($db, 'cash_balance', $oldId), 'account_recovery', $ref . '-in']);
                $moved[] = ['key' => 'cash', 'label' => 'Hearn Cash', 'amount' => $cash, 'text' => self::hc($cash)];
            }
            // Tickets
            $tix = max(0, (int) $f['tickets_balance']);
            if ($tix > 0) {
                $d = $db->prepare('UPDATE hf_users SET tickets_balance = tickets_balance - ? WHERE id = ? AND tickets_balance >= ?');
                $d->execute([$tix, $freshId, $tix]);
                if ($d->rowCount() !== 1) throw new RuntimeException('fresh tickets changed');
                $db->prepare('UPDATE hf_users SET tickets_balance = tickets_balance + ? WHERE id = ?')->execute([$tix, $oldId]);
                $l = $db->prepare('INSERT INTO hf_ticket_ledger (user_id, direction, tickets, balance_after, event_type, reference_id, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())');
                $l->execute([$freshId, 'debit', $tix, (int) $after($db, 'tickets_balance', $freshId), 'account_recovery', $ref . '-out']);
                $l->execute([$oldId, 'credit', $tix, (int) $after($db, 'tickets_balance', $oldId), 'account_recovery', $ref . '-in']);
                $moved[] = ['key' => 'tickets', 'label' => 'Tickets', 'amount' => $tix, 'text' => number_format($tix)];
            }
            // Hearn Cash runs in progress, unclaimed minute grants and today's runs follow the listener.
            try {
                $db->prepare("UPDATE hf_hc_runs SET user_id = ? WHERE user_id = ? AND (status = 'running' OR day = ?)")->execute([$oldId, $freshId, HearnRunService::today()]);
                $db->prepare("UPDATE hf_hc_grants SET user_id = ? WHERE user_id = ? AND status = 'ready'")->execute([$oldId, $freshId]);
            } catch (PDOException $e) { if ($e->getCode() !== '42S02') throw $e; }   // Hearn Cash v2 tables not created yet

            // The channels this Telegram account already joined (and the social rewards it claimed) carry over.
            wzrCarrySocial($db, $freshId, $oldId, $tg);
            // The new Telegram profile moves to the old account; the fresh listener closes.
            $db->prepare('UPDATE hf_users SET telegram_id = ?, status = ?, last_seen_at = NOW() WHERE id = ?')->execute([-$freshId, 'suspended', $freshId]);
            $db->prepare('UPDATE hf_users SET telegram_id = ?, username = ?, first_name = ?, last_name = ?, photo_url = COALESCE(?, photo_url), last_seen_at = NOW() WHERE id = ?')
               ->execute([$tg, $fresh['username'], (string) $fresh['first_name'] !== '' ? $fresh['first_name'] : $old['first_name'], $fresh['last_name'],
                          ($fresh['photo_url'] ?? '') !== '' ? $fresh['photo_url'] : null, $oldId]);
            $db->commit();
            return ['moved' => $moved, 'already' => false, 'old_tg' => (int) $old['telegram_id']];
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    public function signIn(int $oldId, array $ctx): void
    {
        $q = $this->db()->prepare('SELECT telegram_id, username, first_name, last_name, photo_url FROM hf_users WHERE id = ?');
        $q->execute([$oldId]);
        $u = $q->fetch(PDO::FETCH_ASSOC);
        if (!$u || (int) $u['telegram_id'] !== (int) $ctx['tg_id']) return;
        // The same sign-in every launch does: it refreshes the session to the restored listener.
        hfAuthenticateTelegramUser(['id' => (int) $u['telegram_id'], 'username' => $u['username'], 'first_name' => (string) ($u['first_name'] ?: 'Listener'),
                                    'last_name' => $u['last_name'], 'photo_url' => (string) ($u['photo_url'] ?? '')]);
    }

    /* ------------------------------------------------------------ api helpers */

    /** Who is asking: the signed-in listener, cross-checked with the Telegram launch when the request carries one. */
    public static function context(array $user, array $input): array
    {
        $init = trim((string) ($_SERVER['HTTP_X_TELEGRAM_INIT_DATA'] ?? ($input['init_data'] ?? '')));
        $tgv = $init !== '' && strlen($init) < 4096 ? hfValidateTelegramInitData($init) : null;
        $tg = (int) ($user['telegram_id'] ?? 0);
        if ($tgv && (int) ($tgv['id'] ?? 0) !== $tg) throw new WzrError('RECOVERY_NO_REQUEST');
        $first = (string) ($tgv['first_name'] ?? $user['first_name'] ?? '');
        $last = (string) ($tgv['last_name'] ?? $user['last_name'] ?? '');
        $un = (string) ($tgv['username'] ?? $user['username'] ?? '');
        $name = trim(trim($first . ' ' . $last) . ($un !== '' ? ' (@' . $un . ')' : ''));
        return ['tg_id' => $tg, 'tg_name' => $name, 'user_id' => (int) $user['id']];
    }

    /** api 'recovery': operation state | start | verify | merge | email. Returns the data or throws WzrError. */
    public static function dispatch(array $user, array $input): array
    {
        $a = new self();
        $op = (string) ($input['operation'] ?? 'state');
        if ($op === 'email') return wzrSaveEmail('hearnify', (int) $user['id'], (string) ($input['email'] ?? ''), !empty($input['confirmed']));
        $ctx = self::context($user, $input);
        return match ($op) {
            'state' => wzrState($a, $ctx),
            'start' => wzrStart($a, $ctx, (string) ($input['email'] ?? ''), !empty($input['confirmed'])),
            'verify' => wzrVerify($a, $ctx, (int) ($input['request'] ?? 0), (string) ($input['code'] ?? '')),
            'merge' => wzrMerge($a, $ctx, (int) ($input['request'] ?? 0), (int) ($input['account'] ?? 0)),
            default => throw new WzrError('RECOVERY_UNAVAILABLE'),
        };
    }

    /** The receipt address for a cash-out (before anything changes). Throws WzrError. */
    public static function receiptEmail(array $user, array $input): string
    {
        return wzrReceiptEmail('hearnify', (int) $user['id'], (string) ($input['receipt_email'] ?? ''), !empty($input['receipt_email_ok']));
    }

    private static function mask(string $masked): string
    {
        $m = trim($masked);
        return $m === '' ? '' : (str_contains($m, '@') && !str_contains($m, '•') ? wzrEmailMask($m) : $m);
    }

    /**
     * The receipt of a saved request. $ref: hf_redemptions.request_uuid (Points: "HF-…") or the first 8 characters
     * Hearn Cash answers as its id (shown as "HC-…"). $labels: what the cash-out answered (label / gross_label /
     * fee_label / fee / spent). Never throws.
     */
    public static function queueReceipt(array $user, string $email, string $ref, array $labels): array
    {
        try {
            if ($email === '' || $ref === '') return [];
            $q = getHearnifyDB()->prepare('SELECT request_uuid, method, payout_masked, points, net_amount, currency_code, admin_note, status FROM hf_redemptions
                                           WHERE user_id = ? AND (request_uuid = ? OR request_uuid LIKE ?) ORDER BY id DESC LIMIT 1');
            $q->execute([(int) $user['id'], $ref, preg_replace('/[^A-Za-z0-9-]/', '', $ref) . '%']);
            $r = $q->fetch(PDO::FETCH_ASSOC);
            if (!$r) return [];
            if (!str_starts_with($ref, 'HF-')) $ref = 'HC-' . strtoupper(substr((string) $r['request_uuid'], 0, 8));
            $method = (string) $r['method'];
            $auto = str_starts_with((string) ($r['admin_note'] ?? ''), 'Automatic TON payout');
            $money = static fn(float $v, string $c): string => function_exists('waizDisplayMoney') ? waizDisplayMoney($v, $c) : ('₱' . number_format($v, 2));
            $cur = (string) ($r['currency_code'] ?: 'PHP');
            return wzrQueueReceipt('hearnify', (int) $user['id'], $email, [
                'ref' => $ref, 'kind' => (int) $r['points'] > 0 ? 'redeem' : 'withdraw',
                'receive' => (string) ($labels['label'] ?? '') !== '' ? (string) $labels['label'] : $money((float) $r['net_amount'], $cur),
                'gross' => (string) ($labels['gross_label'] ?? ''),
                'fee' => (string) ($labels['fee_label'] ?? '') !== '' && (float) ($labels['fee'] ?? 0) > 0 ? '−' . $labels['fee_label'] : '',
                'spent' => (string) ($labels['spent'] ?? ((int) $r['points'] > 0 ? number_format((int) $r['points']) . ' points' : '')),
                'method' => $method === 'TON' ? 'USDT on TON' : $method,
                'to' => self::mask((string) $r['payout_masked']),
                'auto' => $auto,
            ]);
        } catch (Throwable $e) { error_log('Hearnify receipt: ' . $e->getMessage()); return []; }
    }
}
