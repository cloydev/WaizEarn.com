<?php
declare(strict_types=1);

require_once __DIR__ . '/CompanyUserAdminService.php';
require_once __DIR__ . '/HearnifyRedemptionService.php';

/**
 * The three apps as the Promoters manager desk sees them (owner, 2026-11-27; promoters/src/Desk.php decides who asks).
 *
 *  - Withdrawals: the open Learnify, Hearnify and Pald Earn requests a person pays by hand, read with the dashboard's own
 *    queue SQL (CompanyUserAdminService::deskOpenRows). Never listed: TON payouts (the system wallet sends those) and the
 *    requests of the Telegram accounts in $skip — every manager ("to avoid manager will betrayed the system").
 *  - A decision runs through the dashboard's own settle function, so the refund, the receipts and the logs are the same:
 *      Learnify  updateRedeemStatus()                              (functions.php, under its per-request lock)
 *      Pald Earn CompanyUserAdminService::settlePaldearnRedemption()
 *      Hearnify  HearnifyRedemptionService::decide()                (the dashboard's api/hearnify/redemptions.php too)
 *  - Players: read-only balances and the latest points, cash and withdrawal history. A withdrawal's payout destination is
 *    shown in full with its account name (owner, 2026-12-19); destination() is kept for older desk screens.
 */
final class ManagerDeskService
{
    public const APPS = ['waiz' => 'Learnify', 'hear' => 'Hearnify', 'pald' => 'Pald Earn'];
    private const PER_APP = 200;
    private const SHOWN = 150;

    // ------------------------------------------------------------------ withdrawals
    /** Open hand-paid requests, oldest first (the order they should be paid in). $skip: Telegram id => true. */
    public static function queue(string $app, string $q, array $skip): array
    {
        $want = isset(self::APPS[$app]) ? [$app] : array_keys(self::APPS);
        $rows = []; $apps = []; $errors = [];
        foreach ($want as $key) {
            try {
                $list = self::open($key, $q, $skip);
                $apps[$key] = ['count' => count($list), 'usd' => round(array_sum(array_column($list, 'usd')), 2)];
                foreach ($list as $r) $rows[] = $r;
            } catch (Throwable $e) {
                error_log('Manager desk queue (' . $key . '): ' . $e->getMessage());
                $errors[] = self::APPS[$key] . ' cannot be reached right now.';
            }
        }
        usort($rows, static fn(array $a, array $b): int => strcmp($a['at'], $b['at']) ?: strcmp($a['app'] . $a['ref'], $b['app'] . $b['ref']));
        return ['rows' => array_slice($rows, 0, self::SHOWN), 'total' => count($rows), 'apps' => $apps, 'errors' => $errors];
    }

    /** What is waiting, per app (count and US$), for the desk's cards. */
    public static function openTotals(array $skip): array
    {
        $out = ['count' => 0, 'usd' => 0.0, 'apps' => []];
        foreach (array_keys(self::APPS) as $key) {
            try {
                $list = self::open($key, '', $skip);
                $usd = round(array_sum(array_column($list, 'usd')), 2);
                $out['apps'][$key] = ['count' => count($list), 'usd' => $usd];
                $out['count'] += count($list); $out['usd'] += $usd;
            } catch (Throwable $e) { error_log('Manager desk open totals (' . $key . '): ' . $e->getMessage()); $out['apps'][$key] = ['count' => 0, 'usd' => 0.0, 'error' => true]; }
        }
        $out['usd'] = round($out['usd'], 2);
        return $out;
    }

    private static function open(string $key, string $q, array $skip): array
    {
        $f = CompanyUserAdminService::normalizeQueueFilters(['app' => $key, 'status' => 'open', 'search' => $q, 'sort' => 'when', 'dir' => 'asc', 'per_page' => self::PER_APP]);
        $out = [];
        foreach (CompanyUserAdminService::deskOpenRows($key, $f, self::PER_APP) as $r) {
            if (!self::handPaid($key, $r) || isset($skip[(int) ($r['telegram_id'] ?? 0)])) continue;
            $out[] = self::view($key, $r);
        }
        return $out;
    }

    /** Paid by a person (not by the system wallet) and still waiting for that person. */
    private static function handPaid(string $key, array $r): bool
    {
        if (strcasecmp(trim((string) ($r['method'] ?? '')), 'TON') === 0 || ($r['method_key'] ?? '') === 'ton' || !empty($r['auto_ton'])) return false;
        if (($r['bucket'] ?? '') !== 'open') return false;
        if ($key === 'pald' && !empty($r['withdrawal_id'])) return in_array((string) ($r['withdrawal_status'] ?? ''), ['requested', 'under_review', 'approved'], true);
        if ($key === 'hear') return in_array((string) ($r['status'] ?? ''), ['pending', 'reviewing', 'approved'], true);
        return (string) ($r['status'] ?? '') === 'pending';
    }

