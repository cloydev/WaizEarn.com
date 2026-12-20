<?php
/**
 * Ad-block / ad-filtering-DNS / blocking-VPN guard — ONE module, every app.
 *
 * ── WHY THIS EXISTS ──────────────────────────────────────────────────────
 * Rewarded ads are the only revenue these apps have. A player running
 * dns.adguard.com, NextDNS, a Pi-hole, or a VPN with an ad filter can play,
 * earn and withdraw while never loading a single impression — the payout is
 * funded by nobody. Learnify already had a detector of its own; the other
 * three apps had nothing, and four copies of this logic would drift the first
 * time an ad host changed. So the decision, the client contract, the verdict
 * store and the recommended-DNS copy all live here, and each app wires itself
 * in with a few lines.
 *
 * ── WHY THE CONTROL PROBE IS NOT OPTIONAL ────────────────────────────────
 * A false positive locks out a paying player, which is far more expensive than
 * missing one ad-blocker. So a verdict is only ever "blocked" when OUR OWN
 * origin answered and the ad hosts did not. If the control probe fails too,
 * the device is on a bad connection — captive wifi, dead mobile data, the
 * Telegram WebView suspending fetches — and the guard says nothing. That is
 * the fail-open rule, and it is enforced HERE, on the server, not in the
 * browser: the client reports observations, this module decides.
 *
 * ── WHY THE VERDICT IS STORED SERVER-SIDE ────────────────────────────────
 * The browser is the thing being measured, so it cannot also be the judge.
 * The client posts a report; the server scores it and remembers the outcome,
 * and the app's earning endpoints consult the REMEMBERED verdict. A client
 * that simply never reports is never blocked (fail-open again) but also never
 * gets a "clean" flag it did not earn.
 *
 * Two stores, because the four apps do not agree about sessions:
 *   • $_SESSION  — Learnify, Hearnify and anything else with a cookie session.
 *   • a small file in protected/, keyed by "app|identity" — PaldEarn and
 *     Tracearn authenticate with an HMAC and deliberately hold no session,
 *     because the Telegram WebView drops cookies.
 * Both are written when both are available; a read takes whichever answers.
 *
 * ── TUNABLES ─────────────────────────────────────────────────────────────
 * protected/adguard.json, same reasoning as protected/maintenance.json: the
 * guard has to keep working while a database is the thing that is broken, and
 * one file means all four apps and the dashboard agree.
 */

declare(strict_types=1);

if (!defined('WAIZ_ADGUARD_APPS')) {
    define('WAIZ_ADGUARD_APPS', 'learnify,hearnify,paldearn,tracearn');
}

/** Absolute path to the tunables file. */
function waizAdGuardFile(): string
{
    return dirname(__DIR__) . '/protected/adguard.json';
}

/** Absolute path to the identity-keyed verdict store (sessionless apps). */
function waizAdGuardStoreFile(): string
{
    return dirname(__DIR__) . '/protected/adguard-verdicts.json';
}

/**
 * Shipping defaults.
 *
 * Probe the ad SDKs the apps can actually use. A player may still receive a
 * valid AdsGram ad when Monetag or RichAds is unavailable, so one working SDK
 * must keep the shared guard open. The tracking host is diagnostic only.
 */
function waizAdGuardDefaults(): array
{
    return [
        'enabled'             => true,
        'min_signals'         => 2,
        'recheck_seconds'     => 60,
        'probe_timeout_ms'    => 7000,
        // How long a remembered verdict counts for. Long enough to survive a
        // reload, short enough that a player who fixed their DNS and did not
        // restart Telegram is not held for the rest of the day.
        'verdict_ttl_seconds' => 3600,
        'dns_name'            => 'Google Public DNS',
        'android_hostname'    => 'dns.google',
        // Android's Private DNS takes a hostname, never an IP: Cloudflare's 1.1.1.1 is one.one.one.one there.
        'android_hostname_alt'=> 'one.one.one.one',
        'dns_ipv4'            => ['8.8.8.8', '8.8.4.4'],
        'dns_ipv6'            => ['2001:4860:4860::8888', '2001:4860:4860::8844'],
        'dns_doh'             => 'https://dns.google/dns-query',
        'probe_hosts'         => [
            'https://libtl.com/sdk.js',
            'https://richinfo.co/richpartners/telegram/js/tg-8.js',
            'https://my.rtmark.net/gid.js',
            'https://sad.adsgram.ai/js/sad.min.js',
        ],
        // Per-app kill switch, so one app can be taken out of the guard without
        // disarming the others.
        'apps'                => ['learnify' => true, 'hearnify' => true, 'paldearn' => true, 'tracearn' => true],
        // Strict apps (owner, 2026-11-24: "users that uses dns.adguard.com will cannot use the paldearn app"). An ad-blocking
        // DNS such as AdGuard DNS refuses Monetag and RichAds but can leave AdsGram's script reachable, which the normal rule
        // (blocked only when NO provider loads) lets through. In a strict app two refused ad hosts are enough.
        'strict_apps'         => ['paldearn' => true],
    ];
}

