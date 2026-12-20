<?php
require_once dirname(__DIR__).'/services/DashboardAnalyticsService.php';
try{$a=DashboardAnalyticsService::overview();$loadError='';}catch(Throwable $e){error_log('Company overview: '.$e->getMessage());$loadError='Live analytics are temporarily unavailable.';$a=['waiz'=>array_fill_keys(['users','online','offline','active_5d','inactive_5d','active_pct','weekly_points','total_points','subscribers'],0),'pald'=>array_fill_keys(['users','online','offline','weekly_points','subscribers'],0),'hearnify'=>['users'=>0],'tracearn'=>['available'=>false],'ads'=>array_fill_keys(['today','total','today_usd','today_php','total_usd','total_php','week','week_php','agent_pool_php'],0)+['cycle_start'=>'2026-08-17','cycle_end'=>'2026-08-30'],'charts'=>[],'generated_at'=>'Unavailable'];}
$n=static fn($v)=>number_format((float)$v,0);$money=static fn($v)=>number_format((float)$v,2);
/* Graphite Mint overview (2026-11-05). Every figure, source and formula is the one this page already showed;
   only the presentation changed. What used to stack below the fold opens in dialogs built from the same
   server-rendered values, so nothing new is requested. A failed load shows "Unavailable", never a zero. */
