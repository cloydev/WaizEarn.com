<?php
declare(strict_types=1);
/**
 * Hearnify ⇄ Audius — the dashboard's side of the music catalogue.
 *
 *   save_switch     catalogue on/off (hf_reward_settings.audius_enabled)
 *   save_featured   the operator's featured music: artists (@handle or profile
 *                   link), playlists and tracks (links are resolved to ids)
 *   test            live check: trending, every featured source, one stream
 *   oauth_start     "Log in with Audius" — OAuth 2.0 authorisation code + PKCE
 *   oauth_exchange  called by audius-callback.php with what Audius sent back
 *   disconnect      forget the connected account
 *
 * NOTHING SECRET IS STORED OR ECHOED. The developer app's API key and bearer
 * token stay in protected/audius.local.php. The OAuth access token is used once
 * — to ask Audius who signed in — and discarded; only the public account id,
 * handle and display name are kept (hf_reward_settings.audius_account_*), which
 * is all the catalogue needs to put that account's tracks first.
 */
require dirname(__DIR__, 2) . '/bootstrap.php';
define('DASH_KEEP_SESSION', true); // stores and consumes the OAuth state in the session
require dirname(__DIR__, 2) . '/auth.php';

if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') dashJson(['success' => false, 'message' => 'POST required.'], 405);
$input = dashInput();
dashRequireCsrf($input);
$op = (string) ($input['operation'] ?? '');

const HF_AUDIUS_API            = 'https://api.audius.co/v1';
const HF_AUDIUS_OAUTH_AUTHORIZE = 'https://api.audius.co/v1/oauth/authorize';

function hfAudiusSetting(PDO $db, string $key, string $value, string $type = 'string'): void
{
    $db->prepare("INSERT INTO hf_reward_settings(setting_key,setting_value,value_type,updated_at) VALUES(?,?,?,NOW())
        ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),value_type=VALUES(value_type),updated_at=NOW()")
       ->execute([$key, $value, $type]);
}

/** One HTTP call to Audius. JSON in, JSON out; never throws. */
function hfAudiusHttp(string $method, string $url, ?array $body = null, array $headers = [], bool $form = false): array
{
    $h = "Accept: application/json\r\nUser-Agent: Hearnify-Dashboard/1.0\r\n";
    foreach ($headers as $line) $h .= $line . "\r\n";
    $opts = ['http' => ['method' => $method, 'timeout' => 12, 'ignore_errors' => true]];
    if ($body !== null) {
        $h .= $form ? "Content-Type: application/x-www-form-urlencoded\r\n" : "Content-Type: application/json\r\n";
        $opts['http']['content'] = $form ? http_build_query($body) : json_encode($body);
    }
    $opts['http']['header'] = $h;
    $raw = @file_get_contents($url, false, stream_context_create($opts));
    $status = 0;
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) $status = (int) $m[1];
    }
    return ['status' => $status, 'json' => is_string($raw) ? json_decode($raw, true) : null];
}

/** Query parameters and headers every Audius API call carries. */
function hfAudiusAuth(): array
{
    $params = ['app_name' => (string) hfConfig('audius_app_name', 'Hearnify')];
    $key = (string) hfConfig('audius_api_key', '');
    if ($key !== '') $params['api_key'] = $key;
    $token = (string) hfConfig('audius_bearer_token', '');
    return [$params, $token !== '' ? ['Authorization: Bearer ' . $token] : []];
}

/**
 * Turn an audius.co link into a stored source: an artist becomes "@handle",
 * a playlist or album "playlist:ID", a single song "track:ID".
 */
function hfAudiusResolve(string $url): ?string
{
    [$params, $headers] = hfAudiusAuth();
    $r = hfAudiusHttp('GET', HF_AUDIUS_API . '/resolve?' . http_build_query(['url' => $url] + $params), null, $headers);
    $d = $r['json']['data'] ?? null;
    if (is_array($d) && array_is_list($d)) $d = $d[0] ?? null;
    if (!is_array($d) || empty($d['id']) || !preg_match('/^[A-Za-z0-9]{1,40}$/', (string) $d['id'])) return null;
    if (array_key_exists('playlist_name', $d)) return 'playlist:' . $d['id'];
    if (array_key_exists('title', $d) && array_key_exists('duration', $d)) return 'track:' . $d['id'];
    if (!empty($d['handle'])) return '@' . $d['handle'];
    return null;
}

