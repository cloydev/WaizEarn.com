// Pald Earn sound engine — original sounds synthesized in the browser (Web Audio). No downloads, no samples, no licences.
// The context starts only after a real tap/keypress. Everything respects Settings (sound on/off, volume), pauses while an ad
// plays or the tab is hidden, and is limited (voice cap, per-kind rate limit) so rapid UI never turns into noise.
export function createAudio(preferences){
 let ctx=null,master=null,bus=null,verb=null,noiseBuf=null,unlocked=false,paused=false,voices=0;const last=new Map(),live=new Set();
 const prefs=()=>preferences?.()||{};
 const enabled=()=>prefs().sound!==false;
 const volume=()=>Math.min(1,Math.max(0,Number(prefs().volume??65)/100));
 const level=()=>enabled()&&!paused&&!document.hidden?volume()*.5:0;
 function impulse(seconds=1.4,decay=3.2){const rate=ctx.sampleRate,len=Math.floor(rate*seconds),buf=ctx.createBuffer(2,len,rate);for(let c=0;c<2;c++){const d=buf.getChannelData(c);for(let i=0;i<len;i++)d[i]=(Math.random()*2-1)*Math.pow(1-i/len,decay);}return buf;}
 async function unlock(){
  if(!enabled()||paused||document.hidden)return;
  try{const AC=window.AudioContext||window.webkitAudioContext;if(!AC)return;
   if(!ctx){ctx=new AC({latencyHint:'interactive'});master=ctx.createGain();master.gain.value=level();
    const limiter=ctx.createDynamicsCompressor();limiter.threshold.value=-14;limiter.knee.value=8;limiter.ratio.value=10;limiter.attack.value=.003;limiter.release.value=.18;
    bus=ctx.createGain();verb=ctx.createConvolver();verb.buffer=impulse();const wet=ctx.createGain();wet.gain.value=.16;
    bus.connect(master);bus.connect(verb).connect(wet).connect(master);master.connect(limiter).connect(ctx.destination);
    noiseBuf=ctx.createBuffer(1,ctx.sampleRate*1.5,ctx.sampleRate);const nd=noiseBuf.getChannelData(0);for(let i=0;i<nd.length;i++)nd[i]=Math.random()*2-1;}
   if(ctx.state==='suspended')await ctx.resume();unlocked=ctx.state==='running';
  }catch{unlocked=false;}
 }
 function sync(){if(master)master.gain.setTargetAtTime(level(),ctx.currentTime,.03);if(!level())stop();}
 function stop(){for(const n of live)try{n.stop();}catch{}live.clear();voices=0;}
 function setPaused(v){paused=!!v;sync();}
 const track=node=>{voices++;live.add(node);node.onended=()=>{live.delete(node);voices=Math.max(0,voices-1);};};
 const env=(g,at,peak,attack,dur)=>{g.gain.setValueAtTime(.0001,at);g.gain.exponentialRampToValueAtTime(Math.max(.0002,peak),at+attack);g.gain.exponentialRampToValueAtTime(.0001,at+dur);};
 /** Plain oscillator voice with optional glide, filter and vibrato. */
 function tone(hz,{at=0,dur=.18,type='sine',gain=.14,to=0,attack=.006,lp=0,q=.7,detune=0,out=bus}={}){
  if(!ctx||voices>=28)return;const t0=ctx.currentTime+at,o=ctx.createOscillator(),g=ctx.createGain();o.type=type;o.detune.value=detune;
  o.frequency.setValueAtTime(hz,t0);if(to)o.frequency.exponentialRampToValueAtTime(Math.max(20,to),t0+dur*.9);
  let tail=o;if(lp){const f=ctx.createBiquadFilter();f.type='lowpass';f.frequency.setValueAtTime(lp,t0);f.Q.value=q;o.connect(f);tail=f;}
  env(g,t0,gain,attack,dur);tail.connect(g).connect(out);track(o);o.start(t0);o.stop(t0+dur+.05);
 }
 /** FM bell/glass: carrier + modulator at a ratio, index decaying with the note (bright attack, round tail). */
 function bell(hz,{at=0,dur=.9,gain=.12,ratio=3.5,index=2.2,out=bus}={}){
  if(!ctx||voices>=26)return;const t0=ctx.currentTime+at,c=ctx.createOscillator(),m=ctx.createOscillator(),mg=ctx.createGain(),g=ctx.createGain();
  c.frequency.value=hz;m.frequency.value=hz*ratio;mg.gain.setValueAtTime(hz*index,t0);mg.gain.exponentialRampToValueAtTime(hz*.05,t0+dur*.8);
  m.connect(mg).connect(c.frequency);env(g,t0,gain,.004,dur);c.connect(g).connect(out);track(c);track(m);c.start(t0);m.start(t0);c.stop(t0+dur+.05);m.stop(t0+dur+.05);
 }
 /** Filtered noise: whooshes, ticks, creaks and shimmer. */
 function noise({at=0,dur=.2,gain=.08,type='bandpass',freq=1200,to=0,q=1.2,attack=.01,out=bus}={}){
  if(!ctx||!noiseBuf||voices>=28)return;const t0=ctx.currentTime+at,s=ctx.createBufferSource(),f=ctx.createBiquadFilter(),g=ctx.createGain();
  s.buffer=noiseBuf;s.loop=true;f.type=type;f.Q.value=q;f.frequency.setValueAtTime(freq,t0);if(to)f.frequency.exponentialRampToValueAtTime(Math.max(40,to),t0+dur);
  env(g,t0,gain,attack,dur);s.connect(f).connect(g).connect(out);track(s);s.start(t0,Math.random());s.stop(t0+dur+.05);
 }
 /** Soft piano-like voice: stacked harmonics with faster decay on the upper partials. */
 /** Sustained filtered noise (air, blowers): rises, holds, then cuts — unlike noise(), which decays all the way. */
 function air(dur,{at=0,gain=.05,f0=300,f1=900,q=.6,type='bandpass'}={}){
  if(!ctx||!noiseBuf||voices>=26)return;const t0=ctx.currentTime+at,s=ctx.createBufferSource(),f=ctx.createBiquadFilter(),g=ctx.createGain();
  s.buffer=noiseBuf;s.loop=true;f.type=type;f.Q.value=q;f.frequency.setValueAtTime(f0,t0);f.frequency.linearRampToValueAtTime(f1,t0+dur*.6);f.frequency.linearRampToValueAtTime(f0*1.25,t0+dur);
  g.gain.setValueAtTime(.0001,t0);g.gain.exponentialRampToValueAtTime(gain,t0+Math.min(1,dur*.2));g.gain.setValueAtTime(gain,t0+Math.max(.3,dur-.45));g.gain.exponentialRampToValueAtTime(.0001,t0+dur);
  s.connect(f).connect(g).connect(bus);track(s);s.start(t0,Math.random());s.stop(t0+dur+.05);
 }
 /** A small DC motor: sawtooth + octave square through a resonant low-pass, gear chatter from a fast LFO, brush hiss. */
 function motor(dur,{at=0,f0=90,f1=120,gain=.034}={}){
  if(!ctx||voices>=24)return;dur=Math.max(.15,dur);const t0=ctx.currentTime+at,o=ctx.createOscillator(),o2=ctx.createOscillator(),lfo=ctx.createOscillator(),lg=ctx.createGain(),f=ctx.createBiquadFilter(),g=ctx.createGain(),g2=ctx.createGain();
  o.type='sawtooth';o2.type='square';
  for(const [osc,m] of [[o,1],[o2,2.01]]){osc.frequency.setValueAtTime(f0*m,t0);osc.frequency.linearRampToValueAtTime(f1*m,t0+dur*.35);osc.frequency.linearRampToValueAtTime(f0*1.04*m,t0+dur);}
  lfo.frequency.value=23;lg.gain.value=f0*.045;lfo.connect(lg);lg.connect(o.frequency);lg.connect(o2.frequency);
  f.type='lowpass';f.frequency.value=950;f.Q.value=3;g2.gain.value=.35;o.connect(f);o2.connect(g2).connect(f);f.connect(g).connect(bus);
  g.gain.setValueAtTime(.0001,t0);g.gain.exponentialRampToValueAtTime(gain,t0+.06);g.gain.setValueAtTime(gain,t0+Math.max(.08,dur-.12));g.gain.exponentialRampToValueAtTime(.0001,t0+dur);
  track(o);track(o2);track(lfo);o.start(t0);o2.start(t0);lfo.start(t0);o.stop(t0+dur+.05);o2.stop(t0+dur+.05);lfo.stop(t0+dur+.05);
  air(dur,{at,gain:gain*.32,f0:1300,f1:1700,q:2.4});
 }
 function keys(hz,{at=0,dur=.9,gain=.13}={}){[[1,1],[2,.42],[3,.18],[4,.08]].forEach(([h,a],i)=>tone(hz*h,{at,dur:dur*(1-i*.18),type:i?'sine':'triangle',gain:gain*a,attack:.004,detune:i?3:0}));}
 const ROOT={'trace-trail':659.25,'pop-quiz':523.25,'piano-rush':440,'pair-peek':587.33,'hue-hunt':698.46,'stack-snap':392,'orbit-tap':783.99,'slide-path':493.88};
 const PENTA=[261.63,293.66,329.63,392,440,523.25,587.33,659.25];
 const semi=(hz,n)=>hz*Math.pow(2,n/12);
 const SOUNDS={
  tap:()=>{bell(1760,{dur:.07,gain:.035,ratio:2.01,index:.8});noise({dur:.03,gain:.025,type:'highpass',freq:5200,attack:.002});},
  toggle:v=>{v?(tone(660,{dur:.07,gain:.07}),tone(990,{at:.05,dur:.09,gain:.07})):(tone(880,{dur:.07,gain:.06}),tone(587,{at:.05,dur:.09,gain:.06}));},
  open:()=>{noise({dur:.24,gain:.05,freq:500,to:2400,q:.9});tone(523.25,{at:.02,dur:.22,gain:.035,type:'triangle'});},
  close:()=>noise({dur:.18,gain:.04,freq:2200,to:450,q:.9}),
  nav:()=>noise({dur:.12,gain:.022,freq:1400,to:2600,q:.8}),
  coin:()=>{tone(987.77,{dur:.08,type:'square',gain:.045,lp:4200});tone(1318.51,{at:.07,dur:.32,type:'square',gain:.05,lp:5200});bell(2637,{at:.07,dur:.4,gain:.03,ratio:2,index:1});},
  reward:()=>{[0,.09,.18,.28].forEach((d,i)=>{tone(semi(987.77,i*2),{at:d,dur:.1,type:'square',gain:.035,lp:4200});tone(semi(1318.51,i*2),{at:d+.06,dur:.24,type:'square',gain:.038,lp:5200});});noise({at:.12,dur:.6,gain:.03,type:'highpass',freq:7000,attack:.05});bell(2093,{at:.36,dur:.9,gain:.05,ratio:2,index:1.2});},
  chest:()=>{noise({dur:.32,gain:.06,freq:220,to:640,q:6});[1046.5,1318.51,1567.98,2093].forEach((f,i)=>bell(f,{at:.26+i*.075,dur:.75,gain:.07,ratio:3.01,index:1.6}));noise({at:.3,dur:.9,gain:.035,type:'highpass',freq:6500,attack:.08});tone(130.81,{at:.26,dur:.5,gain:.06,type:'sine'});},
  win:()=>{[523.25,659.25,783.99,1046.5].forEach((f,i)=>bell(f,{at:i*.09,dur:.6,gain:.08,ratio:2.01,index:1.4}));[523.25,659.25,783.99].forEach(f=>tone(f,{at:.36,dur:.9,type:'sawtooth',gain:.025,lp:1800}));bell(1318.51,{at:.45,dur:1.1,gain:.06});},
  promotion:tier=>{tier=Math.min(6,Math.max(1,Number(tier)||1));const base=[261.63,293.66,329.63,349.23,392,440][tier-1];const chord=[1,1.25,1.5,2].slice(0,tier<3?3:4);
   noise({dur:.5+tier*.06,gain:.04,freq:300,to:3000+tier*600,q:.7});
   chord.forEach((r,i)=>{tone(base*r,{at:.08+i*.07,dur:.9+tier*.12,type:'sawtooth',gain:.03,lp:900+tier*400,attack:.03});tone(base*r*2,{at:.08+i*.07,dur:.8,type:'triangle',gain:.02});});
   if(tier>=2)tone(base/2,{at:.08,dur:1+tier*.15,type:'sine',gain:.08});
   const arp=[2,2.5,3,4,5,6].slice(0,2+tier);arp.forEach((r,i)=>bell(base*r,{at:.45+i*.06,dur:.7,gain:.05,ratio:2.01,index:1.3}));
   if(tier>=5)noise({at:.5,dur:1.2,gain:.035,type:'highpass',freq:7500,attack:.1});if(tier>=6)[4,5,6,8].forEach((r,i)=>bell(base*r,{at:.95+i*.05,dur:1.3,gain:.045,ratio:3.5,index:1.8}));},
  error:()=>{tone(233.08,{dur:.12,type:'triangle',gain:.09,lp:900});tone(185,{at:.1,dur:.2,type:'triangle',gain:.08,lp:700});},
  count:()=>{noise({dur:.04,gain:.05,freq:1800,q:8,attack:.002});tone(1200,{dur:.05,gain:.04});},
  go:()=>{noise({dur:.3,gain:.05,freq:400,to:4000,q:.8});[523.25,783.99,1046.5].forEach((f,i)=>bell(f,{at:.05+i*.03,dur:.55,gain:.07,ratio:2,index:1.1}));},
  tick:()=>tone(1568,{dur:.035,gain:.035,type:'square',lp:3000}),
  // Spin Wheel (2026-10-29): a wooden-peg clack per slice, the launch whoosh, a ticket stamp and the jackpot fanfare.
  wtick:()=>{noise({dur:.028,gain:.06,type:'bandpass',freq:2600,q:4,attack:.001});tone(1900,{dur:.022,gain:.028,type:'triangle',to:1400});},
  // Pald Raffle crystal box (2026-10-29): capsules, the air-mix, the claw.
  rx_drop:()=>{noise({dur:.05,gain:.04,type:'bandpass',freq:1500,q:3,attack:.002});tone(560,{dur:.07,gain:.035,type:'triangle',to:360});},
  rx_hit:v=>{v=Math.min(1,Math.max(0,Number(v)||0));noise({dur:.022,gain:.012+.042*v,type:'bandpass',freq:1700+Math.random()*2300,q:4,attack:.001});tone(850+Math.random()*1500,{dur:.02,gain:.007+.02*v,type:'triangle'});},
  rx_mix:d=>{d=Math.min(16,Math.max(1.5,Number(d)||10));air(d,{gain:.06,f0:300,f1:1000,q:.55});air(d,{gain:.035,f0:140,f1:220,q:.7,type:'lowpass'});tone(52,{dur:d,gain:.045,type:'sawtooth',lp:150,attack:.9});
   for(let i=0;i<24;i++){const at=d-2.6+i*.105;if(at>0)noise({at,dur:.05,gain:.018+.034*i/24,type:'bandpass',freq:950,q:3,attack:.002});}},
  // The box being shaken (2026-10-30): a soft thump on every stroke, a glassy tick, a low body; the circles' own hits rattle on top.
  rx_shake:d=>{d=Math.min(16,Math.max(1.2,Number(d)||10));const n=Math.floor(d/.232);for(let i=0;i<n;i++){const at=i*.232+(Math.random()-.5)*.03,e=Math.min(1,(i+1)/5,(n-i)/4);noise({at:Math.max(0,at),dur:.08,gain:.05*e,type:'lowpass',freq:190,q:.8,attack:.003});noise({at:Math.max(0,at+.012),dur:.035,gain:.014*e,type:'bandpass',freq:2100+Math.random()*900,q:4,attack:.001});}tone(46,{dur:d,gain:.028,type:'triangle',lp:120,attack:.5});},
  rx_motor:d=>motor(Number(d)||.8,{f0:84,f1:126,gain:.034}),
  rx_down:d=>{motor(Number(d)||.9,{f0:150,f1:118,gain:.028});tone(760,{dur:Number(d)||.9,gain:.008,type:'sine',to:520,attack:.05});},
  rx_up:d=>{motor(Number(d)||.9,{f0:118,f1:176,gain:.031});tone(520,{dur:Number(d)||.9,gain:.008,type:'sine',to:780,attack:.05});},
  rx_clank:()=>{bell(560,{dur:.45,gain:.07,ratio:2.76,index:3.4});bell(1320,{at:.005,dur:.3,gain:.04,ratio:3.93,index:2.2});noise({dur:.04,gain:.07,type:'highpass',freq:3000,attack:.001});tone(150,{dur:.14,gain:.09,to:70});},
  rx_pop:()=>{noise({dur:.09,gain:.07,type:'highpass',freq:2400,attack:.001});tone(320,{dur:.14,gain:.06,to:1500});bell(2093,{at:.06,dur:.6,gain:.05,ratio:2.01,index:1});bell(2637,{at:.12,dur:.7,gain:.04,ratio:2.01,index:1});},
  rx_fade:()=>{[1567.98,1318.51,1046.5].forEach((f,i)=>bell(f,{at:i*.07,dur:.35,gain:.028,ratio:2.01,index:.8}));},
  rx_seal:()=>{noise({dur:.3,gain:.05,type:'lowpass',freq:600,to:200,attack:.01});bell(420,{at:.18,dur:.35,gain:.05,ratio:2.76,index:2.4});tone(110,{at:.18,dur:.16,gain:.08,to:60});},
  rx_whoosh:()=>noise({dur:.4,gain:.05,freq:400,to:2600,q:.9,attack:.05}),
  rx_win:()=>{tone(92,{dur:.42,gain:.12,to:42});noise({dur:.6,gain:.045,type:'highpass',freq:5000,attack:.01});
   [523.25,659.25,783.99,1046.5].forEach((f,i)=>{tone(f,{at:.02+i*.07,dur:1.3,type:'sawtooth',gain:.022,lp:2600,attack:.02});tone(f*1.005,{at:.02+i*.07,dur:1.3,type:'square',gain:.011,lp:1800,attack:.02});});
   [1046.5,1318.51,1567.98,2093,2637.02].forEach((f,i)=>bell(f,{at:.35+i*.08,dur:1.1,gain:.045,ratio:3.01,index:1.6}));noise({at:.4,dur:1.6,gain:.028,type:'highpass',freq:7000,attack:.2});},
  spin:()=>{noise({dur:.9,gain:.05,freq:260,to:2400,q:.7,attack:.05});tone(196,{dur:.7,gain:.035,type:'sawtooth',to:587,lp:1300,attack:.04});},
  ticket:()=>{noise({dur:.06,gain:.05,type:'lowpass',freq:900,attack:.002});bell(1318.51,{at:.04,dur:.45,gain:.06,ratio:2.01,index:1.2});bell(1975.53,{at:.11,dur:.55,gain:.05,ratio:2.01,index:1.1});},
  jackpot:()=>{SOUNDS.reward();[523.25,659.25,783.99,1046.5,1318.51,1567.98,2093].forEach((f,i)=>bell(f,{at:.3+i*.075,dur:1.3,gain:.055,ratio:3.01,index:1.8}));noise({at:.32,dur:1.8,gain:.04,type:'highpass',freq:7000,attack:.12});tone(130.81,{at:.3,dur:1.6,gain:.07});tone(196,{at:.3,dur:1.6,gain:.04,type:'triangle'});},
  timeout:()=>{tone(392,{dur:.16,type:'triangle',gain:.08,lp:1200});tone(311.13,{at:.14,dur:.32,type:'triangle',gain:.08,lp:900,to:280});},
  lose:()=>{[392,349.23,311.13,261.63].forEach((f,i)=>tone(f,{at:i*.13,dur:.26,type:'triangle',gain:.07,lp:1000}));},
  miss:()=>{tone(130,{dur:.18,gain:.12,to:70});noise({dur:.08,gain:.05,type:'lowpass',freq:500});},
  flip:()=>{noise({dur:.07,gain:.05,freq:2600,to:1400,q:2,attack:.003});tone(740,{dur:.05,gain:.025,type:'triangle',to:600});},
  move:(_,g)=>tone(g==='slide-path'?330:520,{dur:.09,gain:.05,type:'triangle',to:g==='slide-path'?440:640}),
  correct:(_,g)=>{const r=ROOT[g]||523.25;if(g==='stack-snap'){tone(110,{dur:.14,gain:.14,to:60});bell(r,{at:.02,dur:.35,gain:.06});return;}bell(r,{dur:.45,gain:.08,ratio:2.01,index:1.2});bell(r*1.5,{at:.06,dur:.5,gain:.06,ratio:2.01,index:1});},
  perfect:(_,g)=>{const r=ROOT[g]||523.25;bell(r,{dur:.4,gain:.08});bell(r*1.5,{at:.05,dur:.5,gain:.07});bell(r*2,{at:.1,dur:.7,gain:.06,ratio:3.5,index:1.6});noise({at:.08,dur:.35,gain:.025,type:'highpass',freq:7000});},
  combo:(v,g)=>{const step=Math.min(12,Math.max(0,Number(v)||0));bell(semi(ROOT[g]||523.25,step),{dur:.35,gain:.07,ratio:2.01,index:1.1});},
  match:(_,g)=>{const r=ROOT[g]||587.33;bell(r,{dur:.35,gain:.07});bell(r*1.25,{at:.06,dur:.4,gain:.06});bell(r*1.5,{at:.12,dur:.6,gain:.06});},
  solved:(_,g)=>SOUNDS.match(0,g),
  piano:(lane)=>keys(PENTA[(Number(lane)||0)%PENTA.length]*2,{dur:.85,gain:.12}),
 };
 function play(kind='tap',game='',value=0){
  if(!enabled()||paused||document.hidden||!unlocked||ctx?.state!=='running'||volume()===0)return;
  const now=performance.now(),gap={tap:55,nav:90,open:120,close:120,count:80,tick:60,flip:40,move:40,wtick:22,rx_hit:26,rx_drop:45,rx_motor:200,rx_mix:400,rx_shake:400}[kind]??30;if(now-(last.get(kind)||0)<gap)return;last.set(kind,now);sync();
  const fn=SOUNDS[kind]||SOUNDS.tap;try{fn(value,game);}catch{}
 }
 const gesture=()=>{unlock();};
 document.addEventListener('pointerdown',gesture,{capture:true,passive:true});
 document.addEventListener('keydown',e=>{if(!e.repeat)gesture();},{capture:true});
 document.addEventListener('visibilitychange',()=>{sync();if(document.hidden)ctx?.suspend?.().catch(()=>{});else if(unlocked)ctx?.resume?.().catch(()=>{});});
 /** True once a real tap unlocked sound (the live room shows "Tap for sound" until then). */
 const ready=()=>!!(unlocked&&ctx&&ctx.state==='running');
 return {play,unlock,sync,enabled,setPaused,ready};
}
