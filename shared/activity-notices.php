<?php
declare(strict_types=1);
/**
 * Slide-down activity notices (2026-10-08): what an admin did with a member's
 * request — a withdrawal approved, sent or declined, a bonus or task proof
 * approved or declined — read from the records each app already keeps. Nothing
 * here writes. shared/waiz-notice.js shows each notice once per device.
 *
 * A notice: id (stable per decision), tone ok|info|warn, title, body, at (ISO).
 * The body is short parts joined by " · " (amount · method · note); the client
 * renders each part on its own, so a translated app can translate the words.
 * Last 7 days only, newest first, at most 20. Tracearn and Promoters build
 * theirs from their own notification tables (their services, not this file).
 */
require_once dirname(__DIR__) . '/waiz-locale.php';

const WAIZ_NOTICE_DAYS = 7;

function waizNoticeIso(?string $mysqlDateTime): string
{
    if (!$mysqlDateTime) return '';
    try { return (new DateTimeImmutable($mysqlDateTime))->format(DATE_ATOM); }
    catch (Throwable $e) { return ''; }
}

/** A recorded amount in the member's own money ("₱300", "$5.23"). */
function waizNoticeMoney(float $amount, string $sourceCurrency, string $displayCurrency): string
{
    $source = strtoupper(trim($sourceCurrency)) ?: 'PHP';
    $display = strtoupper(trim($displayCurrency)) ?: $source;
    try { return (string) waizMoneyDisplay($amount, $source, $display)['label']; }
    catch (Throwable $e) { return waizDisplayMoney($amount, $source); }
}

/**
 * One withdrawal decision → a notice; null while it still waits.
 * Approval and payment are separate recorded decisions, with stable IDs.
 */
function waizNoticeForWithdrawal(string $app, int $id, string $status, string $money, string $method, ?string $at, string $refundLabel = 'Points returned'): ?array
{
    $status = strtolower(trim($status));
    $parts = array_values(array_filter([$money, trim($method)], static fn($p) => $p !== ''));
    $ok = ['success' => 'Withdrawal approved', 'approved' => 'Withdrawal approved', 'paid' => 'Withdrawal sent', 'completed' => 'Withdrawal sent'];
    if (isset($ok[$status])) {
        $stage = in_array($status, ['paid', 'completed'], true) ? 'paid' : 'approved';
        return ['id' => $app . ':wd:' . $id . ':' . $stage, 'tone' => 'ok', 'title' => $ok[$status], 'body' => implode(' · ', $parts), 'at' => waizNoticeIso($at)];
    }
    if (in_array($status, ['declined', 'rejected'], true)) {
        $parts[] = $refundLabel;
        return ['id' => $app . ':wd:' . $id . ':no', 'tone' => 'warn', 'title' => 'Withdrawal declined', 'body' => implode(' · ', $parts), 'at' => waizNoticeIso($at)];
    }
    return null; // pending, reviewing, or cancelled by the member themselves
}