/** @return array{ok:list<string>,bad:list<string>} */
function hfAudiusSources(string $raw): array
{
    $ok = [];
    $bad = [];
    foreach (preg_split('/[\s,]+/', $raw) ?: [] as $s) {
        $s = trim($s);
        if ($s === '') continue;
        if (preg_match('~^(playlist|track):[A-Za-z0-9]{1,40}$~', $s)) { $ok[] = $s; continue; }
        if (preg_match('~^https?://(?:www\.)?audius\.co/([A-Za-z0-9_.-]{1,60})/?(?:[?#].*)?$~i', $s, $m)) { $ok[] = '@' . $m[1]; continue; }
        if (preg_match('~^https?://(?:www\.)?audius\.co/[^\s]+$~i', $s)) {
            $resolved = hfAudiusResolve($s);
            if ($resolved !== null) $ok[] = $resolved; else $bad[] = $s;
            continue;
        }
        if (preg_match('~^@?([A-Za-z0-9_.-]{1,60})$~', $s, $m)) { $ok[] = '@' . $m[1]; continue; }
        $bad[] = $s;
    }
    return ['ok' => array_values(array_unique($ok)), 'bad' => $bad];
}

try {
    if (!hfHasDatabase()) throw new DomainException('Connect the Hearnify database first.');
    $db = getHearnifyDB();

    if ($op === 'save_switch') {
        $on = !empty($input['audius_enabled']) ? '1' : '0';
        hfAudiusSetting($db, 'audius_enabled', $on, 'int');
        dashJson(['success' => true, 'message' => $on === '1'
            ? 'The Audius catalogue is on.'
            : 'The Audius catalogue is paused. Listeners see an empty player until it is back on.']);
    }

    if ($op === 'save_featured') {
        $sources = hfAudiusSources(mb_substr((string) ($input['audius_featured'] ?? ''), 0, 4000));
        if ($sources['bad']) {
            throw new DomainException('These could not be read as an Audius artist, playlist or song: '
                . implode(', ', array_slice($sources['bad'], 0, 5)) . '.');
        }
        if (count($sources['ok']) > 20) throw new DomainException('Keep it to 20 featured sources or fewer.');
        hfAudiusSetting($db, 'audius_featured', implode("\n", $sources['ok']));
        dashJson(['success' => true, 'featured' => $sources['ok'],
            'message' => $sources['ok'] ? 'Featured music saved. It leads every queue within 15 minutes.' : 'Featured music cleared.']);
    }

    if ($op === 'test') {
        if (!hfAudiusEnabled()) throw new DomainException('The catalogue is switched off. Turn it on, then test again.');
        $p = AudiusMusicProvider::make();
        $t0 = microtime(true);
        $trending = $p->getTrending(5);
        $stream = $trending ? $p->signedStreamUrl((string) $trending[0]['track_id']) !== null : false;
        $sources = [];
        foreach (preg_split('/\s+/', (string) (hfSettings()['audius_featured'] ?? '')) ?: [] as $s) {
            $s = trim($s);
            if ($s === '') continue;
            if (str_starts_with($s, 'playlist:'))   $n = count($p->getPlaylistTracks(substr($s, 9), 50));
            elseif (str_starts_with($s, 'track:'))  $n = $p->getTrack(substr($s, 6)) ? 1 : 0;
            else { $u = $p->getUserByHandle($s); $n = $u ? count($p->getUserTracks((string) $u['id'], 50)) : -1; }
            $sources[] = ['source' => $s, 'tracks' => $n];
        }
        $acct = trim((string) (hfSettings()['audius_account_id'] ?? ''));
        dashJson([
            'success'        => true,
            'ms'             => (int) round((microtime(true) - $t0) * 1000),
            'trending'       => array_map(static fn($t) => ['title' => $t['title'], 'artist' => $t['artist']], $trending),
            'stream'         => $stream,
            'sources'        => $sources,
            'account_tracks' => $acct !== '' ? count($p->getUserTracks($acct, 50)) : null,
        ]);
    }

    /*
     * "Log in with Audius".
     *
     * PKCE: a one-time verifier stays in this dashboard session; Audius only
     * ever sees its SHA-256 challenge, so a code intercepted on the way back is
     * useless without the session that started the sign-in.
     */
    if ($op === 'oauth_start') {
        $key = (string) hfConfig('audius_api_key', '');
        if ($key === '') throw new DomainException('Add the Audius API key to protected/audius.local.php first.');
        $verifier  = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $state     = bin2hex(random_bytes(16));
        $redirect  = hfAudiusCallbackUrls()['current'];
        $_SESSION['hf_audius_oauth'] = ['verifier' => $verifier, 'state' => $state, 'redirect' => $redirect, 'at' => time()];
        dashJson(['success' => true, 'redirect_uri' => $redirect, 'url' => HF_AUDIUS_OAUTH_AUTHORIZE . '?' . http_build_query([
            'response_type'         => 'code',
            'scope'                 => 'read',
            'api_key'               => $key,
            'redirect_uri'          => $redirect,
            'state'                 => $state,
            'code_challenge'        => $challenge,
            'code_challenge_method' => 'S256',
        ])]);
    }

    if ($op === 'oauth_exchange') {
        $pending = (array) ($_SESSION['hf_audius_oauth'] ?? []);
        if (!$pending || time() - (int) ($pending['at'] ?? 0) > 900) {
            throw new DomainException('That sign-in has expired. Open Music Provider and press “Log in with Audius” again.');
        }
        if (!hash_equals((string) $pending['state'], (string) ($input['state'] ?? ''))) {
            throw new DomainException('That sign-in did not start from this dashboard session. Press “Log in with Audius” again.');
        }
        unset($_SESSION['hf_audius_oauth']);   // single use, whatever happens next

        $key = (string) hfConfig('audius_api_key', '');
        [$params, ] = hfAudiusAuth();
        $code = trim((string) ($input['code'] ?? ''));
        $jwt  = trim((string) ($input['token'] ?? ''));
        $profile = null;
        if ($code !== '') {
            $body = ['grant_type' => 'authorization_code', 'code' => $code, 'code_verifier' => $pending['verifier'],
                     'client_id' => $key, 'redirect_uri' => $pending['redirect']];
            $tok = hfAudiusHttp('POST', HF_AUDIUS_API . '/oauth/token', $body);
            if (empty($tok['json']['access_token']) && in_array($tok['status'], [400, 415], true)) {
                $tok = hfAudiusHttp('POST', HF_AUDIUS_API . '/oauth/token', $body, [], true);   // form-encoded fallback
            }
            $access = (string) ($tok['json']['access_token'] ?? '');
            if ($access === '') {
                $why = (string) ($tok['json']['error_description'] ?? $tok['json']['error'] ?? $tok['json']['message'] ?? '');
                throw new DomainException('Audius did not accept the sign-in (HTTP ' . $tok['status'] . ')' . ($why !== '' ? ': ' . mb_substr($why, 0, 160) : '.'));
            }
            $me = hfAudiusHttp('GET', HF_AUDIUS_API . '/me?' . http_build_query($params), null, ['Authorization: Bearer ' . $access]);
            $profile = $me['json']['data'] ?? null;
        } elseif ($jwt !== '') {
            // Older Audius sign-in hands back a signed JWT instead of a code.
            $v = hfAudiusHttp('GET', HF_AUDIUS_API . '/users/verify_token?' . http_build_query(['token' => $jwt] + $params));
            $profile = $v['json']['data'] ?? null;
        } else {
            throw new DomainException('Audius did not send a sign-in code back.');
        }
        if (is_array($profile) && array_is_list($profile)) $profile = $profile[0] ?? null;
        if (!is_array($profile)) throw new DomainException('Signed in, but Audius did not say which account it was.');

        $handle = ltrim((string) ($profile['handle'] ?? ''), '@');
        $name   = (string) ($profile['name'] ?? '');
        $id     = (string) ($profile['id'] ?? $profile['userId'] ?? '');
        // Resolve through the public API so the id is the one /users/{id}/tracks takes.
        if ($handle !== '') {
            $user = AudiusMusicProvider::make()->getUserByHandle($handle);
            if ($user) { $id = (string) $user['id']; $name = $name !== '' ? $name : (string) ($user['name'] ?? ''); }
        }
        if (!preg_match('/^[A-Za-z0-9]{1,40}$/', $id)) throw new DomainException('Audius returned an account this app could not read.');
        hfAudiusSetting($db, 'audius_account_id', $id);
        hfAudiusSetting($db, 'audius_account_handle', $handle);
        hfAudiusSetting($db, 'audius_account_name', mb_substr($name, 0, 120));
        dashJson(['success' => true, 'message' => 'Connected ' . ($handle !== '' ? '@' . $handle : $name) . '. Its songs now lead every queue.',
            'account' => ['id' => $id, 'handle' => $handle, 'name' => $name]]);
    }

    if ($op === 'disconnect') {
        foreach (['audius_account_id', 'audius_account_handle', 'audius_account_name'] as $k) hfAudiusSetting($db, $k, '');
        dashJson(['success' => true, 'message' => 'Audius account disconnected. Featured sources you listed still play.']);
    }

    throw new DomainException('Unknown operation.');
} catch (DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Hearnify audius admin: ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'That could not be completed. Try again in a moment.'], 500);
}
