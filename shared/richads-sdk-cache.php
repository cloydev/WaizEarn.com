<?php
declare(strict_types=1);

/* ── RichAds SDK, served from our own domain (2026-10-03) ─────────────────────
   richinfo.co serves tg-ob.js (690 KB) slowly and, at times, CUT OFF: on
   2026-10-03 three downloads in four came back "200 OK" with 114–179 KB of the
   file after 16–21 s. A truncated script never defines TelegramAdsController,
   so on that phone RichAds never starts — no impression, ever, that session.

   We keep a VERIFIED copy at shared/vendor/tg-ob.js:
     - downloaded in the background (shared/richads-sdk.php), never during a
       page render, at most once every 6 h (10 min after a failed attempt);
     - accepted only when complete: ≥ 300 KB and its last bytes still define
       TelegramAdsController (a truncated file cannot end that way);
     - swapped in atomically (temp file + rename).
   The page loads the copy first and falls back to richinfo.co when there is
   none. The file name keeps "tg-ob.js": the auto-ad gate in waiz-richads.js
   recognises the SDK's listeners by it. */

const WAIZ_RICHADS_SDK_SOURCE = 'https://richinfo.co/richpartners/telegram/js/tg-ob.js';
const WAIZ_RICHADS_SDK_MAX_AGE = 21600;      // refresh after 6 h
const WAIZ_RICHADS_SDK_RETRY_AFTER = 600;    // wait 10 min after a failed download

/* The SDK copy is public (pages load it); its bookkeeping — meta, lock, the
   download in progress — lives in protected/, so no .htaccess is needed here. */
function waizRichAdsSdkPath(): string { return __DIR__ . '/vendor/tg-ob.js'; }
function waizRichAdsSdkPrivateDir(): string { return dirname(__DIR__) . '/protected/richads-sdk'; }
function waizRichAdsSdkMetaPath(): string { return waizRichAdsSdkPrivateDir() . '/tg-ob.meta.json'; }

/** A file (or a body) that is the WHOLE SDK. */
function waizRichAdsSdkComplete(string $body): bool
{
    return strlen($body) >= 300000 && str_contains(substr($body, -600), 'TelegramAdsController');
}

/** The local copy: usable?, its mtime, and whether a refresh is due. */
function waizRichAdsSdkState(): array
{
    $path = waizRichAdsSdkPath();
    $mtime = is_file($path) ? (int) @filemtime($path) : 0;
    $size = $mtime ? (int) @filesize($path) : 0;
    $meta = is_file(waizRichAdsSdkMetaPath()) ? (json_decode((string) @file_get_contents(waizRichAdsSdkMetaPath()), true) ?: []) : [];
    // Only a verified download is ever renamed into place, so size is enough here.
    $usable = $mtime > 0 && $size >= 300000;
    $lastTry = (int) ($meta['tried_at'] ?? 0);
    $due = (!$usable || time() - $mtime >= WAIZ_RICHADS_SDK_MAX_AGE) && time() - $lastTry >= WAIZ_RICHADS_SDK_RETRY_AFTER;
    return ['usable' => $usable, 'mtime' => $mtime, 'bytes' => $size, 'due' => $due, 'meta' => $meta];
}

/** Download, verify, swap in. Returns what happened (no secrets, nothing sensitive). */
function waizRichAdsSdkRefresh(bool $force = false): array
{
    $state = waizRichAdsSdkState();
    if (!$force && !$state['due']) return ['ok' => true, 'skipped' => 'fresh', 'bytes' => $state['bytes'], 'age' => $state['mtime'] ? time() - $state['mtime'] : null];
    $dir = dirname(waizRichAdsSdkPath());
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) return ['ok' => false, 'error' => 'vendor folder not writable'];
    $priv = waizRichAdsSdkPrivateDir();
    if (!is_dir($priv) && !@mkdir($priv, 0755, true) && !is_dir($priv)) return ['ok' => false, 'error' => 'protected folder not writable'];
    $lock = @fopen($priv . '/tg-ob.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) return ['ok' => true, 'skipped' => 'busy'];
    try {
        $meta = $state['meta'];
        $meta['tried_at'] = time();
        @file_put_contents(waizRichAdsSdkMetaPath(), json_encode($meta));
        $body = ''; $code = 0; $err = '';
        if (function_exists('curl_init')) {
            $ch = curl_init(WAIZ_RICHADS_SDK_SOURCE);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
                CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => 75, CURLOPT_ENCODING => '',
                CURLOPT_USERAGENT => 'Mozilla/5.0 (WaizEarn SDK cache)']);
            $body = (string) curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $err = curl_error($ch);
            curl_close($ch);
        } else {
            $ctx = stream_context_create(['http' => ['timeout' => 75, 'header' => "User-Agent: Mozilla/5.0 (WaizEarn SDK cache)\r\n"]]);
            $body = (string) @file_get_contents(WAIZ_RICHADS_SDK_SOURCE, false, $ctx);
            $code = $body !== '' ? 200 : 0;
        }
        if ($code !== 200 || !waizRichAdsSdkComplete($body)) {
            $meta['last_error'] = 'incomplete download (' . $code . ', ' . strlen($body) . ' bytes' . ($err !== '' ? ', ' . substr($err, 0, 80) : '') . ')';
            @file_put_contents(waizRichAdsSdkMetaPath(), json_encode($meta));
            return ['ok' => false, 'error' => $meta['last_error'], 'kept' => $state['usable']];
        }
        $tmp = $priv . '/tg-ob.js.tmp' . bin2hex(random_bytes(3));   // same disk as vendor/: rename stays atomic
        if (@file_put_contents($tmp, $body) !== strlen($body) || !@rename($tmp, waizRichAdsSdkPath())) {
            @unlink($tmp);
            return ['ok' => false, 'error' => 'could not write the copy'];
        }
        $meta['ok_at'] = time(); $meta['bytes'] = strlen($body); $meta['sha256'] = hash('sha256', $body); $meta['last_error'] = '';
        @file_put_contents(waizRichAdsSdkMetaPath(), json_encode($meta));
        return ['ok' => true, 'bytes' => strlen($body), 'refreshed' => true];
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