$ok=$loadError==='';
$hf=(array)($a['hearnify']??[]);$hfOk=$ok&&(string)($hf['status']??'SETUP')!=='SETUP';
$tr=(array)($a['tracearn']??[]);$trOk=$ok&&!empty($tr['available']);
$accounts=(int)$a['waiz']['users']+(int)$a['pald']['users']+($hfOk?(int)($hf['users']??0):0);
$online=(int)$a['waiz']['online']+(int)$a['pald']['online']+($hfOk?(int)($hf['online']??0):0);
// Online today (2026-11-12): players seen since midnight in each player app, added together (one person can count once per app).
$today=(int)($a['waiz']['today']??0)+(int)($a['pald']['today']??0)+($hfOk?(int)($hf['active_today']??0):0)+(int)($a['tracearn']['today']??0);
$hfChart=!empty($a['charts_hearnify']);
$ico=static function(string $k):string{
    static $p=[
        'users'=>'<circle cx="9" cy="8" r="3"/><path d="M3.5 20v-2a5.5 5.5 0 0 1 11 0v2"/><path d="M16 5.3a3 3 0 0 1 0 5.4M17 14a5 5 0 0 1 3.5 4.8V20"/>',
        'pulse'=>'<path d="M3 12h4l2.5-6 5 12 2.5-6H21"/>',
        'play'=>'<rect x="3" y="5" width="18" height="14" rx="3"/><path d="m10 9 5 3-5 3Z"/>',
        'coins'=>'<ellipse cx="12" cy="6.5" rx="7" ry="3"/><path d="M5 6.5v5c0 1.7 3.1 3 7 3s7-1.3 7-3v-5M5 11.5v5c0 1.7 3.1 3 7 3s7-1.3 7-3v-5"/>',
        'grid'=>'<rect x="4" y="4" width="6.5" height="6.5" rx="1.6"/><rect x="13.5" y="4" width="6.5" height="6.5" rx="1.6"/><rect x="4" y="13.5" width="6.5" height="6.5" rx="1.6"/><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="1.6"/>',
        'expand'=>'<path d="M14 4h6v6M10 20H4v-6M20 4l-7 7M4 20l7-7"/>',
        'chev'=>'<path d="m9 6 6 6-6 6"/>',
        'down'=>'<path d="m7 10 5 5 5-5"/>',
        'wallet'=>'<path d="M4 7.5h14a2 2 0 0 1 2 2V19H5a2 2 0 0 1-2-2V7.5a3 3 0 0 1 3-3h11"/><path d="M15 12h5v4.5h-5a2.25 2.25 0 0 1 0-4.5Z"/>',
        'review'=>'<path d="M8 4h8M9 2.5h6a1 1 0 0 1 1 1V5H8V3.5a1 1 0 0 1 1-1Z"/><path d="M16 4h1.5A1.5 1.5 0 0 1 19 5.5v14a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 5 19.5v-14A1.5 1.5 0 0 1 6.5 4H8"/><path d="m8.5 13 2.3 2.3 4.7-4.8"/>',
        'ads'=>'<path d="M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1Z"/><path d="M15 8.5a4 4 0 0 1 0 7M18 6a7.5 7.5 0 0 1 0 12"/>',
    ];
    return '<svg class="gm-ic" viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">'.($p[$k]??'').'</svg>';
};
/* The managed-account cleanup's result (shared/managed-cleanup.php), shown for two weeks after it ran. */
$cl=['acc'=>0,'rows'=>0,'err'=>[],'at'=>''];foreach((array)($_SESSION['waiz_cleanup_summary']??[]) as $clApp=>$clR){$cl['acc']+=(int)($clR['accounts']??0);$cl['rows']+=(int)($clR['rows']??0);foreach((array)($clR['errors']??[]) as $clT=>$clM)$cl['err'][]=$clApp.' · '.$clT;$cl['at']=max($cl['at'],(string)($clR['finished_at']??''));}
$clShow=($cl['acc']||$cl['rows']||$cl['err'])&&($cl['at']===''||strtotime($cl['at'])>time()-14*86400);
$apps=[
    ['Learnify','../learnify/images/learnify-logo-64.png','waizearn-overview',$ok?$n($a['waiz']['users']):null,$ok?(int)$a['waiz']['online']:null,'',$ok?(int)($a['waiz']['today']??0):null],
    ['Pald Earn','../paldearn/assets/fallback/logo.svg?v=20261020','paldearn-overview',$ok?$n($a['pald']['users']):null,$ok?(int)$a['pald']['online']:null,'',$ok?(int)($a['pald']['today']??0):null],
    ['Hearnify','../hearnify/images/hearnify-logo-64.png','hearnify-overview',$hfOk?$n($hf['users']??0):null,$hfOk?(int)($hf['online']??0):null,$hfOk?'':'Hearnify is not connected',$hfOk?(int)($hf['active_today']??0):null],
    ['Promoters','../promoters/promoters_logo_96.png','promoters-overview','programme',null,'Creator programme — it has creators, not player accounts',null],
];
?>
<div class="gm-ov" data-view="summary">
 <div class="gm-ov-title">
  <div><h2>Overview</h2><p>Accounts, activity and estimated ad value across Waiz applications.</p></div>
  <button type="button" class="gm-btn" data-launcher-open="company"><?=$ico('grid')?><span>Company tools</span></button>
 </div>

 <div class="gm-ov-views" role="tablist" aria-label="Overview sections">
  <button type="button" role="tab" aria-selected="true" data-ov-view-tab="summary">Summary</button>
  <button type="button" role="tab" aria-selected="false" tabindex="-1" data-ov-view-tab="activity">Activity</button>
  <button type="button" role="tab" aria-selected="false" tabindex="-1" data-ov-view-tab="apps">Applications</button>
  <button type="button" role="tab" aria-selected="false" tabindex="-1" data-ov-view-tab="tools">Tools</button>
 </div>

 <section class="gm-kpis" data-ov-view="summary" aria-label="Summary">
  <a class="gm-kpi is-accent" href="?page=users" title="Learnify, Pald Earn<?=$hfOk?' and Hearnify':''?> accounts added together. Each app keeps its own accounts, so one person can be counted once per app.">
   <span class="gm-kpi-label">Registered accounts<?=$ico('users')?></span>
   <?php if($ok):?><strong><?=$n($accounts)?></strong><small>Across <?=$hfOk?3:2?> player apps</small><?php else:?><strong class="is-na">—</strong><small>Unavailable</small><?php endif?>
  </a>
  <button type="button" class="gm-kpi" data-modal-open="ovApps" title="Learnify, Pald Earn and Hearnify players seen in the last 10 minutes.">
   <span class="gm-kpi-label">Online now<?=$ico('pulse')?></span>
   <?php if($ok):?><strong><?=$n($online)?></strong><small>Last 10 minutes</small><?php else:?><strong class="is-na">—</strong><small>Unavailable</small><?php endif?>
  </button>
  <button type="button" class="gm-kpi" data-modal-open="ovApps" title="Players who opened Learnify, Pald Earn, Hearnify or Tracearn since midnight, added together (each app counts its own accounts).">
   <span class="gm-kpi-label">Online today<?=$ico('users')?></span>
   <?php if($ok):?><strong><?=$n($today)?></strong><small>Since midnight · all apps</small><?php else:?><strong class="is-na">—</strong><small>Unavailable</small><?php endif?>
  </button>
  <button type="button" class="gm-kpi" data-modal-open="ovAnalytics" data-ov-metric="ads" title="Verified ad impressions counted today across connected apps.">
   <span class="gm-kpi-label">Ads today<?=$ico('play')?></span>
   <?php if($ok):?><strong><?=$n($a['ads']['today'])?></strong><small>Counted impressions</small><?php else:?><strong class="is-na">—</strong><small>Unavailable</small><?php endif?>
  </button>
  <button type="button" class="gm-kpi" data-modal-open="ovValue" title="Estimated from today's counted impressions. Not received cash or profit.">
   <span class="gm-kpi-label">Estimated ad value<?=$ico('coins')?></span>
   <?php if($ok):?><strong>₱<?=$money($a['ads']['today_php'])?></strong><small>Today · estimate</small><?php else:?><strong class="is-na">—</strong><small>Unavailable</small><?php endif?>
  </button>
 </section>

 <section class="gm-panel gm-activity" data-ov-view="activity" data-chart-days="30" aria-labelledby="ovActivityTitle">
  <header class="gm-panel-head">
   <h3 id="ovActivityTitle">Activity</h3>
   <div class="gm-seg" role="tablist" aria-label="Activity metric">
    <button type="button" role="tab" id="ovTabUsers" aria-controls="ovActUsers" aria-selected="true" data-act-tab="users">New accounts</button>
    <button type="button" role="tab" id="ovTabAds" aria-controls="ovActAds" aria-selected="false" tabindex="-1" data-act-tab="ads">Ads</button>
   </div>
   <label class="gm-select"><span class="sr-only">Period</span><select data-act-days><option value="7">Last 7 days</option><option value="14">Last 14 days</option><option value="30" selected>Last 30 days</option></select><?=$ico('down')?></label>
   <button type="button" class="gm-icon-btn gm-act-expand" data-modal-open="ovAnalytics" aria-label="Open analytics" title="Open analytics"><?=$ico('expand')?></button>
  </header>
  <div class="chart-panel" id="ovActUsers" role="tabpanel" aria-labelledby="ovTabUsers">
   <div class="chart-legend"><span><i class="waiz"></i>Learnify</span><span><i class="pald"></i>Pald Earn</span><?php if($hfChart):?><span><i class="hearnify"></i>Hearnify</span><?php endif?></div>
   <div class="chart-stage"><canvas id="newUsersChart" aria-label="New accounts per day. Use the arrow keys to read each day."></canvas></div>
  </div>
  <div class="chart-panel" id="ovActAds" role="tabpanel" aria-labelledby="ovTabAds" hidden>
   <div class="chart-legend"><span><i class="ads-waiz"></i>Learnify ads</span><span><i class="ads-pald"></i>Pald Earn ads</span><?php if($hfChart):?><span><i class="ads-hearnify"></i>Hearnify ads</span><?php endif?></div>
   <div class="chart-stage"><canvas id="adsChart" aria-label="Counted ad impressions per day. Use the arrow keys to read each day."></canvas></div>
  </div>
 </section>

 <section class="gm-panel gm-apps" data-ov-view="apps" aria-labelledby="ovAppsTitle">
  <header class="gm-panel-head"><h3 id="ovAppsTitle">Applications</h3><button type="button" class="gm-link" data-modal-open="ovApps">View all<?=$ico('chev')?></button></header>
  <table class="gm-apps-table">
   <colgroup><col class="c-app"><col class="c-num"><col class="c-on"><col class="c-act"></colgroup>
   <thead><tr><th scope="col">Application</th><th scope="col" class="num">Accounts</th><th scope="col" class="num">Online</th><th scope="col" class="act">Action</th></tr></thead>
   <tbody>
   <?php foreach($apps as [$name,$logo,$page,$acc,$on,$note,$tdy]):?>
    <tr>
     <th scope="row"><span class="gm-app-name"><img src="<?=dashEscape($logo)?>" alt="" width="28" height="28" loading="lazy"><span><?=dashEscape($name)?></span></span></th>
     <td class="num"><?php if($acc==='programme'):?><span class="gm-na" title="<?=dashEscape($note)?>">Programme</span><?php elseif($acc===null):?><span class="gm-na" title="<?=dashEscape($note!==''?$note:'Unavailable')?>">Unavailable</span><?php else:?><?=$acc?><?php endif?></td>
     <td class="num"><?php if($on===null):?><span class="gm-na" aria-hidden="true" title="<?=dashEscape($note!==''?$note:'Unavailable')?>">—</span><span class="sr-only"><?=dashEscape($note!==''?$note:'Unavailable')?></span><?php else:?><span class="gm-online<?=$on>0?' on':''?>"><i aria-hidden="true"></i><?=$n($on)?><span class="sr-only"> online</span></span><?php if($tdy!==null):?><small class="gm-on-today"><?=$n($tdy)?> today</small><?php endif?><?php endif?></td>
     <td class="act"><a class="gm-row-link" href="?page=<?=dashEscape($page)?>" aria-label="Open <?=dashEscape($name)?> overview">Open<?=$ico('chev')?></a></td>
    </tr>
   <?php endforeach?>
   </tbody>
  </table>
  <p class="gm-apps-foot">Other applications: <button type="button" data-launcher-open="tracearn">Tracearn</button></p>
 </section>

 <nav class="gm-quick" data-ov-view="tools" aria-label="Quick access">
  <a href="?page=redeem-requests"><span class="gm-q-ic"><?=$ico('wallet')?></span><span><b>Redeem requests</b><small>Review payouts</small></span><svg class="gm-ic gm-chev" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg></a>
  <a href="?page=promoters-reviews"><span class="gm-q-ic"><?=$ico('review')?></span><span><b>Promoter reviews</b><small>TikTok profiles &amp; clips</small></span><svg class="gm-ic gm-chev" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg></a>
  <a href="?page=ad-management"><span class="gm-q-ic"><?=$ico('ads')?></span><span><b>Ad management</b><small>Networks &amp; placements</small></span><svg class="gm-ic gm-chev" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg></a>
  <button type="button" data-launcher-open="company"><span class="gm-q-ic"><?=$ico('grid')?></span><span><b>Company tools</b><small>All management sections</small></span><svg class="gm-ic gm-chev" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg></button>
 </nav>

 <p class="gm-status">
  <?php if($ok):?><span>Figures as of <?=dashEscape($a['generated_at'])?></span><?php else:?><span class="bad"><?=dashEscape($loadError)?></span><?php endif?>
  <?php if($ok&&!$hfOk):?><span class="sep" aria-hidden="true">·</span><span class="warn">Hearnify not connected</span><?php endif?>
  <?php if($clShow):?><span class="sep" aria-hidden="true">·</span><span class="<?=$cl['err']?'bad':''?>"><?=$cl['err']?'Managed-account cleanup incomplete':'Managed-account cleanup finished'?></span><button type="button" data-modal-open="ovCleanup">Details</button><?php endif?>
 </p>
