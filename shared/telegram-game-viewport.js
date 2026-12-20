// Telegram owns the outer swipe gesture. CSS touch-action alone cannot disable it.
(() => {
 let installed=null,fullscreenUnavailable=false;
 const setup=()=>{
  const app=window.Telegram?.WebApp;
  if(!app||app===installed||!(app.initData||window.TelegramWebviewProxy||/tgWebApp(Data|Platform)=/.test(location.hash)))return;
  installed=app;
  const call=(method,version,...args)=>{try{
   if(typeof app[method]==='function'&&(!version||!app.isVersionAtLeast||app.isVersionAtLeast(version)))app[method](...args);
  }catch{/* Older clients can still expand and play when fullscreen is unsupported. */}};
  const insets=()=>{
   for(const edge of ['top','right','bottom','left']){
    document.documentElement.style.setProperty('--pald-telegram-safe-'+edge,Math.max(0,Number(app.safeAreaInset?.[edge])||0)+'px');
    document.documentElement.style.setProperty('--pald-telegram-content-'+edge,Math.max(0,Number(app.contentSafeAreaInset?.[edge])||0)+'px');
   }
  };
  const protect=()=>{call('expand');call('disableVerticalSwipes','7.7');};
  const fullscreen=()=>{if(!app.isFullscreen&&!fullscreenUnavailable)call('requestFullscreen','8.0');};
  protect();call('setHeaderColor','6.1','#0A0F21');fullscreen();insets();
  for(const event of ['safeAreaChanged','contentSafeAreaChanged','fullscreenChanged'])call('onEvent',null,event,insets);
  call('onEvent',null,'fullscreenFailed',event=>{if(event?.error==='UNSUPPORTED')fullscreenUnavailable=true;insets();});
  call('onEvent',null,'activated',protect);
  // A client that requires a gesture gets one additional attempt at the first tap.
  document.addEventListener('pointerdown',fullscreen,{once:true,capture:true,passive:true});
 };
 const script=document.querySelector('script[src*="telegram-web-app.js"]');
 script?.addEventListener('load',setup,{once:true});setup();
})();
