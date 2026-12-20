<?php
declare(strict_types=1);
/**
 * Hearnify content: song boosts, the most-played chart, and listener playlists.
 *
 * The catalogue is Audius (listener uploads were removed 2026-09-11), so there
 * is no audio left to moderate here: the operator boosts songs, reads what the
 * app is actually playing, and tidies shared playlists. Music sources live on
 * the Music Provider page (api/hearnify/audius.php).
 */
require dirname(__DIR__, 2) . '/bootstrap.php';
require dirname(__DIR__, 2) . '/auth.php';

if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') dashJson(['success' => false, 'message' => 'POST required.'], 405);

$input = dashInput();
dashRequireCsrf($input);
$op = (string) ($input['operation'] ?? '');

try {
    if (!hfHasDatabase()) throw new DomainException('Connect the Hearnify database first.');
    $db = getHearnifyDB();

    /* ====================================================================
     *  SONG BOOSTS
     *
     * The list leads with what is ACTUALLY being played today and this week;
     * a search reaches any song on Audius. All the arithmetic and every
     * ceiling live in TrackBoostService, which the app itself pays from — a
     * second copy of that maths here is how the admin screen and the app end
     * up disagreeing about what a song pays.
     * ==================================================================== */
    if ($op === 'boost_candidates') {
        $query = mb_substr(trim((string) ($input['q'] ?? '')), 0, 80);
        dashJson([
            'success'  => true,
            'query'    => $query,
            'rows'     => TrackBoostService::candidates(60, $query),
            'base'     => (int) (hfSettings()['points_per_listen_cycle'] ?? 25),
            'ready'    => hfAudiusEnabled(),
            'caps'     => [
                'multiplier' => (float) (hfSettings()['boost_max_multiplier'] ?? 5),
                'bonus'      => (int) (hfSettings()['boost_max_bonus'] ?? 200),
            ],
        ]);
    }

    if ($op === 'save_boost') {
        $trackId = (string) ($input['track_id'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $trackId)) dashJson(['success' => false, 'message' => 'Choose a song first.'], 422);
        // Remember what the song is called, so the list and the boost history
        // can name it even if no listener has played it yet.
        $title = trim((string) ($input['title'] ?? ''));
        if ($title !== '') {
            CatalogueService::remember([[
                'provider' => 'audius', 'track_id' => $trackId, 'title' => $title,
                'artist' => (string) ($input['artist'] ?? ''), 'artwork_url' => (string) ($input['artwork_url'] ?? ''),
                'duration' => (int) ($input['duration'] ?? 0),
            ]]);
        }
        try {
            $saved = TrackBoostService::save([
                'provider'     => 'audius',
                'track_id'     => $trackId,
                'multiplier'   => (float) ($input['multiplier'] ?? 1),
                'bonus_points' => (int) ($input['bonus_points'] ?? 0),
                'note'         => (string) ($input['note'] ?? ''),
                'ends_at'      => (string) ($input['ends_at'] ?? ''),
                'is_active'    => 1,
            ], 'dashboard');
            dashJson(['success' => true, 'message' => 'Boost saved.', 'boost' => $saved]);
        } catch (DomainException $e) {
            $msg = $e->getMessage() === 'BOOST_EMPTY'
                ? 'Set a multiplier above 1x or a bonus above 0 — otherwise it is not a boost.'
                : 'That song could not be boosted.';
            dashJson(['success' => false, 'message' => $msg], 422);
        }
    }

    if ($op === 'clear_boost') {
        TrackBoostService::disable('audius', (string) ($input['track_id'] ?? ''));
        dashJson(['success' => true, 'message' => 'Boost removed.']);
    }

    /* What the app's listeners played most — this week and today. */
    if ($op === 'top_songs') {
        dashJson([
            'success' => true,
            'week'    => CatalogueService::mostPlayed(7, 30),
            'today'   => CatalogueService::mostPlayed(1, 10),
        ]);
    }

    if ($op === 'playlists') {
        $uid = (int) ($input['user_id'] ?? 0);
        $sql = 'SELECT p.id, p.user_id, p.name, p.is_public, p.save_count, p.play_count, p.created_at,
                       COALESCE(NULLIF(o.username,""), o.first_name, "Listener") AS owner,
                       (SELECT COUNT(*) FROM hf_playlist_tracks t WHERE t.playlist_id = p.id) AS tracks
                  FROM hf_playlists p
                  LEFT JOIN hf_users o ON o.id = p.user_id';
        $params = [];
        if ($uid > 0) { $sql .= ' WHERE p.user_id = ?'; $params[] = $uid; }
        $sql .= ' ORDER BY p.id DESC LIMIT 100';
        $q = $db->prepare($sql);
        $q->execute($params);
        dashJson(['success' => true, 'rows' => $q->fetchAll(PDO::FETCH_ASSOC) ?: []]);
    }

    if ($op === 'delete_playlist') {
        $id = (int) ($input['playlist_id'] ?? 0);
        if ($id <= 0) dashJson(['success' => false, 'message' => 'Choose a playlist.'], 422);
        $db->prepare('DELETE FROM hf_playlists WHERE id = ?')->execute([$id]);
        dashJson(['success' => true, 'message' => 'Playlist deleted.']);
    }

    dashJson(['success' => false, 'message' => 'Unknown operation.'], 400);
} catch (DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Hearnify content: ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'That content operation could not be completed.'], 500);
}
