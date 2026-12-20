<?php
declare(strict_types=1);

/** Cached key/value settings. One read per request, whatever asks. */
function whSettings(bool $fresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$fresh) return $cache;
    $cache = [];
    try {
        foreach (whRows('SELECT `key`,`value` FROM wh_settings') as $r) {
            $cache[(string) $r['key']] = (string) $r['value'];
        }
    } catch (Throwable $e) { error_log('Hub settings: ' . $e->getMessage()); }
    return $cache;
}

function whSetting(string $key, string|int|float $default = ''): string
{
    $all = whSettings();
    return array_key_exists($key, $all) && $all[$key] !== '' ? $all[$key] : (string) $default;
}

function whSettingInt(string $key, int $default = 0): int   { return (int) whSetting($key, $default); }
function whSettingFloat(string $key, float $default = 0.0): float { return (float) whSetting($key, $default); }
function whSettingBool(string $key, bool $default = false): bool  { return whSetting($key, $default ? '1' : '0') === '1'; }

function whSaveSetting(string $key, string $value): void
{
    whDb()->prepare('INSERT INTO wh_settings(`key`,`value`) VALUES(?,?)
                     ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)')
          ->execute([$key, $value]);
    whSettings(true);
}

/** Audit trail for every admin write (§13). */
function whAudit(string $action, ?string $target = null, string $detail = ''): void
{
    try {
        $actor = (string) ($_SESSION['dashboard_username'] ?? $_SESSION['admin_username'] ?? 'admin');
        whDb()->prepare('INSERT INTO wh_admin_log(actor,action,target,detail) VALUES(?,?,?,?)')
              ->execute([mb_substr($actor, 0, 64), mb_substr($action, 0, 48),
                         $target !== null ? mb_substr($target, 0, 64) : null, mb_substr($detail, 0, 255)]);
    } catch (Throwable $e) { error_log('Hub audit: ' . $e->getMessage()); }
}
