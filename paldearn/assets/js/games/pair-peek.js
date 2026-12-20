// Pair Peek (V2): two 4×4 boards of eight pairs, 1.5 s preview, 50 active seconds. Server: services/Arcade/PairPeek.php
// A concealed card carries no motif, name or attribute — the server only reveals authorised cards.
import {drawArt} from '../art.js';
const NAMES=['moon','leaf','shell','flower','cloud','comet','wave','arch'];
const LABEL=['Moon','Leaf','Shell','Flower','Cloud','Comet','Wave','Arch'];
const motif=v=>{const P=window.PALD_PUBLIC||{},src=P.files?.['pair-peek-'+NAMES[v]]||P.assets?.['pair-peek-'+NAMES[v]];return src&&/^images\//.test(src)?`<img src="${src}" alt="">`:drawArt('motif:'+NAMES[v]);};
export const tutorial=[
 {title:'Remember the cards',text:'You get a short look at all sixteen cards before play starts.'},
 {title:'Turn over two to find a pair',text:'Tap two cards. A match stays face up.'},
 {title:'Match without mistakes for a bigger score',text:'Reach 1,000 game score to unlock a chest.'},
];
export const rules={
 summary:'Match eight pairs on each of two boards in fifty seconds.',
 scoring:'Each pair: 150, plus 25 for every pair in a row (up to +100). A wrong pair costs 20 and resets the streak. Finishing a board adds 400. Perfect run: 4,300.',
 chest:'Reach 1,000 game score in a ranked round to earn one chest. Watch an ad to claim now, or give up without using your daily quota. Maximum 30 successful claims per day.',
 valid:'Reveal at least eight different cards and finish at least four two-card tries.',
 assisted:'Peek · Ad shows every unmatched card for two seconds. Find pair · Ad marks the partner of one card you choose for two seconds. Both keep the round ranked; each confirmed ad adds ranking score.',
 ranking:'Weekly board: total Memory score, then fewer mismatches per try.',
 mastery:'Solve both boards with at most two mismatches, without tools.',
};
export const tools={peek:{label:'Peek',glyph:'eye',help:'All unmatched cards turn face up for two seconds. Your current pick stays.'},find:{label:'Find pair',glyph:'shuffle',help:'Pick one card; its partner is marked for two seconds.'}};
export const hudCols=4;
export function hud(c,h){const left=Math.max(0,Math.ceil(((c.deadline_ms||51500)-Math.max((c.boards||0)===0?1500:0,h.elapsedMs()))/1000));return [{k:'Score',v:Number(c.score||0).toLocaleString()},{k:'Time',v:left+'s',cls:'timer'+(left<=10?' low':'')},{k:'Pairs',v:`${c.board_pairs??((c.pairs||0)%8)}/8`},{k:'Board',v:`${Math.min(2,(c.boards||0)+1)}/2`}];}
export function sub(c){return `<span class="pill">Moves <b>${c.moves||0}</b></span>`;}

export function mount(h){
 const {board}=h;let closed=false,sig='',lastTick=-1000,complete=false,prevPairs=0,prevMiss=0;
 board.innerHTML=`<div class="pp-mat"><div class="pp-grid" role="group" aria-label="Sixteen memory cards"></div><div class="pp-banner" id="pp-banner" role="status" hidden></div></div><p class="pp-note" id="pp-note"></p>`;
 const grid=board.querySelector('.pp-grid'),banner=board.querySelector('#pp-banner'),note=board.querySelector('#pp-note');
 // The operator's card art (back + front) when both are installed; the CSS cards stay the fallback.
 // Absolute URLs: a relative url() inside a CSS variable resolves against the stylesheet's folder.
 const cardArt=k=>{const P=window.PALD_PUBLIC||{},s=P.files?.['pair-peek-card-'+k]||P.assets?.['pair-peek-card-'+k];return s&&/^images\//.test(s)?new URL(s,document.baseURI).href:'';};
 const cardBack=cardArt('back'),cardFront=cardArt('front');
 if(cardBack&&cardFront){grid.classList.add('pp-art');grid.style.setProperty('--pp-back',`url("${cardBack}")`);grid.style.setProperty('--pp-front',`url("${cardFront}")`);}
 function draw(){if(closed)return;const s=h.challenge(),ms=h.elapsedMs(),preview=ms<(s.preview_until_ms||0),peek=ms<(s.peek_until_ms||0),find=ms<(s.find_until_ms||0)?s.find_index:null,miss=(s.mismatch_until_ms||0)>ms;
  const key=JSON.stringify([s.open,s.matched,s.boards,s.score,s.mismatch_until_ms,preview,peek,find,s.done]);
  if(key!==sig){sig=key;
   grid.innerHTML=Array.from({length:16},(_,i)=>{const rev=(s.open||[]).find(c=>c.index===i),matched=(s.matched||[]).includes(i);let shown=!!rev;
    if(s.preview&&!preview&&!peek&&!matched&&i!==s.selected)shown=false;
    if(s.peek_until_ms&&!peek&&!preview&&!matched&&i!==s.selected&&!miss)shown=false;
    const locked=matched||preview||s.done||miss;const wrong=miss&&shown&&!matched&&!preview&&!peek;
    return `<button type="button" class="pp-card${shown?' up':''}${matched?' matched':''}${find===i?' partner':''}${wrong?' wrong':''}" data-choice="${i}" aria-label="Card ${i+1}${shown?', '+LABEL[rev.value]:''}${matched?', matched':''}" aria-pressed="${shown}" ${locked?'disabled':''}><span class="pp-in"><span class="pp-back" aria-hidden="true"></span><span class="pp-face" aria-hidden="true">${shown?motif(rev.value):''}</span></span></button>`;}).join('');
   grid.querySelectorAll('[data-choice]').forEach(b=>b.onclick=async()=>{if(h.busy()||h.isEnded())return;b.disabled=true;const r=await h.send({choice:+b.dataset.choice});sig='';draw();if(!r)h.feedback('Choose another card, or wait for the pair to turn back.');});}
  if((s.pairs||0)>prevPairs){const d=(s.score||0);h.burst('Match!');prevPairs=s.pairs;h.haptic('ok');}
  if((s.mismatches||0)>prevMiss){prevMiss=s.mismatches;h.feedback('Not a pair · −20','bad');}
  banner.hidden=!preview&&!peek;banner.textContent=preview?'Remember the cards':peek?'Peek · 2 seconds':'';
  note.textContent=s.reason||(s.find_armed?'Choose a card to find its partner.':find!==null?'The marked card is its partner.':preview?'':'Turn over two. Match without mistakes for a bigger score.');
  if(s.done&&!complete){complete=true;h.complete(1300);}}
 h.onTick(ms=>{draw();const s=h.challenge();if(s.done||h.busy())return;const expire=(s.preview&&ms>=s.preview_until_ms)||((s.mismatch_until_ms||0)>0&&ms>=s.mismatch_until_ms)||((s.peek_until_ms||0)>0&&s.elapsed_ms<s.peek_until_ms&&ms>=s.peek_until_ms)||((s.find_until_ms||0)>0&&s.elapsed_ms<s.find_until_ms&&ms>=s.find_until_ms)||ms>=(s.deadline_ms||51500);
  if(expire&&ms-lastTick>=250){lastTick=ms;h.send({tick:true}).then(()=>{sig='';draw();});}});
 h.onUpdate(()=>{sig='';draw();});h.onCleanup(()=>closed=true);draw();
}

export function stats(r){const s=r.summary||{};return [{k:'Pairs',v:s.pairs??0},{k:'Boards',v:`${s.boards??0}/2`},{k:'Moves',v:s.moves??0}];}
export function result(r,h){const s=r.summary||{},e=h.escape;const solved=s.solved_motifs||[...new Set((s.matched||[]).map(x=>x.value))];
 return `<div class="card pp-fold"><div class="pp-fold-l"><h4>Pair matches</h4><div class="pp-matches">${NAMES.map((n,v)=>`<span class="pp-mini${solved.includes(v)?'':' off'}" aria-label="${LABEL[v]}${solved.includes(v)?'':' (not found)'}"><i>${motif(v)}</i><i>${motif(v)}</i></span>`).join('')}</div></div><div class="pp-fold-r"><table class="rows-table"><tr><td>Accuracy</td><td>${e(s.accuracy??0)}%</td></tr><tr><td>Mismatches</td><td>${e(s.mismatches??s.wrong??0)}</td></tr><tr><td>Boards solved</td><td>${e(s.boards??0)} / 2</td></tr></table></div></div><p class="muted small" style="text-align:center">${e(s.reason||'Round finished.')}</p>`;}

/** Ranking podium: an upright spread of memory cards, the leader slightly raised. */
export function podium(top,h){const order=[[top[1],2,'moon'],[top[0],1,'leaf'],[top[2],3,'shell']];return `<div class="pod-pair">${order.map(([p,place,m])=>`<div class="mc mc-${place}${p?'':' empty'}"><span class="mc-motif">${drawArt('motif:'+m)}</span><span class="face">${p?h.avatar(p):''}<span class="medal">${place}</span></span>${p?`<b class="nm">${h.esc(p.name)}</b><span class="sc">${h.n(p.score)}</span><small>${p.secondary||''}</small>${h.prize(p)}`:`<small>${h.t('open_place')}</small>`}</div>`).join('')}</div>`;}
