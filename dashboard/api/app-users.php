<?php
declare(strict_types=1);
/**
 * One user-directory API for every app (2026-09-23).
 *
 *   GET  ?app=hearnify&action=list&q=&filter=&page=&limit=
 *   GET  ?app=hearnify&action=detail&id=12
 *   POST action=<account action>   (see AppUserDirectoryService::act)
 *   POST action=upload_avatar      multipart, one picture
 *
 * The Waiz Company directory keeps its own endpoint; this one is each app's own
 * table. Every write is delegated to the path that already owns it.
 */
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/services/AppUserDirectoryService.php';

if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);

$app = (string) ($_REQUEST['app'] ?? '');

try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $action = (string) ($_GET['action'] ?? 'list');
        if ($action === 'detail') dashJson(['success' => true] + AppUserDirectoryService::detail($app, (int) ($_GET['id'] ?? 0)));
        if ($action === 'withdraw_state') dashJson(['success' => true] + AppUserDirectoryService::withdrawState($app, (int) ($_GET['id'] ?? 0)));
        if ($action === 'ledgers') dashJson(['success' => true, 'ledgers' => AppUserDirectoryService::ledgers($app, (int) ($_GET['id'] ?? 0), 100)]);
        if ($action === 'pald_player' && $app === 'paldearn') dashJson(['success' => true, 'player' => AppUserDirectoryService::paldPlayer((int) ($_GET['id'] ?? 0))]);
        if ($action === 'export') {
            /* The current search, filter and sort as a spreadsheet. A formula
               prefix is neutralised so a name like "=HYPERLINK(…)" cannot run
               when the file is opened in Excel or Sheets. */
            $rows = AppUserDirectoryService::export($app, $_GET);
            if (function_exists('logDashboardActivity')) { try { logDashboardActivity('users_export', $app, 0, (count($rows) - 1) . ' rows exported.'); } catch (Throwable $e) {} }
            while (ob_get_level() > 0) ob_end_clean();
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $app . '-users-' . date('Y-m-d-His') . '.csv"');
            header('Cache-Control: no-store');
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $line) {
                fputcsv($out, array_map(static function ($v): string {
                    $v = (string) $v;
                    return $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false && !is_numeric($v) ? "'" . $v : $v;
                }, $line));
            }
            fclose($out);
            exit;
        }
        dashJson(['success' => true, 'meta' => AppUserDirectoryService::meta($app)] + AppUserDirectoryService::list($app, $_GET));
    }

    $in = $_POST ?: dashInput();
    dashRequireCsrf($in);
    $app = (string) ($in['app'] ?? $app);
    $action = (string) ($in['action'] ?? '');

    if ($action === 'upload_avatar') {
        /* A picture is stored per app, in the column that app uses. A managed
           account and a real one are written the same way — the difference is
           that a managed one is the only kind this dashboard ever invents. */
        $id = (int) ($in['id'] ?? 0);
        if ($id <= 0) throw new DomainException('Choose an account.');
        $file = $_FILES['avatar'] ?? null;
        if (!is_array($file)) throw new DomainException('Choose an image to upload.');
        if ((int) $file['error'] !== UPLOAD_ERR_OK || ((int) $file['size']) > 5 * 1024 * 1024) throw new DomainException('Choose a JPG, PNG, WebP or GIF up to 5 MB.');
        if (@getimagesize((string) $file['tmp_name']) === false) throw new DomainException('Choose a valid image file.');
        $mime = (string) (@mime_content_type((string) $file['tmp_name']) ?: '');
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
        if (!isset($allowed[$mime])) throw new DomainException('That image format is not supported.');

        $dir = dirname(__DIR__, 2) . '/uploads/avatars';
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('The avatar folder is unavailable.');
        $name = 'admin_' . preg_replace('/[^a-z]/', '', $app) . '_' . $id . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
        if (!move_uploaded_file((string) $file['tmp_name'], $dir . '/' . $name)) throw new RuntimeException('Could not store that image.');

        // Learnify reads its own relative path; the others are opened by an app
        // on another origin and need the site path in front.
        $rootUrl = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/dashboard/api/app-users.php'), 3)), '/');
        $stored = ($app === 'learnify' ? '' : $rootUrl . '/') . 'uploads/avatars/' . $name;
        [$table, $column] = match ($app) {
            'learnify' => ['users', 'avatar'],
            'hearnify' => ['hf_users', 'photo_url'],
            'paldearn' => ['pe_users', 'avatar'],
            'tracearn' => ['tr_users', 'avatar_url'],
            default    => throw new DomainException('Unknown app.'),
        };
        try {
            AppUserDirectoryService::db($app)->prepare("UPDATE `{$table}` SET `{$column}` = ? WHERE id = ?")->execute([$stored, $id]);
        } catch (Throwable $e) {
            @unlink($dir . '/' . $name);
            throw $e;
        }
        if (function_exists('logDashboardActivity')) {
            try { logDashboardActivity('avatar_set', $app, $id, 'Profile picture replaced.'); } catch (Throwable $e) {}
        }
        dashJson(['success' => true, 'message' => 'Profile picture updated.', 'avatar' => AppUserDirectoryService::avatarUrl($app, $stored)]);
    }

    dashJson(AppUserDirectoryService::act($app, $action, $in));
} catch (DomainException | InvalidArgumentException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    $ref = bin2hex(random_bytes(4));
    $place = basename($e->getFile()).':'.$e->getLine();
    error_log('App users API ['.$ref.'] (' . $app . ':'.($action ?? 'account').') '
        .get_class($e).': '.$e->getMessage().' @'.$place);
    if ($app === 'paldearn') {
        // Failures before the app runtime loaded still need an Audit row.
        try {
            require_once dirname(__DIR__,2).'/paldearn/bootstrap.php';
            \PaldEarn\ErrorLog::record($e, 'dashboard:'.($action ?? 'account'), $ref, isset($id) ? $id : (isset($in['id']) ? (int)$in['id'] : null));
        } catch (Throwable $ignored) {}
    }
    // auth.php restricts this endpoint to the signed-in main admin. Match the
    // per-app management APIs: show the exception instead of hiding every
    // unrelated failure behind the same message. Do not imply a debit failed
    // or invite a retry before the operator has checked the current status.
    $why = get_class($e).': '.mb_substr(preg_replace('/\s+/u',' ',$e->getMessage()) ?? '',0,240);
    dashJson(['success' => false, 'message' => 'Could not finish this account action — '.$why.'. Reload the profile to check its current status. (Ref '.$ref.')'], 500);
}
