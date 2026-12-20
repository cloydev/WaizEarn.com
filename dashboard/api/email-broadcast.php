<?php
declare(strict_types=1);

/**
 * Email Broadcast API (Announcements › Email), 2026-11-26. The work is done by shared/email-broadcast.php.
 *
 *   overview        audience counts, mail server, today's limits, any wait, the campaigns
 *   preview         the draft exactly as it is sent (with the admin's name as the sample {name})
 *   test            send the draft to the admin's own address(es) now
 *   create          "Send to everyone": fix the audience, queue it and start
 *   campaigns       the latest campaigns with live counters (+ limits)
 *   campaign        one campaign, its problems (failed / waiting to retry) and its email
 *   action          pause · resume · cancel · retry
 *   process         one sending pass now (the page calls it every 20 s while a campaign is sending)
 *   settings · save_settings · test_server
 *   upload          an image for the email (JPG, PNG or GIF, up to 2 MB) → uploads/email/
 *   unsubs · unsub_remove
 */
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__, 2) . '/shared/email-broadcast.php';

$started = microtime(true);
$reply = static function (array $payload, int $status = 200) use ($started): never {
    $payload['ms'] = (int) round((microtime(true) - $started) * 1000);
    dashJson($payload, $status);
};
if (!dashAuthenticated()) $reply(['success' => false, 'message' => 'Your dashboard session ended. Sign in again.'], 401);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') $reply(['success' => false, 'message' => 'POST required.'], 405);

