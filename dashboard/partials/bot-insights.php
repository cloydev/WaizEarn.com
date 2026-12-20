<?php
/**
 * Bot Broadcast › Insights — what each bot actually did (2026-09-23).
 *
 * Who pressed Start and when, who blocked it, what was delivered or refused,
 * which auto-reply answered most, which automatic update reached how many.
 * Read-only: opening this changes nothing.
 * Backend: api/bot-insights.php.
 */
?>
<div class="dash-modal cm-modal" id="botStatsModal" aria-hidden="true"><div class="modal-backdrop" data-cm-dismiss></div>
<section class="modal-dialog cm-dialog md" role="dialog" aria-modal="true" aria-labelledby="bsHead" tabindex="-1">
  <header class="cm-top"><div class="cm-top-id"><span>BOT ACTIVITY</span><h3 id="bsHead">Insights</h3></div>
    <button type="button" class="cm-ib" id="bsReload" aria-label="Reload"></button>
    <button type="button" class="cm-ib" data-cm-dismiss aria-label="Close" id="bsX"></button></header>
  <div class="cm-body" id="bsBody"></div>
</section></div>
<script>
(() => {
  if (!window.CM) return;
  const API = <?= json_encode(dashApiUrl('bot-insights.php')) ?>;
  const { esc, ico, nf } = CM;
  const $ = (s, r = document) => r.querySelector(s);
  const qa = (s, r = document) => [...r.querySelectorAll(s)];
  let D = null, bot = '', loaded = false;
  const modal = CM.modal($('#botStatsModal'));
  $('#bsX').innerHTML = ico('x'); $('#bsReload').innerHTML = ico('sync');

  async function load(slug) {
    $('#bsBody').innerHTML = '<div class="cm-skel"><i></i><i></i><i></i></div>';
    try {
      const url = API + (API.includes('?') ? '&' : '?') + 'bot=' + encodeURIComponent(slug || bot || '');
      D = await CM.must(url, {}, { method: 'GET' });
      bot = D.bot; loaded = true; paint();
    } catch (e) { $('#bsBody').innerHTML = `<div class="cm-alert bad">${ico('alert')}<span>${esc(e.message)}</span></div>`; }
  }

  function chart() {
    const rows = D.chart || [];
    const max = Math.max(1, ...rows.map((r) => Math.max(r.joined, r.sent)));
    return `<div class="cm-spark" role="img" aria-label="Daily new subscribers and messages sent">
      ${rows.map((r) => `<span title="${esc(r.date)} · ${r.joined} joined · ${r.left} blocked · ${nf(r.sent)} sent${r.failed ? ' · ' + r.failed + ' failed' : ''}">
        <i class="j" style="height:${Math.round((r.joined / max) * 100)}%"></i><i class="s" style="height:${Math.round((r.sent / max) * 100)}%"></i></span>`).join('')}
    </div><div class="cm-spark-key"><em class="j">${ico('user')}joined</em><em class="s">${ico('send')}delivered</em><em>${esc((rows[0] || {}).date || '')} → today</em></div>`;
  }

  function paint() {
    const s = D.subscribers || {}, m = D.messages || {};
    const kpi = (i, n, l, cls) => `<div class="cm-kpi ${cls || ''}">${ico(i)}<span><b>${esc(String(n))}</b><small>${esc(l)}</small></span></div>`;
    $('#bsBody').innerHTML = `<div class="cm-stack">
      <div class="cm-botpick">${(D.bots || []).map((b) => `<button type="button" data-bot="${esc(b.slug)}" class="${b.slug === bot ? 'on' : ''}" ${b.ready ? '' : 'disabled title="No bot token"'}>${CM.logo(b.slug, b.label, 'sm')}<span><b>${esc(b.label)}</b><small>${b.ready ? '@' + esc(b.username) : 'no token'}</small></span></button>`).join('')}</div>
      <div class="cm-kpis">
        ${kpi('users', nf(D.reach || 0), 'can be messaged privately', '')}
        ${kpi('check', nf(s.active || 0), 'started the bot', 'ok')}
        ${kpi('user', '+' + nf(s.new_7 || 0), 'new this week', s.new_7 ? 'ok' : '')}
        ${kpi('eyeoff', nf(s.blocked || 0), 'blocked or unreachable', s.blocked ? 'warn' : '')}
        ${kpi('send', nf(m.sent_7 || 0), 'delivered this week', '')}
        ${kpi('alert', nf(m.failed_7 || 0), 'refused this week', m.failed_7 ? 'bad' : 'ok')}
      </div>
      <section class="cm-card" style="display:grid;gap:8px">
        <div class="cm-card-h" style="margin:0">${ico('grid')}<b>Last ${Number(D.days)} days</b><small>joined vs delivered</small></div>
        ${chart()}</section>
      <section class="cm-card" style="display:grid;gap:8px">
        <div class="cm-card-h" style="margin:0">${ico('msg')}<b>Auto-replies that answered</b><small>most used first</small></div>
        <div class="cm-lis">${(D.replies || []).length ? D.replies.map((r) => `<div class="cm-li${r.enabled ? '' : ' is-off'}">${ico('msg')}
          <div class="cm-li-main"><b>${esc(r.label)}</b><small>${r.last_text ? `<span>“${esc(r.last_text.slice(0, 60))}”</span>` : ''}${r.last_hit_at ? `<span>${ico('clock')}${esc(CM.ago(r.last_hit_at))}</span>` : ''}</small></div>
          <div class="cm-li-acts"><span class="cm-pill ok">${nf(r.hits)}</span></div></div>`).join('')
          : `<p class="cm-empty sm">${ico('msg')}Nobody has triggered an auto-reply yet.</p>`}</div></section>
      <section class="cm-card" style="display:grid;gap:8px">
        <div class="cm-card-h" style="margin:0">${ico('bolt')}<b>Automatic updates</b><small>what the bot sends by itself</small></div>
        <div class="cm-lis">${(D.auto || []).length ? D.auto.map((r) => `<div class="cm-li${r.enabled ? '' : ' is-off'}">${ico('bell')}
          <div class="cm-li-main"><b>${esc(r.label)}</b><small><span>${ico('calendar')}${esc(r.when || '')}</span>${r.last_fired_at ? `<span>${ico('clock')}${esc(CM.ago(r.last_fired_at))}</span>` : '<span>never sent yet</span>'}</small></div>
          <div class="cm-li-acts">${r.last_count ? `<span class="cm-pill ok">${nf(r.last_count)} reached</span>` : `<span class="cm-pill mute">${r.enabled ? 'waiting' : 'off'}</span>`}</div></div>`).join('')
          : `<p class="cm-empty sm">${ico('bolt')}No automatic updates are on for this bot.</p>`}</div></section>
      ${m.waiting ? `<p class="cm-hint">${ico('clock')}<span>${nf(m.waiting)} message(s) are still queued for this bot. The minute worker sends them; “Keep sending” pushes the next batch now.</span></p>` : ''}
    </div>`;
    CM.bindLogos($('#bsBody'));
    qa('#bsBody [data-bot]').forEach((b) => b.onclick = () => load(b.dataset.bot));
  }

  $('#bsReload').onclick = () => load(bot);
  const card = document.getElementById('botStatsCard');
  if (card) card.onclick = () => { modal.open(); if (!loaded) load(''); else paint(); };
})();
</script>
