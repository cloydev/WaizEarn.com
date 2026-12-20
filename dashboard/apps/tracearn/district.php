<?php
declare(strict_types=1);
use Tracearn\DB;
use Tracearn\District;
use Tracearn\Express;
use Tracearn\Settings;
if(!function_exists('dashAuthenticated')||!dashAuthenticated()||!isMainAdmin()){http_response_code(403);return;}
require_once dirname(__DIR__,2).'/services/TracearnAdminService.php';
$gameScope=($_GET['scope']??'')==='players';
if($gameScope?!TracearnAdminService::playerScope():!TracearnAdminService::available()){
    echo '<div class="panel"><h2>Midnight District</h2><p>Local demo unavailable. Check the Tracearn connection in Demo Center and install the separate demo schema locally.</p></div>';return;
}
$tr=substr($route,9);
$h=static fn($s)=>dashEscape((string)$s);
$opt=Settings::all();
$summary=TracearnAdminService::overview();
$pageN=max(1,min(10000,(int)($_GET['p']??1)));$offset=($pageN-1)*10;
$form=static function(string $action,int $id=0)use($h){
    echo '<form class="tr-form" method="post" action="api/tracearn.php"><input type="hidden" name="scope" value="'.(DB::players()?'players':'demo').'"><input type="hidden" name="action" value="'.$h($action).'"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="csrf_token" value="'.$h(dashCsrfToken()).'">';
};
$table=static function(string $heading,array $rows,array $columns)use($h){
    echo '<section class="td-panel"><h3>'.$h($heading).'</h3>';
    if(!$rows){echo '<p class="td-empty">No entries yet.</p></section>';return;}
    echo '<div class="td-table"><table><thead><tr>';
    foreach($columns as $label)echo '<th>'.$h($label).'</th>';
    echo '</tr></thead><tbody>';
    foreach($rows as $row){
        echo '<tr>';
        foreach($columns as $k=>$label)echo '<td data-caption="'.$h($label).'">'.$h($row[$k]??'—').'</td>';
        echo '</tr>';
    }
    echo '</tbody></table></div></section>';
};
$pages=static function(int $count)use($pageN,$route,$h){
    if($pageN===1&&$count<=10)return;
    echo '<nav class="td-pages">';
    if($pageN>1)echo '<a href="?page='.$h($route).'&amp;p='.($pageN-1).'">← Previous</a>';
    echo '<small>Page '.$pageN.'</small>';
    if($count>10)echo '<a href="?page='.$h($route).'&amp;p='.($pageN+1).'">Next →</a>';
    echo '</nav>';
};
$trRows=static function($heading,$sql,$columns)use($table,$pages,$offset){
    $rows=DB::all("$sql LIMIT 11 OFFSET $offset");
    $table($heading,array_slice($rows,0,10),$columns);
    $pages(count($rows));
};
?>
<link rel="stylesheet" href="assets/css/tracearn-district.css?v=2">
<div class="td-desk">
 <header class="td-top <?=$tr==='overview'?'td-hero':''?>">
  <img src="../tracearn/assets/logo.webp" alt="" width="62" height="62">
  <div><small>TRACEARN &nbsp; / &nbsp; <?=$gameScope?'GAME ACCOUNTS':'LOCAL DEMO'?></small><h2><?=$tr==='overview'?'Midnight District':$h($meta['label'])?></h2>
  <p>Manila time · Game balances only<?=$opt['paused']?' · Play paused':''?></p></div>
  <nav><a data-scope-switch href="?page=<?=$h($route)?><?=$gameScope?'':'&amp;scope=players'?>"><?=$gameScope?'Demo accounts':'Game accounts'?></a><a class="td-main" href="../tracearn/<?=$gameScope?'':'?demo=1'?>" target="_blank" rel="noopener"><?=$gameScope?'Play game':'Play demo'?> ↗</a></nav>
 </header>
 <div class="td-alert" role="status" hidden></div>
<?php
if($gameScope):?>
 <nav class="td-pages" style="flex-wrap:wrap;justify-content:flex-start">
 <?php foreach(['overview'=>'Game home','users'=>'Players','control'=>'Dispatch','ranking'=>'Rankings','rooms'=>'Tram 50','referrals'=>'Invites','ads'=>'Sponsors','withdrawals'=>'Passes','economy'=>'Ledger','settings'=>'Settings','rewards'=>'Budgets','support'=>'Support'] as $page=>$caption):?>
 <a href="?page=tracearn-<?=$page?>&amp;scope=players"><?=$caption?></a><?php endforeach?>
 </nav>
