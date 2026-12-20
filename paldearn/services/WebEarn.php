<?php
declare(strict_types=1);
namespace PaldEarn;

require_once dirname(__DIR__, 2) . '/shared/web-play/earn.php';

/**
 * Browser earning for Pald Earn (2026-12-16): shared/web-play/earn.php on Pald Earn's own ledger.
 *
 *  • One claim = one ad: 25 Points like a confirmed Mini App ad, × 2 (reward_percent 200) → 50 (a carry keeps other
 *    multipliers exact: 1.10 → 27, 28, 27, 28 …).
 *  • Funding: the claim's value (the Watch Value per ad × 1.10, funding_percent; never raised with the rewards: the
 *    receivable below is money Monetag must really pay) is split 60 % into the 'web' budget, which pays every
 *    browser reward, and 40 % operating, accrued as a receivable like a Mini App ad. Telegram's activity, ranking,
 *    league and Piggy budgets never receive or pay a browser claim.
 *  • Every reward goes through the normal offer → grant path (pe_ledger business key web:<claim id>, kind web_reward),
 *    so balances, history and reconciliation work exactly as for every other Pald Earn reward.
 *  • The browser game is Memory Match: the board is dealt and kept on the server, every flip is a request, so a round's
 *    stars come only from the moves really made.
 */
final class WebEarn extends \WaizWebEarn
{
    private const WEB_SHARE = 60;   // % of a browser ad's value for browser rewards (the Mini App gives players 60 % too)

    public function app(): string { return 'paldearn'; }
    public function db(): \PDO { return DB::get(); }
    public function tx(callable $fn): mixed { return DB::tx($fn); }

    protected function lockPlayer(int $player): void
    {
        $p = DB::profile($player, true);
        if (!$p || !in_array($p['status'] ?? '', ['active'], true)) throw new \WaizWebError('ACCOUNT_RESTRICTED', 'Rewards are paused on this account. Contact support.', 403);
    }

    /** Mini App ads credited today (a paired video is half an ad), the same count the Watch Value curve uses. */
    protected function telegramAdsToday(int $player): int
    {
        $r = DB::one('SELECT COALESCE(SUM(IF(pair_id IS NULL OR pair_seq=0,2,1)),0) halves FROM pe_ad_attempts_v2 WHERE user_id=? AND created_at>=? AND recognized_nano>0', [$player, ProductService::dayStart()]);
        return intdiv((int) ($r['halves'] ?? 0), 2);
    }

    public function adValueNano(): int { return max(0, min(100000000, (int) (ArcadeRunService::config()['ads']['value_per_ad_nano'] ?? 600000))); }
    protected function adRewardExact(int $player, int $adsToday, bool $preview = false): float { return 25.0; }
    public function cashAsset(): string { return 'points'; }
    public function valuation(): array { return ['points' => LedgerService::VALUE['points']]; }
    public function assets(): array { return ['points' => ['label' => 'Points', 'div' => 1, 'dec' => 0]]; }

    protected function fund(int $player, int $valueNano, string $ref): void
    {
        $web = intdiv($valueNano * self::WEB_SHARE, 100);
        BudgetService::add('web', $web);
        BudgetService::add('operating', $valueNano - $web);
        BudgetService::add('receivable', $valueNano);
    }

    protected function pay(int $player, array $amounts, string $ref, string $label): array
    {
        $pts = (int) ($amounts['points'] ?? 0);
        if ($pts <= 0) return [];
        // The 'web' budget may dip below zero for a moment (a claim is never refused for it); reconciliation shows it.
        $offer = LedgerService::reserve($player, 'web', $pts * LedgerService::VALUE['points'], 'web', 604800, true);
        LedgerService::grant($offer, $player, $ref, 'web_reward', ['points' => $pts], ['label' => $label, 'source' => 'browser']);
        return ['points' => $pts];
    }

    public function balances(int $player): array
    {
        $b = LedgerService::balances($player);
        return ['points' => (int) $b['points'], 'gold' => round($b['gold'] / 1000, 3), 'blue' => round($b['blue'] / 1000000, 2), 'iron' => (int) $b['iron']];
    }

    public function activity(): \WaizWebActivity { return new WebMemory(); }

