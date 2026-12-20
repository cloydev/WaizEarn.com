<?php
require_once dirname(__DIR__) . '/services/BotManagementService.php';
require_once dirname(__DIR__) . '/services/CloudConnectService.php';
require_once dirname(__DIR__) . '/services/CompanyUserAdminService.php';
if (function_exists('waizLocaleEngine')) waizLocaleEngine();

/**
 * Redeem command center.
 *
 * The four apps keep their payouts in four different databases, so this page
 * reads each one and presents a single queue. `app` on every row is what tells
 * you where a request came from — rendered as that app's mark, never as text.
 *
 * The queue itself is NOT built here any more. Paging, search, filtering,
 * sorting and the per-app counts all happen in
 * CompanyUserAdminService::redeemQueue(), which this page calls for the first
 * page and which the `redeem_queue` AJAX bus calls for every page after it —
 * one query path, so the first paint and every repaint agree. The page used to
 * SELECT every redeem row of all four apps with no LIMIT and hide the extras
 * with `row.hidden`, which grew a multi-megabyte document as the business grew.
 */
$redeemApps = [
    'waiz' => [
        'name'  => 'Learnify',  'label' => 'LEARNIFY QUEUE',
        'icon'  => '../learnify/images/learnify-logo-256.png',
        'href'  => '?page=waizearn-redeem-requests',
        'note'  => 'Primary cash-out and proof queue',
    ],
    'pald' => [
        'name'  => 'Pald Earn',  'label' => 'PALDEARN QUEUE',
        'icon'  => '../paldearn/assets/fallback/logo.svg?v=20261020',
        'href'  => '?page=paldearn-redemptions',
        'note'  => 'Telegram rewards payouts',
    ],
    'obs' => [
        'name'  => 'Obsidian', 'label' => 'OBSIDIAN QUEUE',
        'icon'  => '../paldearn/assets/fallback/logo.svg?v=20261020',
        'href'  => '?page=paldearn-mining',
        'note'  => 'Mining withdrawals · TON and e-wallets',
    ],
    'hear' => [
        'name'  => 'Hearnify',  'label' => 'HEARNIFY QUEUE',
        'icon'  => '../hearnify/images/hearnify-logo-256.png',
        'href'  => '?page=hearnify-redemptions',
        'note'  => 'Listening reward redemptions',
    ],
    'trace' => [
        'name'  => 'Tracearn',  'label' => 'TRACEARN QUEUE',
        'icon'  => '../tracearn/assets/logo.webp',
        'href'  => '?page=tracearn-withdrawals',
        'note'  => 'Route earnings payouts',
    ],
    // Promoters payouts (rebuilt 2026-11-19): listed here for the company total; paid, marked paid with the transfer
    // reference, or returned in Promoters › Payouts — never a second money path.
    'promo' => [
        'name'  => 'Promoters', 'label' => 'PROMOTERS QUEUE',
        'icon'  => '../promoters/promoters_logo_96.png',
        'href'  => '?page=promoters-payouts',
        'note'  => 'Clip and agent payouts',
    ],
];
$redeemReceiptApps = $redeemApps;
unset($redeemReceiptApps['obs']); // Obsidian uses its own audited withdrawal receipts.

/* First page, server side. A failure here is not a blank page: the queue still
   renders and the browser asks for its rows again. */
$boot = ['success' => false, 'rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1, 'per_page' => 25,
         'apps' => [], 'statuses' => [], 'open' => 0, 'open_value_php' => 0.0, 'errors' => []];
try {
    // Same defaults the browser starts with, or the first paint would disagree
    // with the controls sitting above it.
    $boot = CompanyUserAdminService::redeemQueue(['page' => 1, 'per_page' => 25, 'status' => 'open', 'sort' => 'when', 'dir' => 'desc']);
} catch (Throwable $e) {
    error_log('redeem center boot: ' . $e->getMessage());
    $boot['errors'][] = 'The payout queue could not be read.';
}

/* Wallet marks come from waiz-locale.php so this queue can never disagree with
   what the player picked inside the apps, and so the method filter's options
   cannot drift from the methods the apps actually offer. */
$rcMarks = [];
if (function_exists('waizWalletMethodMarks')) {
    foreach (waizWalletMethodMarks() as $key => $mark) {
        $rcMarks[$key] = ['label' => $mark['label'], 'icon' => waizWalletMethodIcon($key)];
    }
}
$rcMarks['wallet'] = ['label' => 'Other wallet', 'icon' => function_exists('waizWalletMethodIcon') ? waizWalletMethodIcon('') : ''];
$rcMarks['ton'] = ['label' => 'TON', 'icon' => '../images/wallet-methods/ton.svg'];
// Pald Earn game rewards (2026-10-29): MLBB, CODM and Roblox redeem rows show the game's logo as their method.
foreach (['mlbb' => ['MLBB', 'mlbblogo'], 'codm' => ['CODM', 'codmlogo'], 'roblox' => ['Roblox', 'robloxlogo']] as $rcKey => [$rcLabel, $rcFile]) {
    $rcMarks[$rcKey] = ['label' => $rcLabel, 'icon' => '../paldearn/images/icons/' . $rcFile . '.webp?v=20261029'];
}

/**
 * Money shape per currency for the browser.
 *
 * Deliberately NOT waizFormatMoney(): that one is built for whole-unit chips
 * (every currency declares dec=0), so a ₱0.49 exposure rendered as "₱0". A
 * payout queue has to show the exact amount owed, so the currency's own `step`
 * decides — step 1 means it is counted in single units and cents matter.
 */
$rcCurrencies = [];
if (function_exists('waizCurrencyTable')) {
    foreach (waizCurrencyTable() as $code => $cur) {
        $rcCurrencies[$code] = ['s' => (string) $cur['symbol'], 'step' => (float) ($cur['step'] ?? 1),
                                'pos' => (string) ($cur['pos'] ?? 'before'), 'space' => !empty($cur['space'])];
    }
}
if (!isset($rcCurrencies['PHP'])) $rcCurrencies['PHP'] = ['s' => '₱', 'step' => 1.0, 'pos' => 'before', 'space' => false];
if (!isset($rcCurrencies['USDT'])) $rcCurrencies['USDT'] = ['s' => 'USDT', 'step' => 1.0, 'pos' => 'before', 'space' => true];

$rcTotalOpen = (int) ($boot['open'] ?? 0);

/* Hearnify payout key (2026-10-22): without one, cash-outs are stored unencrypted (they used to fail). */
$hfKeyMissing = false;
try {
    $hfKeyMissing = function_exists('hfPayoutKeyMaterial') && function_exists('hfHasDatabase') && hfHasDatabase()
        && hfPayoutKeyMaterial() === '' && !(function_exists('hfIsDevelopment') && hfIsDevelopment())
        && getHearnifyDB()->query('SELECT 1')->fetchColumn();   // only where Hearnify is reachable, so the button can work
} catch (Throwable $e) { $hfKeyMissing = false; }
?>
<link rel="stylesheet" href="assets/css/redeem-center.css?v=<?=filemtime(__DIR__ . '/../assets/css/redeem-center.css')?>">
<?php require_once dirname(__DIR__) . '/partials/gm-icons.php'; ?>
<!-- Graphite Mint layout (2026-11-05): three summaries, one queue, and focused surfaces for the rest — the
     per-app cards in "By app", the date / wallet / amount filters in a drawer, a request in a review drawer.
     Every control keeps its id and its listener; nothing here changes what a click sends. -->
<div class="gp gp-rq">
<header class="gp-head">
  <div><h2>Redeem requests</h2><p>Review payouts across your apps.</p></div>
  <div class="gp-acts"><span id="rcOpenBadge" hidden><?=number_format($rcTotalOpen)?> OPEN</span><button class="gp-btn" id="rcReceiptBtn" type="button"><?=gmIcon('send')?><span>Bot receipt</span></button><button type="button" class="gp-btn" data-launcher-open="company"><?=gmIcon('grid')?><span>Company tools</span></button></div>
</header>

<?php if ($hfKeyMissing): ?>
<div class="panel rcx-keywarn" id="rcHfKey" role="status"><div><b>Hearnify cash-outs are saved without encryption</b><p>This server has no Hearnify payout key, so new cash-out details are stored in readable form. Create the key once: it is generated on this server, never shown, and the requests already saved are encrypted with it.</p></div><button class="button primary" id="rcHfKeyGo" type="button">Create payout key</button></div>
<?php endif ?>

<section class="gp-kpis gp-rq-sum" aria-label="Payout summary">
  <div class="gm-kpi is-static" title="Open = pending, reviewing or approved, in every app. Follows the search and filters, not the app chip.">
    <span class="gm-kpi-label">Open requests<?=gmIcon('layers')?></span>
    <strong id="rcOpenTotal"><?=number_format($rcTotalOpen)?></strong><small>All apps · follows filters</small>
  </div>
  <button type="button" class="gm-kpi" data-modal-open="rcByApp" title="Peso value owed by the open requests. Open it for each app's count and value.">
    <span class="gm-kpi-label">Open value<?=gmIcon('database')?></span>
    <strong id="rcOpenValue">₱<?=number_format((float)($boot['open_value_php'] ?? 0), 2)?></strong><small>Owed across the apps · By app <span aria-hidden="true">→</span></small>
  </button>
  <button type="button" class="gm-kpi" data-rc-status-go="approved" title="Approved requests whose money is not marked paid yet. Approval is not payment. Shows that status in the queue.">
    <span class="gm-kpi-label">Approved · not yet paid<?=gmIcon('clock')?></span>
    <strong id="rcApprovedN"><?=number_format((int)($boot['statuses']['approved'] ?? 0))?></strong><small>Selected app · follows filters</small>
  </button>
</section>

<section class="panel rcx-ton" id="rcTon" aria-label="TON payouts" hidden></section>

