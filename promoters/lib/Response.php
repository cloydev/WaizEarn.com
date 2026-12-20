<?php
declare(strict_types=1);

namespace Waiz\Promoters\Lib;

/**
 * JSON envelopes:
 *   success: { ok: true, data: {...}, revision?: n, request_id }
 *   failure: { ok: false, error: { code, message, retryable, field_errors }, request_id }
 */
final class Response
{
    public static function noStore(): void
    {
        if (headers_sent()) return;
        header('Cache-Control: no-store, private, max-age=0');
        header('Pragma: no-cache');
        header('X-Robots-Tag: noindex, nofollow');
    }

    public static function json(array $data, int $status = 200, ?int $revision = null): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        $body = ['ok' => true, 'data' => $data, 'request_id' => Request::id()];
        if ($revision !== null) $body['revision'] = $revision;
        echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    public static function error(ApiError $e): never
    {
        http_response_code($e->status);
        header('Content-Type: application/json; charset=utf-8');
        if ($e->errorCode === 'RATE_LIMITED' && isset($e->details['retry_after'])) header('Retry-After: ' . (int) $e->details['retry_after']);
        echo json_encode(['ok' => false, 'error' => $e->toArray(), 'request_id' => Request::id()], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    /** Conditional GET: 304 when the client already holds this revision. */
    public static function notModifiedIf(string $etag): void
    {
        $quoted = '"' . $etag . '"';
        header('ETag: ' . $quoted);
        $inm = Request::header('If-None-Match');
        if ($inm !== '' && trim($inm) === $quoted) {
            http_response_code(304);
            exit;
        }
    }
}