</div>

<div class="dash-modal gm-dlg gm-dlg-split" id="ovAnalytics" aria-hidden="true">
 <div class="modal-backdrop" data-modal-close></div>
 <section class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="ovAnalyticsTitle">
  <header><div><h3 id="ovAnalyticsTitle">Analytics</h3><p>New accounts and counted ad impressions per day, from the same data as the overview.</p></div><button class="icon-button" type="button" data-modal-close aria-label="Close">&times;</button></header>
  <div class="gm-dlg-body">
   <div class="gm-dlg-chart" data-ov-chart-slot></div>
   <section class="gm-dlg-section" aria-labelledby="ovDailyTitle">
    <h4 id="ovDailyTitle">Daily figures · last 30 days</h4>
    <?php if(empty($a['charts'])):?><p class="notice">No daily figures are available right now.</p><?php else:?>
    <div class="table-wrap gm-bounded" tabindex="0" aria-labelledby="ovDailyTitle">
     <table>
      <thead><tr><th scope="col">Date</th><th scope="col" class="num">Learnify accounts</th><th scope="col" class="num">Pald Earn accounts</th><?php if($hfChart):?><th scope="col" class="num">Hearnify accounts</th><?php endif?><th scope="col" class="num">Learnify ads</th><th scope="col" class="num">Pald Earn ads</th><?php if($hfChart):?><th scope="col" class="num">Hearnify ads</th><?php endif?></tr></thead>
      <tbody>
      <?php foreach(array_reverse((array)$a['charts']) as $row):?>
       <tr><th scope="row"><?=dashEscape(date('D, M j, Y',strtotime((string)$row['date'])))?></th><td class="num"><?=$n($row['waiz_users']??0)?></td><td class="num"><?=$n($row['pald_users']??0)?></td><?php if($hfChart):?><td class="num"><?=$n($row['hearnify_users']??0)?></td><?php endif?><td class="num"><?=$n($row['waiz_ads']??0)?></td><td class="num"><?=$n($row['pald_ads']??0)?></td><?php if($hfChart):?><td class="num"><?=$n($row['hearnify_ads']??0)?></td><?php endif?></tr>
      <?php endforeach?>
      </tbody>
     </table>
    </div>
    <?php endif?>
   </section>
  </div>
  <footer class="gm-dlg-foot"><span class="gm-dlg-note">Ads are verified, counted impressions.</span><a class="button ghost" href="?page=ad-management">Ad management</a><button class="button primary" type="button" data-modal-close>Close</button></footer>
 </section>
