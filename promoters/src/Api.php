<?php
declare(strict_types=1);

namespace Waiz\Promoters\App;

use Throwable;
use Waiz\Promoters\Lib\ApiError;
use Waiz\Promoters\Lib\Config;
use Waiz\Promoters\Lib\Db;
use Waiz\Promoters\Lib\Request;
use Waiz\Promoters\Lib\Response;

/** The member API (JSON). Route = ?r=… (or the old /api/<route> rewrite's __route). Writes are POST, same origin. */
final class Api
{
    public static function run(): never
    {
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        try {
            Schema::ensure();
            $route = trim((string) ($_GET['r'] ?? $_GET['__route'] ?? ''), '/');
            $method = Request::method();
            if ($method !== 'GET') Request::assertSameOrigin();
            // promo/offer is read by the invite screens of all three apps (shared/promote-offer.js): it never starts the worker.
            if ($route !== 'promo/offer') Worker::kickAfterResponse();
            // The app/game request carries up to 4 compressed photos (Build::send), the invite card one image
            // (InviteCard::save) and a promotion request up to 3 (Promo::send); every other write stays at 64 KB.
            $in = $method === 'GET' ? $_GET : Request::json(match ($route) {
                'build/send' => Build::MAX_REQUEST_BYTES, 'invitecard/save' => InviteCard::MAX_REQUEST_BYTES, 'promo/send' => Promo::MAX_REQUEST_BYTES,
                default => Request::MAX_JSON_BYTES });
            $data = self::route($route, $method, $in);
            Response::json($data);
        } catch (ApiError $e) {
            Response::error($e);
        } catch (Throwable $e) {
            error_log('Promoters API: ' . get_class($e) . ' ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
            Response::error(new ApiError('SERVER_ERROR', 'Something went wrong. Please try again.', 500, true));
        }
    }

    private static function limit(string $bucket, int $n, int $window = 60): void
    {
        require_once WAIZ_ROOT . '/shared/ratelimit.php';
        if (!waizRateLimitHit('pm:' . $bucket, $n, $window)) throw new ApiError('RATE_LIMITED', 'Too many requests. Wait a moment.', 429, true, [], ['retry_after' => $window]);
    }

    public static function route(string $route, string $method, array $in): array
    {
        if ($route === 'auth' && $method === 'POST') {
            self::limit('auth:' . substr(hash('sha256', Request::ip()), 0, 16), 30);
            $s = Auth::signIn((string) ($in['initData'] ?? ''));
            return ['token' => $s['token'], 'start' => $s['start'], 'me' => Me::build(Members::byId($s['member_id']))];
        }
        if ($route === 'auth/demo' && $method === 'POST') {
            $s = Auth::demo();
            return ['token' => $s['token'], 'start' => '', 'me' => Me::build(Members::byId($s['member_id']))];
        }
        if ($route === 'gallery') return ['clips' => Clips::gallery(24, (int) ($in['before'] ?? 0))];
        // Promote your link (2026-11-29): the price per post and the communities, for the apps' invite screens (no member needed).
        if ($route === 'promo/offer') return Promo::offer();

        $m = Auth::require();
        $mid = (int) $m['id'];
        $w = static fn() => $method === 'POST' || throw new ApiError('METHOD_NOT_ALLOWED', 'Use POST.', 405);
        switch ($route) {
            case 'me': return Me::build($m);
            case 'prefs': $w(); return Me::build(Members::setPreferences($m, $in));
            case 'tiktok': return Tiktok::state($m);
            case 'tiktok/code': $w(); return Tiktok::code($m, !empty($in['fresh']));
            case 'tiktok/submit': $w(); self::limit('tt:' . $mid, 6); return Tiktok::submit($m, (string) ($in['handle'] ?? ''));
            case 'tiktok/check': $w(); self::limit('ttc:' . $mid, 4); return Tiktok::nudge($m);
            case 'tiktok/cancel': $w(); return Tiktok::cancel($m);
            case 'clips': return ['mine' => Clips::mine($m), 'campaigns' => Campaigns::active(), 'rules' => Me::clipRules($m)];
            case 'clips/submit': $w(); self::limit('clip:' . $mid, 6); return ['clip' => Clips::submit($m, (string) ($in['url'] ?? ''), (int) ($in['campaign'] ?? 0)), 'mine' => Clips::mine($m)];
            case 'clips/recount': $w(); return ['clip' => Clips::requestRecount($m, (int) ($in['id'] ?? 0))];
            case 'invite': return ['agent' => Agents::view($m), 'list' => Invites::list($mid, 30), 'missions' => Missions::state($m), 'today' => Settle::today($m)];
            case 'invite/handle': $w(); self::limit('handle:' . $mid, 5); $m = Agents::setHandle($m, (string) ($in['handle'] ?? '')); return ['agent' => Agents::view($m)];
            case 'agent/apply': $w(); return ['agent' => Agents::apply($m, (array) ($in['answers'] ?? []))];
            case 'missions/claim': $w(); self::limit('mission:' . $mid, 10); return ['missions' => Missions::claim($m, (string) ($in['mission'] ?? '')), 'money' => Me::money($m)];
            case 'wallet': return ['money' => Me::money($m), 'wallet' => Payouts::wallet($mid), 'payouts' => Payouts::memberPayouts($mid), 'history' => Ledger::history($mid, 40),
                'methods' => array_map(static fn($k) => ['key' => $k] + Payouts::METHODS[$k], (array) Cfg::get('methods'))];
            case 'wallet/save': $w(); self::limit('wallet:' . $mid, 5); return ['wallet' => Payouts::saveWallet($m, (string) ($in['method'] ?? ''), (string) ($in['account'] ?? ''), (string) ($in['name'] ?? '')), 'money' => Me::money($m)];
            case 'stats': return Stats::member($m, (int) ($in['days'] ?? 14));
            case 'support': return Support::thread($m);
            case 'support/send': $w(); self::limit('support:' . $mid, 6, 600); return Support::send($m, (string) ($in['body'] ?? ''), (string) ($in['topic'] ?? 'general'));
            // Build your own app/game (owner, 2026-11-24): the member's request with optional photos; the team answers in the manager.
            case 'build': return Build::state($m);
            case 'build/send': $w(); self::limit('build:' . $mid, 3, 600); return Build::send($m, (string) ($in['message'] ?? ''), (array) ($in['images'] ?? []));
            // The member's invite card (owner, 2026-11-25): edited here (/editinvite), sent by the bot (/myinvite).
            case 'invitecard': return InviteCard::state($m);
            case 'invitecard/save': $w(); self::limit('icard:' . $mid, 10, 600); return InviteCard::save($m, $in);
            // Promote your link (owner, 2026-11-29): the member asks the team to post their referral link or app in our communities.
            case 'promo': return Promo::state($m);
            case 'promo/send': $w(); self::limit('promo:' . $mid, 3, 600); return Promo::send($m, $in);
            // My admin anonymity (01-WaizEarn kit part 4, 2026-12-19): the member's OWN "Remain anonymous" in the groups connected
            // to @waizearn_bot. 404 until Dashboard › Promoters › Settings turns it on; every list call asks Telegram, so both stay low.
            case 'anon': self::limit('anonr:' . $mid, 6); return Anonymity::list($m, (int) ($in['cursor'] ?? 0));
            case 'anon/set': $w(); self::limit('anonw:' . $mid, 6); return Anonymity::set($m, $in);
        }
        throw ApiError::notFound('That screen');
    }
}

/** Everything the home screen needs in one call. */
final class Me
{
    public static function build(array $m): array
    {
        $today = Settle::today($m);
        return ['member' => ['id' => (int) $m['id'], 'name' => Members::displayName($m), 'first_name' => $m['first_name'], 'tg_username' => $m['tg_username'],
                'photo' => $m['photo_url'], 'locale' => $m['locale'], 'currency' => $m['currency'], 'country' => $m['country'], 'notify' => (bool) $m['notify'],
                'since' => $m['created_at']],
            'tiktok' => Tiktok::state($m), 'agent' => Agents::view($m), 'money' => self::money($m), 'missions' => Missions::state($m), 'today' => $today,
            'trend' => self::trend($m, (int) ($today['micro'] ?? 0)), 'support' => ['unread' => Support::unread((int) $m['id'])], 'config' => self::config()];
    }