<?php endif;
switch($tr):
case 'users':
 require __DIR__.'/players.php';break;
case 'overview':
?>
 <div class="td-stats">
 <?php foreach([['users','Players',$summary['users'],'Registered accounts'],['season','Cases today',$summary['routes_today'],$summary['dau'].' detectives active'],['withdrawals','To review',$summary['pending_wd'],'Point requests'],['support','Support',$summary['open_support'],'Waiting for a reply']] as [$dest,$title,$n,$caption]):?>
  <a href="?page=tracearn-<?=$dest?>"><span><?=$title?> ↗</span><b><?=number_format($n)?></b><small><?=$h($caption)?></small></a>
 <?php endforeach?>
 </div>
 <div class="td-grid">
  <section class="td-panel"><h3>Player accounts</h3>
   <?php foreach([['users','logo','User directory','Search, balances, history and access'],['economy','points','Wallet ledger',number_format($summary['points_total']).' Points · '.number_format($summary['cash_total'],2).' Trace Cash'],['rewards','cash','Reward settings','Stamp and finale amounts'],['control','inspector',$gameScope?'Depot Dispatch':'Demo players',$gameScope?'Tickets, deliveries and vaults':'Create or open a test profile']] as [$dest,$pic,$title,$caption]):?>
    <a class="td-link" href="?page=tracearn-<?=$dest?>"><img src="../tracearn/assets/<?=$pic?>.webp" alt="" <?=$pic==='inspector'?'style="object-fit:cover;object-position:50% 18%"':''?>><span><b><?=$title?></b><small><?=$h($caption)?></small></span><span>↗</span></a>
   <?php endforeach?>
  </section>
  <section class="td-panel"><h3>Cases this week</h3>
  <?php $cases=DB::all("SELECT c.id,c.title,COUNT(s.user_id) n FROM tr_cases c LEFT JOIN tr_solves s ON s.case_id=c.id AND s.play_day>=DATE_SUB(CURDATE(),INTERVAL WEEKDAY(CURDATE()) DAY) WHERE c.id<5 GROUP BY c.id,c.title ORDER BY c.id");
  $peak=max(1,...array_column($cases,'n'));
  foreach($cases as $row):?>
   <div class="td-bar"><i style="background-position:<?=($row['id']%3)*50?>% <?=intdiv($row['id'],3)*50?>%"></i><div><?=$h($row['title'])?><progress value="<?=$row['n']?>" max="<?=$peak?>"></progress></div><b><?=$row['n']?></b></div>
  <?php endforeach?>
  </section>
 </div>
<?php
 $table('Recent actions',DB::all('SELECT created_at,admin,action FROM tr_admin_logs ORDER BY id DESC LIMIT 4'),['created_at'=>'Manila','admin'=>'Operator','action'=>'Change']);
 break;
case 'control':
 if($gameScope){
   echo '<section class="td-panel"><h3>Depot Dispatch</h3><p>Four deliveries per day · 5 tickets each · 100 tickets unlock 800 game Points. Progress carries over. Only the board resets at midnight.</p></section>';
   $trRows('Delivery log',"SELECT u.username,d.play_day,d.deliveries,d.tickets,d.chests,d.chests*800 pts FROM tr_dispatch d JOIN tr_users u ON u.id=d.user_id ORDER BY d.play_day DESC,d.chests DESC,u.id",['username'=>'Detective','play_day'=>'Last day','deliveries'=>'Sent','tickets'=>'Tickets','chests'=>'Vaults','pts'=>'Points awarded']);break;
 }
?>
 <section class="td-panel"><h3>Add a demo player</h3>
 <?php $form('create_player')?><label>Name<input name="name" required maxlength="32" placeholder="Display name"></label><label>Username<input name="username" required maxlength="20" pattern="[a-zA-Z][a-zA-Z0-9_]{2,19}" placeholder="username"></label><label>Invited by<select name="referrer"><option value="0">No invitation</option><?php foreach(District::players() as $inv):?><option value="<?=$inv['id']?>">@<?=$h($inv['username'])?></option><?php endforeach?></select></label><button>Add player</button></form></section>
 <section class="td-panel"><h3>Choose a local identity</h3>
 <?php foreach(District::players() as $u):?>
  <a class="td-link" target="_blank" rel="noopener" href="../tracearn/?demo=1&amp;player=<?=$h($u['demo_slot'])?>"><b>#<?=$u['id']?></b><span><?=$h($u['display_name'])?><small>@<?=$h($u['username'])?></small></span><span>Open ↗</span></a>
 <?php endforeach?></section>
