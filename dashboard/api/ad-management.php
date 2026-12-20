<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php'; require dirname(__DIR__).'/auth.php';
require_once dirname(__DIR__,2).'/shared/ad-management.php';
if(!dashAuthenticated())dashJson(['success'=>false,'message'=>'Authentication required.'],401);
if(($_SERVER['REQUEST_METHOD']??'GET')==='GET')dashJson(['success'=>true,'apps'=>waizAdInstallerRows()]);
$in=dashInput();dashRequireCsrf($in);
if (($in['action'] ?? '') === 'set_enabled') {
    try {
        waizAdSetEnabled((string) ($in['app'] ?? ''), (string) ($in['network'] ?? ''), !empty($in['enabled']));
        dashJson(['success' => true, 'message' => 'Ad switch saved for this app.']);
    } catch (InvalidArgumentException $e) { dashJson(['success' => false, 'message' => $e->getMessage()], 422); }
    catch (Throwable $e) { error_log('Ad switch: ' . $e->getMessage()); dashJson(['success' => false, 'message' => 'Could not save the ad switch.'], 500); }
}
if (($in['action'] ?? '') === 'enable_installed') {
    try { waizAdEnableInstalled(); dashJson(['success'=>true,'message'=>'Installed networks enabled. Publisher approval and inventory still apply.']); }
    catch (Throwable $e) { error_log('Enable ad networks: '.$e->getMessage()); dashJson(['success'=>false,'message'=>'Could not enable installed networks.'],500); }
}
if (($in['action'] ?? '') === 'prepare_postback') {
    try {
        $app = (string)($in['app'] ?? '');
        if (!in_array($app, ['learnify','hearnify'], true)) throw new InvalidArgumentException('Unknown application.');
        // Repeated clicks reuse the secret so a configured callback keeps working.
        if (strlen(waizMonetagPostbackSecret($app)) < 32) waizAdNewPostbackSecret($app);
        dashJson(['success'=>true,'message'=>'Protected callback URL ready. Copy it into the matching Monetag zone.']);
    } catch (InvalidArgumentException $e) { dashJson(['success'=>false,'message'=>$e->getMessage()],422); }
    catch (Throwable $e) { error_log('Prepare postback: '.$e->getMessage()); dashJson(['success'=>false,'message'=>'Could not prepare the callback URL.'],500); }
}
if (($in['action'] ?? '') === 'check_richads') {
    try {
        $app = (string) ($in['app'] ?? '');
        if (!in_array($app, waizRichAdsApps(), true)) throw new InvalidArgumentException('This app does not use RichAds.');
        $settings = waizAdSettings($app);
        require_once dirname(__DIR__, 2) . '/shared/richads-config.php';
        $state = waizRichAdsPublisherConfig((string) $settings['richads_pub_id'], (string) $settings['richads_app_id']);
        waizStoreRichAdsPublisherState(getDB(), $app, $state);
        dashJson(['success' => true, 'message' => 'Publisher configuration checked. No ads were requested.', 'state' => $state]);
    } catch (InvalidArgumentException $e) { dashJson(['success' => false, 'message' => $e->getMessage()], 422); }
    catch (Throwable $e) { error_log('RichAds configuration: ' . $e->getMessage()); dashJson(['success' => false, 'message' => $e->getMessage()], 502); }
}
try{$app=preg_replace('/[^a-z]/','',(string)($in['app']??''));$settings=waizSaveAdSettings($app,$in);dashJson(['success'=>true,'settings'=>$settings,'apps'=>waizAdInstallerRows(),'message'=>'Ad installer saved for '.(waizAdApps()[$app]['label']??$app).'.']);}
catch(InvalidArgumentException $e){dashJson(['success'=>false,'message'=>$e->getMessage()],422);}catch(Throwable $e){error_log('Ad management: '.$e->getMessage());dashJson(['success'=>false,'message'=>'Ad settings could not be saved.'],500);}