$isUpload = !empty($_FILES);
$input = $isUpload ? $_POST : dashInput();
dashRequireCsrf($input);
$op = (string) ($input['operation'] ?? '');
$adminId = (int) ($_SESSION['dashboard_user_id'] ?? 0);
// The site's web root ('' on live, '/_public_html' here): the preview loads the logo and uploads from this copy.
$root = rtrim((string) preg_replace('#/dashboard/.*$#', '', str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/dashboard/api/email-broadcast.php'))), '/');

/** The admin's own username stands in for {name} in previews and tests. */
$sample = static function () use ($adminId): string {
    if ($adminId > 0) {
        try {
            $q = getDB()->prepare('SELECT username FROM users WHERE id = ?');
            $q->execute([$adminId]);
            $n = trim((string) $q->fetchColumn());
            if ($n !== '') return mb_substr($n, 0, 80);
        } catch (Throwable $e) {}
    }
    return 'Juan';
};
$hold = static function (): array {
    $raw = waizEmailSettingsRaw();
    $until = (int) ($raw['pause_until'] ?? 0);
    return ['until' => $until > time() ? $until : 0, 'note' => $until > time() ? (string) ($raw['pause_note'] ?? '') : ''];
};

try {
    waizEmailSchema();
    switch ($op) {
        case 'overview': {
            $s = waizEmailSettings();
            $reply(['success' => true, 'server' => waizEmailServerInfo(), 'limits' => waizEmailLimits($s), 'audience' => waizEmailAudienceCounts(),
                    'hold' => $hold(), 'settings' => $s, 'campaigns' => waizEmailCampaigns(30), 'now' => time()]);
        }
        case 'preview': {
            // An unfinished draft still previews: whatever is filled in is shown.
            $d = waizEmailClean($input)['data'];
            if ($d['image_url'] !== '' && !waizEmailImageOk($d['image_url'])) $d['image_url'] = '';
            if ($d['button_url'] !== '' && !preg_match('#^https://#i', $d['button_url'])) $d['button_url'] = '#';
            if ($d['button_text'] !== '' && $d['button_url'] === '') $d['button_url'] = '#';
            if ($d['heading'] === '') $d['heading'] = 'Your heading';
            if ($d['body'] === '') $d['body'] = 'Your message appears here.';
            $out = waizEmailRender($d + ['id' => 0], ['name' => $sample(), 'assets' => $root, 'unsub_url' => '#']);
            $reply(['success' => true, 'html' => $out['html'], 'subject' => $out['subject']]);
        }
        case 'test': {
            $res = waizEmailSendTest($input, (string) ($input['to'] ?? ''), $sample());
            $reply(['success' => (bool) $res['ok'], 'message' => (string) $res['message'], 'results' => $res['results'] ?? [], 'errors' => $res['errors'] ?? [],
                    'local' => !empty($res['local']), 'limits' => waizEmailLimits()]);
        }
        case 'create': {
            $res = waizEmailCreateCampaign($input, $adminId);
            if (!$res['ok']) $reply(['success' => false, 'message' => (string) $res['message'], 'errors' => $res['errors'] ?? []]);
            $reply(['success' => true, 'campaign' => $res['campaign'], 'duplicate' => !empty($res['duplicate']), 'campaigns' => waizEmailCampaigns(30)]);
        }
        case 'campaigns':
            $reply(['success' => true, 'campaigns' => waizEmailCampaigns(30), 'limits' => waizEmailLimits(), 'hold' => $hold()]);
        case 'campaign': {
            $c = waizEmailCampaign((int) ($input['id'] ?? 0));
            if (!$c) $reply(['success' => false, 'message' => 'That campaign no longer exists.'], 404);
            $html = waizEmailRender($c, ['name' => $sample(), 'assets' => $root, 'unsub_url' => '#'])['html'];
            $reply(['success' => true, 'campaign' => $c, 'problems' => waizEmailProblems($c['id']), 'html' => $html]);
        }
        case 'action': {
            $res = waizEmailCampaignAction((int) ($input['id'] ?? 0), (string) ($input['action'] ?? ''));
            $reply(['success' => (bool) $res['ok'], 'message' => (string) ($res['message'] ?? ''), 'campaign' => $res['campaign'] ?? null,
                    'campaigns' => waizEmailCampaigns(30), 'hold' => $hold()]);
        }
        case 'process': {
            $pass = waizEmailWorkerTick(10.0);
            $reply(['success' => true, 'pass' => $pass, 'campaigns' => waizEmailCampaigns(30), 'limits' => waizEmailLimits(), 'hold' => $hold()]);
        }
        case 'settings':
            $reply(['success' => true, 'settings' => waizEmailSettings(), 'server' => waizEmailServerInfo()]);
        case 'save_settings': {
            $res = waizEmailSaveSettings($input);
            $reply(['success' => (bool) $res['ok'], 'message' => (string) $res['message'], 'errors' => $res['errors'] ?? [],
                    'settings' => waizEmailSettings(), 'server' => waizEmailServerInfo(), 'limits' => waizEmailLimits()]);
        }
        case 'test_server': {
            $res = waizEmailTestConnection($input);
            $reply(['success' => (bool) $res['ok'], 'message' => (string) $res['message']]);
        }
        case 'upload': {
            $f = $_FILES['image'] ?? null;
            if (!is_array($f) || (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($f['tmp_name'] ?? '')))
                $reply(['success' => false, 'message' => 'Choose an image to upload.'], 422);
            if ((int) $f['size'] > 2 * 1024 * 1024) $reply(['success' => false, 'message' => 'The image is larger than 2 MB. Make it smaller and try again.'], 422);
            $info = @getimagesize((string) $f['tmp_name']);
            $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif'][is_array($info) ? (string) ($info['mime'] ?? '') : ''] ?? '';
            if (!is_array($info) || $ext === '') $reply(['success' => false, 'message' => 'Use a JPG, PNG or GIF image (most email apps cannot show WebP).'], 422);
            if ($info[0] < 200 || $info[0] > 4000 || $info[1] < 60 || $info[1] > 4000) $reply(['success' => false, 'message' => 'Use an image from 200 to 4,000 pixels wide.'], 422);
            $dir = dirname(__DIR__, 2) . '/uploads/email';
            if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) $reply(['success' => false, 'message' => 'The uploads/email folder could not be created.'], 500);
            $name = date('Ymd') . '-' . bin2hex(random_bytes(8)) . '.' . $ext;
            if (!move_uploaded_file((string) $f['tmp_name'], $dir . '/' . $name)) $reply(['success' => false, 'message' => 'The image could not be saved.'], 500);
            @chmod($dir . '/' . $name, 0644);
            $path = '/uploads/email/' . $name;
            $reply(['success' => true, 'path' => $path, 'preview' => $root . $path, 'width' => (int) $info[0], 'height' => (int) $info[1]]);
        }
        case 'unsubs': {
            $rows = waizEmailUnsubList((string) ($input['q'] ?? ''), 200);
            $reply(['success' => true, 'rows' => $rows, 'total' => (int) getDB()->query('SELECT COUNT(*) FROM waiz_email_unsubscribes')->fetchColumn()]);
        }
        case 'unsub_remove': {
            $email = waizEmailNormalize((string) ($input['email'] ?? ''));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $reply(['success' => false, 'message' => 'That is not an email address.'], 422);
            $ok = waizEmailResubscribe($email);
            $reply(['success' => $ok, 'message' => $ok ? 'Removed — this address gets emails again.' : 'That address was not on the list.']);
        }
        default:
            $reply(['success' => false, 'message' => 'Unknown operation.'], 400);
    }
} catch (Throwable $e) {
    error_log('Email broadcast API (' . $op . '): ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
    $reply(['success' => false, 'message' => 'The server hit an error. Try again; if it keeps happening, check the PHP error log.'], 500);
}