/** Learnify: redeem requests + admin-decided bonus and task proofs (main DB). */
function waizLearnifyNotices(PDO $db, int $userId, string $displayCurrency): array
{
    $out = [];
    try {
        $q = $db->prepare("SELECT id, pesos, currency, status, method, COALESCE(updated_at, created_at) AS at
                             FROM redeem_transactions
                            WHERE user_id = ? AND status IN ('success','approved','declined')
                              AND COALESCE(updated_at, created_at) >= NOW() - INTERVAL " . WAIZ_NOTICE_DAYS . " DAY
                            ORDER BY id DESC LIMIT 10");
        $q->execute([$userId]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $money = waizNoticeMoney((float) $r['pesos'], (string) ($r['currency'] ?: 'PHP'), $displayCurrency);
            $n = waizNoticeForWithdrawal('learnify', (int) $r['id'], (string) $r['status'], $money, (string) $r['method'], (string) $r['at']);
            if ($n) $out[] = $n;
        }
    } catch (Throwable $e) { error_log('Learnify notices (redeem): ' . $e->getMessage()); }
    try {
        /* The dashboard writes these when it decides a proof: adminReviewBonusProof
           ("Bonus Approved" / "Proof Declined"), approve/declineTaskSubmission
           ("Task Approved" / "Task Declined" / "App Proof Approved") and the
           RichGems / Download App approvals ("… Points Added", "… Waiz Cash Added").
           Claims the member made themselves ("Bonus Claimed") are not decisions. */
        $q = $db->prepare("SELECT id, title, message, created_at FROM notifications
                            WHERE user_id = ? AND type IN ('bonus','task')
                              AND created_at >= NOW() - INTERVAL " . WAIZ_NOTICE_DAYS . " DAY
                              AND (title IN ('Bonus Approved','Proof Declined','Task Approved','Task Declined','App Proof Approved')
                                   OR title LIKE '% Points Added' OR title LIKE '% Waiz Cash Added')
                            ORDER BY id DESC LIMIT 10");
        $q->execute([$userId]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $raw = (string) $r['title'];
            $title = ['Proof Declined' => 'Bonus proof declined', 'Task Declined' => 'Task declined',
                      'Task Approved' => 'Task approved', 'App Proof Approved' => 'App proof approved'][$raw] ?? 'Bonus approved';
            $out[] = ['id' => 'learnify:n:' . $r['id'], 'tone' => str_contains($title, 'declined') ? 'warn' : 'ok', 'title' => $title,
                      'body' => mb_substr(trim((string) $r['message']), 0, 180), 'at' => waizNoticeIso((string) $r['created_at'])];
        }
    } catch (Throwable $e) { error_log('Learnify notices (proofs): ' . $e->getMessage()); }
    return waizNoticeSort($out);
}

/** Hearnify: points and Hearn Cash withdrawals (hf_redemptions, the Hearnify DB). */
function waizHearnifyNotices(PDO $db, int $userId, string $displayCurrency): array
{
    $out = [];
    try {
        $q = $db->prepare("SELECT id, status, method, currency_code, COALESCE(net_amount, cash_amount) AS amount,
                                  COALESCE(updated_at, paid_at, created_at) AS at
                             FROM hf_redemptions
                            WHERE user_id = ? AND status IN ('approved','paid','rejected')
                              AND COALESCE(updated_at, paid_at, created_at) >= NOW() - INTERVAL " . WAIZ_NOTICE_DAYS . " DAY
                            ORDER BY id DESC LIMIT 10");
        $q->execute([$userId]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $money = waizNoticeMoney((float) $r['amount'], (string) ($r['currency_code'] ?: 'PHP'), $displayCurrency);
            $n = waizNoticeForWithdrawal('hearnify', (int) $r['id'], (string) $r['status'], $money, (string) $r['method'], (string) $r['at'], 'Balance restored');
            if ($n) $out[] = $n;
        }
    } catch (Throwable $e) { error_log('Hearnify notices: ' . $e->getMessage()); }
    return waizNoticeSort($out);
}

/** PaldEarn: redeem requests (pe_redeem, the PaldEarn DB; amounts are pesos). */
function waizPaldearnNotices(PDO $db, int $userId, string $displayCurrency): array
{
    $out = [];
    try {
        $q = $db->prepare("SELECT id, pesos, status, method, COALESCE(updated_at, created_at) AS at FROM pe_redeem
                            WHERE user_id = ? AND status IN ('success','declined')
                              AND COALESCE(updated_at, created_at) >= NOW() - INTERVAL " . WAIZ_NOTICE_DAYS . " DAY
                            ORDER BY id DESC LIMIT 10");
        $q->execute([$userId]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $money = waizNoticeMoney((float) $r['pesos'], 'PHP', $displayCurrency);
            $n = waizNoticeForWithdrawal('paldearn', (int) $r['id'], (string) $r['status'], $money, (string) $r['method'], (string) $r['at']);
            if ($n) $out[] = $n;
        }
    } catch (Throwable $e) { error_log('PaldEarn notices: ' . $e->getMessage()); }
    return waizNoticeSort($out);
}

function waizNoticeSort(array $list): array
{
    usort($list, static fn(array $a, array $b): int => strcmp((string) $b['at'], (string) $a['at']));
    return array_slice($list, 0, 20);
}

/** Only an authenticated endpoint may supply this account's banner feed. */
function waizNoticeFeed(string $app, int $userId, array $notices): array
{
    return ['scope' => hash('sha256', $app . ':' . $userId), 'notices' => waizNoticeSort($notices)];
}
