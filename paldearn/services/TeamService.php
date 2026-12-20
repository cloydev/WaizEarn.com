<?php
declare(strict_types=1);
namespace PaldEarn;
final class TeamService {
 /* Removal votes (2026-10-23): a reason has to match what the member actually did this week, so a vote decides on
    facts the whole team can see. Inactive = no ranked game and no team ad for 3 days (and in the team for 3 days);
    not helping = not qualified this week, from Wednesday on (everyone starts the week at zero); conduct = anyone,
    with a short note. One proposal per member at a time, 2 per proposer a week, 48 h before the same member can
    face another, a majority of the other members to pass, and the removal applies next Monday. */
 public const INACTIVE_HOURS=72,NOT_HELPING_AFTER_HOURS=48,VOTE_COOLDOWN_HOURS=48,VOTES_PER_WEEK=2;
 public static function current(int $uid,?string $week=null): array {$week??=peWeekMonday();return DB::one('SELECT t.* FROM pe_teams_v2 t JOIN pe_team_members_v2 m ON m.team_id=t.id WHERE m.user_id=? AND m.start_week<=? AND (m.end_week IS NULL OR m.end_week>?) ORDER BY m.start_week DESC LIMIT 1',[$uid,$week,$week]);}
 /** Seats and membership use live intervals; payout snapshots are immutable earnings records. */
 public static function members(int $team,string $week): array {
  return array_map('intval',array_column(DB::all('SELECT DISTINCT user_id FROM pe_team_members_v2 WHERE team_id=? AND start_week<=? AND (end_week IS NULL OR end_week>?) ORDER BY user_id',[$team,$week,$week]),'user_id'));
 }
 private static function hasWeeklyShare(int $uid,string $week): bool {
  foreach(DB::all('SELECT DISTINCT l.roster_json FROM pe_team_locks l JOIN pe_team_members_v2 m ON m.team_id=l.team_id WHERE m.user_id=? AND l.week=? AND m.start_week<=?',[$uid,$week,$week]) as $row){
   $ids=json_decode((string)$row['roster_json'],true);
   if(is_array($ids)&&in_array($uid,array_map('intval',$ids),true))return true;
  }
  return false;
 }
 public static function roster(int $team,string $week): array {
  $lock=DB::one('SELECT roster_json FROM pe_team_locks WHERE team_id=? AND week=?',[$team,$week]);
  if($lock){$ids=json_decode((string)$lock['roster_json'],true);if(is_array($ids)&&array_is_list($ids))return array_values(array_unique(array_filter(array_map('intval',$ids),static fn($id)=>$id>0)));}
  // Older interrupted writes can contain an empty/invalid JSON snapshot. Rebuild
  // the roster for that week instead of throwing a TypeError when the page opens.
  return array_map('intval',array_column(DB::all('SELECT user_id FROM pe_team_members_v2 WHERE team_id=? AND start_week<=? AND (end_week IS NULL OR end_week>?) ORDER BY joined_at,user_id',[$team,$week,$week]),'user_id'));
 }
 public static function create(int $uid,string $name): array {return DB::tx(function()use($uid,$name){
  DB::profile($uid,true);$name=trim($name);$week=peWeekMonday();$next=peNow()->modify('monday next week')->format('Y-m-d');
  if(mb_strlen($name)<3||mb_strlen($name)>48)throw new \DomainException('Team names need 3–48 characters.');
  if(self::current($uid,$next))throw new \DomainException('You already have a team.');
  DB::run('INSERT INTO pe_teams_v2(name,code,owner_id,created_at) VALUES(?,?,?,UTC_TIMESTAMP())',[$name,substr(DB::id(),0,12),$uid]);$id=(int)DB::get()->lastInsertId();
  $start=self::current($uid)||self::hasWeeklyShare($uid,$week)?$next:$week;
  DB::run('INSERT INTO pe_team_members_v2(team_id,user_id,start_week,joined_at) VALUES(?,?,?,UTC_TIMESTAMP())',[$id,$uid,$start]);
  return ['effective_week'=>$start]+self::state($uid);
 });}
 public static function join(int $uid,string $code): array {return DB::tx(function()use($uid,$code){
  DB::profile($uid,true);$week=peWeekMonday();$next=peNow()->modify('monday next week')->format('Y-m-d');
  $t=DB::one('SELECT * FROM pe_teams_v2 WHERE code=? FOR UPDATE',[trim($code)]);if(!$t)throw new \DomainException('Team code not found.');
  $existing=self::current($uid,$next);
  // Replayed joins to the same team are successful; they must not create another interval.
  if($existing){if((int)$existing['id']===(int)$t['id'])return ['already_joined'=>true]+self::state($uid);throw new \DomainException('Leave your current team before joining another.');}
  $future=self::members((int)$t['id'],$next);
  if(count($future)>=5)throw new \DomainException('This team has five members.');
  if(!$future&&!self::members((int)$t['id'],$week))throw new \DomainException('This team has closed. You can create a new one.');
  $locked=DB::one('SELECT week FROM pe_team_locks WHERE team_id=? AND week=?',[$t['id'],$week]);
  $start=$locked||count(self::members((int)$t['id'],$week))>=5||self::current($uid)||self::hasWeeklyShare($uid,$week)?$next:$week;
  // Only reopen the exact membership interval; historical payout rosters stay untouched.
  DB::run('INSERT INTO pe_team_members_v2(team_id,user_id,start_week,joined_at) VALUES(?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE end_week=NULL,joined_at=UTC_TIMESTAMP()',[$t['id'],$uid,$start]);
  if(!$future)DB::run('UPDATE pe_teams_v2 SET owner_id=? WHERE id=?',[$uid,$t['id']]);
  return ['effective_week'=>$start]+self::state($uid);
 });}
 /** The owner removes a member (operator 2026-10-30). Like a passed removal vote, the member leaves on Monday 00:00 and
  *  keeps everything earned this week; open votes about them close. Other members can still start a vote instead. */
 public static function kick(int $uid,int $target): array {
  $out=DB::tx(function()use($uid,$target){
   $team=self::current($uid);if(!$team)throw new \DomainException('Join a team first.');
   $team=DB::one('SELECT * FROM pe_teams_v2 WHERE id=? FOR UPDATE',[$team['id']]);
   if((int)$team['owner_id']!==$uid)throw new \DomainException('Only the team owner can remove a member. You can start a removal vote instead.');
   if($target===$uid)throw new \DomainException('Use Leave team to leave your own team.');
   $next=peNow()->modify('monday next week')->format('Y-m-d');
   if(!DB::one('SELECT user_id FROM pe_team_members_v2 WHERE team_id=? AND user_id=? AND end_week IS NULL FOR UPDATE',[$team['id'],$target]))throw new \DomainException('This player is not on your team, or already leaves on Monday.');
   DB::run('UPDATE pe_team_members_v2 SET end_week=? WHERE team_id=? AND user_id=? AND end_week IS NULL',[$next,$team['id'],$target]);
   DB::run("UPDATE pe_team_votes SET status='owner',closed_at=UTC_TIMESTAMP() WHERE team_id=? AND target_id=? AND status='open'",[$team['id'],$target]);
   return $team;});
  try{ProductService::notify($target,'You leave "'.$out['name'].'" on Monday','The team owner removed you from the team. Everything you earned this week stays yours. You can join or create another team.');}
  catch(\Throwable $e){error_log('Pald team kick notice: '.$e->getMessage());}
  return self::state($uid);
 }
 public static function leave(int $uid): array {return DB::tx(function()use($uid){
  DB::profile($uid,true);$week=peWeekMonday();$next=peNow()->modify('monday next week')->format('Y-m-d');
  $teams=DB::all('SELECT DISTINCT team_id FROM pe_team_members_v2 WHERE user_id=? AND (end_week IS NULL OR (end_week>? AND end_week>start_week)) ORDER BY team_id',[$uid,$week]);
  // Cancel every live/pending interval, including stale rows left by an interrupted switch.
  // Frozen weekly rosters still preserve the share already earned before leaving.
  foreach($teams as $row){DB::one('SELECT id FROM pe_teams_v2 WHERE id=? FOR UPDATE',[$row['team_id']]);}
  DB::run('UPDATE pe_team_members_v2 SET end_week=GREATEST(start_week,?) WHERE user_id=? AND (end_week IS NULL OR (end_week>? AND end_week>start_week))',[$week,$uid,$week]);
  foreach($teams as $row){$members=self::members((int)$row['team_id'],$next);if($members)DB::run('UPDATE pe_teams_v2 SET owner_id=? WHERE id=? AND owner_id=?',[$members[0],$row['team_id'],$uid]);}
  if(self::current($uid)||self::current($uid,$next))throw new \LogicException('Team membership remained after leaving.');
  return ['effective_week'=>$week,'rights_preserved'=>true,'already_left'=>!$teams,'state'=>self::state($uid)];
 });}

