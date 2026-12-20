// Decorative portrait frames. The caller supplies the server-owned level.
export function portraitLevel(value){return Math.min(50,Math.max(1,Math.floor(Number(value)||1)));}
const point=(angle,r)=>{const a=(angle-90)*Math.PI/180;return `${(60+Math.cos(a)*r).toFixed(2)},${(60+Math.sin(a)*r).toFixed(2)}`;};
const diamond=(angle,r,w)=>{const a=(angle-90)*Math.PI/180,x=60+Math.cos(a)*r,y=60+Math.sin(a)*r;return `<path d="M${x.toFixed(2)} ${(y-w).toFixed(2)}l${w*.65} ${w} -${w*.65} ${w} -${w*.65} -${w}Z"/>`;};
export function profileRing(value){
 const level=portraitLevel(value),tier=level>=50?6:Math.floor(level/10)+1;
 const first=tier===1?1:(tier-1)*10,steps=tier===6?10:level-first+1;
 const ticks=Array.from({length:10},(_,i)=>`<path class="pr-tick${i<steps?' lit':''}" d="M${point(35+i*29,53)}L${point(35+i*29,56)}"/>`).join('');
 const facets=tier>=2?Array.from({length:tier>=5?8:tier>=3?6:4},(_,i)=>diamond(i*360/(tier>=5?8:tier>=3?6:4),56,tier>=5?3.4:2.5)).join(''):'';
 const sigils=tier===4?'<g class="pr-facets">'+[45,135,225,315].map(a=>diamond(a,51.5,2.4)).join('')+'</g>':'';
 const wings=tier>=5?'<path class="pr-wing" d="M7 45 2 34 10 39 14 26 16 43 M113 45 118 34 110 39 106 26 104 43 M7 72 3 82 13 77 M113 72 117 82 107 77"/>':'';
 const crown=tier===6?'<path class="pr-crown" d="M46 9 50 2 55 8 60 0 65 8 70 2 74 9 M47 111 54 114 60 120 66 114 73 111"/>':'';
 const arcs=tier>=3?'<g class="pr-orbit"><circle cx="60" cy="60" r="51.5" pathLength="100" stroke-dasharray="16 34"/><circle class="pr-node" cx="60" cy="8.5" r="1.7"/></g>':'';
 return `<span class="profile-ring" data-ring-tier="${tier}" data-ring-level="${level}" aria-hidden="true"><span class="pr-halo"></span><svg class="pr-frame" viewBox="0 0 120 120" fill="none"><circle class="pr-track" cx="60" cy="60" r="56"/><circle class="pr-rim" cx="60" cy="60" r="50.5"/>${arcs}<g class="pr-ticks">${ticks}</g><g class="pr-facets">${facets}</g>${sigils}${wings}${crown}</svg><span class="pr-sweep"></span></span>`;
}
