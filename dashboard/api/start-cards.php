<?php
declare(strict_types=1);

/**
 * Bot replies API — /start cards, commands, the Telegram menu and bot profile.
 *
 * Writes (save, save_command, delete_command, toggle, reorder, menu_settings)
 * touch the database only and answer immediately. Telegram is contacted by
 * `publish`, which the dashboard calls right after a write and reports as its
 * own status, so a slow or refused Telegram can never make a save look failed.
 */
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__, 2) . '/learnify/protected/config.local.php';
require_once dirname(__DIR__, 2) . '/learnify/bot_functions.php';
require_once dirname(__DIR__) . '/services/StartCardService.php';

$started = microtime(true);
$reply = static function (array $payload, int $status = 200) use ($started): never {
    $payload['ms'] = (int) round((microtime(true) - $started) * 1000);
    dashJson($payload, $status);
};

if (!dashAuthenticated()) $reply(['success' => false, 'message' => 'Your dashboard session ended. Sign in again.'], 401);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') $reply(['success' => false, 'message' => 'POST required.'], 405);

/* Media arrives as multipart; everything else is JSON. */
$isUpload = !empty($_FILES['media']) || !empty($_FILES['image']);
$input = $isUpload ? $_POST : dashInput();
dashRequireCsrf($input);
$op = (string) ($input['operation'] ?? '');
$bot = (string) ($input['bot'] ?? '');
$buttonsIn = static function ($value): array {
    if (is_string($value)) $value = json_decode($value, true);
    return is_array($value) ? $value : [];
};