    /** The last 7 Manila days of income (clips + agent ads + missions, micro-USD); today shows its live estimate. */
    public static function trend(array $m, int $todayEstimate): array
    {
        $from = Day::parse(Day::today())->modify('-6 days')->format('Y-m-d');
        $rows = [];
        foreach (Db::all('SELECT day, ads_micro + clip_micro + mission_micro AS t FROM pm_daily WHERE member_id = ? AND day >= ?', [$m['id'], $from]) as $r) $rows[(string) $r['day']] = (int) $r['t'];
        $out = [];
        for ($d = $from; $d <= Day::today(); $d = Day::parse($d)->modify('+1 day')->format('Y-m-d')) $out[] = ['day' => $d, 'micro' => $rows[$d] ?? 0];
        if ($todayEstimate > 0) $out[count($out) - 1]['micro'] = max($out[count($out) - 1]['micro'], $todayEstimate);
        return $out;
    }

    public static function money(array $m): array
    {
        $b = Ledger::balances((int) $m['id']);
        $by = [];
        foreach (Db::all("SELECT kind, COALESCE(SUM(amount_micro), 0) AS s FROM pm_ledger WHERE member_id = ? AND state <> 'void' AND kind IN ('ads','clip','mission','legacy','adjust','desk') GROUP BY kind", [$m['id']]) as $r) $by[$r['kind']] = (int) $r['s'];
        return $b + ['clips' => $by['clip'] ?? 0, 'invites' => ($by['ads'] ?? 0) + ($by['mission'] ?? 0), 'other' => ($by['legacy'] ?? 0) + ($by['adjust'] ?? 0), 'desk' => $by['desk'] ?? 0,
            'schedule' => Payouts::schedule((int) $m['id'], $b['available']), 'usd_per_php' => Cash::usdPerPhp()];
    }

