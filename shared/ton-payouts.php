<?php
declare(strict_types=1);

/**
 * TON PAYOUTS AN OPERATOR APPROVES ARE SENT BY THE SYSTEM WALLET (owner, 2026-11-13: "when a user redeems or withdraws
 * to a TON wallet, the admin approves so the system wallet sends the payout automatically").
 *
 * The wallet and its one sender live in Pald Earn (PaldEarn\TonJobService: one message at a time, every message emulated
 * by the wallet contract before it is broadcast, paid only when the chain shows the USDT arriving). This file is the
 * dashboard's side of it, loaded where root functions.php is (the dashboard and telegram_schedule.php):
 *  - waizTonState()             is automatic sending possible right now (a connected wallet in Live mode)?
 *  - waizLearnifyTonSend($id)   an operator approved a pending Learnify TON cash-out → the cash-out is marked FIRST
 *                               (ton_job_id), then the job is queued, and the player gets the "approved" receipt.
 *                               Anything the sender refuses leaves it pending for a hand payout, exactly as before.
 *  - waizLearnifyTonRelease($id) before an operator declines or hand-pays it: a job not sent yet is taken back.
 *  - waizTonSettle()            every app: Learnify through updateRedeemStatus() (paid with the transaction hash, or —
 *                               proven never sent — declined so the Points return), Hearnify through
 *                               HearnTonPayout::sync(), Pald Earn through TonJobService::settlePald().
 * Hearnify's and Pald Earn's own halves: hearnify/services/HearnTonPayout.php, paldearn/services/WalletService.php.
 */

