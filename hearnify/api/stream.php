<?php
declare(strict_types=1);
/**
 * One Audius stream, for the listener's own player.
 *
 * REDIRECT, DON'T RELAY. Audius hands out a signed, short-lived content-node URL
 * for every stream. Sending the player straight there costs this server one
 * small cached API call instead of every byte of every song — on shared hosting
 * that is the difference between a bandwidth bill and none — and the bearer
 * token never leaves PHP. Only if that lookup fails are the bytes relayed here,
 * so playback never breaks.
 */
require_once dirname(__DIR__) . '/bootstrap.php';
hfRequireUser();
$track = trim((string) ($_GET['track'] ?? ''));
if ($track === '' || !preg_match('/^[A-Za-z0-9]{1,40}$/', $track)) { http_response_code(400); exit; }
hfRateLimit('stream', 120, 60);

$provider = AudiusMusicProvider::make();
$signed = $provider->signedStreamUrl($track);
if ($signed !== null) {
    header('Cache-Control: private, max-age=240');
    header('Location: ' . $signed, true, 302);
    exit;
}

// Fallback: relay, preserving byte ranges — Telegram WebViews rely on 206
// responses for metadata, seeking, previous and next.
$params = ['app_name' => (string) hfConfig('audius_app_name', 'Hearnify')];
$apiKey = (string) hfConfig('audius_api_key', '');
if ($apiKey !== '') $params['api_key'] = $apiKey;
$url = rtrim((string) hfConfig('audius_api_base', 'https://api.audius.co/v1'), '/') . '/tracks/' . rawurlencode($track) . '/stream?' . http_build_query($params);
$headers = "Accept: audio/*\r\nUser-Agent: Hearnify/2.0\r\n";
$token = (string) hfConfig('audius_bearer_token', '');
if ($token !== '') $headers .= 'Authorization: Bearer ' . $token . "\r\n";
$range = trim((string) ($_SERVER['HTTP_RANGE'] ?? ''));
if ($range !== '' && preg_match('/^bytes=\d*-\d*$/', $range)) $headers .= 'Range: ' . $range . "\r\n";
$context = stream_context_create(['http' => ['timeout' => 20, 'follow_location' => 1, 'max_redirects' => 5, 'ignore_errors' => true, 'header' => $headers]]);
$stream = @fopen($url, 'rb', false, $context);
if (!$stream) { http_response_code(502); exit; }
$meta = stream_get_meta_data($stream);
$responseHeaders = $meta['wrapper_data'] ?? [];
$status = 200;
foreach ($responseHeaders as $header) {
    if (preg_match('#^HTTP/\S+\s+(\d{3})#i', $header, $m)) $status = (int) $m[1];
}
if ($status < 200 || $status >= 400) { fclose($stream); http_response_code(in_array($status, [404, 416], true) ? $status : 502); exit; }
http_response_code($status);
header('Content-Type: audio/mpeg');
header('Accept-Ranges: bytes');
header('Cache-Control: private, max-age=300');
foreach ($responseHeaders as $header) if (preg_match('/^(Content-Type|Content-Length|Content-Range):/i', $header)) header($header, true);
fpassthru($stream);
fclose($stream);
exit;
