<?php
/**
 * Hearnify in-app announcements.
 *
 * These rows are what the listener sees in the app's Inbox. Until now they were
 * write-only — the app never read `hf_announcements`, so everything published
 * here went nowhere. AnnouncementService now serves them as the Inbox feed, and
 * this page manages the whole post: title, message, optional image and button,
 * a badge, pinning, and the schedule window that finally gets enforced.
 */
$hasDb = hfHasDatabase();
$rows  = $hasDb ? AnnouncementService::adminList() : [];
$liveNow = 0;
foreach ($rows as $r) {
    $started = empty($r['starts_at']) || strtotime((string) $r['starts_at']) <= time();
    $ended   = !empty($r['ends_at'])  && strtotime((string) $r['ends_at'])   <= time();
    if ((int) $r['enabled'] === 1 && $started && !$ended) $liveNow++;
}
$fmt = static fn($v) => $v ? date('Y-m-d\TH:i', strtotime((string) $v)) : '';
?>
<div class="module-head">
  <div><span class="hero-kicker">IN-APP MESSAGE</span><h2>Hearnify announcements</h2>
    <p>The Inbox feed inside the mini app. Newest first, pinned posts on top, and the red dot clears once a listener opens it.</p></div>
  <div style="display:flex;gap:8px;align-items:center">
    <span class="badge <?=$liveNow?'safe':'watch'?>"><?=$liveNow?>&nbsp;LIVE</span>
    <button class="button primary" type="button" data-hf-ann-new <?=$hasDb?'':'disabled'?>>New announcement</button>
  </div>
</div>

<?php if (!$hasDb): ?>
  <div class="panel empty"><b>Hearnify database setup required</b>Publishing is disabled until the dedicated database is connected.</div>
<?php else: ?>
<section class="panel compact">
  <div class="table-wrap"><table>
    <thead><tr><th>Announcement</th><th>Status</th><th>Window</th><th>Opened by</th><th>Action</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r):
      $started = empty($r['starts_at']) || strtotime((string) $r['starts_at']) <= time();
      $ended   = !empty($r['ends_at'])  && strtotime((string) $r['ends_at'])   <= time();
      $state   = !(int) $r['enabled'] ? ['cancelled','Disabled'] : ($ended ? ['cancelled','Ended'] : ($started ? ['sent','Live'] : ['queued','Scheduled']));
    ?>
      <tr>
        <td>
          <b><?=dashEscape((string) $r['title'])?></b>
          <?php if (!empty($r['pinned'])): ?><span class="cloud-pill connected">PINNED</span><?php endif ?>
          <small><?=dashEscape(mb_substr((string) ($r['body'] ?? ''), 0, 110))?></small>
        </td>
        <td><span class="status <?=$state[0]?>"><?=$state[1]?></span></td>
        <td><small><?=dashEscape((string) ($r['starts_at'] ?: 'Immediately'))?> &rarr; <?=dashEscape((string) ($r['ends_at'] ?: 'No expiry'))?></small></td>
        <td><b><?=number_format((int) ($r['reads'] ?? 0))?></b></td>
        <td style="white-space:nowrap">
          <button class="button ghost" type="button" data-hf-ann-edit='<?=dashEscape(json_encode([
            'id'=>(int)$r['id'],'title'=>(string)$r['title'],'body'=>(string)($r['body']??''),
            'enabled'=>(int)$r['enabled'],'pinned'=>(int)($r['pinned']??0),
            'badge'=>(string)($r['badge']??'NEWS'),'image_url'=>(string)($r['image_url']??''),
            'button_label'=>(string)($r['button_label']??''),'button_url'=>(string)($r['button_url']??''),
            'starts_at'=>$fmt($r['starts_at']??''),'ends_at'=>$fmt($r['ends_at']??''),
          ], JSON_UNESCAPED_SLASHES|JSON_HEX_APOS|JSON_HEX_QUOT))?>'>Edit</button>
          <button class="button ghost" type="button" data-hf-ann-delete="<?=(int)$r['id']?>">Delete</button>
        </td>
      </tr>
    <?php endforeach ?>
    <?php if (!$rows): ?><tr><td colspan="5" class="empty-cell">No Hearnify announcements yet.</td></tr><?php endif ?>
    </tbody>
  </table></div>
</section>
<?php endif ?>