/** The live tunables. Never throws — an unreadable file means "use defaults". */
function waizAdGuardConfig(bool $fresh = false): array
{
    static $cache = null;
    if (!$fresh && is_array($cache)) return $cache;

    $cfg = waizAdGuardDefaults();
    $path = waizAdGuardFile();
    if (is_file($path)) {
        try {
            $raw = @file_get_contents($path);
            $data = is_string($raw) ? json_decode($raw, true) : null;
            if (is_array($data)) {
                $cfg['enabled']             = array_key_exists('enabled', $data) ? !empty($data['enabled']) : $cfg['enabled'];
                $cfg['min_signals']         = max(1, min(6, (int) ($data['min_signals'] ?? $cfg['min_signals'])));
                $cfg['recheck_seconds']     = max(15, min(900, (int) ($data['recheck_seconds'] ?? $cfg['recheck_seconds'])));
                $cfg['probe_timeout_ms']    = max(2000, min(20000, (int) ($data['probe_timeout_ms'] ?? $cfg['probe_timeout_ms'])));
                $cfg['verdict_ttl_seconds'] = max(60, min(86400, (int) ($data['verdict_ttl_seconds'] ?? $cfg['verdict_ttl_seconds'])));
                foreach (['dns_name', 'android_hostname', 'android_hostname_alt', 'dns_doh'] as $key) {
                    if (isset($data[$key]) && is_string($data[$key]) && trim($data[$key]) !== '') {
                        $cfg[$key] = mb_substr(trim($data[$key]), 0, 120);
                    }
                }
                foreach (['dns_ipv4', 'dns_ipv6', 'probe_hosts'] as $key) {
                    if (!isset($data[$key]) || !is_array($data[$key])) continue;
                    $list = [];
                    foreach ($data[$key] as $value) {
                        $value = trim((string) $value);
                        if ($value === '') continue;
                        // A probe must be an absolute https URL with a path. A
                        // bare host would be probed as a relative path on OUR
                        // origin, which always succeeds — the guard would then
                        // never fire and nobody would notice.
                        if ($key === 'probe_hosts' && !preg_match('~^https://[a-z0-9.-]+(?::\d+)?/~i', $value)) continue;
                        $list[] = mb_substr($value, 0, 200);
                        if (count($list) >= 8) break;
                    }
                    if ($list) $cfg[$key] = $list;
                }
                // AdsGram is a live rewarded provider in all four apps. Keep
                // its SDK probe even when an older local guard file predates
                // AdsGram, otherwise a working AdsGram ad can be rejected just
                // because two unrelated networks are unreachable.
                $hasAdsgram = false;
                foreach ((array) $cfg['probe_hosts'] as $url) {
                    if (strtolower((string) parse_url((string) $url, PHP_URL_HOST)) === 'sad.adsgram.ai') {
                        $hasAdsgram = true;
                        break;
                    }
                }
                if (!$hasAdsgram) {
                    if (count($cfg['probe_hosts']) >= 8) array_pop($cfg['probe_hosts']);
                    $cfg['probe_hosts'][] = 'https://sad.adsgram.ai/js/sad.min.js';
                }
                if (isset($data['apps']) && is_array($data['apps'])) {
                    foreach (explode(',', WAIZ_ADGUARD_APPS) as $app) {
                        if (array_key_exists($app, $data['apps'])) $cfg['apps'][$app] = !empty($data['apps'][$app]);
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('waizAdGuardConfig: ' . $e->getMessage());
        }
    }
    return $cache = $cfg;
}

/**
 * Write tunables (the dashboard's editor calls this).
 *
 * Temp file + rename, same as the maintenance flag: a half-written file read
 * mid-write would parse as "defaults" and quietly re-arm a guard an operator
 * had just switched off.
 */
function waizAdGuardSet(array $patch): bool
{
    $cfg = waizAdGuardConfig();
    foreach ($patch as $key => $value) {
        if (!array_key_exists($key, $cfg)) continue;
        $cfg[$key] = $value;
    }
    $path = waizAdGuardFile();
    $dir = dirname($path);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) return false;
    $json = json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if ($json === false) return false;
    $tmp = $path . '.tmp';
    if (@file_put_contents($tmp, $json, LOCK_EX) === false) return false;
    if (!@rename($tmp, $path)) return false;
    // Re-read, or the page that just saved would keep serving the old values
    // for the rest of the request and look as though the save did nothing.
    waizAdGuardConfig(true);
    return true;
}

/** Is the guard armed for this app at all? */
function waizAdGuardEnabled(string $app): bool
{
    $cfg = waizAdGuardConfig();
    return !empty($cfg['enabled']) && !empty($cfg['apps'][$app]);
}

/** Use the player's stored country/language to choose the short help copy. */
function waizAdGuardLocaleHint(string $country, string $language = ''): string
{
    $country = strtoupper(trim($country));
    if (in_array($country, ['PH', 'PHILIPPINES'], true)) return 'tl';
    if (in_array($country, ['ID', 'INDONESIA'], true)) return 'id';
    if (in_array($country, ['TH', 'THAILAND'], true)) return 'th';
    $language = strtolower(str_replace('_', '-', trim($language)));
    if (preg_match('/^(id|in)(-|$)/', $language)) return 'id';
    if (preg_match('/^th(-|$)/', $language)) return 'th';
    if (preg_match('/^(tl|fil)(-|$)/', $language)) return 'tl';
    return 'en';
}

/** The recommended-DNS copy, in one place so all four apps say the same thing. */
function waizAdGuardRecommendation(): array
{
    $cfg = waizAdGuardConfig();
    return [
        'name' => (string) $cfg['dns_name'],
        'android_hostname' => (string) ($cfg['android_hostname'] ?? 'dns.google'),
        'android_alt' => (string) ($cfg['android_hostname_alt'] ?? 'one.one.one.one'),
        'ipv4' => array_values((array) $cfg['dns_ipv4']),
        'ipv6' => array_values((array) $cfg['dns_ipv6']),
        'doh'  => (string) $cfg['dns_doh'],
    ];
}

/**
 * Score one client report.
 *
 * Returns ['blocked','signals','threshold','reason'].
 *
 * A positive verdict needs the first-party control to answer, at least two
 * actual ad SDK hosts to actively refuse, and no working SDK among Monetag,
 * RichAds, and AdsGram. Timeouts, cosmetic bait, and browser identity alone
 * cannot block earning. A valid ad from any supported provider is enough to
 * keep rewards available; the reward endpoint separately verifies completion.
 */
function waizAdGuardDecide(array $report, ?array $cfg = null, string $app = ''): array
{
    $cfg = $cfg ?? waizAdGuardConfig();
    $threshold = max(2, (int) $cfg['min_signals']);

    $control = strtolower(trim((string) ($report['control'] ?? '')));
    if ($control !== 'ok') {
        return ['blocked' => false, 'signals' => 0, 'threshold' => $threshold, 'reason' => 'control_unreachable'];
    }

    $refused = 0;
    $timedOut = 0;
    $refusedProviders = [];
    $refusedHosts = [];
    $providerReachable = false;
    $providerHosts = ['libtl.com', 'richinfo.co', 'sad.adsgram.ai'];
    foreach ((array) ($report['probes'] ?? []) as $index => $probe) {
        $result = strtolower(trim((string) (is_array($probe) ? ($probe['result'] ?? '') : $probe)));
        if ($result === 'blocked') $refused++;
        elseif ($result === 'timeout') $timedOut++;
        $id = is_array($probe) ? (string) ($probe['id'] ?? '') : '';
        if (!preg_match('/^ad([0-9]{1,2})$/D', $id, $m)) $m = [(string) $index, (string) $index];
        $url = (string) (($cfg['probe_hosts'][(int) $m[1]] ?? ''));
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($result === 'blocked' && $host !== '') $refusedHosts[$host] = true;
        foreach ($providerHosts as $providerHost) {
            if ($host === $providerHost || substr($host, -strlen('.' . $providerHost)) === '.' . $providerHost) {
                if ($result === 'ok') $providerReachable = true;
                elseif ($result === 'blocked') $refusedProviders[$providerHost] = true;
                break;
            }
        }
    }

    // Count distinct provider domains. A duplicated probe URL must not turn one
    // failing provider into two independent signals.
    $providerRefused = count($refusedProviders);
    $signals = $providerRefused;
    $blocked = !$providerReachable && $providerRefused >= max(2, $threshold);
    if (!$blocked && $app !== '' && !empty($cfg['strict_apps'][$app]) && count($refusedHosts) >= max(2, $threshold)) {
        return ['blocked' => true, 'signals' => count($refusedHosts), 'threshold' => $threshold, 'reason' => 'strict_hosts_refused=' . count($refusedHosts)];
    }
    return [
        'blocked'   => $blocked,
        'signals'   => $signals,
        'threshold' => $threshold,
        'reason'    => $blocked ? ('provider_refused=' . $providerRefused) : ($providerReachable ? 'provider_reachable' : 'below_threshold'),
    ];
}

/* ---------------------------------------------------------------------------
 *  VERDICT STORE
 * ------------------------------------------------------------------------ */

/** Everything currently in the identity-keyed file store. */
function waizAdGuardStoreAll(): array
{
    $path = waizAdGuardStoreFile();
    if (!is_file($path)) return [];
    try {
        $raw = @file_get_contents($path);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($data) ? $data : [];
    } catch (Throwable $e) {
        return [];
    }
}

function waizAdGuardStoreKey(string $app, string $identity): string
{
    return $app . '|' . substr(hash('sha256', $identity), 0, 32);
}

/**
 * Remember one verdict against an identity (PaldEarn's uid, Tracearn's uid).
 *
 * Pruned on every write — entries past the TTL are dropped and the file is
 * capped — so an app with no session can still have a server-side verdict
 * without this growing without bound.
 */
function waizAdGuardStoreWrite(string $key, array $verdict): bool
{
    $cfg = waizAdGuardConfig();
    $ttl = (int) $cfg['verdict_ttl_seconds'];
    $all = waizAdGuardStoreAll();
    $all[$key] = $verdict;
    $now = time();
    foreach ($all as $storedKey => $row) {
        if (!is_array($row) || ($now - (int) ($row['at'] ?? 0)) > $ttl) unset($all[$storedKey]);
    }
    if (count($all) > 5000) $all = array_slice($all, -5000, null, true);
    $path = waizAdGuardStoreFile();
    $dir = dirname($path);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) return false;
    $json = json_encode($all, JSON_UNESCAPED_SLASHES);
    if ($json === false) return false;
    $tmp = $path . '.tmp';
    if (@file_put_contents($tmp, $json, LOCK_EX) === false) return false;
    return @rename($tmp, $path);
}

/**
 * Record a client report and return the flags the client needs.
 *
 * $identity is the app's own stable id for the player (PaldEarn/Tracearn user
 * id). Leave it blank in a session app.
 */
function waizAdGuardRecordVerdict(string $app, array $report, string $identity = ''): array
{
    $cfg = waizAdGuardConfig();
    $decision = waizAdGuardDecide($report, $cfg, $app);
    $verdict = [
        'version' => 2,
        'blocked' => $decision['blocked'] && waizAdGuardEnabled($app),
        'signals' => (int) $decision['signals'],
        'reason'  => (string) $decision['reason'],
        'at'      => time(),
    ];
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['waiz_adguard'][$app] = $verdict;
    }
    if ($identity !== '') {
        waizAdGuardStoreWrite(waizAdGuardStoreKey($app, $identity), $verdict);
    }
    return [
        'blocked'         => $verdict['blocked'],
        'signals'         => $verdict['signals'],
        'threshold'       => (int) $decision['threshold'],
        'recheck_seconds' => (int) $cfg['recheck_seconds'],
        'dns'             => waizAdGuardRecommendation(),
    ];
}

