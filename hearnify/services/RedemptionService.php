<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/shared/payout-limits.php';

/**
 * HEARN COIN cash-out.
 *
 * There are no tiers any more. Hearn Coin has one fixed rate and one minimum:
 * 1,500 coin = ₱1, and you can cash out the moment you hold ₱300 worth
 * (450,000 coin). Reaching the minimum IS the whole condition — there is
 * nothing to choose, so the screen has nothing to explain.
 *
 * The peso value stays the source of truth and the display currency follows the
 * player's language/country through the shared locale engine, which is what
 * makes a Cambodian see ៛18,000 and a Canadian $5 for the same ₱300.
 */
final class RedemptionService
{
    /** Everything the cash-out screen needs, priced once on the server. */
    public function quote(array $user): array
    {
        $settings = hfSettings();
        $perPhp   = max(0.01, (float) $settings['ph_points_per_php']);      // 1,500 coin = ₱1
        $minPoints= max(1, (int) $settings['minimum_redeem_points']);       // 450,000 coin
        // Read the LIVE balance, never the session copy. The session caches
        // points from whenever it was created, so a player who has just earned
        // (or been granted) enough was still quoted the old number and told
        // they were below the minimum.
        $balance  = (int) ($user['points'] ?? 0);
        $uid = (int) ($user['id'] ?? 0);
        $pointHold = [];
        if ($uid > 0 && hfHasDatabase()) {
            $pointHold = PointHoldService::state($uid);
            try {
                $live = getHearnifyDB()->prepare('SELECT points_balance FROM hf_users WHERE id = ?');
                $live->execute([$uid]);
                $row = $live->fetchColumn();
                if ($row !== false) $balance = (int) $row;
            } catch (Throwable $e) { /* fall back to the session copy */ }
        }

        hfLocaleEngine();
        $useEngine = function_exists('waizResolveAppLocale');
        $loc = $useEngine
            ? waizResolveAppLocale(hfPreferredLanguage($user), hfUserCountry($user))
            : ['currency' => 'PHP', 'symbol' => '₱'];
        $currency = (string) $loc['currency'];
        $maxPoints = (int) floor(WaizWithdrawalLimits::maximumPhp($currency) * $perPhp);
        $withdrawPoints = min($balance, $maxPoints);

        // Settle to the cent BEFORE converting, so a float artefact can never
        // cost the player a whole unit at the payout floor.
        $money = static function (int $points, string $mode) use ($perPhp, $currency, $useEngine): array {
            $php = round($points / $perPhp, 2);
            if (!$useEngine) return ['amount' => floor($php * 100) / 100, 'label' => '₱' . number_format($php, 2), 'php' => $php];
            $amount = (float) waizConvertFromPhp($php, $currency, $mode);
            return ['amount' => $amount, 'label' => waizDisplayMoney($amount, $currency), 'php' => $php];
        };

        // 'payout' rounds DOWN so we never promise more than we owe; the minimum
        // rounds UP so the bar is never quoted below what is actually enforced.
        $payout = $money($withdrawPoints, 'payout');
        $floor  = $money($minPoints, 'require');
        $ceiling = $money($maxPoints, 'payout');

        return [
            'balance'        => $balance,
            'point_hold'     => $pointHold,
            'rate'           => $perPhp,
            'minimum_points' => $minPoints,
            'minimum_label'  => $floor['label'],
            'minimum_php'    => $floor['php'],
            'maximum_points' => $maxPoints,
            'maximum_label'  => $ceiling['label'],
            'withdraw_points'=> $withdrawPoints,
            'amount'         => $payout['amount'],
            'amount_label'   => $payout['label'],
            'currency'       => $currency,
            'symbol'         => (string) $loc['symbol'],
            'can_withdraw'   => $balance >= $minPoints,
            'short_by'       => max(0, $minPoints - $balance),
            'percent'        => (int) min(100, floor($balance / max(1, $minPoints) * 100)),
            'methods'        => $this->methods($user),
            // The payout FEE, per method, priced before anything is confirmed.
            // §36-style disclosure: the player sees gross, fee and what actually
            // arrives BEFORE they pick, not a smaller number afterwards.
            'fees'           => $this->fees($user, $currency, (float) $payout['amount']),
            'rules'          => class_exists('HearnCashService') ? HearnCashService::rules() : [WaizWithdrawalLimits::DESCRIPTION],
        ];
    }

