// How it works · visual examples. Every help step can show a tiny animated scene that demonstrates it.
// scene(key, art) → HTML. Game steps: '<game>:<0-2>'. App steps: 'flow:a>b' (art keys), 'pop:<art>:<badge>',
// 'energy', 'calendar', 'podium', 'ladder', 'invite', 'xp', 'shield', 'piggy'. Pure SVG/CSS (pald-screens.css "hv-");
// the motion is decorative and stops under reduced motion. Nothing here reads state.
const S=(cls,body)=>`<svg class="hv-svg ${cls}" viewBox="0 0 120 84" aria-hidden="true">${body}</svg>`;
const tap=(x,y,cls='')=>`<g class="hv-tap ${cls}"><circle class="hv-ripple" cx="${x}" cy="${y}" r="10"/><circle class="hv-dot" cx="${x}" cy="${y}" r="5"/></g>`;
const chest=(x,y,cls='')=>`<g class="hv-chest ${cls}" transform="translate(${x} ${y})"><g class="hv-chest-in"><rect x="-12" y="-3" width="24" height="14" rx="3" class="c-body"/><path d="M-12 -3a12 8 0 0 1 24 0z" class="c-lid"/><rect x="-2.5" y="-1" width="5" height="6" rx="1.2" class="c-lock"/><path class="c-spark" d="M0 -14v-6M-10 -11l-4 -4M10 -11l4 -4"/></g></g>`;
const heart=(x,y,cls='')=>`<path class="hv-heart ${cls}" transform="translate(${x} ${y})" d="M0 3C-6-2-5-7-1.5-6.5 0-6.3 0-5 0-5S0-6.3 1.5-6.5C5-7 6-2 0 3Z"/>`;
const T='M10 66C26 66 22 40 44 38S70 58 84 42 96 18 110 18';
const ticket=(x,y,cls='')=>`<g class="hv-ticket ${cls}" transform="translate(${x} ${y})"><g class="hv-ticket-in"><path class="tk-body" d="M-20 -12h40v7a5 5 0 0 0 0 10v7h-40v-7a5 5 0 0 0 0-10z"/><path class="tk-perf" d="M-7 -10v20"/><text class="tk-t" x="6" y="3.5">#12</text></g></g>`;
const cards=(n,cls,fn)=>Array.from({length:n},(_,i)=>fn(i)).join('');
const SHAPES=['<circle r="4.5"/>','<path d="M0-5 5 4H-5Z"/>','<rect x="-4" y="-4" width="8" height="8" rx="1"/>','<path d="M0-5 1.5-1.5 5.5-1.5 2.3 1 3.5 5 0 2.6-3.5 5-2.3 1-5.5-1.5-1.5-1.5Z"/>'];

