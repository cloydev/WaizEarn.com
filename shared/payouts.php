<?php
declare(strict_types=1);

/**
 * Payout records shared by Learnify, the dashboard and the public site (2026-10-21).
 *
 * A Learnify withdrawal is approved in the dashboard only after the operator has
 * sent the money ("Approving records the payout as sent"). From 2026-10-21 that
 * step also records the PAYMENT REFERENCE of the transfer (GCash/Maya/PayPal/TON
 * reference), who recorded it and when — so "sent" is backed by something the
 * player can match against their own wallet, and the public figures can say how
 * many payouts carry a reference. Earlier approvals stay counted as "marked sent
 * by Waiz Earn (no reference recorded)" — they are never relabelled as verified.
 */

if (!function_exists('waizRedeemEnsurePaymentColumns')) {
    /** Adds the payment-record columns to redeem_transactions. DDL commits, so call it before any transaction. */
    function waizRedeemEnsurePaymentColumns(PDO $db): void
    {
        static $done = false;
        if ($done || $db->inTransaction()) return;
        $done = true;
        $want = [
            'paid_reference' => "ALTER TABLE redeem_transactions ADD COLUMN paid_reference VARCHAR(120) NULL DEFAULT NULL",
            'paid_at'        => "ALTER TABLE redeem_transactions ADD COLUMN paid_at DATETIME NULL DEFAULT NULL",
            'paid_by'        => "ALTER TABLE redeem_transactions ADD COLUMN paid_by VARCHAR(80) NULL DEFAULT NULL",
            'rules_version'  => "ALTER TABLE redeem_transactions ADD COLUMN rules_version VARCHAR(40) NULL DEFAULT NULL",
        ];
        try {
            $have = $db->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'redeem_transactions'")
                       ->fetchAll(PDO::FETCH_COLUMN) ?: [];
            if (!$have) { $done = false; return; }
            foreach ($want as $col => $sql) {
                if (!in_array($col, $have, true)) $db->exec($sql);
            }
        } catch (Throwable $e) {
            $done = false;
            error_log('waizRedeemEnsurePaymentColumns: ' . $e->getMessage());
        }
    }

    /** A payment reference as typed by the operator: 3–120 visible characters, one line. '' when unusable. */
    function waizCleanPaymentReference(string $raw): string
    {
        $ref = trim(preg_replace('/\s+/u', ' ', $raw) ?? '');
        if ($ref === '' || mb_strlen($ref) < 3 || mb_strlen($ref) > 120) return '';
        if (preg_match('/[\x00-\x1F\x7F<>]/u', $ref)) return '';
        return $ref;
    }

    /**
     * One plain state for a Learnify withdrawal row, shared by the player's history,
     * the dashboard and the public figures:
     *   requested · sent · rejected (balance returned) · cancelled
     * "sent" carries whether a payment reference was recorded.
     *
     * @return array{state:string,label:string,reference:string}
     */
    function waizRedeemState(array $row): array
    {
        $st = strtolower(trim((string) ($row['status'] ?? 'pending')));
        $ref = trim((string) ($row['paid_reference'] ?? ''));
        if (in_array($st, ['success', 'approved'], true) && $ref === '') {
            return ['state' => 'approved', 'reference' => '', 'label' => 'Withdrawal approved'];
        }
        if (in_array($st, ['success', 'approved', 'paid', 'completed'], true)) {
            return ['state' => 'sent', 'reference' => $ref,
                    'label' => $ref !== '' ? 'Sent · ref ' . $ref : 'Sent (marked by Waiz Earn)'];
        }
        if (in_array($st, ['declined', 'rejected', 'failed'], true)) {
            return ['state' => 'rejected', 'reference' => '', 'label' => 'Declined · points returned'];
        }
        if ($st === 'cancelled') return ['state' => 'cancelled', 'reference' => '', 'label' => 'Cancelled · points returned'];
        return ['state' => 'requested', 'reference' => '', 'label' => 'Requested · waiting for review'];
    }
}

if (!function_exists('waizRedeemSettleLock')) {
    /**
     * One decision at a time per withdrawal (2026-11-27). The dashboard and the Promoters manager desk settle the same
     * queue, so a request is settled under a database lock: an approval and a decline can never both run on it (paid AND
     * refunded). The lock is released when the returned object goes away — at the end of the caller's function.
     */
    final class WaizRedeemSettleLock
    {
        public function __construct(private ?PDO $db, private string $name, public bool $held) {}

        public function __destruct()
        {
            if (!$this->held || !$this->db) return;
            try { $q = $this->db->prepare('SELECT RELEASE_LOCK(?)'); $q->execute([$this->name]); } catch (Throwable $e) {}
        }
    }

    /** held = false when someone else is settling the same request for longer than $wait seconds. A database that
     *  refuses named locks never blocks a payout: the request's own status checks still run. */
    function waizRedeemSettleLock(PDO $db, string $key, int $wait = 8): WaizRedeemSettleLock
    {
        $name = 'waiz_settle:' . substr(hash('sha256', $key), 0, 40);
        try {
            $q = $db->prepare('SELECT GET_LOCK(?, ?)');
            $q->execute([$name, $wait]);
            return new WaizRedeemSettleLock($db, $name, (int) $q->fetchColumn() === 1);
        } catch (Throwable $e) {
            error_log('waizRedeemSettleLock: ' . $e->getMessage());
            return new WaizRedeemSettleLock(null, $name, true);
        }
    }
}