<section class="gm-panel gp-rq-q" aria-label="Redeem queue">
  <div class="rc-filters gp-rq-apps" role="tablist" aria-label="Filter by app">
    <button class="rc-chip on" data-rc-app="all" type="button" role="tab" aria-selected="true">All<span class="rcx-chip-n" data-rc-chip-n="all"></span></button>
    <?php foreach($redeemApps as $key=>$app):?>
    <button class="rc-chip" data-rc-app="<?=dashEscape($key)?>" type="button" role="tab" aria-selected="false"><img src="<?=dashEscape($app['icon'])?>" alt=""><?=dashEscape($app['name'])?><span class="rcx-chip-n" data-rc-chip-n="<?=dashEscape($key)?>"></span></button>
    <?php endforeach?>
  </div>
  <div class="rcx-pills" id="rcPills" aria-live="polite"></div>
  <p class="rcx-offline" id="rcOffline" role="status" hidden></p>

  <div class="gp-rq-bar">
    <label class="gp-rq-search"><span class="sr-only">Search</span><?=gmIcon('search')?><input id="rcSearch" type="search" placeholder="Search user, ID, Telegram id, account, reference, amount…"></label>
    <label class="gp-rq-status"><span>Status</span><select id="rcStatus">
      <option value="all">All statuses</option>
      <option value="open" selected>Open (pending · reviewing · approved)</option>
      <option value="pending">Pending</option>
      <option value="reviewing">Reviewing</option>
      <option value="approved">Approved · awaiting payout</option>
      <option value="paid">Paid</option>
      <option value="success">Success (Learnify · PaldEarn)</option>
      <option value="declined">Declined</option>
      <option value="rejected">Rejected (Hearnify · Promoters)</option>
      <option value="cancelled">Cancelled (Hearnify · Promoters)</option>
      <option value="sending">Sending (Promoters)</option>
      <option value="failed">Failed (Promoters)</option>
      <option value="held">Held (Obsidian)</option>
      <option value="queued">Queued (Obsidian)</option>
      <option value="needs_funding">Waiting for funds (Obsidian)</option>
      <option value="signing">Signing (Obsidian)</option>
      <option value="submitted">Submitted (Obsidian)</option>
      <option value="confirming">Confirming (Obsidian)</option>
      <option value="uncertain">Checking network (Obsidian)</option>
      <option value="failed_confirmed">Failed on chain (Obsidian)</option>
      <option value="rejected_before_send">Not sent (Obsidian)</option>
      <option value="refunded">Refunded (Obsidian)</option>
    </select></label>
    <button type="button" class="gp-btn" data-modal-open="rcFilters"><?=gmIcon('filter')?><span>Filters</span><b class="gp-rq-fn" id="rcFilterN" hidden></b></button>
    <button class="gp-btn gp-rq-export" id="rcExport" type="button" title="Download every row that matches these filters"><?=gmIcon('download')?><span>Export CSV</span></button>
  </div>

  <div class="rcx-bulk" id="rcBulk" hidden>
    <span id="rcBulkCount">0 selected</span>
    <div><button class="rc-act ok" id="rcBulkOk" type="button">Approve selected</button><button class="rc-act no" id="rcBulkNo" type="button">Decline selected</button><button class="button ghost" id="rcBulkClear" type="button">Clear selection</button></div>
  </div>

  <div class="rc-table-wrap">
    <table class="rc-table rcx-table">
      <thead><tr>
        <th class="rcx-check"><input type="checkbox" id="rcAll" aria-label="Select every row on this page"></th>
        <th class="rc-c-app" data-rc-sort="app" title="Sort by app">App</th>
        <th data-rc-sort="user" title="Sort by member">User</th>
        <th class="rc-c-amt" data-rc-sort="amount" title="Sort by peso value">Amount</th>
        <th class="rc-c-mth">Payout method</th>
        <th class="rc-c-accn">Account name</th>
        <th class="rc-c-acct">Account number / address</th>
        <th data-rc-sort="status" title="Sort by status">Status</th>
        <th class="rc-c-when" data-rc-sort="when" aria-sort="descending" title="Sort by date">Requested</th>
        <th class="rc-c-act">Action</th>
      </tr></thead>
      <tbody id="rcBody"></tbody>
    </table>
  </div>
  <footer class="gp-rq-foot">
    <p class="rc-result-count" id="rcResultCount">Loading the queue…</p>
    <label class="gp-rq-rows"><span>Rows</span><select id="rcPerPage"><option>10</option><option selected>25</option><option>50</option><option>100</option><option>200</option></select></label>
    <nav class="rc-pages" id="rcPages" aria-label="Redeem request pages"><button class="gp-btn" id="rcPrev" type="button"><span aria-hidden="true">‹</span> Previous</button><span id="rcPageInfo"></span><button class="gp-btn" id="rcNext" type="button">Next <span aria-hidden="true">›</span></button></nav>
  </footer>
</section>
</div>

<!-- Open value by app. The cards keep their data hooks, so every queue refresh repaints them here. -->
<div class="dash-modal gm-dlg gm-dlg-sm" id="rcByApp" aria-hidden="true"><div class="modal-backdrop" data-modal-close></div>
<section class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="rcByAppT"><header><div><h3 id="rcByAppT">Open requests by app</h3><p>Count and peso value of each app's open requests, with the same filters.</p></div><button class="icon-button" type="button" data-modal-close aria-label="Close">&times;</button></header>
<div class="gm-dlg-body"><div class="redeem-app-grid gp-rq-apps-list" id="rcAppGrid"><?php foreach($redeemApps as $key=>$app): $card=$boot['apps'][$key]??['open'=>0,'value_php'=>0,'online'=>false];?>
<a class="redeem-app-card <?=$key?>" href="<?=dashEscape($app['href'])?>" data-rc-card="<?=dashEscape($key)?>"><img src="<?=dashEscape($app['icon'])?>" alt=""><span class="gp-t"><b><?=dashEscape($app['name'])?></b><small data-rc-card-note><?=dashEscape($app['note'])?></small></span><span class="gp-rq-n"><strong data-rc-card-open><?=number_format((int)($card['open']??0))?></strong><small>open</small></span><span class="gp-rq-v"><strong data-rc-card-value>₱<?=number_format((float)($card['value_php']??0),2)?></strong><small>value</small></span><?=gmIcon('arrow', 'gm-ic gm-chev')?></a>
<?php endforeach?></div></div>
<footer class="gm-dlg-foot"><span class="gm-dlg-note">Each opens that app's own payout queue.</span><button class="gp-btn" type="button" data-modal-close>Close</button></footer></section></div>

<!-- Date, wallet and amount filters. They apply as they change (the same listeners as before); Clear resets
     every filter, the app chip, the status and the search together, as it always did. -->
<div class="dash-modal gp-drawer gp-drawer-sm" id="rcFilters" aria-hidden="true"><div class="modal-backdrop" data-modal-close></div>
<section class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="rcFiltersT"><header><div><span>REDEEM QUEUE</span><h3 id="rcFiltersT">Filters</h3></div><button class="icon-button" type="button" data-modal-close aria-label="Close">&times;</button></header>
<div class="gp-drawer-body gp-rq-filters">
  <div class="gp-rq-pair"><label><span>From</span><input id="rcFrom" type="date"></label><label><span>To</span><input id="rcTo" type="date"></label></div>
  <label><span>Payout method</span><select id="rcMethod"><option value="">Any wallet</option><?php foreach($rcMarks as $k=>$m):?><option value="<?=dashEscape($k)?>"><?=dashEscape($m['label'])?></option><?php endforeach?></select></label>
  <div class="gp-rq-pair"><label><span>Min ₱</span><input id="rcMin" type="number" min="0" step="1" inputmode="decimal" placeholder="0"></label><label><span>Max ₱</span><input id="rcMax" type="number" min="0" step="1" inputmode="decimal" placeholder="Any"></label></div>
  <p class="gp-sub">Filters apply as you change them. Amounts are peso values.</p>
</div>
<footer class="gp-drawer-foot"><button class="gp-btn" id="rcClear" type="button">Clear all filters</button><button class="gp-btn mint" type="button" data-modal-close>Done</button></footer></section></div>

<!-- One request, in full: who it is, what they hold, what they were already paid, and where the money is going. -->
<div class="dash-modal gp-drawer" id="rcRowModal" aria-hidden="true"><div class="modal-backdrop" data-rcd-close></div>
<section class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="rcdTitle"><header><div><span id="rcdKicker">REQUEST</span><h3 id="rcdTitle">Review request</h3></div>
<button type="button" class="icon-button" data-rcd-close aria-label="Close">×</button></header>
<div class="gp-drawer-body wz-form" id="rcdBody" data-gp-scope><p class="wz-muted">Loading…</p></div>
<footer class="gp-drawer-foot" id="rcdFoot"><button type="button" class="gp-btn" data-rcd-close>Close</button></footer></section></div>

<!-- Decline carries a reason. It is the only thing the player will ever be
     told about why their money did not arrive. -->
<div class="dash-modal" id="rcDeclineModal" aria-hidden="true"><div class="modal-backdrop" data-rcn-close></div>
<section class="modal-dialog gp-rq-decline"><header><div><span>DECLINE + REFUND</span><h3 id="rcnTitle">Decline request</h3></div>
<button type="button" class="icon-button" data-rcn-close aria-label="Close">×</button></header>
<form id="rcnForm" class="wz-form">
  <label>Saved decline scripts<select id="rcnScript"><option value="">— Write my own note —</option></select></label>
  <label>Reason sent to the player<textarea id="rcnNote" rows="4" maxlength="500" placeholder="Why this payout was declined"></textarea></label>
  <p class="wz-muted" style="margin:0">Leave it blank to decline without a note. The balance is returned either way, exactly once.</p>
  <div class="form-message" id="rcnMsg"></div>
  <footer><button class="button danger-button" id="rcnGo" type="submit">Decline &amp; refund</button></footer>
</form></section></div>

<!-- Bot receipt switch. The receipt pipeline already exists; these are the two
     switches that decide whether it runs, surfaced where payouts are handled. The three tabs only arrange
     the one form: Save still stores the switches and the channels together, exactly as before. -->
<div class="dash-modal gm-dlg gp-rq-receipt" id="rcReceiptModal" aria-hidden="true"><div class="modal-backdrop" data-rcr-close></div>
<section class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="rcrTitle" data-gp-scope><header><div><span>AFTER APPROVAL</span><h3 id="rcrTitle">Bot receipt</h3><p>When a payout is approved, the bot can send a receipt. Turn either delivery off without touching the payout itself.</p></div>
<button type="button" class="icon-button" data-rcr-close aria-label="Close">×</button></header>
<div class="gp-rq-rtabs"><div class="gp-tabs" role="tablist" aria-label="Bot receipt sections" data-gp-tabs><button type="button" role="tab" aria-selected="true" data-gp-tab="receipts">Receipts</button><button type="button" role="tab" aria-selected="false" tabindex="-1" data-gp-tab="channels">Channels</button><button type="button" role="tab" aria-selected="false" tabindex="-1" data-gp-tab="activity">Activity</button></div></div>
<div class="gm-dlg-body wz-form">
  <div class="gp-rq-rpane" data-gp-pane="receipts">
    <div class="gp-rq-rside">
      <div class="gm-seg gp-rq-show" role="group" aria-label="Receipt shown in the preview"><button type="button" data-rcr-show="approved" aria-pressed="true">Approved</button><button type="button" data-rcr-show="declined" aria-pressed="false">Declined</button></div>
      <label class="rcx-app-pick">Preview the receipt for<select id="rcrApp"><?php foreach($redeemReceiptApps as $key=>$app):?><option value="<?=dashEscape($key)?>"><?=dashEscape($app['name'])?></option><?php endforeach?></select></label>
      <label class="rc-switch"><input type="checkbox" id="rcrUser"><span></span><b>Send an approval receipt<small>A private receipt in that app's own bot, in the player's own currency.</small></b></label>
      <label class="rc-switch"><input type="checkbox" id="rcrDecline"><span></span><b>Send a decline receipt<small>Private only — a decline never reaches a group.</small></b></label>
    </div>
    <div class="wz-receipt-preview" id="rcrPreview" data-show="approved"><p class="wz-muted">Loading the receipt…</p></div>
  </div>
  <div class="gp-rq-rpane" data-gp-pane="channels" hidden>
    <p class="wz-muted" style="margin:0 0 8px">Pick where each app's public receipts are posted. An app with no channel picked uses the shared channels.</p>
    <div class="rcr-apps" id="rcrApps"><p class="wz-muted">Loading channels…</p></div>
    <details class="gp-rq-more"><summary>How public receipts are delivered</summary><p class="wz-muted">Every channel with <b>Payout receipts</b> switched on — in any bot's
     <a href="?page=announcement-destinations" class="wz-inline-link">Groups &amp; channels</a> — receives every app's
     public receipts, posted by the bot it is connected to (an app with its own channel picked above posts there instead).
     Switching a channel off stops its queued public receipts too. Saving a channel here enables its receipt switch.
     Each payout is posted once: at approval ("Approved") or at payment ("Paid"), whichever comes first. A decline is never public.</p></details>
  </div>
  <div class="gp-rq-rpane" data-gp-pane="activity" hidden><div id="rcrLive"></div></div>
</div>
<footer class="gm-dlg-foot"><div class="form-message" id="rcrMsg"></div><button class="button primary" id="rcrSave" type="button">Save</button></footer>
</section></div>