const GAME={
 'trace-trail':[
  S('hv-trace',`<path class="tr-lane" d="${T}"/><path class="tr-mid" d="${T}"/><circle class="tr-cp" cx="44" cy="38" r="5"/><circle class="tr-cp" cx="84" cy="42" r="5"/><circle class="tr-start" cx="10" cy="66" r="7"/>${tap(10,66,'hold')}<text class="hv-lab" x="24" y="81">HOLD</text>`),
  S('hv-trace',`<path class="tr-lane" d="${T}"/><path class="tr-mid" d="${T}"/><path class="tr-done" d="${T}" pathLength="100"/><circle class="tr-cp c1" cx="44" cy="38" r="5"/><circle class="tr-cp c2" cx="84" cy="42" r="5"/><circle class="tr-run" r="5"><animateMotion dur="3.2s" repeatCount="indefinite" path="${T}" keyPoints="0;1;1" keyTimes="0;.8;1" calcMode="linear"/></circle>`),
  S('hv-trace',`<path class="tr-lane" d="${T}"/><path class="tr-mid" d="${T}"/><g class="tr-drift"><circle class="tr-run" cx="62" cy="50" r="5"/></g><g class="hv-miss"><text class="hv-bad" x="82" y="76">OUT</text>${heart(74,73,'lost')}</g>`),
 ],
 'pop-quiz':[
  S('hv-quiz',`<rect class="q-card" x="10" y="6" width="100" height="72" rx="10"/><rect class="q-line" x="20" y="16" width="50" height="5" rx="2.5"/><rect class="q-line s" x="20" y="25" width="34" height="5" rx="2.5"/>${cards(4,'',i=>`<rect class="q-opt" x="${i%2?62:20}" y="${i<2?40:58}" width="38" height="13" rx="5"/>`)}<circle class="q-ring-t" cx="95" cy="21" r="8"/><circle class="q-ring" cx="95" cy="21" r="8" pathLength="100"/><text class="hv-lab c" x="95" y="24">12</text>`),
  S('hv-quiz',`<rect class="q-card" x="10" y="6" width="100" height="72" rx="10"/><rect class="q-line" x="20" y="16" width="50" height="5" rx="2.5"/>${cards(3,'',i=>`<rect class="q-opt" x="${i%2?62:20}" y="${i<2?40:58}" width="38" height="13" rx="5"/>`)}<rect class="q-opt q-ok" x="62" y="58" width="38" height="13" rx="5"/>${tap(81,64,'once')}<text class="hv-plus" x="82" y="36">+160</text>`),
  S('hv-quiz',`${cards(5,'',i=>`<circle class="q-dot" cx="${16+i*15}" cy="42" r="5.5" style="--i:${i}"/>`)}<path class="hv-arrow-s" d="M88 42h6"/>${chest(106,42,'late')}`),
 ],
 'piano-rush':[
  S('hv-piano',`${cards(4,'',i=>`<rect class="p-lane" x="${12+i*24}" y="4" width="22" height="76" rx="4"/>`)}<line class="p-hit" x1="10" x2="110" y1="64" y2="64"/><rect class="p-note" x="37" y="0" width="20" height="9" rx="3"/>${tap(47,70,'beat')}`),
  S('hv-piano',`${cards(4,'',i=>`<rect class="p-lane" x="${12+i*24}" y="4" width="22" height="76" rx="4"/>`)}<line class="p-hit" x1="10" x2="110" y1="64" y2="64"/><rect class="p-note at" x="37" y="59.5" width="20" height="9" rx="3"/><text class="hv-good" x="60" y="40">PERFECT</text><text class="hv-lab c" x="60" y="20">COMBO ×5</text>`),
  S('hv-piano',`<text class="hv-lab" x="12" y="30">32 HITS</text><rect class="hv-bar-t" x="12" y="36" width="70" height="8" rx="4"/><rect class="hv-bar" x="12" y="36" width="70" height="8" rx="4"/>${chest(100,40,'late')}<text class="hv-bad sm" x="12" y="66">4 misses in a row = end</text>`),
 ],
 'pair-peek':[
  S('hv-pair pp0',`${cards(8,'',i=>`<g class="pp-card" transform="translate(${18+(i%4)*24} ${i<4?24:58})"><rect class="pp-face" x="-10" y="-14" width="20" height="28" rx="4"/><g class="pp-sym s${i%4}">${SHAPES[i%4]}</g><rect class="pp-back" x="-10" y="-14" width="20" height="28" rx="4"/></g>`)}`),
  S('hv-pair pp1',`${cards(8,'',i=>`<g class="pp-card${i===1||i===6?' pick p'+(i===1?1:2):''}" transform="translate(${18+(i%4)*24} ${i<4?24:58})"><rect class="pp-face" x="-10" y="-14" width="20" height="28" rx="4"/>${i===1||i===6?`<g class="pp-sym s1">${SHAPES[1]}</g>`:''}<rect class="pp-back" x="-10" y="-14" width="20" height="28" rx="4"/></g>`)}`),
  S('hv-pair pp2',`${cards(8,'',i=>`<g class="pp-card ${i<4?'matched':'down'}" transform="translate(${16+(i%4)*21} ${i<4?24:58})"><rect class="pp-face" x="-9" y="-13" width="18" height="26" rx="4"/>${i<4?`<g class="pp-sym s${i}">${SHAPES[i]}</g>`:''}<rect class="pp-back" x="-9" y="-13" width="18" height="26" rx="4"/></g>`)}${chest(106,42,'late')}`),
 ],
 'hue-hunt':[
  S('hv-hue',`${cards(9,'',i=>`<rect class="hh${i===5?' odd':''}" x="${33+(i%3)*19}" y="${12+Math.floor(i/3)*20}" width="16" height="17" rx="4"/>`)}${tap(79,41,'late')}<rect class="hh-ring" x="69" y="30" width="20" height="21" rx="6"/>`),
  S('hv-hue',`${cards(9,'',i=>`<rect class="hh${i===2?' odd':''}" x="${33+(i%3)*19}" y="${8+Math.floor(i/3)*20}" width="16" height="17" rx="4"/>`)}<rect class="hv-bar-t" x="22" y="72" width="76" height="4" rx="2"/><rect class="hv-bar drain" x="22" y="72" width="76" height="4" rx="2"/>${heart(102,18)}${heart(102,30)}${heart(102,42,'lost')}`),
  S('hv-hue',`${cards(6,'',i=>`<circle class="q-dot" cx="${14+i*13}" cy="42" r="5" style="--i:${i}"/>`)}<path class="hv-arrow-s" d="M88 42h6"/>${chest(106,42,'late')}`),
 ],
 'stack-snap':[
  S('hv-stack',`<rect class="sk-b" x="38" y="66" width="44" height="10" rx="2"/><rect class="sk-b" x="38" y="55" width="44" height="10" rx="2"/><rect class="sk-b" x="38" y="44" width="44" height="10" rx="2"/><g class="sk-move"><rect class="sk-b top" x="38" y="22" width="44" height="10" rx="2"/></g>${tap(60,12,'beat2')}`),
  S('hv-stack',`<rect class="sk-b" x="38" y="66" width="44" height="10" rx="2"/><rect class="sk-b" x="38" y="55" width="44" height="10" rx="2"/><rect class="sk-b top" x="38" y="44" width="34" height="10" rx="2"/><rect class="sk-cut" x="72" y="44" width="10" height="10" rx="2"/><path class="sk-guide" d="M72 36v44"/>`),
  S('hv-stack',`${cards(6,'',i=>`<rect class="sk-b grow" x="${30+(i%2)*2}" y="${70-i*10}" width="40" height="9" rx="2" style="--i:${i}"/>`)}<path class="hv-arrow-s" d="M84 42h6"/>${chest(104,42,'late')}`),
 ],
 'orbit-tap':[
  S('hv-orbit',`<circle class="ob-track" cx="60" cy="42" r="28"/><path class="ob-arc" d="M80 22A28 28 0 0 1 88 42"/><g class="ob-spin"><circle class="ob-mark" cx="60" cy="14" r="5"/></g>${tap(60,42,'beat3')}`),
  S('hv-orbit',`<circle class="ob-track" cx="60" cy="42" r="28"/><path class="ob-arc" d="M76 19A28 28 0 0 1 88 42"/><path class="ob-perfect" d="M81 27A28 28 0 0 1 85 33"/><circle class="ob-mark" cx="83" cy="30" r="5"/><text class="hv-good" x="60" y="47">PERFECT</text>`),
  S('hv-orbit',`<circle class="ob-track" cx="48" cy="42" r="26"/><g class="ob-swing"><circle class="ob-mark" cx="48" cy="16" r="5"/></g><path class="ob-flip" d="M40 42h16M50 37l6 5-6 5"/><text class="hv-lab" x="80" y="26">12 GATES</text>${chest(98,48,'late')}`),
 ],
 'slide-path':[
  S('hv-slide',`${cards(9,'',i=>i===4?'':`<rect class="sl-t" x="${30+(i%3)*21}" y="${10+Math.floor(i/3)*21}" width="19" height="19" rx="4"/>`)}<rect class="sl-gap" x="51" y="31" width="19" height="19" rx="4"/><g class="sl-move"><rect class="sl-t glow" x="72" y="31" width="19" height="19" rx="4"/></g>${tap(81,40,'beat4')}`),
  S('hv-slide',`${cards(9,'',i=>`<rect class="sl-t${[0,1,4,7].includes(i)?' lit l'+[0,1,4,7].indexOf(i):''}" x="${30+(i%3)*21}" y="${10+Math.floor(i/3)*21}" width="19" height="19" rx="4"/>`)}<path class="sl-pipe" d="M24 19.5H60.5V61.5" pathLength="100"/>`),
  S('hv-slide',`<text class="hv-lab" x="6" y="15">START</text>${cards(9,'',i=>`<rect class="sl-t${[0,1,4,5,8].includes(i)?' lit on':''}" x="${24+(i%3)*21}" y="${18+Math.floor(i/3)*21}" width="19" height="19" rx="4"/>`)}<path class="sl-pipe on" d="M18 27.5H54.5V48.5H75.5V69.5H90" pathLength="100"/><text class="hv-lab" x="78" y="82">FINISH</text>${chest(104,40,'late')}`),
 ],
 // Pald Raffle: weekly goals → free ticket, one-tap join, live reel with three winners.
 'raffle':[
  S('hv-raffle',`<rect class="rc-card" x="8" y="8" width="64" height="68" rx="9"/>${cards(5,'',i=>`<g class="rc-row" style="--i:${i}"><rect class="rc-box" x="15" y="${15+i*12}" width="8" height="8" rx="2"/><path class="rc-tick" d="M16.6 ${19.2+i*12}l1.9 1.9 3.6-4.2"/><rect class="rc-line" x="27" y="${17+i*12}" width="${38-i*4}" height="4" rx="2"/></g>`)}${ticket(96,42,'late')}`),
  S('hv-raffle',`<rect class="rc-join" x="20" y="50" width="80" height="22" rx="11"/><text class="rc-join-t" x="60" y="65">JOIN · FREE</text>${tap(60,61,'once')}${ticket(60,24,'pop')}`),
  // 2: the crystal box — capsules inside, the claw travels, dips and lifts the drawn capsule (2026-10-29).
  S('hv-rxbox',`<rect class="rxh-glass" x="16" y="12" width="88" height="66" rx="9"/><rect class="rxh-rail" x="20" y="16" width="80" height="3.4" rx="1.7"/>${cards(10,'',i=>`<circle class="rxh-cap c${i%4}" cx="${27+(i%5)*16.5+(i>4?8:0)}" cy="${i>4?60:71}" r="6.4"/>`)}<circle class="rxh-cap c1 rxh-target" cx="60" cy="60" r="6.4"/><g class="rxh-claw"><line class="rxh-cable" x1="0" y1="19" x2="0" y2="30"/><circle class="rxh-hub" cx="0" cy="32" r="3.6"/><path class="rxh-prong" d="M-1.6 34.5l-5.5 5.5 2.8 5.5M1.6 34.5l5.5 5.5-2.8 5.5"/><circle class="rxh-won" cx="0" cy="42" r="6.4"/></g><path class="rxh-glint" d="M22 22v46"/>`),
  // 3: videos → a bonus ticket (the face appears twice).
  S('hv-rxvid',`<rect class="rxh-play" x="8" y="20" width="36" height="44" rx="9"/><path class="rxh-tri" d="M21 33l12 9-12 9z"/><text class="rxh-x" x="26" y="77">×20</text><path class="hv-arrow-s" d="M50 42h12"/>${ticket(88,42,'pop')}<text class="rxh-plus" x="104" y="20">+1</text>`),
  // 4: fair draw — fingerprint first, public beacon at the close, the phone checks.
  S('hv-rxfair',`<g class="rxh-step s1"><circle cx="20" cy="38" r="13"/><path d="M15 37h10v8H15zM17 37v-3.5a3 3 0 0 1 6 0V37"/></g><path class="rxh-link l1" d="M35 38h10"/><g class="rxh-step s2"><circle cx="60" cy="38" r="13"/><path d="M48 38h24M60 26c-5.5 4-5.5 20 0 24M60 26c5.5 4 5.5 20 0 24"/></g><path class="rxh-link l2" d="M75 38h10"/><g class="rxh-step s3"><circle cx="100" cy="38" r="13"/><path d="M94 38.5l4 4 8-8.5"/></g><text class="rxh-cap-t" x="20" y="66">HASH</text><text class="rxh-cap-t" x="60" y="66">drand</text><text class="rxh-cap-t" x="100" y="66">CHECK</text>`),
 ],
 // Key Rooms (2026-10-29, Join first since 10-30): video → key · keys cost a little more · top 10 ranking · 8 rooms a day, join one.
 'rooms':[
  S('hv-rooms',`<rect class="rmh-pod" x="8" y="18" width="40" height="48" rx="9"/><rect class="rmh-play" x="16" y="28" width="24" height="28" rx="6"/><path class="rmh-tri" d="M25 36l8 6-8 6z"/><path class="hv-arrow-s" d="M54 42h12"/>${[0,1,2].map(i=>`<g class="rmh-key k k${i+1}" transform="translate(${76+i*0} ${26+i*16})"><circle cx="0" cy="0" r="5"/><rect x="4" y="-1.6" width="16" height="3.2" rx="1.2"/><rect x="14" y="1.2" width="2.6" height="4.2" rx=".6"/><rect x="18" y="1.2" width="2.2" height="3.2" rx=".6"/></g>`).join('')}<text class="rmh-lab" x="28" y="76">80 s</text>`),
  S('hv-rooms',`${[1,2,2,3,4].map((c,i)=>`<g transform="translate(${10+i*21} 18)">${Array.from({length:c},(_,j)=>`<rect class="rmh-bar${i<3?' on':''}" x="0" y="${40-j*9}" width="16" height="7" rx="2"/>`).join('')}<text class="rmh-lab" x="8" y="58">${c}</text></g>`).join('')}<text class="rmh-lab" x="60" y="12">VIDEOS / KEY</text>`),
  S('hv-rooms',`${[0,1,2,3].map(i=>`<rect class="rmh-row${i===0?' g':''}" x="10" y="${10+i*17}" width="100" height="13" rx="5"/><text class="rmh-lab" x="20" y="${19.5+i*17}">${i+1}</text><path class="rmh-gem" transform="translate(${92} ${16.5+i*17})" d="M0-4.5 4 0 0 4.5-4 0z"/>`).join('')}<text class="rmh-lab" x="56" y="80">TOP 10 WIN</text>`),
  S('hv-rooms',`${Array.from({length:8},(_,i)=>`<rect class="rmh-slot${i===4?' live':''}" x="${8+(i%4)*27}" y="${12+Math.floor(i/4)*30}" width="22" height="24" rx="5"/><text class="rmh-lab" x="${19+(i%4)*27}" y="${28+Math.floor(i/4)*30}">${i+1}</text>`).join('')}<text class="rmh-lab" x="60" y="80">8 × 3 H · JOIN 1</text>`),
 ],
};

