// Pald Raffle · crystal box engine (2026-10-29; 2026-10-30: profile circles + a real shake).
// Every ticket is a player's profile circle — their photo, their colour ring and their masked name ("J***s") — inside a
// glass box: gravity, collisions and, for the live draw, the whole box SHAKES like hands would (side strokes, bounces, a
// slow rock, jolts in bursts). The circles feel the shake the way things in a shaken box do: the box's acceleration
// pushes them the other way and its tilt turns gravity, so every tumble and pile-up is physics, not a script. Then a
// claw on a gantry — carriage on a rail, a swinging cable, three prongs — lifts the circle the SERVER drew. Nothing here
// decides a result: the view hands over the tickets and, once a winner is revealed by the server, the ticket to lift.
// Canvas 2D; it sleeps whenever everything rests.
const AV=[['#8B8CF8','#5459C9'],['#79D7C3','#2FA98D'],['#F39E9B','#D9645E'],['#F6C85A','#D99418'],['#DFA4B4','#B7647D'],['#9FC8FF','#4F86E0']];
// Level frames (2026-10-30): the same six tier colours as the app's portrait frames (pald-fx.css .portrait-frame.t1–t6).
const TIER=[['#9695FF','#E2E6FF'],['#8C88FF','#B4CFFF'],['#9B7AFF','#7CDEFF'],['#B387FF','#9AEDFF'],['#A883FF','#D1F4FF'],['#B5A0FF','#EAFCFF']];
const levelOf=l=>Math.min(50,Math.max(1,Math.floor(Number(l)||1)));
const tierOf=l=>{l=levelOf(l);return l>=50?6:Math.floor(l/10)+1;};
const TAU=Math.PI*2;
const clamp=(v,a,b)=>v<a?a:v>b?b:v;
const lerp=(a,b,t)=>a+(b-a)*t;
const inOut=t=>t<.5?4*t*t*t:1-Math.pow(-2*t+2,3)/2;
const rnd=(a,b)=>a+Math.random()*(b-a);
const wait=ms=>new Promise(r=>setTimeout(r,ms));
/** The same colour hash as the app's generated avatars (art.js avatar()). */
export function avatarHash(name,seed){let h=Number(seed)||0;for(const c of String(name||'?'))h=(h*31+c.codePointAt(0))>>>0;return h;}

