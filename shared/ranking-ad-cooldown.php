<?php
declare(strict_types=1);

/** Ranking-only limits per account/app, across boards/devices; days are Manila. $gap = seconds between two ranking
 *  videos (600 for Learnify and Hearnify; Pald Earn passes its own since 2026-10-30). */
function waizRankingAdState(PDO $db, string $app, int $uid, int $gap = 600): array
{
    $gap = max(30, min(3600, $gap));
    [$table, $stamp, $filter, $utc] = match ($app) {
        'learnify' => ['monetag_app_claims', 'consumed_at', "claim_type='rank_boost' AND status='consumed'", false],
        'hearnify' => ['hf_ad_claims', 'consumed_at', "placement='rank_boost' AND status='consumed'", false],
        // Pald Earn: a ranking ad is a Monetag + AdsGram pair; only the video that completes it counts (ad_unit=1).
        'paldearn' => ['pe_ad_attempts_v2', 'valued_at', "placement='lounge' AND ranking_game IS NOT NULL AND ranking_game<>'' AND status='credited' AND ad_unit=1", true],
        default => throw new InvalidArgumentException('Unknown ranking app.'),
    };
    $clock = $db->query('SELECT UNIX_TIMESTAMP() AS epoch, TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW()) AS clock_offset')->fetch(PDO::FETCH_ASSOC);
    $now = (int) $clock['epoch'];
    $offset = $utc ? 0 : (int) $clock['clock_offset'];
    $start = (new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone('Asia/Manila'))->setTime(0, 0);
    $reset = $start->modify('+1 day')->getTimestamp();
    $state = ['daily_limit'=>10, 'daily_used'=>0, 'daily_remaining'=>10, 'daily_reset_at'=>$reset,
        'cooldown_seconds'=>0, 'cooldown_until'=>$now, 'cooldown_period_seconds'=>$gap];
    if ($uid <= 0) return $state;
    try {
        // PaldEarn already holds the profile lock; a locking read also avoids
        // an older transaction snapshot after waiting for another completion.
        $lock = $db->inTransaction() ? ' FOR UPDATE' : '';
        $q = $db->prepare("SELECT MAX({$stamp}) AS last_watch,
            COUNT(CASE WHEN {$stamp}>=? AND {$stamp}<? THEN 1 END) AS used_today
            FROM {$table} WHERE user_id=? AND {$filter}{$lock}");
        $q->execute([gmdate('Y-m-d H:i:s', $start->getTimestamp()+$offset), gmdate('Y-m-d H:i:s', $reset+$offset), $uid]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
    }
    catch (PDOException $e) {
        // A new installation has no watches until its ad schema is initialized.
        if ((int) ($e->errorInfo[1] ?? 0) === 1146) return $state;
        throw $e;
    }
    $state['daily_used'] = (int) $row['used_today'];
    $state['daily_remaining'] = max(0, 10-$state['daily_used']);
    if ($row['last_watch']) {
        $last = (new DateTimeImmutable($row['last_watch'], new DateTimeZone('UTC')))->getTimestamp()-$offset;
        $state['cooldown_seconds'] = min($gap, max(0, $last+$gap-$now));
        $state['cooldown_until'] = $now+$state['cooldown_seconds'];
    }
    return $state;
}

function waizRankingAdCooldown(PDO $db, string $app, int $uid): int
{
    return waizRankingAdState($db, $app, $uid)['cooldown_seconds'];
}

/** Used before both issuing a token and consuming a previously issued token. */
function waizRankingAdBlocked(array $state): ?array
{
    if ($state['daily_remaining'] <= 0) return ['ok'=>false, 'daily_limit_reached'=>true, 'ads_exhausted'=>true,
        'msg'=>'All 10 ranking videos are used today. New watches unlock at midnight (Manila).'] + $state;
    if ($state['cooldown_seconds'] > 0) return ['ok'=>false, 'cooldown'=>true, 'ads_cooldown'=>true,
        'seconds_left'=>$state['cooldown_seconds'], 'msg'=>'Next ranking video in '.$state['cooldown_seconds'].'s.'] + $state;
    return null;
}

/** Serialize issuing and consuming rank tokens; two devices cannot beat the gap. */
function waizWithRankingAdLock(PDO $db, string $app, int $uid, callable $work): array
{
    $name = 'rank_ad_' . substr(hash('sha256', (string) $db->query('SELECT DATABASE()')->fetchColumn() . ':' . $app . ':' . $uid), 0, 48);
    $q = $db->prepare('SELECT GET_LOCK(?, 3)');
    $q->execute([$name]);
    if ((int) $q->fetchColumn() !== 1) {
        return ['ok'=>false, 'ads_cooldown'=>true, 'cooldown'=>true, 'seconds_left'=>1,
                'cooldown_seconds'=>1, 'msg'=>'Your ranking ad is being checked. Try again in a moment.'];
    }
    try { return $work(); }
    finally { $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$name]); }
}
