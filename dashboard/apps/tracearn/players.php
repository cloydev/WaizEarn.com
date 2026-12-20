<?php
use Tracearn\DB;
if(!function_exists('dashAuthenticated')||!dashAuthenticated()||!isMainAdmin()||!DB::players()){http_response_code(403);return;}
$q=mb_substr(trim((string)($_GET['q']??'')),0,40);
$rows=DB::all("SELECT u.id,u.username,u.display_name,u.status,u.telegram_id IS NOT NULL verified,u.last_seen,u.points,u.trace_cash,
 (SELECT COUNT(*) FROM tr_win_awards w WHERE w.user_id=u.id) lv,d.tickets,d.chests
 FROM tr_users u LEFT JOIN tr_dispatch d ON d.user_id=u.id
 WHERE u.id=? OR LOCATE(?,u.username)>0 OR LOCATE(?,u.display_name)>0
 ORDER BY u.last_seen DESC,u.id DESC LIMIT 11 OFFSET $offset",[(int)$q,$q,$q]);
?>
<section class="td-panel">
 <form method="get" class="tr-form">
  <input type="hidden" name="page" value="tracearn-users"><input type="hidden" name="scope" value="players">
  <label>Find a detective<input name="q" value="<?=$h($q)?>" placeholder="ID, display name or username"></label><button>Search</button>
 </form>
</section>
<?php
if(!$rows)echo '<div class="td-panel">No matching players.</div>';
foreach(array_slice($rows,0,10) as $row):$id=(int)$row['id']; ?>
<section class="td-panel">
 <h3>#<?=$id?> · <?=$h($row['display_name'].' @'.$row['username'])?></h3>
 <p><?=$row['verified']?'Telegram':'Local browser'?> · <?=$h($row['status'])?> · <?=$h($row['last_seen'])?></p>
 <p>Level <?=$row['lv']?> · <?=number_format($row['points'])?> Points · <?=number_format($row['trace_cash'],2)?> Trace Cash · <?=(int)$row['tickets']?> tickets · <?=(int)$row['chests']?> vaults</p>
 <details><summary>Manage account and view activity</summary>
 <?php $table('Last five transactions',\Tracearn\District::history($id),['created_at'=>'Manila','event_type'=>'Reason','amount'=>'Change','unit'=>'Unit','balance_after'=>'After']);?>
 <?php $form('edit_player',$id)?><label>Name<input name="name" maxlength="32" required value="<?=$h($row['display_name'])?>"></label><label>Username<input name="username" maxlength="20" required value="<?=$h($row['username'])?>"></label><button>Update profile</button></form>
 <?php $form('message',$id)?><label>Subject<input name="title" maxlength="40" required></label><label>Message<input name="body" maxlength="146" required></label><button>Send to game inbox</button></form>
 <?php $form('access',$id)?><label>Reason shown to player<input name="reason" maxlength="96" required></label><button name="status" value="<?=$row['status']==='active'?'suspended':'active'?>"><?=$row['status']==='active'?'Suspend play':'Restore play'?></button></form>
 </details>
</section>
<?php endforeach;$pages(count($rows));