if (!function_exists('waizTonPald')) {
    /** Pald Earn's code (the sender) is loaded and reachable. */
    function waizTonPald(): bool
    {
        static $ok = null;
        if ($ok !== null) return $ok;
        try {
            require_once dirname(__DIR__) . '/shared/app-dbs.php';
            $ok = waizPaldearnPdo() !== null && class_exists('\\PaldEarn\\TonJobService');
        } catch (Throwable $e) {
            error_log('waizTonPald: ' . $e->getMessage());
            $ok = false;
        }
        return $ok;
    }

    /** What the Redeem center shows: Live (approving a TON payout sends it), Test, or not connected. */
    function waizTonState(): array
    {
        $out = ['live' => false, 'mode' => 'off', 'source' => 'system', 'connected' => false, 'max_usdt' => 0, 'daily_usdt' => 0];
        try {
            if (!waizTonPald()) return $out;
            $connected = \PaldEarn\Ton\TonPayout::connected();
            $mode = $connected ? ((\PaldEarn\Ton\TonPayout::stored()['mode'] ?? 'test') === 'live' ? 'live' : 'test') : 'off';
            $view = \PaldEarn\Ton\TonPayout::view();
            $c = is_array($view['check'] ?? null) ? $view['check'] : [];
            $ok = ($c['status'] ?? '') === 'active';
            $byHand = 0;
            try { $byHand = (int) (\PaldEarn\DB::one("SELECT COUNT(*) n FROM pe_obs_payouts WHERE status = 'held'")['n'] ?? 0); } catch (Throwable $e) { /* before migration 044 */ }
            // 'live' = approving a TON payout sends it: a connected wallet, LIVE, and chosen as the payer (2026-11-14:
            // "the admin can choose the system wallet or his own wallet"). 'source' = who pays: system | manual.
            return ['live' => \PaldEarn\TonJobService::live(), 'mode' => $mode, 'source' => (string) ($view['source'] ?? 'system'), 'connected' => $connected,
                    'address' => (string) ($view['address'] ?? ''),
                    'usdt' => $ok ? round((int) ($c['usdt_micro'] ?? 0) / 1e6, 2) : null, 'ton' => $ok ? round((int) ($c['ton_nano'] ?? 0) / 1e9, 3) : null,
                    'waiting_usdt' => $ok ? round((int) ($c['waiting_micro'] ?? 0) / 1e6, 2) : null, 'checked_at' => (string) ($c['at'] ?? ''), 'check' => (string) ($c['status'] ?? ''),
                    'obs_by_hand' => $byHand,
                    'max_usdt' => \PaldEarn\TonJobService::APPROVED_MAX_MICRO / 1e6, 'daily_usdt' => \PaldEarn\TonJobService::APPROVED_DAILY_MICRO / 1e6];
        } catch (Throwable $e) {
            error_log('waizTonState: ' . $e->getMessage());
            return $out;
        }
    }

    /** Redeem center: who pays TON payouts — the system wallet (automatic) or the operator's own wallet (by hand). */
    function waizTonSetSource(string $source, string $actor, string $reason): array
    {
        if (!waizTonPald()) return ['success' => false, 'message' => 'Pald Earn (the TON sender) cannot be reached right now.'];
        try {
            \PaldEarn\Ton\TonPayout::setSource($source, $actor, $reason);
        } catch (DomainException $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
        return ['success' => true, 'ton' => waizTonState(),
                'message' => $source === 'manual' ? 'TON payouts are now paid from your own wallet: nothing is sent automatically.' : 'TON payouts are sent by the system wallet again (while it is LIVE).'];
    }

    /**
     * Redeem center: a TON payout the system wallet holds but has NOT sent (queued, or waiting for funds) was paid by the
     * operator from their own wallet (2026-11-14). The job is recorded paid with that transaction's hash — the system wallet
     * will never send it — and the app marks the payout paid with its usual receipt. $key: waiz | hear | pald.
     */
    function waizTonManualPay(string $key, string $ref, string $tx, string $actor, string $reason): array
    {
        if (!waizTonPald()) return ['success' => false, 'message' => 'Pald Earn (the TON sender) cannot be reached right now.'];
        [$app, $jobRef] = match ($key) {
            'waiz' => ['learnify', 'learn-' . (int) $ref],
            'hear' => ['hearnify', 'hf-' . preg_replace('/[^A-Za-z0-9-]/', '', $ref)],
            'pald' => ['paldearn', 'paldw-' . (int) $ref],
            default => ['', ''],
        };
        if ($app === '') return ['success' => false, 'message' => 'Unknown app.'];
        $job = \PaldEarn\TonJobService::byRef($app, $jobRef);
        if (!$job) return ['success' => false, 'message' => 'The system wallet does not hold this payout. Use "Approve by hand" / "Paid" with the transfer reference instead.'];
        try {
            \PaldEarn\TonJobService::resolve(['id' => (int) $job['id'], 'op' => 'manual', 'tx_hash' => $tx], $actor, $reason !== '' ? $reason : 'paid from the operator wallet (Redeem center)');
        } catch (DomainException $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
        try { waizTonSettle(); } catch (Throwable $e) { error_log('waizTonManualPay settle: ' . $e->getMessage()); }
        return ['success' => true, 'message' => 'Recorded as paid from your wallet (' . number_format((int) $job['net_micro'] / 1e6, 2) . ' USDT). The player gets the paid receipt.'];
    }

    /** The full TON address of a payout the system wallet holds, for an operator paying it from their own wallet. Audited. */
    function waizTonRevealJob(string $key, string $ref, string $actor): array
    {
        if (!waizTonPald()) return ['success' => false, 'message' => 'Pald Earn cannot be reached right now.'];
        [$app, $jobRef] = match ($key) {
            'waiz' => ['learnify', 'learn-' . (int) $ref],
            'hear' => ['hearnify', 'hf-' . preg_replace('/[^A-Za-z0-9-]/', '', $ref)],
            'pald' => ['paldearn', 'paldw-' . (int) $ref],
            default => ['', ''],
        };
        $job = $app !== '' ? \PaldEarn\TonJobService::byRef($app, $jobRef) : null;
        if (!$job) return ['success' => false, 'message' => 'The system wallet does not hold this payout.'];
        try { $r = \PaldEarn\TonJobService::reveal((int) $job['id'], $actor, 'pay from my own wallet (Redeem center)'); }
        catch (Throwable $e) { return ['success' => false, 'message' => $e->getMessage()]; }
        return ['success' => true, 'address' => $r['address'], 'memo' => $r['memo'], 'usdt' => $r['usdt'], 'status' => $r['status']];
    }

    /** Run one sender pass after this response has gone out (the approval itself never waits for the network). */
    function waizTonKick(): void
    {
        static $armed = false;
        if ($armed) return;
        $armed = true;
        register_shutdown_function(static function (): void {
            try {
                if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
                if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
                elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
                if (waizTonPald() && \PaldEarn\TonJobService::live()) \PaldEarn\ObsidianService::payoutWork();
            } catch (Throwable $e) { error_log('waizTonKick: ' . $e->getMessage()); }
        });
    }

    /** redeem_transactions.ton_job_id: the job of a cash-out the system wallet is sending (-1 = being handed over). */
    function waizLearnifyTonColumn(PDO $db, bool $create = false): bool
    {
        static $have = null;
        if ($have === true) return true;
        try {
            $q = $db->query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'redeem_transactions' AND COLUMN_NAME = 'ton_job_id'");
            $have = (bool) ($q ? $q->fetchColumn() : false);
            if (!$have && $create && !$db->inTransaction()) {
                $db->exec('ALTER TABLE redeem_transactions ADD COLUMN ton_job_id BIGINT NULL DEFAULT NULL');
                $have = true;
            }
        } catch (Throwable $e) {
            error_log('waizLearnifyTonColumn: ' . $e->getMessage());
            $have = false;
        }
        return (bool) $have;
    }

    /** USDT micro-units for a Learnify cash-out amount: to pesos, then dollars at the platform rate the receipts use. */
    function waizLearnifyUsdtMicro(float $amount, string $currency): int
    {
        $currency = strtoupper(trim($currency)) ?: 'PHP';
        $php = $currency === 'PHP' || !function_exists('waizConvertToPhp') ? $amount : (float) waizConvertToPhp($amount, $currency);
        $rate = function_exists('waizCurrency') ? (float) (waizCurrency('USD')['rate'] ?? 0) : 0.0;
        if ($rate <= 0) $rate = 1 / 60;
        return max(0, (int) floor(round($php * $rate * 1e6, 3)));
    }

    /** The operator approved a pending Learnify TON cash-out: the system wallet sends it. */
    function waizLearnifyTonSend(int $id): array
    {
        if ($id <= 0) return ['success' => false, 'message' => 'Invalid request.'];
        if (!waizTonPald() || !\PaldEarn\TonJobService::live()) {
            return ['success' => false, 'auto' => false, 'message' => 'Automatic sending is off: the system wallet is not Live (Pald Earn → Obsidian Mining → System payout wallet). Send it by hand and enter the reference.'];
        }
        $db = getDB();
        waizLearnifyTonColumn($db, true);
        $q = $db->prepare('SELECT rt.*, u.geo_country, u.username FROM redeem_transactions rt LEFT JOIN users u ON u.id = rt.user_id WHERE rt.id = ?');
        $q->execute([$id]);
        $tx = $q->fetch(PDO::FETCH_ASSOC);
        if (!$tx) return ['success' => false, 'message' => 'Transaction not found.'];
        if (strtolower((string) $tx['status']) !== 'pending') return ['success' => false, 'message' => 'Only a pending cash-out can be sent.'];
        if (strcasecmp((string) $tx['method'], 'TON') !== 0) return ['success' => false, 'message' => 'Only a TON cash-out is sent by the system wallet.'];
        if ($tx['ton_job_id'] !== null) return ['success' => true, 'auto' => true, 'message' => 'The system wallet already has this payout.'];
        $address = trim((string) $tx['acc_number']);
        if ($address === '' || preg_match('/^(QR-|QR code)/i', $address)) {
            return ['success' => false, 'auto' => false, 'message' => 'This cash-out has no typed TON address (a QR code is paid by hand).'];
        }
        $micro = waizLearnifyUsdtMicro((float) $tx['pesos'], (string) ($tx['currency'] ?? 'PHP'));
        // 1. Mark it FIRST: the sender only sends a cash-out that is still pending AND marked for it.
        $mark = $db->prepare('UPDATE redeem_transactions SET ton_job_id = -1, updated_at = NOW() WHERE id = ? AND status = ? AND ton_job_id IS NULL');
        $mark->execute([$id, 'pending']);
        if ($mark->rowCount() !== 1) return ['success' => false, 'message' => 'This cash-out changed meanwhile. Reload and check it again.'];
        // 2. The job.
        try {
            $job = \PaldEarn\TonJobService::enqueue('learnify', 'learn-' . $id, (string) $tx['user_id'], $address, $micro, 'Learnify payout', 'approved');
        } catch (Throwable $e) {
            error_log('waizLearnifyTonSend #' . $id . ': ' . $e->getMessage());
            $job = ['ok' => false, 'reason' => 'the sender could not be reached'];
        }
        if (empty($job['ok'])) {
            $db->prepare('UPDATE redeem_transactions SET ton_job_id = NULL WHERE id = ? AND ton_job_id = -1')->execute([$id]);
            return ['success' => false, 'auto' => false, 'message' => 'The system wallet could not take it: ' . (string) ($job['reason'] ?? 'refused') . '. Send it by hand and enter the reference.'];
        }
        $db->prepare('UPDATE redeem_transactions SET ton_job_id = ? WHERE id = ?')->execute([(int) ($job['job']['id'] ?? 0), $id]);
        // The player and the receipt channels hear it is approved; the paid receipt follows when the chain confirms it.
        if (function_exists('sendTelegramRedeemReceipt')) sendTelegramRedeemReceipt($tx, 'approved', 'waiz');
        waizTonKick();
        $usdt = number_format($micro / 1e6, 2, '.', '');
        return ['success' => true, 'auto' => true, 'usdt' => $usdt, 'message' => 'Approved — the system wallet is sending ' . $usdt . ' USDT on TON.'];
    }

    /**
     * Before an operator declines or hand-pays a Learnify cash-out the system wallet holds: a job not sent yet is taken
     * back; one that may be on its way — or is paid — refuses the action. '' = the operator may go on.
     */
    function waizLearnifyTonRelease(int $id): string
    {
        $db = getDB();
        if ($id <= 0 || !waizLearnifyTonColumn($db)) return '';
        $q = $db->prepare('SELECT ton_job_id FROM redeem_transactions WHERE id = ?');
        $q->execute([$id]);
        $mark = $q->fetchColumn();
        if ($mark === false || $mark === null) return '';
        if (!waizTonPald()) return 'The system wallet cannot be reached to check this payout. Try again in a moment.';
        $free = static function () use ($db, $id): void { $db->prepare('UPDATE redeem_transactions SET ton_job_id = NULL WHERE id = ?')->execute([$id]); };
        $job = \PaldEarn\TonJobService::get('learnify', 'learn-' . $id);
        if (!$job || in_array($job['status'], ['cancelled', 'failed_confirmed', 'rejected_before_send'], true)) { $free(); return ''; }
        if ($job['status'] === 'paid') return 'The system wallet already paid this on TON (transaction ' . substr((string) $job['tx_hash'], 0, 16) . '…). It is recorded as paid by itself.';
        if (in_array($job['status'], ['queued', 'needs_funding'], true) && \PaldEarn\TonJobService::cancel('learnify', 'learn-' . $id, 'taken back by an operator')) { $free(); return ''; }
        return 'The system wallet is sending this payout on TON right now. It settles by itself: paid, or returned if the network refuses it.';
    }

    /** Settle every app's TON payouts from the sender's jobs. Cheap when nothing is pending; safe to run every minute. */
    function waizTonSettle(int $limit = 30): array
    {
        $out = ['learnify' => 0, 'hearnify' => 0, 'paldearn' => 0];
        if (!waizTonPald()) return $out;
        // Learnify: through the same path an operator's "paid" / "declined" takes, so receipts and refunds are identical.
        try {
            $db = getDB();
            if (waizLearnifyTonColumn($db) && function_exists('updateRedeemStatus')) {
                $rows = $db->query("SELECT id, ton_job_id, TIMESTAMPDIFF(SECOND, updated_at, NOW()) age FROM redeem_transactions
                                     WHERE status = 'pending' AND ton_job_id IS NOT NULL ORDER BY id LIMIT " . max(1, min(200, $limit)))->fetchAll(PDO::FETCH_ASSOC) ?: [];
                foreach ($rows as $r) {
                    $id = (int) $r['id'];
                    try {
                        $job = \PaldEarn\TonJobService::get('learnify', 'learn-' . $id);
                        if (!$job) {
                            // Marked but never queued (the process stopped in between): back to the operator after ten minutes.
                            if ((int) $r['age'] > 600) $db->prepare('UPDATE redeem_transactions SET ton_job_id = NULL WHERE id = ? AND ton_job_id = ?')->execute([$id, $r['ton_job_id']]);
                            continue;
                        }
                        if ($job['status'] === 'paid' && $job['tx_hash'] !== '') {
                            $res = updateRedeemStatus($id, 'success', '', '', (string) $job['tx_hash']);
                            if (!empty($res['success'])) {
                                // Paid by the system wallet, or by an operator from their own wallet (job source 'manual', 2026-11-14).
                                try { $db->prepare('UPDATE redeem_transactions SET paid_by = ? WHERE id = ?')->execute([($job['source'] ?? '') === 'manual' ? 'operator:ton' : 'system:ton', $id]); } catch (Throwable $e) { /* older table: the reference is enough */ }
                                $out['learnify']++;
                            }
                        } elseif (in_array($job['status'], ['failed_confirmed', 'rejected_before_send'], true)) {
                            // Proven never sent: declined, so the Points return and the player is told why.
                            $db->prepare('UPDATE redeem_transactions SET ton_job_id = NULL WHERE id = ?')->execute([$id]);
                            updateRedeemStatus($id, 'declined', 'The TON network did not accept the payout. Check your TON address and request again.');
                            $out['learnify']++;
                        } elseif ($job['status'] === 'cancelled') {
                            $db->prepare('UPDATE redeem_transactions SET ton_job_id = NULL WHERE id = ?')->execute([$id]);   // back to the operator
                        }
                    } catch (Throwable $e) { error_log('waizTonSettle (Learnify #' . $id . '): ' . $e->getMessage()); }
                }
            }
        } catch (Throwable $e) { error_log('waizTonSettle (Learnify): ' . $e->getMessage()); }
        // Hearnify: its own settle (paid / returned / back to review).
        try {
            if (class_exists('HearnTonPayout') && function_exists('hfHasDatabase') && hfHasDatabase()) { HearnTonPayout::sync(0); $out['hearnify'] = 1; }
        } catch (Throwable $e) { error_log('waizTonSettle (Hearnify): ' . $e->getMessage()); }
        // Pald Earn: in its own database.
        try { $out['paldearn'] = \PaldEarn\TonJobService::settlePald(); } catch (Throwable $e) { error_log('waizTonSettle (Pald Earn): ' . $e->getMessage()); }
        return $out;
    }

    /** One sender pass (when Live) and then the settling — what the minute scheduler runs. */
    function waizTonWorker(): array
    {
        $out = ['sender' => null, 'settled' => null];
        if (!waizTonPald()) return $out;
        try { if (\PaldEarn\Ton\TonPayout::connected()) $out['sender'] = \PaldEarn\ObsidianService::payoutWork(); }
        catch (Throwable $e) { error_log('waizTonWorker sender: ' . $e->getMessage()); }
        $out['settled'] = waizTonSettle();
        return $out;
    }
}