    /**
     * One request as the desk lists it. Times are Manila. Since 2026-12-19 (owner: "do not add like reveal full … easy to
     * copy account number or address and see user account name … manager in promoters") the destination comes in full with
     * the account name — CompanyUserAdminService::queueAttachDest decrypts it for the rows a manager may settle — so the desk
     * needs no "Show account" step. 'qr_url' is the payout QR image when the player chose a QR.
     */
    private static function view(string $key, array $r): array
    {
        $qr = (string) ($r['qr'] ?? '');
        $user = trim((string) ($r['user'] ?? ''));
        $name = trim((string) ($r['account_name'] ?? ''));
        $account = trim((string) ($r['account'] ?? ''));
        // Hearnify rows that could not be read keep "Name · 09••••1234": split them like the dashboard does.
        if ($name === '' && str_contains($account, ' · ')) { [$name, $account] = array_map('trim', explode(' · ', $account, 2)); }
        return ['app' => $key, 'ref' => (string) $r['ref'], 'user' => $user !== '' ? $user : 'Player #' . (int) $r['user_id'], 'user_id' => (int) $r['user_id'],
            'status' => $key === 'pald' && !empty($r['withdrawal_status']) ? (string) $r['withdrawal_status'] : (string) $r['status'],
            'method' => (string) ($r['method'] ?? ''), 'method_key' => (string) ($r['method_key'] ?? 'wallet'),
            'amount' => round((float) ($r['net'] ?? 0), 2), 'currency' => strtoupper((string) ($r['currency'] ?? 'PHP')), 'usd' => self::usd($r),
            'account' => $qr !== '' ? 'QR code' : $account, 'name' => $name, 'masked' => !empty($r['sealed']), 'qr' => $qr !== '', 'qr_url' => $qr,
            'can_decline' => self::canDecline($key, $r),
            'cash_units' => (int) ($r['cash_units'] ?? 0), 'cash_name' => (string) ($r['cash_name'] ?? ''), 'points' => (int) ($r['points'] ?? 0),
            'at' => self::manila($key, (string) ($r['at'] ?? ''))];
    }

    /** Pald Earn's own rule (WalletService::transition, and the dashboard shows no Decline either): a Blue withdrawal it
     *  has already approved can only be paid. */
    public static function canDecline(string $key, array $r): bool
    {
        return !($key === 'pald' && !empty($r['withdrawal_id']) && in_array((string) ($r['withdrawal_status'] ?? ''), ['approved', 'processing'], true));
    }

    /** The request for a decision or for its destination — only while the desk may see it (else DomainException). */
    public static function item(string $app, string $ref, array $skip): array
    {
        if (!isset(self::APPS[$app])) throw new DomainException('Choose Learnify, Hearnify or Pald Earn.');
        $row = CompanyUserAdminService::redeemRow($app, $ref)['row'];
        if (isset($skip[(int) ($row['telegram_id'] ?? 0)])) throw new DomainException('The Waiz Earn team settles this withdrawal.');
        if (!self::handPaid($app, $row)) throw new DomainException('This withdrawal is no longer waiting for a manager. Refresh the list.');
        $row['usd'] = self::usd($row);
        return $row;
    }

    /** Where to send the money (full account, name, QR image). Logged in the app's audit and by Desk. */
    public static function destination(string $app, string $ref, array $skip, string $actor): array
    {
        $row = self::item($app, $ref, $skip);
        $qr = (string) ($row['qr'] ?? '');
        $account = $qr !== '' ? '' : (string) ($row['account'] ?? '');
        $name = (string) ($row['account_name'] ?? '');
        if ($app === 'hear') {
            $q = getHearnifyDB()->prepare('SELECT payout_encrypted, payout_masked FROM hf_redemptions WHERE request_uuid = ?');
            $q->execute([$ref]);
            $h = $q->fetch(PDO::FETCH_ASSOC) ?: [];
            $plain = hfAdminDecryptPayout((string) ($h['payout_encrypted'] ?? ''));
            $account = $plain !== '' ? $plain : (string) ($h['payout_masked'] ?? $account);
        } elseif ($app === 'pald' && !empty($row['withdrawal_id'])) {
            // Pald Earn keeps only a masked copy beside the request; the destination is sealed in pe_withdrawals_v2.
            require_once dirname(__DIR__, 2) . '/paldearn/bootstrap.php';
            $w = \PaldEarn\DB::one('SELECT destination_cipher FROM pe_withdrawals_v2 WHERE id = ?', [(int) $row['withdrawal_id']]);
            if ($w && (string) $w['destination_cipher'] !== '') {
                try {
                    $d = \PaldEarn\WalletService::decrypt((string) $w['destination_cipher']);
                    $account = trim((string) ($d['account'] ?? '')) ?: $account;
                    $name = trim((string) ($d['name'] ?? '')) ?: $name;
                } catch (Throwable $e) { error_log('Manager desk Pald destination: ' . $e->getMessage()); }
            }
            try { \PaldEarn\ProductService::audit($actor, 'destination_reveal', 'Promoters manager desk', ['withdrawal' => (int) $row['withdrawal_id']]); } catch (Throwable $e) {}
        }
        if (function_exists('logDashboardActivity')) logDashboardActivity('redeem_reveal', 'manager_desk', null, 'Promoters manager desk (' . $actor . ') opened the payout destination of ' . self::APPS[$app] . ' request ' . $ref, ['app' => $app, 'ref' => $ref, 'actor' => $actor]);
        return ['app' => $app, 'ref' => $ref, 'method' => (string) ($row['method'] ?? ''), 'account' => $account, 'name' => $name, 'qr' => $qr,
            'amount' => round((float) ($row['net'] ?? 0), 2), 'currency' => strtoupper((string) ($row['currency'] ?? 'PHP')), 'usd' => self::usd($row)];
    }

