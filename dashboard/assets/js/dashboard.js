window.initializeDashboardPage=()=>{
const body=document.body,menu=document.getElementById('menuButton');
let modalReturnFocus=null;
menu?.addEventListener('click',()=>body.classList.toggle('nav-open'));
if(!window.__dashboardCoreBound)document.addEventListener('click',event=>{
  if(body.classList.contains('nav-open')&&!event.target.closest('#dashboardNav')&&!event.target.closest('#menuButton'))body.classList.remove('nav-open');
  const opener=event.target.closest('[data-modal-open]');if(opener)openDashModal(opener.dataset.modalOpen);
  if(event.target.closest('[data-modal-close]'))closeDashModal(event.target.closest('.dash-modal'));
});
if(!window.__dashboardCoreBound)document.addEventListener('keydown',event=>{
  const modal=document.querySelector('.dash-modal.open');if(!modal)return;
  if(event.key==='Escape'){
    const bot=modal.querySelector('.bot-dialog:not([hidden])');
    if(bot){event.preventDefault();bot.hidden=true;bot.classList.remove('bot-dialog');return;}
    event.preventDefault();closeDashModal(modal);return;
  }
  if(event.key!=='Tab')return;
  const focusScope=modal.querySelector('.bot-dialog:not([hidden])')||modal;
  const focusable=[...focusScope.querySelectorAll('a[href],button:not([disabled]),input:not([disabled]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])')].filter(el=>el.offsetParent!==null);
  if(!focusable.length){event.preventDefault();modal.focus();return;}
  const first=focusable[0],last=focusable.at(-1);
  if(event.shiftKey&&document.activeElement===first){event.preventDefault();last.focus();}
  else if(!event.shiftKey&&document.activeElement===last){event.preventDefault();first.focus();}
});window.__dashboardCoreBound=true;
function openDashModal(id){const modal=document.getElementById(id);if(!modal)return;modalReturnFocus=document.activeElement;document.querySelectorAll('.dash-modal.open').forEach(open=>{open.classList.remove('open');open.setAttribute('aria-hidden','true');});modal.classList.add('open');modal.setAttribute('aria-hidden','false');body.classList.add('modal-open');WaizUX.watchEdits(modal);setTimeout(()=>modal.querySelector('input,select,textarea,button,a[href]')?.focus(),30);}
/* Closing is async because unsaved edits get a discard prompt first. Callers
   that just want it shut (after a successful save) are already clean, so the
   guard resolves immediately. */
async function closeDashModal(modal){if(!modal)return;if(!await WaizUX.confirmDiscard(modal))return;modal.classList.remove('open');modal.setAttribute('aria-hidden','true');body.classList.remove('modal-open');if(modalReturnFocus instanceof HTMLElement&&document.contains(modalReturnFocus))modalReturnFocus.focus();modalReturnFocus=null;}
async function botRequest(payload={},method='POST'){const config=window.DASH_BOT;if(!config)return null;const opts={method,headers:{'Accept':'application/json'}};let url='api/bots.php?app='+encodeURIComponent(config.app);if(method==='POST'){opts.headers['Content-Type']='application/json';opts.body=JSON.stringify({...payload,app:config.app,csrf_token:config.csrf});}const res=await fetch(url,opts);const data=await res.json();if(!res.ok||!data.success)throw new Error(data.message||data.error?.message||'Request failed.');return data;}
function renderBot(data){Object.entries(data.metrics||{}).forEach(([key,value])=>{const cell=document.querySelector(`[data-metric="${key}"]`);if(cell)cell.textContent=Number(value||0).toLocaleString();});const tbody=document.getElementById('botHistory');if(!tbody)return;const rows=data.history||[];tbody.innerHTML=rows.length?rows.map(row=>`<tr><td><b>${escapeHtml(row.title||'')}</b><small>${escapeHtml(row.created_at||'')}</small></td><td>${escapeHtml(row.scheduled_at||'Immediate')}</td><td><span class="status ${escapeHtml(row.status||'')}">${escapeHtml(row.status||'')}</span></td><td>${Number(row.sent_count||0).toLocaleString()}</td><td>${Number(row.failed_count||0).toLocaleString()}</td><td>${Number(row.pending_count||0).toLocaleString()}</td></tr>`).join(''):'<tr><td colspan="6" class="empty-cell">No announcements yet.</td></tr>';}
function escapeHtml(value){const el=document.createElement('div');el.textContent=String(value);return el.innerHTML;}
async function refreshBot(){try{renderBot(await botRequest({},'GET'));}catch(error){showBotMessage(error.message,true);}}
function showBotMessage(message,error=false){const el=document.getElementById('botMessage');if(!el)return;el.textContent=message;el.className='form-message '+(error?'error':'success');}
document.getElementById('refreshBot')?.addEventListener('click',refreshBot);
document.getElementById('processBot')?.addEventListener('click',event=>WaizUX.run({
 trigger:event.currentTarget,
 label:'Sending queue',done:'Queue processed',fail:'The queue could not be processed',
 working:'Delivering pending messages to Telegram…',
 task:()=>botRequest({action:'process'}),
 after:refreshBot,
}));
const botButtons=document.getElementById('botButtons');
function botButtonRow(button={type:'open_app',text:'',url:''}){
 const row=document.createElement('div');row.className='sc-btn-row';
 row.innerHTML=`<label><span>Button name</span><input class="bot-bt" maxlength="64" placeholder="Open app"></label><label><span>Action</span><select class="bot-type"><option value="open_app">Open this app · personal invitation</option><option value="share_invite">Share card · personal invitation</option><option value="forward">Forward this announcement</option><option value="link">Custom HTTPS link</option></select></label><label class="bot-url-wrap" hidden><span>HTTPS link</span><input class="bot-url" type="url" placeholder="https://example.com"></label><span class="tk-block-tools"><button type="button" data-bot-move="-1" aria-label="Move button up">↑</button><button type="button" data-bot-move="1" aria-label="Move button down">↓</button><button type="button" data-bot-remove aria-label="Remove button">×</button></span>`;
 row.querySelector('.bot-bt').value=button.text||'';row.querySelector('.bot-url').value=button.url||'';row.querySelector('.bot-type').value=button.type||'open_app';
 row.querySelector('.bot-url-wrap').hidden=row.querySelector('.bot-type').value!=='link';return row;
}
function botPreviewButtons(){if(!botButtons)return;const preview=document.getElementById('botButtonsPreview');preview.style.setProperty('--sc-cols',document.getElementById('botButtonColumns').value);preview.replaceChildren(...[...botButtons.querySelectorAll('.sc-btn-row')].map(row=>{const span=document.createElement('span');span.className='wz-dm-btn';span.textContent=row.querySelector('.bot-bt').value||'Button name';return span;}));}
function botResetButtons(){if(!botButtons)return;botButtons.replaceChildren(botButtonRow({type:'share_invite',text:'Share invitation'}),botButtonRow({type:'open_app',text:'Open app'}));document.getElementById('botButtonColumns').value='2';botPreviewButtons();}
if(botButtons){botResetButtons();document.getElementById('botAddButton').onclick=()=>{if(botButtons.children.length>=16){showBotMessage('A Telegram grid supports at most 16 buttons.',true);return;}botButtons.append(botButtonRow());botPreviewButtons();};document.getElementById('botButtonColumns').onchange=botPreviewButtons;botButtons.addEventListener('input',botPreviewButtons);botButtons.addEventListener('change',event=>{const row=event.target.closest('.sc-btn-row');if(row&&event.target.matches('.bot-type'))row.querySelector('.bot-url-wrap').hidden=event.target.value!=='link';botPreviewButtons();});botButtons.addEventListener('click',event=>{const row=event.target.closest('.sc-btn-row');if(!row)return;if(event.target.matches('[data-bot-remove]'))row.remove();else if(event.target.matches('[data-bot-move]')){const to=Number(event.target.dataset.botMove);if(to<0&&row.previousElementSibling)row.previousElementSibling.before(row);if(to>0&&row.nextElementSibling)row.nextElementSibling.after(row);}botPreviewButtons();});}
function botCollectButtons(){return [...botButtons.querySelectorAll('.sc-btn-row')].map((row,i)=>{const text=row.querySelector('.bot-bt').value.trim(),type=row.querySelector('.bot-type').value,url=row.querySelector('.bot-url').value.trim();if(!text)throw new Error(`Button ${i+1} needs a name.`);if(type==='link'&&!/^https:\/\/[^\s]+$/i.test(url))throw new Error(`Button ${i+1} needs a valid HTTPS link.`);return {text,type,url:type==='link'?url:''};});}
document.getElementById('botForm')?.addEventListener('submit',async event=>{
 event.preventDefault();const form=event.currentTarget;
 let buttons;try{buttons=botCollectButtons();}catch(error){showBotMessage(error.message,true);return;}
 const outcome=await WaizUX.run({
  trigger:event.submitter,
  label:'Saving',done:'Announcement queued',fail:'Could not save the announcement',
  task:()=>botRequest({...Object.fromEntries(new FormData(form)),buttons,action:'create'}),
  after:async()=>{form.reset();botResetButtons();await refreshBot();setTimeout(()=>closeDashModal(document.getElementById('botComposer')),700);},
 });
 if(outcome.ok)showBotMessage(outcome.result?.message||'Announcement saved.');
 else if(outcome.error)showBotMessage(outcome.error.message,true);
});

async function dashboardPost(url,payload,csrf){const response=await fetch(url,{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify({...payload,csrf_token:csrf})});const data=await response.json();if(!response.ok||!data.success)throw new Error(data.message||data.error?.message||'The action could not be completed.');return data;}
function setFormMessage(id,message,error=false){const el=document.getElementById(id);if(!el)return;el.textContent=message;el.className='form-message '+(error?'error':'success');}
document.querySelectorAll('[data-pald-redeem]').forEach(button=>button.addEventListener('click',()=>{
 const action=button.dataset.paldRedeem,row=button.closest('tr'),decline=action==='declined',facts=row?.dataset||{};
 WaizUX.run({
  trigger:button,scope:row,
  label:decline?'Declining':'Marking paid',
  done:decline?'Declined and refunded':'Payout marked paid',
  fail:'Could not update the redemption',
  subtitle:facts.user||'',
  confirm:{
   tone:decline?'danger':'success',icon:decline?'trash':'cash',
   kicker:decline?'DECLINE + REFUND':'SETTLE PAYOUT',
   title:decline?'Decline and refund this request?':'Confirm this payout was sent?',
   message:decline?'The full points balance goes back to the player immediately, and the request closes as declined.':'This closes the request permanently. Only continue once the transfer is completed on your payment app.',
   confirmText:decline?'Decline and refund':'Yes, it is paid',
   facts:[['Request',facts.request||'—'],['Player',facts.user||'—'],['Amount',facts.amount||'—'],['Points held',facts.points||'—'],['Method',facts.method||'—'],['Payout account',facts.account||'—']],
   note:decline?'':'There is no undo for a settled payout.',
   field:decline?{type:'textarea',label:'Reason',maxlength:500}:{type:'text',label:'Transfer reference',placeholder:'Reference from your payment app',required:true,minlength:4,maxlength:120},
  },
  task:async({value})=>{
   const result=await dashboardPost('api/paldearn.php',{action:'redeem_status',id:button.dataset.id,status:action,reason:decline?value||'':'',payment_ref:decline?'':value||''},window.DASH_PALD.csrf);
   if(row){const pill=row.querySelector('.status');if(pill){pill.className='status '+action+' ux-status-swap';pill.textContent=action;}row.dataset.status=action;}
   return result;
  },
  after:'refresh',
 });
}));
document.getElementById('paldSettingsForm')?.addEventListener('submit',async event=>{
 event.preventDefault();const form=event.currentTarget;
 const outcome=await WaizUX.run({
  trigger:event.submitter,
  label:'Saving',done:'PaldEarn settings saved',fail:'Could not save the settings',
  task:()=>dashboardPost('api/paldearn.php',{action:'save_settings',...Object.fromEntries(new FormData(form))},window.DASH_PALD.csrf),
 });
 if(outcome.ok)setFormMessage('paldSettingsMessage',outcome.result?.message||'Saved.');
 else if(outcome.error)setFormMessage('paldSettingsMessage',outcome.error.message,true);
});
document.getElementById('hfAnnouncementForm')?.addEventListener('submit',async event=>{
 event.preventDefault();const form=event.currentTarget;
 const outcome=await WaizUX.run({
  trigger:event.submitter,
  label:'Publishing',done:'Announcement published',fail:'Could not publish the announcement',
  task:()=>dashboardPost('api/hearnify/announcements.php',{action:'create',...Object.fromEntries(new FormData(form))},window.DASH_HEARNIFY.csrf),
  after:'refresh',
 });
 if(outcome.ok)setFormMessage('hfAnnouncementMessage',outcome.result?.message||'Published.');
 else if(outcome.error)setFormMessage('hfAnnouncementMessage',outcome.error.message,true);
});
document.querySelectorAll('[data-hf-announcement-toggle]').forEach(button=>button.addEventListener('click',()=>{
 const enabling=Number(button.dataset.hfAnnouncementToggle)===1;
 WaizUX.run({
  trigger:button,scope:button.closest('tr, article, .panel'),
  label:enabling?'Enabling':'Disabling',
  done:enabling?'Announcement is live':'Announcement hidden',
  fail:'Could not change the announcement',
  task:()=>dashboardPost('api/hearnify/announcements.php',{action:'toggle',id:button.dataset.id,enabled:Number(button.dataset.hfAnnouncementToggle)},window.DASH_HEARNIFY.csrf),
  after:'refresh',
 });
}));

// Dependency-free, high-DPI dashboard charts.
/* ------------------------------------------------------------------ charts */
/* The charts are drawn by hand on a canvas, so nothing about them is
   inspectable by default: a line at some height told you nothing about the
   number behind it. Each draw now records its own geometry on the canvas, and
   a shared hover layer reads that back to name the day and every series value
   under the pointer. */

// One colour per app everywhere (Graphite Mint): Learnify, Pald Earn, Hearnify. waiz_ads are Learnify's ad claims.
const CHART_SERIES = {
  users: [
    ['waiz_users', '#7EB6FF', 'Learnify'],
    ['pald_users', '#9B8CF4', 'Pald Earn'],
    ['hearnify_users', '#D7A6ED', 'Hearnify'],
  ],
  ads: [
    ['waiz_ads', '#7EB6FF', 'Learnify ads'],
    ['pald_ads', '#9B8CF4', 'Pald Earn ads'],
    ['hearnify_ads', '#D7A6ED', 'Hearnify ads'],
  ],
};

/**
 * Draw one analytics chart.
 *
 * `users` is a multi-series line chart (each app read on its own), `ads` is a
 * stacked bar chart (read as a daily total). See the empty-state and legend
 * helpers below — a chart that silently draws flat lines on an all-zero data
 * set looks broken, and for a fresh install that is exactly what it did.
 */
function drawDashboardChart(canvas, rows, type) {
  if (!canvas || !rows?.length) return;
  const box = canvas.parentElement.getBoundingClientRect(),
    dpr = Math.min(2, window.devicePixelRatio || 1),
    // A panel that is display:none (a route not yet shown, a collapsed card)
    // measures 0 wide. Drawing at the 300px floor then produced a chart that
    // stayed the wrong size until the next resize. Defer instead, and repaint
    // when the element genuinely has a box.
    w = Math.max(200, box.width),
    h = Math.max(150, box.height);
  if (box.width < 2) { observeChartVisibility(canvas, rows, type); return; }
  canvas.width = w * dpr;
  canvas.height = h * dpr;
  canvas.style.width = w + 'px';
  canvas.style.height = h + 'px';
  const c = canvas.getContext('2d');
  c.scale(dpr, dpr);

  const hf = !!window.DASH_ANALYTICS_HF,
    pad = { l: 42, r: 16, t: 18, b: 34 },
    cw = w - pad.l - pad.r,
    ch = h - pad.t - pad.b,
    fields = type === 'users'
      ? ['waiz_users', 'pald_users', 'hearnify_users']
      : ['waiz_ads', 'pald_ads', 'hearnify_ads'],
    // A line chart is read per series, a stacked bar chart by its total.
    max = Math.max(4, ...rows.map(r => type === 'users'
      ? Math.max(+r[fields[0]], +r[fields[1]], hf ? +(r[fields[2]] || 0) : 0)
      : (+r[fields[0]] + +r[fields[1]] + (hf ? +(r[fields[2]] || 0) : 0))));
  // Four equal gaps with a whole, round step (1, 2, 3, 4, 5, 6 or 8 × 10ⁿ), so every gridline label is exact.
  const top = (() => {
    const raw = max / 4, mag = Math.pow(10, Math.floor(Math.log10(raw)));
    const step = [1, 2, 2.5, 3, 4, 5, 6, 8, 10].map(f => f * mag).find(s => s >= raw && Number.isInteger(s)) || Math.ceil(raw);
    return Math.max(1, step) * 4;
  })();

  // Per-series totals for the window. Used by the legend, and to decide whether
  // there is anything at all worth drawing.
  const totals = fields.map(f => rows.reduce((sum, r) => sum + (+r[f] || 0), 0));
  paintChartLegend(canvas, fields, totals, hf, rows.length);

  // EMPTY STATE. Thirty days of zeroes used to render as flat lines pinned to
  // the axis, which reads as a broken chart rather than an idle one. Say so.
  if (totals.reduce((a, b) => a + b, 0) === 0) {
    c.clearRect(0, 0, w, h);
    c.textAlign = 'center';
    c.textBaseline = 'middle';
    c.fillStyle = '#A4B2BE';
    c.font = '600 13px Inter,Segoe UI,sans-serif';
    c.fillText(type === 'users' ? 'No registrations in the last ' + rows.length + ' days'
                                : 'No verified ad impressions in the last ' + rows.length + ' days',
               w / 2, h / 2 - 8);
    c.font = '12px Inter,Segoe UI,sans-serif';
    c.fillStyle = '#8E9DAA';
    c.fillText('The chart fills in as soon as data arrives.', w / 2, h / 2 + 11);
    canvas.__chart = null;              // nothing to hover
    hideChartHover(canvas);
    return;
  }

  c.font = '11px Inter,Segoe UI,sans-serif';
  c.textBaseline = 'middle';
  for (let i = 0; i <= 4; i++) {
    const y = pad.t + ch * i / 4, value = Math.round(top * (1 - i / 4));
    c.strokeStyle = 'rgba(164,178,190,.12)';
    c.lineWidth = 1;
    c.beginPath();
    c.moveTo(pad.l, y + .5);
    c.lineTo(w - pad.r, y + .5);
    c.stroke();
    c.fillStyle = '#8E9DAA';
    c.textAlign = 'right';
    c.fillText(value.toLocaleString(), pad.l - 9, y);
  }

  const step = cw / rows.length;
  // Bars sit in the middle of their own slot; a line point sits on the axis.
  // The labels used the line positions for both, so every bar label was
  // half a slot out — and a hover readout has to name the right day.
  const x = type === 'ads'
    ? i => pad.l + step * (i + .5)
    : i => pad.l + (rows.length === 1 ? cw / 2 : i * cw / (rows.length - 1));
  const y = v => pad.t + ch - (Math.max(0, +v) / top) * ch;

  // Date labels counted back from the newest day, only as many as fit without touching.
  const every = Math.max(1, Math.ceil(rows.length / Math.max(2, Math.floor(cw / 70))));
  rows.forEach((r, i) => {
    if ((rows.length - 1 - i) % every === 0) {
      c.fillStyle = '#8E9DAA';
      c.textAlign = 'center';
      c.textBaseline = 'top';
      c.fillText(r.label, x(i), h - pad.b + 11);
    }
  });

  if (type === 'users') {
    const series = [[fields[0], '#7EB6FF', 'rgba(126,182,255,.14)'], [fields[1], '#9B8CF4', 'rgba(155,140,244,.09)']];
    if (hf) series.push([fields[2], '#D7A6ED', 'rgba(215,166,237,.08)']);
    series.forEach(([field, color, fill]) => {
      const grad = c.createLinearGradient(0, pad.t, 0, pad.t + ch);
      grad.addColorStop(0, fill);
      grad.addColorStop(1, 'rgba(0,0,0,0)');
      c.beginPath();
      rows.forEach((r, i) => i ? c.lineTo(x(i), y(r[field])) : c.moveTo(x(i), y(r[field])));
      c.lineTo(x(rows.length - 1), pad.t + ch);
      c.lineTo(x(0), pad.t + ch);
      c.closePath();
      c.fillStyle = grad;
      c.fill();
      c.beginPath();
      rows.forEach((r, i) => i ? c.lineTo(x(i), y(r[field])) : c.moveTo(x(i), y(r[field])));
      c.strokeStyle = color;
      c.lineWidth = 2;
      c.lineJoin = 'round';
      c.lineCap = 'round';
      c.stroke();

      // Mark the non-zero days. Without this a series with a single day of
      // registrations drew a line with no length and was completely invisible —
      // the chart looked empty while the number beside it said otherwise.
      const marked = rows.filter(r => (+r[field] || 0) > 0);
      if (marked.length <= 12) {
        rows.forEach((r, i) => {
          if ((+r[field] || 0) <= 0) return;
          c.beginPath();
          c.arc(x(i), y(r[field]), 3.2, 0, Math.PI * 2);
          c.fillStyle = color;
          c.fill();
          c.lineWidth = 1.6;
          c.strokeStyle = '#141B21';
          c.stroke();
        });
      }
    });
  } else {
    const bw = Math.max(3, Math.min(16, step * .58));
    rows.forEach((r, i) => {
      const cx = x(i),
        a = +r[fields[0]], b = +r[fields[1]], hv = hf ? +(r[fields[2]] || 0) : 0,
        ya = y(a), yt = y(a + b), yh = y(a + b + hv), base = pad.t + ch;
      c.fillStyle = 'rgba(126,182,255,.85)';
      c.fillRect(cx - bw / 2, ya, bw, base - ya);
      c.fillStyle = 'rgba(155,140,244,.85)';
      c.fillRect(cx - bw / 2, yt, bw, ya - yt);
      if (hf && hv > 0) {
        c.fillStyle = 'rgba(215,166,237,.85)';
        c.fillRect(cx - bw / 2, yh, bw, yt - yh);
      }
    });
  }

  // Keep the finished picture so hovering can repaint the crosshair cheaply
  // without recomputing the whole chart on every pointer move.
  canvas.__chart = {
    rows, type, fields, hf, pad, cw, ch, top, w, h, dpr, step,
    x, y,
    plate: c.getImageData(0, 0, canvas.width, canvas.height),
  };
  bindChartHover(canvas);
}

/**
 * Put the 30-day total next to each legend entry, and dim a series that
 * contributed nothing.
 *
 * The legend was static HTML: it always claimed three sources even when two of
 * them were flat, so a reader could not tell "PaldEarn had no signups" from
 * "PaldEarn is not wired up". Now it says which, and how many.
 */
function paintChartLegend(canvas, fields, totals, hf, days = 30) {
  const panel = canvas.closest('.chart-panel');
  const legend = panel?.querySelector('.chart-legend');
  if (!legend) return;
  const entries = legend.querySelectorAll('span');
  entries.forEach((entry, i) => {
    // The Hearnify entry is only rendered when that database is connected, so
    // the legend can legitimately hold two entries or three.
    if (i >= fields.length || (i === 2 && !hf)) return;
    const total = totals[i] || 0;
    let count = entry.querySelector('b.legend-total');
    if (!count) {
      count = document.createElement('b');
      count.className = 'legend-total';
      entry.appendChild(count);
    }
    count.textContent = total.toLocaleString();
    entry.classList.toggle('is-flat', total === 0);
    entry.title = total === 0 ? 'No data in this window' : total.toLocaleString() + ' in the last ' + days + ' days';
  });
}

/**
 * Redraw once the panel actually has a width.
 *
 * A chart asked to draw while its container is display:none measured zero and
 * baked in the fallback size. One ResizeObserver per canvas, disconnected the
 * moment it has drawn for real.
 */
function observeChartVisibility(canvas, rows, type) {
  // The latest request wins: a period picked while the chart was hidden must not draw the previous one.
  canvas.__visPending = { rows, type };
  if (canvas.__visObserver || typeof ResizeObserver === 'undefined') return;
  const parent = canvas.parentElement;
  if (!parent) return;
  const observer = new ResizeObserver(entries => {
    for (const entry of entries) {
      if (entry.contentRect.width > 2) {
        observer.disconnect();
        canvas.__visObserver = null;
        const pending = canvas.__visPending || { rows, type };
        canvas.__visPending = null;
        drawDashboardChart(canvas, pending.rows, pending.type);
        return;
      }
    }
  });
  canvas.__visObserver = observer;
  observer.observe(parent);
}

function chartIndexAt(chart, px) {
  const { rows, pad, cw, type, step } = chart;
  if (type === 'ads') {
    return Math.max(0, Math.min(rows.length - 1, Math.floor((px - pad.l) / step)));
  }
  if (rows.length === 1) return 0;
  const slot = cw / (rows.length - 1);
  return Math.max(0, Math.min(rows.length - 1, Math.round((px - pad.l) / slot)));
}

function chartTooltip() {
  let tip = document.getElementById('chartTooltip');
  if (!tip) {
    tip = document.createElement('div');
    tip.id = 'chartTooltip';
    tip.className = 'chart-tooltip';
    tip.setAttribute('role', 'status');
    document.body.appendChild(tip);
  }
  return tip;
}

function paintChartHover(canvas, index) {
  const chart = canvas.__chart;
  if (!chart) return;
  const c = canvas.getContext('2d');
  c.putImageData(chart.plate, 0, 0);
  const row = chart.rows[index];
  if (!row) return;
  const cx = chart.x(index), base = chart.pad.t + chart.ch;

  c.save();
  c.strokeStyle = 'rgba(164,178,190,.45)';
  c.lineWidth = 1;
  c.setLineDash([3, 3]);
  c.beginPath();
  c.moveTo(cx + .5, chart.pad.t);
  c.lineTo(cx + .5, base);
  c.stroke();
  c.setLineDash([]);

  // A dot on each line says which number belongs to which series.
  if (chart.type === 'users') {
    CHART_SERIES.users.forEach(([field, color], i) => {
      if (i === 2 && !chart.hf) return;
      const py = chart.y(row[field] || 0);
      c.beginPath();
      c.arc(cx, py, 4.5, 0, Math.PI * 2);
      c.fillStyle = '#141B21';
      c.fill();
      c.lineWidth = 2.5;
      c.strokeStyle = color;
      c.stroke();
    });
  } else {
    const bw = Math.max(3, Math.min(16, chart.step * .58));
    const total = (+row[chart.fields[0]] || 0) + (+row[chart.fields[1]] || 0)
      + (chart.hf ? (+row[chart.fields[2]] || 0) : 0);
    c.strokeStyle = 'rgba(239,244,248,.7)';
    c.lineWidth = 1.5;
    c.strokeRect(cx - bw / 2 - 2.5, chart.y(total) - 2.5, bw + 5, base - chart.y(total) + 2.5);
  }
  c.restore();
}

function showChartTooltip(canvas, index, clientX) {
  const chart = canvas.__chart;
  // __chart is null while a chart is showing its empty state. Its callers guard
  // too, but this one dereferences immediately, so it guards for itself.
  if (!chart) return;
  const row = chart.rows[index];
  if (!row) return;
  const series = CHART_SERIES[chart.type].filter((s, i) => i !== 2 || chart.hf);
  const unit = chart.type === 'users' ? 'new accounts' : 'ads';
  const total = series.reduce((sum, [field]) => sum + (+row[field] || 0), 0);
  // Local date parts, not toISOString(): the rows are Asia/Manila and UTC
  // is a day behind for the first eight hours of every Manila day.
  const now = new Date();
  const stamp = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0')
    + '-' + String(now.getDate()).padStart(2, '0');
  const when = row.date === stamp ? 'today' : 'on ' + row.label;

  const tip = chartTooltip();
  tip.innerHTML =
    '<b>' + escapeHtml(row.label) + '</b>'
    + '<i>' + total.toLocaleString() + ' ' + unit + ' ' + escapeHtml(when) + '</i>'
    + series.map(([field, color, name]) =>
      '<span><em style="background:' + color + '"></em>' + escapeHtml(name)
      + '<strong>' + (+row[field] || 0).toLocaleString() + '</strong></span>').join('');
  tip.classList.add('visible');

  // Place it beside the pointer, flipped when it would leave the viewport.
  const size = tip.getBoundingClientRect();
  const box = canvas.getBoundingClientRect();
  let left = clientX + 16;
  if (left + size.width > window.innerWidth - 8) left = clientX - size.width - 16;
  tip.style.left = Math.max(8, left) + 'px';
  tip.style.top = Math.max(8, Math.min(window.innerHeight - size.height - 8, box.top + 12)) + 'px';
}

function hideChartHover(canvas) {
  const chart = canvas.__chart;
  if (chart) canvas.getContext('2d').putImageData(chart.plate, 0, 0);
  const tip = document.getElementById('chartTooltip');
  if (tip) tip.classList.remove('visible');
}

function bindChartHover(canvas) {
  if (canvas.__hoverBound) return;
  canvas.__hoverBound = true;
  canvas.style.touchAction = 'pan-y';
  const move = event => {
    const chart = canvas.__chart;
    if (!chart) return;
    const box = canvas.getBoundingClientRect();
    const index = chartIndexAt(chart, event.clientX - box.left);
    if (index !== canvas.__hoverIndex) {
      canvas.__hoverIndex = index;
      paintChartHover(canvas, index);
    }
    showChartTooltip(canvas, index, event.clientX);
  };
  canvas.addEventListener('pointermove', move);
  canvas.addEventListener('pointerdown', move);
  canvas.addEventListener('pointerleave', () => {
    canvas.__hoverIndex = null;
    hideChartHover(canvas);
  });
  // Keyboard access: the canvas is a real focus target with arrow keys.
  canvas.tabIndex = 0;
  canvas.addEventListener('keydown', event => {
    const chart = canvas.__chart;
    if (!chart) return;
    const at = canvas.__hoverIndex ?? chart.rows.length - 1;
    let next = at;
    if (event.key === 'ArrowLeft') next = Math.max(0, at - 1);
    else if (event.key === 'ArrowRight') next = Math.min(chart.rows.length - 1, at + 1);
    else if (event.key === 'Home') next = 0;
    else if (event.key === 'End') next = chart.rows.length - 1;
    else if (event.key === 'Escape') { canvas.__hoverIndex = null; hideChartHover(canvas); return; }
    else return;
    event.preventDefault();
    canvas.__hoverIndex = next;
    paintChartHover(canvas, next);
    const box = canvas.getBoundingClientRect();
    showChartTooltip(canvas, next, box.left + chart.x(next));
  });
  canvas.addEventListener('blur', () => {
    canvas.__hoverIndex = null;
    hideChartHover(canvas);
  });
}

function renderAnalyticsCharts() {
  const rows = window.DASH_ANALYTICS;
  if (!rows) return;
  // A panel may show only the newest days of the same 30-day series (the overview's period picker).
  const recent = canvas => {
    const days = Number(canvas?.closest('[data-chart-days]')?.dataset.chartDays) || 0;
    return days > 0 && days < rows.length ? rows.slice(-days) : rows;
  };
  const users = document.getElementById('newUsersChart'), ads = document.getElementById('adsChart');
  drawDashboardChart(users, recent(users), 'users');
  drawDashboardChart(ads, recent(ads), 'ads');
}
window.__renderDashboardCharts=renderAnalyticsCharts;if(!window.__dashboardResizeBound){let chartResizeTimer;window.addEventListener('resize',()=>{clearTimeout(chartResizeTimer);chartResizeTimer=setTimeout(()=>window.__renderDashboardCharts?.(),120);},{passive:true});window.__dashboardResizeBound=true;}renderAnalyticsCharts();

// Learnify user directory and unified manager modal.
const usersConfig=window.DASH_USERS;
if(usersConfig){
 const userState={page:1,pages:1,q:'',filter:usersConfig.filter||'all',detail:null,loading:false};
 const userBody=document.getElementById('dashboardUsersBody'),filter=document.getElementById('dashboardUserFilter'),search=document.getElementById('dashboardUserSearch');filter.value=userState.filter;
 const userApi=async(query='')=>{const response=await fetch('api/users.php'+query,{headers:{Accept:'application/json'}}),result=await response.json();if(!response.ok||!result.success)throw new Error(result.message||'User request failed.');return result.data;};
 /* Only the very first load may show a placeholder. Every load after that
    updates the rows that are already on screen, so refreshing the directory
    never makes the table vanish and come back. */
 async function loadDashboardUsers(){
  if(userState.loading)return;userState.loading=true;
  const first=!userBody.dataset.uxLoaded;
  if(first)userBody.innerHTML='<tr><td colspan="7" class="directory-loading"><span></span>Loading users…</td></tr>';
  else userBody.setAttribute('aria-busy','true');
  try{
   /* 10 per page: the table is the laggiest surface in the dashboard and the
      cost is per RENDERED ROW, not per queried row. Paging is how you reach the
      rest. */
   const p=new URLSearchParams({q:userState.q,filter:userState.filter,page:userState.page,limit:10}),data=await userApi('?'+p);
   userState.page=data.pagination.page;userState.pages=data.pagination.pages;
   renderDashboardUsers(data);
   userBody.dataset.uxLoaded='1';
  }catch(error){
   if(first)userBody.innerHTML=`<tr><td colspan="7" class="empty-cell">${escapeHtml(error.message)}</td></tr>`;
   else WaizUX.fail(error,'Could not refresh the directory');
  }finally{userState.loading=false;userBody.removeAttribute('aria-busy');}
 }
 function renderDashboardUsers(data){document.getElementById('usersTotal').textContent=Number(data.pagination.total).toLocaleString();document.getElementById('usersPage').textContent=`${data.pagination.page} / ${data.pagination.pages}`;document.getElementById('usersPageSummary').textContent=data.pagination.total?`Showing ${(data.pagination.page-1)*data.pagination.limit+1}–${Math.min(data.pagination.total,data.pagination.page*data.pagination.limit)} of ${Number(data.pagination.total).toLocaleString()}`:'No matching users';document.getElementById('usersPrev').disabled=data.pagination.page<=1;document.getElementById('usersNext').disabled=data.pagination.page>=data.pagination.pages;const usersHtml=data.users.length?data.users.map(u=>`<tr data-key="u${u.id}"><td data-label="User"><div class="directory-user"><img src="${escapeHtml(u.avatar_url)}" alt="" loading="lazy" onerror="this.src='../learnify/images/learnify-logo-256.png'"><span><b>${escapeHtml(u.username||'Unnamed user')}</b><small>#${Number(u.id).toLocaleString()} · ${escapeHtml(u.user_code||'No code')}</small></span></div></td><td data-label="Contact"><b>${escapeHtml(u.email||u.phone||'No contact')}</b><small>${escapeHtml(u.telegram_user_id?'Telegram '+u.telegram_user_id:'No Telegram link')}</small></td><td data-label="Balances"><b>${Number(u.points||0).toLocaleString()} pts</b><small>₱${Number(u.waiz_cash||0).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2})} Waiz Cash</small></td><td data-label="Activity"><b>🧠 ${Number(u.quiz_correct||0).toLocaleString()} correct</b><small>${Number(u.total_ads_watched||0).toLocaleString()} lifetime ads</small></td><td data-label="Status"><span class="directory-status ${u.online?'online':u.status==='suspended'?'suspended':'offline'}"><i></i>${u.online?'Online':u.status==='suspended'?'Suspended':'Offline'}</span>${Number(u.autobot_active)?'<small class="autobot-mini">Auto Bot on</small>':''}</td><td data-label="Joined"><b>${escapeHtml(formatDashboardDate(u.created_at))}</b><small>${u.last_seen?'Seen '+escapeHtml(formatDashboardDate(u.last_seen)):'Never seen'}</small></td><td class="directory-open-cell"><button class="directory-open" data-user-id="${u.id}" aria-label="Open ${escapeHtml(u.username)}">→</button></td></tr>`).join(''):'<tr data-key="empty"><td colspan="7" class="empty-cell">No users match this search.</td></tr>';WaizUX.patch(userBody,usersHtml);userBody.querySelectorAll('[data-user-id]').forEach(button=>button.onclick=()=>openUserDetail(Number(button.dataset.userId)));}
 function formatDashboardDate(value){if(!value)return'—';const date=new Date(String(value).replace(' ','T'));return Number.isNaN(date.getTime())?String(value):new Intl.DateTimeFormat('en-PH',{year:'numeric',month:'short',day:'numeric'}).format(date);}
 async function openUserDetail(id){openDashModal('userDetailModal');document.getElementById('userModalName').textContent='Loading user…';document.getElementById('userFacts').innerHTML='<div class="directory-loading"><span></span>Loading account…</div>';document.getElementById('userActionWorkspace').hidden=true;document.getElementById('userActionWorkspace').classList.remove('bot-dialog');try{userState.detail=await userApi(`?action=detail&id=${id}`);paintUserDetail();}catch(error){document.getElementById('userFacts').innerHTML=`<div class="notice danger">${escapeHtml(error.message)}</div>`;}}
 function paintUserDetail(){const u=userState.detail.user;document.getElementById('userModalAvatar').src=u.avatar_url;document.getElementById('userModalName').textContent=u.username||'Unnamed user';document.getElementById('userModalSubtitle').textContent=`${u.user_code||'#'+u.id} • ${u.email||u.phone||'No contact information'}`;document.getElementById('userFacts').innerHTML=[['Username',u.username||'—'],['ID',Number(u.id).toLocaleString()],['Email',u.email||'—'],['Date joined',u.created_at||'—'],['Points',Number(u.points||0).toLocaleString()],['Status',u.online?'Online':u.status],['Quiz correct answers','🧠 '+Number(u.quiz_correct||0).toLocaleString()],['Bot subscriber',u.bot_subscriber?'Active subscriber':'Not active']].map(([label,value])=>`<div><small>${label}</small><b>${escapeHtml(value)}</b></div>`).join('');
 // Which other apps this same person is on, rendered by the shared kernel.
 const linkBox=document.getElementById('userLinked');
 if(linkBox)linkBox.innerHTML=window.waizLinkedAccounts?window.waizLinkedAccounts(u.linked,'learnify'):'';}
 /* Every panel is a fixed-height card with its own tab strip, so nothing here
    grows tall enough to make the modal scroll. Balance and Activities each hold
    several ledgers; a tab switches between them instead of stacking them. */
 const BAL_STATE={currency:null,list:[]};
 function panelHead(glyph,cls,title,sub){return `<header><span class="action-glyph ${cls}">${glyph}</span><div><h4>${title}</h4><p>${sub}</p></div></header>`;}
 function balanceTabs(){
  const list=BAL_STATE.list;if(!list.length)return'';
  if(!BAL_STATE.currency||!list.some(c=>c.key===BAL_STATE.currency))BAL_STATE.currency=list[0].key;
  const cur=list.find(c=>c.key===BAL_STATE.currency);
  const fmt=c=>Number(c.balance||0).toLocaleString(undefined,{minimumFractionDigits:c.decimals,maximumFractionDigits:c.decimals});
  return `<nav class="wz-tabs">${list.map(c=>`<button type="button" class="${c.key===BAL_STATE.currency?'on':''}" data-bal-tab="${c.key}"><img src="${c.icon}" alt="${escapeHtml(c.label)}">${escapeHtml(c.label)}</button>`).join('')}</nav>
   <div class="wz-balance-now"><img src="${cur.icon}" alt=""><span><small>Current ${escapeHtml(cur.label)} balance</small><b>${fmt(cur)}</b></span></div>
   <form data-balance-form="${cur.key}">
    <div class="form-grid two">
     <label>${escapeHtml(cur.label)} change<input name="amount" type="number" step="${cur.decimals?'0.01':'1'}" required autocomplete="off" placeholder="Use − to deduct"></label>
     <label>Reason <i class="req">required</i><input name="reason" maxlength="180" required autocomplete="off" placeholder="Written to the ledger"></label>
    </div>
    <button class="button primary" type="submit">Apply ${escapeHtml(cur.label)} change</button>
    <div class="form-message"></div>
   </form>`;
 }
 function paintBalancePanel(box){
  const close='<button type="button" class="workspace-close" data-workspace-close aria-label="Close panel">×</button>';
  box.innerHTML=`${close}${panelHead('±','balance','Manage balance','Pick a currency, then move it.')}<div class="wz-panel-body">${balanceTabs()}</div>`;
  box.querySelectorAll('[data-bal-tab]').forEach(b=>b.onclick=()=>{BAL_STATE.currency=b.dataset.balTab;paintBalancePanel(box);});
  box.querySelector('[data-workspace-close]')?.addEventListener('click',()=>{box.hidden=true;box.classList.remove('bot-dialog');});
  box.querySelector('[data-balance-form]')?.addEventListener('submit',submitBalanceChange);
 }
 async function submitBalanceChange(event){
  event.preventDefault();
  const form=event.currentTarget,message=form.querySelector('.form-message'),data=Object.fromEntries(new FormData(form));
  const u=userState.detail.user,cur=BAL_STATE.list.find(c=>c.key===form.dataset.balanceForm);
  message.textContent='';message.className='form-message';
  const outcome=await WaizUX.run({
   trigger:event.submitter,label:'Applying',done:`${cur.label} updated`,fail:'The balance change failed',
   subtitle:u.username||`#${u.id}`,
   confirm:{tone:'primary',icon:'bolt',kicker:'BALANCE CHANGE',title:`Apply this ${cur.label} change?`,
    message:'The adjustment is written to the ledger with your reason attached.',confirmText:'Apply change',
    facts:[['Account',`${u.username||'User'} · #${u.id}`],[cur.label,Number(cur.balance||0).toLocaleString()],['Change',String(data.amount||'0')]]},
   task:()=>dashboardPost('api/balance.php',{operation:'adjust',app:'learnify',user_id:u.id,currency:cur.key,amount:data.amount,reason:data.reason},usersConfig.csrf),
  });
  if(!outcome.ok){if(outcome.error){message.textContent=outcome.error.message;message.className='form-message error';}return;}
  BAL_STATE.list=outcome.result.currencies||BAL_STATE.list;
  paintBalancePanel(document.getElementById('userActionWorkspace'));
  await loadDashboardUsers();
 }
 /* Withdrawing is not a balance adjustment, so it is deliberately NOT part of
    the balance panel and has no service of its own. It posts to the same
    api/company-users.php the Waiz Company directory uses, which debits the
    balance, writes an already-settled row into redeem_transactions and records
    an audit entry — so there is one money path, one set of minimums and one
    audit trail no matter which page the operator started from.

    The minimums are read from that API rather than hard-coded here: they come
    from the app's own live settings, so a limit changed in Rewards changes this
    form too and the two can never disagree. */
 async function loadWithdrawPanel(box,u){
  const close='<button type="button" class="workspace-close" data-workspace-close aria-label="Close panel">×</button>';
  box.innerHTML=`${close}${panelHead('₱','balance','Withdraw balance','Reading balances and withdrawal limits…')}<div class="wz-panel-body"><div class="directory-loading"><span></span>Loading…</div></div>`;
  box.querySelector('[data-workspace-close]')?.addEventListener('click',()=>{box.hidden=true;box.classList.remove('bot-dialog');});
  try{
   const response=await fetch(`api/company-users.php?app=learnify&user_id=${Number(u.id)}`,{headers:{Accept:'application/json'}});
   const result=await response.json();
   if(!response.ok||!result.success)throw new Error(result.message||'Could not read this account.');
   paintWithdrawPanel(box,result.data);
  }catch(error){
   const body=box.querySelector('.wz-panel-body');
   if(body)body.innerHTML=`<div class="notice danger">${escapeHtml(error.message)}</div>`;
  }
 }
 function paintWithdrawPanel(box,account){
  const close='<button type="button" class="workspace-close" data-workspace-close aria-label="Close panel">×</button>';
  const currencies=account.currencies||[];
  const options=currencies.map(c=>`<option value="${escapeHtml(c.key)}">${escapeHtml(c.label)} · ${Number(c.balance||0).toLocaleString()} available</option>`).join('');
  const methods=(account.wallet_methods||[]).map(m=>`<option>${escapeHtml(m)}</option>`).join('');
  box.innerHTML=`${close}${panelHead('₱','balance','Withdraw balance','Approved on the spot and shown in the app’s live withdrawals.')}
   <div class="wz-panel-body">
    <form data-withdraw-form>
     <div class="form-grid two">
      <label>From balance<select name="source">${options}</select></label>
      <label>Amount<input name="amount" type="number" required autocomplete="off"></label>
      <label>Wallet method<select name="method">${methods}</select></label>
     </div>
     <p class="wz-bot-log" data-withdraw-note></p>
     <button class="button primary" type="submit">Withdraw and approve</button>
     <div class="form-message"></div>
    </form>
   </div>`;
  box.querySelector('[data-workspace-close]')?.addEventListener('click',()=>{box.hidden=true;box.classList.remove('bot-dialog');});
  const form=box.querySelector('[data-withdraw-form]'),source=form.elements.source,amount=form.elements.amount;
  const note=form.querySelector('[data-withdraw-note]'),submit=form.querySelector('button[type=submit]');
  function syncMinimum(){
   const c=currencies.find(x=>x.key===source.value)||{},balance=Number(c.balance||0);
   amount.min=c.key==='points'?'1':'0.01';amount.step=c.key==='points'?'1':'0.01';
   amount.placeholder='Enter amount';
   note.textContent=balance>0?`${balance.toLocaleString()} ${c.label} available.`:'No available balance.';
   submit.disabled=balance<=0;
  }
  source.onchange=syncMinimum;syncMinimum();
  form.onsubmit=event=>submitWithdrawal(event,account);
 }
 async function submitWithdrawal(event,account){
  event.preventDefault();
  const form=event.currentTarget,message=form.querySelector('.form-message'),data=Object.fromEntries(new FormData(form));
  const currency=(account.currencies||[]).find(c=>c.key===data.source)||{};
  message.textContent='';message.className='form-message';
  const outcome=await WaizUX.run({
   trigger:event.submitter,label:'Withdrawing',done:'Withdrawal approved',fail:'The withdrawal was not created',
   subtitle:account.username||`#${account.id}`,
   confirm:{tone:'danger',icon:'wallet',kicker:'BALANCE DEBIT',title:'Withdraw and approve now?',
    message:'This deducts the balance immediately and records an approved withdrawal that appears in the app’s live withdrawals.',
    confirmText:'Withdraw and approve',
    facts:[['Account',`${account.username||'User'} · #${account.id}`],['Balance',currency.label||data.source],['Amount',String(data.amount||'0')],['Wallet',String(data.method||'')]]},
   task:()=>dashboardPost('api/company-users.php',{action:'approved_withdrawal',app:'learnify',user_id:account.id,source:data.source,amount:data.amount,method:data.method},usersConfig.csrf),
  });
  if(!outcome.ok){if(outcome.error){message.textContent=outcome.error.message;message.className='form-message error';}return;}
  // Repaint from what the server returned, never from local arithmetic.
  const fresh=outcome.result.data||account;
  paintWithdrawPanel(document.getElementById('userActionWorkspace'),fresh);
  if(userState.detail)userState.detail=await userApi(`?action=detail&id=${Number(account.id)}`);
  await loadDashboardUsers();
 }
 function showUserPanel(type){
  const u=userState.detail?.user,box=document.getElementById('userActionWorkspace');if(!u)return;
  box.hidden=false;box.dataset.panel=type;box.classList.toggle('bot-dialog',type==='autobot');
  const close='<button type="button" class="workspace-close" data-workspace-close aria-label="Close panel">×</button>';
  if(type==='balance'){
   BAL_STATE.list=u.balances||[];BAL_STATE.currency=null;
   paintBalancePanel(box);box.scrollIntoView({behavior:'smooth',block:'nearest'});return;
  }
  if(type==='withdraw'){
   loadWithdrawPanel(box,u);box.scrollIntoView({behavior:'smooth',block:'nearest'});return;
  }
  if(type==='password'){
   box.innerHTML=`${close}${panelHead('K','key','Reset password',`Set a secure replacement for ${escapeHtml(u.username||'this account')}.`)}
    <div class="wz-panel-body"><form data-user-action-form="reset_password">
     <div class="form-grid two">
      <label>User ID<input value="${Number(u.id)}" readonly tabindex="-1"></label>
      <label>New password <i class="req">min 6</i><span class="wz-reveal"><input name="password" type="password" minlength="6" required autocomplete="new-password" placeholder="••••••"><button type="button" data-reveal>Show</button></span></label>
     </div>
     <button class="button primary" type="submit">Reset password</button><div class="form-message"></div>
    </form></div>`;
  }else if(type==='status'){
   box.innerHTML=`${close}${panelHead('S','status',u.status==='active'?'Suspend account':'Restore account',`Current database status: ${escapeHtml(u.status)}`)}
    <div class="wz-panel-body"><form data-user-action-form="toggle_status">
     <label>Admin comment<input name="comment" maxlength="240" placeholder="Optional reason shown to the user"></label>
     <button class="button ${u.status==='active'?'danger-button':'primary'}" type="submit">${u.status==='active'?'Suspend user':'Restore access'}</button><div class="form-message"></div>
    </form></div>`;
  }else if(type==='delete'){
   box.innerHTML=`${close}${panelHead('D','delete','Delete account permanently','This removes user data and uploaded files. It cannot be undone.')}
    <div class="wz-panel-body"><form data-user-action-form="delete_user">
     <label>Type <b>${escapeHtml(u.username)}</b> to confirm<input name="confirmation" required autocomplete="off"></label>
     <button class="button danger-button" type="submit">Delete user permanently</button><div class="form-message"></div>
    </form></div>`;
  }else if(type==='botdm'){
   const tg=String(u.telegram_user_id||'');
   if(!tg){
    // No Telegram link means no chat to deliver into. Say that plainly rather
    // than offering a form that could only ever fail.
    box.innerHTML=`${close}${panelHead('◈','bot','Bot message','This account has no Telegram link.')}
     <div class="wz-panel-body"><p class="empty">A bot can only message an account that has signed in through Telegram. This user has never linked one, so there is no chat to send to.</p></div>`;
   }else{
    box.innerHTML=`${close}${panelHead('◈','bot','Bot message',`Delivered by the bot straight to ${escapeHtml(u.username||'this user')}.`)}
     <div class="wz-panel-body"><form data-botdm-form>
      <div class="form-grid two">
       <label>Send with<select name="bot" id="botdmBot"><option value="">Loading bots…</option></select></label>
       <label>Telegram ID<input value="${escapeHtml(tg)}" readonly tabindex="-1"></label>
      </div>
      <label>Title <i class="req">required</i><input name="title" maxlength="120" required placeholder="Shown in bold at the top"></label>
      <label>Message <i class="req">required</i><textarea name="message" rows="4" maxlength="3500" required placeholder="What this user should read."></textarea></label>
      <label>Images or videos <small class="wz-hint">optional · Media <span data-dm-media-count>0/5</span></small>
       <span class="wz-dm-upload"><input name="media" type="file" accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm" multiple><i>＋</i><span><b>Add media</b><small>Images 10 MB · videos 25 MB · up to 5</small></span></span>
      </label>
      <div class="wz-dm-media-list" data-botdm-media-list hidden></div>
      <div class="form-grid two">
       <label>Button action<select name="button1_type" id="botdmButtonType"><option value="open_app">Open app</option><option value="share_invite">Share invite</option><option value="link">Link</option></select></label>
       <label>Button text <small class="wz-hint">optional</small><input name="button1_text" maxlength="60" placeholder="Open app"></label>
       <label id="botdmButtonUrlWrap" hidden>Button link<input name="button1_url" type="url" maxlength="300" placeholder="https://…"></label>
      </div>
      <div class="wz-dm-preview" id="botdmPreview"></div>
      <button class="button primary" type="submit">Send to this user</button>
      <div class="form-message"></div>
     </form></div>`;
    loadBotdmBots();
    const form=box.querySelector('[data-botdm-form]');
    const repaint=()=>paintDmPreview(form,u);
    form.querySelectorAll('input,textarea,select').forEach(el=>{el.addEventListener('input',repaint);el.addEventListener('change',()=>{if(el.name==='button1_type')form.querySelector('#botdmButtonUrlWrap').hidden=el.value!=='link';repaint();});});
    form.querySelector('#botdmButtonUrlWrap').hidden=form.elements.button1_type.value!=='link';
    form.elements.media?.addEventListener('change',()=>{paintBotDmMedia(form);repaint();});paintBotDmMedia(form);
    repaint();
    form.addEventListener('submit',ev=>submitBotDm(ev,u));
   }
   box.scrollIntoView({behavior:'smooth',block:'nearest'});
   box.querySelector('[data-workspace-close]')?.addEventListener('click',()=>{box.hidden=true;box.classList.remove('bot-dialog');});
   return;
  }else if(type==='activities'){
   paintActivitiesPanel(box);box.scrollIntoView({behavior:'smooth',block:'nearest'});return;
  }else if(type==='autobot'){
   // One group per ranking. Each group stops by itself when its ranking closes.
   const a=u.autobot||{},n=v=>Number(v||0),on=k=>n(a[k+'_amount'])>0&&n(a[k+'_hours'])>0;
   const row=([label,key,icon,step])=>`<tr><th><img class="wz-coin" src="${icon}" alt="">${label}</th>
     <td><input name="${key}_amount" type="number" min="0" step="${step||'1'}" value="${n(a[key+'_amount'])}" aria-label="${label} amount"></td>
     <td><input name="${key}_hours" type="number" min="0" max="720" value="${n(a[key+'_hours'])}" aria-label="${label} repeat hours"></td></tr>`;
   const table=rows=>`<table class="wz-bot-table"><thead><tr><th>Drop</th><th>Amount</th><th>Every (hours)</th></tr></thead><tbody>${rows.map(row).join('')}</tbody></table>`;
   const state=(live,set)=>live?'<span class="wz-bot-state on">Running</span>':`<span class="wz-bot-state">${set?'Off · save to run again':'Off'}</span>`;
   const other=['points','xp','wc','invites'].some(on);
   const last=['points_last_at','keys_last_at','xp_last_at','wc_last_at','invites_last_at','friends_last_at'].map(k=>a[k]).filter(Boolean).sort().pop();
   box.innerHTML=`${close}${panelHead('A','bot','Auto Bot','Ranking drips for this account. Each stops by itself when its ranking closes.')}
    <div class="wz-panel-body"><form data-user-action-form="save_autobot">
     <p class="wz-bot-note">Switch each schedule independently. Saving starts only the enabled groups.</p>
     ${a.ended_note?`<p class="wz-bot-ended">${escapeHtml(a.ended_note)}</p>`:''}
     <section class="wz-bot-group"><header><b>Weekly Ranking</b><small>${escapeHtml(a.week_label||'This week')}</small><label class="wz-switch"><input name="weekly_enabled" type="checkbox" value="1" ${n(a.weekly_enabled)&&a.week_live?'checked':''}><i></i><span>${n(a.weekly_enabled)&&a.week_live?'Running':'Off'}</span></label></header>
      ${table([['My ranking answers','keys','../learnify/images/icons/ranking.ico']])}
      <p class="wz-bot-note">Correct answers on this account's Weekly Ranking. Added this week: <b>${n(a.week_bot_answers).toLocaleString()}</b></p></section>
     <section class="wz-bot-group"><header><b>Other weekly drops</b><small>Stop when the Weekly Ranking closes</small><label class="wz-switch"><input name="other_enabled" type="checkbox" value="1" ${n(a.other_enabled)&&a.week_live?'checked':''}><i></i><span>${n(a.other_enabled)&&a.week_live?'Running':'Off'}</span></label></header>
      ${table([['Points','points','../learnify/images/icons/point.ico'],['XP','xp','../learnify/images/icons/Achievements.ico'],['Waiz Cash','wc','../learnify/images/icons/waizcash.ico','0.01']])}</section>
     <p class="wz-bot-log">${last?`Last drop delivered ${escapeHtml(formatDashboardDate(last))}.`:'No drops delivered yet.'}</p>
     <button class="button primary" type="submit">Save Auto Bot</button><div class="form-message"></div>
    </form></div>`;
  }
  if(type!=='autobot')box.scrollIntoView({behavior:'smooth',block:'nearest'});
  else box.querySelector('[data-workspace-close]')?.focus();
  box.querySelector('[data-workspace-close]')?.addEventListener('click',()=>{box.hidden=true;box.classList.remove('bot-dialog');});
  box.querySelector('[data-reveal]')?.addEventListener('click',e=>{
   const input=e.currentTarget.previousElementSibling;
   const shown=input.type==='text';input.type=shown?'password':'text';e.currentTarget.textContent=shown?'Show':'Hide';});
  box.querySelector('form')?.addEventListener('submit',submitUserAction);
  if(type==='autobot')box.querySelectorAll('.wz-bot-group .wz-switch input').forEach(input=>input.addEventListener('change',()=>{input.parentElement.querySelector('span').textContent=input.checked?'On · unsaved':'Off · unsaved';}));
 }

 function paintBotDmMedia(form){
  const list=form.querySelector('[data-botdm-media-list]'),count=form.querySelector('[data-dm-media-count]'),files=Array.from(form.elements.media?.files||[]);
  if(count)count.textContent=Math.min(files.length,5)+'/5';
  if(!list)return;list.hidden=!files.length;
  list.innerHTML=files.slice(0,5).map((file,i)=>{const video=file.type.startsWith('video/');return `<span>${video?'▶':'▧'}<b>${escapeHtml(file.name)}</b><small>${(file.size/1048576).toFixed(1)} MB</small></span>`}).join('');
 }
  /* The bot list comes from the same registry the Bot Broadcast page reads, so
    a bot without a token is offered but disabled in both places. */
 let BOTDM_BOTS=null;
 async function loadBotdmBots(){
  const sel=document.getElementById('botdmBot');
  if(!sel)return;
  if(!BOTDM_BOTS){
   const fd=new FormData();fd.append('admin_action','telegram_subscriber_stats');
   try{
    const r=await fetch('../dashboard.php',{method:'POST',body:fd,credentials:'same-origin'});
    const j=await r.json();BOTDM_BOTS=j&&j.bots?j.bots:[];
   }catch(_){BOTDM_BOTS=[];}
  }
  sel.innerHTML=BOTDM_BOTS.length
   ? BOTDM_BOTS.map(b=>`<option value="${escapeHtml(b.slug)}"${b.ready?'':' disabled'}>${escapeHtml(b.label)} · @${escapeHtml(b.username)}${b.ready?'':' (no token)'}</option>`).join('')
   : '<option value="">No bot configured</option>';
 }

 /* What Telegram will actually render, drawn before it is sent. */
 function paintDmPreview(form,u){
  const box=form.querySelector('#botdmPreview');
  if(!box)return;
  const d=Object.fromEntries(new FormData(form));
  const title=String(d.title||'').trim(), body=String(d.message||'').trim();
  const btn=String(d.button1_text||'').trim(), url=String(d.button1_url||'').trim(), type=String(d.button1_type||'link');
  (form._dmUrls||[]).forEach(v=>URL.revokeObjectURL(v));form._dmUrls=[];
  const media=Array.from(form.elements.media?.files||[]).slice(0,5).map(file=>{const src=URL.createObjectURL(file);form._dmUrls.push(src);return file.type.startsWith('video/')?`<video class="wz-dm-media" src="${src}" controls muted></video>`:`<img class="wz-dm-media" src="${src}" alt="${escapeHtml(file.name)}">`}).join('');
  box.innerHTML=`<span class="wz-dm-label">Preview</span>
   <div class="wz-dm-bubble">
    ${media}
    ${title?`<b>${escapeHtml(title)}</b>`:'<b class="wz-dm-ghost">Title</b>'}
    <p>${body?escapeHtml(body).replace(/\n/g,'<br>'):'<span class="wz-dm-ghost">Your message appears here.</span>'}</p>
    ${btn?`<span class="wz-dm-btn">${escapeHtml(btn)}${type==='link'&&!url?' <i>(no link)</i>':''}</span>`:''}
   </div>
   <small class="wz-dm-to">→ ${escapeHtml(u.username||'user')} · Telegram ${escapeHtml(String(u.telegram_user_id||''))}</small>`;
 }

 async function submitBotDm(event,u){
  event.preventDefault();
  const form=event.currentTarget,message=form.querySelector('.form-message');
  const d=Object.fromEntries(new FormData(form));
  message.textContent='';message.className='form-message';
  if(!String(d.title||'').trim()||!String(d.message||'').trim()){
   message.textContent='A title and a message are both required.';message.className='form-message error';return;
  }
  // A button with no link would render as a dead control in Telegram.
  if(String(d.button1_type||'link')==='link'&&String(d.button1_text||'').trim()&&!String(d.button1_url||'').trim()){
   message.textContent='That button needs a link, or clear its text.';message.className='form-message error';return;
  }
  const media=Array.from(form.elements.media?.files||[]);
  if(media.length>5){message.textContent='Choose up to 5 images or videos.';message.className='form-message error';return;}
  const allowed=['image/jpeg','image/png','image/webp','image/gif','video/mp4','video/webm'];
  const bad=media.find(file=>!allowed.includes(file.type)||(file.type.startsWith('video/')?file.size>25*1024*1024:file.size>10*1024*1024));
  if(bad){message.textContent='Use JPG, PNG, WebP or GIF up to 10 MB, or MP4/WebM up to 25 MB.';message.className='form-message error';return;}
  const outcome=await WaizUX.run({
   trigger:event.submitter,label:'Sending',done:'Message sent',fail:'The bot could not deliver that',
   subtitle:u.username||`#${u.id}`,
   confirm:{tone:'primary',icon:'bolt',kicker:'BOT MESSAGE',title:'Send this to one user?',
    message:'It is delivered by the bot to this account only, and appears in the Bot Broadcast history.',
    confirmText:'Send message',
    facts:[['To',`${u.username||'User'} · #${u.id}`],['Telegram',String(u.telegram_user_id||'')],['Title',String(d.title||'')]]},
   task:async()=>{
    // Same action, same queue and worker as the Bot Broadcast page — this is
    // its one-person mode, not a second delivery path.
    const fd=new FormData();
    fd.append('admin_action','telegram_user_broadcast_save');
    fd.append('bot',String(d.bot||''));
    fd.append('title',String(d.title||''));
    fd.append('message',String(d.message||''));
    fd.append('target_telegram_id',String(u.telegram_user_id||''));
    fd.append('target_label',String(u.username||('#'+u.id)));
    if(String(d.button1_text||'').trim()){
     fd.append('button1_type',String(d.button1_type||'link'));
     fd.append('button1_text',String(d.button1_text));
     fd.append('button1_url',String(d.button1_url));
    }
    media.forEach(file=>fd.append('media[]',file,file.name));
    const r=await fetch('../dashboard.php',{method:'POST',body:fd,credentials:'same-origin'});
    const j=await r.json().catch(()=>({success:false,message:'Unexpected response from the dashboard.'}));
    if(!j.success)throw new Error(j.message||'The bot could not deliver that.');
    return j;},
  });
  if(!outcome.ok){if(outcome.error){message.textContent=outcome.error.message;message.className='form-message error';}return;}
  message.textContent=outcome.result?.message||'Sent.';message.className='form-message success';
  form.querySelector('[name=title]').value='';
  form.querySelector('[name=message]').value='';
  if(form.elements.media)form.elements.media.value='';
  paintBotDmMedia(form);
  paintDmPreview(form,u);
 }
/* Four ledgers, four tabs. Stacking them was what made this modal scroll. */
 const ACT_STATE={tab:'summary'};
 function paintActivitiesPanel(box){
  const d=userState.detail,u=d.user,s=d.summary||{},close='<button type="button" class="workspace-close" data-workspace-close aria-label="Close panel">×</button>';
  const money=v=>Number(v||0).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});
  const tabs=[['summary','Summary'],['points','Points'],['redeem','Redeem'],['cash','Waiz Cash']];
  let inner='';
  if(ACT_STATE.tab==='summary'){
   inner=`<div class="wz-stat-grid">
    ${[['Points earned',Number(s.earned||0).toLocaleString(),'../learnify/images/icons/point.ico'],
       ['Points spent',Number(s.spent||0).toLocaleString(),'../learnify/images/icons/point.ico'],
       ['Redeem requests',Number(s.redeems||0).toLocaleString(),'../learnify/images/icons/waizcash.ico'],
       ['Pending payouts',Number(s.pending||0).toLocaleString(),'../learnify/images/icons/waizcash.ico'],
       ['Quiz correct',Number(u.quiz_correct||0).toLocaleString(),'../learnify/images/icons/quiz.ico'],
       ['Lifetime ads',Number(u.total_ads_watched||0).toLocaleString(),'../learnify/images/icons/chest.ico']]
     .map(([l,v,i])=>`<div><img src="${i}" alt=""><small>${l}</small><b>${v}</b></div>`).join('')}
   </div>`;
  }else if(ACT_STATE.tab==='points'){
   const rows=d.activities||[];
   inner=rows.length?`<div class="wz-ledger">${rows.map(r=>`<article><i class="${Number(r.points)>=0?'credit':'debit'}"></i><span><b>${escapeHtml(r.source||'Activity')}</b><small>${escapeHtml(r.detail||formatDashboardDate(r.created_at))}</small></span><strong class="${Number(r.points)>=0?'credit':'debit'}">${Number(r.points)>=0?'+':''}${Number(r.points).toLocaleString()}</strong></article>`).join('')}</div>`:'<p class="empty">No points activity.</p>';
  }else if(ACT_STATE.tab==='redeem'){
   const rows=d.redeems||[];
   inner=rows.length?`<div class="wz-ledger">${rows.map(r=>`<article><i class="${r.status==='completed'?'credit':r.status==='declined'?'debit':''}"></i><span><b>${escapeHtml(r.method||'Redeem')} · ${escapeHtml(r.acc_number||'—')}</b><small>${escapeHtml(formatDashboardDate(r.created_at))} · ${Number(r.points).toLocaleString()} pts</small></span><strong>${escapeHtml(r.currency||'PHP')} ${money(r.pesos)}<em class="rc-status ${escapeHtml(r.status)}">${escapeHtml(String(r.status).toUpperCase())}</em></strong></article>`).join('')}</div>`:'<p class="empty">No redeem requests.</p>';
  }else{
   const rows=d.cash||[];
   inner=rows.length?`<div class="wz-ledger">${rows.map(r=>`<article><i class="${Number(r.amount)>=0?'credit':'debit'}"></i><span><b>${escapeHtml(r.type||'Waiz Cash')}</b><small>${escapeHtml(r.description||formatDashboardDate(r.created_at))}</small></span><strong class="${Number(r.amount)>=0?'credit':'debit'}">${Number(r.amount)>=0?'+':''}${money(r.amount)}</strong></article>`).join('')}</div>`:'<p class="empty">No Waiz Cash record.</p>';
  }
  box.innerHTML=`${close}${panelHead('L','log','User activities','Each record on its own tab.')}
   <div class="wz-panel-body"><nav class="wz-tabs">${tabs.map(([k,l])=>`<button type="button" class="${ACT_STATE.tab===k?'on':''}" data-act-tab="${k}">${l}</button>`).join('')}</nav>${inner}</div>`;
  box.querySelectorAll('[data-act-tab]').forEach(b=>b.onclick=()=>{ACT_STATE.tab=b.dataset.actTab;paintActivitiesPanel(box);});
  box.querySelector('[data-workspace-close]')?.addEventListener('click',()=>{box.hidden=true;box.classList.remove('bot-dialog');});
 }
 /* Every account action states what it changes before it runs — balance edits
    and suspensions are audited, deletion is irreversible. */
 const USER_ACTION_COPY={
  adjust_points:{label:'Applying',done:'Balance updated',tone:'primary',icon:'bolt',kicker:'BALANCE CHANGE',title:'Apply this balance change?',message:'The adjustment is written to the points ledger with your note attached.',confirmText:'Apply change'},
  reset_password:{label:'Updating',done:'Password updated',tone:'warn',icon:'shield',kicker:'CREDENTIAL RESET',title:'Replace this password?',message:'The current password stops working immediately. Tell the user their new one through a channel you trust.',confirmText:'Update password'},
  toggle_status:{label:'Updating',done:'Account status changed',tone:'warn',icon:'alert',kicker:'ACCESS CONTROL',title:'Change this account status?',message:'Suspending blocks sign-in and earning right away. Restoring returns full access.',confirmText:'Change status'},
  save_autobot:{label:'Saving',done:'Auto Bot saved',tone:'primary',icon:'bolt',kicker:'AUTOMATION',title:null},
  delete_user:{label:'Deleting',done:'Account deleted',tone:'danger',icon:'trash',kicker:'PERMANENT DELETE',title:'Delete this account permanently?',message:'The account, its balances and its uploaded files are removed. Nothing about this can be undone.',confirmText:'Delete account',note:'There is no recovery path for a deleted account.'},
 };
 async function submitUserAction(event){
  event.preventDefault();
  const form=event.currentTarget,action=form.dataset.userActionForm,message=form.querySelector('.form-message'),payload=Object.fromEntries(new FormData(form)),user=userState.detail.user;
  const copy=USER_ACTION_COPY[action]||{label:'Saving',done:'Saved'};
  message.textContent='';message.className='form-message';
  const outcome=await WaizUX.run({
   trigger:event.submitter,
   label:copy.label,done:copy.done,fail:'The account action failed',
   subtitle:user.username||`#${user.id}`,
   confirm:copy.title?{tone:copy.tone,icon:copy.icon,kicker:copy.kicker,title:copy.title,message:copy.message,confirmText:copy.confirmText,note:copy.note||'',facts:[['Account',`${user.username||'User'} · #${user.id}`],['Balance',`${Number(user.points||0).toLocaleString()} pts`],...(action==='adjust_points'?[['Change',String(payload.amount||'0')]]:[])]}:null,
   task:()=>dashboardPost('api/users.php',{action,user_id:user.id,...payload},usersConfig.csrf),
  });
  if(!outcome.ok){if(outcome.error){message.textContent=outcome.error.message;message.className='form-message error';}return;}
  message.textContent=outcome.result?.message||'Saved.';message.className='form-message success';
  if(action==='delete_user'){setTimeout(()=>{closeDashModal(document.getElementById('userDetailModal'));loadDashboardUsers();},500);return;}
  if(outcome.result?.data){userState.detail=outcome.result.data;paintUserDetail();if(action==='save_autobot')showUserPanel('autobot');}
  await loadDashboardUsers();
 }
 document.querySelectorAll('[data-user-panel]').forEach(button=>button.onclick=()=>showUserPanel(button.dataset.userPanel));document.getElementById('chooseUserAvatar').onclick=()=>document.getElementById('userAvatarInput').click();document.getElementById('userAvatarInput').onchange=async event=>{
  const file=event.target.files?.[0];if(!file)return;
  if(file.size>5*1024*1024){WaizUX.alert({tone:'warn',icon:'alert',kicker:'FILE TOO LARGE',title:'Choose an image up to 5 MB',message:`That file is ${(file.size/1048576).toFixed(1)} MB. Resize it or pick a smaller photo.`});event.target.value='';return;}
  const form=new FormData();
  form.append('action','upload_avatar');form.append('user_id',userState.detail.user.id);form.append('csrf_token',usersConfig.csrf);form.append('avatar',file);
  await WaizUX.run({
    trigger:document.getElementById('chooseUserAvatar'),
    label:'Uploading',done:'Photo updated',fail:'Could not upload the photo',
    working:file.name,
    task:async()=>{const result=await WaizUX.request('api/users.php',{method:'POST',body:form,headers:{Accept:'application/json'}});userState.detail=result.data;paintUserDetail();await loadDashboardUsers();return result;},
  });
  event.target.value='';
};
 document.getElementById('dashboardUserSearchButton').onclick=()=>{userState.q=search.value.trim();userState.filter=filter.value;userState.page=1;loadDashboardUsers();};search.addEventListener('keydown',event=>{if(event.key==='Enter'){event.preventDefault();document.getElementById('dashboardUserSearchButton').click();}});filter.onchange=()=>{userState.filter=filter.value;userState.page=1;loadDashboardUsers();};document.getElementById('usersPrev').onclick=()=>{if(userState.page>1){userState.page--;loadDashboardUsers();}};document.getElementById('usersNext').onclick=()=>{if(userState.page<userState.pages){userState.page++;loadDashboardUsers();}};loadDashboardUsers();
}
};window.initializeDashboardPage();
