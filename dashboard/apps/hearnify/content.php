<?php
/**
 * Hearnify content: song boosts, what the app plays most, bonus cards and
 * shared playlists. Four doors, one modal each.
 *
 * Every song streams from Audius (sources live on Music Provider). Listener
 * uploads were removed 2026-09-11, so there is no audio left to moderate here.
 */
$hfcCounts = ['playlists' => 0, 'boosts' => 0, 'cards' => 0, 'songs' => 0];
try {
    if (hfHasDatabase()) {
        $db = getHearnifyDB();
        // Dashboard reads must never take metadata locks. Schema repair belongs
        // to migrations/the app bootstrap, not a page navigation request.
        if (!defined('HEARNIFY_DASHBOARD_READ_ONLY') || !HEARNIFY_DASHBOARD_READ_ONLY) {
            CatalogueService::ensureSchema($db);
        }
        $hfcCounts['playlists'] = (int) $db->query('SELECT COUNT(*) FROM hf_playlists')->fetchColumn();
        $hfcCounts['boosts']    = (int) $db->query("SELECT COUNT(*) FROM hf_track_boosts WHERE provider = 'audius' AND is_active = 1 AND (ends_at IS NULL OR ends_at > NOW())")->fetchColumn();
        $hfcCounts['songs']     = (int) $db->query("SELECT COUNT(DISTINCT track_id) FROM hf_track_plays WHERE provider = 'audius' AND played_at >= NOW() - INTERVAL 7 DAY")->fetchColumn();
        $hfcCounts['cards']     = (int) $db->query('SELECT COUNT(*) FROM hf_bonus_cards WHERE is_active = 1')->fetchColumn();
    }
} catch (Throwable $e) { error_log('Hearnify content page: ' . $e->getMessage()); }
$hfcLive = hfAudiusEnabled();
?>
<style>
.hfc-song{display:grid;grid-template-columns:52px minmax(0,1fr) auto;gap:12px;align-items:start}
.hfc-art{width:52px;height:52px;border-radius:10px;object-fit:cover;display:grid;place-items:center;background:rgba(124,58,237,.15);font-size:20px}
.hfc-search{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 12px}
.hfc-search input{flex:1;min-width:180px}
.hfc-flag.feat{background:rgba(124,58,237,.16);color:#7c3aed}
.hfc-rank{flex:none;width:30px;font-weight:900;font-size:15px;text-align:center;opacity:.8}
.hfc-top{display:flex;align-items:center;gap:12px}
.hfc-top .hfc-main{flex:1;min-width:0}
@media (max-width:640px){.hfc-song{grid-template-columns:44px minmax(0,1fr)}.hfc-song .hfc-acts{grid-column:1/-1}.hfc-art{width:44px;height:44px}}
</style>
<div class="module-head"><div><span class="hero-kicker">HEARNIFY LIBRARY</span><h2>Content</h2><p>Song boosts, what listeners play most, bonus cards and shared playlists. Every song streams from Audius — sources are managed on <b>Music Provider</b>.</p></div><span class="badge <?=$hfcLive ? 'safe' : 'watch'?>"><?=$hfcLive ? 'AUDIUS LIVE' : 'AUDIUS OFF'?></span></div>

<?php if (!hfHasDatabase()): ?>
<div class="panel empty"><b>Database setup required</b>Content loads from the dedicated Hearnify database.</div>
<?php else: ?>
<script src="assets/js/hf-board.js?v=<?=filemtime(dirname(__DIR__, 2) . '/assets/js/hf-board.js')?>"></script>

<div class="kr-grid">
  <button type="button" class="kr-card" data-hfc-open="hfcBoosts">
    <span class="kr-card-ico">⚡</span>
    <span class="kr-card-copy"><b>Song boosts</b><small>Pay more for a song that is carrying the week.</small></span>
    <i><?=number_format($hfcCounts['boosts'])?></i></button>
  <button type="button" class="kr-card" data-hfc-open="hfcTop">
    <span class="kr-card-ico">📈</span>
    <span class="kr-card-copy"><b>Most played</b><small>What listeners actually played, this week and today.</small></span>
    <i><?=number_format($hfcCounts['songs'])?></i></button>
  <button type="button" class="kr-card" data-hfc-open="hfcCards">
    <span class="kr-card-ico">🎁</span>
    <span class="kr-card-copy"><b>Bonus cards</b><small>Objectives in your other apps that Hearnify pays for.</small></span>
    <i><?=number_format($hfcCounts['cards'])?></i></button>
  <button type="button" class="kr-card" data-hfc-open="hfcPlaylists">
    <span class="kr-card-ico">📚</span>
    <span class="kr-card-copy"><b>Playlists</b><small>What listeners built and shared.</small></span>
    <i><?=number_format($hfcCounts['playlists'])?></i></button>
  <a class="kr-card" href="?page=hearnify-get-code">
    <span class="kr-card-ico">🧩</span>
    <span class="kr-card-copy"><b>Get Code</b><small>The fragment funnel and who is mid-code.</small></span>
    <i>Open</i></a>
</div>

<?php foreach ([
  ['id'=>'hfcBoosts','kicker'=>'REWARDS','title'=>'Song boosts'],
  ['id'=>'hfcTop','kicker'=>'LISTENING','title'=>'Most played'],
  ['id'=>'hfcCards','kicker'=>'RETENTION','title'=>'Bonus cards'],
  ['id'=>'hfcPlaylists','kicker'=>'LIBRARY','title'=>'Playlists'],
] as $m): ?>
<div class="dash-modal kr-modal" id="<?=$m['id']?>" aria-hidden="true"><div class="modal-backdrop" data-hfc-close></div>
<section class="modal-dialog wide"><header><div><span><?=$m['kicker']?></span><h3><?=$m['title']?></h3></div>
<button type="button" class="icon-button" data-hfc-close aria-label="Close">×</button></header>
<div class="kr-modal-body" id="<?=$m['id']?>Body"><p class="wz-muted">Loading…</p></div></section></div>
<?php endforeach ?>

<script>
(()=>{const CSRF=<?=json_encode(dashCsrfToken())?>;
const $=id=>document.getElementById(id);
const esc=v=>{const d=document.createElement('div');d.textContent=String(v??'');return d.innerHTML;};
const nf=v=>Number(v||0).toLocaleString();
const mmss=s=>{s=Number(s||0);return s?Math.floor(s/60)+':'+String(s%60).padStart(2,'0'):'—';};
const post=async (p,ep)=>{const r=await fetch('api/hearnify/'+(ep||'content')+'.php',{method:'POST',credentials:'same-origin',
  headers:{'Content-Type':'application/json'},body:JSON.stringify({...p,csrf_token:CSRF})});return r.json();};
const art=u=>u?`<img class="hfc-art" src="${esc(u)}" alt="" loading="lazy" referrerpolicy="no-referrer">`:'<span class="hfc-art">♪</span>';

const open=id=>{const m=$(id);m.classList.add('open');m.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');};
const closeAll=()=>{document.querySelectorAll('.kr-modal').forEach(m=>{m.classList.remove('open');m.setAttribute('aria-hidden','true');});
  document.body.classList.remove('modal-open');};
document.querySelectorAll('[data-hfc-close]').forEach(b=>b.onclick=closeAll);
document.addEventListener('keydown',e=>{if(e.key==='Escape')closeAll();});

let boostQuery='';
const loaders={
  /*
   * Song boosts.
   *
   * Without a search: songs already boosted, then what is being played today
   * and this week, then your featured music. With a search: any song on
   * Audius. Every row shows what the song pays right now next to the base.
   * The dashboard does no reward maths: `pays` and the caps both come from
   * TrackBoostService, the same code the app pays from.
   */
  hfcBoosts:async(q)=>{
    if(typeof q==='string')boostQuery=q;
    const j=await post({operation:'boost_candidates',q:boostQuery});
    const rows=j.rows||[], base=Number(j.base||25), caps=j.caps||{multiplier:5,bonus:200};
    $('hfcBoostsBody').innerHTML=`
      <form class="hfc-search" id="hfcBoostSearch"><input type="search" name="q" maxlength="80" value="${esc(boostQuery)}" placeholder="Search Audius — any song or artist">
        <button class="button secondary" type="submit">Search</button>
        ${boostQuery?'<button class="button ghost" type="button" id="hfcBoostReset">Show what is playing</button>':''}</form>
      ${j.ready?'':'<p class="notice warn">The Audius catalogue is switched off (Music Provider). Boosts save, but nobody hears the songs until it is back on.</p>'}
      <p class="wz-muted" style="margin:0 0 10px">Base pay is <b>${nf(base)}</b> points a listen. A boost applies as
      <b>(base &times; multiplier) + bonus</b> and is frozen when a listener presses play, so nobody is ever paid
      less than the figure they were shown. Ceilings: ${caps.multiplier}&times; and +${nf(caps.bonus)}.</p>
      ${rows.length?rows.map(r=>{
        const b=r.boost;
        return `<article class="hfc-row hfc-song ${b?'open':''}" data-boost-row="${esc(r.track_id)}" data-title="${esc(r.title)}" data-artist="${esc(r.artist)}" data-art="${esc(r.artwork_url)}" data-dur="${Number(r.duration||0)}">
          ${art(r.artwork_url)}
          <div class="hfc-main">
            <b>${esc(r.title||'Untitled')}${r.featured?' <em class="hfc-flag feat">featured</em>':''}${b?` <em class="hfc-flag">${esc(b.label)}</em>`:''}</b>
            <small>${esc(r.artist||'—')} &middot; ${mmss(r.duration)}</small>
            <small class="wz-muted">${nf(r.plays_today)} plays today &middot; ${nf(r.plays_week)} this week &middot; pays <b>${nf(r.pays)}</b> pts${b&&b.note?' &middot; '+esc(b.note):''}</small>
            <div class="hfc-boost-fields">
              <label>Multiplier<input type="number" step="0.5" min="1" max="${caps.multiplier}" value="${b?b.multiplier:1}" data-bmul></label>
              <label>Bonus points<input type="number" step="1" min="0" max="${caps.bonus}" value="${b?b.bonus:0}" data-bbonus></label>
              <label>Note<input type="text" maxlength="120" placeholder="Why" value="${b?esc(b.note):''}" data-bnote></label>
              <label>Ends<input type="datetime-local" value="${b&&b.ends_at?esc(String(b.ends_at).replace(' ','T').slice(0,16)):''}" data-bends></label>
            </div>
          </div>
          <div class="hfc-acts">
            <button class="rc-act" data-boost-save="${esc(r.track_id)}">${b?'Update':'Boost'}</button>
            ${b?`<button class="rc-act no" data-boost-clear="${esc(r.track_id)}">Remove</button>`:''}
          </div>
        </article>`;}).join(''):`<p class="wz-muted">${boostQuery?'No songs matched that search.':'Nothing has been played this week yet. Search Audius for a song to boost it.'}</p>`}`;
    $('hfcBoostSearch').onsubmit=e=>{e.preventDefault();loaders.hfcBoosts(String(new FormData(e.target).get('q')||'').trim());};
    const reset=$('hfcBoostReset');if(reset)reset.onclick=()=>loaders.hfcBoosts('');
    bind();
  },
  hfcTop:async()=>{
    const j=await post({operation:'top_songs'});
    const list=(rows,empty)=>rows.length?rows.map((r,i)=>`
      <article class="hfc-row hfc-top"><span class="hfc-rank">${i+1}</span>${art(r.artwork_url)}
        <div class="hfc-main"><b>${esc(r.title)}</b><small>${esc(r.artist||'—')} &middot; ${mmss(r.duration)}</small></div>
        <div class="hfc-acts"><span class="rc-status">${nf(r.plays)} plays</span></div></article>`).join(''):`<p class="wz-muted">${empty}</p>`;
    $('hfcTopBody').innerHTML=`<p class="wz-muted" style="margin:0 0 10px">Counted from Hearnify’s own plays (one per listener per song every 30 seconds), ranked by how many different listeners played each song.</p>
      <div class="modal-section-title"><span>This week</span></div>${list(j.week||[],'No plays in the last 7 days yet.')}
      <div class="modal-section-title" style="margin-top:14px"><span>Today</span></div>${list(j.today||[],'No plays today yet.')}`;
  },
  hfcCards:async()=>{
    /*
     * One board, one Save (2026-09-22). The numbers that decide a card sit in
     * the table; its words, link and dates fold under ⋯. Only edited or added
     * cards are posted, because a card listeners have started is locked
     * against target and reward changes and must not block the rest.
     */
    const j=await post({operation:'list'},'bonus-cards');
    const rows=j.rows||[], metrics=j.metrics||{};
    const opts=sel=>{
      let o=Object.entries(metrics).map(([k,v])=>`<option value="${esc(k)}"${k===sel?' selected':''}>${esc(v)}</option>`).join('');
      // A retired metric stays selected as itself, so a card is never
      // silently re-pointed at the first counter in the list.
      if(sel&&!metrics[sel])o+=`<option value="${esc(sel)}" selected>${esc(sel)} (retired)</option>`;
      return o;};
    const dt=v=>v?esc(String(v).replace(' ','T').slice(0,16)):'';
    const line=(r)=>{
      const fresh=!r;
      const c=r||{card_key:'',title:'',subtitle:'',description:'',steps_json:'',cta_label:'',cta_url:'',
        metric:'learnify_correct',threshold:1000,reward_type:'points',reward_amount:8000,accent:'cyan',icon:'gift',
        from_start:1,sort_order:0,is_active:1,starts_at:'',expires_at:'',starts:0,claims:0};
      const locked=!fresh&&Number(c.starts)>0;
      const lk=locked?' disabled title="Listeners have started this card. Create a new card to change it."':'';
      const ro=locked?' readonly title="Listeners have started this card. Create a new card to change it."':'';
      const expired=c.expires_at&&new Date(String(c.expires_at).replace(' ','T'))<new Date();
      return `<tr data-row>
        <td data-l="Card">${fresh?'<input type="hidden" data-f="is_new" value="1">':''}
          <input data-f="title" maxlength="120" value="${esc(c.title)}" placeholder="Learnify Scholar" aria-label="Title">
          ${fresh?`<input data-f="card_key" maxlength="48" placeholder="key, e.g. learnify_1000" aria-label="Key" style="margin-top:3px">`
                 :`<input type="hidden" data-f="card_key" value="${esc(c.card_key)}"><span class="hfb-key">${esc(c.card_key)}${expired?' · EXPIRED':''}</span>`}
          ${locked?'<span class="hfb-lock">Started — target and reward locked</span>':''}</td>
        <td data-l="Watches"><select data-f="metric" aria-label="Watches"${lk}>${opts(c.metric)}</select></td>
        <td data-l="Target"><input type="number" min="1" data-f="threshold" value="${Number(c.threshold)}" aria-label="Target"${ro}></td>
        <td data-l="Pays"><input type="number" min="1" data-f="reward_amount" value="${Number(c.reward_amount)}" aria-label="Pays"${ro}></td>
        <td data-l="In"><select data-f="reward_type" aria-label="Paid in"${lk}>${['points','cash'].map(x=>`<option value="${x}"${x===c.reward_type?' selected':''}>${x==='cash'?'Cash':'Points'}</option>`).join('')}</select></td>
        <td class="hfb-note" data-l="Players">${fresh?'new':`${nf(c.starts)} · ${nf(c.claims)}`}</td>
        <td class="hfb-on"><input type="checkbox" data-f="is_active" ${Number(c.is_active)?'checked':''} aria-label="Live"></td>
        <td class="hfb-on"><button type="button" class="hfb-x" data-hfb-more aria-expanded="false" aria-label="Words, link and dates" title="Words, link and dates">⋯</button></td>
        <td class="hfb-on"><button type="button" class="hfb-x" data-hfb-del="${esc(c.card_key)}" aria-label="Delete card" title="Delete card">×</button></td>
      </tr>
      <tr class="hfb-sub" hidden><td colspan="9"><div class="hfb-sub-grid">
        <label class="wide">One-line summary<input data-f="subtitle" maxlength="190" value="${esc(c.subtitle)}"></label>
        <label>Button label<input data-f="cta_label" maxlength="60" value="${esc(c.cta_label||'')}" placeholder="Open Learnify"></label>
        <label>Button link<input data-f="cta_url" maxlength="500" value="${esc(c.cta_url||'')}" placeholder="/waiz/learnify/"></label>
        <label class="wide">Description<textarea data-f="description" rows="2">${esc(c.description||'')}</textarea></label>
        <label class="wide">Steps · one per line<textarea data-f="steps" rows="2">${esc(c.steps_json||'')}</textarea></label>
        <label>Starts · blank = now<input type="datetime-local" data-f="starts_at" value="${dt(c.starts_at)}"></label>
        <label>Expires · blank = never<input type="datetime-local" data-f="expires_at" value="${dt(c.expires_at)}"></label>
        <label>Accent<input data-f="accent" maxlength="16" value="${esc(c.accent)}" placeholder="cyan"></label>
        <label>Icon<input data-f="icon" maxlength="24" value="${esc(c.icon)}" placeholder="gift"></label>
        <label>Order<input type="number" data-f="sort_order" value="${Number(c.sort_order)}"></label>
        <label class="hfb-tick wide"><input type="checkbox" data-f="from_start" ${Number(c.from_start)?'checked':''}${lk}> Count only what happens after the listener taps Start</label>
      </div></td></tr>`;
    };
    $('hfcCardsBody').innerHTML=`
      <form class="panel hfb" data-hf-board="cards" id="hfcCardsForm">
        <div class="section-title"><div><h3>Board</h3>
          <p>A card names an objective in another app and pays Hearn Coin for it. With “count from start”, only progress made after the listener taps Start counts. Players = started · claimed.</p></div>
          <div class="management-head-actions"><button class="button ghost" type="button" data-hfb-add>＋ Card</button><button class="button primary" type="submit">Save</button></div></div>
        <div class="table-wrap"><table class="hfb-table">
          <thead><tr><th>Card</th><th>Watches</th><th>Target</th><th>Pays</th><th>In</th><th>Players</th><th class="hfb-on">Live</th><th></th><th></th></tr></thead>
          <tbody data-hfb-body>${rows.length?rows.map(line).join(''):'<tr data-hfb-empty><td colspan="9" class="hfb-note">No cards yet.</td></tr>'}</tbody></table></div>
        <template data-hfb-row>${line(null)}</template>
        <p class="hfb-help">⋯ opens a card's words, button and dates. A card listeners have started keeps its target and reward; create a new card to change them.</p>
        <div class="form-message"></div>
      </form>`;
    HfBoard.bind($('hfcCardsForm'),{url:'api/hearnify/bonus-cards.php',csrf:CSRF,onlyChanged:true,done:'Bonus cards saved',
      after:res=>loaders.hfcCards().then(()=>{const m=$('hfcCardsForm')?.querySelector('.form-message');
        if(m){m.className='form-message success';m.textContent=res?.message||'Saved.';}}),
      onAdd:tr=>{const s=tr.nextElementSibling;if(s&&s.classList.contains('hfb-sub')){s.hidden=false;const b=tr.querySelector('[data-hfb-more]');if(b)b.classList.add('on');}},
      onDelete:async(tr,b)=>{const o=await WaizUX.run({trigger:b,scope:tr,label:'Deleting',done:'Card deleted',fail:'Could not delete it',
        confirm:{tone:'danger',icon:'trash',kicker:'REMOVE CARD',title:'Delete this bonus card?',
          message:'The card and everyone’s progress baselines are removed. Claims already paid are KEPT, so the ledger still explains itself.',
          confirmText:'Delete card'},
        task:async()=>{const x=await post({operation:'delete',card_key:b.dataset.hfbDel},'bonus-cards');
          if(!x.success)throw new Error(x.message||'Failed.');return x;}});return !!o.ok;}});
  },
  hfcPlaylists:async()=>{
    const j=await post({operation:'playlists'});
    const rows=j.rows||[];
    $('hfcPlaylistsBody').innerHTML=rows.length?rows.map(r=>`
      <article class="hfc-row">
        <div class="hfc-main">
          <b>${esc(r.name||'Untitled')}</b>
          <small>by ${esc(r.owner||'—')} · #${nf(r.user_id)} · ${nf(r.tracks)} track${Number(r.tracks)===1?'':'s'}</small>
          <small class="wz-muted">${Number(r.is_public)?'Public':'Private'} · ${nf(r.play_count)} plays · ${nf(r.save_count)} saves</small>
        </div>
        <div class="hfc-acts"><button class="rc-act no" data-hfc-delpl="${r.id}">Delete</button></div>
      </article>`).join(''):'<p class="wz-muted">No playlists yet.</p>';
    bind();
  },
};

function bind(){
  document.querySelectorAll('[data-boost-save]').forEach(b=>b.onclick=()=>{
    const row=b.closest('[data-boost-row]');
    WaizUX.run({
      trigger:b,scope:row,label:'Saving',done:'Boost saved',fail:'Could not save that boost',
      task:async()=>{
        const j=await post({operation:'save_boost',
          track_id:b.dataset.boostSave,
          title:row.dataset.title||'',artist:row.dataset.artist||'',artwork_url:row.dataset.art||'',duration:Number(row.dataset.dur||0),
          multiplier:Number(row.querySelector('[data-bmul]').value||1),
          bonus_points:Number(row.querySelector('[data-bbonus]').value||0),
          note:row.querySelector('[data-bnote]').value||'',
          ends_at:row.querySelector('[data-bends]').value||''});
        if(!j.success)throw new Error(j.message||'Failed.');return j;},
      after:()=>loaders.hfcBoosts(),
    });
  });
  document.querySelectorAll('[data-boost-clear]').forEach(b=>b.onclick=()=>WaizUX.run({
    trigger:b,scope:b.closest('[data-boost-row]'),label:'Removing',done:'Boost removed',fail:'Could not remove it',
    task:async()=>{const j=await post({operation:'clear_boost',track_id:b.dataset.boostClear});
      if(!j.success)throw new Error(j.message||'Failed.');return j;},
    after:()=>loaders.hfcBoosts(),
  }));
  document.querySelectorAll('[data-hfc-delpl]').forEach(b=>b.onclick=()=>WaizUX.run({
    trigger:b,scope:b.closest('.hfc-row'),label:'Deleting',done:'Playlist deleted',fail:'Could not delete it',
    confirm:{tone:'danger',icon:'trash',kicker:'REMOVE PLAYLIST',title:'Delete this playlist?',
      message:'The playlist goes; the songs in it are untouched.',confirmText:'Delete playlist'},
    task:async()=>{const j=await post({operation:'delete_playlist',playlist_id:Number(b.dataset.hfcDelpl)});
      if(!j.success)throw new Error(j.message||'Failed.');return j;},
    after:()=>loaders.hfcPlaylists(),
  }));
}

document.querySelectorAll('[data-hfc-open]').forEach(b=>b.onclick=async()=>{
  const id=b.dataset.hfcOpen;
  open(id);
  try{ await loaders[id](); }catch(_){ $(id+'Body').innerHTML='<p class="wz-muted">Could not load that list.</p>'; }
});
})();
</script>
<?php endif ?>