<script>
(() => {
  /* window.DASH_CSRF is emitted by the shell; the inlined token is the fallback
     that keeps every decision on this page working on its own. Without a token
     the Hearnify endpoint answers 403 and no Hearnify row can be settled. */
  const CSRF = window.DASH_CSRF || <?=json_encode(dashCsrfToken())?>;
  const APPS = <?=json_encode(array_map(static fn(array $a): array => ['name'=>$a['name'],'icon'=>$a['icon'],'href'=>$a['href']], $redeemApps), JSON_UNESCAPED_SLASHES)?>;
  const MARKS = <?=json_encode($rcMarks, JSON_UNESCAPED_SLASHES)?>;
  const CUR = <?=json_encode($rcCurrencies, JSON_UNESCAPED_UNICODE)?>;
  const BOOT = <?=json_encode($boot, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)?>;
  const $ = (id) => document.getElementById(id);
  const esc = (v) => { const d = document.createElement('div'); d.textContent = String(v ?? ''); return d.innerHTML; };

  const post = async (action, payload = {}) => {
    const fd = new FormData();
    fd.append('admin_action', action);
    Object.entries(payload).forEach(([k, v]) => fd.append(k, v));
    const r = await fetch('../dashboard.php', { method: 'POST', body: fd, credentials: 'same-origin' });
    return r.json();
  };
  /* Hearnify and Tracearn are JSON endpoints, not the legacy FormData bus. The
     token travels in the body AND the header, so the call still authenticates
     if a proxy ever strips one of them. */
  const jsonPost = (url, payload) => WaizUX.request(url, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
    body: JSON.stringify({ ...payload, csrf_token: CSRF }),
  });
  const hfPost = (payload) => jsonPost('api/hearnify/redemptions.php', payload);
  const trPost = (payload) => jsonPost('api/tracearn.php', payload);
  const obsPost = async (payload) => {
    const j = await jsonPost('api/paldearn.php', payload);
    if (!(j?.success ?? j?.ok)) throw new Error(j?.message || j?.error?.message || 'The Obsidian payout could not be updated.');
    return j.data || j;
  };
  const hfKeyBtn = $('rcHfKeyGo');
  if (hfKeyBtn) hfKeyBtn.onclick = () => WaizUX.run({
    trigger: hfKeyBtn, scope: $('rcHfKey'), label: 'Creating', done: 'Payout key created', fail: 'The key could not be created',
    task: async () => { const r = await jsonPost('api/hearnify/payout-key.php', { action: 'create' }); const d = r?.data || r || {};
      if (!d.configured) throw new Error(r?.error?.message || 'The key could not be created.');
      return { message: (d.encrypted || 0) + ' saved request(s) encrypted.' }; },
    after: () => $('rcHfKey')?.remove(),
  });

  /* Cents when the currency is counted in single units, none otherwise — the
     same rule the receipt itself uses, so the queue and the receipt agree. */
  function money(value, code) {
    const c = CUR[String(code || 'PHP').toUpperCase()] || CUR.PHP;
    const dec = c.step <= 1 ? 2 : 0;
    const n = Number(value || 0).toLocaleString('en-US', { minimumFractionDigits: dec, maximumFractionDigits: dec });
    const gap = c.space ? ' ' : '';
    return c.pos === 'after' ? n + gap + c.s : c.s + gap + n;
  }
  const peso = (v) => money(v, 'PHP');
  const markFor = (key) => MARKS[key] || MARKS.wallet;
  /* Display only: 'under_review' reads "Under review". The row keeps its raw status in its class and data. */
  const statusLabel = (s) => { const t = String(s || '').replace(/_/g, ' '); return t.charAt(0).toUpperCase() + t.slice(1); };

  /* ------------------------------------------------------------- state --- */
  const state = { page: 1, per_page: 25, app: 'all', status: 'open', method: '', search: '',
                  date_from: '', date_to: '', amount_min: '', amount_max: '', sort: 'when', dir: 'desc' };
  let DATA = BOOT;
  let ROWS = [];
  const selected = new Map();

  /* ------------------------------------------------------------ render --- */
  /* TON payouts the system wallet sends (2026-11-13, owner: "the admin approves so the system wallet sends the payout
     automatically"). "Send on TON" is offered while the wallet is Live, for a TON request with a typed address that
     still waits for approval; a request the wallet holds shows where it is instead of a Paid button. */
  const TON_STATE = { queued: 'queued', needs_funding: 'waiting for wallet funds', signing: 'sending', confirming: 'sending',
                      uncertain: 'checking the network', paid: 'paid — settling' };
  const tonReady = (r) => !!(DATA && DATA.ton && DATA.ton.live) && String(r.method || '').toUpperCase() === 'TON' && !r.qr && !r.auto_ton
    && ((r.app === 'hear' && ['pending', 'reviewing', 'approved'].includes(r.status))
      || (r.app === 'waiz' && r.status === 'pending')
      || (r.app === 'pald' && !!r.withdrawal_id && ['requested', 'under_review', 'approved'].includes(r.withdrawal_status)));

  /* Account name and account number apart (owner, 2026-12-08: "seperate the display of account name and account address
     … for the gcash number or account address add a button copy … in the table … so that no need admin to click the
     user"). Each app stores them its own way: Learnify plain fields; Hearnify "Name · 09••••1234" (revealed: "Account
     name: …" and "Mobile number: …"); Pald Earn the masked number with the name beside it. */
  const COPY_ICON = '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2.5"/><path d="M5 15V6a2 2 0 0 1 2-2h9"/></svg>';
  function parseDest(r) {
    let name = String(r.account_name || '').trim(), acct = String(r.account || '').trim();
    const m = acct.match(/Account name:\s*([^\n]+)\n[^:\n]+:\s*([^\n]+)/i);
    if (m) { name = name || m[1].trim(); acct = m[2].trim(); }
    else if (!name && acct.includes(' · ')) { const i = acct.indexOf(' · '); name = acct.slice(0, i).trim(); acct = acct.slice(i + 3).trim(); }
    return { name, acct };
  }
  /* 2026-12-19 (owner: "please do not add like reveal full … easy to copy account number or address and see user account
     name"): the server sends every destination in full (CompanyUserAdminService::queueAttachDest decrypts the sealed
     ones), so there is no reveal step anywhere on this page. Tap the number (or its copy button) to copy it; the name and a
     TON memo copy the same way. */
  function destCells(r) {
    const d = parseDest(r);
    const name = d.name
      ? `<span class="rcx-namebox"><button type="button" class="rcx-name rcx-tap" data-rc-copy="name" title="Copy the account name">${esc(d.name)}</button><button type="button" class="rcx-copy rcx-copy-sm" data-rc-copy="name" aria-label="Copy the account name">${COPY_ICON}</button></span>`
      : '<span class="rcx-none">—</span>';
    const memo = r.memo ? `<span class="rcx-memo"><small>Memo</small><button type="button" class="rcx-tap" data-rc-copy="memo" title="Copy the memo"><code>${esc(r.memo)}</code></button></span>` : '';
    const acct = r.qr
      ? `<a class="rcx-qr-link" href="${esc(r.qr)}" target="_blank" rel="noopener">QR code ↗</a>`
      : d.acct
        ? `<span class="rcx-acct${r.sealed ? ' is-masked' : ''}"><button type="button" class="rcx-tap" data-rc-copy="acct" title="${r.sealed ? esc(r.dest_error || 'Only a masked copy can be read on this server.') : 'Copy the account number'}"><code>${esc(d.acct)}</code></button><button type="button" class="rcx-copy" data-rc-copy="acct" aria-label="Copy the account number">${COPY_ICON}</button></span>${memo}`
        : '<span class="rcx-none">—</span>';
    return `<td class="rc-c-accn">${name}</td><td class="rc-c-acct">${acct}</td>`;
  }
  async function copyText(text) {
    try { await navigator.clipboard.writeText(text); return true; }
    catch (_) {
      const t = document.createElement('textarea'); t.value = text; t.setAttribute('readonly', ''); t.style.cssText = 'position:fixed;opacity:0;left:-9999px';
      document.body.appendChild(t); t.select(); let ok = false; try { ok = document.execCommand('copy'); } catch (__) {} t.remove(); return ok;
    }
  }
  /** Copies the account number (default), the account name or the memo of a row — straight from the row, no reveal. */
  async function copyDest(btn, r) {
    const d = parseDest(r);
    const what = btn.dataset.rcCopy === 'name' ? 'name' : btn.dataset.rcCopy === 'memo' ? 'memo' : 'acct';
    const value = what === 'name' ? d.name : what === 'memo' ? String(r.memo || '') : d.acct;
    if (!value) return;
    try {
      if (!(await copyText(value))) throw new Error('The browser blocked the clipboard.');
      const label = what === 'name' ? 'Account name copied' : what === 'memo' ? 'Memo copied' : 'Account copied';
      WaizUX.notify(label, 'success', what === 'acct' && d.name ? `${d.name} · ${value}` : value);
      const box = btn.closest('.rcx-acct, .rcx-namebox, .rcx-memo') || btn;
      box.classList.add('rcx-copied'); setTimeout(() => box.classList.remove('rcx-copied'), 1400);
    } catch (e) {
      WaizUX.notify('Could not copy', 'error', e?.message || 'Try again.');
    }
  }

  function rowHtml(r) {
    const app = APPS[r.app] || { name: r.app, icon: '' };
    const mark = markFor(r.method_key);
    const open = r.bucket === 'open';
    const acts = [];
    if (open && r.app === 'obs') {
      const manualSource = DATA?.ton?.source === 'manual';
      const ton = String(r.method || '').toUpperCase() === 'TON';
      if (r.status === 'held') {
        const automatic = ton && DATA?.ton?.source === 'system';
        acts.push(`<button class="rc-act ok" data-rc-approve="1" title="${automatic ? 'Release to the system TON wallet' : 'Approve for hand payment'}">${automatic ? 'Approve &amp; send' : 'Approve'}</button>`);
        acts.push(`<button class="rc-act no" data-rc-decline="1" title="Return the held Obsidian">Decline</button>`);
      } else if (['queued','needs_funding'].includes(r.status)) {
        acts.push(`<button class="rc-act ok" data-rc-obsmanual="1" title="Pay this payout yourself and record its transaction reference">Pay by hand</button>`);
        if (!ton || manualSource || r.status === 'needs_funding') acts.push(`<button class="rc-act no" data-rc-decline="1" title="Decline and return the held Obsidian">Decline</button>`);
      } else if (['signing','submitted','confirming','uncertain'].includes(r.status)) {
        acts.push(`<button class="rc-act ok" data-rc-obspaid="1" title="Reconcile the transfer and record its transaction hash">Confirm paid</button>`);
      } else if (['failed_confirmed','rejected_before_send'].includes(r.status)) {
        acts.push(`<button class="rc-act no" data-rc-decline="1" title="Return Obsidian after the failed or unsent transfer">Refund</button>`);
      }
    } else if (open && r.app === 'promo') {
      /* Promoters payouts are paid (with the transfer reference) or returned in Promoters › Payouts. */
      acts.push(`<a class="rc-act ok" href="?page=promoters-payouts" title="Send it, then mark it paid with the transfer reference in Promoters › Payouts">Pay in Promoters</a>`);
    } else if (open) {
      /* Hearnify has a mandatory approved → paid step of its own, so an
         approved row is not finished — without a Paid action here it sat in
         the queue counted as open with no way to close it from this page. */
      if (r.app === 'hear' && r.status === 'pending') acts.push(`<button class="rc-act" data-rc-review="1" title="Start reviewing">Start review</button>`);
      if (tonReady(r)) acts.push(`<button class="rc-act ok rc-ton" data-rc-ton="1" title="Approve it — the system TON wallet sends the USDT and marks it paid with the transaction hash">Send on TON</button>`);
      /* A TON payout the system wallet holds (Withdraw now, or one an operator sent on TON): it is marked paid by itself
         with its transaction hash — or returned when the network refuses it. Never paid by hand from here (the server
         refuses it too while it may be on its way); Decline still takes back one that has not been sent. */
      if (r.auto_ton && ['queued', 'needs_funding'].includes(r.ton_state)) acts.push(`<button class="rc-act ok" data-rc-tonmanual="1" title="The system wallet has not sent it: send the USDT from your own wallet, then record the transaction">Pay from my wallet</button>`);
      if (r.auto_ton) acts.push(`<span class="rc-act rc-auto" title="Sent automatically by the system TON wallet (Pald Earn → Obsidian Mining → System payout wallet). It is marked paid with its transaction hash when the network confirms it.">Auto · TON${r.ton_state ? ' · ' + esc(TON_STATE[r.ton_state] || r.ton_state) : ''}</span>`);
      else if ((r.app === 'hear' && r.status === 'approved') || (r.app === 'pald' && ['approved','processing'].includes(r.withdrawal_status))) acts.push(`<button class="rc-act ok" data-rc-paid="1" title="Mark the money as sent">Paid</button>`);
      else acts.push(`<button class="rc-act ok" data-rc-approve="1" title="${tonReady(r) ? 'Approve and pay it by hand (enter the transfer reference)' : 'Approve payout'}">${tonReady(r) ? 'Approve by hand' : 'Approve'}</button>`);
      if (r.auto_ton || !(r.app === 'pald' && ['approved','processing'].includes(r.withdrawal_status))) acts.push(`<button class="rc-act no" data-rc-decline="1" title="Decline and refund">Decline</button>`);
    }
    const feeLine = r.app === 'obs'
      ? `<small>${(Number(r.obs_units || 0) / 1e7).toLocaleString('en-US', { maximumFractionDigits: 7 })} OBS</small>`
      : r.fee > 0
      ? `<small class="rc-fee">${esc(money(r.amount, r.currency))} &minus; ${esc(money(r.fee, r.currency))} fee</small>`
      : r.app === 'promo'
        ? `<small>${esc(money(r.principal_usd, 'USD'))} reward</small>`
        : r.blue_micro != null ? `<small>${Number(r.blue_micro/1e6).toLocaleString('en-US')} Blue</small>`
        : `<small>${Number(r.points || 0).toLocaleString('en-US')} pts${r.amount_estimated ? ' · estimated value' : ''}</small>`;
    const foreign = String(r.currency || 'PHP').toUpperCase() !== 'PHP'
      ? `<small class="rcx-php">≈ ${esc(peso(r.php_value))}</small>` : '';
    /* Hearn Cash / Waiz Cash withdrawals also show the cash they took (2026-11-26): 1,000 = ₱60, so ₱300 reads
       "5,000 Hearn Cash" — the app's own unit, not just the peso payout. */
    const units = Number(r.cash_units) > 0 ? `<small class="rc-units">${Number(r.cash_units).toLocaleString('en-US')} ${esc(r.cash_name || 'cash')}</small>` : '';
    const amountLines = units + (units && !(r.fee > 0) ? '' : feeLine);
    return `<tr data-rc-row="${esc(r.app)}" data-rc-ref="${esc(r.ref)}" data-rc-id="${Number(r.id)}" data-rc-key="${esc(r.row_key || '')}" data-rc-status="${esc(r.status)}">
      <td class="rcx-check"><input type="checkbox" data-rc-pick="1"${open && !r.auto_ton && r.app !== 'obs' ? '' : ' disabled'} aria-label="Select this request"${selected.has(r.app + '|' + r.ref) ? ' checked' : ''}></td>
      <td class="rc-c-app"><img class="rc-app-mark" src="${esc(app.icon)}" alt="${esc(app.name)}" title="${esc(app.name)}" loading="lazy"></td>
      <td class="rc-user"><b>${esc(r.user || 'User')}</b><small>#${Number(r.user_id)}${r.telegram_id ? ' · tg ' + Number(r.telegram_id) : ''}</small></td>
      <td class="rc-c-amt"><b>${esc(money(r.net, r.currency))}</b>${amountLines}${foreign}</td>
      <td class="rc-c-mth"><span class="rcx-via"><img class="rc-wallet-mark" src="${esc(mark.icon)}" alt="" loading="lazy"><span><b>${esc(r.method || mark.label)}</b><small>${esc(r.qr ? 'QR code' : (r.sealed ? 'Masked copy only' : 'Ready to pay'))}</small></span></span></td>
      ${destCells(r)}
      <td><span class="rc-status ${esc(r.withdrawal_status || r.status)}"><i aria-hidden="true"></i>${esc(statusLabel(r.withdrawal_status || r.status))}</span></td>
      <td class="rc-c-when">${esc(String(r.at || '').slice(0, 16))}</td>
      <td class="rc-c-act"><span class="rcx-acts"><button type="button" class="rcx-review" data-rc-open="1" title="Open the full request">Review <span aria-hidden="true">→</span></button>${acts.length ? `<span class="rcx-menu"><button type="button" class="rcx-more" data-rcx-menu aria-haspopup="true" aria-expanded="false" aria-label="More actions for this request">⋯</button><span class="rcx-pop" hidden>${acts.join('')}</span></span>` : ''}</span></td>
    </tr>`;
  }

  function paint(data) {
    DATA = data;
    paintTon(data.ton);
    ROWS = Array.isArray(data.rows) ? data.rows : [];
    const body = $('rcBody');
    body.innerHTML = ROWS.length
      ? ROWS.map(rowHtml).join('')
      : `<tr><td class="empty-cell" colspan="10">No request matches these filters.</td></tr>`;

    // Per-app cards and chips, repainted from the same counts the rows came
    // from — no second read of four databases after every decision.
    Object.entries(data.apps || {}).forEach(([key, card]) => {
      const el = document.querySelector(`[data-rc-card="${key}"]`);
      if (!el) return;
      el.querySelector('[data-rc-card-open]').textContent = Number(card.open || 0).toLocaleString('en-US');
      el.querySelector('[data-rc-card-value]').textContent = peso(card.value_php || 0);
      el.classList.toggle('rcx-offline-card', !card.online);
      const chip = document.querySelector(`[data-rc-chip-n="${key}"]`);
      if (chip) chip.textContent = card.open ? Number(card.open).toLocaleString('en-US') : '';
    });
    const allChip = document.querySelector('[data-rc-chip-n="all"]');
    if (allChip) allChip.textContent = data.open ? Number(data.open).toLocaleString('en-US') : '';

    $('rcOpenTotal').textContent = Number(data.open || 0).toLocaleString('en-US');
    $('rcOpenValue').textContent = peso(data.open_value_php || 0);
    const approvedN = $('rcApprovedN');
    if (approvedN) approvedN.textContent = Number((data.statuses || {}).approved || 0).toLocaleString('en-US');
    const filterN = [state.date_from, state.date_to, state.method, state.amount_min, state.amount_max].filter(v => String(v ?? '') !== '').length;
    const filterBadge = $('rcFilterN');
    if (filterBadge) { filterBadge.textContent = String(filterN); filterBadge.hidden = !filterN; }
    $('rcOpenBadge').textContent = Number(data.open || 0).toLocaleString('en-US') + ' OPEN';

    /* Live per-status counts. Every one of them is clickable, so a status that
       exists in the data can always be reached — "Declined" used to hide every
       Hearnify 'rejected' row because the filter had no option for it. */
    const order = ['pending', 'reviewing', 'approved', 'held', 'queued', 'needs_funding', 'signing', 'submitted', 'confirming', 'uncertain', 'failed_confirmed', 'rejected_before_send', 'success', 'paid', 'declined', 'refunded', 'rejected', 'cancelled'];
    const counts = data.statuses || {};
    $('rcPills').innerHTML = order.filter(s => counts[s]).map(s =>
      `<button type="button" class="rcx-pill ${esc(s)}${state.status === s ? ' on' : ''}" data-rc-pill="${esc(s)}">${esc(s)}<b>${Number(counts[s]).toLocaleString('en-US')}</b></button>`).join('')
      || '<span class="wz-muted">No requests recorded yet.</span>';

    const from = data.total ? ((data.page - 1) * data.per_page + 1) : 0;
    $('rcResultCount').textContent = `Showing ${from.toLocaleString('en-US')}–${Math.min(data.page * data.per_page, data.total).toLocaleString('en-US')} of ${Number(data.total).toLocaleString('en-US')} matching requests`;
    $('rcPageInfo').textContent = `Page ${data.page} of ${data.pages}`;
    $('rcPrev').disabled = data.page <= 1;
    $('rcNext').disabled = data.page >= data.pages;
    $('rcPages').hidden = data.pages <= 1;

    /* A queue database that did not answer costs only its own rows. Say which
       queue source needs a connection; this does not report whether the app
       itself is live. */
    const off = $('rcOffline');
    const down = Object.entries(data.apps || {}).filter(([, a]) => a && a.online === false).map(([k]) => (APPS[k] || { name: k }).name);
    document.querySelectorAll('[data-rc-app]').forEach((b) => b.classList.toggle('is-offline', !!(data.apps && data.apps[b.dataset.rcApp] && data.apps[b.dataset.rcApp].online === false)));
    off.hidden = !(data.errors && data.errors.length);
    if (!off.hidden) {
      const who = down.length ? down.join(down.length > 2 ? ', ' : ' and ') : '';
      off.innerHTML = who
        ? `<span>Dashboard could not reach the <b>${esc(who)}</b> payout queue database${down.length > 1 ? 's' : ''}; those requests are not in this list. The app itself may still be live. Check Database &amp; Storage, then retry.</span><button type="button" class="gp-btn" data-rc-retry>Retry</button>`
        : `<span>${esc((data.errors || []).join(' '))}</span><button type="button" class="gp-btn" data-rc-retry>Retry</button>`;
    }

    document.querySelectorAll('[data-rc-sort]').forEach(th => {
      const on = th.dataset.rcSort === state.sort;
      th.setAttribute('aria-sort', on ? (state.dir === 'asc' ? 'ascending' : 'descending') : 'none');
      th.classList.toggle('on', on);
    });
    paintBulk();
  }

  async function load() {
    $('rcResultCount').textContent = 'Reading the queue…';
    try { paint(await post('redeem_queue', state)); }
    catch (_) { $('rcResultCount').textContent = 'The queue could not be read. Try again.'; }
  }

  /* ---------------------------------------------------------- decisions --- */
  const rowOf = (el) => el.closest('tr');
  const dataOf = (tr) => ROWS.find(r => r.app === tr.dataset.rcRow && String(r.ref) === tr.dataset.rcRef) || null;

  /* Each app owns its own payout backend and its own refund rules, so the row
     says which one to call. Tracearn's decline refunds the points inside its
     own transaction — never something this page does by hand. */
  async function settle(r, action, note) {
    if (r.app === 'obs') {
      const ton = String(r.method || '').toUpperCase() === 'TON';
      const op = action === 'decline' ? 'refund'
        : action === 'approve' ? (ton && DATA?.ton?.source === 'system' ? 'release' : 'approve')
        : action;
      return obsPost({ action: 'obs_payout', id: Number(r.obs_id || r.id), op,
        reason: note || (action === 'decline' ? 'Declined from the company redeem center.' : 'Approved from the company redeem center.'),
        tx_hash: r.payment_ref || '' });
    }
    if (r.app === 'hear') {
      /* Hearnify approves, then marks paid WITH the transfer's reference (2026-10-23). The Paid button used to send
         no reference, the server refused it, and every Hearnify payout stayed "approved" — never paid in the app,
         never a public receipt. A reference given at approval does both steps at once. */
      if (action === 'approve') {
        const j = await hfPost({ request_uuid: r.ref, action: 'approve', note: note || '' });
        return r.payment_ref ? hfPost({ request_uuid: r.ref, action: 'paid', payment_reference: r.payment_ref }) : j;
      }
      if (action === 'paid') return hfPost({ request_uuid: r.ref, action: 'paid', payment_reference: r.payment_ref || '' });
      const map = { decline: 'reject', review: 'review' };
      return hfPost({ request_uuid: r.ref, action: map[action], note: note || '' });
    }
    if (r.app === 'trace') {
      return trPost({ action: 'redeem_decide', id: Number(r.id), status: action === 'decline' ? 'declined' : 'paid', note: note || '' });
    }
    if (r.app === 'promo') {
      /* One money path: Promoters payouts are finished in Promoters › Payouts. */
      throw new Error('Pay or return this payout in Promoters › Payouts.');
    }
    const j = await post('update_redeem', { tx_id: r.ref, status: action === 'decline' ? 'declined' : 'success',
                                            comment: note || '', row_key: r.row_key || '', payment_ref: r.payment_ref || '' });
    if (!(j.success ?? j.ok)) throw new Error(j.message || 'The request could not be updated.');
    return j;
  }

  function after(result) { selected.clear(); load(); WaizUX.syncBadges?.(); return result; }

  async function approve(tr) {
    const r = dataOf(tr); if (!r) return;
    const amount = money(r.net, r.currency);
    const who = r.user || 'this player';
    if (r.app === 'obs') {
      const automatic = String(r.method || '').toUpperCase() === 'TON' && DATA?.ton?.source === 'system';
      WaizUX.run({
        trigger: tr.querySelector('[data-rc-approve]') || tr, scope: tr,
        label: automatic ? 'Releasing payout' : 'Approving payout', done: automatic ? 'Released to the system TON wallet' : 'Payout approved',
        fail: 'Could not approve the Obsidian payout', subtitle: `${amount} · ${who}`,
        confirm: {
          tone: 'success', icon: 'cash', kicker: automatic ? 'SYSTEM TON PAYOUT' : 'OBSIDIAN PAYOUT',
          title: automatic ? `Approve and send ${amount} for ${who}?` : `Approve ${amount} for ${who}?`,
          message: automatic
            ? 'The payout is released to the system TON wallet. It will be marked paid with the confirmed transaction hash.'
            : 'Approval queues this payout for hand payment. After sending it, use Pay by hand to record the transaction reference.',
          confirmText: automatic ? 'Approve & send' : 'Approve',
          facts: [['Payout', r.method], ['Player', who], ['Amount', amount], ['Obsidian', `${(Number(r.obs_units || 0) / 1e7).toLocaleString('en-US', { maximumFractionDigits: 7 })} OBS`]],
        },
        task: () => settle(r, 'approve', ''), after,
      });
      return;
    }
    /* Learnify records the transfer's reference with the approval (2026-10-21): the player can match it in
       their wallet, and the public figures can say how many payouts carry one. */
    if (r.app === 'waiz' || r.app === 'pald') {
      const approveOnlyAvailable = r.app === 'pald' && r.withdrawal_id;
      const ref = await WaizUX.prompt({ kicker: 'PAYMENT REFERENCE', title: `Reference of the ${amount} transfer`,
        message: approveOnlyAvailable ? 'Leave empty to approve now. If payment has been sent, enter its transfer reference to mark it paid.' : 'Send the money first, then paste the reference shown by GCash, Maya, PayPal or the TON wallet.',
        label: approveOnlyAvailable ? 'Payment reference (optional)' : 'Payment reference', required: !approveOnlyAvailable, placeholder: 'e.g. 9012 345 678901', maxlength: 120, confirmText: 'Continue' });
      if (ref === null || (!approveOnlyAvailable && !ref.trim())) return;
      if (ref.trim() && ref.trim().length < 4) { WaizUX.notify('Check the reference', 'error', 'A payment reference has at least 4 characters.'); return; }
      r.payment_ref = ref.trim();
    }
    // Hearnify: sent already? The reference approves AND marks it paid; empty approves it now, Paid comes later.
    if (r.app === 'hear') {
      const ref = await WaizUX.prompt({ kicker: 'PAYMENT REFERENCE', title: `Reference of the ${amount} transfer`,
        message: 'Already sent? Paste the reference shown by GCash, Maya, PayPal or the TON wallet and the payout is approved and marked paid. Leave it empty to approve now and press Paid once you have sent it.',
        label: 'Payment reference (optional)', placeholder: 'e.g. 9012 345 678901', maxlength: 120, required: false, confirmText: 'Continue' });
      if (ref === null) return;
      if (ref.trim() && ref.trim().length < 4) { WaizUX.notify('Check the reference', 'error', 'A payment reference has at least 4 characters.'); return; }
      r.payment_ref = ref.trim();
    }
    const approveOnly = (r.app === 'hear' || (r.app === 'pald' && r.withdrawal_id)) && !r.payment_ref;
    WaizUX.run({
      trigger: tr.querySelector('[data-rc-approve]') || tr, scope: tr,
      label: 'Approving', done: 'Payout approved', fail: 'Could not approve the payout',
      subtitle: `${amount} · ${who}`,
      confirm: {
        tone: 'success', icon: 'cash', kicker: 'RELEASE PAYOUT',
        title: `Approve ${amount} for ${who}?`,
        message: approveOnly
          ? 'The user sees the withdrawal as approved. Press Paid with the transfer reference after sending payment.'
          : 'Approving records the payout as sent and closes the request. Mark it approved only after the money has actually left your account.',
        confirmText: approveOnly ? 'Approve' : 'Yes, money was sent',
        facts: [['App', APPS[r.app]?.name || r.app], ['Player', who], ['Amount', amount], ['Peso value', peso(r.php_value)]].concat(r.payment_ref ? [['Reference', r.payment_ref]] : []),
        note: 'Approved payouts cannot be reversed from the dashboard.',
      },
      task: () => settle(r, 'approve', ''),
      after,
    });
  }

  /* Send on TON: one confirmation, no reference to type — the transaction hash becomes the reference when it lands. */
  function tonSend(r) {
    return r.app === 'hear'
      ? hfPost({ request_uuid: r.ref, action: 'ton_send' })
      : post('update_redeem', { tx_id: r.ref, status: 'ton_send', row_key: r.row_key || '' }).then((j) => {
          if (!(j.success ?? j.ok)) throw new Error(j.message || 'The system wallet did not take it.');
          return j;
        });
  }
  async function sendOnTon(tr) {
    const r = dataOf(tr); if (!r) return;
    const amount = money(r.net, r.currency), who = r.user || 'this player', t = DATA.ton || {};
    WaizUX.run({
      trigger: tr.querySelector('[data-rc-ton]') || tr, scope: tr,
      label: 'Sending on TON', done: 'Approved — the system wallet is sending it', fail: 'The system wallet did not take it',
      subtitle: `${amount} · ${who}`,
      confirm: {
        tone: 'success', icon: 'cash', kicker: 'SEND ON TON',
        title: `Approve ${amount} and send it on TON?`,
        message: 'The system TON wallet sends this payout in USDT to the player’s TON address and marks it paid with the transaction hash when the network confirms it. If the network refuses it, the player gets the amount back by itself.',
        confirmText: 'Approve and send',
        facts: [['App', APPS[r.app]?.name || r.app], ['Player', who], ['Amount', amount], ['To', r.account || 'TON address']],
        note: `Automatic limits: ${Number(t.max_usdt || 0)} USDT per payout and ${Number(t.daily_usdt || 0)} USDT a day per app. A bigger one is paid by hand.`,
      },
      task: async () => { const j = await tonSend(r); const d = j?.data || j || {}; return { message: d.message || 'The system wallet is sending it.' }; },
      after,
    });
  }

  /* TON payouts (owner, 2026-11-14: "the admin can choose either the system wallet or a manual wallet — if the system
     wallet has no balance, the admin uses his own"). The bar says who pays, what the system wallet holds, and switches
     between them; the full settings live in Pald Earn → Obsidian Mining → System payout wallet. */
  function paintTon(t) {
    const el = $('rcTon'); if (!el) return;
    if (!t) { el.hidden = true; return; }
    const mine = t.source === 'manual';
    const short = t.usdt != null && t.waiting_usdt != null && Number(t.usdt) < Number(t.waiting_usdt);
    const who = mine ? '<b>My own wallet</b> — nothing is sent automatically: pay each TON payout from your wallet, then record it.'
      : !t.connected ? '<b>System wallet</b> — not connected yet: TON payouts are paid by hand (Approve by hand).'
      : t.mode !== 'live' ? '<b>System wallet</b> — in Test mode: TON payouts are paid by hand until it is LIVE.'
      : '<b>System wallet · LIVE</b> — “Send on TON” and Withdraw now are sent automatically.';
    const bal = t.usdt != null
      ? `<span class="rcx-ton-bal${short ? ' is-short' : ''}">${esc(Number(t.usdt).toFixed(2))} USDT · ${esc(Number(t.ton).toFixed(3))} TON${t.waiting_usdt != null ? ` · waiting ${esc(Number(t.waiting_usdt).toFixed(2))} USDT` : ''}${t.checked_at ? ` · checked ${esc(String(t.checked_at).slice(11, 16))} UTC` : ''}</span>`
      : (t.connected ? '<span class="rcx-ton-bal">Balance not checked yet</span>' : '');
    const obs = Number(t.obs_by_hand || 0)
      ? `<a class="rcx-ton-obs" href="?page=paldearn-mining">${Number(t.obs_by_hand)} Obsidian payout${Number(t.obs_by_hand) === 1 ? '' : 's'} wait for you (GCash · Maya · PayPal · TON) →</a>` : '';
    el.innerHTML = `<div class="rcx-ton-main"><span class="rcx-ton-k">TON PAYOUTS</span><p>${who}</p>${bal}`
      + `${short && !mine ? '<p class="rcx-ton-warn">The system wallet holds less USDT than the payouts waiting — top it up, or switch to your own wallet and pay them by hand.</p>' : ''}${obs}</div>`
      + `<div class="rcx-ton-acts"><button type="button" class="gp-btn${mine ? '' : ' mint-fill'}" data-rc-tonsrc="${mine ? 'system' : 'manual'}">${mine ? 'Use the system wallet' : 'Use my own wallet'}</button><a class="gp-btn" href="?page=paldearn-mining">Wallet settings →</a></div>`;
    el.hidden = false;
    el.querySelector('[data-rc-tonsrc]').onclick = (e) => tonSource(e.currentTarget);
  }
  function tonSource(btn) {
    const to = btn.dataset.rcTonsrc;
    WaizUX.run({
      trigger: btn, label: 'Switching', done: to === 'manual' ? 'TON payouts now come from your own wallet' : 'The system wallet sends TON payouts again', fail: 'Could not switch',
      confirm: {
        tone: to === 'manual' ? 'warning' : 'success', icon: 'cash', kicker: 'WHO PAYS TON PAYOUTS',
        title: to === 'manual' ? 'Pay TON payouts from your own wallet?' : 'Let the system wallet send TON payouts again?',
        message: to === 'manual'
          ? 'Nothing will be sent automatically. New Withdraw now and approved TON payouts wait here; queued ones show “Pay from my wallet”: send the USDT yourself, then paste the transaction. Payouts already on their way still settle on chain.'
          : 'While the system wallet is LIVE, “Send on TON”, Withdraw now and Obsidian payouts are sent automatically again. Keep enough USDT and TON in it.',
        confirmText: to === 'manual' ? 'Use my own wallet' : 'Use the system wallet',
      },
      task: async () => { const j = await post('ton_source', { source: to }); if (!j.success) throw new Error(j.message || 'Could not switch.'); return { message: j.message }; },
      after,
    });
  }
  /* A TON payout the system wallet holds but has NOT sent (queued, or waiting for wallet funds): the operator sends the
     USDT from their own wallet and records the transaction; the system wallet will never send it, the player is paid. */
  async function tonManual(tr) {
    const r = dataOf(tr); if (!r) return;
    const ref = r.app === 'pald' ? String(r.withdrawal_id || '') : String(r.ref);
    let info = null;
    try { info = await post('ton_reveal', { app: r.app, ref }); } catch (_) { info = null; }
    if (!info || !info.success) { WaizUX.notify('Not available', 'error', (info && info.message) || 'The payout could not be read.'); return; }
    const tx = await WaizUX.prompt({ kicker: 'PAY FROM MY WALLET', title: `Send ${info.usdt} USDT on TON from your wallet`,
      message: 'Send exactly this amount of USDT on the TON network to the address below, then paste the transaction link (Tonviewer) or its hash. The system wallet will never send this payout.',
      facts: [['Amount', info.usdt + ' USDT (TON network)'], ['To', info.address], ...(info.memo ? [['Memo', info.memo]] : []), ['Player', r.user || '']],
      label: 'Transaction link or hash', placeholder: 'https://tonviewer.com/transaction/…', maxlength: 200, confirmText: 'Record as paid' });
    if (tx === null || !tx.trim()) return;
    WaizUX.run({ trigger: tr.querySelector('[data-rc-tonmanual]') || tr, scope: tr, label: 'Recording the payment', done: 'Recorded as paid from your wallet', fail: 'Could not record it',
      task: async () => { const j = await post('ton_manual_pay', { app: r.app, ref, tx_hash: tx.trim() }); if (!j.success) throw new Error(j.message || 'Could not record it.'); return { message: j.message }; },
      after });
  }

  async function obsManualPay(tr) {
    const r = dataOf(tr); if (!r) return;
    let info;
    try { info = await obsPost({ action: 'obs_reveal', id: Number(r.obs_id || r.id), reason: 'Paying this Obsidian withdrawal from the Redeem center.' }); }
    catch (e) { WaizUX.notify('Destination unavailable', 'error', e.message || 'The payout destination could not be read.'); return; }
    const ton = String(r.method || '').toUpperCase() === 'TON';
    const ref = await WaizUX.prompt({
      kicker: 'PAY BY HAND', title: `Send ${info.amount || money(r.net, r.currency)} to ${r.user || 'the player'}`,
      message: ton ? 'Send the exact USDT amount on TON to the destination below, then enter its transaction hash or Tonviewer link.' : `Send the amount to the ${r.method} account below, then enter the payment reference.`,
      facts: [['Method', r.method], ['Destination', info.account], ...(info.name ? [['Account name', info.name]] : []), ...(info.memo ? [['Memo', info.memo]] : [])],
      label: ton ? 'Transaction hash or Tonviewer link' : 'Payment reference', placeholder: ton ? 'Tonviewer transaction link or hash' : 'Payment reference',
      maxlength: ton ? 200 : 100, confirmText: 'Record as paid',
    });
    if (ref === null || !ref.trim()) return;
    WaizUX.run({ trigger: tr.querySelector('[data-rc-obsmanual]') || tr, scope: tr, label: 'Recording payment', done: 'Obsidian payout marked paid', fail: 'Could not record payment',
      task: () => obsPost({ action: 'obs_payout', id: Number(r.obs_id || r.id), op: 'manual', tx_hash: ref.trim(), reason: 'Hand payment recorded from the company redeem center.' }), after });
  }

  async function obsConfirmPaid(tr) {
    const r = dataOf(tr); if (!r) return;
    const ref = await WaizUX.prompt({ kicker: 'RECONCILE TON PAYMENT', title: `Transaction for ${r.user || 'this player'}`,
      message: 'Check the TON wallet history first, then enter the transaction hash that proves this payout was sent.',
      label: 'Transaction hash', placeholder: 'TON transaction hash', maxlength: 120, confirmText: 'Record as paid' });
    if (ref === null || !ref.trim()) return;
    WaizUX.run({ trigger: tr.querySelector('[data-rc-obspaid]') || tr, scope: tr, label: 'Reconciling', done: 'Payout marked paid', fail: 'Could not reconcile payout',
      task: () => obsPost({ action: 'obs_payout', id: Number(r.obs_id || r.id), op: 'paid', tx_hash: ref.trim(), reason: 'TON payment reconciled from the company redeem center.' }), after });
  }

  async function markPaid(tr) {
    const r = dataOf(tr); if (!r) return;
    const ref = await WaizUX.prompt({ kicker: 'PAYMENT REFERENCE', title: `Reference of the ${money(r.net, r.currency)} transfer`,
      message: 'Paste the reference shown by GCash, Maya, PayPal or the TON wallet. The user sees it in their withdrawal history, and the receipt says Paid.',
      label: 'Payment reference', placeholder: 'e.g. 9012 345 678901', maxlength: 120, confirmText: 'Mark paid' });
    if (ref === null || !ref.trim()) return;
    if (ref.trim().length < 4) { WaizUX.notify('Check the reference', 'error', 'A payment reference has at least 4 characters.'); return; }
    r.payment_ref = ref.trim();
    quick(tr, 'paid', 'Marking paid', 'Marked as paid');
  }
  function quick(tr, action, label, done) {
    const r = dataOf(tr); if (!r) return;
    WaizUX.run({ trigger: tr.querySelector(`[data-rc-${action}]`) || tr, scope: tr, label, done,
      fail: 'That did not go through', task: () => settle(r, action, ''), after });
  }

  /* ---------------------------------------------------- decline + notes --- */
  let declineTargets = [];
  let scriptsLoaded = false;
  const openModal = (id) => { const m = $(id); m.classList.add('open'); m.setAttribute('aria-hidden', 'false'); document.body.classList.add('modal-open'); };
  const closeModal = (id) => { const m = $(id); m.classList.remove('open'); m.setAttribute('aria-hidden', 'true'); document.body.classList.remove('modal-open'); };

  async function primeScripts() {
    if (scriptsLoaded) return;
    scriptsLoaded = true;
    try {
      const j = await post('get_decline_scripts');
      (j.scripts || []).forEach(s => {
        const o = document.createElement('option');
        o.value = s.script_text || ''; o.textContent = s.title || 'Script';
        $('rcnScript').appendChild(o);
      });
    } catch (_) { /* the operator can still write their own note */ }
  }

  async function askDecline(targets) {
    declineTargets = targets;
    const one = targets.length === 1 ? targets[0] : null;
    $('rcnTitle').textContent = one
      ? `Decline ${money(one.net, one.currency)} for ${one.user || 'this player'}?`
      : `Decline ${targets.length} requests?`;
    $('rcnNote').value = ''; $('rcnScript').value = ''; $('rcnMsg').textContent = '';
    openModal('rcDeclineModal');
    primeScripts();
  }

  $('rcnScript').addEventListener('change', (e) => { if (e.target.value) $('rcnNote').value = e.target.value; });
  $('rcnForm').addEventListener('submit', (e) => {
    e.preventDefault();
    const note = $('rcnNote').value.trim();
    const targets = declineTargets.slice();
    if (!targets.length) return;
    WaizUX.run({
      trigger: $('rcnGo'), scope: $('rcDeclineModal'),
      label: 'Declining', done: targets.length > 1 ? `${targets.length} declined and refunded` : 'Declined and refunded',
      fail: 'Could not decline it',
      task: async () => {
        // Partial failure is reported per row: one unreachable app must not
        // throw away the decisions that did go through.
        let ok = 0; const failed = [];
        for (const r of targets) {
          try { await settle(r, 'decline', note); ok++; }
          catch (err) { failed.push(`${APPS[r.app]?.name || r.app} #${r.ref}: ${err?.message || 'failed'}`); }
        }
        if (!ok) throw new Error(failed[0] || 'Nothing could be declined.');
        return { message: failed.length ? `${ok} declined · ${failed.length} failed (${failed[0]})` : `${ok} declined and refunded.` };
      },
      after: (res) => { closeModal('rcDeclineModal'); return after(res); },
    });
  });

  /* ------------------------------------------------------------- bulk ----- */
  function paintBulk() {
    const n = selected.size;
    $('rcBulk').hidden = n === 0;
    if (!n) { $('rcAll').checked = false; return; }
    let php = 0; selected.forEach(r => { php += Number(r.php_value || 0); });
    $('rcBulkCount').textContent = `${n} selected · ${peso(php)}`;
  }
  function pick(tr, on) {
    const r = dataOf(tr); if (!r) return;
    const key = r.app + '|' + r.ref;
    if (on) selected.set(key, r); else selected.delete(key);
    paintBulk();
  }
  $('rcAll').addEventListener('change', (e) => {
    document.querySelectorAll('#rcBody [data-rc-pick]:not(:disabled)').forEach(cb => { cb.checked = e.target.checked; pick(rowOf(cb), e.target.checked); });
  });
  $('rcBulkClear').addEventListener('click', () => { selected.clear(); document.querySelectorAll('#rcBody [data-rc-pick]').forEach(cb => cb.checked = false); paintBulk(); });
  $('rcBulkNo').addEventListener('click', () => askDecline([...selected.values()]));
  $('rcBulkOk').addEventListener('click', async () => {
    const targets = [...selected.values()];
    if (!targets.length) return;
    // A TON request is sent by the system wallet while it is Live (2026-11-13): no reference to type for it.
    targets.forEach((r) => { r.ton = tonReady(r); });
    // Each Learnify payout is recorded with the reference of its own transfer (2026-10-21).
    for (const r of targets) {
      if (r.ton || r.payment_ref || (r.app !== 'waiz' && r.app !== 'hear' && r.app !== 'pald')) continue;
      const must = r.app === 'waiz' || (r.app === 'pald' && !r.withdrawal_id) || r.status === 'approved' || ['approved','processing'].includes(r.withdrawal_status);
      const ref = await WaizUX.prompt({ kicker: 'PAYMENT REFERENCE', title: `Reference for ${r.user || 'this player'} · ${money(r.net, r.currency)}`,
        message: must ? 'Paste the reference of the transfer you sent to this player.' : 'Already sent? Paste its reference to approve and mark it paid. Leave it empty to approve only.',
        label: must ? 'Payment reference' : 'Payment reference (optional)', maxlength: 120, required: must, confirmText: 'Next' });
      if (ref === null || (must && !ref.trim())) return;
      r.payment_ref = ref.trim();
    }
    let php = 0; targets.forEach(r => { php += Number(r.php_value || 0); });
    WaizUX.run({
      trigger: $('rcBulkOk'), scope: $('rcBulk'),
      label: 'Approving', done: `${targets.length} payouts approved`, fail: 'Some payouts did not go through',
      confirm: {
        tone: 'success', icon: 'cash', kicker: 'RELEASE PAYOUTS',
        title: `Approve ${targets.length} payouts?`,
        message: 'Approve the selected requests. A transfer reference also records the payment for Blue and Hearnify withdrawals.'
          + (targets.some((r) => r.ton) ? ` ${targets.filter((r) => r.ton).length} TON request(s) are sent by the system wallet — no reference needed.` : ''),
        confirmText: 'Approve selected withdrawals',
        facts: [['Requests', String(targets.length)], ['Total', peso(php)]],
        note: 'Approved payouts cannot be reversed from the dashboard.',
      },
      task: async () => {
        let ok = 0; const failed = [];
        for (const r of targets) {
          try { if (r.ton) await tonSend(r); else await settle(r, r.app === 'hear' && r.status === 'approved' ? 'paid' : 'approve', ''); ok++; }
          catch (err) { failed.push(`${APPS[r.app]?.name || r.app} #${r.ref}: ${err?.message || 'failed'}`); }
        }
        if (!ok) throw new Error(failed[0] || 'Nothing could be approved.');
        return { message: failed.length ? `${ok} approved · ${failed.length} failed (${failed[0]})` : `${ok} approved.` };
      },
      after,
    });
  });

  /* ------------------------------------------------------ row detail ----- */
  async function openRow(tr) {
    const r = dataOf(tr); if (!r) return;
    $('rcdKicker').textContent = (APPS[r.app]?.name || r.app).toUpperCase() + ' REQUEST';
    $('rcdTitle').textContent = 'Review request';
    $('rcdBody').innerHTML = '<p class="wz-muted">Loading…</p>';
    paintRowFoot(r);
    openModal('rcRowModal');
    let j;
    try { j = await post('redeem_row', { app: r.app, ref: r.ref }); } catch (_) { j = null; }
    if (!j || !j.success) { $('rcdBody').innerHTML = `<p class="form-message error">${esc(j?.message || 'That request could not be opened.')}</p>`; return; }
    const d = j.row;
    const m = d.member || null;
    const fact = (k, v) => `<dt>${esc(k)}</dt><dd>${v}</dd>`;
    const hist = (d.history || []).length
      ? `<ul class="rcx-hist">${d.history.map(h => `<li><span class="rc-status ${esc(h.status)}">${esc(h.status)}</span><b>${esc(money(h.amount, h.currency))}</b><small>${esc(String(h.at).slice(0, 16))}</small></li>`).join('')}</ul>`
      : '<p class="wz-muted" style="margin:0">No earlier payout in this app.</p>';
    const obsHand = d.app === 'obs' && (String(d.method || '').toUpperCase() !== 'TON' || DATA?.ton?.source !== 'system');
    const approveOnly = d.app === 'hear' || (d.app === 'pald' && d.withdrawal_id) || (d.app === 'obs' && d.status === 'held' && obsHand);
    $('rcdBody').innerHTML = `
      <p class="rcd-ref"><span>Request #${esc(d.ref)}</span><span class="rc-status ${esc(d.withdrawal_status || d.status)}"><i aria-hidden="true"></i>${esc(statusLabel(d.withdrawal_status || d.status))}</span></p>
      <div class="rcd-sum"><img src="${esc(APPS[d.app]?.icon || '')}" alt=""><span><b>${esc(d.user || 'User')}</b><small>${esc(d.app_name)}</small></span><span class="rcd-amt"><b>${esc(money(d.net, d.currency))}</b><small>${d.fee > 0 ? esc(money(d.amount, d.currency)) + ' requested · ' + esc(money(d.fee, d.currency)) + ' fee' : 'Requested amount'}</small></span></div>
      <div class="gp-tabs is-fill" role="tablist" aria-label="Request sections" data-gp-tabs><button type="button" role="tab" aria-selected="true" data-gp-tab="details">Details</button><button type="button" role="tab" aria-selected="false" tabindex="-1" data-gp-tab="history">History</button></div>
      <div class="rcd-pane" data-gp-pane="details">
      <dl class="gp-dl gp-dl-2">
        ${fact('Member', esc(d.user || 'User') + ' <small>#' + Number(d.user_id) + '</small>')}
        ${fact('Telegram id', d.telegram_id ? esc(d.telegram_id) : '<small class="wz-muted">not linked</small>')}
        ${fact(d.amount_estimated ? 'Estimated value' : 'Requested', esc(money(d.amount, d.currency)))}
        ${fact('Fee', d.fee > 0 ? esc(money(d.fee, d.currency)) : '<small class="wz-muted">none</small>')}
        ${fact('Net paid', esc(money(d.net, d.currency)))}
        ${fact('Peso value', esc(peso(d.php_value)))}
        ${d.app === 'obs' ? fact('Obsidian held', `${(Number(d.obs_units || 0) / 1e7).toLocaleString('en-US', { maximumFractionDigits: 7 })} OBS`)
          : d.app === 'promo'
          ? fact('Creator reward', esc(money(d.principal_usd, 'USD')) + ' <small>' + esc(d.provider || 'manual') + '</small>')
          : Number(d.cash_units) > 0 ? fact(esc(d.cash_name || 'Cash') + ' withdrawn', `<b>${Number(d.cash_units).toLocaleString('en-US')} ${esc(d.cash_name || 'cash')}</b> <small>= ${esc(money(d.amount, d.currency))} before the fee · 1,000 = ${esc(peso(60))}</small>`)
          : d.blue_micro != null ? fact('Blue held',Number(d.blue_micro/1e6).toLocaleString('en-US')) : fact('Points spent', Number(d.points || 0).toLocaleString('en-US'))}
        ${fact('Method', `<img class="rc-wallet-mark" src="${esc(markFor(d.method_key).icon)}" alt="${esc(d.method)}" title="${esc(d.method)}"> ${esc(d.method || '—')}`)}
        ${fact('Opened', esc(String(d.at).slice(0, 16)))}
        ${m && m.wallet_text ? fact('Wallet', esc(m.wallet_text)) + fact('Earned', esc(m.earned_text || '')) : ''}
        ${m && !m.wallet_text ? fact('Balance now', Number(m.points || 0).toLocaleString('en-US') + ' pts' + (m.cash_label ? ' · ' + peso(m.cash) + ' ' + esc(m.cash_label) : '')) : ''}
        ${d.payment_ref ? fact('Payment reference', esc(d.payment_ref)) : ''}
      </dl>
      ${d.qr ? `<div class="rcx-qr"><span>Pay to this QR · ${esc(d.account_name || 'Account holder')}</span><a href="${esc(d.qr)}" target="_blank" rel="noopener"><img src="${esc(d.qr)}" alt="The player's payout QR code"></a><a class="wz-inline-link" href="${esc(d.qr)}" target="_blank" rel="noopener" download>Open full size</a></div>` : (() => { const dd = parseDest(d); return `<div class="rcx-dest"><label>Account name<span class="rcx-field"><input type="text" id="rcdName" readonly value="${esc(dd.name)}" placeholder="—"><button type="button" class="rcx-copy" data-copy-field="rcdName" aria-label="Copy the account name">${COPY_ICON}</button></span></label><label>Account number / address<span class="rcx-field"><input type="text" id="rcdAcct" readonly value="${esc(dd.acct)}"><button type="button" class="rcx-copy" data-copy-field="rcdAcct" aria-label="Copy the account number">${COPY_ICON}</button></span></label>${d.memo ? `<label>Memo · send it with the transfer<span class="rcx-field"><input type="text" id="rcdMemo" readonly value="${esc(d.memo)}"><button type="button" class="rcx-copy" data-copy-field="rcdMemo" aria-label="Copy the memo">${COPY_ICON}</button></span></label>` : ''}</div>`; })()}
      ${d.sealed && !d.qr ? `<p class="rcx-warn">${esc(d.dest_error || 'Only a masked copy of this destination can be read on this server.')}</p>` : ''}
      ${d.note ? `<p class="wz-muted" style="margin:10px 0 0"><b>Admin note:</b> ${esc(d.note)}</p>` : ''}
      ${approveOnly ? '<p class="rcd-note">Approval alone does not mark this request as paid.</p>' : ''}
      <p class="rcd-links">${d.telegram_id ? `<a class="gp-link" href="?page=company-users&q=${encodeURIComponent(d.telegram_id)}">Open member →</a>` : ''}
        <a class="gp-link" href="${esc(APPS[d.app]?.href || '#')}">Open ${esc(d.app_name)} queue →</a></p>
      </div>
      <div class="rcd-pane" data-gp-pane="history" hidden><h4 class="rcx-h4">Earlier payouts</h4>${hist}</div>`;

    // Copy the name or the number on their own (the number is the one a wallet app asks for).
    $('rcRowModal')?.querySelectorAll('[data-copy-field]').forEach((b) => b.onclick = async () => {
      const v = String($(b.dataset.copyField)?.value || '').trim();
      if (!v) return;
      if (await copyText(v)) { WaizUX.notify('Copied', 'success', v); b.classList.add('rcx-copied'); setTimeout(() => b.classList.remove('rcx-copied'), 1400); }
      else WaizUX.notify('Could not copy', 'error', 'The browser blocked the clipboard.');
    });

  }

  /* -------------------------------------------------------------- CSV ---- */
  $('rcExport').addEventListener('click', () => WaizUX.run({
    trigger: $('rcExport'), label: 'Building the file', done: 'Export ready', fail: 'Could not build the export',
    task: async () => {
      // The whole filtered set, not just the visible page.
      const j = await post('redeem_queue', { ...state, all: 1, page: 1 });
      if (!j.success) throw new Error(j.message || 'The queue could not be read.');
      const head = ['App', 'Reference', 'Member', 'User id', 'Telegram id', 'Points', 'Gross', 'Fee', 'Net', 'Currency', 'Peso value', 'Method', 'Account name', 'Account', 'Memo', 'Status', 'Created'];
      const cell = (v) => `"${String(v ?? '').replace(/"/g, '""')}"`;
      const lines = [head.map(cell).join(',')];
      (j.rows || []).forEach(r => { const dd = parseDest(r); lines.push([APPS[r.app]?.name || r.app, r.ref, r.user, r.user_id, r.telegram_id || '',
        r.points, r.amount, r.fee, r.net, r.currency, r.php_value, r.method, dd.name, r.qr ? 'QR code (see dashboard)' : dd.acct, r.memo || '', r.status, r.at].map(cell).join(',')); });
      const blob = new Blob(['﻿' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
      const a = document.createElement('a');
      a.href = URL.createObjectURL(blob);
      a.download = `waiz-redeem-${new Date().toISOString().slice(0, 10)}.csv`;
      document.body.appendChild(a); a.click(); a.remove();
      setTimeout(() => URL.revokeObjectURL(a.href), 4000);
      return { message: `${(j.rows || []).length} rows exported.` };
    },
  }));

  /* ----------------------------------------------------------- wiring ---- */
  $('rcBody').addEventListener('click', (e) => {
    const btn = e.target.closest('button'); if (!btn) return;
    const tr = rowOf(btn); if (!tr) return;
    if (btn.dataset.rcCopy) { e.stopPropagation(); const r = dataOf(tr); if (r) copyDest(btn, r); return; }
    if (btn.dataset.rcApprove) approve(tr);
    else if (btn.dataset.rcTon) sendOnTon(tr);
    else if (btn.dataset.rcTonmanual) tonManual(tr);
    else if (btn.dataset.rcObsmanual) obsManualPay(tr);
    else if (btn.dataset.rcObspaid) obsConfirmPaid(tr);
    else if (btn.dataset.rcDecline) { const r = dataOf(tr); if (r) askDecline([r]); }
    else if (btn.dataset.rcPaid) markPaid(tr);
    else if (btn.dataset.rcReview) quick(tr, 'review', 'Opening review', 'Moved to reviewing');
    else if (btn.dataset.rcOpen) openRow(tr);
  });
  $('rcBody').addEventListener('change', (e) => { if (e.target.dataset.rcPick) pick(rowOf(e.target), e.target.checked); });

  /* Row ⋯ menu (2026-11-05). It holds the row's own decision buttons, unchanged: the listener above still
     runs them. This only shows and hides the menu, and closes it once a choice is made. */
  const closeMenus = (except) => document.querySelectorAll('#rcBody .rcx-menu.open').forEach((m) => {
    if (m === except) return;
    m.classList.remove('open', 'up');
    const pop = m.querySelector('.rcx-pop'); if (pop) pop.hidden = true;
    m.querySelector('[data-rcx-menu]')?.setAttribute('aria-expanded', 'false');
  });
  $('rcBody').addEventListener('click', (e) => {
    const toggle = e.target.closest('[data-rcx-menu]');
    if (toggle) {
      const m = toggle.closest('.rcx-menu'), pop = m.querySelector('.rcx-pop'), open = !m.classList.contains('open');
      closeMenus(m);
      m.classList.toggle('open', open); m.classList.remove('up'); pop.hidden = !open;
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (open) {
        const wrap = m.closest('.rc-table-wrap')?.getBoundingClientRect();
        if (wrap && pop.getBoundingClientRect().bottom > wrap.bottom - 4) m.classList.add('up');
        pop.querySelector('button')?.focus();
      }
      return;
    }
    if (e.target.closest('.rcx-pop button')) closeMenus();
  });
  if (!window.__rcxMenuBound) {
    window.__rcxMenuBound = true;
    document.addEventListener('click', (e) => { if (!e.target.closest?.('.rcx-menu')) document.querySelectorAll('#rcBody .rcx-menu.open [data-rcx-menu]').forEach((b) => b.click()); });
    document.addEventListener('keydown', (e) => {
      if (e.key !== 'Escape') return;
      const open = document.querySelector('#rcBody .rcx-menu.open [data-rcx-menu]');
      if (open) { open.click(); open.focus(); }
    });
  }

  /* Review drawer footer: Close, then the row's own decisions. A choice closes the drawer first and presses
     the matching button on the row, so the original prompts, confirmations and requests run exactly once. */
  function paintRowFoot(r) {
    const tr = document.querySelector(`#rcBody tr[data-rc-row="${CSS.escape(r.app)}"][data-rc-ref="${CSS.escape(String(r.ref))}"]`);
    const order = [['rcReview', 'data-rc-review', ''], ['rcDecline', 'data-rc-decline', 'danger'], ['rcPaid', 'data-rc-paid', 'mint-fill'], ['rcApprove', 'data-rc-approve', 'mint-fill'], ['rcTon', 'data-rc-ton', 'mint-fill'], ['rcTonManual', 'data-rc-tonmanual', 'mint-fill'], ['rcObsManual', 'data-rc-obsmanual', 'mint-fill'], ['rcObsPaid', 'data-rc-obspaid', 'mint-fill']];
    const acts = tr ? order.filter(([, attr]) => tr.querySelector(`[${attr}]`)).map(([key, attr, tone]) => [key, attr, tone, tr.querySelector(`[${attr}]`).textContent.trim()]) : [];
    const foot = $('rcdFoot');
    foot.innerHTML = `<span class="gp-note">${acts.length ? 'Existing confirmation steps still apply.' : 'This request has no open decision.'}</span><button type="button" class="gp-btn" data-rcd-close>Close</button>`
      + acts.map(([key, , tone, label]) => `<button type="button" class="gp-btn ${tone}" data-rcd-act="${key}">${esc(label)}</button>`).join('');
    foot.querySelector('[data-rcd-close]').onclick = () => closeModal('rcRowModal');
    foot.querySelectorAll('[data-rcd-act]').forEach((b) => b.onclick = () => {
      const [, attr] = order.find(([key]) => key === b.dataset.rcdAct);
      const row = document.querySelector(`#rcBody tr[data-rc-row="${CSS.escape(r.app)}"][data-rc-ref="${CSS.escape(String(r.ref))}"]`);
      const target = row?.querySelector(`[${attr}]`);
      closeModal('rcRowModal');
      if (target) target.click();
      else WaizUX.notify('This request changed', 'error', 'It is no longer on this page of the queue. Find it again and open it.');
    });
  }

  document.querySelectorAll('[data-rc-status-go]').forEach((b) => b.addEventListener('click', () => {
    const select = $('rcStatus');
    select.value = b.dataset.rcStatusGo;
    select.dispatchEvent(new Event('change'));
  }));

  document.querySelectorAll('[data-rc-app]').forEach(chip => chip.addEventListener('click', () => {
    state.app = chip.dataset.rcApp; state.page = 1; selected.clear();
    document.querySelectorAll('[data-rc-app]').forEach(c => { c.classList.toggle('on', c === chip); c.setAttribute('aria-selected', c === chip ? 'true' : 'false'); });
    load();
  }));
  $('rcPills').addEventListener('click', (e) => {
    const pill = e.target.closest('[data-rc-pill]'); if (!pill) return;
    state.status = state.status === pill.dataset.rcPill ? 'all' : pill.dataset.rcPill;
    $('rcStatus').value = state.status; state.page = 1; load();
  });
  document.querySelectorAll('[data-rc-sort]').forEach(th => th.addEventListener('click', () => {
    const key = th.dataset.rcSort;
    state.dir = state.sort === key ? (state.dir === 'asc' ? 'desc' : 'asc') : (key === 'when' || key === 'amount' ? 'desc' : 'asc');
    state.sort = key; state.page = 1; load();
  }));

  let typing = null;
  const bind = (id, key, event = 'change') => $(id).addEventListener(event, () => {
    state[key] = $(id).value; state.page = 1;
    if (event === 'input') { clearTimeout(typing); typing = setTimeout(load, 280); } else load();
  });
  bind('rcSearch', 'search', 'input');
  bind('rcStatus', 'status');
  bind('rcFrom', 'date_from');
  bind('rcTo', 'date_to');
  bind('rcMethod', 'method');
  bind('rcMin', 'amount_min', 'input');
  bind('rcMax', 'amount_max', 'input');
  $('rcPerPage').addEventListener('change', () => { state.per_page = Number($('rcPerPage').value) || 25; state.page = 1; load(); });
  $('rcPrev').addEventListener('click', () => { if (state.page > 1) { state.page--; load(); } });
  $('rcOffline').addEventListener('click', (e) => { if (e.target.closest('[data-rc-retry]')) load(); });
  $('rcNext').addEventListener('click', () => { state.page++; load(); });
  $('rcClear').addEventListener('click', () => {
    Object.assign(state, { page: 1, app: 'all', status: 'open', method: '', search: '', date_from: '', date_to: '', amount_min: '', amount_max: '', sort: 'when', dir: 'desc' });
    $('rcSearch').value = ''; $('rcStatus').value = 'open'; $('rcFrom').value = ''; $('rcTo').value = '';
    $('rcMethod').value = ''; $('rcMin').value = ''; $('rcMax').value = ''; $('rcPerPage').value = '25';
    state.per_page = 25; selected.clear();
    document.querySelectorAll('[data-rc-app]').forEach((c, i) => { c.classList.toggle('on', i === 0); c.setAttribute('aria-selected', i === 0 ? 'true' : 'false'); });
    load();
  });
  document.querySelectorAll('[data-rcd-close]').forEach(b => b.onclick = () => closeModal('rcRowModal'));
  document.querySelectorAll('[data-rcn-close]').forEach(b => b.onclick = () => closeModal('rcDeclineModal'));

  /* ---------------------------------------------------- receipt switch --- */
  async function paintReceiptPreview() {
    const box = $('rcrPreview');
    if (!box) return;
    box.innerHTML = '<p class="wz-muted">Loading the receipt…</p>';
    let j;
    try { j = await post('preview_redeem_receipt', { app: $('rcrApp').value }); } catch (_) { j = null; }
    if (!j || !j.success) { box.innerHTML = '<p class="wz-muted">The receipt preview is unavailable.</p>'; return; }
    const nl = String.fromCharCode(10);
    const bubble = (label, title, text, on) => `<div class="wz-receipt-side">
      <span class="wz-dm-label">${label}${on ? '' : ' <em class="wz-off">off</em>'}</span>
      <div class="wz-dm-bubble"><b>${esc(title)}</b><p>${esc(text).split(nl).join('<br>')}</p></div></div>`;
    /* An empty group body is not a rendering failure — it is the rule. Say so,
       so nobody "fixes" it by making declines public. */
    const dec = j.copy_declined || { title: '', user: '', group: '' };
    box.innerHTML = `<span class="wz-dm-label">${esc(j.app_name || 'Receipt')}${j.sample ? ' · sample data' : ' · request #' + j.redeem_id}</span>
      <div class="wz-receipt-row">
        ${bubble('Approved · to the player (private)', j.copy.title, j.copy.user, j.user_enabled)}
        ${bubble('Approved · to the group', j.copy.title, j.copy.group, j.group_enabled)}
      </div>
      <div class="wz-receipt-row">
        ${bubble('Declined · to the player (private)', dec.title, dec.user, j.decline_enabled)}
        <div class="wz-receipt-side"><span class="wz-dm-label">Declined · to the group</span>
          <div class="wz-dm-bubble"><b>Nothing is sent</b><p>A decline is private between the player and you. It is never posted to a group, whatever the destination switches say.</p></div></div>
      </div>
      <small class="wz-dm-to">Sent by @${esc(j.bot || 'bot')} — each app's own bot delivers to its own players, and the group copy names the app it came from. The member name is masked in group receipts; the private amount is shown in the player's own currency.</small>`;
  }

  /* Group delivery lives in Groups & channels; this page only carries the
     value through so saving the private switch cannot clear it. */
  let RCR_GROUP_ENABLED = 1;
  document.querySelectorAll('[data-rcr-close]').forEach(b => b.onclick = () => closeModal('rcReceiptModal'));
  $('rcrApp').addEventListener('change', paintReceiptPreview);
  /* Preview: the approved or the declined pair (display only). */
  document.querySelectorAll('[data-rcr-show]').forEach((b) => b.addEventListener('click', () => {
    $('rcrPreview').dataset.show = b.dataset.rcrShow;
    document.querySelectorAll('[data-rcr-show]').forEach((x) => x.setAttribute('aria-pressed', x === b ? 'true' : 'false'));
  }));
  /* Receipt channels per app (2026-10-22): every chat a configured bot can post in, ticked per app. */
  function paintReceiptApps(dests, targets) {
    const box = $('rcrApps');
    if (!dests.length) { box.innerHTML = '<p class="wz-muted">No verified group or channel yet. Add the bot as an admin of your channel, then check it in Groups &amp; channels.</p>'; return; }
    box.innerHTML = Object.entries(APPS).map(([key, app]) => {
      const on = new Set((targets[key] || []).map((t) => t.bot + '|' + t.chat));
      return `<fieldset class="rcr-app"><legend><img src="${esc(app.icon)}" alt=""> ${esc(app.name)}</legend>${dests.map((d) => `<label class="rcr-dest"><input type="checkbox" data-rcr-app="${esc(key)}" data-bot="${esc(d.bot)}" data-chat="${Number(d.chat)}"${on.has(d.bot + '|' + d.chat) ? ' checked' : ''}><span>${esc(d.title || d.username || String(d.chat))}<small>${esc(d.username ? '@' + d.username + ' · ' : '')}${esc(d.bot_label)}</small></span></label>`).join('')}</fieldset>`;
    }).join('');
  }
  $('rcReceiptBtn').onclick = async () => {
    const msg = $('rcrMsg');
    msg.textContent = ''; msg.className = 'form-message';
    try {
      const j = await post('get_redeem_receipt_settings');
      if (j.success && j.settings) {
        RCR_GROUP_ENABLED = j.settings.group_enabled ? 1 : 0;
        $('rcrUser').checked = !!j.settings.user_enabled;
        $('rcrDecline').checked = !!j.settings.decline_enabled;
        paintReceiptApps(j.destinations || [], j.settings.app_targets || {});
        // Where receipts go right now, and how the last ones went (2026-10-23).
        const live = j.live || {}, appName = { waiz: 'Learnify', hear: 'Hearnify', pald: 'Pald Earn', trace: 'Tracearn', promo: 'Promoters' };
        $('rcrLive').innerHTML = `<h4 class="rcx-h4">Receiving receipts now</h4>${(live.channels || []).length
            ? `<div class="rcr-live-list">${live.channels.map(c => `<span class="rcr-live-ch"><b>${esc(c.title || String(c.chat_id))}</b> <small>@${esc(c.bot)}</small><button type="button" class="rc-act" data-rcr-test data-bot="${esc(c.bot)}" data-chat="${esc(String(c.chat_id))}" title="Post a sample receipt here now">Send test</button></span>`).join('')}</div>`
            : '<p class="wz-muted" style="margin:0 0 8px">No channel has <b>Payout receipts</b> switched on — switch it on for your channel in its bot\'s Groups &amp; channels.</p>'}
          <h4 class="rcx-h4">Last public receipts</h4>${(live.recent || []).length ? `<div class="table-wrap"><table><thead><tr><th>App</th><th>Request</th><th>Channel</th><th>Result</th></tr></thead><tbody>${live.recent.map(r =>
            `<tr><td>${esc(appName[r.app] || r.app)}</td><td>#${esc(r.redeem_id)} · ${esc(String(r.kind).replace('group_', ''))}</td><td>${esc(r.title || '')} <small>@${esc(r.bot)}</small></td><td>${r.status === 'sent' ? '✓ sent' : `${esc(r.status)} · ${esc(r.detail || '')}`}</td></tr>`).join('')}</tbody></table></div>`
            : '<p class="wz-muted" style="margin:0 0 8px">None yet.</p>'}`;
        document.querySelectorAll('#rcrLive [data-rcr-test]').forEach((b) => b.onclick = () => WaizUX.run({
          trigger: b, label: 'Sending', done: 'Test receipt posted', fail: 'The test receipt was not posted',
          task: async () => { const r = await jsonPost('api/destinations.php', { operation: 'test_receipt', bot: b.dataset.bot, chat_id: b.dataset.chat });
            if (!(r?.success ?? r?.ok)) throw new Error(r?.message || 'Telegram did not accept it.'); return { message: r.message }; },
        }));
      }
    } catch (_) { /* the switches still open, just unprimed */ }
    openModal('rcReceiptModal');
    paintReceiptPreview();
  };
  $('rcrSave').onclick = () => WaizUX.run({
    trigger: $('rcrSave'), scope: $('rcReceiptModal'),
    label: 'Saving', done: 'Receipt settings saved', fail: 'Could not save that',
    task: async () => {
      const picked = {};
      document.querySelectorAll('#rcrApps input[data-rcr-app]:checked').forEach((b) => {
        (picked[b.dataset.rcrApp] = picked[b.dataset.rcrApp] || []).push({ bot: b.dataset.bot, chat: Number(b.dataset.chat) });
      });
      const ch = await post('save_redeem_receipt_app_targets', { targets: JSON.stringify(picked) });
      if (!ch.success) throw new Error(ch.message || 'Save failed.');
      const j = await post('save_redeem_receipt_toggles', {
        user_enabled: $('rcrUser').checked ? 1 : 0,
        decline_enabled: $('rcrDecline').checked ? 1 : 0,
        group_enabled: RCR_GROUP_ENABLED,
      });
      if (!j.success) throw new Error(j.message || 'Save failed.');
      return j;
    },
    after: () => closeModal('rcReceiptModal'),
  });

  // The first page already travelled with the document; the queue is usable
  // before a single request leaves the browser.
  paint(BOOT);
  if (!BOOT.success) load();
})();
</script>
