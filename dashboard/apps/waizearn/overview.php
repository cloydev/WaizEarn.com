<?php
require_once dirname(__DIR__, 2) . '/services/DashboardAnalyticsService.php';
require_once dirname(__DIR__, 2) . '/partials/gm-icons.php';
$db = getDB();
$scalar = static function (string $sql) use ($db) { try { $v = $db->query($sql)->fetchColumn(); return is_numeric($v) ? (float) $v : 0; } catch (Throwable $e) { return 0; } };
try { $a = DashboardAnalyticsService::overview(); $ok = true; } catch (Throwable $e) { $ok = false; $a = ['waiz' => array_fill_keys(['users','online','offline','active_5d','inactive_5d','weekly_points','total_points','subscribers'], 0), 'ads' => array_fill_keys(['today','today_php','week','week_php'], 0)]; }
$w = $a['waiz']; $ads = $a['ads'];
$pendingRedeem = (int) $scalar("SELECT COUNT(*) FROM redeem_transactions WHERE status = 'pending'");
$pendingTasks = (int) $scalar("SELECT COUNT(*) FROM task_submissions WHERE status = 'pending'");
$openSupport = (int) $scalar("SELECT COUNT(*) FROM support_threads WHERE status IN ('open','pending')");
$n = static fn($v) => number_format((float) $v, 0);
/* Graphite Mint page (2026-11-05). Same figures and routes as before, arranged as four headline metrics, the
   work that needs a person, and every tool grouped by task. Ads today is Learnify's own count (it used to show
   all apps together); a failed analytics load reads "Unavailable", never a zero. */
