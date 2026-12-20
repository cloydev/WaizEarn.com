/* Recurring campaigns for the Managed accounts page. */
(() => {
  'use strict';
  window.ManagedAutomation={mount(opts){
    const host=opts.host, {esc,nf,ico}=window.CM;
    let app='learnify', data=null, revision=0, busy=false, dirty=false, loading=false;
    const drafts={};
    const stamp=value=>value?new Date(value.replace(' ','T')+'+08:00').toLocaleString(undefined,{timeZone:'Asia/Manila',month:'short',day:'numeric',hour:'numeric',minute:'2-digit'}):'—';
    const q=s=>host.querySelector(s);
    host.innerHTML=`<details class="ma-auto" open><summary><span class="maa-emblem">${ico('sparkle')}</span><span><small>RECURRING CAMPAIGNS</small><b>Weekly Auto Bot</b></span><span class="maa-summary">Random selection · Late starters · Weekly renewal</span></summary>
      <div class="maa-content"><div class="maa-top"><div class="maa-tabs" role="tablist" aria-label="Automation app"><button type="button" data-auto-app="learnify" role="tab">Learnify</button><button type="button" data-auto-app="hearnify" role="tab">Hearnify</button></div><span class="maa-state" data-auto-state>Loading</span><button type="button" class="cm-ib" data-auto-refresh aria-label="Refresh automation">${ico('sync')}</button></div>
      <div data-auto-message role="status"></div><div data-auto-stats class="maa-stats"></div>
      <form data-auto-form><div data-auto-fields></div><div class="maa-actions"><label class="maa-enable"><input type="checkbox" name="enabled"> Keep this campaign enabled every week</label><span data-auto-dirty></span><button type="button" class="cm-btn ghost" data-auto-pause>Pause campaign</button><button type="submit" class="cm-btn primary" data-auto-save>Save & enable</button></div></form>
      <div class="maa-roster"><header><div><b>This week’s selected accounts</b><small data-auto-period></small></div><small>Manila time · Recorded ranking drops</small></header><div data-auto-roster></div></div>
      <p class="maa-footnote">The campaign selects only active dummy accounts. Individual Auto Bots are reserved. Each new week gets a fresh random selection; scores stay in that week’s ranking records. Run the existing settlement jobs every minute for starts and drops while the apps are idle.</p></div></details>`;
    function integer(name,label,value,min=0,max=500){return `<label class="maa-field"><span>${esc(label)}</span><input type="number" name="${name}" value="${Number(value)}" min="${min}" max="${max}" step="1" required></label>`;}
    function range(board,key,label,g,min=1,max=1000000){return `<fieldset class="maa-range"><legend>${esc(label)}</legend>${integer(board+'.'+key+'min','From',g[key+'min'],min,max)}<span>→</span>${integer(board+'.'+key+'max','To',g[key+'max'],min,max)}</fieldset>`;}
    function fields(cfg){
      const hf=app==='hearnify', unit=hf?'Score':'Correct answers', max=hf?1000000:10000;
      q('[data-auto-fields]').innerHTML=`<div class="maa-selection"><div><span class="maa-eyebrow">01 · SELECT THE GROUP</span><h3>A new lineup, every Monday</h3><p>Late starters are part of the total selected count. They join on the selected days at a higher pace.</p></div><div class="maa-selection-fields">${integer('count','Total random accounts',cfg.count,1)}${integer('late_count','Of those, late starters',cfg.late_count)}${integer('late_day_min','Earliest late start day',cfg.late_day_min,2,6)}${integer('late_day_max','Latest late start day',cfg.late_day_max,2,6)}<small>Day 1 is Monday · Day 2 Tuesday · Day 3 Wednesday</small></div></div>
        <div class="maa-board-grid">${['solo'].map((board,i)=>{const g=cfg[board];return `<section class="maa-board"><header><span><small>0${i+2} · SOLO RANKING</small><b>${hf?'Pulse · Solo':'Weekly Solo'}</b></span><label class="maa-board-toggle"><input type="checkbox" name="${board}.enabled" ${g.enabled?'checked':''}> Enabled</label></header>
          ${range(board,'','Regular starters · '+unit+' per drop',g,1,max)}${range(board,'late_','Late starters · '+unit+' per drop',g,1,max)}${range(board,'hours_','Random interval · hours',g,1,24)}${hf?range(board,'runs_','Runs per drop',g,1,50):''}
          <p>Drops add ranking activity; the configured rank prize is paid when the week settles.</p></section>`;}).join('')}</div>`;
      q('[name="enabled"]').checked=!!cfg.enabled;
      q('[data-auto-save]').textContent=cfg.enabled?'Save campaign settings':'Save campaign';
      dirty=false;showDirty();
    }
    function readForm(){const cfg={solo:{},friends:{...data?.config?.friends,enabled:0}};for(const el of q('form').elements){if(!el.name)continue;const value=el.type==='checkbox'?(el.checked?1:0):Number(el.value);const bits=el.name.split('.');if(bits.length===2)cfg[bits[0]][bits[1]]=value;else cfg[el.name]=value;}
      // Learnify has no runs; hidden defaults retain a valid common contract.
      for(const board of ['solo','friends'])for(const key of ['runs_min','runs_max','invites_min','invites_max'])if(cfg[board][key]===undefined)cfg[board][key]=data?.config?.[board]?.[key]??1;
      return cfg;
    }
    function showDirty(){q('[data-auto-dirty]').textContent=dirty?'Unsaved changes':'';}
    function message(text,bad=false){const el=q('[data-auto-message]');el.className=text?'maa-message '+(bad?'bad':''):'';el.textContent=text;}
    function paint(){
      const c=data.config,w=data.week,rows=data.rows||[],ids=new Set(rows.map(r=>r.user_id)),queued=new Set(rows.filter(r=>r.status==='active'&&!Number(r.sequence)).map(r=>r.user_id));
      q('[data-auto-state]').textContent=c.enabled?'Renews every Monday':'Paused';q('[data-auto-state]').classList.toggle('on',!!c.enabled);
      q('[data-auto-period]').textContent=data.week_label+' · '+data.week_key;
      q('[data-auto-pause]').disabled=!c.enabled||busy;
      q('[data-auto-stats]').innerHTML=[['Available',data.eligible,'active dummy accounts'],['Selected',w?w.selected:0,'unique accounts this week'],['Late starters',w?w.late_count:0,'part of the selected group'],['Scheduled',queued.size,'waiting for their first drop']].map(([label,n,sub])=>`<div><small>${label}</small><b>${nf(n)}</b><span>${esc(sub)}</span></div>`).join('');
      const now=Number(data.server_ts||Date.now()/1000)*1000;
      q('[data-auto-roster]').innerHTML=rows.length?`<div class="maa-table-wrap"><table><thead><tr><th>Account</th><th>Board / pace</th><th>Starts</th><th>Next drop</th><th>Recorded</th><th>Status</th></tr></thead><tbody>${rows.map(r=>{
        const future=new Date(r.start_at.replace(' ','T')+'+08:00').getTime()>now;
        const status=r.status==='active'?(future?'Scheduled':Number(r.sequence)?'Running':'Ready for first drop'):({paused:'Paused',complete:'Complete',cancelled:'Skipped'}[r.status]||r.status);
        return `<tr><td><button type="button" class="maa-account" data-auto-user="${Number(r.user_id)}">${esc(r.username||'Removed account')}<small>#${Number(r.user_id)}</small></button></td><td><b>${r.board==='solo'?'Solo':'Invite'}</b><small class="${Number(r.late_runner)?'late':''}">${Number(r.late_runner)?'Late starter':'Regular'} · ${nf(r.ranges.min)}–${nf(r.ranges.max)} / drop</small></td><td>${esc(stamp(r.start_at))}</td><td>${r.status==='active'?esc(stamp(r.next_at)):'—'}</td><td><b>${nf(r.score)} ${app==='learnify'?'answers':'score'}</b><small>${app==='hearnify'?nf(r.runs)+' runs · ':''}${r.board==='friends'?nf(r.invites)+' friends':nf(r.sequence)+' drops'}</small></td><td><span class="maa-roster-state ${r.status}">${esc(status)}</span>${r.note?`<small>${esc(r.note)}</small>`:''}</td></tr>`;}).join('')}</tbody></table></div>`:`<div class="maa-empty">${ico('sparkle')}<b>No weekly selection yet</b><span>Set the group size and ranges, enable the campaign, then save. Individual account settings stay available for accounts outside the campaign.</span></div>`;
      host.querySelectorAll('[data-auto-user]').forEach(b=>b.onclick=()=>opts.openAccount?.(app,Number(b.dataset.autoUser)));
      const warning=w&&Number(w.selected)<Number(w.requested)?`Only ${w.selected} of ${w.requested} accounts could be selected. Add active dummy accounts or review individual Auto Bots. `:'';
      const tick=data.last_tick?`Last processed ${stamp(data.last_tick)}. `:'';
      if(data.last_error)message('Processing needs attention: '+data.last_error,true);
      else message(warning+tick+(w?'This week’s selection and ranges are frozen. Saved changes apply to next week.':'The campaign keeps renewing until you pause it.'));
    }
    async function load(reset=false){const token=++revision;loading=true;q('[data-auto-save]').disabled=true;host.querySelectorAll('[data-auto-app]').forEach(b=>{const on=b.dataset.autoApp===app;b.setAttribute('aria-selected',on?'true':'false');b.classList.toggle('on',on);});
      try{const r=await CM.must(opts.api+'?view=automation&app='+app,{}, {method:'GET',timeout:30000});if(token!==revision)return;data=r.automation;if(reset||!q('[name="count"]')){fields(drafts[app]||data.config);dirty=!!drafts[app];showDirty();}paint();}
      catch(e){if(token===revision)message(e.message,true);}
      finally{if(token===revision){loading=false;q('[data-auto-save]').disabled=busy||data?.app!==app;}}
    }
    async function save(pause=false){if(busy||loading||!data||data.app!==app)return;if(!pause&&!q('form').reportValidity())return;busy=true;host.classList.add('is-saving');q('[data-auto-save]').disabled=true;
      try{const r=await CM.must(opts.api,{action:pause?'automation_pause':'automation_save',app,config:readForm(),csrf_token:opts.csrf},{csrf:opts.csrf,timeout:60000});data=r.automation;delete drafts[app];fields(data.config);paint();message(r.message);opts.onChange?.();}
      catch(e){message(e.message,true);}finally{busy=false;host.classList.remove('is-saving');q('[data-auto-save]').disabled=false;q('[data-auto-pause]').disabled=!data?.config?.enabled;}
    }
    host.querySelectorAll('[data-auto-app]').forEach(b=>b.onclick=()=>{if(busy||b.dataset.autoApp===app)return;if(dirty)drafts[app]=readForm();app=b.dataset.autoApp;load(true);});
    q('form').onsubmit=e=>{e.preventDefault();save();};q('form').oninput=()=>{dirty=true;showDirty();};
    q('[data-auto-pause]').onclick=()=>save(true);q('[data-auto-refresh]').onclick=()=>load();
    const timer=setInterval(()=>{if(!host.isConnected){clearInterval(timer);return;}if(!document.hidden&&!busy)load();},60000);
    load(true);
  }};
})();
