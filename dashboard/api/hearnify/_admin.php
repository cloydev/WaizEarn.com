<?php
declare(strict_types=1);

/**
 * Shared helpers for Hearnify administration.
 *
 * Three things live here rather than in each endpoint, because three copies of
 * a settings writer is three chances for one of them to store the wrong
 * value_type and silently change how hfSettings() casts a dial.
 *
 * Payout review has no referral, listening, or queue-position requirements.
 */

/** Write one hf_reward_settings row. Same table hfSettings() reads. */
function hfAdminSetting(PDO $db, string $key, string $value, string $type = 'string'): void
{
    $db->prepare('INSERT INTO hf_reward_settings(setting_key,setting_value,value_type,updated_at) VALUES(?,?,?,NOW())
        ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),value_type=VALUES(value_type),updated_at=NOW()')
       ->execute([$key, $value, $type]);
}

/** The hf_users row the Hearnify services expect to be handed. */
function hfAdminUser(PDO $db, int $uid): array
{
    $q = $db->prepare('SELECT * FROM hf_users WHERE id = ?');
    $q->execute([$uid]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    if (!$row) throw new DomainException('That listener does not exist.');
    return $row;
}

/** Peso authored, region converted — the one money formatter this app uses. */
function hfAdminMoney(float $php, string $currency = 'PHP'): string
{
    $amount = $currency === 'PHP' || !function_exists('waizConvertFromPhp')
        ? $php : (float) waizConvertFromPhp($php, $currency, 'payout');
    return class_exists('HearnCashService')
        ? HearnCashService::money(round($amount, 2), $currency)
        : ('₱' . number_format($amount, 2));
}
