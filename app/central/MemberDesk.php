<?php
declare(strict_types=1);

/** Narrow, read-only projection of the three native accounts. No conversion or credit methods. */
final class MemberDesk
{
    private const SLOTS = ['learnify' => 'learn', 'hearnify' => 'hear', 'paldearn' => 'pald'];
    private const LOOKUP = [
        'learn' => 'SELECT id,points,waiz_cash AS cash,user_code AS code FROM users
                    WHERE COALESCE(NULLIF(telegram_id,0),NULLIF(tg_user_id,0)) = ? ORDER BY id DESC LIMIT 1',
        'hear' => 'SELECT id,points_balance AS points,cash_balance AS cash FROM hf_users WHERE telegram_id = ? LIMIT 1',
        'pald' => 'SELECT u.id,u.points,p.ref_code AS code FROM pe_users u LEFT JOIN pe_profiles p ON p.user_id=u.id
                   WHERE u.tg_id = ? LIMIT 1'
    ];
    private const INVITES = [
        'learn' => 'SELECT COUNT(*) FROM users WHERE referred_by=?',
        'hear' => 'SELECT COUNT(*) FROM hf_referrals WHERE inviter_user_id=?',
        'pald' => 'SELECT COUNT(*) FROM pe_referrals WHERE inviter_id=?'
    ];
    private const CLAIMS = [
        'learn' => 'SELECT COUNT(DISTINCT bonus_id) FROM waiz_custom_bonus_claims WHERE user_id=?',
        'hear' => 'SELECT COUNT(DISTINCT card_key) FROM hf_bonus_claims WHERE user_id=? AND claimed_at IS NOT NULL',
        'pald' => "SELECT COUNT(*) FROM pe_ledger WHERE user_id=? AND kind='ad_bonus'"
    ];

    private static function countRows(PDO $db, string $sql, int $id): ?int
    {
        try {
            $query = $db->prepare($sql);
            $query->execute([$id]);
            $count = $query->fetchColumn();
            return is_numeric($count) ? (int)$count : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    public static function read(int $telegram, array $rows, callable $connect, callable $maintenance): array
    {
        if ($telegram < 1) throw new InvalidArgumentException('Verified account required');
        $catalog = array_column($rows, null, 'slug');
        if (!isset($catalog['learnify']) && isset($catalog['waizearn'])) $catalog['learnify'] = $catalog['waizearn'];
        $result = [];
        foreach (self::SLOTS as $slug => $key) {
            $row = $catalog[$slug] ?? null;
            if (!$row || empty($row['is_active'])) continue;
            $name = ltrim((string)$row['bot_username'], '@');
            $usable = preg_match('/^[a-zA-Z0-9_]{5,32}$/D',$name) && $row['status'] === 'active'
                && !$maintenance($slug);
            $main = 'https://t.me/' . $name . '?startapp=';
            $out = ['linked'=>false];
            if ($usable) {
                // Launch and referral payloads have different parsers. Do not append the viewer ID to a plain launch.
                $out['open'] = whDeepLink($row, 0);
                if (!empty($row['startapp_enabled'])) $out['tutorial'] = $main . 'tutorial';
            }
            try {
                $db = $connect($key);
                $query = $db->prepare(self::LOOKUP[$key]);
                $query->execute([$telegram]);
                $person = $query->fetch(PDO::FETCH_ASSOC);
                if ($person) {
                    $account = (int)$person['id'];
                    $out['linked'] = true;
                    $out['points'] = is_numeric($person['points']) ? (int)$person['points'] : null;
                    if (isset($person['cash']) && is_numeric($person['cash'])) $out['cash'] = (float)$person['cash'];
                    $out['referrals'] = self::countRows($db, self::INVITES[$key], $account);
                    $out['claims'] = self::countRows($db, self::CLAIMS[$key], $account);
                    $code = (string)($person['code'] ?? '');
                    $param = match($key) {
                        'learn' => preg_match('/^[a-zA-Z0-9]{4,32}$/D', $code) ? $code : '',
                        'hear' => $telegram >= 1000 ? 'ref_'.$telegram : '',
                        'pald' => preg_match('/^[a-f0-9]{32}$/D', $code) ? 'ref_'.$code : '',
                    };
                    if ($usable && !empty($row['startapp_enabled']) && $param !== '') $out['invite'] = $main . $param;
                }
            } catch (Throwable $e) {
                // Omit unavailable data, including during a single-app outage.
                error_log('Member desk could not read ' . $slug);
            }
            $result[$key] = $out;
        }
        return $result;
    }
}

