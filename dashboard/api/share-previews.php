<?php
declare(strict_types=1);

/**
 * Share previews manager (Announcements › Share previews).
 *   list         every app's saved design
 *   save         multipart: slug, enabled, title, description, button_text,
 *                caption_position (above|below), copy_button, share_text,
 *                audience (people|everyone), image file, remove_image
 *   test_send    slug, chat_id — the exact member share, sent to one Telegram user
 *   check_image  slug — can Telegram load the image from its public address?
 */
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/auth.php';

if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') dashJson(['success' => false, 'message' => 'POST required.'], 405);

$input = dashInput();
dashRequireCsrf($input);
@require_once dirname(__DIR__, 2) . '/learnify/protected/config.local.php';
@require_once dirname(__DIR__, 2) . '/learnify/bot_functions.php';
require_once dirname(__DIR__, 2) . '/shared/share-previews.php';

$op   = (string) ($input['operation'] ?? 'list');
$apps = waizSharePreviewApps();
$slugFromInput = static function () use ($input, $apps): string {
    $slug = strtolower(trim((string) ($input['slug'] ?? '')));
    if (!isset($apps[$slug])) dashJson(['success' => false, 'message' => 'Unknown app.'], 422);
    return $slug;
};
/** What the page repaints from after a change. */
$view = static function (string $slug): array {
    $m = waizShareMessage($slug, waizShareBotUrl($slug, 'CODE'));
    $pv = waizSharePreviewFor($slug);
    return ['preview' => $pv, 'image' => $pv['image'] !== '' ? '..' . $pv['image'] : '', 'jpeg' => $m['jpeg'],
            'caption' => $m['caption'], 'button_text' => $m['button_text']];
};

if ($op === 'list') {
    $out = [];
    foreach ($apps as $slug => $meta) $out[$slug] = $meta + $view($slug);
    dashJson(['success' => true, 'apps' => $out, 'mirrored' => waizSharePreviewsMirror(waizSharePreviews())]);
}

if ($op === 'save') {
    $slug = $slugFromInput();
    $all = waizSharePreviews();
    $cur = is_array($all[$slug] ?? null) ? $all[$slug] : [];
    $image = (string) ($cur['image'] ?? '');
    if (!empty($input['remove_image'])) $image = '';
    if (!empty($_FILES['image']) && (int) ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $tmp = (string) ($_FILES['image']['tmp_name'] ?? '');
        $mime = class_exists('finfo') ? ((new finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '') : (string) (@getimagesize($tmp)['mime'] ?? '');
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            dashJson(['success' => false, 'message' => 'Share images must be JPG, PNG or WebP.'], 422);
        }
        if ($mime !== 'image/jpeg' && !function_exists('imagejpeg')) {
            dashJson(['success' => false, 'message' => 'This server cannot convert PNG or WebP for Telegram. Upload a JPG image, or enable the PHP GD extension.'], 422);
        }
        $up = saveUploadedImage($_FILES['image'], 'uploads/share/', 'share_' . $slug, 5 * 1048576);
        if (empty($up['ok'])) dashJson(['success' => false, 'message' => (string) ($up['msg'] ?? 'The image upload failed.')], 422);
        $image = '/' . ltrim((string) $up['path'], '/');
    }
    $text = static fn(string $key, int $max): string => mb_substr(trim((string) ($input[$key] ?? '')), 0, $max);
    $all[$slug] = [
        'enabled'       => !empty($input['enabled']) ? 1 : 0,
        'title'         => $text('title', 120),
        // Paragraphs are kept (a channel-style post), never more than one blank line.
        'description'   => mb_substr(trim((string) preg_replace("/\n{3,}/", "\n\n", str_replace("\r\n", "\n", (string) ($input['description'] ?? '')))), 0, 800),
        'image'         => $image,
        'button_text'   => $text('button_text', 40),
        'caption_above' => ($input['caption_position'] ?? 'above') === 'below' ? 0 : 1,
        'copy_button'   => !empty($input['copy_button']) ? 1 : 0,
        'share_text'    => $text('share_text', 300),
        // Who may receive a share (in-app and bot Share buttons): people only
        // unless groups and channels are allowed. Bots never.
        'audience'      => ($input['audience'] ?? ($cur['audience'] ?? 'people')) === 'everyone' ? 'everyone' : 'people',
        'updated_at'    => date('Y-m-d H:i:s'),
    ];
    if (!saveRewardSetting('share_previews', $all)) dashJson(['success' => false, 'message' => 'The design could not be saved.'], 500);
    getRewardSetting('share_previews', true);   // this request reads the new design from here on
    $mirrored = waizSharePreviewsMirror($all);
    $v = $view($slug);
    if (function_exists('logDashboardActivity')) {
        logDashboardActivity('share_preview_saved', 'announcements', 0, 'Saved the ' . $apps[$slug]['label'] . ' share design.', ['slug' => $slug]);
    }
    $notes = [];
    if ($image !== '' && !$v['jpeg']) $notes[] = 'Telegram requires a JPEG share image. Upload a JPG or enable the PHP GD extension.';
    if (!$mirrored) $notes[] = 'protected/share-previews.json could not be written, so Hearnify, PaldEarn and Tracearn still share their previous design.';
    dashJson(['success' => true, 'warn' => (bool) $notes,
              'message' => $apps[$slug]['label'] . ' share design saved.' . ($notes ? ' ' . implode(' ', $notes) : '')] + $v);
}

if ($op === 'test_send') {
    $slug = $slugFromInput();
    $chat = (int) preg_replace('/\D/', '', (string) ($input['chat_id'] ?? ''));
    $sent = waizShareTestSend($slug, $chat);
    if ($sent['ok'] && function_exists('logDashboardActivity')) {
        logDashboardActivity('share_preview_test', 'announcements', 0, 'Sent the ' . $apps[$slug]['label'] . ' share design as a test.', ['slug' => $slug]);
    }
    dashJson(['success' => $sent['ok'], 'message' => $sent['message']], $sent['ok'] ? 200 : 422);
}

if ($op === 'check_image') {
    $slug = $slugFromInput();
    dashJson(['success' => true] + waizShareImageCheck($slug));
}

dashJson(['success' => false, 'message' => 'Unknown operation.'], 400);
