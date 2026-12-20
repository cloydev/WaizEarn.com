<?php
declare(strict_types=1);
namespace PaldEarn;

/**
 * Browser play (Phase 2, 2026-12-16): the browser's own controller for Pald Earn (shared/web-play/router.php calls it).
 *
 * It calls the same services as api/index.php, so money, limits and receipts follow exactly the same rules, but it is a
 * separate client: a web session is never a Telegram session, no Telegram-only middleware runs (initData, social
 * membership, ad guard, Telegram channels), and no Mini App ad route exists here (no rewarded video, task ads or
 * RichAds). Earning on the web is WebEarn (earn.* and run.*): Monetag Direct Link claims, browser missions and Memory
 * Match. Routes not listed in ROUTES do not exist on the web.
 */
final class WebController
{
    /** route => [writes?, handler] */
    private const ROUTES = [
        'home' => false, 'wallet' => false, 'history' => false, 'redeem' => false, 'support' => false,
        'wallet.save' => true, 'wallet.remove' => true, 'wallet.select' => true, 'quote' => true, 'quote.confirm' => true,
        'withdraw.cancel' => true, 'redeem.request' => true, 'preferences' => true, 'support.send' => true,
    ];

    private static ?WebEarn $earn = null;

    /** The browser earning engine (shared/web-play/earn.php on Pald Earn's ledger). */
    public static function earn(): WebEarn { return self::$earn ??= new WebEarn(); }

    public static function routes(): array { return array_keys(self::ROUTES); }

    /** The player a web session may act as: active or suspended (as on Telegram), never merged or closed. */
    public static function player(int $uid): array
    {
        $p = DB::one('SELECT p.status, u.username, u.tg_id FROM pe_profiles p JOIN pe_users u ON u.id = p.user_id WHERE p.user_id = ?', [$uid]);
        if (!$p || !in_array($p['status'], ['active', 'suspended'], true)) throw new \WaizWebError('ACCOUNT_RESTRICTED', 'This account is restricted. Contact support.', 403);
        return $p;
    }

    public static function dispatch(int $uid, string $route, array $in): array
    {
        $earning = str_starts_with($route, 'earn.') || str_starts_with($route, 'run.');
        if (!$earning && !array_key_exists($route, self::ROUTES)) throw new \WaizWebError('NOT_FOUND', 'Unknown action.', 404);
        require_once dirname(__DIR__, 2) . '/shared/account-recovery.php';
        Schema::ensure();
        $p = self::player($uid);
        DB::rate('web:' . $uid . ':general', 150);
        if ($earning) return self::earn()->dispatch($uid, $route, $in) ?? throw new \WaizWebError('NOT_FOUND', 'Unknown action.', 404);
        // Same receipt-email rule as the Mini App: a cash-out never starts without one (RECEIPT_EMAIL_REQUIRED).
        if (RecoveryService::startsCashout($route, $in)) RecoveryService::needEmail($uid, $in);
        $out = match ($route) {
            'home' => self::home($uid, $p),
            'wallet' => ['money_rules' => WalletService::rules(), 'allowance' => WalletService::allowanceState($uid),
                         'held_blue' => (int) (DB::one("SELECT COALESCE(SUM(blue_micro),0) n FROM pe_withdrawals_v2 WHERE user_id=? AND status NOT IN ('paid','rejected','cancelled','refunded')", [$uid])['n'] ?? 0),
                         'balances' => LedgerService::balances($uid), 'fx' => ProductService::fx(DB::profile($uid)['currency']), 'wallets' => WalletService::wallets($uid),
                         'withdrawals' => WalletService::history($uid), 'methods' => WalletService::methods(), 'selected' => DB::profile($uid)['selected_method']],
            'wallet.save' => WalletService::save($uid, $in),
            'wallet.remove' => WalletService::remove($uid, (string) ($in['id'] ?? '')),
            'wallet.select' => self::select($uid, (string) ($in['method'] ?? '')),
            // Cash-out and the Points → Gold → Blue conversion (same quotes as the Mini App); the shop stays in Telegram.
            'quote' => in_array((string) ($in['kind'] ?? ''), ['withdraw', 'convert'], true) ? WalletService::quote($uid, (string) $in['kind'], $in) : throw new \WaizWebError('NOT_FOUND', 'Unknown action.', 404),
            'quote.confirm' => WalletService::confirm($uid, (string) ($in['id'] ?? '')),
            'withdraw.cancel' => self::cancel($uid, (string) ($in['id'] ?? '')),
            'redeem' => RedeemService::state($uid),
            'redeem.request' => RedeemService::request($uid, (string) ($in['option'] ?? ''), (array) ($in['details'] ?? [])),
            'history' => ProductService::history($uid, (int) ($in['before'] ?? PHP_INT_MAX)),
            'preferences' => ProductService::preferences($uid, $in),
            'support' => self::support($uid, null),
            'support.send' => self::support($uid, $in),
        };
        return RecoveryService::afterCashout($uid, $route, $out);
    }

    private static function home(int $uid, array $p): array
    {
        $prof = DB::profile($uid);
        return ['name' => (string) ($p['username'] ?: 'Player'), 'status' => (string) $p['status'], 'telegram_linked' => (int) ($p['tg_id'] ?? 0) > 0,
                'currency' => (string) ($prof['currency'] ?? ''), 'language' => (string) ($prof['language'] ?? ''),
                'balances' => LedgerService::balances($uid), 'money_rules' => WalletService::rules(), 'allowance' => WalletService::allowanceState($uid),
                'fx' => ProductService::fx((string) $prof['currency'])];
    }

    /** Same as api/index.php selfSelect(). */
    private static function select(int $uid, string $method): array
    {
        if (!array_key_exists($method, WalletService::methods())) throw new \DomainException('Choose a wallet method.');
        DB::run('UPDATE pe_profiles SET selected_method=? WHERE user_id=?', [$method, $uid]);
        return ['selected' => $method];
    }

    /** Same as api/index.php cancelWithdrawal(). */
    private static function cancel(int $uid, string $id): array
    {
        $w = DB::one("SELECT id FROM pe_withdrawals_v2 WHERE public_id=? AND user_id=? AND status='requested'", [$id, $uid]);
        if (!$w) throw new \DomainException('This request can no longer be cancelled.');
        return WalletService::transition((int) $w['id'], 'cancelled', '', 'Cancelled by account holder (web)', 'user:' . $uid);
    }

    /** Same rules as api/index.php support(): five tickets a day, 3–120 character subject, 10–2,000 characters. */
    private static function support(int $uid, ?array $in): array
    {
        if ($in !== null) {
            $subject = trim((string) ($in['subject'] ?? ''));
            $message = trim((string) ($in['message'] ?? ''));
            if (mb_strlen($subject) < 3 || mb_strlen($subject) > 120 || mb_strlen($message) < 10 || mb_strlen($message) > 2000) throw new \DomainException('Enter a subject and 10–2,000 characters of detail.');
            if ((int) DB::one('SELECT COUNT(*) n FROM pe_support_v2 WHERE user_id=? AND created_at>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY)', [$uid])['n'] >= 5) throw new \DomainException('You can open five support tickets a day.');
            DB::run('INSERT INTO pe_support_v2(user_id,subject,message,created_at) VALUES(?,?,?,UTC_TIMESTAMP())', [$uid, $subject, $message]);
        }
        $rows = DB::all('SELECT id, subject, message, reply, status, created_at FROM pe_support_v2 WHERE user_id=? ORDER BY id DESC LIMIT 20', [$uid]);
        return ['tickets' => $rows];
    }
}
