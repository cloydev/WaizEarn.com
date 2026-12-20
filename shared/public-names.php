<?php
/**
 * Public names — one masking rule for every app (2026-09-23).
 *
 * A member's name belongs to them. Anywhere another person can read it — a
 * ranking, a leaderboard, a payout proof, a playlist owner, a duel opponent,
 * an announcement image — it is masked to first + stars + last:
 *
 *     juandela  ->  j******a        (operator's rule)
 *     ana       ->  a*a
 *     jo        ->  j*
 *
 * The ONE exception is the person reading it: their own row shows their real
 * name, so `waizMaskPublicName($name, $isSelf)` takes who is looking.
 * A leading "@" is kept, because that is how Telegram handles look.
 */
if (!function_exists('waizMaskPublicName')) {

    function waizMaskPublicName(?string $name, bool $isSelf = false): string
    {
        $name = trim((string) $name);
        if ($name === '') return 'user';
        if ($isSelf) return $name;
        $at = '';
        if (str_starts_with($name, '@')) { $at = '@'; $name = substr($name, 1); }
        $len = mb_strlen($name);
        if ($len === 0) return $at . 'user';
        if ($len === 1) return $at . $name . '*';
        if ($len === 2) return $at . mb_substr($name, 0, 1) . '*';
        // First and last letter stay; everything between becomes stars (max 8,
        // so a very long name cannot stretch a row).
        $stars = str_repeat('*', max(1, min(8, $len - 2)));
        return $at . mb_substr($name, 0, 1) . $stars . mb_substr($name, -1);
    }

    /**
     * The display name of a row that may carry username / first_name, masked
     * unless it belongs to the viewer. `$row` accepts the usual column names.
     */
    function waizPublicRowName(array $row, bool $isSelf = false, string $fallback = 'user'): string
    {
        $username = trim((string) ($row['username'] ?? ''));
        $first = trim((string) ($row['first_name'] ?? $row['name'] ?? ''));
        if ($username !== '') return waizMaskPublicName('@' . ltrim($username, '@'), $isSelf);
        if ($first !== '') return waizMaskPublicName($first, $isSelf);
        return $fallback;
    }
}
