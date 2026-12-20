<?php
declare(strict_types=1);

/**
 * SONG BOOSTS — raising what one specific song pays.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 *  WHAT IT IS FOR
 * ─────────────────────────────────────────────────────────────────────────────
 * A song starts carrying the week. The operator puts a boost on it, and from
 * that moment everyone who listens to that song earns more — the player shows
 * the raised figure on the ring BEFORE the listener presses play, because a
 * bonus nobody notices changes nobody's behaviour.
 *
 * Two dials, applied as `(base * multiplier) + bonus_points`:
 *   - multiplier   x2 on a song that is already working
 *   - bonus_points +25 flat, which reads as "+50" beside a 25-point base
 * Either alone does the obvious thing; together they compose.
 *
 * Songs are Audius tracks, keyed "audius:<track id>" (listener uploads were
 * removed 2026-09-11; boosts left on old uploads simply never match again).
 *
 * ─────────────────────────────────────────────────────────────────────────────
 *  THE RULE THAT KEEPS IT SAFE
 * ─────────────────────────────────────────────────────────────────────────────
 * THE BOOST IS FROZEN WHEN THE LISTEN STARTS. It is written onto the cycle at
 * start() and read back at claim(). Without that, switching a boost off
 * mid-song would pay someone less than the number they were shown, and
 * switching one on would pay more than the song was worth when they began. It
 * also means a payout can still be explained months later, after the boost
 * itself is gone.
 *
 * The ceilings (`boost_max_multiplier`, `boost_max_bonus`) are enforced here
 * rather than in the dashboard form, so no admin screen, import or stray SQL
 * can set a song to a value the ad revenue cannot fund.
 */
final class TrackBoostService
{
    /** Clamped ceilings. Enforced on the way in AND on the way out. */
    private static function maxMultiplier(): float
    {
        return max(1.0, min(20.0, (float) (hfSettings()['boost_max_multiplier'] ?? 5)));
    }

    private static function maxBonus(): int
    {
        return max(0, min(5000, (int) (hfSettings()['boost_max_bonus'] ?? 200)));
    }

    /* ===================================================================== */
    /*  READING                                                               */
    /* ===================================================================== */

