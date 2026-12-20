<?php
declare(strict_types=1);

namespace Waiz\Promoters\Lib;

/**
 * Server-side verification of Telegram.WebApp.initData (core.telegram.org/bots/webapps
 * "Validating data received via the Mini App").
 *
 *   secret_key       = HMAC_SHA256(key = "WebAppData", msg = bot_token)
 *   data_check_string = every received field except `hash`, sorted by key,
 *                       "key=value" joined by "\n"
 *   valid            = hex(HMAC_SHA256(data_check_string, secret_key)) == hash
 *
 * Only the raw signed string is trusted — never initDataUnsafe, a query-string
 * user id or a username. Telegram IDs stay strings.
 */
final class TelegramInitData
{
    /** @return array{telegram_id:string,user:array,auth_date:int,start_param:string,raw_fields:array} */
    public static function verify(string $raw, string $botToken, int $maxAgeSeconds): array
    {
        if ($botToken === '') throw new ApiError('SERVICE_NOT_CONFIGURED', 'Telegram sign-in is not configured.', 503);
        if ($raw === '' || strlen($raw) > 8192) throw new ApiError('AUTH_INVALID', 'Open Promoters from Telegram to sign in.', 401);

        $fields = [];
        foreach (explode('&', $raw) as $pair) {
            if ($pair === '') continue;
            [$k, $v] = array_pad(explode('=', $pair, 2), 2, '');
            $fields[urldecode($k)] = urldecode($v);
        }
        $hash = (string) ($fields['hash'] ?? '');
        unset($fields['hash']);
        if (!preg_match('/^[a-f0-9]{64}$/', $hash)) throw new ApiError('AUTH_INVALID', 'Telegram sign-in data is incomplete.', 401);

        ksort($fields, SORT_STRING);
        $lines = [];
        foreach ($fields as $k => $v) $lines[] = $k . '=' . $v;
        $secret = hash_hmac('sha256', $botToken, 'WebAppData', true);
        $expected = hash_hmac('sha256', implode("\n", $lines), $secret);
        if (!hash_equals($expected, $hash)) throw new ApiError('AUTH_INVALID', 'Telegram could not verify this launch. Reopen Promoters from Telegram.', 401);

        $authDate = (int) ($fields['auth_date'] ?? 0);
        $age = Clock::time() - $authDate;
        if ($authDate <= 0 || $age < -60) throw new ApiError('AUTH_INVALID', 'Telegram sign-in data has an invalid date.', 401);
        if ($age > $maxAgeSeconds) throw new ApiError('AUTH_EXPIRED', 'This Telegram launch is too old. Close and reopen Promoters from Telegram.', 401);

        $user = json_decode((string) ($fields['user'] ?? ''), true, 8, JSON_BIGINT_AS_STRING);
        if (!is_array($user) || !isset($user['id'])) throw new ApiError('AUTH_INVALID', 'Telegram did not include your account.', 401);
        // The id may arrive as an int or (for huge values) a string. Keep it
        // a decimal string from here on.
        $tgId = is_int($user['id']) ? (string) $user['id'] : (string) $user['id'];
        if (!preg_match('/^[1-9][0-9]{0,19}$/', $tgId)) throw new ApiError('AUTH_INVALID', 'Telegram account id is invalid.', 401);

        return [
            'telegram_id' => $tgId,
            'user' => $user,
            'auth_date' => $authDate,
            'start_param' => (string) ($fields['start_param'] ?? ''),
            'raw_fields' => $fields,
        ];
    }

    /**
     * Build a correctly signed initData string. Used ONLY by tests and by the
     * loopback development sign-in, which refuses to run outside development.
     */
    public static function sign(array $user, string $botToken, int $authDate, string $startParam = ''): string
    {
        $fields = [
            'auth_date' => (string) $authDate,
            'query_id' => 'AAH' . bin2hex(random_bytes(6)),
            'user' => json_encode($user, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ];
        if ($startParam !== '') $fields['start_param'] = $startParam;
        ksort($fields, SORT_STRING);
        $lines = [];
        foreach ($fields as $k => $v) $lines[] = $k . '=' . $v;
        $fields['hash'] = hash_hmac('sha256', implode("\n", $lines), hash_hmac('sha256', $botToken, 'WebAppData', true));
        return http_build_query($fields, '', '&', PHP_QUERY_RFC3986);
    }
}
