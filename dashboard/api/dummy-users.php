<?php
declare(strict_types=1);

/**
 * Managed accounts — create, list, seed a payout, remove, set a picture.
 *
 * Admin only, twice over: dashboard/auth.php already gates every surface here to
 * the admin role, and the service refuses again on isMainAdmin(). Every write
 * also refuses on any row that is not flagged as a managed account, so none of
 * this can ever touch a real player.
 */
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/services/DashboardDummyUserService.php';
require_once dirname(__DIR__,2).'/shared/managed-ranking-autobot.php';

function dummyAutomationDb(string $app): PDO {
    if(!in_array($app,['learnify','hearnify'],true))throw new DomainException('Choose Learnify or Hearnify.');
    if($app==='hearnify')dashLoadHearnifyRuntime();
    DashboardDummyUserService::ensureSchema($app);
    $db=DashboardDummyUserService::db($app);
    if($app==='learnify'){ensureUserAutobotTable($db);wlrEnsureSchema($db);}
    else {RankingService::ensureSchema($db);AutobotService::ensureSchema($db);PulseService::ensureSchema($db);}
    return $db;
}

if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);
// Removed 2026-10-23 (operator): managed accounts, their payouts and their Auto Bot campaigns are gone, and what
// they left was cleaned out once (shared/managed-cleanup.php). Nothing here runs any more.
dashJson(['success' => false, 'message' => 'Managed accounts were removed — the apps hold real players only.'], 410);

try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $view = (string) ($_GET['view'] ?? '');
        if($view==='automation') {
            $app=(string)($_GET['app']??'learnify');$db=dummyAutomationDb($app);
            if($app==='learnify')waizAutobotTick();else RankingService::settleDue();
            dashJson(['success'=>true,'automation'=>ManagedRankingAutobot::state($db,$app)]);
        }
        // The Managed accounts page: figures per app, then the rows it lists.
        if ($view === 'manager') {
            $app = (string) ($_GET['app'] ?? 'all');
            if ($app !== 'all' && !in_array($app, DashboardDummyUserService::apps(), true)) $app = 'all';
            dashJson(['success' => true, 'overview' => DashboardDummyUserService::overview(),
                      'rows' => DashboardDummyUserService::rows($app, mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 60))]);
        }
        if ($view === 'suggest') {
            $app = (string) ($_GET['app'] ?? 'learnify');
            dashJson(['success' => true, 'name' => DashboardDummyUserService::suggestName($app)]);
        }
        $app = (string) ($_GET['app'] ?? '');
        if ($app !== '') dashJson(['success' => true, 'rows' => DashboardDummyUserService::listFor($app)]);
        $all = [];
        foreach (DashboardDummyUserService::apps() as $slug) {
            foreach (DashboardDummyUserService::listFor($slug) as $row) $all[] = $row;
        }
        dashJson(['success' => true, 'rows' => $all, 'apps' => DashboardDummyUserService::apps()]);
    }

    // An avatar arrives as multipart, so it cannot be read from the JSON body.
    $input = $_POST ?: dashInput();
    dashRequireCsrf($input);
    $action = (string) ($input['action'] ?? '');
    $app    = (string) ($input['app'] ?? '');
    $id     = (int) ($input['id'] ?? 0);
    if($action==='automation_save'||$action==='automation_pause') {
        $db=dummyAutomationDb($app);
        $config=$action==='automation_pause'?ManagedRankingAutobot::state($db,$app)['config']:(array)($input['config']??[]);
        if($action==='automation_pause')$config['enabled']=0;
        $state=ManagedRankingAutobot::save($db,$app,$config);
        if(function_exists('logDashboardActivity'))logDashboardActivity('bulk_autobot_saved',$app,0,'Recurring weekly dummy automation '.($state['config']['enabled']?'enabled':'paused'));
        dashJson(['success'=>true,'message'=>$state['config']['enabled']?'Weekly automation enabled. Current assignments retain their frozen ranges; updated settings apply to the next weekly selection.':'Weekly automation paused.','automation'=>$state]);
    }

    if ($action === 'create') {
        dashJson(DashboardDummyUserService::create($app, $input));
    }

    if ($action === 'batch') {
        $country = strtoupper(trim((string) ($input['country'] ?? 'PH')));
        if (!preg_match('/^[A-Z]{2}$/', $country)) throw new DomainException('Enter a two-letter country code.');
        dashJson(DashboardDummyUserService::createBatch($app, (int) ($input['count'] ?? 0),
            (int) ($input['min_points'] ?? 0), (int) ($input['max_points'] ?? 0), $country));
    }

    if ($action === 'payout') {
        $amount = trim((string) ($input['amount'] ?? ''));
        if (!preg_match('/^(?:0|[1-9][0-9]{0,6})(?:\.[0-9]{1,2})?$/', $amount)) {
            throw new DomainException('Enter a valid amount with no more than two decimal places.');
        }
        dashJson(DashboardDummyUserService::payout(
            $app, $id,
            (float) $amount,
            (string) ($input['method'] ?? 'GCash')
        ));
    }

    if ($action === 'remove') {
        dashJson(DashboardDummyUserService::remove($app, $id));
    }

    if ($action === 'avatar') {
        // Refuse before touching the filesystem: an upload for a real player
        // must not even be written to disk.
        DashboardDummyUserService::assertDummy($app, $id);
        if (empty($_FILES['avatar']) || !is_array($_FILES['avatar'])) throw new DomainException('Choose an image to upload.');
        $file = $_FILES['avatar'];
        if ((int) $file['error'] !== UPLOAD_ERR_OK || ((int) $file['size']) > 5 * 1024 * 1024) {
            throw new DomainException('Choose a JPG, PNG, WebP or GIF up to 5 MB.');
        }
        if (@getimagesize((string) $file['tmp_name']) === false) throw new DomainException('Choose a valid image file.');
        $mime    = (string) (@mime_content_type((string) $file['tmp_name']) ?: '');
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
        if (!isset($allowed[$mime])) throw new DomainException('That image format is not supported.');

        $dir = dirname(__DIR__, 2) . '/uploads/avatars';
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('Avatar directory is unavailable.');
        $name = 'managed_' . $app . '_' . $id . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
        if (!move_uploaded_file((string) $file['tmp_name'], $dir . '/' . $name)) throw new RuntimeException('Could not save the uploaded image.');
        $rootUrl = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/dashboard/api/dummy-users.php'), 3)), '/');
        $stored = ($app === 'learnify' ? '' : $rootUrl . '/') . 'uploads/avatars/' . $name;

        // Each app names its picture column differently.
        $column = match ($app) {
            'learnify' => 'avatar',
            'hearnify' => 'photo_url',
            'paldearn' => 'avatar',
            'tracearn' => 'avatar_url',
            default    => throw new DomainException('Unknown app.'),
        };
        $table = match ($app) {
            'learnify' => 'users', 'hearnify' => 'hf_users',
            'paldearn' => 'pe_users', 'tracearn' => 'tr_users',
        };
        try {
            DashboardDummyUserService::db($app)
                ->prepare("UPDATE `{$table}` SET `{$column}` = ? WHERE id = ? AND is_dummy = 1")
                ->execute([$stored, $id]);
        } catch (Throwable $e) {
            @unlink($dir . '/' . $name);
            throw $e;
        }
        dashJson(['success' => true, 'message' => 'Picture updated.', 'avatar' => $stored]);
    }

    dashJson(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Managed accounts API: ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'That action failed safely.'], 500);
}
