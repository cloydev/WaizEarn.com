<?php
declare(strict_types=1);

/* Public referral presentation page. Social crawlers read its Open Graph card;
   people continue to the owning Telegram Mini App with the referral intact. */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/learnify/protected/config.local.php';
require_once __DIR__ . '/learnify/bot_functions.php';
require_once __DIR__ . '/dashboard/services/StartCardService.php';
require_once __DIR__ . '/shared/share-previews.php';

$slug = strtolower(trim((string)($_GET['app'] ?? 'learnify')));
$registry = waizBotRegistry();
if (!isset($registry[$slug])) $slug = 'learnify';
$meta = $registry[$slug];
$ref = trim((string)($_GET['ref'] ?? ''));
if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $ref)) $ref = '';
$username = preg_replace('/[^A-Za-z0-9_]/', '', (string)($meta['username'] ?? 'learnifyapp_bot'));
// Apps whose invite is a /start payload (Hearnify: start=ref_<id>) pass it as ?start=.
$start = trim((string)($_GET['start'] ?? ''));
if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $start)) $start = '';
$target = 'https://t.me/' . $username . ($start !== '' ? '?start=' . rawurlencode($start) : '?startapp' . ($ref !== '' ? '=' . rawurlencode($ref) : ''));
$label = trim((string)($meta['label'] ?? ucfirst($slug)));

$command = null;
try { foreach (StartCardService::commands($slug) as $row) if (($row['command_name'] ?? '') === 'invite' && !empty($row['is_enabled'])) $command = $row; } catch (Throwable $e) {}
$card = $command ?: StartCardService::get($slug);
$title = trim((string)($card['title'] ?? 'Learn, play and earn with ' . $label));
$description = trim(strip_tags((string)($card['body'] ?? ('Join me on ' . $label . ' and start earning rewards.'))));
$description = preg_replace('/\s+/', ' ', str_replace(['{name}','{start}'], ['', $target], $description)) ?: '';
$media = trim((string)($command['media_path'] ?? $card['image_path'] ?? ''));
/* Announcements › Share previews: the admin's own image, title and text for
   this app win over the bot's invite / start card. */
$preview = function_exists('waizSharePreviewFor') ? waizSharePreviewFor($slug) : [];
if (!empty($preview['enabled'])) {
    if ($preview['title'] !== '') $title = $preview['title'];
    if ($preview['description'] !== '') $description = $preview['description'];
    if ($preview['image'] !== '') $media = $preview['image'];
}
$origin = rtrim(defined('WAIZ_PUBLIC_ORIGIN') ? WAIZ_PUBLIC_ORIGIN : 'https://waizearn.com', '/');
if ($media !== '' && !preg_match('#^https?://#i', $media)) $media = $origin . '/' . ltrim($media, '/');
$fallbackImages=['learnify'=>'learnify.png','hearnify'=>'hearnify.png','paldearn'=>'paldearn.png','tracearn'=>'tracearn.png','company'=>'prism.png'];
if ($media === '' || preg_match('/\.(?:mp4|webm|mov)(?:\?|$)/i',$media)) $media = $origin . '/app/assets/img/apps/' . ($fallbackImages[$slug] ?? 'prism.svg');
$e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title><?= $e($title) ?></title><meta name="description" content="<?= $e($description) ?>">
<meta property="og:type" content="website"><meta property="og:site_name" content="Waiz Earn"><meta property="og:title" content="<?= $e($title) ?>"><meta property="og:description" content="<?= $e($description) ?>"><meta property="og:image" content="<?= $e($media) ?>"><meta property="og:url" content="<?= $e($origin . '/share.php?app=' . rawurlencode($slug) . ($ref !== '' ? '&ref=' . rawurlencode($ref) : '')) ?>">
<meta name="twitter:card" content="summary_large_image"><meta name="twitter:title" content="<?= $e($title) ?>"><meta name="twitter:description" content="<?= $e($description) ?>"><meta name="twitter:image" content="<?= $e($media) ?>">
<style>*{box-sizing:border-box}body{min-height:100dvh;margin:0;display:grid;place-items:center;padding:24px;background:radial-gradient(circle at 50% 10%,#302267,#080b16 55%);color:#f7f8ff;font:15px/1.6 system-ui;text-align:center}.card{width:min(390px,100%);padding:24px;border:1px solid #ffffff24;border-radius:28px;background:#11162bd9;box-shadow:0 28px 80px #0008}.card img{width:100%;max-height:240px;object-fit:cover;border-radius:20px}.card h1{margin:18px 0 6px;font-size:24px;line-height:1.15}.card p{margin:0 0 20px;color:#b9c0d9}.card a{display:block;padding:13px 18px;border-radius:14px;background:linear-gradient(135deg,#7b4dff,#22d3ee);color:#080b16;font-weight:900;text-decoration:none}.card small{display:block;margin-top:12px;color:#7f89a8}</style></head><body><main class="card"><?php if($media!==''): ?><img src="<?= $e($media) ?>" alt=""><?php endif ?><h1><?= $e($title) ?></h1><p><?= $e($description) ?></p><a href="<?= $e($target) ?>">Open <?= $e($label) ?> in Telegram</a><small>Your invite is protected and will be applied automatically.</small></main>
<script>setTimeout(()=>{location.href=<?= json_encode($target, JSON_UNESCAPED_SLASHES) ?>},1800)</script></body></html>