/** The remembered verdict, or null when nothing was recorded (or it aged out). */
function waizAdGuardVerdict(string $app, string $identity = ''): ?array
{
    $cfg = waizAdGuardConfig();
    $ttl = (int) $cfg['verdict_ttl_seconds'];
    $now = time();

    if (session_status() === PHP_SESSION_ACTIVE) {
        $row = $_SESSION['waiz_adguard'][$app] ?? null;
        if (is_array($row) && (int) ($row['version'] ?? 0) >= 2 && ($now - (int) ($row['at'] ?? 0)) <= $ttl) return $row;
    }
    if ($identity !== '') {
        $row = waizAdGuardStoreAll()[waizAdGuardStoreKey($app, $identity)] ?? null;
        if (is_array($row) && (int) ($row['version'] ?? 0) >= 2 && ($now - (int) ($row['at'] ?? 0)) <= $ttl) return $row;
    }
    return null;
}

/**
 * The one question an earning endpoint asks.
 *
 * Admins and demo sessions are never gated — whoever is checking the app has
 * to be able to use it — and neither is a player we have never heard a report
 * from, which is the fail-open rule stated once more where it is enforced.
 */
function waizAdGuardBlocked(string $app, string $identity = '', bool $isAdmin = false): bool
{
    if ($isAdmin) return false;
    if (!waizAdGuardEnabled($app)) return false;
    $row = waizAdGuardVerdict($app, $identity);
    return is_array($row) && !empty($row['blocked']);
}

/** Forget a verdict (a clean re-check, a sign-out, an operator override). */
function waizAdGuardClear(string $app, string $identity = ''): void
{
    if (session_status() === PHP_SESSION_ACTIVE) unset($_SESSION['waiz_adguard'][$app]);
    if ($identity !== '') {
        waizAdGuardStoreWrite(waizAdGuardStoreKey($app, $identity),
            ['blocked' => false, 'signals' => 0, 'reason' => 'cleared', 'at' => time()]);
    }
}