    public static function clipRules(array $m): array
    {
        return ['bio_text' => (string) Cfg::get('bio_text'), 'views_per_usd' => (int) Cfg::get('views_per_usd'), 'min_views' => (int) Cfg::get('clip_min_views'),
            'max_usd' => (float) Cfg::get('clip_max_usd'), 'max_age_days' => (int) Cfg::get('clip_max_age_days'), 'hold_days' => (int) Cfg::get('clip_hold_days'),
            'tiktok' => $m['tiktok_status'] === 'approved' ? $m['tiktok_handle'] : null];
    }

    public static function config(): array
    {
        $c = Cfg::all();
        return ['views_per_usd' => $c['views_per_usd'], 'clip_min_views' => $c['clip_min_views'], 'max_usd' => $c['clip_max_usd'], 'max_age_days' => $c['clip_max_age_days'],
            'bio_text' => $c['bio_text'], 'agent_rate_usd' => $c['agent_rate_usd'],
            'agent_tiers' => $c['agent_tiers'], 'agent_min_invites' => $c['agent_min_invites'], 'qualify_min_ads' => $c['qualify_min_ads'], 'ads_hold_days' => $c['ads_hold_days'],
            'clip_hold_days' => $c['clip_hold_days'], 'missions_hold_days' => $c['missions_hold_days'], 'min_payout_usd' => $c['min_payout_usd'],
            'business_days' => $c['business_days'], 'earn_up_to_usd' => $c['earn_up_to_usd'], 'methods' => $c['methods'], 'usd_per_php' => Cash::usdPerPhp(),
            'hub_bot' => Agents::hubBot(), 'bot' => Config::botUsername(), 'desk_pay_usd' => $c['desk_pay_usd'], 'promo_post_usd' => $c['promo_post_usd'],
            'promo_communities' => count(Promo::COMMUNITIES), 'admin_anon' => (bool) $c['admin_anon']];
    }
}

/** The Mini App page (promoters/app/): frame, policy and boot data. All member data comes from the API. */
final class Shell
{
    public static function render(string $apiUrl): void
    {
        $nonce = base64_encode(random_bytes(16));
        $root = dirname(__DIR__);
        $v = static fn(string $rel): string => $rel . '?v=' . (is_file($root . '/' . $rel) ? substr(md5((string) filemtime($root . '/' . $rel) . filesize($root . '/' . $rel)), 0, 10) : '1');
        $shared = static fn(string $f): string => '../../shared/' . $f . '?v=' . (int) @filemtime(dirname($root) . '/shared/' . $f);
        require_once dirname($root) . '/shared/local-demo.php';
        $boot = ['api' => $apiUrl, 'bot' => Config::botUsername(), 'hub' => Agents::hubBot(), 'demo' => waizLocalDemoRequest() && (string) ($_GET['demo'] ?? '') === '1',
            'start' => preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($_GET['tgWebAppStartParam'] ?? '')), 'version' => '2.0'];
        header('Content-Security-Policy: ' . implode('; ', ["default-src 'self'", "script-src 'self' 'nonce-$nonce' https://telegram.org", "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob: https:", "media-src 'self' https: blob:", "frame-src https://www.tiktok.com", "connect-src 'self'", "font-src 'self' data:",
            "frame-ancestors 'self' https://web.telegram.org https://*.web.telegram.org https://telegram.org https://*.telegram.org", "base-uri 'none'", "form-action 'self'", "object-src 'none'"]));
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex, nofollow');
        header('Referrer-Policy: no-referrer');
        $e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        ?><!doctype html>
<html lang="en" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
<meta name="color-scheme" content="light">
<meta name="theme-color" content="#F2F5FB">
<meta name="robots" content="noindex, nofollow">
<title>Waiz Promoters</title>
<link rel="icon" href="../promoters_logo_96.png" type="image/png">
<link rel="stylesheet" href="<?= $e('../' . $v('ui/app.css')) ?>">
<script src="https://telegram.org/js/telegram-web-app.js?59"></script>
<script src="<?= $e($shared('device-key.js')) ?>"></script>
<script type="application/json" id="pm-boot"><?= json_encode($boot, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
</head>
<body>
<div id="boot" class="boot" role="status" aria-live="polite">
  <div class="boot-mark" aria-hidden="true"><svg viewBox="0 0 64 64"><defs><linearGradient id="bg1" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#3CF2C4"/><stop offset="1" stop-color="#8B7CFF"/></linearGradient></defs><rect x="4" y="4" width="56" height="56" rx="18" fill="url(#bg1)"/><path d="M25 20l20 12-20 12z" fill="#07090F"/></svg><i></i></div>
  <b>Waiz Promoters</b><span>Clips + invites = income</span>
  <div class="boot-bar"><i></i></div>
</div>
<main id="app" aria-live="polite"></main>
<noscript><p style="padding:24px;color:#0F172A">Promoters needs JavaScript. Open it from Telegram.</p></noscript>
<script src="<?= $e('../' . $v('ui/app.js')) ?>" defer></script>
</body>
</html>
<?php
    }
}
