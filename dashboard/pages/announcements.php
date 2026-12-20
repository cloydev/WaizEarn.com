<?php
/**
 * Announcements — Overview · Scheduled · Groups & channels · In-app content.
 *
 * Rebuilt 2026-09-22 in the Commands design language. Scheduled and Groups &
 * channels mount the shared components (tg-schedules / tg-destinations, with
 * the tg-composer for edits) that Telegram posts also uses, so both screens
 * behave the same. The old multi-app campaign, destination and schedule
 * modals were unreachable or duplicated and are gone.
 */
require_once dirname(__DIR__) . '/services/AnnouncementManagementService.php';
$section = ['announcements' => 'overview', 'announcement-destinations' => 'destinations', 'announcement-schedules' => 'schedules', 'announcement-content' => 'content'][$route] ?? 'overview';
$ann = ['popup' => [], 'destinations' => [], 'schedules' => [], 'scheduler' => [], 'bots' => []];
try { $ann = AnnouncementManagementService::snapshot($section); } catch (Throwable $e) { error_log('Announcement page: ' . $e->getMessage()); }
$annRootPath = rtrim((string) preg_replace('#/dashboard/.*$#', '', str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/dashboard/index.php'))), '/');
$shareCustom = 0;
try {
    require_once dirname(__DIR__, 2) . '/shared/share-previews.php';
    foreach (waizSharePreviews() as $row) if (is_array($row) && !empty($row['enabled'])) $shareCustom++;
} catch (Throwable $e) {}
require dirname(__DIR__) . '/partials/announcement-tabs.php';
?>
<div class="cm-page" id="annPage" data-section="<?= dashEscape($section) ?>">
<?php if ($section === 'overview'): ?>
  <div class="cm-kpis" id="annKpis"></div>
  <div class="cm-health" id="annHealth"></div>
  <div class="cm-tiles" id="annTiles"></div>
  <section class="cm-panel"><div class="cm-panel-h" data-i="users"><b>Reach by bot</b><small>people each bot can message privately</small></div>
    <div class="cm-panel-b"><div class="cm-lis" id="annReach"><div class="cm-skel"><i></i><i></i></div></div></div></section>
<?php elseif ($section === 'schedules'): ?>
  <div id="annSchedules"></div>
<?php elseif ($section === 'destinations'): ?>
  <div id="annDestinations"></div>
<?php else: ?>
  <div class="cm-tiles" id="annContent"></div>
<?php endif ?>
</div>

<?php if ($section === 'schedules' || $section === 'overview'): require dirname(__DIR__) . '/partials/tg-composer.php'; endif; ?>
<?php if ($section === 'schedules'): require dirname(__DIR__) . '/partials/tg-schedules.php'; endif; ?>
<?php if ($section === 'schedules'): require dirname(__DIR__) . '/partials/tg-post-actions.php'; endif; ?>
<?php if ($section === 'destinations'): require dirname(__DIR__) . '/partials/tg-destinations.php'; endif; ?>
<?php if ($section === 'destinations'): require dirname(__DIR__) . '/partials/tg-group-tools.php'; endif; ?>

<script>
(() => {
  const CSRF = <?= json_encode(dashCsrfToken()) ?>;
  const ROOT = <?= json_encode($annRootPath) ?>;
  const SECTION = <?= json_encode($section) ?>;
  const DATA = <?= json_encode(['popup' => ['enabled' => !empty($ann['popup']['enabled']), 'title' => (string) ($ann['popup']['title'] ?? '')], 'destinations' => $ann['destinations'] ?? [], 'schedules' => $ann['schedules'] ?? [], 'scheduler' => $ann['scheduler'] ?? [], 'share_custom' => $shareCustom], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
  const { esc, ico, nf } = CM;
  const $ = (s) => document.querySelector(s);
  document.querySelectorAll('#annPage [data-i]').forEach((el) => el.insertAdjacentHTML('afterbegin', ico(el.dataset.i)));
  const tile = (href, icon, title, sub, pill, cls = '') => `<a class="cm-tile" href="${href}">${ico(icon)}<span><b>${esc(title)}</b><small>${esc(sub)}</small></span><em class="${cls}">${esc(pill)}</em></a>`;

  if (SECTION === 'overview') {
    const ready = DATA.destinations.filter((d) => Number(d.active) === 1 && Number(d.can_post) === 1).length;
    const pending = DATA.schedules.filter((r) => ['scheduled', 'sending', 'draft'].includes(String(r.status))).length;
    const failed = DATA.schedules.filter((r) => r.status === 'failed').length;
    const sent = DATA.schedules.filter((r) => r.status === 'sent').length;
    const h = DATA.scheduler || {};
    const kpis = (reach) => {
      $('#annKpis').innerHTML = [
        ['users', reach === null ? '…' : nf(reach), 'reachable people', reach ? 'ok' : ''], ['channel', ready, 'verified destinations', ready ? 'ok' : 'warn'],
        ['calendar', pending, 'pending posts', ''], ['alert', failed, 'failed posts', failed ? 'bad' : 'ok'],
        ['palette', DATA.popup.enabled ? 'Live' : 'Off', 'in-app popup', DATA.popup.enabled ? 'ok' : ''],
      ].map(([i, n, l, c]) => `<div class="cm-kpi ${c}">${ico(i)}<span><b>${esc(String(n))}</b><small>${esc(l)}</small></span></div>`).join('');
    };
    kpis(null);
    $('#annHealth').innerHTML = `<i class="cm-dot ${h.healthy ? 'ok' : 'warn'}"></i><span><b>Scheduler ${h.healthy ? 'online' : 'not checked in recently'}</b><small>${esc(h.message || (h.last_finished_at ? 'Last pass ' + CM.ago(h.last_finished_at) : 'No pass recorded yet'))}</small></span><button type="button" class="cm-btn ghost" id="annRun">${ico('bolt')}<span>Run now</span></button><button type="button" class="cm-btn primary" id="annNew">${ico('plus')}<span>New post</span></button>`;
    $('#annRun').onclick = (e) => CM.run({ trigger: e.currentTarget, label: 'Running', done: 'Scheduler pass done', fail: 'Scheduler failed', task: () => { const fd = new FormData(); fd.append('action', 'scheduler_run'); fd.append('csrf_token', CSRF); return CM.must(<?= json_encode(dashApiUrl('announcements.php')) ?>, fd, { timeout: 60000 }); } });
    $('#annNew').onclick = () => window.TGC && TGC.open();
    document.addEventListener('tgc:saved', () => CM.toast('success', 'Post saved', 'See it under Scheduled.'));
    $('#annTiles').innerHTML = [
      tile('?page=announcement-broadcasts', 'megaphone', 'Bot Broadcast', 'Private messages from a bot', 'Compose'),
      tile('?page=announcement-email', 'msg', 'Email', 'One email to every user with an address', 'Write'),
      tile('?page=telegram-announcements', 'send', 'Telegram posts', 'Groups & channels · now or later', sent + ' published'),
      tile('?page=announcement-schedules', 'calendar', 'Scheduled', 'Edit, cancel, repeat weekly', failed ? pending + ' · ' + failed + ' failed' : pending + ' pending', failed ? 'bad' : ''),
      tile('?page=announcement-destinations', 'channel', 'Groups & channels', 'Verify, moderate, receipts', ready + ' ready', ready ? 'ok' : 'warn'),
      tile('?page=announcement-share', 'share', 'Share previews', 'The card members share · people only', DATA.share_custom + ' custom'),
      tile('?page=announcement-popup', 'palette', 'Popup canvas', 'In-app popup designer', DATA.popup.enabled ? 'Live' : 'Off', DATA.popup.enabled ? 'ok' : ''),
      tile('?page=announcement-content', 'cube', 'In-app content', 'Notifications, home art, inbox', 'Open'),
    ].join('');
    CM.must(<?= json_encode(dashApiUrl('broadcasts.php')) ?>, { operation: 'overview', csrf_token: CSRF }, { timeout: 30000 }).then((j) => {
      const bots = j.bots || [];
      kpis(bots.reduce((n, b) => n + (b.ready ? b.eligible : 0), 0));
      $('#annReach').innerHTML = bots.map((b) => `<div class="cm-li">${CM.logo(b.slug, b.label)}<div class="cm-li-main"><b>${esc(b.label)} <small style="display:inline;color:var(--muted)">@${esc(b.username)}</small></b><small><span>${ico('check')}${nf(b.active)} started the bot</span>${b.app_users ? `<span>${ico('users')}+ linked accounts</span>` : ''}${b.inactive ? `<span>${ico('eyeoff')}${nf(b.inactive)} unreachable</span>` : ''}</small></div><div class="cm-li-acts"><span class="cm-pill ${b.ready ? 'ok' : 'warn'}">${b.ready ? nf(b.eligible) + ' reachable' : 'no token'}</span></div></div>`).join('');
      CM.bindLogos($('#annReach'));
    }).catch((e) => { $('#annReach').innerHTML = `<div class="cm-alert bad">${ico('alert')}<span>${esc(e.message)}</span></div>`; kpis(0); });
  } else if (SECTION === 'schedules') {
    TGS.mount($('#annSchedules'), { filter: 'pending' });
  } else if (SECTION === 'destinations') {
    TGD.mount($('#annDestinations'));
  } else {
    $('#annContent').innerHTML = [
      tile('?page=announcement-popup', 'palette', 'Popup canvas', 'Learnify and Hearnify · mobile and desktop', DATA.popup.enabled ? 'Live' : 'Off', DATA.popup.enabled ? 'ok' : ''),
      tile('?page=waizearn-notifications', 'bell', 'Notification posts', 'Learnify bell & inbox cards', 'Manage'),
      tile('?page=waizearn-object-designer', 'cube', 'Home object designer', 'Learnify home artwork', 'Open'),
      tile('?page=hearnify-announcements', 'msg', 'Hearnify inbox', 'In-app announcements feed', 'Manage'),
      tile('?page=announcement-share', 'share', 'Share previews', 'The card members share', DATA.share_custom + ' custom'),
    ].join('');
  }
})();
</script>