/**
 * Everything the browser module needs, ready to be JSON-encoded into the page
 * or fetched from the app's own API.
 *
 * $controlUrl MUST be on the app's own origin. It is the whole safety rail:
 * without a control that succeeds, nothing is ever called blocked.
 */
function waizAdGuardClientConfig(string $app, string $endpoint, string $controlUrl, bool $isAdmin = false): array
{
    $cfg = waizAdGuardConfig();
    $probes = [];
    foreach (array_values((array) $cfg['probe_hosts']) as $index => $url) {
        $probes[] = ['id' => 'ad' . $index, 'url' => (string) $url];
    }
    return [
        'app'             => $app,
        'enabled'         => waizAdGuardEnabled($app) && !$isAdmin,
        'bypass'          => $isAdmin,
        'endpoint'        => $endpoint,
        'control'         => $controlUrl,
        'probes'          => $probes,
        'threshold'       => (int) $cfg['min_signals'],
        'timeout_ms'      => (int) $cfg['probe_timeout_ms'],
        'recheck_seconds' => (int) $cfg['recheck_seconds'],
        'dns'             => waizAdGuardRecommendation(),
    ];
}

/**
 * The player-facing copy, assembled once so all four apps word it identically.
 * Whole sentences on purpose: an app that translates these translates them
 * whole, never by gluing fragments together.
 */
function waizAdGuardMessage(string $appName = 'this app'): array
{
    $dns = waizAdGuardRecommendation();
    return [
        'title'   => 'Ad providers could not be reached',
        'body'    => 'At least two supported ad providers could not be reached from this connection, so ' . $appName . ' cannot confirm reward ads yet.',
        'fix'     => 'Check your connection and any DNS or VPN filters, then retry. If those settings are already correct, close Telegram fully and open ' . $appName . ' again.',
        'restart' => 'Close Telegram completely from your recent apps, then open ' . $appName . ' again.',
        'dns'     => $dns,
    ];
}

/* ---------------------------------------------------------------------------
 *  THE CLIENT MODULE
 *
 *  Served from here rather than shipped four times. Each app includes:
 *      <script src="/shared/adblock-guard.php?js=1" defer></script>
 *  and hands it a config object (window.__waizAdGuard, or WaizAdGuard.start()).
 * ------------------------------------------------------------------------ */