<div class="dash-modal" id="hfAnnouncementModal" aria-hidden="true">
  <div class="modal-backdrop" data-modal-close></div>
  <section class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="hfAnnTitle">
    <header><div><span>IN-APP MESSAGE</span><h3 id="hfAnnTitle">New Hearnify announcement</h3></div>
      <button class="icon-button" type="button" data-modal-close aria-label="Close">&times;</button></header>
    <form id="hfAnnouncementForm" data-hf-admin="save_announcement_post">
      <input type="hidden" name="id" value="0">
      <label>Title<input name="title" maxlength="160" required></label>
      <label>Message<textarea name="body" maxlength="4000" rows="4"></textarea></label>
      <div class="form-grid">
        <label>Badge <span>Shown on the card</span><input name="badge" maxlength="24" value="NEWS" placeholder="NEWS"></label>
        <label>Image URL <span>Optional</span><input name="image_url" maxlength="255" placeholder="https://…"></label>
      </div>
      <div class="form-grid">
        <label>Button label <span>Optional</span><input name="button_label" maxlength="60" placeholder="Open"></label>
        <label>Button URL <span>Optional</span><input name="button_url" maxlength="255" placeholder="https://…"></label>
      </div>
      <div class="form-grid">
        <label>Starts <span>Blank = immediately</span><input name="starts_at" type="datetime-local"></label>
        <label>Ends <span>Blank = no expiry</span><input name="ends_at" type="datetime-local"></label>
      </div>
      <div class="form-grid">
        <label class="hf-check"><input name="enabled" type="checkbox" value="1" checked> Enabled</label>
        <label class="hf-check"><input name="pinned" type="checkbox" value="1"> Pin to the top of the Inbox</label>
      </div>
      <div class="form-message"></div>
      <footer><button class="button ghost" type="button" data-modal-close>Cancel</button>
        <button class="button primary" type="submit">Publish</button></footer>
    </form>
  </section>
</div>

<script>
window.HEARNIFY_ADMIN = { csrf: <?=json_encode(dashCsrfToken())?> };
(() => {
  const modal = document.getElementById('hfAnnouncementModal');
  const form  = document.getElementById('hfAnnouncementForm');
  const open  = () => { modal.classList.add('open'); modal.setAttribute('aria-hidden','false'); document.body.classList.add('modal-open'); };
  const close = () => { modal.classList.remove('open'); modal.setAttribute('aria-hidden','true'); document.body.classList.remove('modal-open'); };
  modal.querySelectorAll('[data-modal-close]').forEach(b => b.onclick = close);

  const fill = (data) => {
    form.reset();
    form.querySelector('[name=id]').value = data?.id || 0;
    // Rows travel in a data attribute as JSON, never as separate attributes —
    // a title containing an apostrophe used to break the Edit button entirely.
    ['title','body','badge','image_url','button_label','button_url','starts_at','ends_at']
      .forEach(k => { const el = form.querySelector(`[name=${k}]`); if (el) el.value = data?.[k] ?? ''; });
    form.querySelector('[name=enabled]').checked = data ? Number(data.enabled) === 1 : true;
    form.querySelector('[name=pinned]').checked  = data ? Number(data.pinned)  === 1 : false;
    document.getElementById('hfAnnTitle').textContent = data?.id ? 'Edit announcement' : 'New Hearnify announcement';
    open();
  };

  document.querySelector('[data-hf-ann-new]')?.addEventListener('click', () => fill(null));
  document.querySelectorAll('[data-hf-ann-edit]').forEach(b =>
    b.onclick = () => { try { fill(JSON.parse(b.dataset.hfAnnEdit)); } catch (_) { fill(null); } });

  document.querySelectorAll('[data-hf-ann-delete]').forEach(b => b.onclick = async () => {
    if (!await WaizUX.confirm({ title: 'Delete announcement?',
        message: 'It disappears from every listener’s Inbox immediately, along with its read history. This cannot be undone.',
        confirmText: 'Delete', tone: 'danger' })) return;
    await WaizUX.run({ trigger: b, label: 'Deleting', done: 'Announcement deleted', fail: 'Could not delete it',
      task: () => WaizUX.request('api/hearnify/settings.php', { method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ operation: 'delete_announcement_post', id: Number(b.dataset.hfAnnDelete), csrf_token: HEARNIFY_ADMIN.csrf }) }),
      after: 'refresh' });
  });

  form.addEventListener('submit', async e => {
    e.preventDefault();
    const m = form.querySelector('.form-message'), p = Object.fromEntries(new FormData(form));
    form.querySelectorAll('[type=checkbox]').forEach(x => p[x.name] = x.checked ? 1 : 0);
    m.textContent = ''; m.className = 'form-message';
    const outcome = await WaizUX.run({
      trigger: e.submitter, label: 'Publishing', done: 'Announcement saved', fail: 'Could not save it',
      task: () => WaizUX.request('api/hearnify/settings.php', { method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ ...p, operation: 'save_announcement_post', csrf_token: HEARNIFY_ADMIN.csrf }) }),
      after: 'refresh' });
    if (outcome.ok) { close(); }
    else if (outcome.error) { m.className = 'form-message error'; m.textContent = outcome.error.message; }
  });
})();
</script>