</div>

<div class="dash-modal gm-dlg" id="ovApps" aria-hidden="true">
 <div class="modal-backdrop" data-modal-close></div>
 <section class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="ovAppsDlgTitle">
  <header><div><h3 id="ovAppsDlgTitle">Applications</h3><p>Each app's own figures. Online means seen in the last 10 minutes.</p></div><button class="icon-button" type="button" data-modal-close aria-label="Close">&times;</button></header>
  <div class="gm-dlg-body">
   <?php if(!$ok):?><p class="notice danger"><?=dashEscape($loadError)?></p><?php else:?>
   <section class="gm-app-block" aria-label="Learnify">
    <header><span class="gm-app-name"><img src="../learnify/images/learnify-logo-64.png" alt="" width="28" height="28">Learnify</span><a class="gm-link" href="?page=waizearn-users">Manage users<?=$ico('chev')?></a></header>
    <div class="gm-stats">
     <div class="gm-stat"><small>Total users</small><b><?=$n($a['waiz']['users'])?></b><span>Accounts</span></div>
     <div class="gm-stat"><small>Online / Offline</small><b><?=$n($a['waiz']['online'])?> <em>/ <?=$n($a['waiz']['offline'])?></em></b><span>Last 10 minutes</span></div>
     <div class="gm-stat"><small>Active / Inactive · 5 days</small><b><?=$n($a['waiz']['active_5d'])?> <em>/ <?=$n($a['waiz']['inactive_5d'])?></em></b><span><?=dashEscape((string)$a['waiz']['active_pct'])?>% still active · opened within 5 days</span></div>
     <div class="gm-stat"><small>Weekly points</small><b><?=$n($a['waiz']['weekly_points'])?> <em>pts</em></b><span>₱<?=$money($a['waiz']['weekly_points']/1000)?> · code, quiz, invite &amp; mission</span></div>
     <div class="gm-stat"><small>Learnify earned points</small><b><?=$n($a['waiz']['total_points'])?> <em>pts</em></b><span>₱<?=$money($a['waiz']['total_points']/1000)?> tracked earning sources</span></div>
     <div class="gm-stat"><small>Bot /start subscribers</small><b><?=$n($a['waiz']['subscribers'])?></b><span>Verified Telegram audience</span></div>
    </div>
   </section>
   <section class="gm-app-block" aria-label="Pald Earn">
    <header><span class="gm-app-name"><img src="../paldearn/assets/fallback/logo.svg?v=20261020" alt="" width="28" height="28">Pald Earn</span><a class="gm-link" href="?page=paldearn-users">Manage users<?=$ico('chev')?></a></header>
    <div class="gm-stats">
     <div class="gm-stat"><small>Total users</small><b><?=$n($a['pald']['users'])?></b><span>Accounts</span></div>
     <div class="gm-stat"><small>Online / Offline</small><b><?=$n($a['pald']['online'])?> <em>/ <?=$n($a['pald']['offline'])?></em></b><span>Last 10 minutes</span></div>
     <div class="gm-stat"><small>Weekly points</small><b><?=$n($a['pald']['weekly_points'])?> <em>pts</em></b><span>₱<?=$money($a['pald']['weekly_points']/1000)?> earned this week</span></div>
     <div class="gm-stat"><small>Linked Telegram users</small><b><?=$n($a['pald']['subscribers'])?></b><span>Verified bot and linked accounts</span></div>
    </div>
   </section>
   <section class="gm-app-block" aria-label="Hearnify">
    <header><span class="gm-app-name"><img src="../hearnify/images/hearnify-logo-64.png" alt="" width="28" height="28">Hearnify</span><a class="gm-link" href="?page=hearnify-users">Manage users<?=$ico('chev')?></a></header>
    <?php if(!$hfOk):?><p class="notice">Hearnify data is currently unavailable. <a href="?page=hearnify-settings">Game Systems &amp; Storage</a></p><?php else:?>
    <div class="gm-stats">
     <div class="gm-stat"><small>Total users</small><b><?=$n($hf['users']??0)?></b><span>Accounts</span></div>
     <div class="gm-stat"><small>Online / Offline</small><b><?=$n($hf['online']??0)?> <em>/ <?=$n(max(0,($hf['users']??0)-($hf['online']??0)))?></em></b><span>Last 10 minutes</span></div>
     <div class="gm-stat"><small>Online today</small><b><?=$n($hf['active_today']??0)?> <em>/ <?=$n(max(0,($hf['users']??0)-($hf['active_today']??0)))?></em></b><span>Opened the app since midnight</span></div>
     <div class="gm-stat"><small>Listen cycles today</small><b><?=$n($hf['cycles_today']??0)?></b><span>Completed and claimed listening rounds</span></div>
     <div class="gm-stat"><small>Points today</small><b><?=$n($hf['points_today']??0)?> <em>pts</em></b><span>&#8369;<?=$money(($hf['points_today']??0)/max(1,(float)($hf['points_per_php']??1500)))?> credited today</span></div>
     <div class="gm-stat"><small>Outstanding balance</small><b>&#8369;<?=$money($hf['liability_php']??0)?></b><span><?=$n(($hf['liability_php']??0)*(float)($hf['points_per_php']??1500))?> pts held · <?=$n($hf['points_per_php']??1500)?> pts = &#8369;1</span></div>
     <div class="gm-stat<?=($hf['pending']??0)>0?' is-warn':''?>"><small>Redemptions waiting</small><b><?=$n($hf['pending']??0)?></b><span><?=($hf['pending']??0)>0?'Pending or under review':'Nothing in the queue'?></span></div>
    </div>
    <?php endif?>
   </section>
   <section class="gm-app-block" aria-label="Tracearn">
    <header><span class="gm-app-name"><img src="../tracearn/assets/logo.webp" alt="" width="28" height="28">Tracearn <small class="gm-na">· local demo</small></span><a class="gm-link" href="?page=tracearn-users">Manage players<?=$ico('chev')?></a></header>
    <?php if(!$trOk):?><p class="notice">Tracearn data is currently unavailable. <a href="?page=tracearn-diagnostics">View diagnostics &rarr;</a></p><?php else:?>
    <div class="gm-stats">
     <div class="gm-stat"><small>Total players</small><b><?=$n($tr['users'])?></b><span>Accounts</span></div>
     <div class="gm-stat"><small>Online / Offline</small><b><?=$n($tr['online'])?> <em>/ <?=$n($tr['offline'])?></em></b><span>Last 10 minutes</span></div>
     <div class="gm-stat"><small>Cases today</small><b><?=$n($tr['routes_today'])?></b><span>Unique solves since midnight</span></div>
     <div class="gm-stat"><small>Points today</small><b><?=$n($tr['points_today'])?> <em>pts</em></b><span>Demo credits only</span></div>
     <div class="gm-stat"><small>Redemptions</small><b><a href="?page=tracearn-withdrawals">Review →</a></b><span>Demo requests only</span></div>
    </div>
    <?php endif?>
   </section>
   <?php endif?>
  </div>
  <footer class="gm-dlg-foot"><span class="gm-dlg-note">Promoters is a creator programme and is managed in its own section.</span><a class="button ghost" href="?page=apps">Manage applications</a><button class="button primary" type="button" data-modal-close>Close</button></footer>
 </section>
