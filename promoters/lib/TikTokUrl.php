<?php
declare(strict_types=1);

namespace Waiz\Promoters\Lib;

/**
 * TikTok post URLs: parse, normalise and (for short links) resolve safely.
 *
 * Only these hosts are ever contacted, only over HTTPS, following at most
 * four redirects, each target re-validated and its DNS answer checked for
 * private, loopback and link-local addresses (and pinned, so the checked
 * address is the one connected to). A member-supplied URL can never make the
 * server fetch anything else, and no video file is ever downloaded.
 */
final class TikTokUrl
{
    public const HOSTS = ['www.tiktok.com', 'tiktok.com', 'm.tiktok.com', 'vm.tiktok.com', 'vt.tiktok.com'];
    private const SHORT_HOSTS = ['vm.tiktok.com', 'vt.tiktok.com'];

    /**
     * @return array{kind:'video'|'short'|'invalid', video_id:?string, username:?string, canonical:?string, reason:?string}
     */
    public static function parse(string $input): array
    {
        $bad = static fn(string $why) => ['kind' => 'invalid', 'video_id' => null, 'username' => null, 'canonical' => null, 'reason' => $why];
        $input = trim($input);
        if ($input === '' || strlen($input) > 1024) return $bad('empty');
        $input = html_entity_decode($input, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (preg_match('#https?://[^\s<>"\x27`]+#i', $input, $m)) $input = rtrim($m[0], ')],.;');
        if (!preg_match('#^https?://#i', $input)) $input = 'https://' . $input;
        $p = parse_url($input);
        if (!is_array($p) || empty($p['host'])) return $bad('unparseable');
        if (isset($p['user']) || isset($p['pass'])) return $bad('credentials');
        if (isset($p['port']) && !in_array((int) $p['port'], [443, 80], true)) return $bad('port');
        $host = strtolower($p['host']);
        if (!in_array($host, self::HOSTS, true)) return $bad('host');
        $path = rawurldecode((string) ($p['path'] ?? '/'));

        if (preg_match('#^/@([A-Za-z0-9._]{1,40})/video/(\d{15,21})/?$#', $path, $m)) {
            return ['kind' => 'video', 'video_id' => $m[2], 'username' => strtolower($m[1]), 'canonical' => 'https://www.tiktok.com/@' . strtolower($m[1]) . '/video/' . $m[2], 'reason' => null];
        }
        if (preg_match('#^/@([A-Za-z0-9._]{1,40})/photo/\d+#', $path)) return $bad('photo_post');
        if (preg_match('#^/(?:v|embed(?:/v2)?|player/v1|video)/(\d{15,21})(?:\.html)?/?$#', $path, $m)) {
            return ['kind' => 'video', 'video_id' => $m[1], 'username' => null, 'canonical' => 'https://www.tiktok.com/video/' . $m[1], 'reason' => null];
        }
        if (in_array($host, self::SHORT_HOSTS, true) && preg_match('#^/[A-Za-z0-9]{5,20}/?$#', $path)) {
            return ['kind' => 'short', 'video_id' => null, 'username' => null, 'canonical' => 'https://' . $host . rtrim($path, '/') . '/', 'reason' => null];
        }
        if (preg_match('#^/t/[A-Za-z0-9]{5,20}/?$#', $path) && in_array($host, ['www.tiktok.com', 'tiktok.com'], true)) {
            return ['kind' => 'short', 'video_id' => null, 'username' => null, 'canonical' => 'https://www.tiktok.com' . rtrim($path, '/') . '/', 'reason' => null];
        }
        return $bad('not_a_video');
    }

    /** Video id as a string (never an int — 19 digits overflow JS numbers). */
    public static function isVideoId(string $id): bool
    {
        return (bool) preg_match('/^\d{15,21}$/', $id);
    }

    /**
     * Follow a TikTok short link to a full video URL, safely.
     * @return array{ok:bool, video_id:?string, username:?string, canonical:?string, reason:?string}
     */
    public static function resolveShort(string $url, ?callable $dns = null): array
    {
        $dns ??= static fn(string $host): array => gethostbynamel($host) ?: [];
        $current = $url;
        for ($hop = 0; $hop < 4; $hop++) {
            $p = parse_url($current);
            if (!is_array($p) || strtolower((string) ($p['scheme'] ?? '')) !== 'https') return self::fail('https_only');
            $host = strtolower((string) ($p['host'] ?? ''));
            if (!in_array($host, self::HOSTS, true) || isset($p['user']) || isset($p['pass'])) return self::fail('host_not_allowed');
            if (isset($p['port']) && (int) $p['port'] !== 443) return self::fail('port');

            $ips = $dns($host);
            if (!$ips) return self::fail('dns');
            foreach ($ips as $ip) {
                if (!self::isPublicIp($ip)) return self::fail('private_address');
            }
            $res = HttpClient::request('GET', $current, ['User-Agent' => 'Mozilla/5.0 (compatible; WaizPromoters/1.0; +https://waizearn.com/promoters/)', 'Accept' => 'text/html'], null, [
                'timeout' => 6, 'max_bytes' => 65536, 'resolve' => [$host . ':443:' . $ips[0]],
            ]);
            if ($res['status'] >= 300 && $res['status'] < 400 && !empty($res['headers']['location'])) {
                $next = (string) $res['headers']['location'];
                if (str_starts_with($next, '/')) $next = 'https://' . $host . $next;
                $parsed = self::parse($next);
                if ($parsed['kind'] === 'video') return ['ok' => true, 'video_id' => $parsed['video_id'], 'username' => $parsed['username'], 'canonical' => $parsed['canonical'], 'reason' => null];
                if ($parsed['kind'] === 'invalid' && $parsed['reason'] === 'host') return self::fail('redirect_host_not_allowed');
                $current = $next;
                continue;
            }
            // Some share links return a landing page rather than an HTTP redirect.
            if ($res['status'] === 200 && !$res['error']) {
                $doc = new \DOMDocument();
                $old = libxml_use_internal_errors(true);
                try { $doc->loadHTML($res['body'], LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING); }
                finally { libxml_clear_errors(); libxml_use_internal_errors($old); }
                $nodes = (new \DOMXPath($doc))->query('//link[@rel="canonical"]/@href | //meta[@property="og:url"]/@content');
                foreach ($nodes as $node) {
                    $parsed = self::parse($node->nodeValue);
                    if ($parsed['kind'] === 'video') return ['ok' => true, 'video_id' => $parsed['video_id'], 'username' => $parsed['username'], 'canonical' => $parsed['canonical'], 'reason' => null];
                }
            }
            return self::fail($res['error'] ? 'network' : 'no_redirect');
        }
        return self::fail('too_many_redirects');
    }

    public static function isPublicIp(string $ip): bool
    {
        return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
            && !str_starts_with($ip, '169.254.') && !str_starts_with($ip, '100.64.') && $ip !== '0.0.0.0';
    }

    private static function fail(string $reason): array
    {
        return ['ok' => false, 'video_id' => null, 'username' => null, 'canonical' => null, 'reason' => $reason];
    }

    /** Case-insensitive whole-tag check: "#waizapp" but not "#waizapps". */
    public static function hasHashtag(string $text, string $tag): bool
    {
        $tag = ltrim(strtolower($tag), '#');
        return (bool) preg_match('/(^|[^\p{L}\p{N}_])#' . preg_quote($tag, '/') . '(?![\p{L}\p{N}_])/iu', $text);
    }
}
