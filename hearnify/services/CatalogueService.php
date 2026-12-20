<?php
declare(strict_types=1);

/**
 * What Hearnify plays.
 *
 * The music itself comes from Audius (AudiusMusicProvider). This service owns
 * the three things Audius cannot know about THIS app:
 *
 *   SERVED     Every track handed to a listener goes through serve(): it gets
 *              what it pays (its song boost, if any), is remembered in the
 *              session catalogue so listen-start can prove it was really served,
 *              and its title/artist/artwork land in hf_track_meta.
 *   PLAYED     Plays are logged (hf_track_plays), which is what "most played
 *              this week" and "played last" read — from our own tables, so those
 *              lists never cost one Audius call per row.
 *   SEARCHED   Search goes straight to Audius.
 *
 * Listener uploads were removed on 2026-09-11. Their tables (hf_user_uploads,
 * hf_upload_reports) and any audio files already on disk are left untouched for
 * the record; nothing reads them any more.
 */
final class CatalogueService
{
    /** Tracks kept in the session catalogue. Bounded so the session file stays small. */
    private const SESSION_CATALOG_MAX = 240;

    /** Idempotent schema top-up so a missed migration never breaks the app. */
    public static function ensureSchema(?PDO $db = null): void
    {
        static $done = false;
        if ($done || !hfHasDatabase()) return;
        $db = $db ?: getHearnifyDB();
        // DDL implicit-commits in MySQL. Never run it inside a caller's
        // transaction, and only latch the flag once the work actually ran.
        if ($db->inTransaction()) return;
        $done = true;
        try {
            $ready = (int) $db->query("SELECT
                (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('hf_track_plays','hf_track_meta','hf_playlist_saves'))=3
                AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='hf_playlists' AND COLUMN_NAME IN ('save_count','play_count'))=2")->fetchColumn();
            if ($ready === 1) return;
        } catch (Throwable $e) { /* old/incomplete install: run the repair */ }
        $add = static function (PDO $db, string $sql): void {
            try { $db->exec($sql); } catch (Throwable $e) { /* already present */ }
        };
        $add($db, "CREATE TABLE IF NOT EXISTS hf_track_plays (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id BIGINT UNSIGNED NOT NULL, provider VARCHAR(30) NOT NULL DEFAULT 'audius',
            track_id VARCHAR(191) NOT NULL, upload_id BIGINT UNSIGNED NULL,
            played_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, seconds INT UNSIGNED NOT NULL DEFAULT 0,
            INDEX idx_hftp_recent (played_at), INDEX idx_hftp_track (provider, track_id, played_at),
            INDEX idx_hftp_user (user_id, played_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $add($db, "CREATE TABLE IF NOT EXISTS hf_track_meta (
            provider VARCHAR(30) NOT NULL, track_id VARCHAR(191) NOT NULL,
            title VARCHAR(255) NOT NULL DEFAULT '', artist VARCHAR(255) NOT NULL DEFAULT '',
            artist_handle VARCHAR(120) NOT NULL DEFAULT '', artwork_url VARCHAR(500) NOT NULL DEFAULT '',
            genre VARCHAR(60) NOT NULL DEFAULT '', duration INT UNSIGNED NOT NULL DEFAULT 0,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (provider, track_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // Shared playlists (LibraryService::publicPlaylists) still read these.
        $add($db, "ALTER TABLE hf_playlists ADD COLUMN save_count INT UNSIGNED NOT NULL DEFAULT 0");
        $add($db, "ALTER TABLE hf_playlists ADD COLUMN play_count BIGINT UNSIGNED NOT NULL DEFAULT 0");
        $add($db, "CREATE TABLE IF NOT EXISTS hf_playlist_saves (
            playlist_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (playlist_id, user_id), INDEX idx_hfps_user (user_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    /**
     * Hand tracks to a listener.
     *
     * De-duplicates, attaches what each song pays (boost included — the ring
     * shows it before play, and the client never computes a reward itself),
     * remembers the metadata, and registers every track in the session
     * catalogue that listen-start checks against.
     *
     * @param list<array> $tracks normalised tracks (AudiusMusicProvider::normalizeTrack shape)
     * @return list<array>
     */
    public static function serve(array $tracks): array
    {
        $boostMap = TrackBoostService::liveMap();
        $base = (int) (hfSettings()['points_per_listen_cycle'] ?? 25);
        $seen = [];
        $out = [];
        foreach ($tracks as $t) {
            if (!is_array($t)) continue;
            $provider = (string) ($t['provider'] ?? 'audius');
            $id = (string) ($t['track_id'] ?? '');
            $key = $provider . ':' . $id;
            if ($id === '' || isset($seen[$key])) continue;
            $seen[$key] = true;
            $boost = $boostMap[$key] ?? null;
            $t['boost'] = $boost ? ['label' => $boost['label'], 'note' => $boost['note']] : null;
            $t['reward_points'] = $boost ? TrackBoostService::reward($base, $boost['multiplier'], $boost['bonus']) : $base;
            $t['accent'] = $boost ? 'gold' : (!empty($t['featured']) ? 'violet' : 'cyan');
            $out[] = $t;
        }
        if (!$out) return [];
        self::remember($out);

        // The session catalogue: the slim facts listen-start needs, newest last.
        $catalog = (array) ($_SESSION['hf_catalog'] ?? []);
        foreach (array_slice($out, 0, 150) as $t) {
            $k = $t['provider'] . ':' . $t['track_id'];
            unset($catalog[$k]);
            $catalog[$k] = [
                'provider' => (string) $t['provider'], 'track_id' => (string) $t['track_id'],
                'title' => mb_substr((string) ($t['title'] ?? ''), 0, 120),
                'artist' => mb_substr((string) ($t['artist'] ?? ''), 0, 80),
                'duration' => (int) ($t['duration'] ?? 0),
                'is_streamable' => !empty($t['is_streamable']),
                'reward_eligible' => !empty($t['reward_eligible']),
            ];
        }
        $_SESSION['hf_catalog'] = array_slice($catalog, -self::SESSION_CATALOG_MAX, null, true);
        return $out;
    }

    /**
     * Remember what each served track is called, so the most-played and
     * played-last lists can be painted from our own tables. Written once per
     * track per session — a listener browsing Discover costs one INSERT, not one
     * per page view.
     */
    public static function remember(array $tracks): void
    {
        if (!hfHasDatabase() || !$tracks) return;
        $seen = (array) ($_SESSION['hf_meta_seen'] ?? []);
        $params = [];
        $rows = 0;
        foreach ($tracks as $t) {
            $provider = substr((string) ($t['provider'] ?? 'audius'), 0, 30);
            $id = substr((string) ($t['track_id'] ?? ''), 0, 191);
            $key = $provider . ':' . $id;
            if ($id === '' || isset($seen[$key])) continue;
            $seen[$key] = 1;
            array_push($params,
                $provider, $id,
                mb_substr((string) ($t['title'] ?? ''), 0, 255),
                mb_substr((string) ($t['artist'] ?? ''), 0, 255),
                mb_substr((string) ($t['artist_handle'] ?? ''), 0, 120),
                mb_substr((string) ($t['artwork_url'] ?? ''), 0, 500),
                mb_substr((string) ($t['genre'] ?? ''), 0, 60),
                max(0, (int) ($t['duration'] ?? 0)));
            $rows++;
        }
        $_SESSION['hf_meta_seen'] = array_slice($seen, -600, null, true);
        if ($rows === 0) return;
        try {
            self::ensureSchema();
            $marks = implode(',', array_fill(0, $rows, '(?,?,?,?,?,?,?,?)'));
            getHearnifyDB()->prepare(
                "INSERT INTO hf_track_meta(provider,track_id,title,artist,artist_handle,artwork_url,genre,duration)
                 VALUES {$marks}
                 ON DUPLICATE KEY UPDATE title=VALUES(title), artist=VALUES(artist), artist_handle=VALUES(artist_handle),
                    artwork_url=VALUES(artwork_url), genre=VALUES(genre), duration=VALUES(duration)")
                ->execute($params);
        } catch (Throwable $e) {
            error_log('CatalogueService::remember: ' . $e->getMessage());
        }
    }

    /**
     * Record one play. Cheap, fire-and-forget, never breaks playback. The same
     * song from the same listener counts once per 30 seconds, so a skip storm
     * cannot push a track up the most-played list.
     */
    public static function logPlay(int $userId, array $track, int $seconds = 0): void
    {
        if ($userId <= 0 || !hfHasDatabase()) return;
        $provider = substr((string) ($track['provider'] ?? 'audius'), 0, 30);
        $trackId = (string) ($track['track_id'] ?? $track['id'] ?? '');
        if ($provider !== 'audius' || !preg_match('/^[A-Za-z0-9_-]{1,64}$/', $trackId)) return;
        $key = $provider . ':' . $trackId;
        $recent = (array) ($_SESSION['hf_play_logged'] ?? []);
        if (isset($recent[$key]) && time() - (int) $recent[$key] < 30) return;
        $recent[$key] = time();
        $_SESSION['hf_play_logged'] = array_slice($recent, -40, null, true);
        try {
            self::ensureSchema();
            getHearnifyDB()->prepare('INSERT INTO hf_track_plays(user_id,provider,track_id,seconds) VALUES(?,?,?,?)')
                ->execute([$userId, $provider, $trackId, max(0, min(3600, $seconds))]);
        } catch (Throwable $e) {
            error_log('CatalogueService::logPlay: ' . $e->getMessage());
        }
    }

    /**
     * The songs this app's listeners played most inside a window — distinct
     * listeners first, so one person on repeat cannot top the list.
     */
    public static function mostPlayed(int $days = 7, int $limit = 20): array
    {
        if (!hfHasDatabase()) return [];
        self::ensureSchema();
        try {
            $st = getHearnifyDB()->prepare(
                "SELECT m.*, x.plays, x.listeners
                   FROM (SELECT provider, track_id, COUNT(*) AS plays, COUNT(DISTINCT user_id) AS listeners
                           FROM hf_track_plays
                          WHERE provider = 'audius' AND played_at >= NOW() - INTERVAL ? DAY
                          GROUP BY provider, track_id) x
                   JOIN hf_track_meta m ON m.provider = x.provider AND m.track_id = x.track_id
                  ORDER BY x.listeners DESC, x.plays DESC
                  LIMIT ?");
            $st->bindValue(1, max(1, $days), PDO::PARAM_INT);
            $st->bindValue(2, max(1, min(60, $limit)), PDO::PARAM_INT);
            $st->execute();
            return array_map([self::class, 'shape'], $st->fetchAll(PDO::FETCH_ASSOC) ?: []);
        } catch (Throwable $e) {
            error_log('CatalogueService::mostPlayed: ' . $e->getMessage());
            return [];
        }
    }

    /** What this listener played last, so a returning player resumes there. */
    public static function lastPlayed(int $userId, int $limit = 12): array
    {
        if ($userId <= 0 || !hfHasDatabase()) return [];
        self::ensureSchema();
        try {
            $st = getHearnifyDB()->prepare(
                "SELECT m.*, x.last_at
                   FROM (SELECT provider, track_id, MAX(played_at) AS last_at
                           FROM hf_track_plays
                          WHERE user_id = ? AND provider = 'audius'
                          GROUP BY provider, track_id
                          ORDER BY last_at DESC
                          LIMIT ?) x
                   JOIN hf_track_meta m ON m.provider = x.provider AND m.track_id = x.track_id
                  ORDER BY x.last_at DESC");
            $st->bindValue(1, $userId, PDO::PARAM_INT);
            $st->bindValue(2, max(1, min(40, $limit)), PDO::PARAM_INT);
            $st->execute();
            return array_map([self::class, 'shape'], $st->fetchAll(PDO::FETCH_ASSOC) ?: []);
        } catch (Throwable $e) {
            error_log('CatalogueService::lastPlayed: ' . $e->getMessage());
            return [];
        }
    }

    /** Remembered rows shaped exactly like AudiusMusicProvider::normalizeTrack(). */
    private static function shape(array $r): array
    {
        $id = (string) $r['track_id'];
        $eligible = !hfConfig('reward_only_approved_tracks', false) && (bool) hfConfig('audius_reward_eligible_default', true);
        return [
            'provider'      => 'audius',
            'track_id'      => $id,
            'title'         => (string) $r['title'],
            'artist'        => (string) $r['artist'],
            'artist_handle' => (string) ($r['artist_handle'] ?? ''),
            'artwork_url'   => (string) ($r['artwork_url'] ?? ''),
            'duration'      => (int) ($r['duration'] ?? 0),
            'stream_url'    => AudiusMusicProvider::make()->getStreamUrl($id),
            'genre'         => (string) ($r['genre'] ?? ''),
            'plays'         => (int) ($r['plays'] ?? 0),
            'is_streamable' => true,
            'reward_eligible' => $eligible,
            'restriction_reason' => $eligible ? null : 'Listening rewards are not enabled for this track.',
        ];
    }
}
