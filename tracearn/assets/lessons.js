/* Step films use the same player on the dashboard and in the game. All screens are examples. */
(()=>{
'use strict'
const T=window.WaizTutor
const txt=(en,fil)=>({en,fil})
const art=name=>'tracearn/assets/'+name+'.webp'
const path=name=>T.asset(art(name))
const coin=name=>'<img width="28" height="28" alt="" src="'+path(name)+'">'
const item=(id,name)=>'<span class="ts-item" style="background-image:url('+path('cases')+');background-position:'+(id%3*50)+'% '+(Math.floor(id/3)*50)+'%"></span>'+name
const line=(tag,label)=>'<div class="ts-line">'+tag+'<b>'+label+'</b></div>'
const change='<span data-sw="result"></span>'
const award=()=>line(coin('points'),'25 Points')+line(coin('cash'),'5 Trace Cash')
const track='<div class="ts-rails">● <i></i><i data-k="rail"></i><i></i> ✦</div>'
const goals=(n=0)=>'<div class="ts-goals">'+[5,10,15,20].map(v=>'<div style="opacity:'+(v<=n?1:.52)+'">'+item(2,'')+v+'</div>').join('')+'</div>'
const board=(scene,title,content,btn,info)=>'<div class="ts-demo"><div class="ts-top">Detective <b>EXAMPLE</b></div><div class="ts-art" style="background-image:linear-gradient(transparent 30%,#160c21 100%),url('+path(scene)+')"><strong>'+title+'</strong></div><div class="ts-table" data-k="group">'+content+'</div><div data-k="action" class="ts-btn">'+btn+'</div><div class="ts-tip">'+info+'</div></div>'
function shot(en,fil,draw,before,after,celebrate=false,rail=false){
 const target=rail?'rail':'action'
 return {d:4.8,enter:'push',face:draw,cap:txt(en,fil),
  cam:[[0,0,0,1],[.85,'group',1.65],[2,target,1.65],[3.9,rail?'group':target,1.65],[4.7,0,0,1]],
  tap:[[2.35,target]],ring:[[1.52,2.68,target,5]],
  sw:{result:[[0,before],[2.55,after]]},
  fx:rail?{rail:[[0,'transform:rotate(90deg)'],[2.35,'transform:rotate(90deg)'],[2.7,'transform:rotate(0deg)']]}:{},
  confetti:celebrate?2.63:null}
}
function film(id,img,title,sub,scenes){return {id,icon:art(img),title,sub,scenes}}
const list=[
 film('earn','depot',txt('Play your first case','Unang kaso'),txt('Turn the rails and level up','Ikutin ang riles at mag-level up'),[
 shot('Choose Rails and tap Play case.','Piliin ang Rails at i-tap ang Play case.',()=>board('depot','The Silent Tram',line('Rails','0 / 4 wins')+line('Reward','+5 XP per win'),change,'Daily cases'),'Play case','Connecting the rails…'),
 shot('Tap a crooked track to rotate it.','I-tap ang baluktot na riles para umikot.',()=>board('depot','Connect the rails',track,change,'Join both lights'),'Find the gap','Connected!',true,true),
 shot('Connect both lights to earn 5 XP and a level.','Pagdugtungin ang mga ilaw para sa 5 XP at isang level.',()=>board('depot','Case solved',award(),change,'One level per rewarded win'),'Level 0','Level 1  ·  5 XP',true),
 shot('Win each case up to four times a day for rewards.','May reward ang unang apat na panalo bawat kaso kada araw.',()=>board('market','Daily cases',line(item(0,'Rails'),'1 / 4')+line(item(1,'Sort'),'0 / 4'),change,'20 rewarded wins per day'),'Play case','The Missing Parcel')
 ]),
 film('daily','market',txt('Light the lanterns','Sindihan ang mga parol'),txt('Claim extra Points every 5 wins','Bonus kada 5 panalo'),[
 shot('Open Daily goals to see your next lantern.','Buksan ang Daily goals para sa susunod na parol.',()=>board('market','Daily goals',goals(),change,'Every five rewarded wins'),'Daily goals','4 / 20 wins'),
 shot('Five rewarded wins light the first lantern.','Limang panalo na may reward para sa unang parol.',()=>board('market','Lantern Trail',goals(5),change,'All five games count'),'4 wins','5 wins  ·  Ready!',true),
 shot('Tap Claim to save 25 extra Points.','I-tap ang Claim para sa 25 dagdag na Points.',()=>board('market','Lantern Trail',goals(5),change,'Collect each lantern once'),'Claim 25 Points','✓ 25 Points saved',true),
 shot('Claim at 5, 10, 15 and 20 wins before Manila midnight.','I-claim sa 5, 10, 15 at 20 panalo bago maghatinggabi sa Maynila.',()=>board('market','Daily goals',goals(20),change,'Resets at midnight in Manila'),'Claim 25 Points','100 bonus Points today')
 ]),
 film('weekly','pier',txt('Earn a weekly stamp','Kumuha ng stamp'),txt('Solve all 5 different cases','Tapusin ang 5 magkakaibang kaso'),[
 shot('Open Weekly task. Each different case counts once.','Buksan ang Weekly task. Isang bilang bawat ibang kaso.',()=>board('pier','Weekly task',line('Different cases','4 / 5')+line('Missing','Lock'),change,'Repeats still count for daily goals'),'Weekly task','1 case left'),
 shot('Play the missing case before Monday in Manila.','Tapusin ang kulang na kaso bago ang Lunes sa Maynila.',()=>board('pier','The Brass Lock',line(item(4,'Lock'),'Final case'),change,'Stop the needle inside the gold arc'),'Play Lock','5 / 5 solved'),
 shot('The fifth case saves your stamp and Points automatically.','Sa ikalimang kaso, awtomatikong papasok ang stamp at Points.',()=>board('pier','Stamp earned',line('Weekly stamps','1 / 5'),change,'One stamp each week'),'Open wallet','Weekly bonus saved',true),
 shot('Collect five weekly stamps to play The Hidden Bells for a bonus.','Mag-ipon ng 5 stamp at laruin ang The Hidden Bells para sa bonus.',()=>board('depot','The Hidden Bells',line('Weekly stamps','5 / 5'),change,'Find three bells in the mist'),'Play the finale','Find the bells')
 ]),
 film('rank','inspector',txt('Join rankings','Sumali sa rankings'),txt('Reach Level 60 with 300 XP','Umabot sa Level 60 gamit ang 300 XP'),[
 shot('Open Rankings. One rewarded win gives one level.','Buksan ang Rankings. Bawat panalong may reward ay isang level.',()=>board('depot','Rankings',line('1 win','5 XP')+line('Level 60','300 XP'),change,'Level progress carries over'),'Rankings','Unlock rankings'),
 shot('Every 12 wins earns a badge. Get five in three days or take longer.','Bawat 12 panalo, may badge. Kunin ang lima sa tatlong araw o higit pa.',()=>board('market','Your progress',line('Day 1','Level 20')+line('Day 2','Level 40'),change,'Five games × four wins'),'Day 3','Level 60  ·  300 XP',true),
 shot('At Level 60, tap Join rankings once.','Sa Level 60, i-tap ang Join rankings nang isang beses.',()=>board('pier','You’re eligible',line('Level 60','300 XP'),change,'Scoring starts after you join'),'Join rankings','Night Express'),
 shot('In Night Express, tap three matching seals on each board. Mistakes cost one score.','Sa Night Express, i-tap ang tatlong kaparehong marka. Bawas isa ang bawat mali.',()=>board('depot','Night Express',line(item(2,'Lantern'),'× 3')+line('Boards','3'),change,'Manila · 3 hours'),'Clear board','Top 10 · Points',true),
 shot('Score once per different case each day. Scores reset monthly.','Bawat ibang kaso ay may isang puntos kada araw. Buwan-buwan ang reset ng score.',()=>board('depot','Monthly rankings',line('Today','0 / 5'),change,'Your level stays'),'Play ranked case','+1 rank score',true)
 ]),
 film('wallet','points',txt('Check your wallet','Tingnan ang wallet'),txt('See each reward and its source','Tingnan kung saan galing ang reward'),[
 shot('Open Wallet beside your name.','I-tap ang Wallet sa tabi ng pangalan mo.',()=>board('pier','Daily cases',award(),change,'Example after one win'),'Wallet','Your balances'),
 shot('Points and Trace Cash are separate game balances.','Magkahiwalay ang Points at Trace Cash sa laro.',()=>board('market','Wallet',award(),change,'Game only · No real payout'),'Activity','Credits and debits'),
 shot('Open Activity to check where your rewards came from.','Buksan ang Activity para sa listahan ng rewards.',()=>board('depot','Activity',line('Case win','+25 Points')+line('Case win','+5 Cash'),change,'XP goes to your level'),'Case wins','Rewards saved')
 ]),
 film('dispatch','market',txt('Depot Dispatch','Depot Dispatch'),txt('Match icons and open the vault','Itugma ang pares para sa tiket'),[
 shot('Tap two matching parcels to make a gold tram.','I-tap ang magkaparehong kahon para makagawa ng ginintuang tren.',()=>board('market','Find a pair',line(item(1,'')+item(1,''),item(0,'Tram')),change,'Match two of a kind'),'Two parcels','Gold tram',true),
 shot('Make another pair. Match both gold trams for five tickets.','Gumawa pa ng isang pares. Itugma ang dalawang tren para sa limang tiket.',()=>board('depot','Deliver',line(item(0,'')+item(0,''),item(8,'+5')),change,'Four deliveries each day'),'Match two trams','Delivered · +5 tickets',true),
 shot('At 100 tickets, open the vault for 800 Points. Tickets carry over.','Mag-ipon ng 100 tiket para sa 800 Points. Hindi mawawala ang mga tiket bukas.',()=>board('pier','Ticket vault',line(item(8,'Tickets'),'100 / 100'),change,'No invites or ads required'),'Use 100 tickets','+800 Points',true)
 ])
]
window.TraceLessons=list
T?.define('tracearn',{name:'Tracearn',theme:'tr',logo:art('logo'),handle:'Midnight District',outro:'Open Tracearn to play a case',kit:null,list})
})()
