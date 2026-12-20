<?php
/**
 * Announcements › Share previews — the card members share, per app.
 *
 * Rebuilt 2026-09-22: compact tiles → one editor modal whose preview is
 * Telegram's own "Share Message" window. The same card is used by the in-app
 * invite share AND by every bot Share button (shared/bot-share.php), and the
 * Recipients setting decides who may receive it: people only by default.
 * Backend: api/share-previews.php + shared/share-previews.php.
 */
@require_once dirname(__DIR__, 2) . '/learnify/protected/config.local.php';
@require_once dirname(__DIR__, 2) . '/learnify/bot_functions.php';
require_once dirname(__DIR__, 2) . '/shared/share-previews.php';
$spApps = waizSharePreviewApps();
$spMirrored = waizSharePreviewsMirror(waizSharePreviews());
$spGd = function_exists('imagejpeg');
$spRoot = rtrim((string) preg_replace('#/dashboard/.*$#', '', str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/dashboard/index.php'))), '/');
$spWhere = [
    'learnify' => ['Learnify › Invite friends › Share', 'Bot Share buttons (@learnifyapp_bot)'],
    'hearnify' => ['Hearnify › Invite friends', 'Bot Share buttons (@hearnify_bot)'],
    'paldearn' => ['PaldEarn › Invite › Share', 'Bot Share buttons (@paldearn_bot)'],
    'tracearn' => ['Tracearn › Invite › Share', 'Bot Share buttons (@tracearn_bot)'],
    'company'  => ['Bot Share buttons (@waizearn_bot)'],
];
$spData = [];
foreach ($spApps as $slug => $meta) {
    $pv = waizSharePreviewFor($slug);
    $label = (string) $meta['label'];
    $spData[$slug] = [
        'slug' => $slug, 'label' => $label, 'bot' => (string) $meta['bot'],
        'ready' => function_exists('waizBotToken') && waizBotToken($slug) !== '',
        'preview' => $pv, 'defaults' => waizShareDefaults($label),
        'image' => $pv['image'] !== '' ? $spRoot . $pv['image'] : '',
        'card' => $spRoot . waizShareLogoCard($slug) . (is_file($spCard = dirname(__DIR__, 2) . waizShareLogoCard($slug)) ? '?v=' . filemtime($spCard) : ''),
        'target' => waizShareBotUrl($slug, 'CODE'),
        'target_plain' => waizShareBotUrl($slug),
        'where' => $spWhere[$slug] ?? ['Bot Share buttons (@' . $meta['bot'] . ')'],
    ];
}
require dirname(__DIR__) . '/partials/announcement-tabs.php';
?>
<div class="cm-page" id="spPage">
  <div class="cm-kpis" id="spKpis"></div>
  <?php if (!$spMirrored): ?><div class="cm-alert warn"><svg class="cm-i" viewBox="0 0 24 24"><path d="M12 3.8 21.5 20h-19z"/><path d="M12 10v4M12 17h.01"/></svg><span><b>protected/share-previews.json</b> cannot be written, so Hearnify, PaldEarn and Tracearn cannot read these designs. Make protected/ writable by PHP.</span></div><?php endif ?>
  <?php if (!$spGd): ?><div class="cm-alert warn"><svg class="cm-i" viewBox="0 0 24 24"><path d="M12 3.8 21.5 20h-19z"/><path d="M12 10v4M12 17h.01"/></svg><span>No GD on this server: upload <b>JPG</b> images (Telegram shares photos only as JPEG).</span></div><?php endif ?>
  <p class="cm-intro" id="spIntro"></p>
  <div class="cm-sp-tiles" id="spTiles"></div>
</div>

<div class="dash-modal cm-modal" id="spModal" aria-hidden="true"><div class="modal-backdrop" data-cm-dismiss></div>
<section class="modal-dialog cm-dialog" role="dialog" aria-modal="true" aria-labelledby="spHead" tabindex="-1">
  <header class="cm-top">
    <span id="spLogo"></span>
    <div class="cm-top-id"><span id="spKicker">SHARE CARD</span><h3 id="spHead">Share preview</h3></div>
    <button type="button" class="cm-ib" data-cm-dismiss aria-label="Close"></button>
  </header>
  <div class="cm-body"><div class="cm-edit">
    <form class="cm-form" id="spForm" autocomplete="off" novalidate>
      <div class="cm-f-top">
        <label class="cm-f"><span data-i="share">Design</span><div class="cm-name" style="padding:0 10px;height:34px"><small id="spState" style="color:var(--muted);font-size:12px">—</small></div></label>
        <label class="cm-switch" title="Off: the built-in card is shared"><input type="checkbox" name="enabled"><i></i><span id="spOnLbl">On</span></label>
      </div>
      <label class="cm-f"><span data-i="text">Headline <em data-c="title"></em></span><input name="title" maxlength="120"></label>
      <label class="cm-f"><span data-i="msg">Message <em data-c="total"></em></span><textarea name="description" rows="5" maxlength="800"></textarea></label>
      <div class="cm-tokens"><button type="button" class="cm-chip" data-wrap="*" title="Bold"><b>B</b> bold</button><button type="button" class="cm-chip" data-wrap="_" title="Italic"><i>I</i> italic</button></div>

      <div class="cm-sec"><span data-i="image">Image</span><em>1200×630 · JPG, PNG or WebP ≤5 MB</em></div>
      <div class="cm-media" id="spMedia"></div>
      <input type="file" name="image" id="spFile" accept="image/png,image/jpeg,image/webp" hidden>

      <div class="cm-row2">
        <label class="cm-f"><span data-i="rocket">Button text</span><input name="button_text" maxlength="40"></label>
        <div class="cm-f"><span data-i="layers">Text position</span><div id="spPos"></div></div>
      </div>
      <div class="cm-f"><span data-i="users">Recipients</span><div id="spAud"></div>
        <small class="cm-hint" style="margin-top:6px" id="spAudNote"></small></div>
      <label class="cm-switch" style="margin-top:2px"><input type="checkbox" name="copy_button"><i></i><span>Add a “Copy invite link” button</span></label>
      <label class="cm-f"><span data-i="link">Older Telegram apps <em>shared as text + link</em></span><input name="share_text" maxlength="300"></label>
    </form>
    <aside class="cm-side">
      <div class="cm-sharebox" id="spPreview"></div>
      <div class="cm-kv" style="margin-top:10px">
        <div><small>Button opens</small><b id="spTarget" style="font-size:11px;font-family:ui-monospace,Consolas,monospace"></b></div>
        <div><small>Shared from</small><b id="spWhere" style="font-size:11.5px"></b></div>
      </div>
    </aside>
  </div></div>
  <footer class="cm-foot">
    <span class="cm-msg" id="spMsg" role="status"></span>
    <button type="button" class="cm-btn ghost" id="spCheck" title="Can Telegram load the image?"></button>
    <button type="button" class="cm-btn ghost" id="spTest" title="Send the saved card to a Telegram user ID"></button>
    <button type="button" class="cm-btn primary" id="spSave"></button>
  </footer>
</section></div>

<script>
(() => {
  const CSRF = <?= json_encode(dashCsrfToken()) ?>;
  const API = <?= json_encode(dashApiUrl('share-previews.php')) ?>;
  const APPS = <?= json_encode($spData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>;
  const { esc, ico } = CM;
  const $ = (s, r = document) => r.querySelector(s);
  const fmt = (s) => esc(s).replace(/\*(?=\S)([^*\n<>]+?)(?<=\S)\*/gu, '<b>$1</b>').replace(/(?<![\p{L}\p{N}_])_(?=\S)([^_\n<>]+?)(?<=\S)_(?![\p{L}\p{N}_])/gu, '<i>$1</i>');
  const plain = (s) => String(s).replace(/\*(?=\S)([^*\n]+?)(?<=\S)\*/gu, '$1').replace(/(?<![\p{L}\p{N}_])_(?=\S)([^_\n]+?)(?<=\S)_(?![\p{L}\p{N}_])/gu, '$1');
  document.querySelectorAll('#spModal [data-i]').forEach((el) => el.insertAdjacentHTML('afterbegin', ico(el.dataset.i)));
  $('#spModal [data-cm-dismiss].cm-ib').innerHTML = ico('x');
  $('#spCheck').innerHTML = ico('image') + '<span>Check image</span>';
  $('#spTest').innerHTML = ico('send') + '<span>Test</span>';
  $('#spSave').innerHTML = ico('check') + '<span>Save</span>';

  /* ---------- page ---------- */
  function effective(a) {
    const p = a.preview, on = !!p.enabled;
    return { on, title: (on && p.title) || a.defaults.title, body: (on && p.description) || a.defaults.body, button: (on && p.button_text) || a.defaults.button, image: (on && a.image) || a.card, people: p.audience !== 'everyone' };
  }
  function paintPage() {
    const list = Object.values(APPS);
    const live = list.filter((a) => a.preview.enabled && a.preview.saved).length;
    const custom = list.filter((a) => a.image).length;
    const people = list.filter((a) => a.preview.audience !== 'everyone').length;
    $('#spKpis').innerHTML = [
      ['share', list.length, 'apps with a share card', ''],
      ['check', live, 'custom designs live', live ? 'ok' : ''],
      ['image', custom, 'custom images', ''],
      ['users', people + '/' + list.length, 'people-only sharing', people === list.length ? 'ok' : 'warn'],
    ].map(([i, n, l, c]) => `<div class="cm-kpi ${c}">${ico(i)}<span><b>${esc(String(n))}</b><small>${esc(l)}</small></span></div>`).join('');
    $('#spIntro').innerHTML = `${ico('info')}<span>This card is what members share — from each app’s invite screen <b>and</b> from every bot Share button. Telegram shows it in its own Share window; the button keeps the member’s referral.</span>`;
    $('#spTiles').innerHTML = list.map((a) => {
      const e = effective(a);
      return `<button type="button" class="cm-sp" data-slug="${esc(a.slug)}">
        <span class="cm-sp-img"><img src="${esc(e.image)}" alt="" loading="lazy"><span class="cm-pill ${e.on && a.preview.saved ? 'ok' : 'mute'}">${e.on && a.preview.saved ? 'CUSTOM' : 'BUILT-IN'}</span></span>
        <span class="cm-sp-b"><span style="display:flex;align-items:center;gap:8px;min-width:0">${CM.logo(a.slug, a.label, 'sm')}<span style="min-width:0"><b style="display:block">${esc(a.label)}</b><small style="display:block">@${esc(a.bot)}</small></span></span>
          <small>${esc(plain(e.title))}</small>
          <span style="display:flex;gap:5px;flex-wrap:wrap"><span class="cm-pill ${e.people ? 'ok' : 'warn'}">${ico('users')}${e.people ? 'People only' : 'Everyone'}</span>${a.ready ? '' : `<span class="cm-pill warn">${ico('key')}No token</span>`}${a.preview.copy_button ? `<span class="cm-pill info">${ico('copy')}Copy link</span>` : ''}</span></span>
      </button>`;
    }).join('');
    CM.bindLogos($('#spTiles'));
    document.querySelectorAll('.cm-sp').forEach((b) => b.onclick = () => open(b.dataset.slug));
  }

  /* ---------- editor ---------- */
  const form = $('#spForm'), f = (n) => form.elements[n];
  let A = null, upload = '', removing = false, pos, aud;
  const modal = CM.modal($('#spModal'), { onSave: () => save() });
  function open(slug) {
    A = APPS[slug]; if (!A) return;
    const p = A.preview;
    upload = ''; removing = false; f('image').value = '';
    $('#spLogo').innerHTML = CM.logo(A.slug, A.label); CM.bindLogos($('#spLogo'));
    $('#spHead').textContent = A.label + ' share card';
    $('#spKicker').textContent = '@' + A.bot;
    f('enabled').checked = !!p.enabled;
    f('title').value = p.title; f('title').placeholder = A.defaults.title;
    f('description').value = p.description; f('description').placeholder = A.defaults.body;
    f('button_text').value = p.button_text; f('button_text').placeholder = A.defaults.button;
    f('copy_button').checked = !!p.copy_button;
    f('share_text').value = p.share_text; f('share_text').placeholder = 'The headline and message';
    pos = CM.seg($('#spPos'), [['above', 'Above image', 'up'], ['below', 'Below image', 'down']], p.caption_above ? 'above' : 'below', dirty);
    aud = CM.seg($('#spAud'), [['people', 'People only', 'user'], ['everyone', 'People, groups & channels', 'users']], p.audience === 'everyone' ? 'everyone' : 'people', () => { dirty(); note(); });
    $('#spTarget').textContent = A.target;
    $('#spWhere').textContent = A.where.join(' · ');
    paintMedia(); note(); paint(); CM.status($('#spMsg'), '', '');
    modal.dirty = false; modal.open();
  }
  function note() { $('#spAudNote').innerHTML = ico('info') + (aud.get() === 'everyone' ? '<span>Members may also send it to groups and channels. Bots never.</span>' : '<span>Telegram only offers people — no groups, channels or bots.</span>'); }
  function dirty() { modal.dirty = true; paint(); }
  function currentImage() { return upload || (!removing && A.image) || A.card; }
  function paintMedia() {
    const custom = upload || (!removing && A.image);
    $('#spMedia').innerHTML = `<div class="cm-thumb"><span class="cm-thumb-v" style="width:96px"><img src="${esc(currentImage())}" alt="" style="width:96px;height:50px"></span>
      <span class="cm-thumb-id"><b>${custom ? (upload ? 'New image — save to keep it' : 'Your image') : 'App logo card'}</b><small>${custom ? '' : 'Used until you upload one'}</small></span>
      <button type="button" class="cm-ib" data-pick title="${custom ? 'Replace' : 'Upload'}">${ico('upload')}</button>
      ${custom ? `<button type="button" class="cm-ib danger" data-rm title="Remove">${ico('trash')}</button>` : ''}</div>`;
    $('#spMedia [data-pick]').onclick = () => $('#spFile').click();
    const rm = $('#spMedia [data-rm]');
    if (rm) rm.onclick = () => { if (upload) { URL.revokeObjectURL(upload); upload = ''; f('image').value = ''; } else removing = true; paintMedia(); dirty(); };
  }
  $('#spFile').addEventListener('change', () => {
    const file = f('image').files[0];
    if (!file) return;
    if (!/^image\/(jpeg|png|webp)$/i.test(file.type)) { CM.status($('#spMsg'), 'error', 'Use a JPG, PNG or WebP image.'); f('image').value = ''; return; }
    if (file.size > 5 * 1048576) { CM.status($('#spMsg'), 'error', 'Images can be up to 5 MB.'); f('image').value = ''; return; }
    if (upload) URL.revokeObjectURL(upload);
    upload = URL.createObjectURL(file); removing = false; paintMedia(); dirty();
  });
  document.querySelectorAll('[data-wrap]').forEach((b) => b.onclick = () => {
    const el = f('description'), m = b.dataset.wrap, s = el.selectionStart ?? el.value.length, e = el.selectionEnd ?? s;
    const pick = el.value.slice(s, e) || 'text';
    el.value = el.value.slice(0, s) + m + pick + m + el.value.slice(e);
    el.focus(); el.selectionStart = s + 1; el.selectionEnd = s + 1 + pick.length; dirty();
  });
  form.addEventListener('input', () => dirty());
  form.addEventListener('change', (e) => { if (e.target.name === 'enabled') $('#spOnLbl').textContent = e.target.checked ? 'On' : 'Off'; dirty(); });
  function paint() {
    if (!A) return;
    const on = f('enabled').checked;
    const title = (on && f('title').value.trim()) || A.defaults.title;
    const body = (on && f('description').value.trim()) || A.defaults.body;
    const btn = (on && f('button_text').value.trim()) || A.defaults.button;
    const above = !on || pos.get() !== 'below';
    const total = [...(title + '\n\n' + plain(body))].length;
    form.querySelector('[data-c="title"]').textContent = [...f('title').value].length + '/120';
    const tc = form.querySelector('[data-c="total"]'); tc.textContent = total + '/1024'; tc.className = total > 1024 ? 'over' : '';
    $('#spState').textContent = !on ? 'Built-in card is shared' : A.preview.saved ? 'Your design is shared' : (modal.dirty ? 'Your design — save to share it' : 'Built-in card · edit to customise');
    $('#spOnLbl').textContent = on ? 'On' : 'Off';
    const cap = `<b>${esc(title)}</b>${body ? '<br><br>' + fmt(body).replace(/\n/g, '<br>') : ''}`;
    const img = `<div class="cm-simg"><img src="${esc(on ? currentImage() : A.card)}" alt=""></div>`;
    $('#spPreview').innerHTML = `<header>Share Message</header>
      <div class="cm-sharemsg"><div class="cm-bubble"><div class="cm-via">via @${esc(A.bot)}</div>
        ${above ? `<div class="cm-cap">${cap}</div>${img}` : `${img}<div class="cm-cap">${cap}</div>`}
        <div class="cm-stime">12:00 PM ✓✓</div></div>
        <div class="cm-skb"><span>${esc(btn)}${ico('ext')}</span>${on && f('copy_button').checked ? `<span>Copy invite link${ico('copy')}</span>` : ''}</div></div>
      <div class="cm-snote">${esc(A.label)} suggests you send this message to ${aud.get() === 'everyone' ? 'a chat' : 'a person'} you select.</div>
      <footer><span>Cancel</span><span>Share With…</span></footer>`;
  }
  async function save() {
    if (!A) return;
    const total = [...(((f('enabled').checked && f('title').value.trim()) || A.defaults.title) + '\n\n' + plain((f('enabled').checked && f('description').value.trim()) || A.defaults.body))].length;
    if (total > 1024) { CM.status($('#spMsg'), 'error', 'Telegram captions hold 1024 characters — shorten the message.'); f('description').classList.add('cm-bad'); f('description').focus(); return; }
    const fd = new FormData(form);
    fd.set('enabled', f('enabled').checked ? '1' : '');
    fd.set('copy_button', f('copy_button').checked ? '1' : '');
    fd.set('caption_position', pos.get());
    fd.set('audience', aud.get());
    if (removing && !upload) fd.set('remove_image', '1');
    if (!f('image').files[0]) fd.delete('image');
    fd.append('operation', 'save'); fd.append('slug', A.slug); fd.append('csrf_token', CSRF);
    const out = await CM.run({ trigger: $('#spSave'), label: 'Saving', done: A.label + ' card saved', fail: 'Not saved', task: () => CM.must(API, fd, { timeout: 60000 }) });
    if (!out.ok) { if (out.error) CM.status($('#spMsg'), 'error', out.error.message); return; }
    const j = out.result;
    A.preview = j.preview; A.image = j.image ? <?= json_encode($spRoot) ?> + j.image.replace(/^\.\./, '') : '';
    if (upload) { URL.revokeObjectURL(upload); upload = ''; }
    removing = false; f('image').value = ''; modal.dirty = false;
    CM.status($('#spMsg'), j.warn ? 'error' : 'ok', j.message || 'Saved.');
    paintMedia(); paint(); paintPage();
  }
  $('#spSave').onclick = save;
  $('#spTest').onclick = async () => {
    if (!A) return;
    if (modal.dirty) { CM.status($('#spMsg'), 'error', 'Save first — the test sends the saved card.'); return; }
    let last = ''; try { last = localStorage.getItem('cm.testChat') || ''; } catch (_) {}
    const a = window.WaizUX ? await WaizUX.prompt({ kicker: 'SEND TEST', icon: 'send', title: 'Send the ' + A.label + ' card', message: '@' + A.bot + ' sends the saved card to one Telegram account that pressed Start.', confirmText: 'Send test', field: { label: 'Telegram user ID', value: last, placeholder: 'e.g. 123456789', required: true } }) : { value: prompt('Telegram user ID', last) };
    if (!a || !a.value) return;
    const id = String(a.value).trim();
    if (!/^\d{4,20}$/.test(id)) { CM.status($('#spMsg'), 'error', 'Use the numeric Telegram ID.'); return; }
    try { localStorage.setItem('cm.testChat', id); } catch (_) {}
    const out = await CM.run({ trigger: $('#spTest'), label: 'Sending', done: 'Test sent', fail: 'Test not delivered', task: () => CM.must(API, { operation: 'test_send', slug: A.slug, chat_id: id, csrf_token: CSRF }, { timeout: 60000 }) });
    CM.status($('#spMsg'), out.ok ? 'ok' : 'error', out.ok ? out.result.message : (out.error ? out.error.message : ''));
  };
  $('#spCheck').onclick = async () => {
    if (!A) return;
    CM.status($('#spMsg'), '', 'Checking the public image address…');
    try {
      const j = await CM.api(API, { operation: 'check_image', slug: A.slug, csrf_token: CSRF }, { timeout: 30000 });
      CM.status($('#spMsg'), j.ok ? 'ok' : 'error', (j.message || '') + (j.url ? ' ' + j.url : ''));
    } catch (e) { CM.status($('#spMsg'), 'error', e.message); }
  };
  paintPage();
})();
</script>