    public function missionDefaults(): array
    {
        return [
            'arcade_warmup' => ['period' => 'day', 'metric' => 'runs', 'target' => 2, 'reward' => ['points' => 40], 'title' => 'Arcade warm-up', 'text' => 'Finish and claim 2 Memory Match rounds'],
            'sharp_eyes' => ['period' => 'day', 'metric' => 'score', 'target' => 6, 'reward' => ['points' => 50], 'title' => 'Sharp eyes', 'text' => 'Collect 6 stars in Memory Match'],
            'sponsor_day' => ['period' => 'day', 'metric' => 'sponsor', 'target' => 5, 'reward' => ['points' => 45], 'title' => 'Sponsor support', 'text' => 'Claim 5 sponsored rewards'],
            'arcade_regular' => ['period' => 'week', 'metric' => 'days', 'target' => 4, 'reward' => ['points' => 40], 'title' => 'Arcade regular', 'text' => 'Play Memory Match on 4 different days'],
            'star_collector' => ['period' => 'week', 'metric' => 'score', 'target' => 40, 'reward' => ['points' => 120], 'title' => 'Star collector', 'text' => 'Collect 40 stars this week'],
            'perfect_memory' => ['period' => 'week', 'metric' => 'perfect', 'target' => 5, 'reward' => ['points' => 50], 'title' => 'Perfect memory', 'text' => 'Finish 5 rounds with 3 stars'],
        ];
    }
}

/**
 * Memory Match: 12 cards, 6 pairs, dealt on the server. The browser sees a card only when it flips it (one request per
 * flip); a round ends when every pair is found. Stars by moves (a move = two flips): ≤ 9 → 3, ≤ 13 → 2, else 1.
 */
final class WebMemory implements \WaizWebActivity
{
    private const SYMBOLS = ['gem', 'coin', 'crown', 'star', 'bolt', 'heart', 'rocket', 'clover', 'key', 'moon'];

    public function kind(): string { return 'memory'; }
    public function maxScore(): int { return 3; }

    public function reward(int $score, int $perfect, array $override): array
    {
        $per = is_numeric($override['points_per_star'] ?? null) ? max(0, min(1000, (int) $override['points_per_star'])) : 4;
        return ['points' => max(0, min(3, $score)) * $per];
    }

    public function start(\WaizWebEarn $e, int $player): array
    {
        $pick = self::SYMBOLS;
        shuffle($pick);
        $deck = array_merge(array_slice($pick, 0, 6), array_slice($pick, 0, 6));
        for ($i = count($deck) - 1; $i > 0; $i--) { $j = random_int(0, $i); [$deck[$i], $deck[$j]] = [$deck[$j], $deck[$i]]; }
        $id = $e->runCreate($player, ['deck' => $deck, 'found' => [], 'up' => null, 'moves' => 0, 'flips' => 0, 'last' => 0]);
        return ['run' => $id, 'kind' => 'memory', 'cards' => count($deck), 'stars' => ['3' => 9, '2' => 13]];
    }

    public function step(\WaizWebEarn $e, int $player, string $run, array $in): array
    {
        $card = $in['card'] ?? null;
        if (!is_int($card) || $card < 0 || $card > 11) throw new \WaizWebError('BAD_REQUEST', 'Choose a card.', 400);
        $out = $e->tx(function () use ($e, $player, $run, $card): array {
            $r = $e->runLoad($player, $run);
            $s = $r['secret'];
            $now = \waizWebNowMs();
            if ($now - (int) $s['last'] < 150) throw new \WaizWebError('TOO_FAST', 'Slow down a little.', 429);
            if (in_array($card, $s['found'], true) || $s['up'] === $card) throw new \WaizWebError('BAD_REQUEST', 'That card is already face up.', 400);
            $s['flips']++;
            $s['last'] = $now;
            $res = ['card' => $card, 'symbol' => $s['deck'][$card]];
            if ($s['up'] === null) {
                $s['up'] = $card;
                $res['pair'] = null;
            } else {
                $first = $s['up'];
                $s['moves']++;
                $s['up'] = null;
                $res['pair'] = $s['deck'][$first] === $s['deck'][$card];
                $res['other'] = $first;
                if ($res['pair']) { $s['found'][] = $first; $s['found'][] = $card; }
            }
            $res['moves'] = $s['moves'];
            $done = count($s['found']) === 12;
            $stars = $s['moves'] <= 9 ? 3 : ($s['moves'] <= 13 ? 2 : 1);
            $e->runSave($r['id'], $s, $done, $done ? $stars : 0, $done && $stars === 3 ? 1 : 0);
            return $res + ['finished' => $done, 'stars' => $done ? $stars : null];
        });
        if ($out['finished']) $out += $e->runResult($player, $run, (int) $out['stars'], $out['stars'] === 3 ? 1 : 0);
        return $out;
    }
}
