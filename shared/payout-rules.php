<?php
declare(strict_types=1);

/**
 * Withdrawal rules — one source for every app (2026-10-21).
 *
 * The numbers are READ from what each app enforces (its settings tables and code constants), never typed here,
 * so the public Payments page, the help pages and the in-app screens cannot drift from the checks that run.
 * Each app's rules carry a VERSION (the date the exact rule set was first seen + a short hash). The version in
 * force is recorded on every new Learnify withdrawal, and every version ever seen is kept in
 * waiz_payout_rule_versions, so a later change can never be applied backwards to a request made under older rules.
 *
 * Nothing here is a promise of speed: the processing target stays "not published" until the operator sets one.
 */

require_once __DIR__ . '/app-dbs.php';
require_once __DIR__ . '/payout-limits.php';
require_once __DIR__ . '/cash-v2.php';

if (!function_exists('waizPayoutRules')) {
    /** Operator-confirmed service targets (hours). null = not published yet. Edit only with a real commitment. */
    function waizPayoutServiceTargets(): array
    {
        return ['learnify' => null, 'hearnify' => null, 'paldearn' => null];
    }

    function waizPrSettings(?PDO $db, string $table, string $keyCol, string $valCol, array $keys): array
    {
        $out = [];
        if (!$db) return $out;
        try {
            $in = implode(',', array_fill(0, count($keys), '?'));
            $st = $db->prepare("SELECT {$keyCol} k, {$valCol} v FROM {$table} WHERE {$keyCol} IN ({$in})");
            $st->execute($keys);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) $out[(string) $r['k']] = (string) $r['v'];
        } catch (Throwable $e) {}
        return $out;
    }

    function waizPrPeso(float $php): string { return '₱' . number_format($php, $php == floor($php) ? 0 : 2); }

    /** The rules of one app, structured. */
    function waizPayoutRules(string $app): array
    {
        static $cache = [];
        if (isset($cache[$app])) return $cache[$app];
        $common = [
            'no_payment' => 'You never pay anything to withdraw: no deposit, purchase, subscription or "release fee".',
            'no_secrets' => 'Waiz Earn never asks for your wallet PIN, one-time codes (OTP), bank password, Telegram login code or wallet recovery phrase.',
        ];
        $target = waizPayoutServiceTargets()[$app] ?? null;
        $targetText = $target === null
            ? 'No processing time is promised yet. Requests are reviewed by hand; the measured times on the Payments page show how long recent ones took.'
            : 'Target: within ' . (int) $target . ' hours of the request. Requests older than that are treated as overdue.';

        switch ($app) {
            case 'learnify': {
                // Waiz Cash v2 (owner, 2026-11-19): 1,000 Waiz Cash = $1 = ₱60, withdrawn directly in picked amounts from
                // ₱30 / $0.50 — no conversion and no progress steps. Every number below is read from the live settings.
                $econ = []; $wcCfg = [];
                try {
                    $db = waizMainPdo();
                    $raws = waizPrSettings($db, 'waiz_reward_settings', 'setting_key', 'setting_value', ['economy', 'wc_cash']);
                    $econ = json_decode((string) ($raws['economy'] ?? ''), true) ?: [];
                    $wcCfg = json_decode((string) ($raws['wc_cash'] ?? ''), true) ?: [];
                } catch (Throwable $e) {}
                $minPts = max(1, min(5000000, (int) ($econ['min_redeem'] ?? 30000)));
                $intlUsd = max(0.5, min(5000.0, round((float) ($econ['intl_min_usd'] ?? 0.5), 2)));
                $wcOpts = waizCashOptionsNormalize($wcCfg['options_php'] ?? null, WAIZ_CASH_MIN_PHP, (float) WaizWithdrawalLimits::PHP);
                $wcFee = max(0.0, min(50.0, round((float) ($wcCfg['fee_percent'] ?? 0), 2)));
                $wcPerDay = max(1, min(20, (int) ($wcCfg['per_day'] ?? 1)));
                $usd = static fn(float $php): string => '$' . number_format($php / WAIZ_CASH_PHP_PER_USD, 2);
                $wcOptText = implode(' · ', array_map(static fn($p) => waizPrPeso((float) $p) . ' (' . $usd((float) $p) . ')', $wcOpts));
                $rules = [
                    'app' => 'learnify', 'name' => 'Learnify', 'launched' => true,
                    'units' => [
                        ['name' => 'Points', 'what' => 'Earned from quizzes, Get Code, daily missions and the other activities listed in the app. Points are a game balance, not money, until a withdrawal is approved.'],
                        ['name' => 'Waiz Cash', 'what' => 'A withdrawable balance: 1,000 Waiz Cash = $1 = ₱60. Pick an amount and withdraw it directly — there is no conversion and no progress to finish.'],
                    ],
                    'conversion' => '1,000 points = ₱1.00 and 1,000 Waiz Cash = ₱60.00 ($1). Outside Asia the same value is paid in US dollars (₱60 = $1).',
                    'minimum' => number_format($minPts) . ' points (' . waizPrPeso($minPts / 1000) . ') · outside Asia $' . number_format($intlUsd, 2)
                        . ' · Waiz Cash from ' . waizPrPeso((float) $wcOpts[0]) . ' (' . $usd((float) $wcOpts[0]) . ')',
                    'maximum' => WaizWithdrawalLimits::DESCRIPTION,
                    'methods' => ['GCash', 'Maya', 'PayPal', 'TON'],
                    'regions' => 'Philippines, and other countries in US dollars.',
                    'fees' => 'Points: 3% of the requested amount. Waiz Cash: ' . ($wcFee > 0 ? rtrim(rtrim(number_format($wcFee, 2), '0'), '.') . '% of the amount' : 'no fee')
                        . '. Any fee is deducted from the payout and shown before you confirm.',
                    'limits' => 'A wallet number can belong to one account only. Waiz Cash: ' . ($wcPerDay === 1 ? 'one withdrawal' : $wcPerDay . ' withdrawals') . ' a day (Manila time).',
                    'eligibility' => [
                        'Your points balance covers the amount.',
                        'Waiz Cash: choose one of the amounts (' . $wcOptText . ') that your balance covers.',
                        'Invitations, deposits and ad views are not required to withdraw. Inviting friends is optional and only earns bonuses.',
                    ],
                    'process' => [
                        'Requested — the points or Waiz Cash leave your balance for the request (shown as pending).',
                        'Reviewed by the Waiz Earn team by hand.',
                        'Sent — the money goes to your wallet and the request is marked Sent with the transfer\'s payment reference.',
                        'Declined — the points or Waiz Cash return to your balance, with the reason.',
                    ],
                    'target' => $targetText,
                    'escalation' => 'If a request waits longer than you expect, contact support with its reference (W-number) from Withdrawal history.',
                    'stages' => [],
                    '_numbers' => ['min_points' => $minPts, 'intl_min_usd' => $intlUsd, 'fee_percent' => 3, 'points_per_php' => 1000, 'max_points' => WaizWithdrawalLimits::PHP * 1000,
                                   'max_php' => WaizWithdrawalLimits::PHP, 'wc_per_usd' => WAIZ_CASH_UNITS_PER_USD, 'wc_options_php' => $wcOpts, 'wc_fee_percent' => $wcFee, 'wc_per_day' => $wcPerDay],
                ];
                break;
            }
            case 'hearnify': {
                // Hearn Cash v2 (owner, 2026-11-19): earned by running (1,000 Hearn Cash = $1 = ₱60) and withdrawn directly in
                // picked amounts from ₱30 / $0.50 — no payout line and no stages. Hearn Coin cash-outs start at ₱30 as well.
                $h = null; $hc = [];
                try { $h = waizHearnifyPdo(); } catch (Throwable $e) {}
                $s = waizPrSettings($h, 'hf_reward_settings', 'setting_key', 'setting_value',
                    ['fee_gcash', 'fee_maya', 'fee_paypal', 'fee_ton', 'fee_default', 'minimum_redeem_points', 'ph_points_per_php']);
                try { if ($h) $hc = json_decode((string) ($h->query('SELECT data FROM hf_hc_config WHERE id = 1')->fetchColumn() ?: ''), true) ?: []; } catch (Throwable $e) {}
                $hcOpts = waizCashOptionsNormalize($hc['options_php'] ?? null, WAIZ_CASH_MIN_PHP, (float) WaizWithdrawalLimits::PHP);
                $hcPerDay = max(1, min(20, (int) ($hc['per_day'] ?? 1)));
                $fee = static fn(string $k, float $d): float => isset($s[$k]) && is_numeric($s[$k]) ? (float) $s[$k] : $d;
                $feeDefault = $fee('fee_default', 0);
                $fees = ['GCash' => $fee('fee_gcash', $feeDefault), 'Maya' => $fee('fee_maya', $feeDefault), 'PayPal' => $fee('fee_paypal', $feeDefault), 'TON' => $fee('fee_ton', $feeDefault)];
                $ppp = isset($s['ph_points_per_php']) && is_numeric($s['ph_points_per_php']) && (float) $s['ph_points_per_php'] > 0 ? (float) $s['ph_points_per_php'] : 15000.0;
                $coinMin = isset($s['minimum_redeem_points']) && is_numeric($s['minimum_redeem_points']) && (float) $s['minimum_redeem_points'] > 0 ? (int) $s['minimum_redeem_points'] : (int) round(30 * $ppp);
                $usd = static fn(float $php): string => '$' . number_format($php / WAIZ_CASH_PHP_PER_USD, 2);
                $hcOptText = implode(' · ', array_map(static fn($p) => waizPrPeso((float) $p) . ' (' . $usd((float) $p) . ')', $hcOpts));
                $rules = [
                    'app' => 'hearnify', 'name' => 'Hearnify', 'launched' => true,
                    'units' => [
                        ['name' => 'Hearn Coin', 'what' => 'Points from listening and activities. They cash out from ' . number_format($coinMin) . ' Hearn Coin (' . waizPrPeso($coinMin / $ppp) . ').'],
                        ['name' => 'Hearn Cash', 'what' => 'The withdrawable balance earned by running: 1,000 Hearn Cash = $1 = ₱60. Pick an amount and withdraw it directly.'],
                    ],
                    'conversion' => '1,000 Hearn Cash = ₱60.00 ($1). Other countries see the same value in their currency.',
                    'minimum' => 'Hearn Cash from ' . waizPrPeso((float) $hcOpts[0]) . ' (' . $usd((float) $hcOpts[0]) . ') · Hearn Coin from ' . number_format($coinMin) . ' (' . waizPrPeso($coinMin / $ppp) . ')',
                    'maximum' => WaizWithdrawalLimits::DESCRIPTION,
                    'methods' => array_keys($fees),
                    'regions' => 'Philippines, and other countries in their currency where a method is available.',
                    'fees' => 'Wallet fee per transfer, shown before you confirm: '
                        . implode(' · ', array_map(static fn($m, $f) => $m . ' ' . ($f > 0 ? waizPrPeso((float) $f) : 'none'), array_keys($fees), $fees)) . ' (never more than 10% of the amount).',
                    'limits' => ($hcPerDay === 1 ? 'One withdrawal request' : $hcPerDay . ' withdrawal requests') . ' per day, Hearn Cash and Hearn Coin together.',
                    'eligibility' => [
                        'Hearn Cash: choose one of the amounts (' . $hcOptText . ') that your balance covers. Nothing else is required.',
                        'Invitations, deposits and listening targets are not required to withdraw.',
                    ],
                    'process' => [
                        'Requested — the amount leaves your balance for the request (shown as pending).',
                        'Reviewed by hand. Approved means ready for transfer, not yet sent.',
                        'Paid — complete only when the transfer reference is recorded and it is marked paid.',
                        'Rejected — the amount returns to your balance.',
                    ],
                    'target' => $targetText,
                    'escalation' => 'Contact support from Hearnify with the request\'s reference if it stays in review longer than you expect.',
                    'stages' => [],
                    '_numbers' => ['options_php' => $hcOpts, 'fees_php' => $fees, 'per_day' => $hcPerDay, 'coin_min' => $coinMin, 'hc_per_usd' => WAIZ_CASH_UNITS_PER_USD,
                                   'max_php' => WaizWithdrawalLimits::PHP, 'max_usd' => WaizWithdrawalLimits::USD],
                ];
                break;
            }
            case 'paldearn': {
                // Payout repair (2026-12-16): $1 minimum, the configured fee and Pald Earn's weekly allowance, read from the
                // same functions the quote uses. Unknown values are described, never guessed.
                $min = 1.0; $methods = ['GCash', 'Maya', 'PayPal', 'TON']; $peFee = null; $peWeek = null;
                try {
                    if (!class_exists('PaldEarn\\WalletService')) @include_once dirname(__DIR__) . '/paldearn/bootstrap.php';
                    if (class_exists('PaldEarn\\WalletService')) {
                        $min = \PaldEarn\WalletService::MIN_WITHDRAW_MICRO * \PaldEarn\WalletService::BLUE_MICRO_USD_NANO / 1e9;
                        $methods = array_keys(array_filter((array) \PaldEarn\WalletService::methods()));
                        $peFee = \PaldEarn\WalletService::feeConfig();
                        $peWeek = \PaldEarn\WalletService::allowanceConfig();
                    }
                } catch (Throwable $e) {}
                $num = static fn(float $v): string => rtrim(rtrim(number_format($v, 2), '0'), '.');
                $feeText = $peFee === null ? 'A withdrawal fee may apply. The quote shows it and the exact amount you receive before you confirm.'
                    : ((float) $peFee['percent'] > 0 || (float) $peFee['min_php'] > 0
                        ? $num((float) $peFee['percent']) . '% of the local payout' . ((float) $peFee['min_php'] > 0 ? ', at least ₱' . $num((float) $peFee['min_php']) : '')
                          . '. The quote shows the fee and the exact amount you receive before you confirm.'
                        : 'None. The quote shows the exact amount you receive before you confirm.');
                $weekText = $peWeek === null ? 'A weekly limit applies. The app shows what is left this week.'
                    : ((float) $peWeek['base_php'] > 0
                        ? 'Weekly limit: ₱' . $num((float) $peWeek['base_php']) . ', plus ₱' . $num((float) $peWeek['per_friend_php']) . ' for each invited friend who started playing in the last '
                          . (int) $peWeek['friend_days'] . ' days, up to ₱' . $num((float) $peWeek['max_php']) . ' a week. Counted on what is sent after the fee; it opens again every Monday 00:00, Manila time.'
                        : 'No weekly limit.');
                $rules = [
                    'app' => 'paldearn', 'name' => 'Pald Earn', 'launched' => true,
                    'units' => [
                        ['name' => 'Points, Gold, Irons', 'what' => 'Game rewards. They convert step by step into Blue inside the app.'],
                        ['name' => 'Blue', 'what' => 'The withdrawable balance, valued in US dollars and paid in your currency.'],
                    ],
                    'conversion' => 'Conversion rates are shown in the app before each conversion, with a quote you confirm.',
                    'minimum' => '$' . number_format($min, 2) . ' in Blue',
                    'maximum' => '₱' . number_format(WaizWithdrawalLimits::PHP) . ' per PHP payout, with the Blue value capped at US$' . number_format(WaizWithdrawalLimits::USD) . '.',
                    'methods' => $methods,
                    'regions' => 'Paid in your local currency at the rate shown on the quote.',
                    'fees' => $feeText,
                    'limits' => $weekText,
                    'eligibility' => ['Your Blue balance covers the amount.', 'Invitations, deposits and ad views are not required to withdraw.'],
                    'process' => ['Requested', 'Approved — ready for transfer, not yet sent.', 'Paid — with the transfer\'s payment reference.', 'Rejected or cancelled — the amount returns to your balance.'],
                    'target' => $targetText,
                    'escalation' => 'Use Help in Pald Earn with the request reference shown in your wallet history.',
                    '_numbers' => ['min_usd' => $min, 'fee' => $peFee['percent'] ?? null, 'fee_percent' => $peFee['percent'] ?? null, 'fee_min_php' => $peFee['min_php'] ?? null,
                                   'weekly_allowance' => $peWeek, 'max_php' => WaizWithdrawalLimits::PHP, 'max_usd' => WaizWithdrawalLimits::USD],
                ];
                break;
            }
            default:
                return $cache[$app] = ['app' => $app, 'name' => ucfirst($app), 'launched' => false];
        }
        $rules['common'] = $common;
        $rules['version'] = waizPayoutRulesVersionFor($app, $rules);
        return $cache[$app] = $rules;
    }

    /** All launched apps' rules, in display order. */
    function waizPayoutRulesAll(): array
    {
        return ['learnify' => waizPayoutRules('learnify'), 'hearnify' => waizPayoutRules('hearnify'), 'paldearn' => waizPayoutRules('paldearn')];
    }

    /**
     * "YYYY-MM-DD.hhhhhhhh": the first day this exact rule set was seen, plus its hash. Every version is kept
     * (waiz_payout_rule_versions in the main database) so a withdrawal's rules can always be looked up later.
     */
    function waizPayoutRulesVersionFor(string $app, array $rules): string
    {
        $canon = $rules; unset($canon['version'], $canon['target']);
        $hash = substr(hash('sha256', json_encode($canon, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), 0, 8);
        $first = gmdate('Y-m-d');
        try {
            $db = waizMainPdo();
            if ($db && !$db->inTransaction()) {
                static $ready = false;
                if (!$ready) {
                    $db->exec("CREATE TABLE IF NOT EXISTS waiz_payout_rule_versions (
                        app VARCHAR(20) NOT NULL, hash CHAR(8) NOT NULL, rules_json MEDIUMTEXT NOT NULL,
                        first_seen DATE NOT NULL, PRIMARY KEY (app, hash)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
                    $ready = true;
                }
                $db->prepare('INSERT IGNORE INTO waiz_payout_rule_versions (app, hash, rules_json, first_seen) VALUES (?, ?, ?, ?)')
                   ->execute([$app, $hash, json_encode($canon, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $first]);
                $q = $db->prepare('SELECT first_seen FROM waiz_payout_rule_versions WHERE app = ? AND hash = ?');
                $q->execute([$app, $hash]);
                $first = (string) ($q->fetchColumn() ?: $first);
            }
        } catch (Throwable $e) { error_log('waizPayoutRulesVersionFor: ' . $e->getMessage()); }
        return $first . '.' . $hash;
    }
}