    /** @deprecated kept so nothing that still asks for tiers fatals. */
    public function tiers(array $user): array
    {
        $q = $this->quote($user);
        return [[
            'points' => $q['minimum_points'], 'php' => $q['minimum_php'], 'amount' => $q['amount'],
            'currency' => $q['currency'], 'symbol' => $q['symbol'], 'label' => $q['minimum_label'],
            'affordable' => $q['can_withdraw'], 'short_by' => $q['short_by'],
        ]];
    }

    /**
     * What each wallet costs, and what would actually arrive.
     *
     * The fee itself is HearnCashService::feeFor() so Hearn Coin and Hearn Cash
     * cannot drift apart — one payout fee for the app, defined once.
     */
    private function fees(array $user, string $currency, float $gross): array
    {
        $out = [];
        foreach ($this->methods($user) as $m) {
            $fee = class_exists('HearnCashService') ? HearnCashService::feeFor($m, $currency, $gross) : 0.0;
            $net = max(0.0, round($gross - $fee, 2));
            $out[$m] = [
                'fee'       => $fee,
                'net'       => $net,
                'fee_label' => function_exists('waizDisplayMoney') ? waizDisplayMoney($fee, $currency) : ('₱' . number_format($fee, 2)),
                'net_label' => function_exists('waizDisplayMoney') ? waizDisplayMoney($net, $currency) : ('₱' . number_format($net, 2)),
            ];
        }
        return $out;
    }

    private function methods(array $user): array
    {
        return hfUserCountry($user) === 'PH'
            ? ['GCash', 'Maya', 'PayPal', 'TON']   // GoTyme removed (owner, 2026-11-24)
            : ['PayPal', 'TON'];
    }