function waizAdGuardJs(): string
{
    return <<<'JS'
/* waiz-adblock-guard — shared by Learnify, Hearnify, PaldEarn and Tracearn.
 *
 * The browser only OBSERVES. It probes our real ad hosts plus a control on our
 * own origin, posts what it saw, and does whatever the server answers. The
 * server owns the threshold and the verdict, so a patched client cannot talk
 * its way out of a block and a nervous client cannot lock anyone out either.
 *
 * Self-healing: the re-check keeps running while the block is up, so a player
 * who changes DNS and comes back is released without clearing anything. */
(function (global) {
  'use strict';
  if (global.WaizAdGuard) return;

  var cfg = null, timer = null, running = false, blocked = false;

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
    });
  }

  /* Resolves 'ok', 'blocked' (actively refused / DNS-failed) or 'timeout'.
     no-cors so an ad script is never re-executed by the probe itself, and a
     cache-buster so the answer is the CURRENT network state, not a stale one. */
  function probe(url, timeoutMs) {
    return new Promise(function (resolve) {
      var settled = false, timedOut = false;
      var ctrl = ('AbortController' in global) ? new AbortController() : null;
      var t = setTimeout(function () {
        timedOut = true;
        if (ctrl) { try { ctrl.abort(); } catch (e) {} }
        if (!settled) { settled = true; resolve('timeout'); }
      }, timeoutMs || 7000);
      var sep = url.indexOf('?') === -1 ? '?' : '&';
      var opts = { method: 'GET', mode: 'no-cors', cache: 'no-store', credentials: 'omit' };
      if (ctrl) opts.signal = ctrl.signal;
      try {
        fetch(url + sep + '_wg=' + Date.now(), opts).then(function () {
          if (settled) return; settled = true; clearTimeout(t); resolve('ok');
        })['catch'](function (err) {
          if (settled) return; settled = true; clearTimeout(t);
          resolve((timedOut || (err && err.name === 'AbortError')) ? 'timeout' : 'blocked');
        });
      } catch (e) { if (!settled) { settled = true; clearTimeout(t); resolve('blocked'); } }
    });
  }

  /* A cosmetic filter hides elements whose class or id looks like an ad. The
     bait is removed immediately either way, so it never affects layout. */
  function baitHidden() {
    try {
      if (!document.body) return false;
      var el = document.createElement('div');
      el.className = 'adsbox ad-banner pub_300x250 text-ad';
      el.setAttribute('id', 'AdContainer');
      el.style.cssText = 'position:absolute;left:-9999px;top:-9999px;width:300px;height:250px;';
      document.body.appendChild(el);
      var cs = getComputedStyle(el);
      var hidden = el.offsetParent === null || el.offsetHeight === 0 || el.clientHeight === 0 ||
                   cs.display === 'none' || cs.visibility === 'hidden';
      el.parentNode.removeChild(el);
      return !!hidden;
    } catch (e) { return false; }
  }

  function isBrave() {
    try {
      if (navigator.brave && typeof navigator.brave.isBrave === 'function') {
        return navigator.brave.isBrave().then(function (v) { return !!v; }, function () { return false; });
      }
    } catch (e) {}
    return Promise.resolve(false);
  }

  function report(body) {
    return fetch(cfg.endpoint, {
      method: 'POST',
      headers: Object.assign({ 'Content-Type': 'application/json' }, typeof cfg.headers === 'function' ? cfg.headers() : {}),
      credentials: 'same-origin',
      cache: 'no-store',
      body: JSON.stringify(body)
    }).then(function (r) { return r.json(); })['catch'](function () { return null; });
  }

  function emit(state, data) {
    try { global.dispatchEvent(new CustomEvent('waiz-adguard', { detail: { state: state, data: data || {} } })); } catch (e) {}
  }

  function localeKey() {
    var tg = global.Telegram && global.Telegram.WebApp && global.Telegram.WebApp.initDataUnsafe;
    var hints = [cfg && cfg.locale_hint, tg && tg.user && tg.user.language_code, document.documentElement && document.documentElement.lang,
      navigator.language, (navigator.languages || [])[0]].filter(Boolean).map(function (x) { return String(x).toLowerCase(); });
    for (var i = 0; i < hints.length; i++) {
      if (/^(id|in)(-|$)/.test(hints[i])) return 'id';
      if (/^th(-|$)/.test(hints[i])) return 'th';
      if (/^(tl|fil)(-|$)|-ph$/.test(hints[i])) return 'tl';
    }
    return 'en';
  }

  /* Ad connection help — the one lock screen every app shows. An app that listens for the event
     and renders its own screen calls WaizAdGuard.claimUi() first and this never appears, but an app that has not wired
     a screen still stops dead. One screen, no scrolling on a 360×640 phone: device tabs, four illustrated steps with the
     exact setting to type (copyable), and a live check that runs again the moment the player comes back from Settings. */
  var APP_NAMES = { learnify: 'Learnify', hearnify: 'Hearnify', paldearn: 'PaldEarn', tracearn: 'Tracearn' };
  var WORDS = {
    en: { title: 'Check ad connection', sub: 'Two supported ad providers could not be reached from this connection, so {app} cannot confirm rewards yet.',
      android: 'Android', ios: 'iPhone', copy: 'Copy', copied: 'Copied', or: 'or',
      a1: 'Open your phone <b>Settings</b>', a2: 'Search for <b>Private DNS</b>', a3: 'Tap <b>Private DNS provider hostname</b>, type this, then <b>Save</b>:',
      a3b: 'Or choose <b>Off</b> / <b>Automatic</b>.', a4: 'Turn off any ad-blocking VPN app, close Telegram completely, then open {app} again.',
      i1: 'Open <b>Settings → General → VPN &amp; Device Management</b>', i2: 'Turn off or delete any <b>VPN</b> or <b>DNS</b> profile that blocks ads (AdGuard, NextDNS, 1Blocker…)',
      i3: '<b>Settings → Wi-Fi → ⓘ → Configure DNS → Automatic</b>', i4: 'Close Telegram completely, then open {app} again.',
      check: 'I fixed it — Check again', checking: 'Checking…', auto: 'Checks again by itself every {s} s and when you come back.', last: 'Last check {t} ago.',
      ok: 'All set — ads are working again.', still: 'Still blocked. Finish the steps, then restart Telegram.' },
    tl: { title: 'Suriin ang koneksyon sa ad', sub: 'Hindi maabot ang dalawang supported ad provider mula sa koneksiyong ito, kaya hindi pa makumpirma ng {app} ang rewards.',
      android: 'Android', ios: 'iPhone', copy: 'Kopyahin', copied: 'Nakopya', or: 'o',
      a1: 'Buksan ang <b>Settings</b> ng phone', a2: 'I-search ang <b>Private DNS</b>', a3: 'Piliin ang <b>Private DNS provider hostname</b>, i-type ito, saka <b>Save</b>:',
      a3b: 'O piliin ang <b>Off</b> / <b>Automatic</b>.', a4: 'I-off ang VPN app na pang-block ng ads, isara nang buo ang Telegram, saka buksan ulit ang {app}.',
      i1: 'Buksan ang <b>Settings → General → VPN &amp; Device Management</b>', i2: 'I-off o i-delete ang <b>VPN</b> o <b>DNS</b> profile na pang-block ng ads (AdGuard, NextDNS, 1Blocker…)',
      i3: '<b>Settings → Wi-Fi → ⓘ → Configure DNS → Automatic</b>', i4: 'Isara nang buo ang Telegram, saka buksan ulit ang {app}.',
      check: 'Naayos ko na — Suriin ulit', checking: 'Sinusuri…', auto: 'Kusang sinusuri ulit bawat {s} s at pagbalik mo.', last: 'Huling suri {t} ang nakalipas.',
      ok: 'Ayos na — gumagana na ulit ang ads.', still: 'Naka-block pa rin. Tapusin ang mga hakbang, saka i-restart ang Telegram.' },
    id: { title: 'Periksa koneksi iklan', sub: 'Dua penyedia iklan yang didukung tidak dapat dijangkau dari koneksi ini, jadi {app} belum dapat mengonfirmasi hadiah.',
      android: 'Android', ios: 'iPhone', copy: 'Salin', copied: 'Tersalin', or: 'atau',
      a1: 'Buka <b>Setelan</b> ponsel', a2: 'Cari <b>DNS Pribadi</b>', a3: 'Pilih <b>Nama host penyedia DNS pribadi</b>, ketik ini, lalu <b>Simpan</b>:',
      a3b: 'Atau pilih <b>Nonaktif</b> / <b>Otomatis</b>.', a4: 'Matikan aplikasi VPN pemblokir iklan, tutup Telegram sepenuhnya, lalu buka {app} lagi.',
      i1: 'Buka <b>Pengaturan → Umum → VPN &amp; Manajemen Perangkat</b>', i2: 'Matikan atau hapus profil <b>VPN</b> atau <b>DNS</b> yang memblokir iklan (AdGuard, NextDNS, 1Blocker…)',
      i3: '<b>Pengaturan → Wi-Fi → ⓘ → Konfigurasi DNS → Otomatis</b>', i4: 'Tutup Telegram sepenuhnya, lalu buka {app} lagi.',
      check: 'Sudah — Periksa lagi', checking: 'Memeriksa…', auto: 'Diperiksa otomatis setiap {s} dtk dan saat kamu kembali.', last: 'Pemeriksaan terakhir {t} lalu.',
      ok: 'Beres — iklan berjalan lagi.', still: 'Masih diblokir. Selesaikan langkahnya, lalu mulai ulang Telegram.' },
    th: { title: 'ตรวจสอบการเชื่อมต่อโฆษณา', sub: 'ไม่สามารถเชื่อมต่อผู้ให้บริการโฆษณาที่รองรับสองรายจากการเชื่อมต่อนี้ จึงยังยืนยันรางวัลใน {app} ไม่ได้',
      android: 'Android', ios: 'iPhone', copy: 'คัดลอก', copied: 'คัดลอกแล้ว', or: 'หรือ',
      a1: 'เปิด <b>การตั้งค่า</b> ของโทรศัพท์', a2: 'ค้นหา <b>Private DNS</b>', a3: 'แตะ <b>ชื่อโฮสต์ผู้ให้บริการ DNS ส่วนตัว</b> พิมพ์ค่านี้ แล้ว <b>บันทึก</b>:',
      a3b: 'หรือเลือก <b>ปิด</b> / <b>อัตโนมัติ</b>', a4: 'ปิดแอป VPN ที่บล็อกโฆษณา ปิด Telegram ให้สนิท แล้วเปิด {app} อีกครั้ง',
      i1: 'เปิด <b>การตั้งค่า → ทั่วไป → VPN และการจัดการอุปกรณ์</b>', i2: 'ปิดหรือลบโปรไฟล์ <b>VPN</b> หรือ <b>DNS</b> ที่บล็อกโฆษณา (AdGuard, NextDNS, 1Blocker…)',
      i3: '<b>การตั้งค่า → Wi-Fi → ⓘ → กำหนดค่า DNS → อัตโนมัติ</b>', i4: 'ปิด Telegram ให้สนิท แล้วเปิด {app} อีกครั้ง',
      check: 'แก้แล้ว — ตรวจอีกครั้ง', checking: 'กำลังตรวจสอบ…', auto: 'ตรวจซ้ำเองทุก {s} วินาที และเมื่อคุณกลับมา', last: 'ตรวจล่าสุด {t} ที่แล้ว',
      ok: 'เรียบร้อย — โฆษณาทำงานแล้ว', still: 'ยังถูกบล็อกอยู่ ทำตามขั้นตอนให้ครบ แล้วรีสตาร์ท Telegram' }
  };
  var ICON = {
    shield: '<path d="M12 3l7.5 3.2v5.1c0 4.4-3 8.4-7.5 9.7-4.5-1.3-7.5-5.3-7.5-9.7V6.2z"/><path d="M9.2 9.2l5.6 5.6M14.8 9.2l-5.6 5.6"/>',
    gear: '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
    search: '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/>',
    dns: '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3z"/>',
    vpn: '<rect x="4.5" y="10.5" width="15" height="10" rx="2.5"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/><path d="m4 4 16 16"/>',
    wifi: '<path d="M2.5 9a15 15 0 0 1 19 0M5.5 12.5a10 10 0 0 1 13 0M8.5 16a5 5 0 0 1 7 0"/><circle cx="12" cy="19.5" r="1"/>',
    restart: '<path d="M20 11a8 8 0 1 0-2.3 5.7"/><path d="M20 5v6h-6"/>'
  };
  function svg(name) { return '<svg viewBox="0 0 24 24" aria-hidden="true">' + (ICON[name] || '') + '</svg>'; }
  var lastCheck = 0, lockNode = null, lockPaint = null, lockMsg = '';
  function copyText(text) {
    try { if (navigator.clipboard && global.isSecureContext) return navigator.clipboard.writeText(text).then(function () { return true; }, function () { return legacyCopy(text); }); } catch (e) {}
    return Promise.resolve(legacyCopy(text));
  }
  function legacyCopy(text) {
    try { var ta = document.createElement('textarea'); ta.value = text; ta.setAttribute('readonly', ''); ta.style.cssText = 'position:fixed;opacity:0;left:-99px';
      document.body.appendChild(ta); ta.select(); var ok = document.execCommand('copy'); ta.remove(); return !!ok; } catch (e) { return false; }
  }
  var LOCK_CSS = '#waizAdGuardLock{position:fixed;inset:0;z-index:2147483646;display:grid;place-items:center;padding:12px;background:rgba(5,8,14,.97);color:#e9eef8;font:14px/1.4 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;-webkit-text-size-adjust:100%}' +
    '#waizAdGuardLock[hidden]{display:none}#waizAdGuardLock *{box-sizing:border-box}' +
    '#waizAdGuardLock .ag-card{width:min(100%,420px);max-height:calc(100dvh - 24px);overflow:auto;padding:16px 16px 14px;border:1px solid #273447;border-radius:20px;background:linear-gradient(180deg,#121b28,#0e151f);box-shadow:0 24px 80px rgba(0,0,0,.6)}' +
    '#waizAdGuardLock .ag-head{display:flex;gap:12px;align-items:center}' +
    '#waizAdGuardLock .ag-mark{flex:none;display:grid;place-items:center;width:44px;height:44px;border-radius:14px;background:rgba(255,107,122,.14);color:#ff8794}' +
    '#waizAdGuardLock svg{width:22px;height:22px;fill:none;stroke:currentColor;stroke-width:1.9;stroke-linecap:round;stroke-linejoin:round}' +
    '#waizAdGuardLock h2{margin:0;font-size:19px;line-height:1.2;letter-spacing:-.01em}' +
    '#waizAdGuardLock .ag-sub{margin:10px 0 12px;color:#aab7c7;font-size:12.5px;line-height:1.45}' +
    '#waizAdGuardLock .ag-tabs{display:flex;gap:3px;padding:3px;border-radius:12px;background:#0a1018;border:1px solid #1f2b3a}' +
    '#waizAdGuardLock .ag-tabs button{flex:1;min-height:36px;border:0;border-radius:9px;background:transparent;color:#9fb0c3;font-family:inherit;font-weight:700;font-size:13px;line-height:1;cursor:pointer}' +
    '#waizAdGuardLock .ag-tabs button[aria-selected="true"]{background:#5fe0c0;color:#062018}' +
    '#waizAdGuardLock ol{list-style:none;margin:12px 0 0;padding:0;display:grid;gap:8px}' +
    '#waizAdGuardLock li{display:grid;grid-template-columns:34px 1fr;gap:10px;align-items:start}' +
    '#waizAdGuardLock .ag-ic{position:relative;display:grid;place-items:center;width:34px;height:34px;border-radius:11px;background:#18263a;color:#7fd8ff}' +
    '#waizAdGuardLock .ag-ic svg{width:18px;height:18px}' +
    '#waizAdGuardLock .ag-ic i{position:absolute;right:-5px;top:-5px;min-width:17px;height:17px;padding:0 4px;border-radius:9px;background:#5fe0c0;color:#062018;font-family:inherit;font-weight:800;font-size:10.5px;line-height:17px;font-style:normal;text-align:center}' +
    '#waizAdGuardLock .ag-tx{padding-top:7px;font-size:13px;line-height:1.4;color:#dbe4f0}' +
    '#waizAdGuardLock .ag-tx b{color:#fff;font-weight:700}' +
    '#waizAdGuardLock .ag-row{display:flex;align-items:center;gap:8px;margin-top:7px;padding:6px 6px 6px 11px;border-radius:11px;background:#0a1119;border:1px solid #23344a}' +
    '#waizAdGuardLock .ag-row small{display:block;color:#7f90a5;font-size:10.5px;line-height:1.2}' +
    '#waizAdGuardLock .ag-row code{display:block;color:#7ff0d3;font:700 14.5px/1.3 ui-monospace,Menlo,Consolas,monospace}' +
    '#waizAdGuardLock .ag-row div{flex:1;min-width:0}' +
    '#waizAdGuardLock .ag-row button{flex:none;min-height:32px;padding:0 12px;border:1px solid #35506c;border-radius:9px;background:#12202f;color:#cfe3f5;font-family:inherit;font-weight:700;font-size:12px;line-height:1;cursor:pointer}' +
    '#waizAdGuardLock .ag-alt{margin-top:5px;font-size:12px;color:#9fb0c3}' +
    '#waizAdGuardLock .ag-alt code{color:#cfe3f5;font:700 12.5px ui-monospace,Menlo,Consolas,monospace}' +
    '#waizAdGuardLock .ag-check{width:100%;min-height:46px;margin-top:14px;border:0;border-radius:13px;background:#5fe0c0;color:#062018;font-family:inherit;font-weight:800;font-size:14.5px;line-height:1;cursor:pointer}' +
    '#waizAdGuardLock .ag-check:disabled{opacity:.7;cursor:default}' +
    '#waizAdGuardLock .ag-live{display:flex;align-items:center;justify-content:center;gap:7px;margin:9px 0 0;color:#8796a9;font-size:11.5px;text-align:center}' +
    '#waizAdGuardLock .ag-live i{flex:none;width:7px;height:7px;border-radius:50%;background:#5fe0c0;box-shadow:0 0 0 0 rgba(95,224,192,.6);animation:ag-pulse 1.6s infinite}' +
    '#waizAdGuardLock .ag-live.bad{color:#ffb3bb}#waizAdGuardLock .ag-live.bad i{background:#ff8794;animation:none}#waizAdGuardLock .ag-live.ok{color:#7ff0d3}' +
    '@keyframes ag-pulse{70%{box-shadow:0 0 0 7px rgba(95,224,192,0)}100%{box-shadow:0 0 0 0 rgba(95,224,192,0)}}' +
    '@media (max-height:620px){#waizAdGuardLock .ag-card{padding:12px}#waizAdGuardLock .ag-sub{margin:7px 0 9px}#waizAdGuardLock ol{gap:6px;margin-top:9px}#waizAdGuardLock .ag-check{min-height:42px;margin-top:10px}#waizAdGuardLock .ag-mark{width:38px;height:38px}}' +
    '@media (prefers-reduced-motion:reduce){#waizAdGuardLock .ag-live i{animation:none}}';

  function lock(info) {
    if (!cfg || cfg.uiClaimed || !document.body) return;
    var dns = (info && info.dns) || (cfg && cfg.dns) || {};
    var lang = localeKey(), w = WORDS[lang] || WORDS.en, app = APP_NAMES[cfg.app] || 'this app';
    var os = /android/i.test(navigator.userAgent || '') ? 'android' : (/iphone|ipad|ipod/i.test(navigator.userAgent || '') ? 'ios' : 'android');
    var host = dns.android_hostname || 'dns.google', alt = dns.android_alt || 'one.one.one.one';
    if (!lockNode || !document.body.contains(lockNode)) {
      lockNode = document.getElementById('waizAdGuardLock');
      if (!lockNode) {
        lockNode = document.createElement('div'); lockNode.id = 'waizAdGuardLock';
        lockNode.setAttribute('role', 'alertdialog'); lockNode.setAttribute('aria-modal', 'true'); lockNode.setAttribute('aria-labelledby', 'ag-title');
        var st = document.createElement('style'); st.textContent = LOCK_CSS; document.head.appendChild(st);
        document.body.appendChild(lockNode);
      }
    }
    var fill = function (s) { return String(s).split('{app}').join(esc(app)); };
    var row = function (value, label) {
      return '<div class="ag-row"><div><small>' + esc(label) + '</small><code>' + esc(value) + '</code></div><button type="button" data-copy="' + esc(value) + '">' + esc(w.copy) + '</button></div>';
    };
    lockPaint = function () {
      var android = os === 'android';
      var steps = android
        ? [['gear', w.a1], ['search', w.a2], ['dns', w.a3 + row(host, 'Private DNS') + '<div class="ag-alt">' + esc(w.or) + ' <code>' + esc(alt) + '</code> · ' + w.a3b + '</div>'], ['restart', fill(w.a4)]]
        : [['gear', w.i1], ['vpn', w.i2], ['wifi', w.i3], ['restart', fill(w.i4)]];
      lockNode.innerHTML = '<section class="ag-card"><div class="ag-head"><span class="ag-mark">' + svg('shield') + '</span><h2 id="ag-title" tabindex="-1">' + esc(w.title) + '</h2></div>' +
        '<p class="ag-sub">' + fill(esc(w.sub)) + '</p>' +
        '<div class="ag-tabs" role="tablist" aria-label="Device"><button type="button" role="tab" data-os="android" aria-selected="' + android + '">' + esc(w.android) + '</button>' +
        '<button type="button" role="tab" data-os="ios" aria-selected="' + !android + '">' + esc(w.ios) + '</button></div>' +
        '<ol>' + steps.map(function (s, i) { return '<li><span class="ag-ic">' + svg(s[0]) + '<i>' + (i + 1) + '</i></span><div class="ag-tx">' + s[1] + '</div></li>'; }).join('') + '</ol>' +
        '<button type="button" class="ag-check" data-check>' + esc(w.check) + '</button><p class="ag-live" data-live role="status" aria-live="polite"><i></i><span></span></p></section>';
      lockNode.querySelectorAll('[data-os]').forEach(function (b) { b.addEventListener('click', function () { os = b.getAttribute('data-os'); lockPaint(); }); });
      lockNode.querySelectorAll('[data-copy]').forEach(function (b) {
        b.addEventListener('click', function () { copyText(b.getAttribute('data-copy')).then(function (ok) { if (ok) { b.textContent = w.copied; setTimeout(function () { if (b.isConnected) b.textContent = w.copy; }, 1600); } }); });
      });
      var check = lockNode.querySelector('[data-check]');
      check.addEventListener('click', function () {
        check.disabled = true; check.textContent = w.checking; live('checking');
        Promise.resolve(cycle(true)).then(function () {
          if (check.isConnected) { check.disabled = false; check.textContent = w.check; }
          if (blocked) live('still');
        });
      });
      live(lockMsg || 'auto');
    };
    lockPaint();
    lockNode.hidden = false;
    try { var t = lockNode.querySelector('#ag-title'); if (t) t.focus({ preventScroll: true }); } catch (e) {}
  }
  /** The live line under the button: auto-check cadence, last check, "checking…", "still blocked". */
  function live(kind) {
    if (!lockNode || lockNode.hidden && kind !== 'checking') return;
    var line = lockNode.querySelector('[data-live]'); if (!line) return;
    var w = WORDS[localeKey()] || WORDS.en, span = line.querySelector('span');
    lockMsg = kind === 'checking' ? lockMsg : kind;
    line.className = 'ag-live' + (kind === 'still' ? ' bad' : kind === 'ok' ? ' ok' : '');
    if (kind === 'checking') span.textContent = w.checking;
    else if (kind === 'still') span.textContent = w.still;
    else if (kind === 'ok') span.textContent = w.ok;
    else {
      var ago = lastCheck ? Math.max(0, Math.round((Date.now() - lastCheck) / 1000)) : 0;
      span.textContent = w.auto.replace('{s}', String(FAST_SECONDS)) + (lastCheck ? ' ' + w.last.replace('{t}', ago + ' s') : '');
    }
  }
  var FAST_SECONDS = 15;
  // Keep the "last check … ago" line honest while the screen is open.
  setInterval(function () { if (lockNode && !lockNode.hidden && (lockMsg === 'auto' || !lockMsg)) live('auto'); }, 5000);

  function unlock() { var n = document.getElementById('waizAdGuardLock'); if (n) n.hidden = true; lockMsg = ''; }

  function schedule(fast) {
    if (!cfg) return;
    var every = fast ? FAST_SECONDS : Math.max(15, cfg.recheck_seconds || 60);
    if (timer && timer.every === every) return;
    if (timer) clearInterval(timer.id);
    timer = { id: setInterval(function () { cycle(false); }, every * 1000), every: every };
  }

  function cycle(force) {
    if (!cfg || !cfg.enabled || running) return Promise.resolve();
    running = true;
    var probes = (cfg.probes || []).map(function (p) {
      return probe(p.url, cfg.timeout_ms).then(function (r) { return { id: p.id, result: r }; });
    });
    return Promise.all([probe(cfg.control, cfg.timeout_ms), Promise.all(probes), isBrave()])
      .then(function (out) {
        return report({ control: out[0], probes: out[1], bait: baitHidden(), brave: out[2] });
      })
      .then(function (res) {
        running = false; lastCheck = Date.now();
        var data = (res && (res.data || res)) || null;
        if (!data || typeof data.blocked === 'undefined') { if (force && blocked) live('still'); return; }
        if (data.blocked) {
          blocked = true;
          global.__waizAdGuardBlocked = true;
          emit('blocked', data);
          lock(data.message || data);
          if (force) live('still'); else live('auto');
          schedule(true);
        } else if (blocked) {
          blocked = false;
          global.__waizAdGuardBlocked = false;
          live('ok');
          emit('cleared', data);
          setTimeout(unlock, 900);
          schedule(false);
        } else {
          global.__waizAdGuardBlocked = false;
          emit('clean', data);
        }
      })['catch'](function () { running = false; });
  }

  // Coming back from phone Settings (or another app) is exactly when the player has just changed their DNS: check now.
  var lastWake = 0;
  function wake() {
    if (!cfg || !cfg.enabled || document.hidden) return;
    if (Date.now() - lastWake < 3000) return;
    lastWake = Date.now();
    if (blocked || Date.now() - lastCheck > 20000) { if (blocked) live('checking'); cycle(blocked); }
  }
  document.addEventListener('visibilitychange', wake);
  global.addEventListener('focus', wake);

  global.WaizAdGuard = {
    start: function (config) {
      cfg = config || global.__waizAdGuard || null;
      if (!cfg || !cfg.enabled || !cfg.endpoint || !cfg.control) return;
      cycle(false);
      schedule(false);
    },
    check: function () { return cycle(true); },
    claimUi: function () { if (cfg) cfg.uiClaimed = true; unlock(); },
    isBlocked: function () { return blocked; },
    // Lets an app show the same screen from its own flow (e.g. a server "ads blocked" answer).
    showHelp: function (info) { if (cfg) { cfg.uiClaimed = false; lock(info || {}); } }
  };

  if (global.__waizAdGuard && global.__waizAdGuard.autostart !== false) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', function () { global.WaizAdGuard.start(global.__waizAdGuard); });
    } else {
      global.WaizAdGuard.start(global.__waizAdGuard);
    }
  }
})(window);
JS;
}

/** Serve the module as JavaScript. Used by the `?js=1` entry point below. */
function waizAdGuardServeJs(): never
{
    header('Content-Type: application/javascript; charset=utf-8');
    header('Cache-Control: public, max-age=600');
    echo waizAdGuardJs();
    exit;
}

// Direct hit: /shared/adblock-guard.php?js=1 is the one URL every app includes.
// Guarded on SCRIPT_FILENAME so `require`ing this file for its PHP API can
// never emit JavaScript into an app's own response.
if (isset($_GET['js']) && realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === realpath(__FILE__)) {
    waizAdGuardServeJs();
}