    /** The reference stored for a desk payment: the last 4 digits. Pald Earn refuses a reference two payouts share, so its
     *  copy also names the request. */
    public static function reference(string $app, array $item, string $last4): string
    {
        return '****' . $last4 . ($app === 'pald' ? ' · #' . (int) $item['id'] : '');
    }

    /**
     * Mark paid or decline through the app's own settle function. by_us: THIS call changed the request (not an earlier or
     * a parallel decision by someone else) — only then does the manager earn.
     */
    public static function settle(string $app, array $item, string $action, string $payRef, string $note, string $actor): array
    {
        $paid = $action === 'paid';
        $fail = static fn(string $m): array => ['ok' => false, 'by_us' => false, 'message' => $m];
        $ref = (string) $item['ref'];
        if ($app === 'waiz') {
            require_once dirname(__DIR__, 2) . '/shared/ton-payouts.php';
            $why = waizLearnifyTonRelease((int) $item['id']);
            if ($why !== '') return $fail($why);
            $res = updateRedeemStatus((int) $item['id'], $paid ? 'success' : 'declined', $paid ? '' : $note, '', $paid ? $payRef : '', $actor);
            if (empty($res['success'])) return $fail((string) ($res['message'] ?? 'This withdrawal could not be settled.'));
            $now = self::status('waiz', $ref);
            $fresh = !isset($res['message']);   // "already approved / declined" answers carry a message
            $byUs = $fresh && ($paid ? $now['bucket'] === 'paid' && $now['by'] === $actor : $now['bucket'] === 'declined');
            return ['ok' => true, 'by_us' => $byUs, 'message' => $byUs ? '' : 'Someone else already settled this withdrawal.'];
        }
        if ($app === 'pald') {
            try {
                $res = CompanyUserAdminService::settlePaldearnRedemption((int) $item['id'], $paid ? 'success' : 'declined', $paid ? '' : $note, $payRef, $actor);
            } catch (DomainException $e) { return $fail($e->getMessage()); }
            if (empty($res['success'])) return $fail((string) ($res['message'] ?? 'This withdrawal could not be settled.'));
            $now = self::status('pald', $ref);
            $msg = (string) ($res['message'] ?? '');
            $byUs = $paid ? $now['bucket'] === 'paid' && ($now['ref'] === $payRef || (empty($item['withdrawal_id']) && $msg === 'Redemption marked paid.'))
                          : $now['bucket'] === 'declined' && !str_starts_with($msg, 'Already') && !str_starts_with($msg, 'Withdrawal already');
            return ['ok' => true, 'by_us' => $byUs, 'message' => $byUs ? '' : 'Someone else already settled this withdrawal.'];
        }
        // Hearnify: a request still pending is approved first, as the dashboard's Approve with a reference does.
        if ($paid) {
            if (in_array((string) $item['status'], ['pending', 'reviewing'], true)) {
                [, $a] = HearnifyRedemptionService::decide($ref, 'approve', ['note' => '']);
                if (empty($a['success'])) return $fail((string) ($a['error']['message'] ?? 'This withdrawal could not be approved.'));
            }
            [, $p] = HearnifyRedemptionService::decide($ref, 'paid', ['payment_reference' => $payRef, 'note' => '']);
            if (empty($p['success'])) return $fail((string) ($p['error']['message'] ?? 'This withdrawal could not be marked paid.'));
            return ['ok' => true, 'by_us' => true, 'message' => ''];
        }
        [, $r] = HearnifyRedemptionService::decide($ref, 'reject', ['note' => $note]);
        if (empty($r['success'])) return $fail((string) ($r['error']['message'] ?? 'This withdrawal could not be declined.'));
        return ['ok' => true, 'by_us' => true, 'message' => ''];
    }

