<?php
declare(strict_types=1);

/**
 * Audius — Hearnify's music catalogue.
 *
 * Every song a listener hears comes from the Audius network through this class:
 * trending, search, the operator's own featured artists and playlists, and the
 * stream itself. Listening rewards (ListeningService) treat an Audius track like
 * any other: the server verifies the minute, the listener claims it.
 *
 * CREDENTIALS. The developer app's API key and bearer token live in
 * protected/audius.local.php (server-only). They are sent from PHP and never
 * reach the browser: the player asks api/stream.php, which answers with a
 * signed, short-lived content-node URL.
 *
 * CACHE. Each Audius call costs ~1.5 s from shared hosting, so responses are
 * cached on disk (15 min; stale copies are served if Audius is unreachable) and
 * the cache directory is swept so a search box can never leak inodes.
 */
final class AudiusMusicProvider implements MusicProviderInterface
{
    private const CACHE_TTL = 900;

    public function __construct(
        private readonly string $baseUrl = 'https://api.audius.co/v1',
        private readonly string $apiKey = '',
        private readonly string $bearerToken = '',
        private readonly string $appName = 'Hearnify'
    ) {}

    /** The provider exactly as configured (config/app.php + protected/audius.local.php). */
    public static function make(): self
    {
        return new self(
            (string) hfConfig('audius_api_base', 'https://api.audius.co/v1'),
            (string) hfConfig('audius_api_key', ''),
            (string) hfConfig('audius_bearer_token', ''),
            (string) hfConfig('audius_app_name', 'Hearnify')
        );
    }

    /**
     * One GET against the Audius API. Returns the decoded `data` member — a list
     * for collections, an object for a single resource, a string for a stream
     * URL — or null when nothing usable came back.
     */
    private function call(string $path, array $params = [], int $ttl = self::CACHE_TTL): mixed
    {
        if (!function_exists('hfAudiusEnabled') || !hfAudiusEnabled()) return null;
        if ($this->apiKey !== '') $params['api_key'] = $this->apiKey;
        $params['app_name'] = $this->appName;
        $url = rtrim($this->baseUrl, '/') . '/' . ltrim($path, '/') . '?' . http_build_query($params);

        $cacheDir  = HEARNIFY_ROOT . '/storage/cache';
        $cacheFile = $cacheDir . '/audius_' . sha1($url) . '.json';
        if ($ttl > 0 && is_file($cacheFile) && (time() - (int) filemtime($cacheFile)) < $ttl) {
            $cached = json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($cached) && array_key_exists('data', $cached)) return $cached['data'];
        }
        /*
         * Stale-while-revalidate. The song list is the first thing a listener
         * waits for, and a cold call to Audius takes ~4 s. Where the server can
         * finish the response early (LiteSpeed on Hostinger, PHP-FPM), a copy
         * under a day old is answered at once and refreshed after the listener
         * already has it. The file's time is bumped first so a burst of opens
         * refreshes it once, not once each.
         */
        static $refreshing = [];
        $canDetach = function_exists('litespeed_finish_request') || function_exists('fastcgi_finish_request');
        if ($ttl > 0 && $canDetach && is_file($cacheFile) && (time() - (int) filemtime($cacheFile)) < 86400 && !isset($refreshing[$cacheFile])) {
            $stale = json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($stale) && array_key_exists('data', $stale) && $stale['data'] !== null) {
                $refreshing[$cacheFile] = true;
                @touch($cacheFile);
                register_shutdown_function(function () use ($path, $params, $cacheFile): void {
                    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
                    if (function_exists('litespeed_finish_request')) litespeed_finish_request();
                    elseif (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
                    @touch($cacheFile, time() - self::CACHE_TTL - 1);   // expired again, so this refresh actually fetches
                    try { $this->call($path, $params); } catch (Throwable $e) { error_log('Audius refresh: ' . $e->getMessage()); }
                });
                return $stale['data'];
            }
        }

        // A lookup that just came back empty or failed (a connected account with
        // no tracks, a handle that does not exist, Audius down) is remembered for
        // ten minutes. It used to be retried on EVERY app open: the featured
        // list alone cost ~1 s per listener while returning nothing.
        $missFile = $cacheFile . '.miss';
        if ($ttl > 0 && is_file($missFile) && (time() - (int) filemtime($missFile)) < 600) return null;

