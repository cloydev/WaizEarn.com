(() => {
  const config = window.WAIZ_MANAGEMENT;
  if (!config) return;
  const endpoint = 'api/waizearn-management.php';
  const esc = (value) => { const node=document.createElement('div');node.textContent=String(value??'');return node.innerHTML; };
  async function request(action, data = {}, method = 'POST') {
    const payload = new URLSearchParams();
    Object.entries(data).forEach(([key,value]) => payload.set(key, typeof value === 'object' ? JSON.stringify(value) : String(value)));
    payload.set('action', action);
    let url=endpoint,options={method,headers:{Accept:'application/json'}};
    if(method==='GET'){url+='?'+payload.toString();}else{payload.set('csrf_token',config.csrf);options.headers['Content-Type']='application/x-www-form-urlencoded;charset=UTF-8';options.body=payload;}
    const response=await fetch(url,options),result=await response.json().catch(()=>({}));
    if(!response.ok||!result.success)throw new Error(result.message||result.error?.message||'The action could not be completed.');
    return result;
  }
  function setMessage(form,text,error=false){const el=form?.querySelector('.form-message');if(!el)return;el.textContent=text;el.className='form-message '+(error?'error':'success');}
  function formObject(form){return Object.fromEntries(new FormData(form));}
  if(config.page==='quiz')document.getElementById('quizEditor')?.setAttribute('data-waiz-form','quiz_save');

  document.querySelectorAll('[data-waiz-form]').forEach(form=>form.addEventListener('submit',async event=>{
    event.preventDefault();
    /* Payload shaping can throw (e.g. "season start must be a Monday") before
       any request goes out — build it first so validation surfaces cleanly. */
    let action=form.dataset.waizForm,payload;
    try{
      const input=formObject(form);payload=input;
      if(action==='exam_settings')payload=examSettingsPayload(form);
      if(action==='quiz_save')payload={question_data:quizPayload(form)};
      if(action==='exam_question_save'&&input.type==='multiple_choice')payload={...input,answer:form.querySelector('[name="correct_choice"]:checked')?.value||''};
    }catch(error){setMessage(form,error.message,true);WaizUX.fail(error,'Check this form');return;}
    const outcome=await WaizUX.run({
      trigger:event.submitter,
      label:'Saving',done:'Changes saved',fail:'Could not save these settings',
      task:()=>request(action,payload),
      after:'refresh',
    });
    if(outcome.ok)setMessage(form,outcome.result?.message||'Saved.');
    else if(outcome.error)setMessage(form,outcome.error.message,true);
  }));

  document.querySelectorAll('[data-waiz-action]').forEach(button=>button.addEventListener('click',()=>{
    const action=button.dataset.waizAction,data={};
    for(const [key,value] of Object.entries(button.dataset)){if(key!=='waizAction'&&key!=='confirm')data[key.replace(/[A-Z]/g,m=>'_'+m.toLowerCase())]=value;}
    WaizUX.run({
      trigger:button,scope:button.closest('tr, article, .panel'),
      label:'Working',done:'Done',fail:'The action could not be completed',
      confirm:button.dataset.confirm?{tone:'warn',icon:'alert',kicker:'CONFIRM ACTION',title:button.dataset.confirm,confirmText:'Yes, continue'}:null,
      task:async()=>{const result=await request(action,data);return {message:result.message||''};},
      after:action==='exam_announcement'?null:'refresh',
    });
  }));

  
  function examSettingsPayload(form){const fd=new FormData(form),rewards={},banks={};for(let rank=1;rank<=3;rank++)rewards[rank]={points:+fd.get(`reward_${rank}_points`),xp:+fd.get(`reward_${rank}_xp`),wc:+fd.get(`reward_${rank}_wc`)};['easy','starter','challenger','hard'].forEach(bank=>banks[bank]={enabled:form.elements[`bank_${bank}_enabled`].checked?1:0,multiple_choice:+fd.get(`bank_${bank}_mc`),identification:+fd.get(`bank_${bank}_id`)});return{active:form.elements.active.checked?1:0,topic:fd.get('topic'),timer_minutes:fd.get('timer_minutes'),per_question_seconds:fd.get('per_question_seconds'),points_per_question:fd.get('points_per_question'),top_rewards:rewards,composition:{include_manual:form.elements.include_manual.checked?1:0,banks}};}

  const quizState={page:1,pages:Number(config.quiz?.pages||1),rows:config.quiz?.rows||[],search:'',bank:'',type:''};
  function quizPaint(data=config.quiz){if(!data)return;quizState.rows=data.rows||[];quizState.page=Number(data.page||1);quizState.pages=Number(data.pages||1);const body=document.getElementById('quizRows');if(!body)return;body.innerHTML=quizState.rows.length?quizState.rows.map(row=>`<tr><td><b>${esc(row.question)}</b><small>${esc(row.category||'Uncategorized')} · #${row.id}</small></td><td><span class="content-tag">${esc(data.banks?.[row.bank]||row.bank)}</span></td><td>${esc(data.types?.[row.type]||row.type)}</td><td><b>${esc(row.answer_text||row.answer)}</b></td><td><span class="status ${Number(row.active)?'sent':'cancelled'}">${Number(row.active)?'Active':'Inactive'}</span></td><td><div class="table-actions"><button class="button ghost" data-quiz-edit="${row.id}">Edit</button><button class="button ghost danger-text" data-quiz-delete="${row.id}">Delete</button></div></td></tr>`).join(''):'<tr><td colspan="6" class="empty-cell">No matching questions.</td></tr>';document.getElementById('quizTotal').textContent=Number(data.total||0).toLocaleString();document.getElementById('quizPage').textContent=`${quizState.page} / ${quizState.pages}`;document.getElementById('quizPageSummary').textContent=`${Number(data.total||0).toLocaleString()} matching questions`;document.getElementById('quizPrev').disabled=quizState.page<=1;document.getElementById('quizNext').disabled=quizState.page>=quizState.pages;body.querySelectorAll('[data-quiz-edit]').forEach(b=>b.onclick=()=>quizOpen(Number(b.dataset.quizEdit)));body.querySelectorAll('[data-quiz-delete]').forEach(b=>b.onclick=()=>quizDelete(Number(b.dataset.quizDelete),b));}
  async function quizLoad(){try{quizPaint(await request('quiz_list',{page:quizState.page,per_page:25,search:quizState.search,bank:quizState.bank,type:quizState.type},'GET'));}catch(error){WaizUX.fail(error,'Could not load the quiz bank');}}
  function quizMode(){const form=document.getElementById('quizEditor'),type=form?.elements.type.value,choice=['multiple_choice','true_false'].includes(type),truth=type==='true_false';form?.querySelector('[data-quiz-choices]')?.toggleAttribute('hidden',!choice);form?.querySelector('[data-quiz-answer]')?.toggleAttribute('hidden',choice);['A','B','C','D','E','F'].forEach((letter,index)=>{const input=form?.elements[`choice_${letter}`],row=input?.closest('label');if(!input||!row)return;row.hidden=truth&&index>1;input.disabled=truth;if(truth&&index<2)input.value=index===0?'True':'False';});}
  function quizOpen(id=0){const form=document.getElementById('quizEditor'),row=quizState.rows.find(x=>Number(x.id)===id);form.reset();form.elements.id.value=row?.id||0;form.elements.type.value=row?.type||'multiple_choice';form.elements.bank.value=row?.bank||'global_easy';form.elements.category.value=row?.category||'';form.elements.question.value=row?.question||'';form.elements.active.checked=row?Number(row.active)===1:true;form.elements.answer.value=row&&!['multiple_choice','true_false'].includes(row.type)?row.answer:'';for(const letter of ['A','B','C','D','E','F']){form.elements[`choice_${letter}`].value=row?.choices?.[letter]||'';const radio=form.querySelector(`[name="correct_choice"][value="${letter}"]`);if(radio)radio.checked=row?.answer===letter;}document.getElementById('quizEditorTitle').textContent=row?'Edit question':'Add question';quizMode();window.openDashModal?.('quizEditorModal');}
  function quizPayload(form){const fd=new FormData(form),type=fd.get('type'),choices=['A','B','C','D','E','F'].map(x=>fd.get(`choice_${x}`)).filter(Boolean);return{id:+fd.get('id'),type,bank:fd.get('bank'),category:fd.get('category'),question:fd.get('question'),active:form.elements.active.checked?1:0,choices,answer:['multiple_choice','true_false'].includes(type)?(fd.get('correct_choice')||''):fd.get('answer')};}
  function quizDelete(id,trigger){
    const row=quizState.rows.find(x=>Number(x.id)===Number(id));
    return WaizUX.run({
      trigger,scope:trigger?.closest('tr'),
      label:'Deleting',done:'Question deleted',fail:'Could not delete the question',
      confirm:{
        tone:'danger',icon:'trash',kicker:'PERMANENT DELETE',
        title:'Delete this quiz question?',
        message:'The question is removed from its bank immediately. Answers already recorded are unaffected.',
        confirmText:'Delete question',
        facts:row?[['Question',String(row.question||'').slice(0,80)],['Bank',row.bank||'—'],['ID',String(row.id)]]:[],
      },
      task:()=>request('quiz_delete',{id}),
      after:async()=>{if(trigger)await WaizUX.exitElement(trigger.closest('tr'));await quizLoad();},
    });
  }
  if(config.page==='quiz'){quizPaint();document.querySelector('[data-quiz-new]').onclick=()=>quizOpen();document.querySelector('[data-quiz-type]').onchange=quizMode;let timer;document.getElementById('quizSearch').oninput=e=>{clearTimeout(timer);timer=setTimeout(()=>{quizState.search=e.target.value;quizState.page=1;quizLoad();},250)};document.getElementById('quizBank').onchange=e=>{quizState.bank=e.target.value;quizState.page=1;quizLoad()};document.getElementById('quizType').onchange=e=>{quizState.type=e.target.value;quizState.page=1;quizLoad()};document.getElementById('quizPrev').onclick=()=>{quizState.page--;quizLoad()};document.getElementById('quizNext').onclick=()=>{quizState.page++;quizLoad()};}

  function examQuestionMode(){const form=document.getElementById('examQuestionForm'),choice=form?.elements.type.value==='multiple_choice';form?.querySelector('[data-exam-choices]')?.toggleAttribute('hidden',!choice);form?.querySelector('[data-exam-answer]')?.toggleAttribute('hidden',choice);}
  function examQuestionOpen(id=0){const form=document.getElementById('examQuestionForm'),row=(config.questions||[]).find(x=>Number(x.id)===id);form.reset();form.elements.question_id.value=row?.id||0;form.elements.type.value=row?.type||'multiple_choice';form.elements.question.value=row?.question||'';form.elements.answer.value=row?.type==='multiple_choice'?'':(row?.answer||'');for(const letter of ['A','B','C','D']){form.elements[`choice_${letter.toLowerCase()}`].value=row?.choices?.[letter]||'';const radio=form.querySelector(`[name="correct_choice"][value="${letter}"]`);if(radio)radio.checked=row?.answer===letter;}document.getElementById('examQuestionTitle').textContent=row?'Edit exam question':'Add exam question';examQuestionMode();window.openDashModal?.('examQuestionModal');}
  function examTierOpen(id=0){const form=document.getElementById('examTierForm'),row=(config.tiers||[]).find(x=>Number(x.id)===id);form.reset();for(const key of ['tier_id','label','min_correct','max_correct','reward_points','reward_xp','reward_waizcash'])if(form.elements[key])form.elements[key].value=row?.[key]??(key==='tier_id'?0:'');document.getElementById('examTierTitle').textContent=row?'Edit reward tier':'Add reward tier';window.openDashModal?.('examTierModal');}
  if(config.page==='exam'){document.querySelector('[data-exam-question-new]').onclick=()=>examQuestionOpen();document.querySelectorAll('[data-exam-question-edit]').forEach(b=>b.onclick=()=>examQuestionOpen(Number(b.dataset.examQuestionEdit)));document.querySelector('[data-exam-question-type]').onchange=examQuestionMode;document.querySelector('[data-exam-tier-new]').onclick=()=>examTierOpen();document.querySelectorAll('[data-exam-tier-edit]').forEach(b=>b.onclick=()=>examTierOpen(Number(b.dataset.examTierEdit)));}
})();
