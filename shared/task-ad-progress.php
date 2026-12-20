<?php
declare(strict_types=1);

/** Restore Learnify's daily-ad task from consumed single-use claims after an interrupted request.
 * Reconcile a maximum, never add a counter: a replay or two concurrent reads cannot count twice.
 */
function waizSyncLearnifyDailyAdProgress(PDO $db, int $uid, string $date, array $row): array
{
    try {
        $end = (new DateTimeImmutable($date, new DateTimeZone('Asia/Manila')))->modify('+1 day')->format('Y-m-d');
        $q = $db->prepare("SELECT COUNT(*) AS watches,MAX(consumed_at) AS last_watch FROM monetag_app_claims
            WHERE user_id=? AND claim_type='daily_ad_watch' AND status='consumed' AND consumed_at>=? AND consumed_at<?");
        $q->execute([$uid, $date . ' 00:00:00', $end . ' 00:00:00']);
        $actual = $q->fetch(PDO::FETCH_ASSOC);
        $count = min(5, (int) ($actual['watches'] ?? 0));
        $last = (string) ($actual['last_watch'] ?? '');
        if ($count <= (int) ($row['ad_watches'] ?? 0) && ($last === '' || $last <= (string) ($row['last_ad_at'] ?? ''))) return $row;
        // The empty-string test stays in PHP: `? <> ''` in SQL compares a bound
        // parameter with a literal, which live MariaDB rejected as an illegal
        // mix of collations — the Daily Mission / Get Code error.
        if ($last !== '') {
            $db->prepare("UPDATE user_daily_missions SET ad_watches=GREATEST(ad_watches,?),waiz_codes=GREATEST(waiz_codes,?),
                last_ad_at=IF(last_ad_at IS NULL OR last_ad_at<?,?,last_ad_at),updated_at=NOW() WHERE user_id=? AND mission_date=?")
                ->execute([$count,$count,$last,$last,$uid,$date]);
        } else {
            $db->prepare("UPDATE user_daily_missions SET ad_watches=GREATEST(ad_watches,?),waiz_codes=GREATEST(waiz_codes,?),
                updated_at=NOW() WHERE user_id=? AND mission_date=?")
                ->execute([$count,$count,$uid,$date]);
        }
        $row['ad_watches'] = max((int) ($row['ad_watches'] ?? 0), $count);
        $row['waiz_codes'] = max((int) ($row['waiz_codes'] ?? 0), $count);
        if ($last > (string) ($row['last_ad_at'] ?? '')) $row['last_ad_at'] = $last;
        return $row;
    } catch (PDOException $e) {
        if ($e->getCode() !== '42S02') throw $e;
        return $row; // The ad ledger has not been installed yet.
    }
}
