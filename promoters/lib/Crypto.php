<?php
declare(strict_types=1);

namespace Waiz\Promoters\Lib;

/**
 * Authenticated encryption (AES-256-GCM, openssl) for OAuth tokens and payout
 * destinations. The key lives outside the database and outside the served
 * tree (protected/ or an environment variable).
 *
 * Format: "wpr1:<keyId>:<base64(iv12 | tag16 | ciphertext)>". The associated
 * data names the PURPOSE, so a payout destination can never be decrypted as a
 * TikTok token even with the right key.
 */
final class Crypto
{
    public static function ready(): bool
    {
        $id = (string) Config::get('encryption_key_id', '');
        $keys = (array) Config::get('encryption_keys', []);
        return $id !== '' && isset($keys[$id]) && strlen((string) base64_decode((string) $keys[$id], true)) === 32;
    }

    private static function key(string $id): string
    {
        $keys = (array) Config::get('encryption_keys', []);
        $raw = isset($keys[$id]) ? base64_decode((string) $keys[$id], true) : false;
        if ($raw === false || strlen($raw) !== 32) {
            throw new ApiError('SERVICE_NOT_CONFIGURED', 'Encryption is not configured for Promoters.', 503);
        }
        return $raw;
    }

    public static function encrypt(string $plain, string $purpose): string
    {
        $id = (string) Config::get('encryption_key_id', '');
        $key = self::key($id);
        $iv = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'wpr|' . $purpose, 16);
        if ($ct === false) throw new \RuntimeException('Encryption failed');
        return 'wpr1:' . $id . ':' . base64_encode($iv . $tag . $ct);
    }

    public static function decrypt(string $payload, string $purpose): string
    {
        if (!preg_match('/^wpr1:([A-Za-z0-9_-]{1,16}):([A-Za-z0-9+\/=]+)$/', $payload, $m)) {
            throw new \RuntimeException('Unrecognised ciphertext');
        }
        $raw = base64_decode($m[2], true);
        if ($raw === false || strlen($raw) < 29) throw new \RuntimeException('Corrupt ciphertext');
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key($m[1]), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), 'wpr|' . $purpose);
        if ($plain === false) throw new \RuntimeException('Decryption failed (wrong key or tampered data)');
        return $plain;
    }

    /** Random URL-safe token. */
    public static function token(int $bytes = 32): string
    {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }

    /** Tokens, states and handoffs are stored only as this hash. */
    public static function hash(string $token): string
    {
        return hash('sha256', 'wpr-token|' . $token);
    }

    /** Short-lived signed URLs (private media). */
    public static function sign(string $message): string
    {
        $secret = (string) Config::get('webhook_secret', '') . '|' . implode(',', array_values((array) Config::get('encryption_keys', [])));
        return rtrim(strtr(base64_encode(hash_hmac('sha256', $message, 'wpr-sign|' . $secret, true)), '+/', '-_'), '=');
    }
}