<?php break;
case 'routes': ?>
 <div class="td-grid">
 <?php foreach(DB::all('SELECT * FROM tr_cases ORDER BY id') as $c):$i=(int)$c['id'];?>
  <section class="td-panel"><h3><i style="background-position:<?=($i%3)*50?>% <?=intdiv($i,3)*50?>%"></i><?=$h(['Depot · Rails','Market · Parcels','Market · Lanterns','Pier · Crane','Pier · Vault','Finale · Bells','Extra · Boat'][$i])?></h3>
  <?php $form('case',$i)?><label>Case title<input name="title" value="<?=$h($c['title'])?>" maxlength="24" required></label><label>Action hint<textarea name="hint" rows="2" maxlength="86" required><?=$h($c['hint'])?></textarea></label>
  <?php if($i===6):?><label>Availability<select name="enabled"><option value="1">Open</option><option value="0" <?=$c['enabled']?'':'selected'?>>Paused</option></select></label><?php endif?>
  <button>Save case</button></form></section>
 <?php endforeach?>
 </div>
<?php break;
case 'season':
 $trRows('Case attempts',"SELECT r.started_at,u.username,c.title,COALESCE(r.result,'Started') result,r.finished_at FROM tr_demo_runs r JOIN tr_users u ON r.user_id=u.id JOIN tr_cases c ON c.id=r.case_id ORDER BY r.started_at DESC,r.ref DESC",['started_at'=>'Started','username'=>'Player','title'=>'Case','result'=>'Result','finished_at'=>'Finished']);break;
case 'journey':
 $trRows('Weekly progress',"SELECT u.display_name,u.username,(SELECT COUNT(DISTINCT case_id) FROM tr_solves WHERE user_id=u.id AND play_day>=DATE_SUB(CURDATE(),INTERVAL WEEKDAY(CURDATE()) DAY)) progress,(SELECT COUNT(*) FROM tr_stamps WHERE user_id=u.id) stamps,(SELECT COUNT(*) FROM tr_point_ledger WHERE user_id=u.id AND event_type='finale') finales FROM tr_users u ORDER BY stamps DESC,u.id",['display_name'=>'Name','username'=>'Username','progress'=>'Weekly cases / 5','stamps'=>'Stamps','finales'=>'Finales']);break;