    /**
     * Cash out up to the per-request maximum, leaving any excess available.
     */
    public function create(array $user, array $input): array
    {
        $quote = $this->quote($user);
        if (!$quote['can_withdraw']) throw new DomainException('BELOW_MINIMUM');

        $method = (string) ($input['method'] ?? '');
        if (!in_array($method, $quote['methods'], true)) {
            throw new DomainException('INVALID_PAYOUT_DETAILS');
        }
        // A QR payout (2026-10-22) is resolved before the transaction: it can write the image file.
        $qr = hfPayoutQrResolve($user, $method, $input);
        $details = HearnCashService::payoutDetails(
            $method, (string) ($input['account_name'] ?? ''), (string) ($input['account'] ?? ''), $qr
        );

        $id = 'HF-' . strtoupper(bin2hex(random_bytes(5)));
        if (!hfHasDatabase()) {
            $points = (int) $quote['withdraw_points'];
            $_SESSION['hf_demo']['points'] = (int) $quote['balance'] - $points;
            $_SESSION['hf_redemptions'][] = ['id'=>$id,'points'=>$points,'method'=>$method,'status'=>'pending','created_at'=>date(DATE_ATOM)];
            return ['id'=>$id,'status'=>'pending','points'=>$points,'label'=>$quote['amount_label']];
        }

        // One cash-out a day, Points and Hearn Cash together — the published rule, which this path used to skip.
        if (HearnCashService::withdrawnToday((int) $user['id'])) throw new DomainException('ALREADY_WITHDREW_TODAY');
        $db = getHearnifyDB();
        PointHoldService::ensureSchema($db);
        $db->beginTransaction();
        try {
            // Re-read under the lock: the balance may have moved since the quote.
            $lock = $db->prepare('SELECT points_balance FROM hf_users WHERE id = ? FOR UPDATE');
            $lock->execute([(int) $user['id']]);
            $balance = (int) $lock->fetchColumn();
            PointHoldService::migrateLocked($db, (int) $user['id'], $balance);
            $balance = (int) $db->query('SELECT points_balance FROM hf_users WHERE id=' . (int) $user['id'])->fetchColumn();
            if ($balance < (int) $quote['minimum_points']) throw new DomainException('BELOW_MINIMUM');
            // Money guard (2026-11-13): never from a balance its own ledger does not explain; once a day, re-checked
            // under the lock so two taps cannot both pass.
            HearnCashService::assertLedger($db, (int) $user['id'], (float) $balance, 'points_cash_out', 'points');
            if (HearnCashService::withdrawnToday((int) $user['id'])) throw new DomainException('ALREADY_WITHDREW_TODAY');
            $points = min($balance, (int) $quote['maximum_points']);

            $php      = round($points / max(0.01, (float) $quote['rate']), 2);
            $currency = (string) $quote['currency'];
            $cash     = function_exists('waizConvertFromPhp') ? (float) waizConvertFromPhp($php, $currency, 'payout') : $php;
            // Priced under the lock against the FINAL amount, not the quote the
            // screen was drawn with — the balance may have moved since.
            $fee      = class_exists('HearnCashService') ? HearnCashService::feeFor($method, $currency, $cash) : 0.0;
            $net      = max(0.0, round($cash - $fee, 2));
            // Economy v4 (owner, 2026-12-08): the weekly allowance, under the lock, with what this request sends. A points
            // cash out takes the whole balance, so it takes only what this week still allows — when that reaches the minimum.
            require_once dirname(__DIR__, 2) . '/shared/weekly-allowance.php';
            $allow = waizAllowanceFor($db, 'hearnify', (int) $user['id'], waizAllowanceNormalize(hfSettings()['weekly_allowance'] ?? null),
                waizAllowancePhp($net, $currency), $currency);
            if (!$allow['ok']) {
                $fit = (int) floor(max(0.0, (float) ($allow['left_php'] ?? 0)) * max(0.01, (float) $quote['rate']));
                if ($fit < (int) $quote['minimum_points'] || $fit >= $points) throw new WaizWeeklyLimitException($allow['message']);
                $points = $fit;
                $php    = round($points / max(0.01, (float) $quote['rate']), 2);
                $cash   = function_exists('waizConvertFromPhp') ? (float) waizConvertFromPhp($php, $currency, 'payout') : $php;
                $fee    = class_exists('HearnCashService') ? HearnCashService::feeFor($method, $currency, $cash) : 0.0;
                $net    = max(0.0, round($cash - $fee, 2));
            }

            $debit = $db->prepare('UPDATE hf_users SET points_balance = points_balance - ? WHERE id = ? AND points_balance >= ?');
            $debit->execute([$points, (int) $user['id'], $points]);
            if ($debit->rowCount() !== 1) throw new DomainException('BELOW_MINIMUM');
            $stmt = $db->prepare('INSERT INTO hf_redemptions (request_uuid,app_key,user_id,points,currency_code,cash_amount,fee_amount,net_amount,method,payout_encrypted,status,created_at,updated_at)
                                  VALUES (?,"hearnify",?,?,?,?,?,?,?,?,"pending",NOW(),NOW())');
            $stmt->execute([$id, (int) $user['id'], $points, $currency, $cash, $fee, $net, $method, hfEncryptPayout($details['plain'])]);
            $db->prepare('UPDATE hf_redemptions SET payout_masked=? WHERE request_uuid=?')->execute([$details['masked'], $id]);
            if ($qr !== '') $db->prepare('UPDATE hf_redemptions SET payout_qr=? WHERE request_uuid=?')->execute([$qr, $id]);
            $db->prepare('INSERT INTO hf_point_ledger (user_id,direction,points,balance_after,event_type,reference_id,created_at)
                          VALUES (?,"debit",?,(SELECT points_balance FROM hf_users WHERE id=?),"redeem",?,NOW())')
               ->execute([(int) $user['id'], $points, (int) $user['id'], $id]);
            $db->commit();

            $money = static fn(float $v): string => function_exists('waizDisplayMoney')
                ? waizDisplayMoney($v, $currency) : ('₱' . number_format($v, 2));

            return [
                'id' => $id, 'status' => 'pending', 'points' => $points,
                'amount' => $cash, 'fee' => $fee, 'net' => $net,
                'gross_label' => $money($cash),
                'fee_label'   => $money($fee),
                // `label` is what actually arrives, because that is the number
                // the player will compare against their wallet.
                'label' => $money($net),
            ];
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            HearnCashService::flushAlerts();
            throw $e;
        }
    }
}