 /** Gold the team has earned (nano): every past week's pool that was paid out, plus this week's pool as it grows. */
 public static function earned(int $team,string $week): int {
  $r=DB::one('SELECT COALESCE(SUM(CASE WHEN bucket=? THEN available+reserved+awarded ELSE awarded END),0) n FROM pe_budgets WHERE bucket LIKE ?',['team:'.$team.':'.$week,'team:'.$team.':%']);
  return (int)($r['n']??0);
 }

 /** What one member did for the team this week, and when they last played a ranked game or watched a team ad. */
 private static function activity(int $team,int $uid,string $week): array {
  $ads=(int)DB::one("SELECT COUNT(*) n FROM pe_ad_attempts_v2 WHERE team_id=? AND user_id=? AND week=? AND status='credited'",[$team,$uid,$week])['n'];
  $runs=(int)DB::one('SELECT COUNT(*) n FROM pe_game_runs WHERE user_id=? AND week=? AND valid=1',[$uid,$week])['n'];
  $since=gmdate('Y-m-d',time()-30*86400);
  $run=DB::one('SELECT MAX(finished_at) t FROM pe_game_runs WHERE user_id=? AND day>=? AND valid=1',[$uid,$since])['t']??null;
  $ad=DB::one("SELECT MAX(created_at) t FROM pe_ad_attempts_v2 WHERE team_id=? AND user_id=? AND created_at>=? AND status='credited'",[$team,$uid,$since.' 00:00:00'])['t']??null;
  $last=max((string)$run,(string)$ad);
  $joined=DB::one('SELECT MIN(joined_at) t FROM pe_team_members_v2 WHERE team_id=? AND user_id=? AND end_week IS NULL',[$team,$uid])['t']??null;
  $now=time();
  return ['ads'=>$ads,'runs'=>$runs,'qualified'=>$ads>=1||$runs>=10,'last_active'=>$last!==''?$last:null,
          'idle_hours'=>$last!==''?max(0,intdiv($now-(int)strtotime($last.' UTC'),3600)):null,
          'member_hours'=>$joined?max(0,intdiv($now-(int)strtotime($joined.' UTC'),3600)):0];
 }