</div>

<div class="dash-modal gm-dlg gm-dlg-sm" id="ovValue" aria-hidden="true">
 <div class="modal-backdrop" data-modal-close></div>
 <section class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="ovValueTitle">
  <header><div><h3 id="ovValueTitle">Estimated ad value</h3><p>Estimates from counted impressions — not received cash or profit.</p></div><button class="icon-button" type="button" data-modal-close aria-label="Close">&times;</button></header>
  <div class="gm-dlg-body">
   <?php if(!$ok):?><p class="notice danger"><?=dashEscape($loadError)?></p><?php else:?>
   <div class="gm-value-list">
    <div class="gm-stat"><small>Ads today · connected apps</small><b><?=$n($a['ads']['today'])?> <em>ads</em></b><span>$<?=number_format($a['ads']['today_usd'],6)?> · ₱<?=$money($a['ads']['today_php'])?> estimated value</span><span>Company → Watch Value estimate; publisher receipts are separate.</span></div>
    <div class="gm-stat"><small>Ads · 2-week cycle</small><b><?=$n($a['ads']['total'])?> <em>ads</em></b><span><?=dashEscape(date('M j',strtotime((string)$a['ads']['cycle_start'])))?>–<?=dashEscape(date('M j, Y',strtotime((string)$a['ads']['cycle_end'])))?> · ₱<?=$money($a['ads']['total_php'])?> estimated value</span></div>
    <div class="gm-stat"><small>Estimated agent pool · 30%</small><b>₱<?=$money($a['ads']['agent_pool_php'])?></b><span>30% of ₱<?=$money($a['ads']['week_php'])?> this week · <?=$n($a['ads']['week'])?> ads</span></div>
   </div>
   <?php endif?>
  </div>
  <footer class="gm-dlg-foot"><a class="button ghost" href="?page=ad-management">Ad management</a><button class="button primary" type="button" data-modal-close>Close</button></footer>
 </section>