    /**
     * The live boost on one song, or null.
     *
     * "Live" means switched on and inside its window. An expired boost is left
     * in the table rather than deleted so the operator can see what ran.
     */
    public static function forTrack(string $provider, string $trackId): ?array
    {
        if (!hfHasDatabase() || $trackId === '') return null;
        try {
            $q = getHearnifyDB()->prepare(
                'SELECT * FROM hf_track_boosts
                  WHERE provider = ? AND track_id = ? AND is_active = 1
                    AND starts_at <= NOW() AND (ends_at IS NULL OR ends_at > NOW())
                  LIMIT 1');
            $q->execute([$provider, $trackId]);
            $row = $q->fetch(PDO::FETCH_ASSOC);
            return $row ? self::shape($row) : null;
        } catch (Throwable $e) {
            error_log('TrackBoost forTrack: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Every live boost, keyed "provider:track_id".
     * One query, because the catalogue paints up to 80 rows at a time and a
     * lookup per row would be 80 round trips on a shared host.
     */
    public static function liveMap(): array
    {
        static $map = null;
        if ($map !== null) return $map;
        if (!hfHasDatabase()) return $map = [];
        try {
            $rows = getHearnifyDB()->query(
                'SELECT * FROM hf_track_boosts
                  WHERE is_active = 1 AND starts_at <= NOW()
                    AND (ends_at IS NULL OR ends_at > NOW())')->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $out = [];
            foreach ($rows as $r) {
                $out[$r['provider'] . ':' . $r['track_id']] = self::shape($r);
            }
            return $map = $out;
        } catch (Throwable $e) {
            error_log('TrackBoost liveMap: ' . $e->getMessage());
            return $map = [];
        }
    }

    private static function shape(array $r): array
    {
        $mult  = max(1.0, min(self::maxMultiplier(), (float) $r['multiplier']));
        $bonus = max(0, min(self::maxBonus(), (int) $r['bonus_points']));
        return [
            'id'         => (int) $r['id'],
            'provider'   => (string) $r['provider'],
            'track_id'   => (string) $r['track_id'],
            'multiplier' => $mult,
            'bonus'      => $bonus,
            'note'       => (string) $r['note'],
            'ends_at'    => $r['ends_at'] ? (string) $r['ends_at'] : null,
            'label'      => self::label($mult, $bonus),
        ];
    }

    /** How the boost is described on the card: "2x", "+25", or "2x +25". */
    private static function label(float $mult, int $bonus): string
    {
        $parts = [];
        if ($mult > 1.0) $parts[] = rtrim(rtrim(number_format($mult, 2, '.', ''), '0'), '.') . '×';
        if ($bonus > 0)  $parts[] = '+' . number_format($bonus);
        return $parts ? implode(' ', $parts) : '';
    }

    /* ===================================================================== */
    /*  APPLYING                                                              */
    /* ===================================================================== */

    /**
     * What one cycle pays, given the base and the boost frozen at start().
     * Ceilings are re-applied here: a row edited directly in the database still
     * cannot pay past the cap.
     */
    public static function reward(int $base, float $multiplier = 1.0, int $bonus = 0): int
    {
        $multiplier = max(1.0, min(self::maxMultiplier(), $multiplier));
        $bonus      = max(0, min(self::maxBonus(), $bonus));
        return max(0, (int) floor($base * $multiplier) + $bonus);
    }

    /* ===================================================================== */
    /*  THE OPERATOR'S SIDE                                                   */
    /* ===================================================================== */

    /**
     * Songs worth looking at.
     *
     * Without a query: songs already carrying a boost, then what listeners
     * actually played today and this week, then the operator's featured music
     * (even before anyone has played it). The operator boosts what is already
     * moving, not what they guessed would move. With a query: any song on
     * Audius.
     */
    public static function candidates(int $limit = 40, string $query = ''): array
    {
        if (!hfHasDatabase()) return [];
        try {
            $rows  = [];
            $query = trim($query);
            if ($query !== '') {
                foreach (AudiusMusicProvider::make()->searchTracks($query, min(40, max(1, $limit))) as $t) {
                    $rows[(string) $t['track_id']] = self::candidate($t, 0, 0);
                }
            } else {
                $db = getHearnifyDB();
                CatalogueService::ensureSchema($db);
                $boosted = $db->query(
                    "SELECT b.track_id, m.title, m.artist, m.artwork_url, m.duration
                       FROM hf_track_boosts b
                       LEFT JOIN hf_track_meta m ON m.provider = b.provider AND m.track_id = b.track_id
                      WHERE b.provider = 'audius' AND b.is_active = 1 AND (b.ends_at IS NULL OR b.ends_at > NOW())")
                    ->fetchAll(PDO::FETCH_ASSOC) ?: [];
                foreach ($boosted as $r) $rows[(string) $r['track_id']] = self::candidate($r, 0, 0);

                $q = $db->prepare(
                    "SELECT m.track_id, m.title, m.artist, m.artwork_url, m.duration, x.plays_today, x.plays_week
                       FROM (SELECT track_id,
                                    SUM(started_at >= CURDATE()) AS plays_today,
                                    COUNT(*)                     AS plays_week
                               FROM hf_listen_sessions
                              WHERE provider = 'audius' AND started_at >= NOW() - INTERVAL 7 DAY
                              GROUP BY track_id) x
                       JOIN hf_track_meta m ON m.provider = 'audius' AND m.track_id = x.track_id
                      ORDER BY x.plays_today DESC, x.plays_week DESC
                      LIMIT ?");
                $q->bindValue(1, max(1, $limit), PDO::PARAM_INT);
                $q->execute();
                foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                    $id = (string) $r['track_id'];
                    $rows[$id] = self::candidate($r, (int) $r['plays_today'], (int) $r['plays_week'])
                        + ($rows[$id] ?? []);
                }
                foreach (AudiusMusicProvider::make()->featuredTracks(30) as $t) {
                    $id = (string) $t['track_id'];
                    if (isset($rows[$id])) { $rows[$id]['featured'] = true; continue; }
                    $rows[$id] = self::candidate($t, 0, 0);
                }
            }

            $live = self::liveMap();
            $base = (int) (hfSettings()['points_per_listen_cycle'] ?? 25);
            foreach ($rows as &$r) {
                $b = $live['audius:' . $r['track_id']] ?? null;
                $r['boost']     = $b;
                $r['pays']      = $b ? self::reward($base, $b['multiplier'], $b['bonus']) : $base;
                $r['base_pays'] = $base;
            }
            unset($r);
            return array_values($rows);
        } catch (Throwable $e) {
            error_log('TrackBoost candidates: ' . $e->getMessage());
            return [];
        }
    }

    private static function candidate(array $t, int $today, int $week): array
    {
        return [
            'provider'    => 'audius',
            'track_id'    => (string) ($t['track_id'] ?? ''),
            'title'       => (string) (($t['title'] ?? '') ?: 'Untitled'),
            'artist'      => (string) ($t['artist'] ?? ''),
            'artwork_url' => (string) ($t['artwork_url'] ?? ''),
            'duration'    => (int) ($t['duration'] ?? 0),
            'plays_today' => $today,
            'plays_week'  => $week,
            'featured'    => !empty($t['featured']),
        ];
    }

    /**
     * Create or update one song's boost.
     *
     * Upserts on (provider, track_id) so a song can only ever hold one boost —
     * "what is this song worth" must have exactly one answer.
     */
    public static function save(array $in, string $by = 'admin'): array
    {
        if (!hfHasDatabase()) throw new DomainException('DATABASE_REQUIRED');
        $provider = substr(trim((string) ($in['provider'] ?? 'audius')), 0, 30) ?: 'audius';
        $trackId  = substr(trim((string) ($in['track_id'] ?? '')), 0, 191);
        if ($trackId === '' || !preg_match('/^[A-Za-z0-9_-]{1,191}$/', $trackId)) throw new DomainException('INVALID_TRACK');

        $mult  = max(1.0, min(self::maxMultiplier(), (float) ($in['multiplier'] ?? 1)));
        $bonus = max(0, min(self::maxBonus(), (int) ($in['bonus_points'] ?? 0)));
        // A boost that multiplies by one and adds nothing is not a boost.
        if ($mult <= 1.0 && $bonus <= 0) throw new DomainException('BOOST_EMPTY');

        $note   = substr(trim((string) ($in['note'] ?? '')), 0, 120);
        $ends   = trim((string) ($in['ends_at'] ?? ''));
        $endsAt = $ends === '' ? null : date('Y-m-d H:i:s', strtotime($ends) ?: time());
        $active = !empty($in['is_active']) ? 1 : 0;

        getHearnifyDB()->prepare(
            'INSERT INTO hf_track_boosts
                (provider,track_id,upload_id,multiplier,bonus_points,note,ends_at,is_active,created_by)
             VALUES (?,?,NULL,?,?,?,?,?,?)
             ON DUPLICATE KEY UPDATE
                multiplier=VALUES(multiplier), bonus_points=VALUES(bonus_points), note=VALUES(note),
                ends_at=VALUES(ends_at), is_active=VALUES(is_active)')
           ->execute([$provider, $trackId, $mult, $bonus, $note, $endsAt, $active, substr($by, 0, 60)]);

        return self::forTrack($provider, $trackId)
            ?? ['provider' => $provider, 'track_id' => $trackId, 'multiplier' => $mult,
                'bonus' => $bonus, 'label' => self::label($mult, $bonus), 'note' => $note];
    }

    /** Switch a boost off. The row stays so the operator can see what ran. */
    public static function disable(string $provider, string $trackId): bool
    {
        if (!hfHasDatabase()) return false;
        $q = getHearnifyDB()->prepare(
            'UPDATE hf_track_boosts SET is_active = 0 WHERE provider = ? AND track_id = ?');
        $q->execute([$provider, $trackId]);
        return $q->rowCount() > 0;
    }

    /** Every boost ever set, newest first — the operator's history view. */
    public static function all(int $limit = 60): array
    {
        if (!hfHasDatabase()) return [];
        try {
            CatalogueService::ensureSchema();
            $q = getHearnifyDB()->prepare(
                "SELECT b.*, m.title, m.artist
                   FROM hf_track_boosts b
                   LEFT JOIN hf_track_meta m ON m.provider = b.provider AND m.track_id = b.track_id
                  ORDER BY b.is_active DESC, b.updated_at DESC
                  LIMIT ?");
            $q->bindValue(1, max(1, $limit), PDO::PARAM_INT);
            $q->execute();
            return $q->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }
}
