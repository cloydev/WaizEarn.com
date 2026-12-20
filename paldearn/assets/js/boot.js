// This classic loader can explain module failures even when the app never starts.
(() => {
 const host=()=>document.getElementById('boot-slow');
 const fail=error=>{
  if(!host())return;
  const box=document.createElement('div');box.className='slow-banner';
  const message=document.createElement('span');
  message.textContent=navigator.onLine===false?'You are offline. Reconnect and retry.':'Some app files could not load. Reconnect and retry.';
  const retry=document.createElement('button');retry.className='btn btn-primary btn-sm';retry.textContent='Retry';retry.onclick=()=>location.reload();
  box.append(message,retry);host().replaceChildren(box);
  if(error)console.error('Pald Earn startup:',error);
 };
 const timer=setTimeout(()=>{if(!window.__paldBootStarted)fail();},15000);
 // A failed cached deployment gets one fresh attempt. A stalled request still exposes Retry.
 const url=new URL('assets/js/app.js',document.baseURI);url.searchParams.set('v',window.PALD_PUBLIC.version);
 import(url.href).catch(()=>{url.searchParams.set('retry',String(Date.now()));return import(url.href);}).catch(fail).finally(()=>clearTimeout(timer));
})();
