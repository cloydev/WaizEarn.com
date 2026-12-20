<?php
declare(strict_types=1);
require_once __DIR__ . '/ad-management.php';

/* waizMonetagPostbackSecret() lives in ad-management.php (2026-10-07): the
   secret is made in Ad Management per app, with the environment as override. */

function waizStoreProtectedMonetagEvent(PDO $db, string $app, array $event): void
{
    $secret = waizMonetagPostbackSecret($app);
    if (strlen($secret) < 32 || !hash_equals($secret, (string) ($event['secret'] ?? ''))) return;
    $settings = waizAdSettings($app);
    if (!in_array($app, ['learnify','hearnify'], true) || empty($settings['monetag_zone']) ||
        (string) ($event['zone_id'] ?? '') !== (string) $settings['monetag_zone']) return;
    // Any postback with the secret proves Monetag has the secured URL; popup
    // visits switch on from here (waizMonetagPopupLive).
    waizAdMarkPostbackSecured($app);
    if (($event['reward_event_type'] ?? '') !== 'valued' ||
        !in_array($event['event_type'] ?? '', ['impression', 'click'], true) ||
        !preg_match('/^[a-f0-9]{64}$/D', (string) ($event['ymid'] ?? ''))) return;
    $table = $app === 'hearnify' ? 'hf_popup_confirmations' : 'monetag_popup_confirmations';
    $db->exec("CREATE TABLE IF NOT EXISTS {$table} (
        token CHAR(64) NOT NULL, zone_id VARCHAR(32) NOT NULL, event_type VARCHAR(20) NOT NULL,
        estimated_price DECIMAL(16,8) NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (token, zone_id, event_type), INDEX (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->prepare("INSERT IGNORE INTO {$table} (token,zone_id,event_type,estimated_price) VALUES (?,?,?,?)")
       ->execute([$event['ymid'], substr((string) ($event['zone_id'] ?? ''), 0, 32), $event['event_type'], max(0, min(1000, (float) ($event['estimated_price'] ?? 0)))]);
    require_once __DIR__ . '/bonus-popup.php';
    waizBonusPopupReconcile($db, $app, null, (string) $event['ymid']);
}

/**
 * A postback whose secret is present but WRONG is refused (HTTP 403). One with
 * no secret at all is still accepted and logged — it simply is never trusted —
 * so making a new secret in Ad Management cannot break Monetag's existing
 * callbacks before its URL is updated.
 */
function waizMonetagPostbackRefused(string $app, array $query): bool
{
    $secret = waizMonetagPostbackSecret($app);
    $given = (string) ($query['secret'] ?? '');
    return $secret !== '' && $given !== '' && !hash_equals($secret, $given);
}

/**
 * Who goes first. 'backup' (default): Monetag, with RichAds only when Monetag
 * has nothing. 'alternate': the network that did not serve last goes first.
 */
function waizRewardedProviderOrder(array $available, string $last = '', string $mode = 'backup'): array
{
    $order = array_values(array_intersect(['monetag', 'richads'], $available));
    if ($mode === 'alternate' && count($order) === 2 && $order[0] === $last) $order = array_reverse($order);
    return $order;
}

/** Alternating Monetag / AdsGram, by the last completed watch (newest first).
 * Legacy RichAds history counts as a Monetag-family turn; no history starts Monetag.
 */
function waizRewardedCycleTurn(array $recent): string
{
    if (!$recent) return 'monetag';
    return $recent[0] === 'adsgram' ? 'monetag' : 'adsgram';
}

/** Preferred video first, the other video only on no-fill. RichAds and popup
 * offers cannot participate in this rewarded-video rotation.
 */
function waizRewardedTurnOrder(array $available, array $recent, string $lastFamily = '', string $mode = 'backup'): array
{
    $order = waizRewardedCycleTurn($recent) === 'adsgram' ? ['adsgram', 'monetag'] : ['monetag', 'adsgram'];
    return array_values(array_intersect($order, $available));
}

/** A popup attempt never establishes a watched ad. Only a valued postback
 * matched to this unguessable claim and the configured main zone qualifies.
 * Existing provider callbacks store events; they never grant rewards here. */
function waizPopupConfirmation(PDO $db, string $app, string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/D', $token) || !in_array($app, ['learnify', 'hearnify'], true)) return null;
    try {
        if (strlen(waizMonetagPostbackSecret($app)) < 32) return null;
        $s = waizAdSettings($app);
        if (empty($s['ads_enabled']) || empty($s['monetag_enabled']) || empty($s['monetag_popup_enabled'])) return null;
        $table = $app === 'hearnify' ? 'hf_popup_confirmations' : 'monetag_popup_confirmations';
        $q = $db->prepare("SELECT estimated_price FROM {$table} WHERE token=? AND zone_id=?
                           AND event_type IN ('impression','click') AND created_at >= NOW() - INTERVAL 20 MINUTE LIMIT 1");
        $q->execute([$token, (string) $s['monetag_zone']]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        return $row ? ['reward_event_type' => 'valued', 'estimated_price' => (float) $row['estimated_price']] : null;
    } catch (Throwable $e) { return null; }
}