$adsToday = $ads['by_app']['learnify'] ?? $ads['today'] ?? 0;
$adsPhp = $ads['by_app_php']['learnify'] ?? $ads['today_php'] ?? 0;
$na = '<strong class="is-na">Unavailable</strong>';
$plural = static fn(int $c, string $one, string $many) => $c === 1 ? $one : $many;
$attention = [
    ['Redeem requests', 'wallet', 'waizearn-redeem-requests', $pendingRedeem, 'pending', 'Review'],
    ['Support inbox', 'chat', 'waizearn-support', $openSupport, 'open', 'Open'],
    ['Task proofs', 'doc', 'waizearn-task-requests', $pendingTasks, 'pending', 'Open'],
];
// Every Learnify tool, grouped by task. Each opens its full page in the shell (no iframes).
$toolTabs = [
    'operations' => ['Operations', [
        ['Users', 'waizearn-users', 'users', 'Search, balances and suspensions.'],
        ['Redeem requests', 'waizearn-redeem-requests', 'wallet', $n($pendingRedeem) . ' pending ' . $plural($pendingRedeem, 'payout', 'payouts') . ' to review.'],
        ['Task requests', 'waizearn-task-requests', 'doc', $n($pendingTasks) . ' pending ' . $plural($pendingTasks, 'proof', 'proofs') . ', bonus included.'],
        ['Support', 'waizearn-support', 'chat', $n($openSupport) . ' open ' . $plural($openSupport, 'conversation', 'conversations') . '.'],
    ]],
    'rewards' => ['Rewards', [
        ['Rewards manager', 'waizearn-rewards', 'gift', 'Reward rates, bonuses and Tricks.'],
        ['Ads manager', 'waizearn-ads', 'megaphone', 'Placements and integrations.'],
        ['Rankings', 'waizearn-rankings', 'trophy', 'Weekly prizes, standings and payouts.'],
    ]],
    'content' => ['Content', [
        ['Quiz bank', 'waizearn-quizbank', 'question', 'Questions, region banks and imports.'],
        ['Exam', 'waizearn-exam', 'file', 'Batches, results and prizes.'],
        ['Announcements', 'waizearn-announcements', 'megaphone', 'In-app posts and media.'],
        ['Notification posts', 'waizearn-notifications', 'bell', 'Bell cards and unread dots.'],
        ['Object designer', 'waizearn-object-designer', 'canvas', 'Live appearance on the homepage.'],
    ]],
    'system' => ['System', [
        ['Learnify bot', 'waizearn-bot', 'bot', 'Telegram bot messages and settings.'],
        ['Public website', 'waizearn-site', 'globe', 'What visitors see on waizearn.com.'],
        ['Administrator tools', 'waizearn-tools', 'tools', 'Demo login and danger-zone utilities.'],
    ]],
];
?>
<div class="gp gp-learnify" data-gp-scope>
 <header class="gp-head">
  <div><h2>Learnify overview</h2><p>Learning activity and daily operations.</p></div>
  <div class="gp-acts">
   <a class="gp-btn" href="?page=waizearn-users"><?=gmIcon('users')?><span>Users</span></a>
   <button type="button" class="gp-btn" data-launcher-open="waizearn"><?=gmIcon('grid')?><span>Learnify tools</span></button>
  </div>
 </header>

 <section class="gp-kpis" aria-label="Learnify summary">
  <a class="gm-kpi is-accent" href="?page=waizearn-users" title="Every registered Learnify account. Online = seen in the last 10 minutes<?=$ok?' · '.$n($w['offline']).' offline':''?>.">
   <span class="gm-kpi-label">Registered users<?=gmIcon('users')?></span>
   <?=$ok?'<strong>'.$n($w['users']).'</strong>':$na?>
   <small><?=$ok?$n($w['online']).' online now':'Analytics could not load'?></small>
  </a>
  <a class="gm-kpi" href="?page=waizearn-users" title="Accounts active in the last 5 days.">
   <span class="gm-kpi-label">Active users<?=gmIcon('pulse')?></span>
   <?=$ok?'<strong>'.$n($w['active_5d']).'</strong>':$na?>
   <small>Last 5 days</small>
  </a>
  <a class="gm-kpi" href="?page=waizearn-rewards" title="Points from real activity only (code, quiz, invite, mission). Points are not a cash payout.">
   <span class="gm-kpi-label">Earned points<?=gmIcon('layers')?></span>
   <?=$ok?'<strong>'.$n($w['weekly_points']).' <em>pts</em></strong>':$na?>
   <small>This week</small>
  </a>
  <a class="gm-kpi" href="?page=waizearn-ads" title="Learnify's verified ad impressions today. The peso value is an estimate, not received cash.">
   <span class="gm-kpi-label">Ads today<?=gmIcon('play')?></span>
   <?=$ok?'<strong>'.$n($adsToday).'</strong>':$na?>
   <small><?=$ok?'≈ ₱' . number_format((float) $adsPhp, 2) . ' estimated value':'Analytics could not load'?></small>
  </a>
 </section>

 <div class="gp-main">
  <section class="gm-panel gp-attn" aria-labelledby="lnAttn">
   <div class="gm-panel-head"><h3 id="lnAttn">Needs attention</h3></div>
   <table class="gp-tbl">
    <thead><tr><th scope="col">Operation</th><th scope="col">Count</th><th scope="col" class="r">Action</th></tr></thead>
    <tbody>
    <?php foreach ($attention as [$label, $icon, $page, $count, $word, $verb]): ?>
     <tr>
      <th scope="row"><span class="gp-op"><span class="gp-ic"><?=gmIcon($icon)?></span><?=dashEscape($label)?></span></th>
      <td><span class="gp-chip<?=$count > 0 ? ' warn' : ''?>"><?=$n($count)?> <?=$word?></span></td>
      <td class="r"><a class="gp-btn" href="?page=<?=dashEscape($page)?>"><span><?=$verb?></span><?=gmIcon('arrow')?></a></td>
     </tr>
    <?php endforeach ?>
    </tbody>
   </table>
   <div class="gp-pair">
    <div><span class="gp-ic"><?=gmIcon('users')?></span><span><small>Bot subscribers</small><b><?=$ok?$n($w['subscribers'] ?? 0):'Unavailable'?></b></span></div>
    <div><span class="gp-ic"><?=gmIcon('user')?></span><span><small>Inactive users</small><b><?=$ok?$n($w['inactive_5d']):'Unavailable'?></b></span><em>Last 5 days</em></div>
   </div>
  </section>

  <section class="gm-panel gp-tools" aria-labelledby="lnTools" data-gp-scope>
   <div class="gm-panel-head"><h3 id="lnTools">Workspace tools</h3></div>
   <div class="gp-tabs is-fill" role="tablist" aria-label="Tool groups" data-gp-tabs>
   <?php $first = true; foreach ($toolTabs as $key => [$title]): ?>
    <button type="button" role="tab" id="lnTab-<?=$key?>" aria-controls="lnPane-<?=$key?>" aria-selected="<?=$first?'true':'false'?>"<?=$first?'':' tabindex="-1"'?> data-gp-tab="<?=$key?>"><?=$title?></button>
   <?php $first = false; endforeach ?>
   </div>
   <?php $first = true; foreach ($toolTabs as $key => [$title, $tools]): ?>
   <div class="gp-list" role="tabpanel" id="lnPane-<?=$key?>" aria-labelledby="lnTab-<?=$key?>" data-gp-pane="<?=$key?>"<?=$first?'':' hidden'?>>
    <?php foreach ($tools as [$label, $page, $icon, $desc]): ?>
    <a href="?page=<?=dashEscape($page)?>"><span class="gp-ic"><?=gmIcon($icon)?></span><span class="gp-t"><b><?=dashEscape($label)?></b><small><?=dashEscape($desc)?></small></span><?=gmIcon('arrow', 'gm-ic gm-chev')?></a>
    <?php endforeach ?>
   </div>
   <?php $first = false; endforeach ?>
   <div class="gp-panel-foot"><button type="button" class="gp-link" data-launcher-open="waizearn"><span>View all Learnify tools</span><?=gmIcon('arrow')?></button></div>
  </section>
 </div>

 <section class="gp-strip gp-hide-short" aria-labelledby="lnEco">
  <div class="gp-strip-title"><h3 id="lnEco">Rewards &amp; economy</h3><p>Detailed management opens in a focused workspace.</p></div>
  <div class="gp-tiles">
   <a href="?page=waizearn-rewards"><span class="gp-ic"><?=gmIcon('gift')?></span><span class="gp-t"><b>Rewards manager</b><small>Rates and bonuses.</small></span><?=gmIcon('arrow', 'gm-ic gm-chev')?></a>
   <a href="?page=waizearn-ads"><span class="gp-ic"><?=gmIcon('megaphone')?></span><span class="gp-t"><b>Ads manager</b><small>Placements and integrations.</small></span><?=gmIcon('arrow', 'gm-ic gm-chev')?></a>
   <a href="?page=waizearn-rankings"><span class="gp-ic"><?=gmIcon('trophy')?></span><span class="gp-t"><b>Rankings</b><small>Standings and prizes.</small></span><?=gmIcon('arrow', 'gm-ic gm-chev')?></a>
  </div>
 </section>
</div>
