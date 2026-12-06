<?php
declare(strict_types=1);
require_once __DIR__.'/functions.php';
require_once __DIR__.'/shared/ad-management.php';
$app=preg_replace('/[^a-z]/','',strtolower((string)($_GET['app']??'')));
/* A POST here is the RichAds status beacon from learnify/index.php, not a
   script request. The account state it carries (which widgets are bound to the
   app, which are active) lives only inside the SDK in the player's WebView, and
   the dashboard had no way to see it — so it printed a hardcoded "active" that
   was wrong for two of the five widgets. waizRecordRichAdsStatus() sanitises
   and stores display-only diagnostics; nothing here can affect a reward. */
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');$body=json_decode((string)file_get_contents('php://input'),true);try{if(is_array($body)&&is_array($body['richads_status']??null))waizRecordRichAdsStatus($app,$body['richads_status']);echo json_encode(['ok'=>true]);}catch(Throwable $e){error_log('Ad runtime beacon: '.$e->getMessage());echo json_encode(['ok'=>false]);}exit;}
header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: public, max-age=60');
$s=waizAdSettings($app);
if(!$s||empty($s['ads_enabled'])){echo 'window.WaizAds=window.WaizAds||{ready:false,showRewarded:async()=>({network:"none",filled:false})};';exit;}
/* RichAds is app-specific and operator-switchable: it used to be hardcoded
   to `$app==='learnify'`, so the dashboard could not turn it off when the
   RichAds account stopped filling. waizAdSettings() already forces
   richads_enabled false for every other app, the slug test is the second lock. */
$public=['app'=>$app,'monetag'=>!empty($s['monetag_enabled']),'monetagZone'=>(string)$s['monetag_zone'],'richads'=>in_array($app,waizRichAdsApps(),true)&&!empty($s['richads_enabled']),'rotation'=>(string)($s['rotation']??'backup'),'cooldown'=>(int)$s['cooldown_seconds']];
?>
(function(c){'use strict';if(window.WaizAds&&window.WaizAds.app===c.app)return;
var flight=null,key='waiz_ad_last_'+c.app,rotationKey='waiz_ad_rotation_'+c.app;
function last(){try{return Number(localStorage.getItem(key)||0)||0}catch(_){return 0}}
function stamp(){try{localStorage.setItem(key,String(Date.now()))}catch(_){}}
async function init(){if(c.monetag&&c.monetagZone&&!window['show_'+c.monetagZone]&&!document.querySelector('[data-sdk="show_'+c.monetagZone+'"]')){await new Promise(function(resolve,reject){var s=document.createElement('script');s.src='https://libtl.com/sdk.js';s.async=true;s.dataset.zone=c.monetagZone;s.dataset.sdk='show_'+c.monetagZone;s.onload=resolve;s.onerror=reject;document.head.appendChild(s)})}return true}
var ready=init().catch(function(){return false});
function rotation(){try{return Number(localStorage.getItem(rotationKey)||0)||0}catch(_){return 0}}
function nextRotation(n){try{localStorage.setItem(rotationKey,String(n))}catch(_){}}
/* 2026-09-25: when shared/waiz-richads.js is on the page (Learnify and
   Hearnify always load it), the order comes from its rotation — the network
   that did NOT serve last goes first, across every button in the app — and the
   RichAds call is the adapter's, on the formats this account can fill. The
   block below is the fallback for a page without the adapter.
   A no-fill on the first network is NOT terminal. RichAds caps 20 impressions a
   day, 3 per view and 30s between them, and an active mixed widget can still have no matching demand, so
   {filled:false} is a normal answer — returning it verbatim made
   roughly every other tap of Get Code / BrainPass / Daily Mission print "no ad
   was available", and stamp() burned the 90s cooldown on that miss too. Only a
   genuinely filled ad stamps the cooldown and advances the rotation; anything
   else falls through to the next entry in `order`, and a total miss comes back
   structured so the caller can say which networks were tried and why. */
async function show(o){o=o||{};if(flight)return{network:'none',filled:false,busy:true};flight=(async function(){await ready;var requested=String(o.network||'');if(requested&&requested!=='richads'&&requested!=='monetag')return{network:'none',filled:false,error:'unsupported_network'};if(window.WaizRewarded){var ymid0=String(o.ymid||''),place0=String(o.placement||'reward');var mon=async function(){var fn=c.monetag&&c.monetagZone?window['show_'+c.monetagZone]:null;if(typeof fn!=='function')return false;var v=await fn({type:'end',ymid:ymid0,requestVar:place0,request_var:place0,catchIfNoFeed:true});return v&&typeof v==='object'?v:true};var out=await window.WaizRewarded.play({app:c.app,placement:place0,ymid:ymid0,hint:String(o.hint||''),allowedNetworks:Array.isArray(o.allowedNetworks)?o.allowedNetworks:null,monetag:mon,monetagReady:!!(c.monetag&&c.monetagZone)&&(!requested||requested==='monetag'),richads:c.richads&&(!requested||requested==='richads')});if(out&&out.filled){stamp();nextRotation(rotation()+1);return Object.assign({placement:place0,ymid:ymid0},out.richads||{},{network:out.network,filled:true,format:out.format||'end',value:out.value||'',price:out.price,pair:out.pair||null,adsgram:out.adsgram||null,blockId:out.blockId||''})}return{network:'none',filled:false,error:out&&out.unconfirmed?'popup_unconfirmed':out&&out.pending?'pending':out&&out.paced?'paced':out&&out.nonValued?'non_valued':out&&out.dismissed?'closed':'no_fill',pending:!!(out&&out.pending),paced:!!(out&&out.paced),wait:(out&&out.wait)||0,nonValued:!!(out&&out.nonValued),dismissed:!!(out&&out.dismissed),half:!!(out&&out.half),busy:!!(out&&out.busy),tried:(out&&out.tried)||[],misses:(out&&out.tried)||[]}}var order=requested?[requested]:(c.richads&&c.rotation==='alternate'&&rotation()%2===1?['richads','monetag']:['monetag','richads']);var ymid=String(o.ymid||''),place=String(o.placement||'reward'),misses=[];for(var i=0;i<order.length;i++){var r=null;try{if(order[i]==='richads'&&c.richads&&window.WaizRichAds&&window.WaizRichAds.showRewarded){r=await window.WaizRichAds.showRewarded({ymid:ymid,placement:place})}else if(order[i]==='monetag'&&c.monetag){var fn=window['show_'+c.monetagZone];if(typeof fn==='function'){await fn({ymid:ymid,requestVar:place,request_var:place,catchIfNoFeed:true});r={network:'monetag',filled:true,placement:place,ymid:ymid}}}}catch(e){misses.push(order[i]+':'+((e&&e.message)||e||'threw'));continue}if(r&&r.filled){stamp();nextRotation(rotation()+1);return r}if(r)misses.push(order[i]+':'+(r.error||'no_fill'))}return{network:'none',filled:false,error:'no_fill',tried:order,misses:misses}})();try{return await flight}finally{flight=null}}
window.WaizAds={app:c.app,config:c,ready:true,showRewarded:show};
})(<?=json_encode($public,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)?>);