</div>

<?php if($clShow):?>
<div class="dash-modal gm-dlg gm-dlg-sm" id="ovCleanup" aria-hidden="true">
 <div class="modal-backdrop" data-modal-close></div>
 <section class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="ovCleanupTitle">
  <header><div><h3 id="ovCleanupTitle">Managed-account cleanup</h3></div><button class="icon-button" type="button" data-modal-close aria-label="Close">&times;</button></header>
  <div class="gm-dlg-body"><div class="notice<?=$cl['err']?' danger':''?>">Cleanup finished: <?=$n($cl['acc'])?> managed account<?=$cl['acc']===1?'':'s'?> removed, and <?=$n($cl['rows'])?> row<?=$cl['rows']===1?'':'s'?> of their records and Auto Bot data. A copy of each row is kept in <code>waiz_cleanup_archive</code>.<?php if($cl['err']):?> Not removed: <?=dashEscape(implode(', ',array_slice($cl['err'],0,6)))?> — those accounts stay hidden from every ranking, ticker and total.<?php endif?></div></div>
  <footer class="gm-dlg-foot"><button class="button primary" type="button" data-modal-close>Close</button></footer>
 </section>
</div>
<?php endif?>
<script>window.DASH_ANALYTICS=<?=json_encode($a['charts'],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)?>;window.DASH_ANALYTICS_HF=<?=!empty($a['charts_hearnify'])?'true':'false'?>;</script>
<script>
/* Overview presentation: the activity tabs and period, the Analytics dialog (it borrows the same activity panel, so
   the one chart renderer keeps drawing #newUsersChart and #adsChart), and the view tabs used on narrow screens.
   Every listener here is bound to elements of this page, which are replaced on navigation. */