export function createBox(host,opts={}){
 const canvas=host.querySelector('canvas'),g=canvas.getContext('2d');
 const audio=opts.audio,sound=(k,v=0)=>{try{audio?.play?.(k,'',v);}catch{}},levelSrc=typeof opts.levelSrc==='function'?opts.levelSrc:()=>'';
 const reduced=!!opts.reduced,shakeEl=opts.shakeEl||null,emit=(n,d)=>{try{opts.onState?.(n,d);}catch{}};
 let W=0,H=0,dpr=1,R=20,G=1800,floorY=0,bedH=0,bedTotal=0,bedDots=[],rail=12,S=1;
 let raf=0,last=0,dead=false,paused=false,rest=0,mixA=0,mix=null,puffAt=0,frameNo=0;
 // The box's shake right now: offset (px), tilt (rad) and acceleration (px/s²), plus the six phases of this mix.
 const SH={x:0,y:0,r:0,ax:0,ay:0,ph:[0,0,0,0,0,0]};
 const caps=[],byKey=new Map(),parts=[],faces=new Map();let gloss=null,glossR=0;
 const claw={x:0,len:24,ang:0,av:0,open:.2,mode:'park',held:null,lastX:0,lastV:0,led:0};
 const imgs=new Map();

 // ---------------------------------------------------------------- size & sprites
 function measure(){
  const r=host.getBoundingClientRect();const w=Math.max(120,Math.round(r.width)),h=Math.max(120,Math.round(r.height));
  const d=Math.min(2,window.devicePixelRatio||1);if(w===W&&h===H&&d===dpr)return false;
  const sx=W?w/W:1,sy=H?h/H:1;W=w;H=h;dpr=d;canvas.width=Math.round(W*dpr);canvas.height=Math.round(H*dpr);canvas.style.width=W+'px';canvas.style.height=H+'px';
  S=clamp(W/360,.8,1.5);rail=Math.round(14*S);G=H*6.4;
  for(const c of caps){c.x*=sx;c.y*=sy;}claw.x=claw.mode==='park'?park():claw.x*sx;
  layout();return true;
 }
 function park(){return W-Math.round(30*S);}
 /** Capsule radius from how many capsules share the chamber (they fill about half of it at rest). */
 function radiusFor(n){const room=W*(H-rail-bedH-24);return clamp(Math.sqrt(.42*room/(Math.PI*Math.max(1,n))),9,Math.min(34,W/7.5));}
 function layout(){
  bedH=bedTotal>0?clamp(Math.round(H*.11),20,40):0;floorY=H-bedH;
  const r=radiusFor(caps.filter(c=>c.state!=='gone').length);if(Math.abs(r-R)>.5||!gloss){R=r;for(const c of caps){c.r=R;c.sprite=null;}gloss=null;}
  bedDots=[];if(bedH){const br=Math.max(4,R*.42);let row=0;for(let y=H-br-1;y>floorY+br*.4;y-=br*1.55,row++)for(let x=br+(row%2?br:0);x<W-br;x+=br*2.05)bedDots.push({x:x+rnd(-1,1),y:y+rnd(-1,1),r:br*rnd(.88,1.05),h:(Math.random()*6)|0,tw:Math.random()*TAU});}
 }
 function faceOf(c){
  const key=c.photo||('av:'+c.h+':'+(Array.from(String(c.name||'?'))[0]||'?'));
  if(c.photo){let e=imgs.get(c.photo);if(!e){e={ok:false,img:new Image()};imgs.set(c.photo,e);e.img.referrerPolicy='no-referrer';e.img.decoding='async';e.img.onload=()=>{e.ok=true;for(const x of caps)if(x.photo===c.photo)x.sprite=null;wake();};e.img.onerror=()=>{e.bad=true;for(const x of caps)if(x.photo===c.photo)x.sprite=null;wake();};e.img.src=c.photo;}
   if(e.ok)return e.img;}
  let f=faces.get(key);if(f)return f;
  // Generated avatar (same palette as the app): gradient disc + initial.
  f=document.createElement('canvas');f.width=f.height=96;const x=f.getContext('2d');const [a,b]=AV[c.h%AV.length];
  const gr=x.createLinearGradient(0,0,96,96);gr.addColorStop(0,a);gr.addColorStop(1,b);x.fillStyle=gr;x.beginPath();x.arc(48,48,48,0,TAU);x.fill();
  x.strokeStyle='rgba(255,255,255,.25)';x.lineWidth=5;x.beginPath();x.arc(48,48,40,Math.PI*1.12,Math.PI*1.88);x.stroke();
  x.fillStyle='#fff';x.font='800 44px system-ui,-apple-system,Segoe UI,Roboto,sans-serif';x.textAlign='center';x.textBaseline='middle';x.fillText((Array.from(String(c.name||'?').trim())[0]||'?').toUpperCase(),48,52);
  faces.set(key,f);return f;
 }
 /** The part that tumbles with the circle: the player's photo filling it inside their level frame — a rim in their
  *  tier's colours with the tier's facets (4 / 6 / 8 gems, as on the app's frames); gold for you. */
 function sprite(c){
  const pad=2,s=Math.ceil((R*2+pad*2)*dpr),cv=document.createElement('canvas');cv.width=cv.height=s;const x=cv.getContext('2d');x.scale(dpr,dpr);x.translate(R+pad,R+pad);
  const [t1,t2]=TIER[c.tier-1];
  x.save();x.beginPath();x.arc(0,0,R,0,TAU);x.clip();x.fillStyle='#10163A';x.fillRect(-R,-R,R*2,R*2);x.drawImage(faceOf(c),-R,-R*1.12,R*2,R*2);x.restore();
  const lw=Math.max(1.8,R*(c.tier>=4?.15:.13)),rr=R-lw/2,rg=x.createLinearGradient(-R,-R,R,R);
  if(c.self){rg.addColorStop(0,'#FFF1B8');rg.addColorStop(.5,'#FFD776');rg.addColorStop(1,'#E0A21E');}else{rg.addColorStop(0,t1);rg.addColorStop(.5,t2);rg.addColorStop(1,t1);}
  x.lineWidth=lw+1.4;x.strokeStyle='rgba(6,9,30,.8)';x.beginPath();x.arc(0,0,rr,0,TAU);x.stroke();
  x.lineWidth=lw;x.strokeStyle=rg;x.beginPath();x.arc(0,0,rr,0,TAU);x.stroke();
  if(c.tier>=2&&R>=12){const n=c.tier>=5?8:c.tier>=3?6:4,w=Math.max(1.7,R*(c.tier>=5?.1:.08));x.fillStyle=c.self?'#FFF6D2':'#FFFFFF';x.shadowColor=c.self?'#FFD776':t2;x.shadowBlur=w*1.6;
   for(let i=0;i<n;i++){const an=i*TAU/n-Math.PI/2,px=Math.cos(an)*rr,py=Math.sin(an)*rr;x.save();x.translate(px,py);x.rotate(an+Math.PI/2);x.beginPath();x.moveTo(0,-w);x.lineTo(w*.62,0);x.lineTo(0,w);x.lineTo(-w*.62,0);x.closePath();x.fill();x.restore();}
   x.shadowBlur=0;}
  return cv;
 }
 /** The level crest (images/icons/level{tier}.ico) for the upright badge; null until it has loaded. */
 function crest(tier){const src=levelSrc(tier);if(!src)return null;let e=imgs.get('crest:'+tier);
  if(!e){e={ok:false,img:new Image()};imgs.set('crest:'+tier,e);e.img.decoding='async';e.img.onload=()=>{e.ok=true;wake();};e.img.onerror=()=>{e.bad=true;};e.img.src=src;}
  return e.ok?e.img:null;}
 /** The name tag that stays upright while the circle tumbles: a dark band across the bottom with the masked name
  *  ("J***s"; your own name in gold), so every player can be read even mid-shake. */
 function tagSprite(c){
  if(R<11)return null;const pad=2,s=Math.ceil((R*2+pad*2)*dpr),cv=document.createElement('canvas');cv.width=cv.height=s;const x=cv.getContext('2d');x.scale(dpr,dpr);x.translate(R+pad,R+pad);
  x.beginPath();x.arc(0,0,R-.5,0,TAU);x.clip();
  const top=R*.24,gr=x.createLinearGradient(0,top,0,R);gr.addColorStop(0,'rgba(6,9,30,0)');gr.addColorStop(.28,'rgba(6,9,30,.78)');gr.addColorStop(1,'rgba(6,9,30,.92)');x.fillStyle=gr;x.fillRect(-R,top,R*2,R-top+1);
  const fs=Math.max(7,Math.min(14,R*.44)),y=R*.6;x.font=`800 ${fs.toFixed(1)}px system-ui,-apple-system,"Segoe UI",Roboto,sans-serif`;x.textAlign='center';x.textBaseline='middle';
  const room=2*Math.sqrt(Math.max(0,R*R-y*y))-R*.12;let label=String(c.name||'?').trim()||'?';while(label.length>1&&x.measureText(label).width>room)label=label.slice(0,-1);
  x.lineWidth=Math.max(1.6,fs*.24);x.lineJoin='round';x.strokeStyle='rgba(4,6,22,.9)';x.strokeText(label,0,y);x.fillStyle=c.self?'#FFE7A3':'#FFFFFF';x.fillText(label,0,y);
  return cv;
 }
 /** Light that does not roll: spherical shading, rim and the specular highlight (shared by every capsule). */
 function glossSprite(){
  if(gloss&&glossR===R)return gloss;const pad=2,s=Math.ceil((R*2+pad*2)*dpr),cv=document.createElement('canvas');cv.width=cv.height=s;const x=cv.getContext('2d');x.scale(dpr,dpr);x.translate(R+pad,R+pad);
  const sh=x.createRadialGradient(-R*.32,-R*.38,R*.05,0,0,R);sh.addColorStop(0,'rgba(255,255,255,.24)');sh.addColorStop(.45,'rgba(255,255,255,.03)');sh.addColorStop(.86,'rgba(8,12,40,.08)');sh.addColorStop(1,'rgba(4,6,24,.42)');
  x.fillStyle=sh;x.beginPath();x.arc(0,0,R,0,TAU);x.fill();
  x.lineWidth=Math.max(1,R*.065);x.strokeStyle='rgba(225,236,255,.62)';x.beginPath();x.arc(0,0,R-x.lineWidth/2,0,TAU);x.stroke();
  x.save();x.translate(-R*.36,-R*.44);x.rotate(-.62);x.scale(1,.52);const sp=x.createRadialGradient(0,0,0,0,0,R*.36);sp.addColorStop(0,'rgba(255,255,255,.95)');sp.addColorStop(1,'rgba(255,255,255,0)');x.fillStyle=sp;x.beginPath();x.arc(0,0,R*.36,0,TAU);x.fill();x.restore();
  x.fillStyle='rgba(255,255,255,.35)';x.beginPath();x.ellipse(R*.42,R*.5,R*.12,R*.06,-.7,0,TAU);x.fill();
  gloss=cv;glossR=R;return cv;
 }

 // ---------------------------------------------------------------- tickets
 function make(t,now){return {key:t.key,no:t.no,k:t.k,n:t.n,name:t.name,self:!!t.self,photo:t.photo||null,level:levelOf(t.level),tier:tierOf(t.level),h:avatarHash(t.name,t.seed??t.no),r:R,x:0,y:0,vx:0,vy:0,a:rnd(-.6,.6),va:0,state:'free',sprite:null,born:now,wait:0,glow:0,win:false};}
 /** tickets: [{key,no,k,n,name,self,photo,level,seed}] · bed: tickets that do not fit (shown as the glitter bed) · pour: drop them in.
  *  A player who just joined (a new entry, not a first pour) falls in from above with a trail, and onState('join') fires. */
 function set(tickets,{bed=0,pour=false,quiet=false}={}){
  const want=new Map(tickets.map(t=>[t.key,t]));let added=0;
  const known=new Set(caps.filter(c=>c.state!=='gone').map(c=>c.no));
  for(const c of caps)if(!want.has(c.key)&&c.state!=='held'&&c.state!=='gone'){c.state='gone';c.die=performance.now();byKey.delete(c.key);}
  bedTotal=Math.max(0,bed|0);
  const fresh=[];for(const t of tickets){const c=byKey.get(t.key);if(c){c.name=t.name;c.self=!!t.self;const lv=levelOf(t.level);if(c.photo!==(t.photo||null)||c.level!==lv){c.photo=t.photo||null;c.level=lv;c.tier=tierOf(lv);c.sprite=null;}continue;}fresh.push(t);}
  const n=caps.filter(c=>c.state!=='gone').length+fresh.length;
  const oldR=R;if(W){bedH=bedTotal>0?clamp(Math.round(H*.11),20,40):0;floorY=H-bedH;const r=radiusFor(n);if(Math.abs(r-R)>.5){R=r;gloss=null;for(const c of caps){c.r=R;c.sprite=null;}}}
  const start=performance.now();
  fresh.forEach((t,i)=>{const c=make(t,start);
   if(pour){c.x=rnd(R+4,W-R-4);c.y=-R-rnd(0,30);c.vy=rnd(0,120);c.wait=i*Math.min(55,900/Math.max(1,fresh.length));}
   else{c.x=rnd(R+4,W-R-4);c.y=-R*1.5;c.vy=rnd(60,160);c.glow=1;c.drop=start;c.wait=i*160;added++;}
   caps.push(c);byKey.set(c.key,c);});
  if(!pour){const seen=new Set();for(const t of fresh){if(known.has(t.no)||seen.has(t.no))continue;seen.add(t.no);if(seen.size<=3)emit('join',{no:t.no,name:t.name,self:!!t.self,photo:t.photo||null,level:levelOf(t.level)});}}
  if(W&&Math.abs(oldR-R)>.5)layout();else if(W&&bedTotal&&!bedDots.length)layout();
  if(added&&!quiet)sound('rx_drop');
  wake();return added;
 }

 // ---------------------------------------------------------------- physics
 function kick(c,p){c.vx+=rnd(-1,1)*p;c.vy-=rnd(.55,1.1)*p;c.va+=rnd(-8,8);}
 /** The shake at a moment: wide side strokes (2.6 Hz + a 6.8 Hz rattle), bounces (3.2 Hz + 8.3 Hz), a slow rock
  *  (0.95 Hz) and, every 2.4 s, a harder burst that starts with a jolt down — the motion of a box shaken hard by hand,
  *  strokes about a tenth of the box wide so the circles really travel and tumble. The machine on screen shows the same
  *  motion scaled down. Sizes follow the box height, so a small and a large box shake alike. amp = 0…1 (ramps). */
 function shakeAt(tMs,amp){
  const t=Math.max(0,(tMs-(mix?mix.t0:tMs))/1000),K=H/280,P=SH.ph,bp=(t%2.4)/2.4,burst=bp<.38?Math.sin(bp/.38*Math.PI):0,a=amp*(1+.35*burst);
  const w1=TAU*2.6,w2=TAU*6.8,w3=TAU*3.2,w4=TAU*8.3,X1=26*K*a,X2=3*K*a,Y1=20*K*a,Y2=2.5*K*a;
  const s1=Math.sin(w1*t+P[0]),s2=Math.sin(w2*t+P[1]),s3=Math.sin(w3*t+P[2]),s4=Math.sin(w4*t+P[3]);
  SH.x=X1*s1+X2*s2;SH.y=Y1*s3+Y2*s4;SH.ax=-(X1*w1*w1*s1+X2*w2*w2*s2);SH.ay=-(Y1*w3*w3*s3+Y2*w4*w4*s4);
  SH.r=amp*(.16*Math.sin(TAU*.95*t+P[4])+.04*Math.sin(TAU*4.1*t+P[5]));
  // the jolt: the box drops sharply, so for a moment everything inside is thrown up
  if(bp<.045){const k=Math.sin(bp/.045*Math.PI);SH.ay+=G*3.5*amp*k;SH.y+=14*K*amp*k;}
 }
 function step(dt,now){
  const shaking=!!mix&&mixA>0,top=rail+12*S;
  // In the box's own frame: gravity turned by the tilt, minus the box's own acceleration (inertia).
  const gx=shaking?G*Math.sin(SH.r)-SH.ax:0,gy=shaking?G*Math.cos(SH.r)-SH.ay:G;
  for(const c of caps){
   if(c.state!=='free'||c.wait>0)continue;
   c.vx+=gx*dt;c.vy+=gy*dt;
   if(mix&&c.boost){c.vy-=G*1.15*dt;}
   const damp=shaking?.16:.55;c.vx*=1-damp*dt;c.vy*=1-damp*.4*dt;
   c.x+=c.vx*dt;c.y+=c.vy*dt;c.a+=c.va*dt;
  }
  // walls, floor and lid: livelier bounces while the box shakes; a wall hit also spins the circle
  const eW=shaking?.58:.42;
  for(const c of caps){
   if(c.state!=='free'||c.wait>0)continue;const r=c.r;
   if(c.x<r){c.x=r;if(c.vx<0){hit(Math.abs(c.vx));c.vx=-c.vx*eW;c.va+=c.vy/r*.18;}}
   if(c.x>W-r){c.x=W-r;if(c.vx>0){hit(Math.abs(c.vx));c.vx=-c.vx*eW;c.va-=c.vy/r*.18;}}
   if(c.y>floorY-r){c.y=floorY-r;if(c.vy>0){if(c.vy>90)hit(c.vy);c.vy=-c.vy*(shaking?.5:c.vy>260?.38:.08);c.vx*=.92;c.va=c.vx/r;}}
   if(c.y<top+r&&c.vy<0&&c.born+600<now){c.y=top+r;if(c.vy<-120)hit(-c.vy);c.vy=-c.vy*(shaking?.5:.35);}
  }
  // capsule ↔ capsule (equal mass), kinematic capsules (pinned/held) push without being pushed
  const n=caps.length;
  for(let i=0;i<n;i++){const a=caps[i];if(a.state==='gone'||a.wait>0)continue;
   for(let j=i+1;j<n;j++){const b=caps[j];if(b.state==='gone'||b.wait>0)continue;
    const dx=b.x-a.x,dy=b.y-a.y,rr=a.r+b.r;if(dx>rr||dx<-rr||dy>rr||dy<-rr)continue;const d2=dx*dx+dy*dy;if(d2>=rr*rr||d2<1e-6)continue;
    const d=Math.sqrt(d2),nx=dx/d,ny=dy/d,pen=rr-d;const ka=a.state!=='free',kb=b.state!=='free';if(ka&&kb)continue;
    if(ka){b.x+=nx*pen;b.y+=ny*pen;}else if(kb){a.x-=nx*pen;a.y-=ny*pen;}else{a.x-=nx*pen*.5;a.y-=ny*pen*.5;b.x+=nx*pen*.5;b.y+=ny*pen*.5;}
    const avx=ka?0:a.vx,avy=ka?0:a.vy,bvx=kb?0:b.vx,bvy=kb?0:b.vy;const vn=(bvx-avx)*nx+(bvy-avy)*ny;
    if(vn<0){const e=shaking?(-vn>120?.6:.3):(-vn>240?.45:.1),j2=-(1+e)*vn/(ka||kb?1:2);if(!ka){a.vx-=j2*nx;a.vy-=j2*ny;}if(!kb){b.vx+=j2*nx;b.vy+=j2*ny;}if(-vn>150)hit(-vn);
     const tvx=(bvx-avx)-vn*nx,tvy=(bvy-avy)-vn*ny;if(!ka)a.va+=(tvx*-ny+tvy*nx)/a.r*.25;if(!kb)b.va-=(tvx*-ny+tvy*nx)/b.r*.25;}
   }}
  // the claw head pushes capsules aside on its way down and up
  if(claw.mode==='lower'||claw.mode==='lift'||claw.mode==='grip'){const hd=head(),hr=hubR()*1.15;
   for(const c of caps){if(c.state!=='free')continue;for(const [px,py,pr] of [[hd.x,hd.y,hr],...prongTips(hd).map(p=>[p.x,p.y,clawR()*.28])]){const dx=c.x-px,dy=c.y-py,rr=c.r+pr,d2=dx*dx+dy*dy;if(d2<rr*rr&&d2>1e-6){const d=Math.sqrt(d2),nx=dx/d,ny=dy/d;c.x+=nx*(rr-d);c.y+=ny*(rr-d);const vn=c.vx*nx+c.vy*ny;if(vn<0){c.vx-=1.2*vn*nx;c.vy-=1.2*vn*ny;}}}}}
  // rest: capsules right themselves (the coloured base is heavier), rolling follows the floor speed
  for(const c of caps){if(c.state!=='free')continue;const sp=Math.abs(c.vx)+Math.abs(c.vy);if(sp<40){c.va+=(-Math.atan2(Math.sin(c.a),Math.cos(c.a)))*14*dt;c.va*=1-6*dt;}else c.va*=1-1.2*dt;}
 }
 let hitAt=0;function hit(v){const now=performance.now();if(now-hitAt<26)return;hitAt=now;sound('rx_hit',clamp((v-90)/900,0,1));}

 // ---------------------------------------------------------------- claw geometry
 /** The claw is drawn larger than a capsule (like a real machine) but always grips the capsule size. */
 function clawR(){return Math.max(R*1.25,18*S);}
 function hubR(){return clawR()*.46+3*S;}
 function pivot(){return {x:claw.x,y:rail+6*S};}
 function head(){const p=pivot(),L=claw.len+hubR();return {x:p.x+Math.sin(claw.ang)*L,y:p.y+Math.cos(claw.ang)*L};}
 /** Two side prongs + the back one; open 0 = closed around a capsule, 1 = wide open. */
 function prongs(hd){const out=[],Rc=clawR();const up=lerp(.78,1.12,claw.open),fin=lerp(.66,.1,claw.open),L1=Rc*1.42,L2=Rc*1.02,hr=hubR();
  for(const s of [-1,1]){const a=claw.ang+s*up,ex=hd.x+Math.sin(a)*L1,ey=hd.y+hr*.3+Math.cos(a)*L1;const b=claw.ang+s*(up-.9-fin),tx=ex+Math.sin(b)*L2,ty=ey+Math.cos(b)*L2;out.push({s,ex,ey,tx,ty});}
  return out;}
 function prongTips(hd){return prongs(hd).map(p=>({x:p.tx,y:p.ty}));}
 function holdPos(){const hd=head();return {x:hd.x+Math.sin(claw.ang)*(hubR()*.35+R+1),y:hd.y+Math.cos(claw.ang)*(hubR()*.35+R+1)};}

 // ---------------------------------------------------------------- claw motion
 let task=null;
 function clawStep(dt,now){
  const prevX=claw.x;
  if(task){const t=task;t.el+=dt;
   if(t.kind==='move'){const k=clamp(t.el/t.dur,0,1);let tx=t.to;if(t.follow&&t.follow.state==='free')tx=clamp(t.follow.x,R+6,W-R-6);claw.x=lerp(t.from,tx,inOut(k));if(k>=1)done();}
   else if(t.kind==='len'){const d=t.to-claw.len,s=t.speed*dt;claw.len=Math.abs(d)<=s?t.to:claw.len+Math.sign(d)*s;if(t.open!=null)claw.open=lerp(t.o0,t.open,clamp(t.el/Math.max(.2,t.oDur||.6),0,1));if(claw.len===t.to)done();}
   else if(t.kind==='open'){claw.open=lerp(t.from,t.to,clamp(t.el/t.dur,0,1));if(t.el>=t.dur)done();}
   else if(t.kind==='wait'){if(t.el>=t.dur||(t.until&&t.until()))done();}
  }
  // pendulum: the head swings from the carriage acceleration and settles
  const v=(claw.x-prevX)/Math.max(dt,1e-3),ax=(v-claw.lastV)/Math.max(dt,1e-3);claw.lastV=v;
  const L=Math.max(10,claw.len+hubR()),acc=-(G/L)*Math.sin(claw.ang)-(clamp(ax,-9000,9000)/L)*Math.cos(claw.ang)-2.6*claw.av;
  claw.av+=acc*dt;claw.ang=clamp(claw.ang+claw.av*dt,-.6,.6);
  if(claw.held){const p=holdPos(),c=claw.held;c.x=p.x;c.y=p.y;c.a+=(claw.ang-c.a)*Math.min(1,dt*6);}
  claw.led=task?(Math.sin(now*.02)>0?1:.35):0;
 }
 function run(kind,props){return new Promise(res=>{task={kind,el:0,...props,res};wake();});}
 function done(){const t=task;task=null;t?.res?.();}
 const move=(to,dur,follow)=>run('move',{from:claw.x,to,dur,follow});
 const length=(to,speed,open,oDur)=>run('len',{to,speed,open,o0:claw.open,oDur});
 const openTo=(to,dur)=>run('open',{from:claw.open,to,dur});

 // ---------------------------------------------------------------- drawing
 function drawRail(){
  const y=rail,h=Math.max(5,6*S),gr=g.createLinearGradient(0,y-h/2,0,y+h/2);gr.addColorStop(0,'#AEB9E6');gr.addColorStop(.45,'#3B4479');gr.addColorStop(1,'#151A3C');
  g.fillStyle=gr;rr(6,y-h/2,W-12,h,h/2);g.fill();g.fillStyle='rgba(255,255,255,.35)';g.fillRect(10,y-h/2+1,W-20,1);
  g.fillStyle='#F7C54E';for(const x of [10,W-10]){g.beginPath();g.arc(x,y,h*.42,0,TAU);g.fill();}
  // carriage
  const cw=30*S,ch=13*S,cx=claw.x-cw/2,cy=y-ch/2-1;const cg=g.createLinearGradient(0,cy,0,cy+ch);cg.addColorStop(0,'#58629E');cg.addColorStop(1,'#1B2150');
  g.fillStyle=cg;rr(cx,cy,cw,ch,4*S);g.fill();g.strokeStyle='rgba(255,215,118,.75)';g.lineWidth=1;rr(cx+.5,cy+.5,cw-1,ch-1,4*S);g.stroke();
  g.fillStyle=claw.led>.5?'#FF5A6E':claw.led>0?'#7A2633':'#47E3B0';g.beginPath();g.arc(claw.x+cw*.32,y-1,2*S,0,TAU);g.fill();
 }
 /** A soft light cone under the claw while it picks — the stage spotlight on the drawn ticket. */
 function drawCone(hd){const w=hubR()*1.2,bw=R*2.6,by=Math.min(floorY,hd.y+R*4.2);const gr=g.createLinearGradient(0,hd.y,0,by);gr.addColorStop(0,'rgba(190,230,255,.20)');gr.addColorStop(1,'rgba(190,230,255,0)');
  g.fillStyle=gr;g.beginPath();g.moveTo(hd.x-w,hd.y);g.lineTo(hd.x+w,hd.y);g.lineTo(hd.x+bw,by);g.lineTo(hd.x-bw,by);g.closePath();g.fill();}
 function drawCable(hd){const p=pivot();g.lineCap='round';g.strokeStyle='#0E1230';g.lineWidth=3.2*S;line(p.x,p.y,hd.x,hd.y);g.strokeStyle='#A5B1DA';g.lineWidth=1.3*S;line(p.x,p.y,hd.x,hd.y);}
 function drawProng(p,hd,back){
  const w=Math.max(2.4,clawR()*.17),hr=hubR(),sx=hd.x+Math.sin(claw.ang+p.s*.5)*hr*.6,sy=hd.y+hr*.3;
  g.lineCap='round';g.lineJoin='round';
  g.strokeStyle=back?'rgba(10,14,40,.85)':'rgba(6,8,26,.9)';g.lineWidth=w+2;pathProng(sx,sy,p);g.stroke();
  g.strokeStyle=back?'#6D789F':'#D7E0F7';g.lineWidth=w;pathProng(sx,sy,p);g.stroke();
  if(!back){g.strokeStyle='rgba(255,255,255,.75)';g.lineWidth=w*.32;pathProng(sx-w*.15,sy-w*.1,p);g.stroke();}
  g.fillStyle=back?'#8A6A22':'#F7C54E';g.beginPath();g.arc(p.tx,p.ty,w*.62,0,TAU);g.fill();
 }
 function pathProng(sx,sy,p){g.beginPath();g.moveTo(sx,sy);g.lineTo(p.ex,p.ey);g.lineTo(p.tx,p.ty);}
 function drawHub(hd){const hr=hubR();const gr=g.createRadialGradient(hd.x-hr*.35,hd.y-hr*.4,hr*.1,hd.x,hd.y,hr);gr.addColorStop(0,'#FFFFFF');gr.addColorStop(.45,'#AAB6DA');gr.addColorStop(1,'#2E3666');
  g.fillStyle=gr;g.beginPath();g.arc(hd.x,hd.y,hr,0,TAU);g.fill();g.strokeStyle='#F7C54E';g.lineWidth=Math.max(1.4,hr*.16);g.beginPath();g.arc(hd.x,hd.y,hr*.78,0,TAU);g.stroke();
  g.fillStyle=claw.led>.5?'#FF5A6E':'#47E3B0';g.beginPath();g.arc(hd.x,hd.y,Math.max(1.5,hr*.18),0,TAU);g.fill();}
 function drawCap(c,now){
  if(!c.sprite){c.sprite=sprite(c);c.tag=tagSprite(c);}const gl=glossSprite(),s=c.sprite.width/dpr,o=s/2;let sc=1,al=1;
  if(c.state==='gone'){const k=clamp((now-c.die)/380,0,1);sc=1+k*.35;al=1-k;if(k>=1){c.dead=true;return;}}
  if(c.spawn){const k=clamp((now-c.spawn)/420,0,1);sc*=.4+.6*k;al*=k;}
  g.save();g.globalAlpha=al;g.translate(c.x,c.y);if(sc!==1)g.scale(sc,sc);
  if(c.self||c.glow>0||c.win){g.save();g.shadowColor=c.win?'rgba(255,215,118,.95)':c.self?'rgba(255,215,118,.75)':'rgba(124,200,255,.8)';g.shadowBlur=(c.win?22:12)*S;g.fillStyle='rgba(0,0,0,.01)';g.beginPath();g.arc(0,0,c.r,0,TAU);g.fill();g.restore();}
  g.rotate(c.a);g.drawImage(c.sprite,-o,-o,s,s);g.rotate(-c.a);if(c.tag)g.drawImage(c.tag,-o,-o,s,s);g.drawImage(gl,-o,-o,s,s);
  // The level crest stays upright on the frame's top-right, like the app's portrait badge.
  if(c.r>=12){const bs=clamp(c.r*.6,9,22),bx=c.r*.72,by=-c.r*.72,im=crest(c.tier);g.fillStyle='rgba(8,11,34,.9)';g.beginPath();g.arc(bx,by,bs*.5+1.2,0,TAU);g.fill();
   g.lineWidth=1;g.strokeStyle=c.self?'rgba(255,215,118,.9)':'rgba(214,222,255,.55)';g.stroke();
   if(im)g.drawImage(im,bx-bs/2,by-bs/2,bs,bs);else{g.fillStyle='#E7EBFF';g.font=`800 ${(bs*.62).toFixed(1)}px system-ui,sans-serif`;g.textAlign='center';g.textBaseline='middle';g.fillText(String(c.level),bx,by+.5);}}
  if(c.self||c.win){g.strokeStyle=c.win?'#FFE7A3':'#FFD776';g.lineWidth=Math.max(1.6,c.r*.1);g.beginPath();g.arc(0,0,c.r+g.lineWidth*.3,0,TAU);g.stroke();}
  if(c.glow>0){g.strokeStyle=`rgba(140,210,255,${c.glow})`;g.lineWidth=2;g.beginPath();g.arc(0,0,c.r+3,0,TAU);g.stroke();c.glow=Math.max(0,c.glow-.012);}
  g.restore();
 }
 function drawShadows(){if(caps.length>90)return;g.fillStyle='rgba(0,0,10,.22)';for(const c of caps){if(c.state==='gone'||c.wait>0)continue;const h=floorY-(c.y+c.r);if(h>c.r*2)continue;const k=1-h/(c.r*2);g.globalAlpha=.55*k;g.beginPath();g.ellipse(c.x,floorY-1,c.r*.9,c.r*.22,0,0,TAU);g.fill();}g.globalAlpha=1;}
 function drawBed(now){if(!bedH)return;
  const gr=g.createLinearGradient(0,floorY,0,H);gr.addColorStop(0,'rgba(124,140,255,.20)');gr.addColorStop(1,'rgba(40,46,110,.55)');g.fillStyle=gr;g.fillRect(0,floorY,W,bedH);
  for(const d of bedDots){const [a]=AV[d.h];const tw=.65+.35*Math.sin(now*.004*(1+mixA*3)+d.tw);const jy=mixA?Math.sin(now*.03+d.tw)*mixA*2:0;g.globalAlpha=tw;g.fillStyle=a;g.beginPath();g.arc(d.x,d.y+jy,d.r,0,TAU);g.fill();g.globalAlpha=tw*.8;g.fillStyle='rgba(255,255,255,.55)';g.beginPath();g.arc(d.x-d.r*.3,d.y+jy-d.r*.35,d.r*.32,0,TAU);g.fill();}
  g.globalAlpha=1;g.strokeStyle='rgba(190,205,255,.35)';g.lineWidth=1;line(0,floorY,W,floorY);
 }
 function drawParts(dt){for(let i=parts.length-1;i>=0;i--){const p=parts[i];p.t+=dt;if(p.t>p.life){parts.splice(i,1);continue;}p.vy+=G*.25*dt;p.x+=p.vx*dt;p.y+=p.vy*dt;const k=1-p.t/p.life;g.globalAlpha=k;g.fillStyle=p.c;g.beginPath();g.arc(p.x,p.y,p.r*(.5+k*.5),0,TAU);g.fill();}g.globalAlpha=1;}
 function burst(x,y,n=18,cols=['#FFE7A3','#FFD776','#BFE6FF','#FFFFFF']){for(let i=0;i<n;i++){const a=Math.random()*TAU,v=rnd(80,260)*S;parts.push({x,y,vx:Math.cos(a)*v,vy:Math.sin(a)*v-80*S,r:rnd(1.5,3.2)*S,c:cols[i%cols.length],t:0,life:rnd(.5,1)});}wake();}
 function rr(x,y,w,h,r){g.beginPath();g.moveTo(x+r,y);g.arcTo(x+w,y,x+w,y+h,r);g.arcTo(x+w,y+h,x,y+h,r);g.arcTo(x,y+h,x,y,r);g.arcTo(x,y,x+w,y,r);g.closePath();}
 function line(a,b,c,d){g.beginPath();g.moveTo(a,b);g.lineTo(c,d);g.stroke();}
 function render(now,dt){
  g.setTransform(dpr,0,0,dpr,0,0);g.clearRect(0,0,W,H);
  drawBed(now);drawShadows();
  const hd=head();const held=claw.held;
  for(const c of caps)if(c!==held&&c.wait<=0)drawCap(c,now);
  if(claw.mode==='lower'||claw.mode==='grip'||claw.mode==='lift')drawCone(hd);drawRail();drawCable(hd);const pr=prongs(hd);
  // back prong (behind the capsule), the capsule in the claw, then the front prongs and the hub
  const Rc=clawR(),back={s:0,ex:hd.x+Math.sin(claw.ang)*Rc*.4,ey:hd.y+hubR()*.3+Rc*1.1,tx:hd.x+Math.sin(claw.ang)*Rc*.2,ty:hd.y+hubR()*.3+Rc*(1.9-claw.open*.5)};drawProng(back,hd,true);
  if(held)drawCap(held,now);
  for(const p of pr)drawProng(p,hd,false);drawHub(hd);
  drawParts(dt);
  for(let i=caps.length-1;i>=0;i--)if(caps[i].dead){caps.splice(i,1);}
 }

 // ---------------------------------------------------------------- loop
 function frame(now){
  raf=0;if(dead||paused)return;let dt=Math.min(.05,(now-last)/1000||.016);last=now;frameNo++;
  for(const c of caps)if(c.wait>0){c.wait-=dt*1000;if(c.wait<=0){c.wait=0;c.born=now;}}
  // A new player's circle trails sparkles while it falls in, then lands with a small burst.
  for(const c of caps){if(!c.drop||c.wait>0||c.state!=='free')continue;
   if(c.vy>60&&frameNo%2===0)parts.push({x:c.x+rnd(-c.r*.3,c.r*.3),y:c.y-c.r*.7,vx:rnd(-20,20)*S,vy:rnd(-70,-30)*S,r:rnd(1.4,2.6)*S,c:c.self?'#FFE7A3':'#BFE6FF',t:0,life:rnd(.35,.6)});
   if(now-c.drop>350&&Math.abs(c.vy)<40&&c.y>c.r*2){c.drop=0;if(!reduced)burst(c.x,c.y+c.r*.5,c.self?16:9,c.self?['#FFE7A3','#FFD776','#FFFFFF']:['#BFE6FF','#FFFFFF','#9DB4FF']);}
   else if(now-c.drop>4000)c.drop=0;}
  if(mix){const e=now-mix.t0,tot=mix.ms;const up=clamp(e/600,0,1),dn=mix.cut?clamp(1-(now-mix.cut)/450,0,1):1;mixA=up*dn*(reduced?.4:1);
   // The machine on screen moves with the same shake (scaled down so the page stays steady around it).
   shakeAt(now,mixA);if(shakeEl){const v=reduced?0:1;shakeEl.style.setProperty('--sx',(SH.x*.22*v).toFixed(2)+'px');shakeEl.style.setProperty('--sy',(SH.y*.2*v).toFixed(2)+'px');shakeEl.style.setProperty('--sr',(SH.r*57.296*.28*v).toFixed(2)+'deg');}
   if(!mix.cut&&e>=tot&&mix.hold!==true){mix.cut=now;}
   if(mix.cut&&now-mix.cut>450){mixA=0;SH.x=SH.y=SH.r=SH.ax=SH.ay=0;if(shakeEl){shakeEl.style.setProperty('--sx','0px');shakeEl.style.setProperty('--sy','0px');shakeEl.style.setProperty('--sr','0deg');}const m=mix;mix=null;for(const c of caps)c.boost=false;m.res?.();}}
  else if(!task&&!claw.held&&now>puffAt&&caps.length&&!reduced){puffAt=now+rnd(8000,13000);if(frameNo>30)for(let i=0;i<Math.min(4,caps.length);i++){const c=caps[(Math.random()*caps.length)|0];if(c.state==='free')kick(c,Math.sqrt(2*G*H)*.28);}}
  // Sub-steps sample the shake at their own moment (the strokes are fast), so every circle feels the real motion.
  const sub=mixA>0?5:3,h=dt/sub;for(let i=0;i<sub;i++){if(mix&&mixA>0)shakeAt(now-dt*1000+(i+1)*h*1000,mixA);step(h,now);clawStep(h,now);}
  render(now,dt);
  // sleep when nothing moves (no mix, no claw task, capsules at rest, no particles)
  let moving=!!mix||!!task||parts.length>0||Math.abs(claw.av)>.02;if(!moving)for(const c of caps){if(c.wait>0||c.state==='gone'||c.glow>0||Math.abs(c.vx)+Math.abs(c.vy)>6||Math.abs(c.va)>.05){moving=true;break;}}
  rest=moving?0:rest+dt;if(rest<.6||bedH)raf=requestAnimationFrame(frame);
  // Asleep: come back for the next idle air puff so the box never looks frozen.
  else{clearTimeout(idle);idle=setTimeout(wake,Math.max(500,puffAt-now));}
 }
 let idle=0;
 function wake(){if(!raf&&!dead&&!paused&&W){last=performance.now();raf=requestAnimationFrame(frame);}}
 const ro=new ResizeObserver(()=>{if(measure())wake();});ro.observe(host);measure();claw.x=park();
 const vis=()=>{if(document.hidden){paused=true;cancelAnimationFrame(raf);raf=0;}else{paused=false;wake();}};document.addEventListener('visibilitychange',vis);
 const io=new IntersectionObserver(es=>{for(const e of es){if(!e.isIntersecting&&!mix&&!task){paused=true;cancelAnimationFrame(raf);raf=0;}else if(e.isIntersecting){paused=false;wake();}}});io.observe(host);

 // ---------------------------------------------------------------- public API
 return {
  set,
  /** Air-mix for ms (keeps mixing while hold() is pending, so a reveal can arrive). */
  mix(ms,{hold=false}={}){return new Promise(res=>{mix={t0:performance.now(),ms,res,hold,cut:0};for(let i=0;i<6;i++)SH.ph[i]=Math.random()*TAU;sound('rx_shake',ms/1000);emit('mix',{ms});wake();});},
  /** End a held mix: the target (if shown) gets the last puff and lands on top. */
  release(key){if(!mix)return;const c=key&&byKey.get(key);if(c&&c.state==='free'){c.boost=true;c.vy=-Math.sqrt(2*G*H)*.62;c.vx=(W*(.5+rnd(-.14,.14))-c.x)*1.25;}mix.hold=false;mix.cut=performance.now()+(c?260:0);},
  get mixing(){return !!mix;},
  /** Lift one ticket: travel, lower (prongs open), grip, lift, carry to the centre. Resolves with where it is. */
  async grab(key){
   const c=byKey.get(key)||null;emit('travel');
   if(c){c.win=true;await run('wait',{dur:2.2,until:()=>Math.abs(c.vx)+Math.abs(c.vy)<14&&c.y>=floorY-c.r*12});c.state='pin';c.vx=c.vy=0;}
   const tx=c?clamp(c.x,R+6,W-R-6):clamp(W*.5+rnd(-W*.18,W*.18),R+6,W-R-6);
   const dist=Math.abs(tx-claw.x);sound('rx_motor',.8+dist/W*1.1);claw.mode='move';
   await move(tx,.8+dist/W*1.1,null);await run('wait',{dur:.45,until:()=>Math.abs(claw.ang)<.03&&Math.abs(claw.av)<.12});
   const hr=hubR(),p=pivot(),goal=c?(c.y-c.r-hr*.35-2)-p.y-hr:(floorY+bedH*.35-R)-p.y-hr;
   claw.mode='lower';emit('lower');sound('rx_down',1.1);await length(Math.max(10,goal),H*.8,1,.55);
   claw.mode='grip';emit('grip');await openTo(0,.26);sound('rx_clank');
   let cap=c;
   // A ticket that was not in view comes out of the glitter bed (the bed stands for every ticket the box cannot show).
   if(!cap&&opts.bedTicket){const t=opts.bedTicket(key);if(t){cap=make(t,performance.now());const hp=holdPos();cap.x=hp.x;cap.y=hp.y;cap.spawn=performance.now();cap.win=true;caps.push(cap);byKey.set(cap.key,cap);bedTotal=Math.max(0,bedTotal-1);burst(hp.x,hp.y,24);}}
   if(cap){cap.state='held';cap.vx=cap.vy=0;claw.held=cap;}
   claw.len+=3;await run('wait',{dur:.3});
   claw.mode='lift';emit('lift');sound('rx_up',1.1);await length(24*S,H*.62,null);
   claw.mode='move';const mid=W/2;sound('rx_motor',.7);await move(mid,.7+Math.abs(mid-claw.x)/W*.8,null);
   await run('wait',{dur:.3,until:()=>Math.abs(claw.av)<.2});
   const hp=cap?{x:cap.x,y:cap.y,r:cap.r}:{x:W/2,y:H*.3,r:R};emit('present',hp);claw.mode='hold';return hp;
  },
  /** The held capsule pops open (the reveal takes over) and the claw goes home. */
  async pop(){const c=claw.held;if(c){burst(c.x,c.y,26);sound('rx_pop');c.state='gone';c.die=performance.now();byKey.delete(c.key);claw.held=null;}claw.mode='move';await openTo(.25,.3);sound('rx_motor',.6);await move(park(),.7,null);claw.mode='park';emit('park');},
  /** Remove every capsule of an entry (a winner's other tickets leave the draw). */
  remove(no){let n=0;for(const c of caps)if(c.no===no&&c.state!=='gone'&&c!==claw.held){c.state='gone';c.die=performance.now()+n*90;byKey.delete(c.key);burst(c.x,c.y,8,['#FFD776','#FFFFFF']);n++;}if(n)sound('rx_fade');wake();return n;},
  puff(){for(const c of caps)if(c.state==='free'&&Math.random()<.5)kick(c,Math.sqrt(2*G*H)*.35);wake();},
  hit(x,y){let best=null;for(const c of caps){if(c.state==='gone'||c.wait>0)continue;const dx=c.x-x,dy=c.y-y;if(dx*dx+dy*dy<=c.r*c.r*1.2)best=c;}if(best&&best.state==='free'){best.vy-=Math.sqrt(2*G*H)*.25;best.va+=rnd(-6,6);wake();}return best?{key:best.key,no:best.no,k:best.k,n:best.n,name:best.name,self:best.self,x:best.x,y:best.y,r:best.r}:null;},
  count(){return caps.filter(c=>c.state!=='gone').length;},
  has(key){return byKey.has(key);},
  get size(){return {w:W,h:H,r:R};},
  get busy(){return !!task||!!mix||claw.mode!=='park';},
  wake,
  destroy(){dead=true;cancelAnimationFrame(raf);clearTimeout(idle);ro.disconnect();io.disconnect();document.removeEventListener('visibilitychange',vis);if(shakeEl){shakeEl.style.removeProperty('--sx');shakeEl.style.removeProperty('--sy');shakeEl.style.removeProperty('--sr');}},
 };
}
