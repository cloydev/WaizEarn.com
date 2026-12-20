<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/bootstrap.php';

$action = $hfApiAction ?? (string) ($_GET['action'] ?? 'bootstrap');
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$input = hfInput();

try {
    if ($action === 'auth') {
        if ($method !== 'POST') hfJson(['success'=>false,'error'=>['code'=>'METHOD_NOT_ALLOWED','message'=>'POST required.']], 405);
        $rawInitData = trim((string) ($input['init_data'] ?? ''));
        $telegram = hfValidateTelegramInitData($rawInitData);
        // A WebView refresh does not always replay tgWebAppData. The secure
        // server session is already the authenticated identity, so keep it
        // instead of falsely telling the member to open Telegram again.
        if (!$telegram && $rawInitData === '' && hfCurrentUser()) {
            hfJson(['success'=>true,'data'=>hfBootstrapState(hfRequireUser())]);
        }
        if (!$telegram && !hfIsDevelopment()) hfJson(['success'=>false,'error'=>['code'=>'INVALID_TELEGRAM_AUTH','message'=>'Telegram could not verify this launch. Close Hearnify and reopen it from @'.hfConfig('telegram_bot_username','hearnify_bot').'.']], 401);
        if ($telegram) { session_regenerate_id(true); $authenticated=hfAuthenticateTelegramUser($telegram);InviteGuardService::seen($authenticated);hfAttachReferral($authenticated,(string)($input['start_param']??''));
            // Promoters agent link (startapp=wpa_<code>, 2026-11-19): read from the SIGNED launch data, recorded for the agent.
            parse_str($rawInitData,$hfLaunch);$hfStart=(string)($hfLaunch['start_param']??'');
            if(stripos($hfStart,'wpa_')!==false){require_once dirname(__DIR__,2).'/shared/promoter-agents.php';waizAgentTouch('hearnify',(int)$telegram['id'],$hfStart,(string)($telegram['first_name']??''));} }
        elseif (!hfIsDevelopment()) hfJson(['success'=>false,'error'=>['code'=>'SERVICE_SETUP_REQUIRED','message'=>'Hearnify is being prepared. Please return soon.']], 503);
        $authState = hfBootstrapState(hfRequireUser());
        /*
         * The maintenance / coming-soon screen signs the viewer in with this same
         * call. A listener on the operator's Access list gets a short signed
         * ticket back, and the screen reopens the app with ?hf_admin=… — the one
         * route that needs no cookie. Before this, a closed Hearnify could not
         * be opened by its own operator on a first launch from Telegram: the
         * page request carries no identity (Telegram puts the launch data in the
         * URL fragment), so the guard only ever saw a stranger.
         */
        if ($telegram && class_exists('AccessGuardService') && function_exists('waizMaintenanceFor')
            && (waizMaintenanceFor('hearnify') !== null || (function_exists('waizComingSoonFor') && waizComingSoonFor('hearnify')))
            && AccessGuardService::isConfiguredAdmin()) {
            $authState['admin_ticket'] = AccessGuardService::mintTicket((string) (int) $telegram['id'], 600);
        }
        hfJson(['success'=>true,'data'=>$authState]);
    }

    /*
     * The ad/DNS guard is answered BEFORE the user is required.
     *
     * A player whose DNS refuses our ad hosts still has to be able to report
     * that — the report is how they get unblocked again once they fix it — so
     * this endpoint sits outside both the auth check and the earning gate
     * below. It writes a verdict and nothing else.
     */
    if ($action === 'adguard') {
        $viewer = hfCurrentUser() ?? [];
        if ($method === 'GET') hfJson(['success'=>true,'data'=>AccessGuardService::adGuardConfig()
                                                          + ['blocked'=>AccessGuardService::adGuardBlocked($viewer)]]);
        hfJson(['success'=>true,'data'=>AccessGuardService::adGuardReport($input, $viewer)]);
    }

    $user = hfRequireUser();
    if ($method === 'POST') hfRequireCsrf($input);
    InviteGuardService::seen($user);   // invite guard (2026-11-13): this request's device, once per session

    require_once dirname(__DIR__,2).'/shared/social-membership.php';
    if($action==='social'){
        if($method!=='POST')hfJson(['success'=>false,'error'=>['code'=>'METHOD_NOT_ALLOWED','message'=>'POST required.']],405);
        hfRateLimit('social',20,60);
        if(hfIsDevelopment())hfJson(['success'=>true,'data'=>WaizSocial::preview('hearnify',$input)]);
        hfJson(['success'=>true,'data'=>WaizSocial::dispatch(getHearnifyDB(),'hearnify',$user,$input)]);
    }
    if($method==='POST'&&!hfIsDevelopment()&&WaizSocial::protects('hearnify',$action,$input)
        &&!WaizSocial::allowed(getHearnifyDB(),(int)$user['id'],(int)($user['telegram_id']??0))){
        hfJson(['success'=>false,'join_required'=>true,'error'=>['code'=>'JOIN_REQUIRED','message'=>'Join the three channels to continue.']],403);
    }

    $limits=['listen-start'=>[12,60],'listen-heartbeat'=>[12,60],'claim'=>[10,60],'spin'=>[8,60],'redeem'=>[5,600],'recovery'=>[20,600],'library'=>[30,60],'share'=>[10,60],'feedback'=>[5,600],'tasks'=>[15,60],'adsgram-task'=>[30,60],'upload'=>[3,600],'invite-status'=>[10,60],'daily-progress'=>[20,60],'streak'=>[20,60],'public-playlists'=>[20,60],'notifications'=>[40,60],'announcements'=>[20,60],'withdraw-feed'=>[20,60],'boost'=>[20,60],'energy'=>[30,60],'bonus'=>[30,60],'set-language'=>[12,60],'history'=>[20,60],'catalogue'=>[40,60],'report'=>[6,600],'play-log'=>[40,60],'queue'=>[20,60],'get-code'=>[20,60],'tricks'=>[20,60],'adguard'=>[20,60],'pulse'=>[40,60],'gift'=>[20,60],'tour'=>[30,60],'bot-updates'=>[20,60],'set-currency'=>[12,60]];
    if($method==='POST'&&isset($limits[$action]))hfRateLimit($action,$limits[$action][0],$limits[$action][1]);
    if($method==='POST'&&$action==='hearn-cash')hfRateLimit('hearn-cash:'.(string)($input['operation']??'withdraw'),20,60);
    if($method==='POST'&&$action==='hearn-run')hfRateLimit('hearn-run:'.(string)($input['operation']??''),30,60);

    switch ($action) {
        case 'activity-notices':
            require_once dirname(__DIR__, 2) . '/shared/activity-notices.php';
            hfJson(['success' => true, 'data' => waizNoticeFeed('hearnify', (int) $user['id'],
                waizHearnifyNotices(getHearnifyDB(), (int) $user['id'], hfLocalePayload($user)['currency']))]);
        case 'bootstrap':
            hfJson(['success'=>true,'data'=>hfBootstrapState($user)]);

        // Earnings and withdrawal history, read from the ledgers rather than the
        // session so the record survives a logout. `kind` keeps the payload small
        // because the profile opens one list at a time.
        case 'history': {
            $kind = (string) ($_GET['kind'] ?? $input['kind'] ?? 'earnings');
            $uid  = (int) $user['id'];
            $loc  = hfLocalePayload($user);
            if ($kind === 'withdrawals') {
                $rows = [];
                // Automatic TON payouts (2026-11-13): settle what the system sender finished before listing.
                HearnTonPayout::sync($uid);
                try {
                    $st = getHearnifyDB()->prepare(
                        'SELECT request_uuid, points, currency_code, cash_amount, net_amount, method, payout_masked,
                                status, created_at, paid_at, payment_reference, admin_note
                           FROM hf_redemptions WHERE user_id = ? ORDER BY id DESC LIMIT 50');
                    $st->execute([$uid]);
                    $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
                } catch (Throwable $e) { error_log('hearnify history withdrawals: ' . $e->getMessage()); }
                hfJson(['success'=>true,'data'=>['kind'=>'withdrawals','locale'=>$loc,'rows'=>array_map(static function (array $r) use ($loc): array {
                    $amount = (float) ($r['net_amount'] ?? 0) > 0 ? (float) $r['net_amount'] : (float) ($r['cash_amount'] ?? 0);
                    $display = waizMoneyDisplay($amount, (string) ($r['currency_code'] ?? 'PHP'), $loc['currency']);
                    return [
                        'id'      => substr((string) $r['request_uuid'], 0, 8),
                        'points'  => (int) $r['points'],
                        'amount'  => $amount,
                        'amount_label' => $display['label'],
                        'display_currency' => $display['currency'],
                        'source_amount_label' => $display['source_label'],
                        'currency'=> (string) ($r['currency_code'] ?? ''),
                        'method'  => (string) $r['method'],
                        'account' => (string) ($r['payout_masked'] ?? ''),
                        'status'  => (string) $r['status'],
                        // Your own payout's transfer reference (2026-10-23), so you can match it with your wallet.
                        'reference' => (string) $r['status'] === 'paid' ? (string) ($r['payment_reference'] ?? '') : '',
                        'at'      => (string) ($r['paid_at'] ?: $r['created_at']),
                        // Sent by the system TON wallet (Withdraw now, 2026-11-13); the operator's note itself never leaves.
                        'auto'    => str_starts_with((string) ($r['admin_note'] ?? ''), 'Automatic TON payout'),
                    ];
                }, $rows)]]);
            }
            $rows = [];
            try {
                $st = getHearnifyDB()->prepare(
                    'SELECT direction, points, balance_after, event_type, created_at
                       FROM hf_point_ledger WHERE user_id = ? ORDER BY id DESC LIMIT 60');
                $st->execute([$uid]);
                $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
            } catch (Throwable $e) { error_log('hearnify history earnings: ' . $e->getMessage()); }
            hfJson(['success'=>true,'data'=>['kind'=>'earnings','locale'=>$loc,'rows'=>array_map(static function (array $r): array {
                return [
                    'direction' => (string) $r['direction'],
                    'points'    => (int) $r['points'],
                    'balance'   => (int) $r['balance_after'],
                    'event'     => (string) $r['event_type'] === 'admin_withdraw' ? 'redemption' : (string) $r['event_type'],
                    'at'        => (string) $r['created_at'],
                ];
            }, $rows)]]);
        }

        // Persist the app's language choice independently of country/currency.
        case 'set-language': {
            if ($method !== 'POST') hfJson(['success'=>false,'error'=>['code'=>'METHOD_NOT_ALLOWED','message'=>'POST required.']], 405);
            hfLocaleEngine();
            $requested = (string) ($input['language'] ?? '');
            $language = function_exists('waizNormalizeLanguage') ? waizNormalizeLanguage($requested) : 'english';
            $supported = function_exists('waizLanguageTable') ? array_keys(waizLanguageTable()) : ['english'];
            // Check the REQUEST, not the normalised value: normalisation turns
            // anything unknown into English, so testing that always passed and
            // an unsupported language came back as a silent success.
            $known = !function_exists('waizIsKnownLanguage') || waizIsKnownLanguage($requested);
            if (!$known || !in_array($language, $supported, true)) {
                hfJson(['success'=>false,'error'=>['code'=>'INVALID_LANGUAGE','message'=>'That language is not available.']], 422);
            }
            // Demo mode has no database at all — getHearnifyDB() throws, which is
            // exactly how hfHasDatabase() detects it. Writing unconditionally made
            // every demo language switch fail with SAVE_FAILED. The session copies
            // below are the source of truth there, so skip the row update.
            if (hfHasDatabase()) {
                try {
                    getHearnifyDB()->prepare('UPDATE hf_users SET language_code = ? WHERE id = ?')
                        ->execute([$language, (int) $user['id']]);
                } catch (Throwable $e) {
                    error_log('hearnify set-language: ' . $e->getMessage());
                    hfJson(['success'=>false,'error'=>['code'=>'SAVE_FAILED','message'=>'Could not save your language.']], 500);
                }
                // 2026-11-26: a picked language also carries the instructions and "How it works" (shared/help-language.php).
                try { hfEnsurePrefColumns(); getHearnifyDB()->prepare('UPDATE hf_users SET language_chosen = 1 WHERE id = ?')->execute([(int) $user['id']]); }
                catch (Throwable $e) { error_log('hearnify language_chosen: ' . $e->getMessage()); }
            }
            $user['language'] = $language;
            $user['language_chosen'] = 1;
            if (!empty($_SESSION['hf_user']) && is_array($_SESSION['hf_user'])) $_SESSION['hf_user']['language_chosen'] = 1;
            // The row is updated, but hfCurrentUser() serves the SESSION copy —
            // leaving it stale made the app snap straight back to the old
            // language and currency on the very next request. Refresh both
            // cached shapes so the choice actually sticks.
            if (!empty($_SESSION['hf_user']) && is_array($_SESSION['hf_user'])) {
                $_SESSION['hf_user']['language'] = $language;
                $_SESSION['hf_user']['language_code'] = $language;
            }
            if (!empty($_SESSION['hf_demo']) && is_array($_SESSION['hf_demo'])) {
                $_SESSION['hf_demo']['language'] = $language;
            }
            require_once dirname(__DIR__) . '/lang.php';
            hfJson(['success'=>true,'data'=>['language'=>$language,'locale'=>hfLocalePayload($user),'cash'=>hfCashEquivalent($user, []),
                'strings'=>['lang'=>$language,'t'=>hfStrings($language),'ui'=>hfUiDictionary($language),'ui_v'=>hfUiVersion($language)]]]);
        }
        /*
         * The catalogue: Audius.
         *
         * Listener uploads were removed on 2026-09-11. Every track now comes from
         * the Audius network — the operator's featured music first (dashboard →
         * Hearnify → Music), then this week's trending, or a search. Each track
         * carries what it pays (its boost, if any) and is remembered in the
         * session catalogue, so listen-start can check it was really served.
         */
        case 'tracks':
        case 'trending':
        case 'search': {
            $query = mb_substr(trim((string) ($_GET['q'] ?? $input['q'] ?? '')), 0, 80);
            $genre = mb_substr(trim((string) ($_GET['genre'] ?? $input['genre'] ?? '')), 0, 40);
            $audius = AudiusMusicProvider::make();
            $albums = []; $playlists = [];
            if ($query !== '') {
                $tracks = $audius->searchTracks($query, 40);
                foreach ($audius->searchPlaylists($query, 10) as $collection) {
                    if (!empty($collection['is_album'])) $albums[] = $collection; else $playlists[] = $collection;
                }
            } elseif ($genre !== '') {
                $tracks = $audius->getTrending(50, $genre);
            } else {
                // The operator's own music leads; this week's trending fills the rest.
                $tracks = array_merge($audius->featuredTracks(30), $audius->getTrending(50));
            }
            hfJson(['success'=>true,'data'=>['tracks'=>CatalogueService::serve($tracks),'albums'=>$albums,'playlists'=>$playlists,
                'source'=>$query !== '' ? 'search' : ($genre !== '' ? 'genre' : 'featured'),
                'provider_ready'=>hfAudiusEnabled()]]);
        }
        case 'collection': {
            $id = trim((string) ($_GET['id'] ?? ''));
            if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id)) throw new DomainException('INVALID_COLLECTION');
            $audius = AudiusMusicProvider::make();
            hfJson(['success'=>true,'data'=>['collection'=>$audius->getPlaylist($id),
                'tracks'=>CatalogueService::serve($audius->getPlaylistTracks($id, 100))]]);
        }
        /**
         * The listener's own library.
         *
         * AD-GATED OPERATIONS. Saving a song into a playlist or an album is the
         * one library action with real intent behind it — the listener wants to
         * keep that track — which makes it the natural place for a rewarded ad.
         * Removing, renaming and reordering are never gated: charging someone an
         * ad to TIDY their own library would be hostile, and it earns nothing
         * because nobody would do it.
         *
         * Which operations are gated is a dashboard switch (`library_ad_enabled`),
         * off-able in one click if it ever hurts retention.
         */
        case 'library': {
            $service = new LibraryService();
            if ($method === 'GET') hfJson(['success'=>true,'data'=>$service->get($user)]);
            if ($service->needsRewardedAd($user, $input)) {
                hfJson(['success'=>true,'data'=>AdGateService::run($user, 'library_add', $input, fn() => $service->mutate($user,$input))]);
            }
            hfJson(['success'=>true,'data'=>$service->mutate($user,$input)]);
        }
        case 'listen-start': {
            $submitted = (array) ($input['track'] ?? []);
            $providerName = strtolower(trim((string) ($submitted['provider'] ?? '')));
            $trackId = trim((string) ($submitted['track_id'] ?? ''));
            // Audius is the only catalogue. Anything else — an old upload still
            // sitting in a saved playlist, a hand-made request — plays nothing.
            if ($providerName !== 'audius' || !preg_match('/^[A-Za-z0-9_-]{1,64}$/', $trackId)) throw new DomainException('INVALID_TRACK');
            $track = (array) ($_SESSION['hf_catalog']['audius:' . $trackId] ?? []);
            if (!$track) {
                // Served before this session (a favourite, a saved playlist):
                // look it up once on Audius and run the same checks.
                $fresh = AudiusMusicProvider::make()->getTrack($trackId);
                $track = $fresh ? (CatalogueService::serve([$fresh])[0] ?? []) : [];
            }
            if (!$track || empty($track['is_streamable'])) throw new DomainException('INVALID_TRACK');
            if (empty($track['reward_eligible'])) throw new DomainException('TRACK_NOT_REWARD_ELIGIBLE');
            $track['audio_time'] = max(0, (float) ($submitted['audio_time'] ?? 0));
            hfJson(['success'=>true,'data'=>(new ListeningService())->start($user, $track)]);
        }
        case 'listen-heartbeat':
            hfJson(['success'=>true,'data'=>(new ListeningService())->heartbeat($user, $input)]);
        /**
         * Collect a finished listen cycle.
         *
         * The client has always played an ad here, but the SERVER never checked
         * for one — so this endpoint was directly callable, unlimited, with no
         * ad. It now runs the same server-issued token gate as every other
         * rewarded action.
         */
        case 'claim': {
            $listening = new ListeningService();
            $cycleToken = (string) ($input['token'] ?? '');
            $listening->assertClaimable($user, $cycleToken);
            if (hfHasDatabase()) {
                // run(): a claim that fails after its ad (the session moved on,
                // the pool ran dry) keeps the watched ad as a credit for the
                // next claim instead of losing it.
                hfJson(['success'=>true,'data'=>AdGateService::run($user, 'listen_claim', $input, fn() => $listening->claim($user, $cycleToken))]);
            }
            hfJson(['success'=>true,'data'=>$listening->claim($user, $cycleToken)]);
        }
        case 'bonus-popup':
        {
        if ($method!=='POST') hfJson(['success'=>false],405);
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        require_once dirname(__DIR__,2).'/shared/bonus-popup.php';
        hfJson(['success'=>true,'data'=>waizBonusPopup(getHearnifyDB(),'hearnify',(int)$user['id'],(string)($input['operation']??'state'),(string)($input['token']??''))]);
    }
        case 'adsgram-task':
        {
        if ($method!=='POST') hfJson(['success'=>false],405);
        $operation = (string) ($input['operation'] ?? 'state');
        if (!in_array($operation, ['state','prepare','fallback'], true)) hfJson(['success'=>false,'error'=>['code'=>'INVALID_TASK_ACTION','message'=>'Unknown AdsGram task action.']],400);
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        require_once dirname(__DIR__,2).'/shared/adsgram-hearnify-tasks.php';
        $db = getHearnifyDB();
        $block = (string)($input['block_id']??'');
        $taskScope = waizHearnifyAdsgramTaskScope((string)($input['task_scope'] ?? 'bonus'));
        if ($operation === 'fallback') {
            waizEnsureHearnifyAdsgramTaskSchema($db);
            AdGateService::ensureSchema($db);
            if (trim((string)($input['ad_token']??'')) === '') {
                $state = waizHearnifyAdsgramTaskState($db,(int)$user['id'],$block,false,$taskScope);
                if (empty($state['armed']) || empty($state['available'])) {
                    hfJson(['success'=>true,'data'=>['ok'=>false,'msg'=>$state['msg']??'Open an AdsGram task before using a rewarded ad.']+$state]);
                }
            }
            $db->beginTransaction();
            try {
                $result = AdGateService::run($user,'adsgram_task_fallback',$input,
                    fn()=>waizHearnifyAdsgramTaskFallbackCredit($db,(int)$user['id'],$block,$taskScope));
                if ($db->inTransaction()) $db->commit();
                hfJson(['success'=>true,'data'=>$result]);
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                throw $e;
            }
        }
        hfJson(['success'=>true,'data'=>waizHearnifyAdsgramTaskState($db,(int)$user['id'],$block,$operation==='prepare',$taskScope)]);
    }
        case 'point-hold':
        {
        if ($method!=='POST') hfJson(['success'=>false],405);
        $kind = (string)($input['operation'] ?? '');
        $placement = match ($kind) {'ad'=>'point_hold_ad','task-ad'=>'point_hold_task_ad',default=>''};
        $releaseKind = $kind === 'task-ad' ? 'task' : 'ad';
        if ($placement === '') hfJson(['success'=>false,'error'=>['code'=>'INVALID_OPERATION','message'=>'Unknown points release action.']],422);
        $db = getHearnifyDB();
        PointHoldService::ensureSchema($db);
        if ($releaseKind === 'task') {
            require_once dirname(__DIR__,2).'/shared/adsgram-hearnify-tasks.php';
            waizEnsureHearnifyAdsgramTaskSchema($db);
        }
        AdGateService::ensureSchema($db);
        if (trim((string)($input['ad_token']??'')) === '') {
            $holdState=PointHoldService::state((int)$user['id']);
            $available=$kind==='task-ad'?!empty($holdState['task_available']):!empty($holdState['ad_available']);
            if(!$available)hfJson(['success'=>true,'data'=>['ok'=>false,'point_hold_state'=>$holdState,
                'msg'=>'This held-points release is cooling down or has reached today’s limit.']]);
        }
        hfJson(['success'=>true,'data'=>AdGateService::run($user,$placement,$input,function()use($user,$releaseKind,$db){
            $db->beginTransaction();
            try {
                $result=PointHoldService::releaseLocked($db,(int)$user['id'],$releaseKind);
                if(empty($result['ok']))throw new DomainException($result['msg']??'The held points could not be released.');
                if($releaseKind==='task')$db->prepare("UPDATE hf_adsgram_task_log SET credited_at=UTC_TIMESTAMP()
                    WHERE user_id=? AND task_scope='conversion_hold' AND credited_at IS NULL
                      AND armed_at>=UTC_TIMESTAMP()-INTERVAL " . WAIZ_HEARNIFY_ADSGRAM_TASK_TTL_MINUTES . " MINUTE")
                    ->execute([(int)$user['id']]);
                $db->commit();
                return ['ok'=>true,'released'=>(int)$result['released'],'point_hold_state'=>$result['state']??[]];
            } catch(Throwable $e) {
                if($db->inTransaction())$db->rollBack();
                throw $e;
            }
        })]);
    }
        case 'tasks':
            if($method==='GET')hfJson(['success'=>true,'data'=>ProgressionService::state($user)]);
            $taskState = ProgressionService::state($user);
            if(isset($input['weekly_percent'])) {
                $percent = (int) $input['weekly_percent'];
                $reward = null;
                foreach (($taskState['season']['progress_rewards'] ?? []) as $candidate) if ((int) $candidate['percent'] === $percent) $reward = $candidate;
                if (!$reward || empty($reward['claimable'])) throw new DomainException('WEEKLY_REWARD_NOT_READY');
                if (hfHasDatabase()) {
                    hfJson(['success'=>true,'data'=>AdGateService::run($user, 'weekly_task', $input, fn() => ProgressionService::claimWeeklyProgress($user,$percent))]);
                }
                hfJson(['success'=>true,'data'=>ProgressionService::claimWeeklyProgress($user,$percent)]);
            }
            $taskId = (int) ($input['task_id'] ?? 0);
            $task = null; $taskScope = '';
            foreach (($taskState['daily'] ?? []) as $candidate) if ((int) $candidate['id'] === $taskId) { $task = $candidate; $taskScope = 'daily'; }
            foreach (($taskState['season']['tasks'] ?? []) as $candidate) if ((int) $candidate['id'] === $taskId) { $task = $candidate; $taskScope = 'season'; }
            if (!$task || empty($task['claimable'])) throw new DomainException('TASK_NOT_READY');
            if (hfHasDatabase() && $taskScope === 'season') {
                hfJson(['success'=>true,'data'=>AdGateService::run($user, 'weekly_task', $input, fn() => ProgressionService::claim($user,$taskId))]);
            }
            hfJson(['success'=>true,'data'=>ProgressionService::claim($user,$taskId)]);
        // What this app's listeners play most, what you played last, and search.
        case 'catalogue': {
            $view = (string) ($_GET['view'] ?? $input['view'] ?? 'discover');
            $q    = mb_substr(trim((string) ($_GET['q'] ?? $input['q'] ?? '')), 0, 80);
            if ($view === 'search' || $q !== '') {
                hfJson(['success'=>true,'data'=>['view'=>'search','query'=>$q,
                    'tracks'=>$q === '' ? [] : CatalogueService::serve(AudiusMusicProvider::make()->searchTracks($q, 40))]]);
            }
            if ($view === 'recent') {
                hfJson(['success'=>true,'data'=>['view'=>'recent','tracks'=>CatalogueService::serve(CatalogueService::lastPlayed((int) $user['id']))]]);
            }
            hfJson(['success'=>true,'data'=>[
                'view'      => 'discover',
                'week'      => CatalogueService::serve(CatalogueService::mostPlayed(7, 20)),
                'today'     => CatalogueService::serve(CatalogueService::mostPlayed(1, 10)),
                'recent'    => CatalogueService::serve(CatalogueService::lastPlayed((int) $user['id'], 12)),
                'playlists' => LibraryService::publicPlaylists(8),
            ]]);
        }
        // Fire-and-forget play counter. Never blocks or fails playback.
        case 'play-log': {
            if ($method !== 'POST') hfJson(['success'=>false,'error'=>['code'=>'METHOD_NOT_ALLOWED','message'=>'POST required.']], 405);
            CatalogueService::logPlay((int) $user['id'], (array) ($input['track'] ?? []), (int) ($input['seconds'] ?? 0));
            hfJson(['success'=>true,'data'=>['logged'=>true]]);
        }

        case 'redeem':
            if ($method === 'GET') hfJson(['success'=>true,'data'=>(new RedemptionService())->quote($user)+['history'=>$_SESSION['hf_redemptions']??[]]]);
            try{
                // Receipt email (2026-11-28): asked for before anything changes; the receipt follows the saved request.
                require_once HEARNIFY_ROOT.'/services/AccountRecoveryService.php';
                $hfRcpt=AccountRecoveryService::receiptEmail($user,$input);
                $hfOut=(new RedemptionService())->create($user, $input);
                $hfOut['receipt']=AccountRecoveryService::queueReceipt($user,$hfRcpt,(string)($hfOut['id']??''),$hfOut);
                hfJson(['success'=>true,'data'=>$hfOut]);
            }
            catch(WzrError $e){ hfJson(['success'=>false,'receipt_email_required'=>true,'error'=>wzrErrorPayload($e)],422); }
            catch(DomainException $e){
                $codes=['QR_REQUIRED'=>'Upload the QR code of your wallet.',
                        'QR_INVALID'=>'That QR image could not be used. Upload a clear PNG or JPG screenshot.',
                        'QR_UNAVAILABLE'=>'QR payouts are not available right now. Enter your account details.',
                        'ACCOUNT_TON_INVALID'=>'Enter a valid TON wallet address.',
                        'INVALID_PAYOUT_DETAILS'=>'Choose a valid payout method.',
                        'BELOW_MINIMUM'=>'Keep listening — you have not reached the minimum yet.',
                        // Money guard (2026-11-13): one cash-out a day, and only from a balance its ledger explains.
                        'ALREADY_WITHDREW_TODAY'=>'You can withdraw once a day. Try again tomorrow.',
                        'BALANCE_REVIEW'=>'Your points need a quick check by support before they can be cashed out. Please contact support.',
                        'ACCOUNT_NAME_REQUIRED'=>'Enter the account owner name.',
                        'ACCOUNT_REQUIRED'=>'Enter the account number, address, or email.',
                        'ACCOUNT_EMAIL_INVALID'=>'Enter a valid PayPal email.',
                        'ACCOUNT_NUMBER_INVALID'=>'Check the wallet account number.'];
                hfJson(['success'=>false,'error'=>['code'=>$e->getMessage(),
                    'message'=>$e instanceof WaizWeeklyLimitException ? $e->text : ($codes[$e->getMessage()]??'That cash out could not be started.')]],422);
            }
        // Settings › About › Recover my old account + the receipt-email sheet (2026-11-28, services/AccountRecoveryService.php).
        // POST operation: state | start | verify | merge | email.
        case 'recovery':
            require_once HEARNIFY_ROOT.'/services/AccountRecoveryService.php';
            if(!hfHasDatabase())hfJson(['success'=>false,'error'=>['code'=>'RECOVERY_UNAVAILABLE','message'=>wzrMessage('RECOVERY_UNAVAILABLE')]],503);
            try{ hfJson(['success'=>true,'data'=>AccountRecoveryService::dispatch($user,$input)]); }
            catch(Throwable $e){ hfJson(['success'=>false,'error'=>wzrErrorPayload($e)],422); }
        case 'feedback':
            if($method==='GET')hfJson(['success'=>true,'data'=>companyFeedbackList(getHearnifyDB(),'hf','Hearnify',(int)$user['id'])]);
            if((string)($input['operation']??'')==='reply'){$reply=companyFeedbackUserReply(getHearnifyDB(),'hf','Hearnify',(int)$user['id'],(int)($input['thread_id']??0),(string)($input['message']??''));if(empty($reply['ok']))hfJson(['success'=>false,'error'=>['code'=>'INVALID_FEEDBACK_REPLY','message'=>$reply['msg']??'Reply failed.']],422);hfJson(['success'=>true,'data'=>$reply]);}
            $feedback=companyFeedbackSubmit(getHearnifyDB(),'hf','Hearnify',['id'=>(int)$user['id'],'name'=>hfDisplayName($user)],(string)($input['category']??''),(string)($input['subject']??''),(string)($input['message']??''));
            if(empty($feedback['ok']))hfJson(['success'=>false,'error'=>['code'=>'INVALID_FEEDBACK','message'=>$feedback['msg']??'Check your feedback details.']],422);
            hfJson(['success'=>true,'data'=>$feedback]);
        case 'spin':
            // GET describes the wheel and anything banked; POST pulls it.
            if($method==='GET')hfJson(['success'=>true,'data'=>[
                'board'=>RewardService::prizeBoard(),
                'vault'=>RewardService::vault($user),
                'tickets'=>(int)($user['tickets']??0)]]);
            if((string)($input['operation']??'')==='release'){
                try{ hfJson(['success'=>true,'data'=>RewardService::release($user)]); }
                catch(DomainException $e){
                    $codes=['INVITES_REQUIRED'=>'Invite more friends to release it.',
                            'NOTHING_TO_RELEASE'=>'Nothing is waiting to be released.'];
                    hfJson(['success'=>false,'error'=>['code'=>$e->getMessage(),
                        'message'=>$codes[$e->getMessage()]??'That could not be released.']],422);
                }
            }
            hfJson(['success'=>true,'data'=>(new RewardService())->spin($user)]);
        /*
         * Rankings. GET ?board=weekly (Weekly Listening Chart, the default) or
         * ?board=monthly (Monthly Invite League). POST operations:
         *   claim_retained — fold an unlocked retained bundle into this month
         *   seen_prize     — mark result notices (ids) as seen
         */
        case 'ranking':
            if($method!=='GET'&&(string)($input['operation']??'')==='seen_prize'){
                hfJson(['success'=>true,'data'=>['marked'=>RankingService::markSeen((int)$user['id'],(array)($input['ids']??[]))]]);
            }
            if($method!=='GET'&&(string)($input['operation']??'')==='claim_retained'){
                try{ hfJson(['success'=>true,'data'=>ProgressionService::claimRetained($user)]); }
                catch(DomainException $e){
                    $codes=['RETAIN_NOT_READY'=>'Nothing is unlocked to claim yet.',
                            'DATABASE_REQUIRED'=>'Ranking is unavailable right now.'];
                    hfJson(['success'=>false,'error'=>['code'=>$e->getMessage(),
                        'message'=>$codes[$e->getMessage()]??'That could not be claimed.']],422);
                }
            }
            /* Since 2026-10-03 the Rank screen is Pulse only, weekly: SOLO
               (open to everyone) and FRIENDS (needs friends invited this
               week). The old chart / league boards stay readable for any
               client still asking for them. */
            $rankBoard=(string)($_GET['board']??$input['board']??'pulse_solo');
            if(in_array($rankBoard,['pulse_solo','pulse_weekly'],true))hfJson(['success'=>true,'data'=>PulseService::board($user,'solo')]);
            if(in_array($rankBoard,['pulse_friends','pulse_monthly'],true))hfJson(['success'=>true,'data'=>PulseService::board($user,'friends')]);
            $rankBoard=$rankBoard==='monthly'?'monthly':'weekly';
            hfJson(['success'=>true,'data'=>RankingService::board($user,$rankBoard)]);
        // Hearn Cash requests move to manual payout review after validation.
        // Hearn Cash v2 (owner, 2026-11-19): running Hearn Cash, minute grants, the boost and direct withdrawals.
        case 'hearn-run':
            $hrCodes=['HC_V2_OFF'=>'Hearn Cash running opens soon.',
                'HC_DAILY_DONE'=>'You used all of today\'s runs. New runs open tomorrow.',
                'HC_COOLDOWN'=>'Cooling down — your next run opens in a moment.',
                'HC_NO_UNLOCK'=>'Tap Start run first.',
                'HC_ADS_DONE'=>'Ads done — finish the bonus tasks to start the run.',
                'HC_NEED_ADS'=>'Watch the ads first.',
                'HC_NEED_TASKS'=>'Finish the bonus tasks first.',
                'HC_NOTHING_TO_CLAIM'=>'Nothing to claim right now.',
                'HC_BOOST_UNAVAILABLE'=>'The boost is not available right now.',
                'HC_BOOST_DAILY_DONE'=>'You already took today\'s boost.',
                'HC_BOOST_REF'=>'Enter the GCash reference number (digits only).',
                'HC_BOOST_REF_USED'=>'That reference number was already sent.',
                'HC_BOOST_PENDING'=>'Your payment is being checked. You will get the boost once it is confirmed.',
                'HC_IMAGE_INVALID'=>'Upload a clear PNG or JPG screenshot.',
                'HC_IMAGE_TOO_BIG'=>'That image is too large (4 MB max).',
                'HC_STEP_WAIT'=>'One minute between ads — the next one opens in a moment.',
                'HC_INVITES_NOT_READY'=>'Invite more friends to reach the next reward.',
                'HC_INVITES_OFF'=>'Invite rewards are paused right now.',
                'NOT_ENOUGH_STREAK'=>'You do not have enough streak for that yet.','CONVERT_UNAVAILABLE'=>'The streak converter is paused right now.',
                'HC_WITHDRAW_PAUSED'=>'Withdrawals are paused for a moment. Please try again later.',
                'ALREADY_WITHDREW_TODAY'=>'You can withdraw once a day. Try again tomorrow.',
                'BALANCE_REVIEW'=>'Your Hearn Cash needs a quick check by support before it can be withdrawn. Please contact support.',
                'TIER_NOT_REACHED'=>'You need more Hearn Cash for that amount.',
                'INVALID_TIER'=>'Pick one of the amounts shown.',
                'INVALID_PAYOUT_DETAILS'=>'Choose a valid payout method.',
                'QR_REQUIRED'=>'Upload the QR code of your wallet.','QR_INVALID'=>'That QR image could not be used. Upload a clear PNG or JPG screenshot.',
                'QR_UNAVAILABLE'=>'QR payouts are not available right now. Enter your account details.',
                'ACCOUNT_TON_INVALID'=>'Enter a valid TON wallet address.','ACCOUNT_REQUIRED'=>'Enter the account we should pay.',
                'ACCOUNT_NAME_REQUIRED'=>'Enter the account owner name.','ACCOUNT_EMAIL_INVALID'=>'Enter a valid PayPal email.',
                'ACCOUNT_NUMBER_INVALID'=>'Check the wallet account number.'];
            try{
                if($method==='GET'){
                    // The admin's GCash QR as a data URL: an <img> request cannot carry the Telegram header sign-in.
                    if((string)($_GET['op']??'')==='qr'){
                        $hrQr=HearnRunService::settings()['gcash_qr'];$hrFile=$hrQr!==''?HEARNIFY_ROOT.'/storage/'.$hrQr:'';
                        if($hrFile===''||!is_file($hrFile)||!str_starts_with((string)realpath($hrFile),(string)realpath(HEARNIFY_ROOT.'/storage/hc-boost')))hfJson(['success'=>true,'data'=>['qr'=>'']]);
                        hfJson(['success'=>true,'data'=>['qr'=>'data:'.(mime_content_type($hrFile)?:'image/png').';base64,'.base64_encode((string)file_get_contents($hrFile))]]);
                    }
                    hfJson(['success'=>true,'data'=>HearnRunService::state($user)]);
                }
                $hrOp=(string)($input['operation']??'');$hrKind=(string)($input['kind']??'run')==='boost'?'boost':'run';
                if($hrOp==='open')hfJson(['success'=>true,'data'=>HearnRunService::unlockOpen($user,$hrKind)]);
                // Checked before the ad plays (no token yet): an open unlock that still needs ads, past the 1-minute gap.
                if($hrOp==='ad'){if(empty($input['ad_token']))HearnRunService::adReady($user,$hrKind);hfJson(['success'=>true,'data'=>AdGateService::run($user,$hrKind==='boost'?'hc_boost':'hc_run',$input,fn()=>HearnRunService::unlockAd($user,$hrKind))]);}
                if($hrOp==='invites')hfJson(['success'=>true,'data'=>HearnRunService::claimInvites($user)]);
                if($hrOp==='streak'){$hrConv=StreakService::convert($user);hfJson(['success'=>true,'data'=>['converted'=>$hrConv,'state'=>HearnRunService::state($user)]]);}
                if($hrOp==='go')hfJson(['success'=>true,'data'=>HearnRunService::unlockGo($user,$hrKind)]);
                if($hrOp==='claim')hfJson(['success'=>true,'data'=>HearnRunService::claimGrants($user)]);
                if($hrOp==='boost_order')hfJson(['success'=>true,'data'=>HearnRunService::orderBoost($user,(string)($input['reference']??''),$_FILES['proof']??[],(string)($input['proof']??''))]);
                if($hrOp==='withdraw'){
                    // Receipt email (2026-11-28): asked for before anything changes; the receipt follows the saved request.
                    require_once HEARNIFY_ROOT.'/services/AccountRecoveryService.php';
                    try{$hrRcpt=AccountRecoveryService::receiptEmail($user,$input);}
                    catch(WzrError $e){hfJson(['success'=>false,'receipt_email_required'=>true,'error'=>wzrErrorPayload($e)],422);}
                    $hrMethod=(string)($input['method']??'');
                    $hrOut=HearnCashService::withdrawDirect($user,(int)round((float)($input['php']??0)),$hrMethod,(string)($input['account_name']??''),(string)($input['account']??''),hfPayoutQrResolve($user,$hrMethod,$input));
                    $hrOut['receipt']=AccountRecoveryService::queueReceipt($user,$hrRcpt,(string)($hrOut['id']??''),$hrOut+['spent'=>number_format((float)($hrOut['hc']??0)).' Hearn Cash']);
                    hfJson(['success'=>true,'data'=>$hrOut+['state'=>HearnRunService::state($user)]]);
                }
                hfJson(['success'=>false,'error'=>['code'=>'UNKNOWN','message'=>'Unknown action.']],400);
            }catch(DomainException $e){
                hfJson(['success'=>false,'error'=>['code'=>$e->getMessage(),'message'=>$e instanceof WaizWeeklyLimitException ? $e->text : ($hrCodes[$e->getMessage()]??'That did not work. Please try again.')]],422);
            }
        // Hearn Cash v2 (owner, 2026-11-19): the page lives in 'hearn-run' (assets/js/hc2.js). This old route answers a
        // page that is still open from before: GET gives the new state, every old operation (the payout line, its stages,
        // Withdraw now, the advance) is retired. The streak converter keeps working from here too.
        case 'hearn-cash':
            if($method==='GET')hfJson(['success'=>true,'data'=>HearnRunService::state($user)]);
            if((string)($input['operation']??'')==='convert_streak'){
                try{hfJson(['success'=>true,'data'=>StreakService::convert($user)+['state'=>HearnRunService::state($user)]]);}
                catch(DomainException $e){hfJson(['success'=>false,'error'=>['code'=>$e->getMessage(),'message'=>$e->getMessage()==='NOT_ENOUGH_STREAK'?'You do not have enough streak for that.':'Streak cannot be converted right now.']],422);}
            }
            hfJson(['success'=>false,'error'=>['code'=>'HC_MOVED','message'=>'Hearn Cash has a new page. Close it and open Hearn Cash again.']],422);
        // Legacy payout request status. Mutating the old queue is disabled.
        case 'queue': {
            if($method==='GET')hfJson(['success'=>true,'data'=>[
                'queue'=>QueueService::state($user),
                'streak'=>StreakService::balance((int)$user['id']),
                'rules'=>HearnCashService::rules(),
            ]]);
            hfJson(['success'=>false,'error'=>['code'=>'METHOD_NOT_ALLOWED','message'=>'Payout requests are reviewed after validation.']],405);
        }
        /**
         * GET CODE — a listening bonus that remains usable without ads.
         * GET returns the screen state; POST supports start, reveal, claim,
         * and cancel. Each reveal consumes a distinct server-verified listen.
         */
        case 'get-code': {
            if($method==='GET')hfJson(['success'=>true,'data'=>GetCodeService::state($user)]);
            $gcOp=(string)($input['operation']??'start');
            $gcCodes=['GETCODE_DISABLED'=>'Get Code is closed right now.',
                      'GETCODE_UNAVAILABLE'=>'Get Code is not available right now.',
                      'GETCODE_ALREADY_OPEN'=>'You already have a code in progress.',
                      'GETCODE_NO_RUN'=>'Start a code first.',
                      'GETCODE_COMPLETE'=>'Every fragment is already found.',
                      'GETCODE_NEED_LISTEN'=>'Finish one more song to unlock the next fragment.',
                      'GETCODE_NOT_READY'=>'Find every fragment before claiming.',
                      'GETCODE_WRONG_CODE'=>'That code does not match.',
                      'GETCODE_DAILY_LIMIT'=>'You have collected every code for today.',
                      'GETCODE_COOLDOWN'=>'The next code is not ready yet.'];
            try{
                if($gcOp==='cancel')hfJson(['success'=>true,'data'=>GetCodeService::cancel($user)]);
                if($gcOp==='claim')hfJson(['success'=>true,'data'=>GetCodeService::claim($user,(string)($input['code']??''))]);
                if($gcOp==='reveal'){
                    // Check for a finished song BEFORE the ad: a listener with
                    // nothing to reveal used to sit through the whole reward
                    // break and then read "Finish one more song".
                    if(GetCodeService::pendingFragments((int)$user['id'])<1)throw new DomainException('GETCODE_NEED_LISTEN');
                    if (hfHasDatabase() && GetCodeService::config()['require_ad']) {
                        hfJson(['success'=>true,'data'=>AdGateService::run($user, 'get_code', $input, fn() => GetCodeService::reveal($user))]);
                    }
                    hfJson(['success'=>true,'data'=>GetCodeService::reveal($user)]);
                }
                hfJson(['success'=>true,'data'=>GetCodeService::start($user)]);
            }catch(DomainException $e){
                hfJson(['success'=>false,'error'=>['code'=>$e->getMessage(),
                    'message'=>$gcCodes[$e->getMessage()]??'That could not be done right now.']],422);
            }
        }
        /**
         * TRICKS — the guide list and one guide's detail.
         *
         * GET            → every active card, each carrying its own `stamp`.
         * GET with ?id=  → that card alone, for the detail sheet.
         *
         * `stamp` is the edit time, so the client red-dots a card that was
         * CHANGED as well as one that is new.
         */
        case 'tricks': {
            $trickId=(int)($_GET['id']??$input['id']??0);
            if($trickId>0){
                $trick=TricksService::find($trickId);
                if(!$trick)hfJson(['success'=>false,'error'=>['code'=>'TRICK_NOT_FOUND','message'=>'That guide is no longer available.']],404);
                hfJson(['success'=>true,'data'=>['trick'=>$trick]]);
            }
            hfJson(['success'=>true,'data'=>['enabled'=>(int)(hfSettings()['tricks_enabled']??1)===1,
                                             'items'=>TricksService::active(),
                                             'stamp'=>TricksService::latestStamp()]]);
        }
        /*
         * PULSE — the 60-second rhythm run (PulseService).
         *   GET                           → limits, profile, open run, levels, ladder
         *   POST {operation:'start'}      → a new run: seed + tempo + one energy charge
         *   POST {operation:'finish', run_id, hits:[[note,deltaMs],…]} → scored here
         *   POST {operation:'claim', run_id} → behind one rewarded ad
         *   POST {operation:'skip', run_id}  → give the reward up; completed runs still count for tasks
         */
        case 'pulse': {
            if($method==='GET')hfJson(['success'=>true,'data'=>PulseService::state($user)]);
            $pop=(string)($input['operation']??'');
            $runId=(string)($input['run_id']??'');
            if($pop==='start')hfJson(['success'=>true,'data'=>PulseService::start($user,(int)($input['chart']??1),(string)($input['request_id']??''))]);
            if($pop==='finish')hfJson(['success'=>true,'data'=>PulseService::finish($user,$runId,is_array($input['hits']??null)?$input['hits']:[])]);
            if($pop==='skip')hfJson(['success'=>true,'data'=>PulseService::skip($user,$runId)]);
            if($pop==='gift_offer')hfJson(['success'=>true,'data'=>PulseService::offerScoreGift($user,$runId,is_array($input['hits']??null)?$input['hits']:[])]);
            if($pop==='gift_decline')hfJson(['success'=>true,'data'=>PulseService::declineScoreGift($user,$runId)]);
            if($pop==='gift_claim'){
                $gift=PulseService::scoreGiftStatus($user,$runId);
                if($gift&&$gift['status']==='claimed')hfJson(['success'=>true,'data'=>['already_claimed'=>true,'points_awarded'=>0]]);
                if(!$gift||$gift['status']!=='offered')throw new DomainException('PULSE_GIFT_LOCKED');
                hfJson(['success'=>true,'data'=>AdGateService::run($user,'pulse_score_gift',$input,fn()=>PulseService::claimScoreGift($user,$runId))]);
            }
            if($pop==='claim'){
                // Checked BEFORE the ad: a run that cannot be collected never costs one.
                PulseService::assertClaimable($user,$runId);
                hfJson(['success'=>true,'data'=>AdGateService::run($user,'pulse_claim',$input,fn()=>PulseService::claim($user,$runId))]);
            }
            // Boost (×reward) / Shield (combo keeper): one ad each, once per run.
            if($pop==='power'){
                $power=(string)($input['power']??'');
                PulseService::assertPowerable($user,$runId,$power);
                hfJson(['success'=>true,'data'=>AdGateService::run($user,'pulse_power',$input,fn()=>PulseService::power($user,$runId,$power,(int)($input['at_ms']??0)))]);
            }
            // Ranking rewarded video: a completed watch starts this button's five-minute cooldown.
            if($pop==='boost'){
                PulseService::assertBoostable();
                hfJson(['success'=>true,'data'=>AdGateService::run($user,'rank_boost',$input,fn()=>PulseService::boosted($user))]);
            }
            // One more run today, for one ad (after the daily runs are used).
            if($pop==='extra'){
                PulseService::assertExtra($user);
                hfJson(['success'=>true,'data'=>AdGateService::run($user,'pulse_extra',$input,fn()=>PulseService::extraRun($user))]);
            }
            hfJson(['success'=>false,'error'=>['code'=>'INVALID_OPERATION','message'=>'Unknown request.']],422);
        }
        /*
         * GIFT DROP (GiftService).
         *   GET                          → may a gift be offered now (retry_in)
         *   POST {operation:'offer'}     → make or return the open offer
         *   POST {operation:'claim', offer_id}   → behind one rewarded ad
         *   POST {operation:'decline', offer_id} → "Give up"
         */
        case 'gift': {
            if($method==='GET')hfJson(['success'=>true,'data'=>GiftService::status($user)]);
            $gop=(string)($input['operation']??'');
            $offerId=(string)($input['offer_id']??'');
            if($gop==='offer')hfJson(['success'=>true,'data'=>GiftService::offer($user)]);
            if($gop==='decline')hfJson(['success'=>true,'data'=>GiftService::decline($user,$offerId)]);
            if($gop==='claim'){
                GiftService::assertClaimable($user,$offerId);
                hfJson(['success'=>true,'data'=>AdGateService::run($user,'gift_claim',$input,fn()=>GiftService::claim($user,$offerId))]);
            }
            hfJson(['success'=>false,'error'=>['code'=>'INVALID_OPERATION','message'=>'Unknown request.']],422);
        }
        /*
         * LISTENING TOUR (TourService) — the weekly listening event.
         *   GET                          → stops, minutes, which chests are ready
         *   POST {operation:'open', stop} → open a reached chest, behind one ad
         */
        /* The loading screen's read-ahead (2026-10-19): the states behind the
           most-opened sheets in ONE request, fetched while the splash is up,
           so a sheet opened right after boot paints at once instead of
           waiting on mobile data — and the host serves one request, not
           seven. Each entry is exactly what that endpoint's own GET answers;
           one that fails is null and its sheet asks for itself. Hearn Cash is
           deliberately NOT here: reading it can hand a queued withdrawal to
           payout review, which belongs to the moment the listener opens it. */
        case 'warm': {
            if($method!=='GET')hfJson(['success'=>false,'error'=>['code'=>'METHOD_NOT_ALLOWED','message'=>'GET required.']],405);
            $hfWarm=static function(string $name,callable $read){
                try{return $read();}catch(Throwable $e){error_log('Hearnify warm '.$name.': '.$e->getMessage());return null;}
            };
            hfJson(['success'=>true,'data'=>[
                'pulse'=>$hfWarm('pulse',fn()=>PulseService::state($user)),
                'daily-progress'=>$hfWarm('daily',fn()=>EngagementService::dailyState($user)),
                'streak'=>$hfWarm('streak',fn()=>EngagementService::streakState($user)),
                'tasks'=>$hfWarm('tasks',fn()=>ProgressionService::state($user)),
                'bonus'=>$hfWarm('bonus',fn()=>BonusService::board($user)),
                'tour'=>$hfWarm('tour',fn()=>TourService::state($user)),
                'energy'=>$hfWarm('energy',fn()=>EnergyService::state($user)),
            ]]);
        }
        case 'tour': {
            if($method==='GET')hfJson(['success'=>true,'data'=>TourService::state($user)]);
            if((string)($input['operation']??'')==='open'){
                $stop=(int)($input['stop']??0);
                TourService::assertOpenable($user,$stop);
                hfJson(['success'=>true,'data'=>AdGateService::run($user,'tour_chest',$input,fn()=>TourService::open($user,$stop))]);
            }
            hfJson(['success'=>false,'error'=>['code'=>'INVALID_OPERATION','message'=>'Unknown request.']],422);
        }
        case 'invite-status':
            if($method==='GET'){
                $inviteData=InviteService::status($user);
                // The Pulse ladder: a friend's Pulse level pays the inviter.
                try{$inviteData['pulse']=['ladder'=>PulseService::inviteLadder(),'rewards'=>PulseService::inviteRewardsFor((int)$user['id']),'friends'=>PulseService::friendLevels((int)$user['id'])];}
                catch(Throwable $e){$inviteData['pulse']=['ladder'=>[],'rewards'=>[],'friends'=>[]];}
                hfJson(['success'=>true,'data'=>$inviteData]);
            }
            $inviteOp=(string)($input['operation']??'claim_friend');
            if($inviteOp==='claim_welcome')hfJson(['success'=>true,'data'=>InviteService::claimWelcome($user)]);
            hfJson(['success'=>true,'data'=>InviteService::claimFriend($user,(int)($input['friend_id']??0))]);
        case 'daily-progress':
            if($method==='GET')hfJson(['success'=>true,'data'=>EngagementService::dailyState($user)]);
            if ((string) ($input['operation'] ?? '') === 'reward_break') {
                if (!hfHasDatabase()) throw new DomainException('AD_BONUS_DISABLED');
                hfJson(['success'=>true,'data'=>AdGateService::run($user, 'daily_ads', $input, fn() => ['reward_break_completed'=>true,'state'=>EngagementService::dailyState($user)])]);
            }
            $percent = (int) ($input['percent'] ?? 0);
            $daily = EngagementService::dailyState($user);
            $step = null;
            foreach (($daily['steps'] ?? []) as $candidate) if ((int) $candidate['percent'] === $percent) $step = $candidate;
            if (!$step || empty($step['claimable'])) throw new DomainException('REWARD_NOT_READY');
            if (hfHasDatabase()) {
                hfJson(['success'=>true,'data'=>AdGateService::run($user, 'daily_progress', $input, fn() => EngagementService::claimDaily($user,$percent))]);
            }
            hfJson(['success'=>true,'data'=>EngagementService::claimDaily($user,$percent)]);
        case 'streak':
            if($method==='GET')hfJson(['success'=>true,'data'=>EngagementService::streakState($user)]);
            // The Daily Check-in lives on the streak endpoint because it IS the
            // streak — five songs, then claim the day.
            if((string)($input['operation']??'')==='checkin'){
                try{ hfJson(['success'=>true,'data'=>EngagementService::claimCheckin($user)]); }
                catch(DomainException $e){
                    $codes=['CHECKIN_NOT_READY'=>'Listen to '.EngagementService::checkinRequirement().' songs first.',
                            'CHECKIN_DONE'=>'You already checked in today.'];
                    hfJson(['success'=>false,'error'=>['code'=>$e->getMessage(),
                        'message'=>$codes[$e->getMessage()]??'Could not check in.']],422);
                }
            }
            // The daily-mission invite ladder. It lives here rather than on
            // daily-progress because what it pays is STREAK; the beats it also
            // awards are read back off the same ledger row by beatMissions().
            if((string)($input['operation']??'')==='claim_invite_rung'){
                try{ hfJson(['success'=>true,'data'=>StreakService::claimInviteRung($user)
                        +['daily'=>EngagementService::dailyState($user)]]); }
                catch(DomainException $e){
                    $codes=['REWARD_NOT_READY'=>'Invite more friends to reach the next rung.',
                            'REWARD_ALREADY_CLAIMED'=>'You have taken every rung already.'];
                    hfJson(['success'=>false,'error'=>['code'=>$e->getMessage(),
                        'message'=>$codes[$e->getMessage()]??'That could not be claimed.']],422);
                }
            }
            hfJson(['success'=>true,'data'=>EngagementService::claimStreak($user,(int)($input['days']??0))]);
        /*
         * GET SONGS — buying back a slot on the daily song meter.
         *
         * GET   → the meter and any run in progress.
         * POST {operation:'start'}    → open (or resume) a run.
         * POST {operation:'advance'}  → one step, AFTER the ad gate clears.
         * POST {operation:'abandon'}  → drop the run; costs nothing.
         *
         * The ad gate runs BEFORE advance() so a step can only be paid for with
         * a verified rewarded ad. advance() itself trusts nothing from the
         * client except which run is being advanced.
         */
        /*
         * THE BONUS BOARD — the card grid that replaced the Drop wheel.
         *
         * GET                      → every active card with real progress.
         * POST {operation:'claim'} → pay one card out, immediately.
         *
         * There is no ad gate on the claim: the objective itself is the funding.
         * Someone who has answered 300 questions in Learnify or claimed 150
         * listens here has already generated the ad revenue that pays for it,
         * so charging another ad at the till would just be a toll.
         */
        case 'bonus': {
            if($method==='GET')hfJson(['success'=>true,'data'=>BonusService::board($user)]);
            try{
                $bop=(string)($input['operation']??'');
                // Starting a card snapshots the counter; claiming re-measures
                // from that snapshot. Both are server-side decisions.
                if($bop==='start')hfJson(['success'=>true,'data'=>BonusService::start($user,(string)($input['card']??''))]);
                if($bop==='claim')hfJson(['success'=>true,'data'=>BonusService::claim($user,(string)($input['card']??''))]);
            }catch(DomainException $e){
                $codes=['REWARD_NOT_READY'=>'Finish this objective first.',
                        'REWARD_ALREADY_CLAIMED'=>'You already claimed this bonus.',
                        'REWARD_NOT_FOUND'=>'That bonus is no longer available.',
                        'PROGRESS_UNAVAILABLE'=>'We could not check your progress right now. Try again shortly.',
                        'CARD_NOT_STARTED'=>'Start this card first — progress counts from the moment you do.'];
                hfJson(['success'=>false,'error'=>['code'=>$e->getMessage(),
                    'message'=>$codes[$e->getMessage()]??'That bonus could not be claimed.']],422);
            }
            hfJson(['success'=>false,'error'=>['code'=>'INVALID_OPERATION','message'=>'Unknown request.']],422);
        }
        /*
         * SONG ENERGY — the pool, and buying more of it with an ad.
         *
         * GET                        → the meter, both countdowns, ads left.
         * POST {operation:'top_up'}  → +1, after the optional ad is verified.
         *
         * The gate runs first, so energy can only ever be bought with a
         * verified rewarded view. Every limit is re-checked server-side under a
         * row lock; the client's countdown is a hint, never the authority.
         */
        case 'energy': {
            if($method==='GET')hfJson(['success'=>true,'data'=>EnergyService::state($user)]);
            try{
                if((string)($input['operation']??'')==='top_up'){
                    $energy=EnergyService::state($user);
                    if($energy['full'])throw new DomainException('ENERGY_FULL');
                    if($energy['ad_in']>0)throw new DomainException('ENERGY_COOLDOWN');
                    if($energy['ads_left']<1)throw new DomainException('ENERGY_AD_LIMIT');
                    hfJson(['success'=>true,'data'=>AdGateService::run($user,'energy_run',$input,fn()=>EnergyService::topUp($user))]);
                }
            }catch(DomainException $e){
                $codes=['ENERGY_FULL'=>'Your listening energy is already full.',
                        'ENERGY_COOLDOWN'=>'Another top-up is not ready yet.',
                        'ENERGY_AD_LIMIT'=>'You have used every top-up for today.'];
                hfJson(['success'=>false,'error'=>['code'=>$e->getMessage(),
                    'message'=>$codes[$e->getMessage()]??'That could not be completed.']],422);
            }
            hfJson(['success'=>false,'error'=>['code'=>'INVALID_OPERATION','message'=>'Unknown request.']],422);
        }
        case 'boost': {
            if($method==='GET')hfJson(['success'=>true,'data'=>EngagementService::boostState($user)]);
            if ((string) ($input['operation'] ?? '') !== 'activate') throw new DomainException('INVALID_OPERATION');
            if (!hfHasDatabase()) throw new DomainException('AD_BONUS_DISABLED');
            $boostState = EngagementService::boostState($user);
            if (empty($boostState['available'])) throw new DomainException('BOOST_LIMIT_REACHED');
            hfJson(['success'=>true,'data'=>AdGateService::run($user, 'listen_boost', $input, fn() => EngagementService::useBoost($user))]);
        }
        case 'withdraw-feed':
            hfJson(['success'=>true,'data'=>['items'=>EngagementService::withdrawFeed(20,$user),'interval'=>(int)(hfSettings()['withdraw_feed_interval']??30),'enabled'=>(bool)(hfSettings()['withdraw_feed_enabled']??1)]]);
        case 'public-playlists':
            hfJson(['success'=>true,'data'=>['items'=>LibraryService::publicPlaylists((int)($user['id']??0),12)]]);
        /**
         * The Inbox feed.
         *
         * GET  → every live post, newest first, each flagged read/unread for
         *        this listener, plus the popup-canvas takeover if one is armed.
         * POST → mark posts read. No ids means "the whole visible feed", which
         *        is what opening the Inbox means.
         */
        // Settings › Money sign (2026-11-26): the balances' currency ('' = Auto, the country's). Display only — payouts
        // keep hfLocalePayload()'s currency.
        case 'set-currency': {
            if ($method !== 'POST') hfJson(['success'=>false,'error'=>['code'=>'METHOD_NOT_ALLOWED','message'=>'POST required.']], 405);
            hfLocaleEngine();
            $want = strtoupper(trim((string) ($input['currency'] ?? '')));
            $pick = function_exists('waizValidDisplayCurrency') ? waizValidDisplayCurrency($want) : '';
            if ($want !== '' && $pick === '') hfJson(['success'=>false,'error'=>['code'=>'INVALID_CURRENCY','message'=>'That money sign is not available.']], 422);
            if (hfHasDatabase()) {
                try { hfEnsurePrefColumns(); getHearnifyDB()->prepare('UPDATE hf_users SET display_currency = ? WHERE id = ?')->execute([$pick, (int) $user['id']]); }
                catch (Throwable $e) { error_log('hearnify set-currency: ' . $e->getMessage()); hfJson(['success'=>false,'error'=>['code'=>'SAVE_FAILED','message'=>'The money sign could not be saved. Try again.']], 500); }
            }
            $user['display_currency'] = $pick;
            if (!empty($_SESSION['hf_user']) && is_array($_SESSION['hf_user'])) $_SESSION['hf_user']['display_currency'] = $pick;
            if (!empty($_SESSION['hf_demo']) && is_array($_SESSION['hf_demo'])) $_SESSION['hf_demo']['display_currency'] = $pick;
            hfJson(['success'=>true,'data'=>['currency'=>$pick,'locale'=>hfDisplayLocale($user)]]);
        }
        // Settings › Notifications (2026-11-26): @hearnify_bot's automatic updates on/off for this listener.
        case 'bot-updates': {
            require_once dirname(__DIR__, 2) . '/shared/bot-update-prefs.php';
            $tg = (int) ($user['telegram_id'] ?? 0);
            if ($method !== 'POST') hfJson(['success' => true, 'data' => ['on' => waizBotUpdatesOn('hearnify', $tg)]]);
            if ($tg <= 0) hfJson(['success' => false, 'error' => ['code' => 'TELEGRAM_REQUIRED', 'message' => 'Open Hearnify from Telegram to change notifications.']], 422);
            try { $on = waizBotUpdatesSet('hearnify', $tg, !empty($input['on'])); }
            catch (Throwable $e) { error_log('Hearnify bot updates switch: ' . $e->getMessage()); hfJson(['success' => false, 'error' => ['code' => 'NOT_SAVED', 'message' => 'Notifications could not be saved. Try again.']], 500); }
            hfJson(['success' => true, 'data' => ['on' => $on]]);
        }
        case 'announcements': {
            if ($method === 'POST') {
                $ids = is_array($input['ids'] ?? null) ? $input['ids'] : [];
                hfJson(['success'=>true,'data'=>AnnouncementService::markRead($user, $ids)]);
            }
            $feed = AnnouncementService::feed($user);
            $feed['popup'] = hfPopupAnnouncement();
            hfJson(['success'=>true,'data'=>$feed]);
        }
        case 'notifications':
            // Server decides which buttons deserve a red dot; the client clears
            // one by POSTing its key (stored per user in the session).
            /*
             * Seen-state is stored per ACCOUNT, not in the session.
             *
             * Dots used to live in $_SESSION, so "your payout was approved"
             * vanished the moment the Telegram WebView dropped the session —
             * which is most reopenings. A dot that clears itself is worse than
             * no dot at all: the listener never learns the decision happened.
             */
            $uidDots=(int)($user['id']??0);
            $seen=[];
            if(hfHasDatabase()&&$uidDots>0){
                try{
                    $sq=getHearnifyDB()->prepare('SELECT dot_key,seen_at FROM hf_seen_markers WHERE user_id=?');
                    $sq->execute([$uidDots]);
                    foreach($sq->fetchAll(PDO::FETCH_ASSOC)?:[] as $sr)$seen[(string)$sr['dot_key']]=(string)$sr['seen_at'];
                }catch(Throwable $e){ $seen=(array)($_SESSION['hf_seen_dots']??[]); }
            } else $seen=(array)($_SESSION['hf_seen_dots']??[]);

            if($method==='POST'){
                $key=preg_replace('/[^a-z0-9_-]/','',(string)($input['key']??''));
                $version=(string)($input['version']??'');
                if(preg_match('/^[a-f0-9]{16}$/',$version))$key.='-'.$version;
                if(strlen($key)>40)$key='';
                if($key!==''){
                    if(hfHasDatabase()&&$uidDots>0){
                        try{
                            getHearnifyDB()->prepare('INSERT INTO hf_seen_markers(user_id,dot_key,seen_at) VALUES(?,?,NOW())
                                                      ON DUPLICATE KEY UPDATE seen_at=NOW()')->execute([$uidDots,$key]);
                        }catch(Throwable $e){ error_log('Seen marker: '.$e->getMessage()); }
                    }
                    $seen[$key]=date('Y-m-d H:i:s');
                    $_SESSION['hf_seen_dots']=$seen;
                }
                hfJson(['success'=>true,'data'=>['seen'=>array_keys($seen)]]);
            }
            $daily=EngagementService::dailyState($user);$streakState=EngagementService::streakState($user);
            $inviteState=InviteService::status($user);
            $dots=[];
            if(($daily['ready']??0)>0)$dots['daily-task']=(int)$daily['ready'];
            if(($streakState['ready']??0)>0)$dots['streak']=(int)$streakState['ready'];
            if(($inviteState['ready_rewards']??0)>0||empty($inviteState['welcome']['claimed']))$dots['invite']=(int)($inviteState['ready_rewards']??0)+(empty($inviteState['welcome']['claimed'])?1:0);
            // The Inbox dot now counts UNREAD posts plus the popup takeover, so
            // it means "something you have not read" rather than "an
            // announcement exists" — which never cleared while one was live.
            $announcement=hfPopupAnnouncement();
            $unreadMail=AnnouncementService::unreadCount($user);
            // The popup counts until the Inbox has been opened after its last edit.
            $mailSeenAt=strtotime((string)($seen['mail']??''))?:0;
            if(!empty($announcement['enabled'])&&(int)($announcement['version']??0)>$mailSeenAt)$unreadMail++;
            if($unreadMail>0)$dots['mail']=$unreadMail;

            /*
             * A PAYOUT DECISION is the one a listener actually waits for, so it
             * gets a dot the moment an admin approves or rejects — and the dot
             * only clears when the withdrawal history has actually been opened.
             * Compared against the stored seen time, so re-approving something
             * later lights it up again.
             */
            if(hfHasDatabase()&&$uidDots>0){
                try{
                    $since=(string)($seen['withdrawals']??'1970-01-01 00:00:00');
                    $dq=getHearnifyDB()->prepare("SELECT COUNT(*) AS total, MAX(updated_at) AS latest FROM hf_redemptions
                                                    WHERE user_id=? AND status IN ('approved','paid','rejected')
                                                      AND updated_at > ?");
                    $dq->execute([$uidDots,$since]);
                    $decision=$dq->fetch(PDO::FETCH_ASSOC);$decided=(int)$decision['total'];
                    if($decided>0){
                        $dots['withdrawals']=$decided;
                        foreach(['hearn-cash','profile'] as $parent)if((string)$decision['latest']>(string)($seen[$parent]??''))$dots[$parent]=$decided;
                    }
                }catch(Throwable $e){ error_log('Payout dot: '.$e->getMessage()); }

                // Bonus cards that are ready to claim right now.
                /* Drop (2026-10-03): a card ready to claim always lights it; a NEW
                   offer lights it once until Drop is opened. Every unstarted offer
                   used to light it, re-armed every day — a dot that never went out. */
                $dropFresh=[];$dropReady=0;
                try{
                    $bonusBoard=BonusService::board($user);
                    $dropReady=(int)($bonusBoard['ready']??0);
                    $dropFresh=array_values(array_map(fn($c)=>(string)$c['key'],array_filter($bonusBoard['cards']??[],fn($c)=>!$c['started']&&!$c['claimed'])));
                    if($dropReady>0)$dots['drop']=$dropReady;
                }catch(Throwable $e){}
            }

            // Progress dots re-arm on their own, so being 'seen' must not mute
            // them; the rest stay quiet until something new happens.
            $season=ProgressionService::state($user)['season']['tasks']??[];
            $seasonReady=array_values(array_filter($season,fn($task)=>!empty($task['claimable'])));
            if($seasonReady)$dots['season-task']=count($seasonReady);
            // A Sound Key fragment is waiting: a progress dot, like the season one.
            if(class_exists('GetCodeService')){$gcReady=GetCodeService::pendingFragments((int)$user['id']);if($gcReady>0)$dots['get-code']=$gcReady;}
            $versions=[];
            $events=['daily-task'=>$daily['steps']??[], 'streak'=>[$streakState['checkin']??[], $streakState['badges']??[]],
                     'invite'=>[$inviteState['ready_rewards']??0,$inviteState['welcome']['claimed']??false], 'season-task'=>$seasonReady];
            foreach($events as $key=>$event){
                $versions[$key]=substr(hash('sha256',date('Y-m-d').json_encode($event)),0,16);
                if(isset($seen[$key.'-'.$versions[$key]]))unset($dots[$key]);
            }
            if(!empty($dropFresh)){
                $versions['drop']=substr(hash('sha256',json_encode($dropFresh)),0,16);
                if(empty($dots['drop'])&&!isset($seen['drop-'.$versions['drop']]))$dots['drop']=count($dropFresh);
            }
            // Tricks: lit when a card is added or edited (Hearnify's or Learnify's), until Tricks is opened.
            if(class_exists('TricksService')&&(int)(hfSettings()['tricks_enabled']??1)===1){
                $tv=TricksService::version();
                if($tv!==''){$versions['tricks']=$tv;if(!isset($seen['tricks-'.$tv]))$dots['tricks']=1;}
            }
            // The Inbox lives under Profile: unread mail lights Profile too.
            if(!empty($dots['mail']))$dots['profile']=max((int)($dots['profile']??0),(int)$dots['mail']);
            hfJson(['success'=>true,'data'=>['dots'=>$dots,'versions'=>$versions,'seen'=>array_keys($seen)]]);
        case 'share':
            if($method!=='POST')hfJson(['success'=>false,'error'=>['code'=>'METHOD_NOT_ALLOWED','message'=>'POST required.']],405);
            hfJson(['success'=>true,'data'=>hfPrepareInviteShare($user)]);
        default:
            hfJson(['success'=>false,'error'=>['code'=>'NOT_FOUND','message'=>'Endpoint not found.']], 404);
    }
} catch (DomainException $e) {
    $messages = ['TRACK_NOT_REWARD_ELIGIBLE'=>'This track is playable, but rewards are not approved for it.','DAILY_LISTEN_LIMIT'=>'You reached today’s verified listening reward limit. Come back tomorrow.','NO_ENERGY'=>'Your listening energy is empty. Wait for free regeneration or choose the optional +1 ad top-up.','ENERGY_FULL'=>'Your listening energy is already full.','ENERGY_COOLDOWN'=>'Another top-up is not ready yet.','ENERGY_AD_LIMIT'=>'You have used every top-up for today.','INVALID_TRACK'=>'That track is unavailable or could not be verified.','INSUFFICIENT_POINTS'=>'You do not have enough Points.','NO_TICKETS'=>'Complete Daily Mix to earn a free Ticket.','INVALID_LISTEN_SESSION'=>'Listening session expired. Press play to begin again.','PLAYLIST_NOT_FOUND'=>'That playlist is no longer available.','INVALID_LIBRARY_ACTION'=>'That library action is not available.','INVALID_COLLECTION'=>'That album or playlist is unavailable.','TASK_NOT_READY'=>'Finish this objective before claiming.','TASK_ALREADY_CLAIMED'=>'This reward is already claimed.','AD_NOT_COMPLETED'=>'Finish the reward ad first.','INVALID_AD_PLACEMENT'=>'That reward ad slot is not available.','INVITE_FRIEND_INVALID'=>'That friend reward is unavailable.','INVITE_FRIEND_NOT_READY'=>'This friend needs more verified listening time first.','INVITE_ALREADY_CLAIMED'=>'This reward is already claimed.','REWARD_ALREADY_CLAIMED'=>'You already claimed this reward.','REWARD_NOT_READY'=>'Keep going \u2014 this reward is not unlocked yet.','REWARD_NOT_FOUND'=>'That reward is unavailable.','BOOST_LIMIT_REACHED'=>'You have used all of today\'s boosts.','AD_BONUS_DISABLED'=>'Rewarded bonuses are unavailable right now.','PROGRESS_UNAVAILABLE'=>'We could not check your progress right now. Try again shortly.','ENERGY_DAILY_MAX'=>'You have earned all the extra songs available today.','NO_OPEN_RUN'=>'That run already finished. Start a new one.','DAILY_LISTEN_LIMIT_SONGS'=>'You have used every song for today.','PLAYLIST_NOT_PUBLIC'=>'That playlist is no longer shared.','PLAYLIST_ALREADY_YOURS'=>'This playlist is already yours.','INVALID_PLAYLIST_NAME'=>'Choose a playlist name up to 80 characters.','PULSE_DISABLED'=>'Pulse is taking a break. Come back soon.','PULSE_DAILY_LIMIT'=>'You collected every Pulse run for today. Come back tomorrow.','PULSE_NO_RUN'=>'That run is no longer open. Start a new one.','PULSE_TOO_EARLY'=>'Finish the full minute first.','PULSE_EXPIRED'=>'That run took too long. Start a new one.','PULSE_ALREADY_CLAIMED'=>'This run is already collected.','DATABASE_REQUIRED'=>'This needs a connected database.','GIFT_GONE'=>'That gift has closed.','GIFT_CLAIMED'=>'You already opened this gift.','PULSE_POWER_OFF'=>'That power-up is switched off.','PULSE_POWER_USED'=>'You already used that power-up this run.','PULSE_RUNS_LEFT'=>'You still have runs left today — play those first.','PULSE_EXTRA_LIMIT'=>'You used every extra run for today. Come back tomorrow.','RANK_BOOST_OFF'=>'The Ad Bonus Pool is off right now.','TOUR_OFF'=>'The Listening Tour is taking a break.','TOUR_NO_STOP'=>'That tour stop is not available.','TOUR_OPENED'=>'You already opened this chest.','TOUR_LOCKED'=>'Keep listening — this stop is not reached yet.'];
    $messages += [
        'PULSE_RUN_IN_PROGRESS'=>'A Pulse run is already active. Finish it before starting another.',
        'PULSE_START_USED'=>'That Pulse start request was already used. Open Pulse again to start a new run.',
        'PULSE_GIFT_LOCKED'=>'Keep playing until your score reaches 1,000.',
        'PULSE_GIFT_ALREADY_CLAIMED'=>'You already claimed this Pulse gift.',
        // Weekly tasks and library (2026-11-30): these reached listeners as "That action could not be completed."
        'WEEKLY_REWARD_NOT_READY'=>'Finish more weekly tasks to unlock this reward.',
        'WEEKLY_REWARD_CLAIMED'=>'You already claimed this weekly reward.',
        'TASK_NOT_FOUND'=>'That task is no longer available. Reopen Tasks to see this week’s list.',
        'NO_WEEKLY_BOARD'=>'This week’s tasks are not ready yet. Try again in a moment.',
        'DUPLICATE_REFERENCE'=>'This reward was already collected.',
        'INVALID_ALBUM'=>'That album could not be opened.',
        'INVALID_OPERATION'=>'That action is not available.',
    ];
    // A refusal written as a sentence (the held-points release: "…cooling down or has reached today’s limit") is shown as
    // it is; only CODES go through the table above. Before 2026-11-30 the sentence became "That action could not be completed."
    $hfRefusal = (string) $e->getMessage();
    $hfSentence = trim($hfRefusal) !== '' && !preg_match('/^[A-Z0-9_]+$/', $hfRefusal);
    hfJson(['success'=>false,'error'=>['code'=>$hfSentence ? 'ACTION_REFUSED' : $hfRefusal,
        'message'=>$hfSentence ? mb_substr($hfRefusal, 0, 300) : ($messages[$hfRefusal] ?? 'That action could not be completed.')]], 422);
} catch (RuntimeException $e) {
    // No database (not connected yet, or unreachable): say so with its own code
    // instead of the generic pause, so the operator can see it is the connection.
    if (in_array($e->getMessage(), ['HEARNIFY_SETUP_REQUIRED', 'HEARNIFY_UNAVAILABLE'], true)) {
        hfJson(['success'=>false,'error'=>['code'=>'DATABASE_UNAVAILABLE','message'=>'Hearnify cannot reach its database right now. Please try again in a minute.']], 503);
    }
    error_log('Hearnify API error: ' . $e->getMessage());
    hfJson(['success'=>false,'error'=>['code'=>'SERVER_ERROR','message'=>'Hearnify is taking a quick pause. Please try again.']], 500);
} catch (Throwable $e) {
    error_log('Hearnify API error: ' . $e->getMessage());
    hfJson(['success'=>false,'error'=>['code'=>'SERVER_ERROR','message'=>'Hearnify is taking a quick pause. Please try again.']], 500);
}