try {
    switch ($op) {
        case 'list':
            $reply(['success' => true, 'rows' => StartCardService::overview()]);

        case 'save':          // the /start card
            $reply(StartCardService::save($bot, [
                'title'          => $input['title'] ?? '',
                'body'           => $input['body'] ?? '',
                'image_path'     => $input['image_path'] ?? ($input['media_path'] ?? ''),
                'media_type'     => $input['media_type'] ?? 'image',
                // Up to five images / videos and a channel post to forward first (2026-11-15). An older client sends
                // neither, and the single image_path above is used as before.
                'media'          => $input['media'] ?? null,
                'forward_link'   => $input['forward_link'] ?? '',
                'is_enabled'     => !empty($input['is_enabled']),
                'buttons'        => $buttonsIn($input['buttons'] ?? []),
                'button_columns' => $input['button_columns'] ?? 1,
            ]));

        case 'save_command':
            $reply(StartCardService::saveCommand($bot, ['buttons' => $buttonsIn($input['buttons'] ?? [])] + $input));

        case 'delete_command':
            $reply(StartCardService::deleteCommand($bot, (string) ($input['command'] ?? '')));

        case 'toggle':
            $reply(StartCardService::toggle($bot, (string) ($input['command'] ?? ''), !empty($input['enabled'])));

        case 'reorder':
            $reply(StartCardService::reorder($bot, array_map('strval', (array) ($input['order'] ?? []))));

        case 'menu_settings':
            $reply(StartCardService::saveMenuSettings($bot, $input));

        case 'publish':
            @set_time_limit(60);
            $pub = StartCardService::publish($bot);
            $rows = array_values(array_filter(StartCardService::overview(), static fn($r) => $r['bot'] === $bot));
            $reply(['success' => true, 'published' => $pub['published'], 'warning' => $pub['warning'], 'count' => $pub['count'],
                    'telegram_ms' => $pub['ms'] ?? 0, 'menu' => $rows[0]['menu'] ?? null,
                    'message' => $pub['published'] ? 'Telegram menu updated.' : $pub['warning']]);

        case 'test_send':
            @set_time_limit(150);
            $reply(StartCardService::testSend($bot, (string) ($input['command'] ?? ''), (int) ($input['chat_id'] ?? 0)));

        case 'profile_get':
            $reply(StartCardService::profile($bot));

        case 'profile_save':
            $reply(StartCardService::saveProfile($bot, $input));

        case 'webhook_status':
            $rows = [];
            foreach (waizBotRegistry() as $slug => $meta) $rows[] = StartCardService::webhookStatus((string) $slug);
            $reply(['success' => true, 'rows' => $rows]);

        case 'webhook_bots':
            // The bot list alone — no Telegram call — so the page checks each
            // bot in parallel instead of waiting for all of them in one request.
            $rows = [];
            foreach (waizBotRegistry() as $slug => $meta) $rows[] = ['bot' => (string) $slug, 'username' => waizBotUsername((string) $slug), 'label' => (string) ($meta['label'] ?? $slug)];
            $reply(['success' => true, 'rows' => $rows]);

        case 'webhook_one':
            $reply(['success' => true, 'status' => StartCardService::webhookStatus($bot)]);

        case 'webhook_install':
            @set_time_limit(60);
            StartCardService::syncCommands($bot, true);
            $reply(['success' => true, 'message' => 'Webhook and commands installed for @' . waizBotUsername($bot) . '.', 'status' => StartCardService::webhookStatus($bot)]);

        case 'upload_image':
        case 'upload_media':
            $file = $_FILES['media'] ?? $_FILES['image'] ?? null;
            if (!is_array($file)) throw new DomainException('Choose an image or a video.');
            $codes = [UPLOAD_ERR_INI_SIZE => 'That file is larger than this server accepts.', UPLOAD_ERR_FORM_SIZE => 'That file is too large.', UPLOAD_ERR_PARTIAL => 'The upload was interrupted. Try again.', UPLOAD_ERR_NO_FILE => 'Choose a file.'];
            if ((int) $file['error'] !== UPLOAD_ERR_OK) throw new DomainException($codes[(int) $file['error']] ?? 'That upload did not complete.');
            $mime = (string) (@mime_content_type((string) $file['tmp_name']) ?: '');
            $allowed = ['image/jpeg' => ['jpg', 'image'], 'image/png' => ['png', 'image'], 'image/webp' => ['webp', 'image'], 'video/mp4' => ['mp4', 'video'], 'video/quicktime' => ['mp4', 'video']];
            if (!isset($allowed[$mime])) throw new DomainException('Use a JPG, PNG, WebP, MP4 or MOV file.');
            [$ext, $kind] = $allowed[$mime];
            // Telegram's own ceilings: 10 MB for a photo upload, 50 MB for a video.
            $cap = $kind === 'image' ? 10 : 45;
            if ((int) $file['size'] > $cap * 1024 * 1024) throw new DomainException(($kind === 'image' ? 'Images' : 'Videos') . ' can be up to ' . $cap . ' MB.');

            $dir = dirname(__DIR__, 2) . '/uploads/start-cards';
            if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('The upload folder is unavailable.');
            $slug = preg_replace('/[^a-z0-9_-]/i', '', $bot) ?: 'bot';
            $name = 'start_' . $slug . '_' . time() . '_' . bin2hex(random_bytes(3));
            // Telegram recompresses photos; a WebP becomes a JPEG here when GD can
            // do it, so every client renders the same picture.
            if ($ext === 'webp' && function_exists('imagecreatefromwebp') && ($im = @imagecreatefromwebp((string) $file['tmp_name']))) {
                $ok = imagejpeg($im, $dir . '/' . $name . '.jpg', 88);
                imagedestroy($im);
                if (!$ok) throw new RuntimeException('Could not convert that WebP image.');
                $ext = 'jpg';
            } elseif (!move_uploaded_file((string) $file['tmp_name'], $dir . '/' . $name . '.' . $ext)) {
                throw new RuntimeException('Could not store that file.');
            }
            $stored = 'uploads/start-cards/' . $name . '.' . $ext;
            $reply(['success' => true, 'message' => 'Media uploaded.', 'image_path' => $stored, 'media_path' => $stored, 'media_type' => $kind, 'url' => '../' . $stored]);

        case 'remove_image':
            // Clearing media in the editor must not break the SAVED card: the file
            // is deleted only when no saved card uses it (an unsaved upload).
            StartCardService::discardMedia((string) ($input['image_path'] ?? ''));
            $reply(['success' => true, 'message' => 'Media removed.']);
    }
    $reply(['success' => false, 'message' => 'Unknown operation.'], 400);
} catch (DomainException $e) {
    $reply(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Start cards API (' . $op . '): ' . get_class($e) . ': ' . $e->getMessage());
    // Say what actually failed. A generic "could not be completed" is what left
    // the operator guessing; a bot token pattern is masked just in case.
    $why = (string) preg_replace('/\d{6,}:[A-Za-z0-9_-]{25,}/', '[token]', $e->getMessage());
    $reply(['success' => false, 'message' => ($e instanceof PDOException ? 'Database error: ' : 'Server error: ') . mb_substr($why, 0, 220)], 500);
}