    /** Where a request stands now: bucket open|paid|declined|gone, its payment reference and who marked it paid. */
    public static function status(string $app, string $ref): array
    {
        try {
            if ($app === 'waiz') {
                $db = getDB();
                $cols = $db->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'redeem_transactions' AND COLUMN_NAME IN ('paid_reference','paid_by')")->fetchAll(PDO::FETCH_COLUMN) ?: [];
                $extra = count($cols) === 2 ? ', paid_reference, paid_by' : '';
                $q = $db->prepare("SELECT status{$extra} FROM redeem_transactions WHERE id = ?");
                $q->execute([(int) $ref]);
                $r = $q->fetch(PDO::FETCH_ASSOC);
                if (!$r) return ['bucket' => 'gone', 'ref' => '', 'by' => ''];
                $s = strtolower((string) $r['status']);
                return ['bucket' => in_array($s, ['success', 'approved'], true) ? 'paid' : ($s === 'pending' ? 'open' : 'declined'), 'ref' => (string) ($r['paid_reference'] ?? ''), 'by' => (string) ($r['paid_by'] ?? '')];
            }
            if ($app === 'pald') {
                require_once dirname(__DIR__, 2) . '/paldearn/bootstrap.php';
                $r = \PaldEarn\DB::one('SELECT r.status, w.status AS wstatus, w.payment_ref FROM pe_redeem r LEFT JOIN pe_withdrawals_v2 w ON w.redeem_id = r.id WHERE r.id = ?', [(int) $ref]);
                if (!$r) return ['bucket' => 'gone', 'ref' => '', 'by' => ''];
                $s = (string) ($r['wstatus'] ?? '');
                $bucket = $s !== '' ? ($s === 'paid' ? 'paid' : (in_array($s, ['rejected', 'cancelled', 'refunded'], true) ? 'declined' : 'open'))
                                    : (strtolower((string) $r['status']) === 'success' ? 'paid' : (strtolower((string) $r['status']) === 'pending' ? 'open' : 'declined'));
                return ['bucket' => $bucket, 'ref' => (string) ($r['payment_ref'] ?? ''), 'by' => ''];
            }
            $q = getHearnifyDB()->prepare('SELECT status, payment_reference FROM hf_redemptions WHERE request_uuid = ?');
            $q->execute([$ref]);
            $r = $q->fetch(PDO::FETCH_ASSOC);
            if (!$r) return ['bucket' => 'gone', 'ref' => '', 'by' => ''];
            $s = (string) $r['status'];
            return ['bucket' => $s === 'paid' ? 'paid' : (in_array($s, ['rejected', 'cancelled'], true) ? 'declined' : 'open'), 'ref' => (string) ($r['payment_reference'] ?? ''), 'by' => ''];
        } catch (Throwable $e) {
            error_log('Manager desk status (' . $app . '): ' . $e->getMessage());
            return ['bucket' => 'unknown', 'ref' => '', 'by' => ''];
        }
    }

