<?php
declare(strict_types=1);
/**
 * Dashboard › Lorcove › Connect, step 2 (2026-12-08): lorcove.com collects the keys this dashboard just made.
 *
 * Only for the one-time code the dashboard sent to lorcove.com (stored as its SHA-256 in protected/), within three
 * minutes, once. Lorcove calls this address because it is the WaizEarn address in Lorcove's own settings file, so a
 * stranger can neither pair another site nor read keys without a code that only lorcove.com received. Every refusal
 * is the same short answer. No member data and no database here.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
$deny = static function (int $code): never { http_response_code($code); echo '{"ok":false}'; exit; };
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') $deny(405);
$in = json_decode((string) file_get_contents('php://input', false, null, 0, 2048), true);
$code = is_array($in) && is_string($in['code'] ?? null) ? $in['code'] : '';
if (!preg_match('/^[A-Za-z0-9_-]{40,86}$/', $code)) $deny(400);

$file = dirname(__DIR__) . '/protected/lorcove-link-pending.php';
$prefix = "<?php exit; ?>\n";
$fh = is_file($file) ? @fopen($file, 'r+') : false;
if ($fh === false) $deny(404);
flock($fh, LOCK_EX);
$raw = (string) stream_get_contents($fh);
$p = str_starts_with($raw, $prefix) ? json_decode(substr($raw, strlen($prefix)), true) : null;
$valid = is_array($p) && is_string($p['code_hash'] ?? null) && hash_equals($p['code_hash'], hash('sha256', $code))
    && (int) ($p['expires'] ?? 0) >= time() && empty($p['claimed']);
if (!$valid) { flock($fh, LOCK_UN); fclose($fh); $deny(404); }
$p['claimed'] = time();
ftruncate($fh, 0);
rewind($fh);
fwrite($fh, $prefix . json_encode($p));
fflush($fh);
flock($fh, LOCK_UN);
fclose($fh);
echo json_encode(['ok' => true, 'staff_secret' => (string) $p['staff'], 'partner_secret' => (string) $p['partner'], 'issuer' => (string) $p['issuer']], JSON_UNESCAPED_SLASHES);