/** App help scenes built from the app's own art (passed in), so the same items people see in the app appear in the example. */
function app(key,art){
 const [kind,a='',b='']=key.split(/[:>]/);
 if(kind==='flow')return `<div class="hv hv-flow"><span class="hv-i a">${art(a,34)}</span><span class="hv-chev"><i></i><i></i><i></i></span><span class="hv-i b">${art(b,34)}</span><b class="hv-coin" aria-hidden="true"></b></div>`;
 if(kind==='pop')return `<div class="hv hv-pop"><span class="hv-i">${art(a,46)}</span>${b?`<b class="hv-badge">${b}</b>`:''}<i class="hv-sparks" aria-hidden="true"><i></i><i></i><i></i></i></div>`;
 if(kind==='energy')return `<div class="hv hv-energy"><span class="hv-ring">${Array.from({length:10},(_,i)=>`<i style="--a:${i*36}deg;--i:${i}"></i>`).join('')}</span><span class="hv-i">${art('energy',30)}</span><b class="hv-badge">+1 · 10m</b></div>`;
 if(kind==='calendar')return `<div class="hv hv-cal">${Array.from({length:7},(_,i)=>`<i style="--i:${i}"><b>${i+1}</b></i>`).join('')}</div>`;
 if(kind==='podium')return `<div class="hv hv-podium"><i class="p2"><b>2</b></i><i class="p1"><b>${art('trophy',22)}</b></i><i class="p3"><b>3</b></i></div>`;
 if(kind==='ladder')return `<div class="hv hv-ladder">${['D','C','B','A'].map((l,i)=>`<span style="--i:${i}">${art('league:'+l+'5',26)}</span>`).join('')}</div>`;
 if(kind==='invite')return `<div class="hv hv-invite"><span class="hv-face">${art(a||'profile',28)}</span><span class="hv-link"><i></i><i></i><i></i></span><span class="hv-face b">${art(b||'friends',28)}</span><b class="hv-badge">${art('league-star',20)}</b></div>`;
 // Watch ads → +score on your board & +Gold in the prize pool → a bigger ranking reward.
 if(kind==='adrank')return `<div class="hv hv-adrank"><span class="hv-i a">${art('ad',24)}</span><i class="hv-arr"></i><span class="hv-gain"><b>${b||'+2,000'}</b><span>${art('gold',16)}<em>+</em></span></span><i class="hv-arr r2"></i><span class="hv-i b">${art('trophy',24)}<i class="hv-rain" aria-hidden="true"><i></i><i></i><i></i></i></span></div>`;
 if(kind==='level')return `<div class="hv hv-pop"><span class="hv-i lv">${art('level:'+(a||'1'),48)}</span><i class="hv-sparks" aria-hidden="true"><i></i><i></i><i></i></i></div>`;
 if(kind==='xp')return `<div class="hv hv-xp"><span class="hv-i">${art('xp',30)}</span><span class="hv-xbar"><i></i></span><b class="hv-badge">LEVEL UP</b></div>`;
 return `<div class="hv hv-pop"><span class="hv-i">${art(a||kind,46)}</span></div>`;
}

export function scene(key,art){if(!key)return '';const [g,i]=String(key).split(':');if(GAME[g])return GAME[g][Number(i)||0]||'';return art?app(String(key),art):'';}