 /** Which removal reasons apply to this member right now — and why not, when one does not. */
 private static function reasonsFor(array $a,string $week): array {
  $weekHours=max(0,intdiv(time()-(int)strtotime($week.' 00:00:00 Asia/Manila'),3600));
  $idle=$a['idle_hours']===null?PHP_INT_MAX:(int)$a['idle_hours'];
  return [
   'inactive'=>$idle>=self::INACTIVE_HOURS&&$a['member_hours']>=self::INACTIVE_HOURS?'':($a['member_hours']<self::INACTIVE_HOURS?'new_member':'active_recently'),
   'not contributing'=>$a['qualified']?'qualified':($weekHours<self::NOT_HELPING_AFTER_HOURS?'too_early':''),
   'conduct'=>'',
  ];
 }

 // ---------------------------------------------------------------- team picture (2026-10-30)
 /* The owner uploads one picture for the team. The app sends it already cropped to a square; the server checks the
    bytes really are a PNG / JPEG / WebP of a sane size, re-draws it at IMAGE_SIZE with GD when the server has GD (only
    pixels survive) and stores it under paldearn/uploads/teams/ with an unguessable name. Every player sees it (the
    Piggy Boink page, the team ranking, players without a team), so the operator can take one down (Teams & reports). */
 public const IMAGE_DIR='uploads/teams',IMAGE_MAX_BYTES=700000,IMAGE_SIZE=256,IMAGE_GAP=30;
 public static function imageValid(?string $p): bool {return is_string($p)&&(bool)preg_match('#^uploads/teams/t\d{1,10}-[a-f0-9]{24}\.(?:webp|jpg|png)$#D',$p);}
 /** The picture's URL relative to the app (the page's <base> is the app folder), or null. */
 public static function imageUrl(?string $p): ?string {return self::imageValid($p)&&is_file(PALDEARN_ROOT.'/'.$p)?$p:null;}
 private static function imageDiscard(?string $p): void {if(self::imageValid($p))@unlink(PALDEARN_ROOT.'/'.$p);}
 private static function photo(?string $p): ?string {$p=trim((string)$p);return $p!==''&&strlen($p)<=2048&&preg_match('~^https://~i',$p)?$p:null;}
 /** [bytes, extension] of a data URL that really is a PNG / JPEG / WebP picture, re-drawn square when GD is here. */
 public static function imageBytes(string $dataUrl): array {
  if(!preg_match('#^data:image/(png|jpe?g|webp);base64,([A-Za-z0-9+/=\r\n]+)$#D',trim($dataUrl),$m))throw new \DomainException('Choose a PNG, JPG or WebP picture.');
  $bin=base64_decode(str_replace(["\r","\n"],'',$m[2]),true);
  if($bin===false||strlen($bin)<64)throw new \DomainException('That picture could not be read. Choose it again.');
  if(strlen($bin)>self::IMAGE_MAX_BYTES)throw new \DomainException('That picture is too large. Choose a smaller one.');
  $types=[IMAGETYPE_PNG=>'png',IMAGETYPE_JPEG=>'jpg'];if(defined('IMAGETYPE_WEBP'))$types[IMAGETYPE_WEBP]='webp';
  $info=@getimagesizefromstring($bin);if(!$info||!isset($types[$info[2]]))throw new \DomainException('That file is not a PNG, JPG or WebP picture.');
  [$w,$h]=$info;if($w<64||$h<64)throw new \DomainException('That picture is too small. Use one at least 64 × 64 pixels.');
  if($w>4096||$h>4096)throw new \DomainException('That picture is too large. Choose a smaller one.');
  if(function_exists('finfo_buffer')){$mime=(string)@finfo_buffer(finfo_open(FILEINFO_MIME_TYPE),$bin);if($mime!==''&&!in_array($mime,['image/png','image/jpeg','image/webp'],true))throw new \DomainException('That file is not a PNG, JPG or WebP picture.');}
  $ext=$types[$info[2]];
  // Re-drawn when GD can: the centre square at IMAGE_SIZE, so the stored file holds pixels only (no metadata).
  if(function_exists('imagecreatefromstring')&&function_exists('imagecreatetruecolor')){
   $src=@imagecreatefromstring($bin);
   if($src){$side=min($w,$h);$s=self::IMAGE_SIZE;$dst=imagecreatetruecolor($s,$s);
    imagealphablending($dst,false);imagesavealpha($dst,true);imagefill($dst,0,0,imagecolorallocatealpha($dst,0,0,0,127));
    imagecopyresampled($dst,$src,0,0,intdiv($w-$side,2),intdiv($h-$side,2),$s,$s,$side,$side);
    $webp=function_exists('imagewebp');ob_start();$ok=$webp?imagewebp($dst,null,84):imagepng($dst,null,8);$out=(string)ob_get_clean();
    if($ok&&$out!==''){$bin=$out;$ext=$webp?'webp':'png';}}
  }
  return [$bin,$ext];
 }
 /** The owner sets the team picture (an empty value takes it down). */
 public static function image(int $uid,string $dataUrl): array {
  DB::rate('team-image:'.$uid,6);
  $team=self::current($uid);if(!$team)throw new \DomainException('Join a team first.');
  if((int)$team['owner_id']!==$uid)throw new \DomainException('Only the team owner can change the team picture.');
  $stored=null;
  if(trim($dataUrl)!==''){[$bin,$ext]=self::imageBytes($dataUrl);$dir=PALDEARN_ROOT.'/'.self::IMAGE_DIR;
   if(!is_dir($dir)&&!@mkdir($dir,0755,true)&&!is_dir($dir))throw new \RuntimeException('TEAM_IMAGE_STORAGE_UNAVAILABLE');
   if(!is_file($dir.'/index.html'))@file_put_contents($dir.'/index.html','');
   $stored=self::IMAGE_DIR.'/t'.(int)$team['id'].'-'.bin2hex(random_bytes(12)).'.'.$ext;
   if(@file_put_contents(PALDEARN_ROOT.'/'.$stored,$bin,LOCK_EX)!==strlen($bin)){@unlink(PALDEARN_ROOT.'/'.$stored);throw new \RuntimeException('TEAM_IMAGE_WRITE_FAILED');}}
  try{$old=DB::tx(function()use($uid,$team,$stored){
    $t=DB::one('SELECT id,owner_id,image,image_at FROM pe_teams_v2 WHERE id=? FOR UPDATE',[$team['id']]);
    if(!$t||(int)$t['owner_id']!==$uid)throw new \DomainException('Only the team owner can change the team picture.');
    if($t['image_at']&&strtotime($t['image_at'].' UTC')>time()-self::IMAGE_GAP)throw new \DomainException('You just changed the team picture. Try again in a moment.');
    DB::run('UPDATE pe_teams_v2 SET image=?,image_at=UTC_TIMESTAMP() WHERE id=?',[$stored,$t['id']]);
    return (string)($t['image']??'');});}
  catch(\Throwable $e){if($stored)@unlink(PALDEARN_ROOT.'/'.$stored);throw $e;}
  if($old!==''&&$old!==$stored)self::imageDiscard($old);
  return ['image'=>self::imageUrl($stored)]+self::state($uid);
 }
 /** Operator: take a team's picture down (Teams & reports). The owner is told and can choose another. */
 public static function adminRemoveImage(int $team,string $actor,string $reason): array {
  $t=DB::one('SELECT id,owner_id,image FROM pe_teams_v2 WHERE id=? FOR UPDATE',[$team]);if(!$t)throw new \DomainException('Team not found.');
  if(!$t['image'])return ['removed'=>false];
  DB::run('UPDATE pe_teams_v2 SET image=NULL,image_at=UTC_TIMESTAMP() WHERE id=?',[$team]);ProductService::audit($actor,'team_image_remove',$reason,['team'=>$team]);
  self::imageDiscard((string)$t['image']);
  if((int)$t['owner_id']>0)ProductService::notify((int)$t['owner_id'],'Team picture removed','Your team picture was taken down because it did not follow the community rules. You can choose another one.');
  return ['removed'=>true];
 }
 /** One team as any player sees it: picture, name, members (other teams' names masked), this week's points and place,
  *  Gold earned and open seats. A player without a team can join from it when a seat is open. */
 public static function profile(int $uid,int $id): array {
  $t=DB::one('SELECT id,name,code,owner_id,image,created_at FROM pe_teams_v2 WHERE id=?',[$id]);if(!$t)throw new \DomainException('Team not found.');
  $week=peWeekMonday();$next=peNow()->modify('monday next week')->format('Y-m-d');
  $now=self::members($id,$week);$future=self::members($id,$next);$roster=$future?:$now;
  if(!$roster)throw new \DomainException('This team has closed.');
  $mine=self::current($uid);$inTeam=$mine&&(int)$mine['id']===$id;
  $people=[];foreach(DB::all('SELECT u.id,u.username,p.level,p.telegram_photo_url photo FROM pe_users u JOIN pe_profiles p ON p.user_id=u.id WHERE u.id IN ('.implode(',',array_map('intval',$roster)).')') as $x)$people[(int)$x['id']]=$x;
  $members=[];foreach(array_slice($roster,0,5) as $m){$x=$people[$m]??['username'=>'Player','level'=>1,'photo'=>null];
   $members[]=['id'=>$m,'name'=>$inTeam||$m===$uid?(string)$x['username']:BotService::mask((string)$x['username']),'self'=>$m===$uid,'owner'=>$m===(int)$t['owner_id'],'level'=>max(1,(int)($x['level']??1)),'photo'=>self::photo($x['photo']??null)];}
  $rank=null;$points=0;try{$rankLimit=TeamRankService::places(TeamRankService::config());foreach(TeamRankService::standings($week) as $r)if((int)$r['team_id']===$id){$points=(int)$r['points'];if((int)$r['rank']<=$rankLimit)$rank=(int)$r['rank'];break;}}catch(\Throwable $e){error_log('Pald team profile rank: '.$e->getMessage());}
  $seats=max(0,5-count($future));$canJoin=!$inTeam&&!$mine&&!self::current($uid,$next)&&$seats>0&&count($future)>0;
  return ['id'=>$id,'name'=>(string)$t['name'],'image'=>self::imageUrl($t['image']??null),'members'=>$members,'count'=>min(5,count($roster)),'open_seats'=>$seats,'full'=>$seats===0,
   'rank'=>$rank,'points'=>$points,'earned_nano'=>self::earned($id,$week),'mine'=>$inTeam,'can_join'=>$canJoin,'code'=>$canJoin?(string)$t['code']:null];
 }

