<?php
/**
 * Scheduled Telegram posts — one list component (window.TGS.mount(el)), used
 * by the Scheduled tab and by Telegram posts › Scheduled. Edits open the
 * shared composer (tg-composer.php). Backend: api/announcements.php.
 */
if (!defined('WAIZ_TGS_LOADED')):
define('WAIZ_TGS_LOADED', true);
$tgsRoot = rtrim((string) preg_replace('#/dashboard/.*$#', '', str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/dashboard/index.php'))), '/');
?>
<script>
(() => {
  if (!window.CM) return;
  const CSRF = <?= json_encode(dashCsrfToken()) ?>;
  const API = <?= json_encode(dashApiUrl('announcements.php')) ?>;
  const { esc, ico, nf } = CM;
  const WD = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
  const STATUS = { scheduled: ['info', 'calendar', 'Scheduled'], sending: ['info', 'send', 'Sending'], sent: ['ok', 'check', 'Published'], failed: ['bad', 'alert', 'Failed'], draft: ['mute', 'text', 'Draft'], cancelled: ['mute', 'x', 'Cancelled'] };
  const post = (action, fields) => { const fd = new FormData(); fd.append('action', action); fd.append('csrf_token', CSRF); Object.entries(fields).forEach(([k, v]) => fd.append(k, v)); return CM.must(API, fd, { timeout: 60000 }); };
  function mount(host, opts = {}) {
    let DATA = { schedules: [], destinations: [], bots: [], scheduler: {} }, filter = opts.filter || 'pending';
    const botMeta = (slug) => (DATA.bots || []).find((b) => b.slug === slug) || { slug, label: slug, username: slug };
    async function load() {
      try { const r = await fetch(API, { credentials: 'same-origin' }); const j = await r.json(); if (!j || !j.success) throw new Error((j && j.message) || 'Could not load posts.'); DATA = j.data || DATA; }
      catch (e) { host.innerHTML = `<div class="cm-alert bad">${ico('alert')}<span>${esc(e.message)}</span></div>`; return; }
      paint(); opts.onLoad && opts.onLoad(DATA);
    }
    function when(r) {
      return String(r.schedule_type) === 'weekly'
        ? 'Every ' + ((r.weekly_days || []).map((d) => WD[Number(d)]).filter(Boolean).join(', ') || '—') + ' · ' + String(r.schedule_time || '').slice(0, 5)
        : CM.when(r.scheduled_at) || 'now';
    }
    function paint() {
      const all = DATA.schedules || [];
      const groups = { pending: all.filter((r) => ['scheduled', 'sending', 'draft'].includes(String(r.status))), failed: all.filter((r) => r.status === 'failed'), sent: all.filter((r) => r.status === 'sent'), cancelled: all.filter((r) => r.status === 'cancelled'), all };
      const list = groups[filter] || all;
      const h = DATA.scheduler || {};
      host.innerHTML = `<div style="display:grid;gap:12px">
        <div class="cm-health"><i class="cm-dot ${h.healthy ? 'ok' : 'warn'}"></i><span><b>Scheduler ${h.healthy ? 'online' : 'not checked in recently'}</b><small>${esc(h.message || (h.last_finished_at ? 'Last pass ' + CM.ago(h.last_finished_at) : 'No pass recorded yet'))}</small></span>
          <button type="button" class="cm-btn ghost" data-run>${ico('bolt')}<span>Run now</span></button>${opts.newButton !== false ? `<button type="button" class="cm-btn primary" data-new>${ico('plus')}<span>New post</span></button>` : ''}</div>
        <div class="cm-filters">${[['pending', 'Pending'], ['failed', 'Failed'], ['sent', 'Published'], ['cancelled', 'Cancelled'], ['all', 'All']].map(([k, l]) => `<button type="button" class="cm-chip${filter === k ? ' on' : ''}" data-f="${k}">${esc(l)} <em class="cm-count">${groups[k].length}</em></button>`).join('')}</div>
        <div class="cm-lis">${list.length ? list.map(row).join('') : `<p class="cm-empty sm">${ico('calendar')}${filter === 'pending' ? 'Nothing scheduled.' : 'Nothing here.'}</p>`}</div></div>`;
      CM.bindLogos(host);
      host.querySelectorAll('[data-f]').forEach((b) => b.onclick = () => { filter = b.dataset.f; paint(); });
      host.querySelector('[data-new]')?.addEventListener('click', () => window.TGC && TGC.open());
      host.querySelector('[data-run]').onclick = (e) => CM.run({ trigger: e.currentTarget, label: 'Running', done: 'Scheduler pass done', fail: 'Scheduler failed', task: () => post('scheduler_run', {}), after: load });
      host.querySelectorAll('[data-edit]').forEach((b) => b.onclick = () => { const r = all.find((x) => String(x.id) === b.dataset.edit); if (r && window.TGC) TGC.open(r); });
      host.querySelectorAll('[data-reuse]').forEach((b) => b.onclick = () => { const r = all.find((x) => String(x.id) === b.dataset.reuse); if (r && window.TGC) TGC.open({ ...r, id: 0, status: '', scheduled_at: '', schedule_type: 'once' }); });
      // A post that is already out is not finished business: pin, fix the
      // wording, remove it, or copy it into a channel that never got it.
      host.querySelectorAll('[data-manage]').forEach((b) => b.onclick = () => {
        const r = all.find((x) => String(x.id) === b.dataset.manage);
        if (r && window.TGP) TGP.open(r, { destinations: DATA.destinations || [], onChange: load });
      });
      host.querySelectorAll('[data-cancel]').forEach((b) => b.onclick = () => CM.run({ trigger: b, label: 'Cancelling', done: 'Cancelled', fail: 'Not cancelled',
        confirm: { tone: 'warn', icon: 'alert', kicker: 'STOP', title: 'Cancel this post?', message: 'Pending deliveries stop. Anything already published stays in Telegram.', confirmText: 'Cancel post' }, task: () => post('schedule_cancel', { id: b.dataset.cancel }), after: load }));
      host.querySelectorAll('[data-del]').forEach((b) => b.onclick = () => CM.run({ trigger: b, label: 'Deleting', done: 'Deleted', fail: 'Not deleted',
        confirm: { tone: 'danger', icon: 'trash', kicker: 'DELETE', title: 'Delete this post?', message: 'The schedule and its queued deliveries are removed for good.', confirmText: 'Delete' }, task: () => post('schedule_delete', { id: b.dataset.del }), after: load }));
    }
    function row(r) {
      const s = STATUS[String(r.status)] || ['mute', 'info', r.status], b = botMeta(String(r.bot || 'learnify'));
      const weekly = String(r.schedule_type) === 'weekly', live = ['scheduled', 'sending', 'failed', 'draft'].includes(String(r.status));
      return `<div class="cm-li">${CM.logo(b.slug, b.label, 'sm')}
        <div class="cm-li-main"><b>${esc(r.title || 'Post')}</b><small><span>${ico(weekly ? 'repeat' : 'clock')}${esc(when(r))}</span><span>${ico('channel')}${(r.target_ids || []).length}</span>${(r.media_items || []).length ? `<span>${ico('image')}${(r.media_items || []).length}</span>` : ''}${(r.buttons || []).length ? `<span>${ico('grid')}${(r.buttons || []).length}</span>` : ''}${Number(r.attempt_count) ? `<span>${ico('repeat')}${Number(r.attempt_count)} tries</span>` : ''}<span>@${esc(b.username)}</span></small></div>
        <div class="cm-li-acts"><span class="cm-pill ${s[0]}">${ico(s[1])}${esc(s[2])}</span>
          ${live ? `<button type="button" class="cm-ib" data-edit="${Number(r.id)}" title="Edit">${ico('text')}</button><button type="button" class="cm-ib" data-cancel="${Number(r.id)}" title="Cancel">${ico('pause')}</button>`
            : `${String(r.status) === 'sent' ? `<button type="button" class="cm-ib" data-manage="${Number(r.id)}" title="Manage the published post — pin, edit, remove, copy">${ico('key')}</button>` : ''}<button type="button" class="cm-ib" data-reuse="${Number(r.id)}" title="Reuse as a new post">${ico('copy')}</button>`}
          <button type="button" class="cm-ib danger" data-del="${Number(r.id)}" title="Delete">${ico('trash')}</button></div>
        ${r.error_text ? `<span class="cm-li-err">${esc(r.error_text)}</span>` : ''}</div>`;
    }
    if (window.__tgsSaved) document.removeEventListener('tgc:saved', window.__tgsSaved);
    window.__tgsSaved = load;
    document.addEventListener('tgc:saved', load);
    load();
    return { reload: load };
  }
  window.TGS = { mount };
})();
</script>
<?php endif; ?>
