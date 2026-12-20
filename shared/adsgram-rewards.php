<?php
declare(strict_types=1);
require_once __DIR__ . '/ad-management.php';

/** The Reward URL of one Rewarded block (block 1 when none is named). Shown only in the authenticated dashboard. */
function waizAdsgramRewardUrl(string $app = 'learnify', string $block = ''): string
{
	if (!in_array($app, ['learnify', 'hearnify'], true)) return '';
	$s = waizAdSettings($app);
	$blocks = (array) ($s['adsgram_blocks'] ?? []);
	$block = $block !== '' ? $block : (string) ($s['adsgram_block_id'] ?? '');
	if ($block === '' || !in_array($block, $blocks, true)) return '';
	if ($app === 'hearnify') {
		$secret = (string) ($s['adsgram_secret'] ?? '');
		if (strlen($secret) < 32) return '';
		$signature = hash_hmac('sha256', 'hearnify:reward:' . $block, $secret);
		return waizAdPublicOrigin() . '/hearnify/adsgram_reward.php?userid=[userId]&block_id='
			. rawurlencode($block) . '&secret=' . $signature;
	}
	return waizAdPublicOrigin() . '/learnify/adsgram_reward.php?userid=[userId]&block_id='
		. rawurlencode($block) . '&secret=' . rawurlencode((string) $s['adsgram_secret']);
}

/** AdsGram's optional Reward URL is advisory for Hearnify: the single-use server token still controls rewards. */
function waizAdsgramRecordHearnifyCallback(array $query): array
{
	$s = waizAdSettings('hearnify');
	// Either Rewarded block (2026-11-20): the signature is made per block, so each block has its own Reward URL.
	$block = (string) ($query['block_id'] ?? '');
	if (!in_array($block, (array) ($s['adsgram_blocks'] ?? []), true)) $block = '';
	$secret = (string) ($s['adsgram_secret'] ?? '');
	$expected = $block !== '' && strlen($secret) >= 32 ? hash_hmac('sha256', 'hearnify:reward:' . $block, $secret) : '';
	if ($expected === '' || !is_string($query['secret'] ?? null) || !hash_equals($expected, $query['secret'])) return ['status' => 403, 'ok' => false];
	$telegramId = (string) ($query['userid'] ?? '');
	if (!preg_match('/^[1-9][0-9]{0,18}$/D', $telegramId)) return ['status' => 400, 'ok' => false];
	require_once dirname(__DIR__) . '/hearnify/bootstrap.php';
	if (!hfHasDatabase()) return ['status' => 503, 'ok' => false];
	$db = getHearnifyDB();
	$db->exec("CREATE TABLE IF NOT EXISTS hf_adsgram_reward_confirmations (
		claim_id BIGINT UNSIGNED NOT NULL PRIMARY KEY, telegram_id BIGINT UNSIGNED NOT NULL,
		block_id VARCHAR(32) NOT NULL, received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
	$q = $db->prepare("SELECT c.id FROM hf_ad_claims c JOIN hf_users u ON u.id=c.user_id
		WHERE u.telegram_id=? AND c.provider IN ('monetag','adsgram') AND c.status IN ('pending','consumed')
		AND (c.adsgram_expected_block=? OR c.adsgram_block_id=?)
		AND c.created_at >= NOW() - INTERVAL 20 MINUTE ORDER BY c.id DESC LIMIT 1");
	$q->execute([$telegramId, $block, $block]);
	$claimId = $q->fetchColumn();
	if (!$claimId) return ['status' => 200, 'ok' => true, 'matched' => false];
	$insert = $db->prepare('INSERT IGNORE INTO hf_adsgram_reward_confirmations (claim_id,telegram_id,block_id) VALUES (?,?,?)');
	$insert->execute([(int) $claimId, $telegramId, $block]);
	return ['status' => 200, 'ok' => true, 'matched' => true, 'duplicate' => $insert->rowCount() === 0];
}

/** Adsgram supplies only a Telegram ID, no impression or claim identifier.
 * Record an advisory confirmation once against the latest matching watch.
 * The callback cannot mint tokens, increment mission progress, or pay twice.
 */
function waizAdsgramRecordCallback(PDO $db, array $query): array
{
    $s = waizAdSettings('learnify');
    $secret = (string) ($s['adsgram_secret'] ?? '');
    if (strlen($secret) < 32 || !hash_equals($secret, (string) ($query['secret'] ?? ''))) {
        return ['status' => 403, 'ok' => false];
    }
    $telegramId = (string) ($query['userid'] ?? '');
    // Either Rewarded block (2026-11-20).
    $block = (string) ($query['block_id'] ?? '');
    if (!preg_match('/^[1-9][0-9]{0,18}$/D', $telegramId) || !in_array($block, (array) ($s['adsgram_blocks'] ?? []), true)) {
        return ['status' => 400, 'ok' => false];
    }
    $db->exec("CREATE TABLE IF NOT EXISTS adsgram_reward_confirmations (
        claim_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        telegram_id BIGINT UNSIGNED NOT NULL,
        block_id VARCHAR(32) NOT NULL,
        received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $q = $db->prepare("SELECT c.id FROM monetag_app_claims c JOIN users u ON u.id=c.user_id
        WHERE (u.telegram_id=? OR u.tg_user_id=?)
          AND c.status IN ('pending','consumed')
          AND c.adsgram_block_id=?
          AND c.created_at >= NOW() - INTERVAL 20 MINUTE ORDER BY c.id DESC LIMIT 1");
    $q->execute([$telegramId, $telegramId, $block]);
    $claimId = $q->fetchColumn();
    if (!$claimId) return ['status' => 200, 'ok' => true, 'matched' => false];
    $insert = $db->prepare('INSERT IGNORE INTO adsgram_reward_confirmations (claim_id,telegram_id,block_id) VALUES (?,?,?)');
    $insert->execute([$claimId, $telegramId, $block]);
    return ['status' => 200, 'ok' => true, 'matched' => true, 'duplicate' => $insert->rowCount() === 0];
}
