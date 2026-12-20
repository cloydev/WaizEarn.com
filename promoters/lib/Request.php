<?php
declare(strict_types=1);

namespace Waiz\Promoters\Lib;

/**
 * The current HTTP request, read defensively.
 *
 * The client IP is REMOTE_ADDR only. X-Forwarded-For is set by whoever sends
 * the request, so it is never trusted for rate limits or loopback checks.
 */
final class Request
{
    private static ?string $id = null;
    private static ?array $json = null;
    public const MAX_JSON_BYTES = 65536;

    public static function id(): string
    {
        return self::$id ??= bin2hex(random_bytes(8));
    }

    public static function method(): string
    {
        return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    }

    public static function header(string $name): string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        if (isset($_SERVER[$key])) return (string) $_SERVER[$key];
        if ($name === 'Authorization' && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) return (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        return '';
    }

    public static function ip(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    }

    public static function ipHash(): string
    {
        return substr(hash('sha256', 'wpr-ip|' . self::ip()), 0, 32);
    }

    public static function isLoopback(): bool
    {
        return in_array(self::ip(), ['127.0.0.1', '::1'], true);
    }

    /** Decoded JSON body (bounded). Form posts fall back to $_POST. */
    /** $max: bytes allowed; only a route that carries images (Build::send) passes more than the 64 KB default. */
    public static function json(int $max = self::MAX_JSON_BYTES): array
    {
        if (self::$json !== null) return self::$json;
        $len = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($len > $max) throw new ApiError('PAYLOAD_TOO_LARGE', 'The request is too large.', 413);
        $raw = (string) file_get_contents('php://input', false, null, 0, $max + 1);
        if (strlen($raw) > $max) throw new ApiError('PAYLOAD_TOO_LARGE', 'The request is too large.', 413);
        if ($raw === '') return self::$json = $_POST;
        $data = json_decode($raw, true);
        if (!is_array($data)) throw new ApiError('BAD_JSON', 'The request body is not valid JSON.', 400);
        return self::$json = $data;
    }

    /** Tests inject a body without a real HTTP request. */
    public static function fake(array $body): void { self::$json = $body; }
    public static function resetFake(): void { self::$json = null; self::$id = null; }

    /**
     * Same-origin guard for state-changing requests. Browsers always send
     * Origin on cross-site fetches; a foreign page can never pass this.
     */
    public static function assertSameOrigin(): void
    {
        $origin = self::header('Origin');
        if ($origin === '') return; // same-origin navigations/older WebViews omit it; the session header still gates the call
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $parsed = parse_url($origin);
        $originHost = ($parsed['host'] ?? '') . (isset($parsed['port']) ? ':' . $parsed['port'] : '');
        if ($host === '' || strcasecmp($originHost, $host) !== 0) {
            throw new ApiError('FORBIDDEN_ORIGIN', 'Cross-site requests are not allowed.', 403);
        }
    }
}
