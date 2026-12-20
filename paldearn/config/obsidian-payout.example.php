<?php
// Obsidian payouts (USDT on TON) — TEMPLATE. Copy to config/obsidian-payout.local.php ON THE SERVER ONLY and fill it in.
// config/ is denied over HTTP (paldearn/.htaccess). Never commit the .local.php file, never put a wallet seed phrase or
// private key here: signing happens only inside the separate signer service (see docs/OBSIDIAN_MINING.md and
// C:/xampp/htdocs/waiz-signer/README.md). This file only lets PHP talk to that signer.
//
// Safe enablement order: enabled=true + dry_run=true (builds and validates, sends nothing) → testnet signer with test
// assets → owner review → dry_run=false on mainnet. Without this file payouts are disabled and withdrawals stay queued.
return [
    'enabled'       => false,                 // true lets the worker contact the signer
    'dry_run'       => true,                  // true = build/validate only; nothing is broadcast
    'network'       => 'mainnet',             // 'mainnet' | 'testnet' — must match the signer's own network setting
    'signer_url'    => 'http://127.0.0.1:8787',   // private address of the signer (never a public URL without TLS + IP allowlist)
    'signer_secret' => 'REPLACE_WITH_64_RANDOM_HEX_CHARS', // shared HMAC key; ≥32 chars; same value as the signer's WAIZ_SIGNER_HMAC
    'jetton_master' => 'EQCxE6mUtQJKFnGfaROTKOt1lZbDiiX1kCixRv7Nw2Id_sDs', // USDT on TON (official example) — re-verify before production
    'batch'         => 5,                     // payouts sent per worker run
];