        $headers = "Accept: application/json\r\nUser-Agent: Hearnify/2.0\r\n";
        if ($this->bearerToken !== '') $headers .= 'Authorization: Bearer ' . $this->bearerToken . "\r\n";
        // Catalogue is part of app startup.  A six-second upstream stall made
        // the whole Mini App look empty; stale cache (below) is preferable and
        // a later search can retry the provider.
        $context = stream_context_create(['http' => ['timeout' => 3, 'ignore_errors' => true, 'header' => $headers]]);
        $body = @file_get_contents($url, false, $context);
        $status = 0;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) $status = (int) $m[1];
        }
        $decoded = ($body !== false && $status >= 200 && $status < 300) ? json_decode($body, true) : null;
        $data = is_array($decoded) && array_key_exists('data', $decoded) ? $decoded['data'] : null;

        if ($data === null || $data === [] || $data === '') {
            // Audius slow or down: a stale copy beats an empty player.
            if (is_file($cacheFile)) {
                $stale = json_decode((string) @file_get_contents($cacheFile), true);
                if (is_array($stale) && array_key_exists('data', $stale)) return $stale['data'];
            }
            if ($status >= 400) error_log("Audius {$path}: HTTP {$status}");
            if ($ttl > 0) { if (!is_dir($cacheDir)) @mkdir($cacheDir, 0775, true); @touch($missFile); }
            return null;
        }
        if (is_file($missFile)) @unlink($missFile);
        if ($ttl > 0) {
            if (!is_dir($cacheDir)) @mkdir($cacheDir, 0775, true);
            @file_put_contents($cacheFile, json_encode(['data' => $data], JSON_UNESCAPED_SLASHES), LOCK_EX);
            // The key is a hash of the URL, so the directory grows with every
            // distinct search. Sweep it occasionally — cheap, never fatal.
            $gc = dirname(__DIR__, 2) . '/shared/filecache.php';
            if (is_file($gc)) {
                require_once $gc;
                if (function_exists('waizMaybeSweepCache')) waizMaybeSweepCache($cacheDir, 'audius_', 86400, 500);
            }
        }
        return $data;
    }

    /** @return list<array> */
    private function list(string $path, array $params = [], int $ttl = self::CACHE_TTL): array
    {
        $data = $this->call($path, $params, $ttl);
        return is_array($data) && array_is_list($data) ? $data : [];
    }

    public function searchTracks(string $query, int $limit = 12): array
    {
        return $this->tracks($this->list('tracks/search', ['query' => $query, 'limit' => min(max(1, $limit), 50)]));
    }

    public function searchPlaylists(string $query, int $limit = 8): array
    {
        return array_map([$this, 'normalizeCollection'], $this->list('playlists/search', ['query' => $query, 'limit' => min($limit, 20)]));
    }

    public function getTrack(string $id): ?array
    {
        $data = $this->call('tracks/' . rawurlencode($id));
        return is_array($data) && !array_is_list($data) ? $this->normalizeTrack($data) : null;
    }

    public function getPlaylist(string $id): ?array
    {
        $data = $this->call('playlists/' . rawurlencode($id));
        if (is_array($data) && array_is_list($data)) $data = $data[0] ?? null;
        return is_array($data) ? $this->normalizeCollection($data) : null;
    }

    public function getPlaylistTracks(string $id, int $limit = 20): array
    {
        return array_slice($this->tracks($this->list('playlists/' . rawurlencode($id) . '/tracks')), 0, $limit);
    }

    /** Trending this week (or month / year / allTime), optionally one genre. */
    public function getTrending(int $limit = 12, string $genre = '', string $time = 'week'): array
    {
        $params = ['limit' => min(max(1, $limit), 100), 'time' => in_array($time, ['week', 'month', 'year', 'allTime'], true) ? $time : 'week'];
        if ($genre !== '') $params['genre'] = $genre;
        return $this->tracks($this->list('tracks/trending', $params));
    }

    public function getUserByHandle(string $handle): ?array
    {
        $handle = ltrim(trim($handle), '@');
        if ($handle === '' || !preg_match('/^[A-Za-z0-9_.-]{1,60}$/', $handle)) return null;
        $data = $this->call('users/handle/' . rawurlencode($handle), [], 86400);
        return is_array($data) && !empty($data['id']) ? $data : null;
    }

    public function getUserTracks(string $userId, int $limit = 30): array
    {
        if (!preg_match('/^[A-Za-z0-9]{1,40}$/', $userId)) return [];
        return $this->tracks($this->list('users/' . rawurlencode($userId) . '/tracks', ['limit' => min(max(1, $limit), 100), 'sort' => 'date']));
    }

    /**
     * The operator's own music, first in every listener's queue.
     *
     * Sources come from the dashboard (hf_reward_settings.audius_featured): one
     * per line or comma — an Audius handle (@hearnify), a profile URL
     * (https://audius.co/hearnify), a playlist (playlist:AbC12) or a single
     * song (track:XyZ9). The dashboard resolves pasted playlist and song links
     * to those ids. The account connected with "Log in with Audius" is always
     * included, first.
     */
    public function featuredTracks(int $limit = 40): array
    {
        $settings = hfSettings();
        $sources = preg_split('/[\s,]+/', (string) ($settings['audius_featured'] ?? '')) ?: [];
        $connected = trim((string) ($settings['audius_account_id'] ?? ''));
        $out = [];
        if ($connected !== '') $out = array_merge($out, $this->getUserTracks($connected, $limit));
        foreach ($sources as $source) {
            $source = trim($source);
            if ($source === '') continue;
            if (preg_match('~^playlist:([A-Za-z0-9]{1,40})$~', $source, $m)) {
                $out = array_merge($out, $this->getPlaylistTracks($m[1], $limit));
                continue;
            }
            if (preg_match('~^track:([A-Za-z0-9]{1,40})$~', $source, $m)) {
                $one = $this->getTrack($m[1]);
                if ($one && $one['is_streamable']) $out[] = $one;
                continue;
            }
            if (preg_match('~audius\.co/([A-Za-z0-9_.-]{1,60})/?$~i', $source, $m)) $source = $m[1];
            $user = $this->getUserByHandle($source);
            if ($user) $out = array_merge($out, $this->getUserTracks((string) $user['id'], $limit));
        }
        // One copy of each song, featured flag on, capped.
        $seen = [];
        $unique = [];
        foreach ($out as $t) {
            if (isset($seen[$t['track_id']])) continue;
            $seen[$t['track_id']] = true;
            $unique[] = ['featured' => true] + $t;
            if (count($unique) >= $limit) break;
        }
        return $unique;
    }

    /**
     * The signed content-node URL for one stream, or null. Cached for five
     * minutes: long enough to absorb a seek storm, far shorter than the
     * signature's lifetime.
     */
    public function signedStreamUrl(string $id): ?string
    {
        if (!preg_match('/^[A-Za-z0-9]{1,40}$/', $id)) return null;
        $url = $this->call('tracks/' . rawurlencode($id) . '/stream', ['no_redirect' => 'true'], 300);
        if (!is_string($url) || !preg_match('~^https://~i', $url)) return null;
        return $url;
    }

    public function getStreamUrl(string $id): ?string
    {
        return rtrim((string) hfConfig('base_path', '/waiz/hearnify'), '/') . '/api/stream.php?track=' . rawurlencode($id);
    }

    public function isRewardEligible(array $track): bool
    {
        if (!self::streamable($track)) return false;
        if (!(bool) hfConfig('reward_only_approved_tracks', false)) return (bool) hfConfig('audius_reward_eligible_default', true);
        return !empty($track['hearnify_reward_approved']);
    }

    private static function streamable(array $track): bool
    {
        if (empty($track['id'])) return false;
        if (array_key_exists('is_streamable', $track) && $track['is_streamable'] === false) return false;
        if (!empty($track['is_delete']) || !empty($track['is_unlisted'])) return false;
        return ($track['access']['stream'] ?? true) !== false;
    }

    /** @param list<array> $rows */
    private function tracks(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row) || empty($row['id'])) continue;
            $t = $this->normalizeTrack($row);
            if ($t['is_streamable']) $out[] = $t;
        }
        return $out;
    }

    public function normalizeTrack(array $track): array
    {
        $art = is_array($track['artwork'] ?? null) ? $track['artwork'] : [];
        $streamable = self::streamable($track);
        $eligible = $this->isRewardEligible($track);
        return [
            'provider' => 'audius', 'track_id' => (string) ($track['id'] ?? ''),
            'title' => (string) ($track['title'] ?? 'Untitled'), 'artist' => (string) ($track['user']['name'] ?? 'Unknown artist'),
            'artist_handle' => (string) ($track['user']['handle'] ?? ''),
            'artwork_url' => (string) ($art['480x480'] ?? $art['150x150'] ?? ''), 'duration' => (int) ($track['duration'] ?? 0),
            'stream_url' => $this->getStreamUrl((string) ($track['id'] ?? '')), 'genre' => (string) ($track['genre'] ?? ''),
            'plays' => (int) ($track['play_count'] ?? 0),
            'is_streamable' => $streamable, 'reward_eligible' => $eligible,
            'restriction_reason' => !$streamable ? 'This Audius track is access-gated.' : ($eligible ? null : 'Listening rewards are not enabled for this track.'),
        ];
    }

    public function normalizeCollection(array $item): array
    {
        $art = is_array($item['artwork'] ?? null) ? $item['artwork'] : [];
        return [
            'provider' => 'audius',
            'collection_id' => (string) ($item['id'] ?? ''),
            'title' => (string) ($item['playlist_name'] ?? 'Untitled collection'),
            'artist' => (string) ($item['user']['name'] ?? 'Unknown artist'),
            'artwork_url' => (string) ($art['480x480'] ?? $art['150x150'] ?? ''),
            'is_album' => (bool) ($item['is_album'] ?? false),
            'track_count' => (int) ($item['track_count'] ?? count($item['playlist_contents'] ?? [])),
        ];
    }
}