 /** Every active team's card (2026-10-29: full teams are shown too, marked Full), best earners first, with the members'
  *  first names. $exclude leaves out the viewer's own team. */
 public static function discover(string $week,string $next,int $exclude=0): array {
  $rows=DB::all("SELECT t.id,t.name,t.code,t.image,m.members,COALESCE(b.earned_nano,0) earned_nano,COALESCE(b.pool_nano,0) pool_nano
     FROM pe_teams_v2 t
     JOIN (SELECT team_id,COUNT(DISTINCT user_id) members FROM pe_team_members_v2
           WHERE start_week<=? AND (end_week IS NULL OR end_week>?) GROUP BY team_id) m ON m.team_id=t.id
     LEFT JOIN (SELECT CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(bucket,':',2),':',-1) AS UNSIGNED) team_id,
          SUM(CASE WHEN SUBSTRING_INDEX(bucket,':',-1)=? THEN available+reserved+awarded ELSE awarded END) earned_nano,
          SUM(CASE WHEN SUBSTRING_INDEX(bucket,':',-1)=? THEN available+reserved+awarded ELSE 0 END) pool_nano
          FROM pe_budgets WHERE bucket LIKE 'team:%' GROUP BY team_id) b ON b.team_id=t.id
     WHERE m.members BETWEEN 1 AND 5 AND t.id<>? ORDER BY earned_nano DESC,m.members DESC,t.id DESC LIMIT 24",[$next,$next,$week,$week,$exclude]);
  $ids=array_map(fn($x)=>(int)$x['id'],$rows);$faces=[];
  if($ids){foreach(DB::all('SELECT m.team_id,u.id,u.username,p.level,p.telegram_photo_url photo FROM pe_team_members_v2 m JOIN pe_users u ON u.id=m.user_id JOIN pe_profiles p ON p.user_id=u.id WHERE m.team_id IN ('.implode(',',$ids).') AND m.start_week<=? AND (m.end_week IS NULL OR m.end_week>?) ORDER BY m.joined_at,m.user_id',[$next,$next]) as $f)
   if(count($faces[(int)$f['team_id']]??[])<5)$faces[(int)$f['team_id']][]=['id'=>(int)$f['id'],'name'=>BotService::mask((string)$f['username']),'level'=>max(1,(int)($f['level']??1)),'photo'=>self::photo($f['photo']??null)];}
  foreach($rows as &$x){$x['members']=min(5,(int)$x['members']);$x['open_seats']=5-$x['members'];$x['full']=$x['members']>=5;$x['earned_nano']=(int)$x['earned_nano'];$x['pool_nano']=(int)($x['pool_nano']??0);$x['faces']=$faces[(int)$x['id']]??[];$x['image']=self::imageUrl($x['image']??null);}unset($x);
  return $rows;
 }
 public static function state(int $uid): array {$week=peWeekMonday();$team=self::current($uid);$next=peNow()->modify('monday next week')->format('Y-m-d');
  if(!$team){
   // Teams a player can join for next week (open seats) and full teams to look at, with what each team has earned.
   return ['team'=>null,'next_team'=>self::current($uid,$next)?:null,'discover'=>self::discover($week,$next),'rank'=>TeamRankService::summary($uid)];
  }
  $ids=self::roster((int)$team['id'],$week);$members=[];$acts=[];
  foreach($ids as $id){$p=DB::profile($id);$a=self::activity((int)$team['id'],$id,$week);$acts[$id]=$a;
   $members[]=['id'=>$id,'name'=>$p['username'],'level'=>max(1,(int)($p['level']??1)),'photo'=>self::photo($p['telegram_photo_url']??null),'ads'=>$a['ads'],'runs'=>$a['runs'],'qualified'=>$a['qualified'],'last_active'=>$a['last_active'],'idle_hours'=>$a['idle_hours'],
               'reasons'=>$id===$uid?null:array_map(static fn($why)=>$why===''?['ok'=>true]:['ok'=>false,'why'=>$why],self::reasonsFor($a,$week))];}
  $b=DB::one('SELECT available FROM pe_budgets WHERE bucket=?',['team:'.$team['id'].':'.$week]);
  $votes=DB::all("SELECT id,target_id,proposer_id,reason,note,status,expires_at,roster_json FROM pe_team_votes WHERE team_id=? AND status='open' AND expires_at>UTC_TIMESTAMP() ORDER BY id",[$team['id']]);
  foreach($votes as &$v){$roster=json_decode((string)$v['roster_json'],true)?:[];unset($v['roster_json']);
   $c=DB::one('SELECT COALESCE(SUM(yes_vote),0) yes,COUNT(*) n FROM pe_team_ballots WHERE vote_id=?',[$v['id']]);
   $mine=DB::one('SELECT yes_vote FROM pe_team_ballots WHERE vote_id=? AND user_id=?',[$v['id'],$uid]);
   $v['yes']=(int)$c['yes'];$v['no']=(int)$c['n']-(int)$c['yes'];$v['needed']=intdiv(count($roster)-1,2)+1;$v['voters']=count($roster)-1;
   $v['my_ballot']=$mine?((int)$mine['yes_vote']===1?'yes':'no'):null;
   $t=$acts[(int)$v['target_id']]??null;$v['evidence']=$t?['runs'=>$t['runs'],'ads'=>$t['ads'],'idle_hours'=>$t['idle_hours'],'qualified'=>$t['qualified']]:null;}
  unset($v);
  $future=self::current($uid,$next);
  return ['rank'=>TeamRankService::summary($uid),'discover'=>self::discover($week,$next,(int)$team['id']),'team'=>['image'=>self::imageUrl($team['image']??null)]+$team+['earned_nano'=>self::earned((int)$team['id'],$week)],'next_team'=>$future&&(int)$future['id']!==(int)$team['id']?$future:null,'members'=>$members,'next_members'=>self::roster((int)$team['id'],$next),'locked'=>(bool)DB::one('SELECT week FROM pe_team_locks WHERE team_id=? AND week=?',[$team['id'],$week]),'pool_nano'=>(int)($b['available']??0),'votes'=>$votes,'week'=>$week,
          'vote_rules'=>['inactive_hours'=>self::INACTIVE_HOURS,'not_helping_after_hours'=>self::NOT_HELPING_AFTER_HOURS,'cooldown_hours'=>self::VOTE_COOLDOWN_HOURS,'per_week'=>self::VOTES_PER_WEEK]];
 }

 public static function vote(int $uid,array $in): array {$out=DB::tx(function()use($uid,$in){$team=self::current($uid);if(!$team)throw new \DomainException('Join a team first.');DB::one('SELECT id FROM pe_teams_v2 WHERE id=? FOR UPDATE',[$team['id']]);$week=peWeekMonday();$roster=self::roster((int)$team['id'],$week);if(count($roster)<3||!in_array($uid,$roster,true))throw new \DomainException('Voting needs at least three current members.');
  // Proposals whose 24 hours ran out are closed, so the cooldown below can see them.
  DB::run("UPDATE pe_team_votes SET status='expired',closed_at=expires_at WHERE team_id=? AND status='open' AND expires_at<=UTC_TIMESTAMP()",[$team['id']]);
  $voteId=(int)($in['vote_id']??0);$started=null;
  if(!$voteId){$target=DB::integer($in['target']??null,1);$reason=(string)($in['reason']??'');if($reason==='not participating in team ads')$reason='not contributing';
   $note=trim(preg_replace('/\s+/u',' ',(string)($in['note']??'')));
   if(!in_array($target,$roster,true)||$target===$uid||!in_array($reason,['inactive','not contributing','conduct'],true))throw new \DomainException('Choose a member and reason.');
   if(DB::one("SELECT id FROM pe_team_votes WHERE team_id=? AND target_id=? AND status='open' AND expires_at>UTC_TIMESTAMP()",[$team['id'],$target]))throw new \DomainException('There is already an active vote.');
   $why=self::reasonsFor(self::activity((int)$team['id'],$target,$week),$week)[$reason];
   if($why!=='')throw new \DomainException(match($why){
    'new_member'=>'This member joined less than 3 days ago — give them time to play first.',
    'active_recently'=>'This member played a ranked game or watched a team ad in the last 3 days, so they are not inactive.',
    'qualified'=>'This member already qualified this week — they are helping the team.',
    'too_early'=>'Everyone starts the week at zero. "Not helping" can be proposed from Wednesday.',
    default=>'This reason does not apply to this member right now.'});
   if($reason==='conduct'&&(mb_strlen($note)<5||mb_strlen($note)>160))throw new \DomainException('Say in a few words what happened (5–160 characters). Every member sees it.');
   if($reason!=='conduct')$note='';
   $last=DB::one("SELECT MAX(COALESCE(closed_at,expires_at)) t FROM pe_team_votes WHERE team_id=? AND target_id=? AND status<>'open'",[$team['id'],$target])['t']??null;
   if($last&&strtotime($last.' UTC')>time()-self::VOTE_COOLDOWN_HOURS*3600)throw new \DomainException('A vote about this member ended less than 48 hours ago. Try again later.');
   if((int)DB::one('SELECT COUNT(*) n FROM pe_team_votes WHERE team_id=? AND proposer_id=? AND week=?',[$team['id'],$uid,$week])['n']>=self::VOTES_PER_WEEK)throw new \DomainException('You can start 2 votes a week.');
   DB::run('INSERT INTO pe_team_votes(team_id,target_id,proposer_id,week,reason,note,roster_json,expires_at) VALUES(?,?,?,?,?,?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 24 HOUR))',[$team['id'],$target,$uid,$week,$reason,$note,DB::json($roster)]);$voteId=(int)DB::get()->lastInsertId();$started=['target'=>$target,'reason'=>$reason];}
  $v=DB::one("SELECT * FROM pe_team_votes WHERE id=? AND team_id=? AND status='open' AND expires_at>UTC_TIMESTAMP() FOR UPDATE",[$voteId,$team['id']]);if(!$v||$v['target_id']==$uid||!in_array($uid,json_decode($v['roster_json'],true),true))throw new \DomainException('You cannot vote on this proposal.');if(DB::one('SELECT user_id FROM pe_team_ballots WHERE vote_id=? AND user_id=?',[$voteId,$uid]))throw new \DomainException('You already voted.');DB::run('INSERT INTO pe_team_ballots VALUES(?,?,?)',[$voteId,$uid,empty($in['no'])?1:0]);
  $c=DB::one('SELECT COALESCE(SUM(yes_vote),0) yes,COUNT(*) n FROM pe_team_ballots WHERE vote_id=?',[$voteId]);$yes=(int)$c['yes'];$voters=count(json_decode($v['roster_json'],true))-1;$needed=intdiv($voters,2)+1;
  $status='open';
  if($yes>=$needed){$status='passed';DB::run("UPDATE pe_team_votes SET status='passed',closed_at=UTC_TIMESTAMP() WHERE id=?",[$voteId]);DB::run('UPDATE pe_team_members_v2 SET end_week=? WHERE team_id=? AND user_id=? AND end_week IS NULL',[peNow()->modify('monday next week')->format('Y-m-d'),$team['id'],$v['target_id']]);if((int)$team['owner_id']===(int)$v['target_id']){$nextRoster=self::roster((int)$team['id'],peNow()->modify('monday next week')->format('Y-m-d'));if($nextRoster)DB::run('UPDATE pe_teams_v2 SET owner_id=? WHERE id=?',[$nextRoster[0],$team['id']]);}}
  // Enough members said no that it can no longer pass: closed now, not left open for a day.
  elseif($yes+($voters-(int)$c['n'])<$needed){$status='rejected';DB::run("UPDATE pe_team_votes SET status='rejected',closed_at=UTC_TIMESTAMP() WHERE id=?",[$voteId]);}
  return ['yes'=>$yes,'needed'=>$needed,'passed'=>$status==='passed','status'=>$status,'team'=>$team,'vote'=>$v,'started'=>$started];});
  self::announce($uid,$out);
  unset($out['team'],$out['vote'],$out['started']);
  return $out;}

 /** Tell the team: a vote started (everyone, including the member it is about), and how it ended. */
 private static function announce(int $uid,array $r): void {
  try{
   $team=$r['team'];$v=$r['vote'];$target=(int)$v['target_id'];$name=(string)(DB::one('SELECT username FROM pe_users WHERE id=?',[$target])['username']??'A member');
   $label=['inactive'=>'Inactive','not contributing'=>'Not helping the team','conduct'=>'Conduct'][(string)$v['reason']]??(string)$v['reason'];
   $roster=array_map('intval',json_decode((string)$v['roster_json'],true)?:[]);
   if($r['started']){
    foreach($roster as $m){if($m===$uid)continue;
     ProductService::notify($m,$m===$target?'A team vote about you':'Team vote: '.$name,
      ($m===$target?'Your team is voting on removing you from "'.$team['name'].'" (reason: '.$label.'). You keep this week\'s share either way. Say hello in Team chat.'
                    :'A vote to remove '.$name.' from "'.$team['name'].'" started (reason: '.$label.'). Open Piggy Boink to vote — it closes in 24 hours.'));}
   }
   if($r['status']==='passed'){
    ProductService::notify($target,'You leave "'.$team['name'].'" on Monday','Your team voted (reason: '.$label.'). Everything you earned this week stays yours. You can join or create another team.');
   }elseif($r['status']==='rejected'&&!empty($v['proposer_id'])&&(int)$v['proposer_id']!==$target){
    ProductService::notify((int)$v['proposer_id'],'Team vote closed','Not enough members agreed to remove '.$name.'. They stay on the team.');
   }
  }catch(\Throwable $e){error_log('Pald team vote notice: '.$e->getMessage());}
 }

 public static function manage(int $uid,string $name,bool $rotate): array {return DB::tx(function()use($uid,$name,$rotate){$t=self::current($uid);if(!$t||(int)$t['owner_id']!==$uid)throw new \DomainException('Only the team owner can update this.');if($rotate)DB::run('UPDATE pe_teams_v2 SET code=? WHERE id=?',[substr(DB::id(),0,12),$t['id']]);else{if(mb_strlen(trim($name))<3||mb_strlen($name)>48)throw new \DomainException('Team names need 3–48 characters.');DB::run('UPDATE pe_teams_v2 SET name=? WHERE id=?',[trim($name),$t['id']]);}return self::state($uid);});}
}
