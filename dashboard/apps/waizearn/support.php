<?php require_once dirname(__DIR__,2).'/services/BotManagementService.php';$supportRows=[];$supportError='';try{foreach((supportAdminGetThreads('all','')['threads']??[]) as $r){$r['app_key']='waizearn';$r['app_name']='Learnify';$supportRows[]=$r;}}catch(Throwable $e){$supportError='Some support sources are temporarily unavailable.';}try{foreach(companyFeedbackAdminList(BotManagementService::paldDb(),'pe','PaldEarn') as $r){$r['app_key']='paldearn';$r['app_name']='PaldEarn';$supportRows[]=$r;}}catch(Throwable $e){}try{if(hfHasDatabase())foreach(companyFeedbackAdminList(getHearnifyDB(),'hf','Hearnify') as $r){$r['app_key']='hearnify';$r['app_name']='Hearnify';$supportRows[]=$r;}}catch(Throwable $e){}usort($supportRows,fn($a,$b)=>strcmp((string)$b['last_message_at'],(string)$a['last_message_at']));$counts=['open'=>0,'replied'=>0,'closed'=>0];foreach($supportRows as $r){$counts[$r['status']]??=0;$counts[$r['status']]++;}?>
<div class="support-command-head"><div><span class="hero-kicker">COMPANY SUPPORT</span><h2>Unified support inbox</h2><p>App-aware acknowledgements, waiting timers, and conversations from every product.</p></div><a class="button primary" href="?page=waizearn-support">Refresh inbox</a></div><?php if($supportError):?><div class="notice danger"><?=dashEscape($supportError)?></div><?php endif?><section class="redeem-queue-stats"><article><small>Needs support reply</small><strong><?=number_format($counts['open'])?></strong></article><article><small>Waiting for user</small><strong><?=number_format($counts['replied'])?></strong></article><article><small>Closed</small><strong><?=number_format($counts['closed'])?></strong></article></section>
<section class="panel compact"><div class="redeem-queue-tools"><input id="supportCommandSearch" placeholder="Search app, user, subject or message"><select id="supportCommandFilter"><option value="all">All states</option><option value="open">Needs reply</option><option value="replied">Waiting for user</option><option value="closed">Closed</option></select></div><div class="support-command-list" id="supportCommandList"><?php foreach(array_slice($supportRows,0,200) as $r):$search=strtolower(($r['app_name']??'').' '.($r['user_name']??$r['username']??'').' '.($r['subject']??'').' '.($r['last_message']??''));?><article data-status="<?=dashEscape($r['status'])?>" data-search="<?=dashEscape($search)?>"><span class="support-app-tag <?=dashEscape($r['app_key'])?>"><?=dashEscape($r['app_name'])?></span><div><header><b><?=dashEscape((string)($r['subject']??'Feedback'))?></b><span class="status <?=dashEscape($r['status'])?>"><?=dashEscape($r['status']==='open'?'needs reply':($r['status']==='replied'?'waiting for user':'closed'))?></span></header><small><?=dashEscape((string)($r['user_name']??$r['username']??('User #'.$r['user_id'])))?> · <?=dashEscape((string)($r['category']??''))?> · <?=dashEscape((string)$r['last_message_at'])?></small><p><?=dashEscape((string)($r['last_message']??''))?></p></div><nav><button class="button primary" data-support-reply data-app="<?=dashEscape($r['app_key'])?>" data-id="<?=(int)$r['id']?>">Reply</button><button class="button ghost" data-support-status data-app="<?=dashEscape($r['app_key'])?>" data-id="<?=(int)$r['id']?>" data-next="<?=$r['status']==='closed'?'open':'closed'?>"><?=$r['status']==='closed'?'Reopen':'Close'?></button></nav></article><?php endforeach?><?php if(!$supportRows):?><div class="empty-cell">No support conversations yet.</div><?php endif?></div></section>
<script>window.DASH_SUPPORT={csrf:<?=json_encode(dashCsrfToken())?>};const ss=document.getElementById('supportCommandSearch'),sf=document.getElementById('supportCommandFilter');function filterSupportCommand(){const q=ss.value.trim().toLowerCase(),v=sf.value;document.querySelectorAll('#supportCommandList article').forEach(r=>r.hidden=!!((q&&!r.dataset.search.includes(q))||(v!=='all'&&r.dataset.status!==v)));}ss.oninput=filterSupportCommand;sf.onchange=filterSupportCommand;async function supportCommand(action,payload){const r=await fetch('api/support.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf_token:window.DASH_SUPPORT.csrf,action,...payload})}),j=await r.json();if(!r.ok||!j.success)throw new Error(j.message||'Support action failed.');return j;}document.querySelectorAll('[data-support-reply]').forEach(b=>b.onclick=()=>WaizUX.run({
  trigger:b,scope:b.closest('article'),
  label:'Sending',done:'Reply sent',fail:'Could not send the reply',
  confirm:{
    tone:'info',icon:'send',kicker:'COMPANY SUPPORT',title:'Reply to this ticket',
    message:'Your reply reaches the user inside the app as company support. Your admin identity is never shown.',
    confirmText:'Send reply',
    field:{type:'textarea',label:'Your reply',required:true,maxlength:2000,placeholder:'Write the reply the user will read…',hint:'Press Ctrl + Enter to send.'},
  },
  task:({value})=>supportCommand('reply',{app:b.dataset.app,id:Number(b.dataset.id),message:value}),
  after:'refresh',
}));
document.querySelectorAll('[data-support-status]').forEach(b=>b.onclick=()=>{
  const closing=b.dataset.next==='closed';
  WaizUX.run({
    trigger:b,scope:b.closest('article'),
    label:closing?'Closing':'Reopening',
    done:closing?'Ticket closed':'Ticket reopened',
    fail:'Could not change the ticket',
    confirm:{
      tone:closing?'warn':'info',icon:closing?'check':'question',
      kicker:closing?'CLOSE TICKET':'REOPEN TICKET',
      title:closing?'Close this ticket?':'Reopen this ticket?',
      message:closing?'The conversation is marked resolved. The user can still write back, which reopens it.':'The ticket returns to the open queue so your team picks it up again.',
      confirmText:closing?'Close ticket':'Reopen ticket',
    },
    task:()=>supportCommand('status',{app:b.dataset.app,id:Number(b.dataset.id),status:b.dataset.next}),
    after:'refresh',
  });
});</script>