(() => {
  const root = document.querySelector('.gm-ov');
  if (!root) return;
  const activity = root.querySelector('.gm-activity');
  const render = () => requestAnimationFrame(() => window.__renderDashboardCharts?.());
  const actTabs = [...activity.querySelectorAll('[data-act-tab]')];
  const showMetric = (key) => {
    actTabs.forEach((tab) => {
      const on = tab.dataset.actTab === key;
      tab.setAttribute('aria-selected', on ? 'true' : 'false');
      tab.tabIndex = on ? 0 : -1;
      document.getElementById(tab.getAttribute('aria-controls')).hidden = !on;
    });
    render();
  };
  const roving = (list, pick) => (event) => {
    const at = list.indexOf(document.activeElement);
    if (at < 0) return;
    const step = { ArrowRight: 1, ArrowLeft: -1 }[event.key];
    const next = step ? (at + step + list.length) % list.length : event.key === 'Home' ? 0 : event.key === 'End' ? list.length - 1 : -1;
    if (next < 0) return;
    event.preventDefault();
    pick(list[next]);
    list[next].focus();
  };
  actTabs.forEach((tab) => tab.addEventListener('click', () => showMetric(tab.dataset.actTab)));
  actTabs[0]?.parentElement.addEventListener('keydown', roving(actTabs, (tab) => showMetric(tab.dataset.actTab)));
  const days = activity.querySelector('[data-act-days]');
  days?.addEventListener('change', () => { activity.dataset.chartDays = days.value; render(); });
  root.querySelectorAll('[data-ov-metric]').forEach((card) => card.addEventListener('click', () => showMetric(card.dataset.ovMetric)));

  /* The Analytics dialog shows this same panel, larger, and gives it back when it closes. */
  const dialog = document.getElementById('ovAnalytics');
  const slot = dialog?.querySelector('[data-ov-chart-slot]');
  const home = document.createComment('activity');
  const expand = activity.querySelector('.gm-act-expand');
  if (dialog && slot) {
    new MutationObserver(() => {
      const open = dialog.classList.contains('open');
      if (open && activity.parentNode !== slot) {
        activity.before(home);
        slot.append(activity);
        render();
      } else if (!open && activity.parentNode === slot) {
        home.replaceWith(activity);
        render();
        if (!document.activeElement || document.activeElement === document.body) expand?.focus({ preventScroll: true });
      }
    }).observe(dialog, { attributes: true, attributeFilter: ['class'] });
  }

  /* Narrow screens: one region at a time instead of a long stacked page. */
  const viewTabs = [...root.querySelectorAll('[data-ov-view-tab]')];
  const showView = (tab) => {
    viewTabs.forEach((t) => { const on = t === tab; t.setAttribute('aria-selected', on ? 'true' : 'false'); t.tabIndex = on ? 0 : -1; });
    root.dataset.view = tab.dataset.ovViewTab;
    if (tab.dataset.ovViewTab === 'activity') render();
  };
  viewTabs.forEach((tab) => tab.addEventListener('click', () => showView(tab)));
  viewTabs[0]?.parentElement.addEventListener('keydown', roving(viewTabs, showView));
})();
</script>
