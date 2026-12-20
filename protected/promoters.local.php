<?php
/**
 * Waiz Earn Promoters — LOCAL secrets and environment.
 *
 * protected/ is refused over HTTP by the root .htaccess and this file is never
 * part of a deploy package. On the live host create the same file by hand (or
 * set the WPR_* environment variables) with production values. Keys and their
 * meaning: docs/promoters/DEPLOYMENT.md §Configuration.
 *
 * Every value here overrides promoters/config/defaults.php.
 */
return [
    // development | staging | production. Only `development` allows the
    // loopback dev sign-in and the TikTok fixture provider.
    'env'      => 'development',
    'base_url' => 'http://localhost/waiz',

    // Dedicated Promoters connection. No fallback host on purpose: a missing
    // database must fail loudly rather than silently reach production.
    'db_dsn'      => 'mysql:host=127.0.0.1;port=3306;dbname=promoters_db;charset=utf8mb4',
    'db_user'     => 'root',
    'db_password' => '',

    // @waizearnpromoters_bot (verified with getMe on 2026-09-26).
    'bot_token'      => '8929867249:AAFgFoi0paxG6lNMvmnE6Ul9AClot5PQrG0',
    'bot_username'   => 'waizearnpromoters_bot',
    // Development never messages real chats: notifications are recorded, not sent.
    'bot_delivery' => 'log',
    'webhook_secret' => '38831a1c36a7b4f6a5d6c23b58fb8f6fa7a88e865987391c',

    // AES-256-GCM key for OAuth tokens and payout destinations. Key ids let a
    // new key be introduced without re-encrypting old rows first.
    'encryption_keys'   => ['k1' => '6MOVv14oChlvQ3WRgf6HRuDzWag5OIqp1X/A5gjjdUM='],
    'encryption_key_id' => 'k1',

    // TikTok developer app. Empty = not_configured. `fixture` is a local test
    // double and is refused outside development.
    'tiktok_mode'          => 'fixture',
    'tiktok_client_key'    => '',
    'tiktok_client_secret' => '',
    'tiktok_redirect_uri'  => '',

    // local | s3 (Cloudflare R2 or any S3-compatible private bucket).
    'storage_driver' => 'local',
    'storage_local_path' => '',   // '' = protected/promoters-media
    's3_endpoint' => '', 's3_region' => 'auto', 's3_bucket' => '', 's3_access_key' => '', 's3_secret_key' => '',

    // PayPal Payouts. Empty = automatic adapter disabled; manual payouts work.
    'paypal_mode'          => 'sandbox',
    'paypal_client_id'     => '',
    'paypal_client_secret' => '',
    'paypal_webhook_id'    => '',
];