    // ------------------------------------------------------------------ the week
    /**
     * Withdrawals of the Manila week $from..$to (Y-m-d, Monday–Sunday) in the three apps, managers' own left out:
     * paid (count, US$) and requested (count, US$), per app.
     */
    public static function week(string $from, string $to, array $skip): array
    {
        $tz = new DateTimeZone('Asia/Manila');
        $start = new DateTimeImmutable($from . ' 00:00:00', $tz);
        $end = (new DateTimeImmutable($to . ' 00:00:00', $tz))->modify('+1 day');
        $local = [$start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s')];
        $utcZ = new DateTimeZone('UTC');
        $utc = [$start->setTimezone($utcZ)->format('Y-m-d H:i:s'), $end->setTimezone($utcZ)->format('Y-m-d H:i:s')];
        $out = ['paid' => ['count' => 0, 'usd' => 0.0], 'requested' => ['count' => 0, 'usd' => 0.0], 'apps' => []];
        foreach (array_keys(self::APPS) as $key) {
            $app = ['paid' => ['count' => 0, 'usd' => 0.0], 'requested' => ['count' => 0, 'usd' => 0.0]];
            try {
                foreach (['paid', 'requested'] as $kind) {
                    foreach (self::weekRows($key, $kind, $key === 'pald' ? $utc : $local) as [$tg, $usd]) {
                        if (isset($skip[$tg])) continue;
                        $app[$kind]['count']++; $app[$kind]['usd'] += $usd;
                    }
                    $app[$kind]['usd'] = round($app[$kind]['usd'], 2);
                    $out[$kind]['count'] += $app[$kind]['count']; $out[$kind]['usd'] += $app[$kind]['usd'];
                }
            } catch (Throwable $e) { error_log('Manager desk week (' . $key . '): ' . $e->getMessage()); $app['error'] = true; }
            $out['apps'][$key] = $app;
        }
        $out['paid']['usd'] = round($out['paid']['usd'], 2);
        $out['requested']['usd'] = round($out['requested']['usd'], 2);
        return $out;
    }

    /** [[telegram id, US$], …] of one app's paid or requested withdrawals in [from, to). */
    private static function weekRows(string $key, string $kind, array $range): array
    {
        $out = [];
        if ($key === 'waiz') {
            $db = getDB();
            $hasPaidAt = (bool) $db->query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'redeem_transactions' AND COLUMN_NAME = 'paid_at'")->fetchColumn();
            $when = $kind === 'paid' ? ($hasPaidAt ? 'COALESCE(r.paid_at, r.updated_at)' : 'r.updated_at') : 'r.created_at';
            $status = $kind === 'paid' ? "r.status IN ('success','approved') AND " : '';
            $q = $db->prepare("SELECT r.pesos, r.currency, u.geo_country, COALESCE(NULLIF(u.telegram_id,0), u.tg_user_id) AS tg FROM redeem_transactions r LEFT JOIN users u ON u.id = r.user_id
                               WHERE {$status}{$when} >= ? AND {$when} < ? LIMIT 20000");
            $q->execute($range);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $cur = strtoupper(trim((string) ($r['currency'] ?? '')));
                if ($cur === '') $cur = function_exists('waizDashLegacyRedeemCurrency') ? (string) waizDashLegacyRedeemCurrency((string) ($r['geo_country'] ?? '')) : 'PHP';
                $out[] = [(int) ($r['tg'] ?? 0), self::toUsd((float) $r['pesos'], $cur)];
            }
            return $out;
        }
        if ($key === 'hear') {
            $when = $kind === 'paid' ? 'COALESCE(r.paid_at, r.updated_at)' : 'r.created_at';
            $status = $kind === 'paid' ? "r.status = 'paid' AND " : '';
            $q = getHearnifyDB()->prepare("SELECT r.points, r.currency_code, r.cash_amount, r.fee_amount, r.net_amount, u.telegram_id AS tg FROM hf_redemptions r LEFT JOIN hf_users u ON u.id = r.user_id
                                           WHERE {$status}{$when} >= ? AND {$when} < ? LIMIT 20000");
            $q->execute($range);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) $out[] = [(int) ($r['tg'] ?? 0), self::toUsd(hfAdminRedemptionNet($r), strtoupper((string) ($r['currency_code'] ?: 'PHP')))];
            return $out;
        }
        require_once dirname(__DIR__, 2) . '/paldearn/bootstrap.php';
        $when = $kind === 'paid' ? 'w.updated_at' : 'w.created_at';
        $status = $kind === 'paid' ? "w.status = 'paid' AND " : '';
        foreach (\PaldEarn\DB::all("SELECT w.usd_nano, u.tg_id AS tg FROM pe_withdrawals_v2 w LEFT JOIN pe_users u ON u.id = w.user_id WHERE {$status}{$when} >= ? AND {$when} < ? LIMIT 20000", $range) as $r)
            $out[] = [(int) ($r['tg'] ?? 0), round((int) $r['usd_nano'] / 1e9, 4)];
        // Requests from before the Blue wallet (no pe_withdrawals_v2 row) are in pesos.
        $when = $kind === 'paid' ? 'r.updated_at' : 'r.created_at';
        $status = $kind === 'paid' ? "r.status = 'success' AND " : '';
        foreach (\PaldEarn\DB::all("SELECT r.pesos, u.tg_id AS tg FROM pe_redeem r LEFT JOIN pe_withdrawals_v2 w ON w.redeem_id = r.id LEFT JOIN pe_users u ON u.id = r.user_id
                                    WHERE w.id IS NULL AND {$status}{$when} >= ? AND {$when} < ? LIMIT 20000", $range) as $r)
            $out[] = [(int) ($r['tg'] ?? 0), self::toUsd((float) $r['pesos'], 'PHP')];
        return $out;
    }

    // ------------------------------------------------------------------ players (read-only)
    /** Search by name, @username, player id or Telegram id; without a search, the players seen most recently. */
    public static function users(string $app, string $q): array
    {
        $want = isset(self::APPS[$app]) ? [$app] : array_keys(self::APPS);
        $q = ltrim(trim($q), '@');
        $rows = []; $errors = [];
        foreach ($want as $key) {
            try { foreach (self::findUsers($key, $q, count($want) > 1 ? 20 : 50) as $r) $rows[] = $r; }
            catch (Throwable $e) { error_log('Manager desk users (' . $key . '): ' . $e->getMessage()); $errors[] = self::APPS[$key] . ' cannot be reached right now.'; }
        }
        usort($rows, static fn(array $a, array $b): int => strcmp((string) $b['last_seen'], (string) $a['last_seen']));
        return ['rows' => $rows, 'errors' => $errors];
    }

    private static function findUsers(string $key, string $q, int $limit): array
    {
        $digits = $q !== '' && ctype_digit($q);
        $like = '%' . addcslashes($q, '%_\\') . '%';
        if ($key === 'waiz') {
            $where = $q === '' ? '' : ($digits ? 'WHERE username LIKE ? OR id = ? OR telegram_id = ? OR tg_user_id = ?' : 'WHERE username LIKE ?');
            $st = getDB()->prepare("SELECT id, username AS name, COALESCE(NULLIF(telegram_id,0), tg_user_id) AS tg, points, waiz_cash AS cash, status, last_seen, created_at
                                    FROM users {$where} ORDER BY last_seen DESC LIMIT {$limit}");
            $st->execute($q === '' ? [] : ($digits ? [$like, $q, $q, $q] : [$like]));
            return array_map(static fn(array $r): array => self::person('waiz', $r, (float) $r['cash'], 'Waiz Cash'), $st->fetchAll(PDO::FETCH_ASSOC) ?: []);
        }
        if ($key === 'hear') {
            if (!function_exists('hfHasDatabase') || !hfHasDatabase()) throw new RuntimeException('Hearnify database is not configured.');
            $where = $q === '' ? '' : ($digits ? 'WHERE username LIKE ? OR first_name LIKE ? OR id = ? OR telegram_id = ?' : 'WHERE username LIKE ? OR first_name LIKE ?');
            $st = getHearnifyDB()->prepare("SELECT id, COALESCE(NULLIF(username,''), first_name) AS name, telegram_id AS tg, points_balance AS points, cash_balance AS cash, status,
                                                   last_seen_at AS last_seen, created_at FROM hf_users {$where} ORDER BY last_seen_at DESC LIMIT {$limit}");
            $st->execute($q === '' ? [] : ($digits ? [$like, $like, $q, $q] : [$like, $like]));
            return array_map(static fn(array $r): array => self::person('hear', $r, self::hearnUnits((float) $r['cash']), 'Hearn Cash'), $st->fetchAll(PDO::FETCH_ASSOC) ?: []);
        }
        require_once dirname(__DIR__, 2) . '/paldearn/bootstrap.php';
        $where = $q === '' ? '' : ($digits ? 'WHERE username LIKE ? OR id = ? OR tg_id = ?' : 'WHERE username LIKE ?');
        $rows = \PaldEarn\DB::all("SELECT id, username AS name, tg_id AS tg, points, 'active' AS status, DATE_ADD(last_seen, INTERVAL 8 HOUR) AS last_seen,
                                          DATE_ADD(created_at, INTERVAL 8 HOUR) AS created_at FROM pe_users {$where} ORDER BY last_seen DESC LIMIT {$limit}",
            $q === '' ? [] : ($digits ? [$like, $q, $q] : [$like]));
        return array_map(static fn(array $r): array => self::person('pald', $r, null, ''), $rows);
    }

    private static function person(string $key, array $r, ?float $cash, string $cashName): array
    {
        $name = trim((string) ($r['name'] ?? ''));
        return ['app' => $key, 'id' => (int) $r['id'], 'name' => $name !== '' ? $name : 'Player #' . (int) $r['id'], 'tg' => (string) ((int) ($r['tg'] ?? 0) ?: ''),
            'points' => (int) ($r['points'] ?? 0), 'cash' => $cash === null ? null : round($cash, 2), 'cash_name' => $cashName,
            'status' => (string) ($r['status'] ?? 'active'), 'last_seen' => (string) ($r['last_seen'] ?? ''), 'joined' => (string) ($r['created_at'] ?? '')];
    }

    /** One player: balances and the latest points, cash and withdrawals. Nothing here changes anything. */
    public static function user(string $app, int $id): array
    {
        if ($id < 1) throw new DomainException('That player was not found.');
        return match ($app) { 'waiz' => self::learnifyUser($id), 'hear' => self::hearnifyUser($id), 'pald' => self::paldUser($id),
            default => throw new DomainException('Choose Learnify, Hearnify or Pald Earn.') };
    }

    private static function learnifyUser(int $id): array
    {
        $db = getDB();
        $q = $db->prepare('SELECT id, username AS name, COALESCE(NULLIF(telegram_id,0), tg_user_id) AS tg, points, waiz_cash AS cash, status, last_seen, created_at FROM users WHERE id = ?');
        $q->execute([$id]);
        $u = $q->fetch(PDO::FETCH_ASSOC) ?: throw new DomainException('That player was not found.');
        $points = self::rows($db, 'SELECT source AS what, points AS amount, status AS state, created_at AS at FROM points_history WHERE user_id = ? ORDER BY id DESC LIMIT 40', [$id],
            static fn(array $r): array => ['what' => (string) $r['what'], 'amount' => (int) $r['amount'], 'unit' => 'points', 'state' => strtolower((string) $r['state']), 'at' => (string) $r['at']]);
        $cash = self::rows($db, 'SELECT description AS what, amount, type, created_at AS at FROM waiz_cash_transactions WHERE user_id = ? ORDER BY id DESC LIMIT 40', [$id],
            static fn(array $r): array => ['what' => (string) ($r['what'] ?: 'Waiz Cash'), 'amount' => round((float) $r['amount'] * ($r['type'] === 'debit' ? -1 : 1), 2), 'unit' => 'WC', 'state' => '', 'at' => (string) $r['at']]);
        $wd = self::rows($db, "SELECT id, method, pesos AS amount, COALESCE(NULLIF(currency,''),'PHP') AS currency, status, created_at AS at FROM redeem_transactions WHERE user_id = ? ORDER BY id DESC LIMIT 15", [$id],
            static fn(array $r): array => self::withdrawal($r['id'], $r['method'], (float) $r['amount'], (string) $r['currency'], strtolower((string) $r['status']) === 'success' ? 'paid' : strtolower((string) $r['status']), (string) $r['at']));
        return self::profile('waiz', $u, [['Points', (int) $u['points'], 'points'], ['Waiz Cash', round((float) $u['cash'], 2), 'WC']], $points, $cash, $wd);
    }

    private static function hearnifyUser(int $id): array
    {
        if (!function_exists('hfHasDatabase') || !hfHasDatabase()) throw new DomainException('Hearnify cannot be reached right now.');
        $db = getHearnifyDB();
        $q = $db->prepare("SELECT id, COALESCE(NULLIF(username,''), first_name) AS name, telegram_id AS tg, points_balance AS points, cash_balance AS cash, status, last_seen_at AS last_seen, created_at FROM hf_users WHERE id = ?");
        $q->execute([$id]);
        $u = $q->fetch(PDO::FETCH_ASSOC) ?: throw new DomainException('That player was not found.');
        $sign = static fn(array $r, float $v): float => ($r['direction'] ?? '') === 'debit' ? -$v : $v;
        $points = self::rows($db, 'SELECT direction, points, event_type, created_at FROM hf_point_ledger WHERE user_id = ? ORDER BY id DESC LIMIT 40', [$id],
            static fn(array $r): array => ['what' => self::label((string) $r['event_type']), 'amount' => (int) $sign($r, (float) $r['points']), 'unit' => 'points', 'state' => '', 'at' => (string) $r['created_at']]);
        $cash = self::rows($db, 'SELECT direction, amount, event_type, created_at FROM hf_cash_ledger WHERE user_id = ? ORDER BY id DESC LIMIT 40', [$id],
            static fn(array $r): array => ['what' => self::label((string) $r['event_type']), 'amount' => round($sign($r, self::hearnUnits((float) $r['amount'])), 2), 'unit' => 'HC', 'state' => '', 'at' => (string) $r['created_at']]);
        $wd = self::rows($db, "SELECT id, method, points, cash_amount, fee_amount, net_amount, COALESCE(NULLIF(currency_code,''),'PHP') AS currency_code, status, created_at FROM hf_redemptions WHERE user_id = ? ORDER BY id DESC LIMIT 15", [$id],
            static fn(array $r): array => self::withdrawal($r['id'], $r['method'], hfAdminRedemptionNet($r), (string) $r['currency_code'], (string) $r['status'], (string) $r['created_at']));
        return self::profile('hear', $u, [['Points', (int) $u['points'], 'points'], ['Hearn Cash', round(self::hearnUnits((float) $u['cash']), 2), 'HC']], $points, $cash, $wd);
    }

    private static function paldUser(int $id): array
    {
        require_once dirname(__DIR__, 2) . '/paldearn/bootstrap.php';
        $u = \PaldEarn\DB::one('SELECT id, username AS name, tg_id AS tg, points, total_earned, DATE_ADD(last_seen, INTERVAL 8 HOUR) AS last_seen, DATE_ADD(created_at, INTERVAL 8 HOUR) AS created_at FROM pe_users WHERE id = ?', [$id])
            ?: throw new DomainException('That player was not found.');
        $u['status'] = 'active';
        $balances = [];
        $points = [];
        if (\PaldEarn\DB::one('SELECT user_id FROM pe_profiles WHERE user_id = ?', [$id])) {
            // The Blue wallet (2026-11): Points, Gold, Blue and Irons, shown as the app shows them.
            $b = \PaldEarn\LedgerService::balances($id);
            $balances = [['Points', (int) $b['points'], 'points'], ['Gold', round($b['gold'] / 1000, 3), 'Gold'], ['Blue', round($b['blue'] / 1e6, 2), 'Blue'], ['Irons', (int) $b['iron'], 'Irons']];
            $div = ['points' => 1, 'gold' => 1000, 'blue' => 1e6, 'iron' => 1, 'obsidian' => 1];
            $tx = [];
            foreach (\PaldEarn\DB::all("SELECT l.id, l.kind, DATE_ADD(l.created_at, INTERVAL 8 HOUR) AS at, e.asset, e.delta FROM pe_ledger l JOIN pe_entries e ON e.transaction_id = l.id AND e.owner = CONCAT('user:', l.user_id)
                                        WHERE l.user_id = ? ORDER BY l.id DESC LIMIT 120", [$id]) as $r) {
                $k = (int) $r['id'];
                $tx[$k] ??= ['what' => self::label((string) $r['kind']), 'parts' => [], 'at' => (string) $r['at']];
                $v = (float) $r['delta'] / ($div[$r['asset']] ?? 1);
                $tx[$k]['parts'][] = ($v > 0 ? '+' : '') . rtrim(rtrim(number_format($v, 3, '.', ','), '0'), '.') . ' ' . ucfirst($r['asset'] === 'iron' ? 'irons' : (string) $r['asset']);
            }
            foreach (array_slice($tx, 0, 40) as $t) $points[] = ['what' => $t['what'], 'amount' => null, 'text' => implode(' · ', $t['parts']), 'unit' => '', 'state' => '', 'at' => $t['at']];
        } else {
            $balances = [['Points', (int) $u['points'], 'points']];
            foreach (\PaldEarn\DB::all('SELECT type, points, note, DATE_ADD(created_at, INTERVAL 8 HOUR) AS at FROM pe_log WHERE user_id = ? ORDER BY id DESC LIMIT 40', [$id]) as $r)
                $points[] = ['what' => self::label((string) $r['type']) . ($r['note'] ? ' · ' . $r['note'] : ''), 'amount' => (int) $r['points'], 'unit' => 'points', 'state' => '', 'at' => (string) $r['at']];
        }
        $wd = [];
        foreach (\PaldEarn\DB::all("SELECT r.id, r.method, r.pesos, r.status, w.status AS wstatus, DATE_ADD(r.created_at, INTERVAL 8 HOUR) AS at FROM pe_redeem r LEFT JOIN pe_withdrawals_v2 w ON w.redeem_id = r.id
                                    WHERE r.user_id = ? ORDER BY r.id DESC LIMIT 15", [$id]) as $r) {
            $s = (string) ($r['wstatus'] ?: (strtolower((string) $r['status']) === 'success' ? 'paid' : $r['status']));
            $wd[] = self::withdrawal($r['id'], $r['method'], (float) $r['pesos'], 'PHP', $s, (string) $r['at']);
        }
        return self::profile('pald', $u, $balances, $points, [], $wd);
    }

    private static function profile(string $app, array $u, array $balances, array $points, array $cash, array $withdrawals): array
    {
        $name = trim((string) ($u['name'] ?? ''));
        return ['app' => $app, 'app_name' => self::APPS[$app], 'id' => (int) $u['id'], 'name' => $name !== '' ? $name : 'Player #' . (int) $u['id'], 'tg' => (string) ((int) ($u['tg'] ?? 0) ?: ''),
            'status' => (string) ($u['status'] ?? 'active'), 'joined' => (string) ($u['created_at'] ?? ''), 'last_seen' => (string) ($u['last_seen'] ?? ''),
            'balances' => array_map(static fn(array $b): array => ['label' => $b[0], 'value' => $b[1], 'unit' => $b[2]], $balances),
            'points' => $points, 'cash' => $cash, 'withdrawals' => $withdrawals];
    }

    private static function withdrawal(mixed $id, mixed $method, float $amount, string $currency, string $status, string $at): array
    {
        $s = strtolower($status);
        $bucket = in_array($s, ['paid', 'success', 'approved_paid'], true) ? 'paid' : (in_array($s, ['declined', 'rejected', 'cancelled', 'refunded', 'failed'], true) ? 'declined' : 'open');
        return ['id' => (string) $id, 'method' => (string) $method, 'amount' => round($amount, 2), 'currency' => strtoupper($currency ?: 'PHP'), 'status' => $s, 'bucket' => $bucket, 'at' => $at];
    }

    private static function rows(PDO $db, string $sql, array $args, callable $map): array
    {
        try { $q = $db->prepare($sql); $q->execute($args); return array_map($map, $q->fetchAll(PDO::FETCH_ASSOC) ?: []); }
        catch (Throwable $e) { error_log('Manager desk history: ' . $e->getMessage()); return []; }
    }

    /** "listen_cycle" → "Listen cycle". */
    private static function label(string $kind): string
    {
        $s = trim(str_replace('_', ' ', $kind));
        return $s === '' ? 'Activity' : mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1);
    }

    // ------------------------------------------------------------------ money
    /** The request's value in US$ (what the manager's earnings are counted from). */
    public static function usd(array $r): float
    {
        // A Pald Earn Blue withdrawal carries its exact value: 1 Blue micro-unit = 10 US nano-dollars.
        if (($r['app'] ?? '') === 'pald' && (int) ($r['blue_micro'] ?? 0) > 0) {
            $nano = class_exists('\PaldEarn\LedgerService') ? (int) (\PaldEarn\LedgerService::VALUE['blue'] ?? 10) : 10;
            return round((int) $r['blue_micro'] * $nano / 1e9, 4);
        }
        $cur = strtoupper((string) ($r['currency'] ?? 'PHP'));
        $net = (float) ($r['net'] ?? 0);
        if ($cur === 'USD' || $cur === 'USDT') return round($net, 4);
        $php = (float) ($r['php_value'] ?? 0);
        if ($php <= 0) return self::toUsd($net, $cur);
        return round($php / self::phpPerUsd(), 4);
    }

    private static function toUsd(float $amount, string $currency): float
    {
        $currency = strtoupper($currency ?: 'PHP');
        if ($currency === 'USD' || $currency === 'USDT') return round($amount, 4);
        $php = $currency === 'PHP' ? $amount : (function_exists('waizConvertToPhp') ? (float) waizConvertToPhp($amount, $currency) : $amount);
        return round($php / self::phpPerUsd(), 4);
    }

    private static function phpPerUsd(): float
    {
        static $rate = null;
        if ($rate !== null) return $rate;
        $v = function_exists('waizConvertToPhp') ? (float) waizConvertToPhp(1.0, 'USD') : 0.0;
        return $rate = $v > 1 ? $v : 60.0;
    }

    /** Hearn Cash is stored in pesos; the app counts it in units (1,000 = $1). */
    private static function hearnUnits(float $php): float
    {
        if (!function_exists('waizCashUnitsForPhp') && is_file(dirname(__DIR__, 2) . '/shared/cash-v2.php')) require_once dirname(__DIR__, 2) . '/shared/cash-v2.php';
        return function_exists('waizCashUnitsForPhp') ? (float) waizCashUnitsForPhp($php) : round($php / 0.06, 2);
    }

    /** 0917 ••• 4567 · ju•••@gmail.com — enough to recognise, not enough to pay. */
    public static function mask(string $account): string
    {
        $a = trim($account);
        if ($a === '' || str_contains($a, '•') || str_contains($a, '*')) return $a;
        if (str_contains($a, '@')) { [$u, $h] = explode('@', $a, 2); return mb_substr($u, 0, 2) . '•••@' . $h; }
        $len = mb_strlen($a);
        if ($len >= 10) return mb_substr($a, 0, 4) . ' ••• ' . mb_substr($a, -4);
        if ($len >= 5) return mb_substr($a, 0, 2) . ' ••• ' . mb_substr($a, -2);
        return '•••';
    }

    /** Pald Earn stores request times in UTC; the other two apps in Manila time. */
    private static function manila(string $key, string $at): string
    {
        if ($key !== 'pald' || $at === '') return $at;
        $t = strtotime($at . ' UTC');
        return $t ? (new DateTimeImmutable('@' . $t))->setTimezone(new DateTimeZone('Asia/Manila'))->format('Y-m-d H:i:s') : $at;
    }
}