case 'ranking':
 Express::settle();
 $cup=Express::overview();
 echo '<section class="td-panel"><h3>Night Express · '.$h($cup['start']).' Manila</h3><p>'.(int)$cup['count'].' entrants · '.$h($cup['pool']).' Points · three hours · top ten only</p><p>Three boards per player with 9, 12 and 16 tiles. Each cleared board scores 10 minus mistakes, minimum 1. Ties go to the earlier score, then lower player ID. Unfilled places expire. Closing runs on the next game or ranking visit.</p><a href="?page=tracearn-rewards">Set next pool →</a> · <a href="../tracearn/?demo=1&amp;activity=express" target="_blank" rel="noopener">Try Night Express ↗</a></section>';
 $positions=[];
 foreach($cup['shares'] as $i=>$share)$positions[]=['place'=>$i+1,'name'=>$cup['leaders'][$i]['name']??'Open','score'=>$cup['leaders'][$i]['score']??null,'points'=>$share];
 $table('Live positions · provisional',$positions,['place'=>'Place','name'=>'Player','score'=>'Score','points'=>'Prize in Points']);
 $table('Last eight settled rounds',DB::all('SELECT starts_at,closed_at,pool,awarded,pool-awarded unused FROM tr_express_rounds WHERE closed_at IS NOT NULL ORDER BY starts_at DESC LIMIT 8'),['starts_at'=>'Start','closed_at'=>'Closed','pool'=>'Point cap','awarded'=>'Credited','unused'=>'Unspent']);
 $table('Latest prize receipts',DB::all("SELECT e.starts_at,u.username,e.place_no,e.score,e.award,l.reference FROM tr_express_entries e JOIN tr_users u ON u.id=e.user_id LEFT JOIN tr_point_ledger l ON l.reference=CONCAT('express-',DATE_FORMAT(e.starts_at,'%Y%m%d%H%i%s'),'-',e.place_no) AND l.user_id=e.user_id WHERE e.place_no IS NOT NULL ORDER BY e.starts_at DESC,e.place_no LIMIT 10"),['starts_at'=>'Round','username'=>'Player','place_no'=>'Place','score'=>'Score','award'=>'Points','reference'=>'Ledger reference']);
 $table('Rankings · This month',District::standings(),['username'=>'Player','score'=>'Ranked wins']);
 echo '<p>Join once at Level 60. Only wins after joining count, once per case per Manila day. Scores reset monthly. No financial prizes.</p>';
 $trRows('Road to Level 60 · one badge per 12 wins',"SELECT u.display_name,u.username,COUNT(w.run_ref) AS level_no,5*COUNT(w.run_ref) AS xp,LEAST(5,FLOOR(COUNT(w.run_ref)/12)) badges,
     COALESCE(SUM(w.play_day=CURDATE()),0) AS daily,
     CASE WHEN m.user_id IS NOT NULL THEN 'Joined' WHEN COUNT(w.run_ref)>=60 THEN 'Ready' ELSE 'Locked' END eligibility
     FROM tr_users u LEFT JOIN tr_win_awards w ON w.user_id=u.id LEFT JOIN tr_league_members m ON m.user_id=u.id
     GROUP BY u.id,u.display_name,u.username,m.user_id ORDER BY level_no DESC,u.id",
     ['display_name'=>'Player','username'=>'Username','level_no'=>'Level','xp'=>'XP','badges'=>'Badges / 5','daily'=>'Today / 20','eligibility'=>'Rankings']);break;
case 'rooms':
 $n=District::tramCount();
 $rides=DB::one("SELECT COUNT(*) n,COALESCE(SUM(amount),0) pts FROM tr_point_ledger WHERE event_type='tram_ride' AND reference LIKE ?",['tram-%-'.District::calendar()['monday']]);
 echo '<section class="td-panel"><h3>Tram 50 · River Run</h3><p>At 50 weekly stamp holders, the first 50 to finish River Run earn 100 Points each, once this week.</p><p>'.(int)$rides['n'].' / 50 awarded · '.(int)$rides['pts'].' / 5,000 Points</p></section>';
 echo '<section class="td-panel"><h3>District 01 · '.number_format($n).' weekly finishers</h3><progress max="50" value="'.min($n,50).'"></progress><p>'.($n>=50?'Carriage unlocked for weekly finishers.':'At 50 stamps this week, each finisher receives a conductor badge. No Points are debited.').'</p></section>';
 $trRows('Weekly passengers',"SELECT u.display_name,u.username,s.created_at FROM tr_stamps s JOIN tr_users u ON s.user_id=u.id WHERE monday=DATE_SUB(CURDATE(),INTERVAL WEEKDAY(CURDATE()) DAY) ORDER BY s.created_at,u.id",['display_name'=>'Name','username'=>'Username','created_at'=>'Stamp time']);break;
