<?php
declare(strict_types=1);

namespace Waiz\Promoters\Lib;

/**
 * Minimal HTTPS client over cURL. Providers (TikTok, Telegram, PayPal, S3)
 * all go through here so tests can substitute one transport and inspect the
 * exact requests that would have been sent.
 *
 * Never logs bodies or headers: they carry tokens.
 */
final class HttpClient
{
    /** @var null|callable(string,string,array,?string,array):array */
    private static $fake = null;
    /** @var list<array> */
    public static array $sent = [];

    public static function fake(?callable $handler): void
    {
        self::$fake = $handler;
        self::$sent = [];
    }

    /**
     * @param array<string,string> $headers
     * @param array{timeout?:int,resolve?:list<string>,max_bytes?:int,nobody?:bool,compressed?:bool,proxy?:string} $opts
     *        compressed: accept gzip/deflate/br (decoded transparently; max_bytes counts decoded bytes)
     *        proxy: http(s)://[user:pass@]host:port for this request only (public social pages)
     * @return array{status:int,headers:array<string,string>,body:string,error:?string}
     */
    public static function request(string $method, string $url, array $headers = [], ?string $body = null, array $opts = []): array
    {
        if (self::$fake) {
            self::$sent[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];
            return (self::$fake)($method, $url, $headers, $body, $opts) + ['headers' => [], 'error' => null];
        }
        if (!function_exists('curl_init')) return ['status' => 0, 'headers' => [], 'body' => '', 'error' => 'curl unavailable'];

        $ch = curl_init($url);
        $respHeaders = [];
        $maxBytes = (int) ($opts['max_bytes'] ?? 4_000_000);
        $buffer = '';
        $h = [];
        foreach ($headers as $k => $v) $h[] = $k . ': ' . $v;
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $h,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => (int) ($opts['timeout'] ?? 12),
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS | (Config::isDevelopment() ? CURLPROTO_HTTP : 0),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HEADERFUNCTION => static function ($c, string $line) use (&$respHeaders): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) $respHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($c, string $chunk) use (&$buffer, $maxBytes): int {
                if (strlen($buffer) + strlen($chunk) > $maxBytes) return 0; // abort oversized bodies
                $buffer .= $chunk;
                return strlen($chunk);
            },
        ]);
        if (!empty($opts['nobody'])) curl_setopt($ch, CURLOPT_NOBODY, true);
        if (!empty($opts['compressed'])) curl_setopt($ch, CURLOPT_ENCODING, '');
        if (!empty($opts['proxy']) && preg_match('~^https?://[^\s/]+$~i', (string) $opts['proxy'])) curl_setopt($ch, CURLOPT_PROXY, (string) $opts['proxy']);
        if (!empty($opts['resolve'])) curl_setopt($ch, CURLOPT_RESOLVE, $opts['resolve']);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $errno = curl_errno($ch);
        $error = $errno ? curl_error($ch) : null;
        curl_close($ch);
        return ['status' => $status, 'headers' => $respHeaders, 'body' => $buffer, 'error' => $error];
    }

    public static function json(string $method, string $url, array $headers = [], ?array $payload = null, array $opts = []): array
    {
        if ($payload !== null) $headers['Content-Type'] = 'application/json';
        $res = self::request($method, $url, $headers, $payload !== null ? json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null, $opts);
        $res['json'] = json_decode($res['body'], true, 64, JSON_BIGINT_AS_STRING);
        return $res;
    }
}
