<?php
declare(strict_types=1);
/**
 * Non-secret defaults.
 *
 * Two kinds of value live here:
 *   - `runtime` keys (env, database, provider credentials). Real values come
 *     from protected/promoters.local.php or WPR_* environment variables.
 *   - `settings` keys: the operator-editable programme defaults. A value saved
 *     in Dashboard › Promoters › Settings (wpr_settings) always wins. Keys
 *     marked "proposed" are implementation choices from the brief, not
 *     historical Waiz facts — the Settings screen labels them that way.
 */
return [
    'runtime' => [
        'env'                  => 'production',
        'base_url'             => '',
        // 'learnify' = use Learnify's own database login (learnify/functions.php).
        // Production with no db_dsn does the same.
        'db_source'            => '',
        'db_dsn'               => '',
        'db_user'              => '',
        'db_password'          => '',
        'bot_token'            => '',
        'bot_username'         => 'waizearnpromoters_bot',
        'webhook_secret'       => '',
        // live = send Telegram notifications; log = record only (development).
        'bot_delivery'         => 'live',
        // Optional http(s)://[user:pass@]host:port used ONLY to read public
        // Instagram/Facebook profiles and reels, for hosts whose IP those
        // platforms answer with a login wall (Dashboard › Promoters ›
        // Creators › Account checks › Test reading shows it). Empty = direct.
        'social_proxy'         => '',
        'encryption_keys'      => [],
        'encryption_key_id'    => '',

        'storage_driver'       => 'local',
        'storage_local_path'   => '',
        's3_endpoint' => '', 's3_region' => 'auto', 's3_bucket' => '', 's3_access_key' => '', 's3_secret_key' => '',
        'paypal_mode'          => 'sandbox',
        'paypal_client_id'     => '',
        'paypal_client_secret' => '',
        'paypal_webhook_id'    => '',
        // Name of a proxy/CDN header that is TRUSTED to carry the visitor's
        // country (e.g. HTTP_CF_IPCOUNTRY behind Cloudflare). Empty = none;
        // an arbitrary client could otherwise forge it.
        'trusted_country_header' => '',
    ],

    'settings' => [
        // Programme switches
        'programme.submissions_open'   => true,   // feature flag: false pauses new submissions only
        'programme.name'               => 'Waiz Earn Promoters',

        // Money (integer USD cents; fixed programme display rate)
        'money.php_rate'               => '60',   // $1 = ₱60, independent of any FX feed
        'money.php_rate_version'       => 'fixed-60-2026-09-26',
        'money.min_withdrawal_cents'   => 500,    // proposed: $5 = ₱300
        'money.operator_fee_cents'     => 0,
        'money.one_open_withdrawal'    => true,   // proposed
        // Owner, 2026-10-07: no budget envelope. Rewards and payout fees are
        // funded as they are earned (BudgetService::cover). Off = manual budgets.
        'money.auto_funding'           => true,

        // Review and reward windows (proposed)
        'review.max_snapshot_age_min'  => 15,
        'review.growth_window_days'    => 30,
        'review.correction_window_h'   => 72,
        'review.appeal_window_days'    => 14,
        'review.target_label_hours'    => 72,     // shown as an estimate, never a promise

        // Member limits (proposed)
        'limits.open_submissions'      => 3,
        'limits.refresh_cooldown_s'    => 300,
        'limits.clip_max_mb'           => 100,
        'limits.clip_max_seconds'      => 180,
        'limits.evidence_max_files'    => 5,
        'limits.evidence_max_mb'       => 10,
        'limits.member_storage_mb'     => 600,

        // Display. USD remains the accounting and primary display currency;
        // this map supplies the member's secondary local equivalent.
        'display.default_country'      => 'PH',
        'display.countries'            => [], // shared waiz-locale.php country map

        // Payout methods. TRON/TRC-20 is not offered in this Mini App build
        // (Telegram Mini App blockchain terms; see docs/promoters/OWNER_SETUP.md).
        'payout.methods' => [
            'paypal' => ['enabled' => true, 'countries' => ['*'],  'settlement' => 'USD', 'provider' => 'manual', 'label' => 'PayPal'],
            'gcash'  => ['enabled' => true, 'countries' => ['PH'], 'settlement' => 'PHP', 'provider' => 'manual', 'label' => 'GCash'],
            'maya'   => ['enabled' => true, 'countries' => ['PH'], 'settlement' => 'PHP', 'provider' => 'manual', 'label' => 'Maya'],
            'ton'    => ['enabled' => true, 'countries' => ['*'],  'settlement' => 'USD', 'provider' => 'manual', 'label' => 'TON'],
        ],

        // Programme facts only the owner can supply. Empty = shown as pending.
        'owner.operator_name'     => '',
        'owner.contact_email'     => 'contact@waizearn.com',
        'owner.support_telegram'  => 'https://t.me/waizearnpromoters_bot',
        'owner.funding_confirmed' => false,
        'owner.funding_note'      => '',
        'owner.retention_evidence_days' => 0,     // 0 = pending owner decision
        'owner.retention_draft_days'    => 30,    // proposed: abandoned drafts


        // The Waiz Earn text every platform's rules ask members to keep in their
        // bio (TikTok, Instagram, Facebook). TikTok accounts are linked by a
        // one-time code read from the same bio.
        'tiktok.bio_promo'        => "🔎waizearn.com -> google🥰\nlinktr.ee/WaizEarnify",

        // Bot
        'bot.start_text' => '',
        'bot.commands' => [
            ['command' => 'campaigns', 'description' => 'Open campaigns',  'screen' => 'campaigns'],
            ['command' => 'clips',     'description' => 'My submitted clips', 'screen' => 'clips'],
            ['command' => 'wallet',    'description' => 'Promoter wallet', 'screen' => 'wallet'],
            ['command' => 'help',      'description' => 'How the programme works', 'screen' => 'help'],
        ],

        // Security
        'security.session_minutes'     => 15,
        'security.session_max_hours'   => 12,
        'security.initdata_max_age_h'  => 24,
        'security.recent_auth_minutes' => 30,
        'security.csp_report_only'     => true,
    ],
];