case 'referrals':
 echo '<nav class="td-pages"><a href="?page=tracearn-control">Check player accounts →</a></nav><p>Detective duo · Both players need 12 rewarded wins and active profiles. One 250-Point bonus per inviter, regardless of invite count. No real payments or withdrawal conditions.</p>';
 $trRows('Direct invitations',"SELECT a.username inviter,b.username invitee,b.created_at,
   (SELECT COUNT(*) FROM tr_win_awards w WHERE w.user_id=a.id) own_wins,
   (SELECT COUNT(*) FROM tr_win_awards w WHERE w.user_id=b.id) partner_wins,
   CASE WHEN l.id IS NOT NULL THEN 'Collected' WHEN b.status<>'active' OR b.is_dummy=1 OR a.status<>'active' OR a.is_dummy=1 THEN 'Inactive' ELSE 'Open' END bonus
   FROM tr_users b JOIN tr_users a ON a.id=b.referrer_id LEFT JOIN tr_point_ledger l ON l.reference=CONCAT('partner-',a.id) ORDER BY b.id DESC",['inviter'=>'Inviter','invitee'=>'New player','own_wins'=>'Inviter wins','partner_wins'=>'Partner wins','bonus'=>'Inviter bonus']);break;
case 'duels':
 $people=District::players();
 echo '<section class="td-panel"><h3>Head to head · This month</h3>';
 if(count($people)<2){echo '<p>Add a second local player to compare scores.</p><a class="td-link" href="?page=tracearn-control">Player tools →</a></section>';break;}
 $pair=[(int)($_GET['left']??$people[0]['id']),(int)($_GET['right']??$people[1]['id'])];
 echo '<form class="tr-form" method="get" action=""><input type="hidden" name="page" value="tracearn-duels">';
 foreach(['left','right'] as $k=>$side){echo '<label>Player '.($k+1).'<select name="'.$side.'">';foreach($people as $u)echo '<option value="'.$u['id'].'" '.($u['id']==$pair[$k]?'selected':'').'>@'.$h($u['username']).'</option>';echo '</select></label>';}
 echo '<button>Compare</button></form></section>';
 if($pair[0]===$pair[1]){echo '<p>Choose two different players.</p>';break;}
 $table('Unique cases by detective',DB::all("SELECT u.username,COUNT(s.case_id) solves,COUNT(DISTINCT s.play_day) days FROM tr_users u LEFT JOIN tr_solves s ON u.id=s.user_id AND s.play_day>=DATE_FORMAT(CURDATE(),'%Y-%m-01') WHERE u.id IN (?,?) GROUP BY u.id,u.username ORDER BY solves DESC,u.id",$pair),['username'=>'Username','solves'=>'Cases solved','days'=>'Active days']);break;
case 'payouts':
 $trRows('Resolved requests · No bank transfers',"SELECT o.id,u.username,o.amount,o.status,o.note,o.resolved_at FROM tr_demo_orders o JOIN tr_users u ON u.id=o.user_id WHERE o.status<>'pending' ORDER BY o.resolved_at DESC,o.id DESC",['id'=>'Request','username'=>'Player','amount'=>'Points','status'=>'Decision','note'=>'Reason','resolved_at'=>'Resolved']);break;
case 'economy':
 echo '<nav class="td-pages"><a href="?page=tracearn-users">Open Users →</a><a href="?page=demo-center">Demo Center →</a></nav>';
 $trRows('Points and Trace Cash',"(SELECT l.created_at,l.id,u.username,l.amount,l.balance_after,'Points' unit,l.event_type,l.reference FROM tr_point_ledger l JOIN tr_users u ON u.id=l.user_id)
 UNION ALL (SELECT l.created_at,l.id,u.username,l.amount,l.balance_after,'Trace Cash' unit,l.event_type,l.reference FROM tr_cash_ledger l JOIN tr_users u ON u.id=l.user_id)
 ORDER BY created_at DESC,unit,id DESC",['created_at'=>'Posted','username'=>'Player','unit'=>'Unit','amount'=>'Change','balance_after'=>'After','event_type'=>'Type','reference'=>'Receipt']);break;
case 'withdrawals':
 echo '<p>Point requests only. Approval consumes the held Points. Return releases them once. No money is sent.</p>';
 $rows=DB::all("SELECT r.*,u.username,u.display_name FROM tr_demo_orders r JOIN tr_users u ON u.id=r.user_id ORDER BY (r.status='pending') DESC,r.id DESC LIMIT 11 OFFSET $offset");
 if(!$rows)echo '<div class="td-panel">No requests. Open Wallet → the prize desk or demo redemption.</div>';
 foreach(array_slice($rows,0,10) as $row):?>
 <section class="td-panel"><h3>#<?=$row['id']?> · <?=$h($row['display_name'].' @'.$row['username'])?> · <?=number_format($row['amount'])?> Points</h3><p><?=$h($row['created_at'].' · '.$row['status'].' '.$row['note'])?></p>
 <?php if($row['status']==='pending'):$form('decide',(int)$row['id']);?>
 <label>Reason shown to player<input name="note" required maxlength="90"></label><button name="decision" value="returned" class="td-secondary">Return Points</button><button name="decision" value="approved">Approve request</button></form>
 <?php endif?></section><?php endforeach;$pages(count($rows));break;
case 'content':
?>
<section class="td-panel"><h3>Post to local inboxes</h3><?php $form('notice')?>
 <label>Title<input required name="title" maxlength="40"></label><label>Message<textarea required name="body" maxlength="146"></textarea></label><button>Post notice</button></form></section>
<?php foreach(DB::all("SELECT * FROM tr_announcements WHERE enabled=1 ORDER BY id DESC") as $row):?>
 <section class="td-panel"><h3><?=$h($row['title'])?></h3><p><?=$h($row['body'])?></p><?php $form('archive',(int)$row['id'])?><button class="td-secondary">Archive</button></form></section>
<?php endforeach;break;
case 'support':
 $rows=DB::all("SELECT t.*,u.username FROM tr_tickets t JOIN tr_users u ON u.id=t.user_id ORDER BY (reply IS NULL) DESC,t.id DESC LIMIT 11 OFFSET $offset");
 if(!$rows)echo '<div class="td-panel">No tickets. Players can write from Profile → Inbox &amp; support.</div>';
 foreach(array_slice($rows,0,10) as $row):?>
 <section class="td-panel"><h3>@<?=$h($row['username'])?> · <?=$h($row['created_at'])?></h3><p><?=$h($row['message'])?></p>
 <?php if($row['reply']===null):$form('reply',(int)$row['id']);?><label>Reply in the local inbox<input name="reply" required maxlength="150"></label><button>Reply and close</button></form>
 <?php else:?><p>Reply · <?=$h($row['reply'])?></p><?php endif?></section>
<?php endforeach;$pages(count($rows));break;
case 'settings':
case 'rewards':
 $amounts=$tr==='rewards';
 if($amounts){
   echo '<section class="td-panel"><h3>Night Express · Points</h3><p>0–1,000 per round, up to 8,000 per day. The first entrant locks the pool. Later changes apply to unopened rounds only. Set zero for score only. No payout conversion.</p>';
   $form('setting');
   echo '<input type="hidden" name="key" value="express_pool"><label>Next pool<input type="number" name="value" min="0" max="1000" step="1" required value="'.(int)($opt['express_pool']??0).'"></label><button>Save pool</button></form></section>';
   require __DIR__.'/pool-preview.php';
 }
 if($amounts)echo '<section class="td-panel"><h3>Daily case rewards</h3><p>Each rewarded win gives 5 XP, 25 Points and 5 Trace Cash. The first four wins per case count each Manila day. Level 60 takes 300 XP. Game balances only.</p><a href="?page=tracearn-ranking">See player levels →</a></section>';
 $fields=$amounts?['weekly'=>'Weekly stamp · Points','finale'=>'Finale · Points','ticket_size'=>'Point request · Points']:['paused'=>'Pause new games','tickets'=>'Allow point requests','support'=>'Allow support tickets'];
 echo '<p>'.($amounts?'Only future credits and new requests use updated amounts.':'The wallet and existing records remain readable while play is paused.').'</p><div class="td-grid">';
 if($gameScope&&!$amounts)$fields+=['dispatch'=>'Allow Depot Dispatch','sponsors'=>'Enable configured sponsors · HTTPS Telegram only'];
 foreach($fields as $k=>$label):?>
 <section class="td-panel"><?php $form('setting')?><input type="hidden" name="key" value="<?=$k?>"><label><?=$label?>
 <?php if($amounts):?><input name="value" type="number" step="1" min="1" max="1000000" value="<?=(int)$opt[$k]?>" required>
 <?php else:?><select name="value"><option value="0">Off</option><option value="1" <?=$opt[$k]?'selected':''?>>On</option></select><?php endif?></label><button>Save</button></form></section>
 <?php endforeach;echo '</div>';break;
case 'security':
 $trRows('Operator and profile changes','SELECT created_at,admin,action,before_json,after_json FROM tr_admin_logs ORDER BY id DESC',['created_at'=>'When','admin'=>'Actor','action'=>'Action','before_json'=>'Before','after_json'=>'After']);break;
case 'diagnostics':
 $checks=[];
 foreach(['tr_users','tr_cases','tr_solves','tr_stamps','tr_win_awards','tr_league_members','tr_league_scores','tr_demo_runs','tr_point_ledger','tr_cash_ledger','tr_demo_orders','tr_tickets','tr_admin_logs'] as $t)$checks[]=['table'=>$t,'rows'=>DB::one("SELECT COUNT(*) n FROM $t")['n']];
 $table('Local database · '.DB::schema(),$checks,['table'=>'Table','rows'=>'Rows']);
 $issues=DB::all("SELECT id,username FROM tr_users u WHERE points<>COALESCE((SELECT SUM(amount) FROM tr_point_ledger WHERE user_id=u.id),0) OR trace_cash<>COALESCE((SELECT SUM(amount) FROM tr_cash_ledger WHERE user_id=u.id),0)");
 $table('Balances requiring review',$issues,['id'=>'ID','username'=>'Username']);break;
case 'ads':
 if($gameScope){
   echo '<section class="td-panel"><h3>Sponsor stop</h3><p>No local traffic. Ten verified bonuses per player per Manila day. Videos give 10 Points, then 11 after 1,000 verified videos. Tasks give 10 and never advance the video counter. Provider receipts are not settled revenue.</p></section>';
   $table('Configuration',array_map(static fn($k)=>['placement'=>$k,'status'=>\Tracearn\Sponsor::config($k)?'Configured':'Missing credentials','local'=>'Off'],['monetag','video','task']),['placement'=>'Placement','status'=>'Configuration','local'=>'Local delivery']);
   $trRows('Sessions by day',"SELECT DATE(started_at) d,placement,COUNT(*) attempts,COUNT(credited_at) credited,SUM(amount) points FROM tr_sponsor_sessions GROUP BY DATE(started_at),placement ORDER BY d DESC,placement",['d'=>'Day','placement'=>'Placement','attempts'=>'Attempts','credited'=>'Confirmed','points'=>'Game points']);break;
 }
 $table('Local tutorial previews · no network revenue',DB::all("SELECT DATE(created_at) d,COUNT(*) n,SUM(amount) p FROM tr_point_ledger WHERE event_type='demo_preview' GROUP BY d ORDER BY d DESC LIMIT 7"),['d'=>'Day','n'=>'Unique daily bonuses','p'=>'Demo Points']);
 $table('Network availability',array_map(static fn($n)=>['name'=>$n,'status'=>'Off · local game','earned'=>'No settlement feed'],['Monetag rewarded','AdsGram rewarded','AdsGram task']),['name'=>'Placement','status'=>'Delivery','earned'=>'Revenue']);
 echo '<div class="td-panel">Demo Points are isolated. No network is contacted and no ad revenue or payout liability is recorded. The optional preview awards 25 Points once per Manila day after all three boards. It never changes rank. <a href="?page=tracearn-rewards">Check a hypothetical budget →</a></div>';break;
endswitch;?>
</div>
<script>
(()=>{
 const desk=document.querySelector('.td-desk')
 if(!desk||desk.dataset.bound)return
 desk.dataset.bound='1'
 if(<?=json_encode($gameScope)?>){
  for(const link of document.querySelectorAll('a[href*="page=tracearn-"]:not([data-scope-switch])')){
   const url=new URL(link.href)
   if(url.origin!==location.origin)continue
   url.searchParams.set('scope','players')
   if(url.searchParams.has('p')&&new URLSearchParams(location.search).has('q'))url.searchParams.set('q',new URLSearchParams(location.search).get('q'))
   link.href=url
  }
  for(const f of desk.querySelectorAll('form[method=get]'))if(!f.elements.scope)f.insertAdjacentHTML('beforeend','<input type="hidden" name="scope" value="players">')
  for(const link of desk.querySelectorAll('a[href*="?demo=1"]'))link.href=link.href.replace('demo=1','game=1')
 }
 desk.addEventListener('submit',async e=>{
  const f=e.target
  if(!f.matches('.tr-form')||f.method.toLowerCase()!=='post')return
  e.preventDefault()
  if(f.dataset.busy)return
  const payload=new FormData(f)
  if(e.submitter?.name)payload.set(e.submitter.name,e.submitter.value)
  if(payload.get('action')==='decide'&&!confirm('Confirm this point request decision?'))return
  f.dataset.busy='1'
  const alert=desk.querySelector('.td-alert')
  alert.hidden=true
  try{
   const response=await fetch(f.action,{method:'POST',body:payload,credentials:'same-origin'})
   if(response.redirected)throw Error('Your dashboard session expired. Sign in again.')
   const data=await response.json()
   if(!data.success)throw Error(data.message||'Could not save.')
   location.reload()
  }catch(err){alert.textContent=err.message;alert.hidden=false;alert.scrollIntoView({block:'nearest'});delete f.dataset.busy}
 })
})()
</script>
