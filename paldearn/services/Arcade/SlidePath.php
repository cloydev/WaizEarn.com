<?php
declare(strict_types=1);
namespace PaldEarn\Arcade;
use PaldEarn\DB;
use PaldEarn\Games\Game;

/** V2: real pipe connectivity; all boards are reverse-shuffled and minimum-depth checked. */
final class SlidePath extends Game {
 private const SOLVED=[10,12,6,9,6,9,6,12,3,10,9,5,3,12,0,3];
 private static array $bank=[];
 private static function adjacent(int $a,int $b): bool {return abs(intdiv($a,4)-intdiv($b,4))+abs($a%4-$b%4)===1;}
 private static function neighbors(int $blank): array {$out=[];foreach([-4,4,-1,1] as $d){$j=$blank+$d;if($j>=0&&$j<16&&self::adjacent($blank,$j))$out[]=$j;}return $out;}
 /** Returns the exact connected cell route, or no route. Ports are west of 0 and east of 15. */
 public static function route(array $tiles): array {
  $cell=0;$incoming=8;$seen=[];$path=[];
  for($n=0;$n<16;$n++){
   if(isset($seen[$cell]))return [];$seen[$cell]=true;$mask=(int)$tiles[$cell];if(!($mask&$incoming))return [];$path[]=$cell;$exit=$mask^$incoming;
   if(!in_array($exit,[1,2,4,8],true))return [];
   if($cell===15&&$exit===2)return $path;
   $next=$cell+match($exit){1=>-4,2=>1,4=>4,8=>-1};if($next<0||$next>=16||!self::adjacent($cell,$next))return [];
   $incoming=match($exit){1=>4,2=>8,4=>1,8=>2};$cell=$next;
  }return [];
 }
 /** Breadth-first search is strictly bounded by depth and node count; no client solver. */
 public static function solve(array $tiles,int $maxDepth,int $maxNodes=30000): ?array {
  if(self::route($tiles))return [];$queue=[[$tiles,[],(int)array_search(0,$tiles,true),-1]];$seen=[pack('C*',...$tiles)=>true];$head=0;
  while(isset($queue[$head])&&$head<$maxNodes){[$board,$moves,$blank,$last]=$queue[$head++];if(count($moves)>=$maxDepth)continue;
   foreach(self::neighbors($blank) as $j){if($j===$last)continue;$next=$board;$next[$blank]=$next[$j];$next[$j]=0;$key=pack('C*',...$next);if(isset($seen[$key]))continue;$seen[$key]=true;$path=[...$moves,$j];if(self::route($next))return $path;$queue[]=[$next,$path,$j,$blank];if(count($queue)>=$maxNodes)break;}
  }return null;
 }
 public static function puzzle(int $stage): array {
  // V3.1 (player feedback: too hard): shorter verified routes, 2 → 3 → 4 moves minimum.
  $stage=max(0,min(2,$stage));$scrambles=[3,5,7][$stage];$min=[2,3,4][$stage];
  // Cache a handful per worker request, not a deterministic answer shared with the phone.
  for($attempt=0;$attempt<100;$attempt++){
   $tiles=self::SOLVED;$blank=14;$last=-1;$undo=[];
   for($i=0;$i<$scrambles;$i++){$choices=array_values(array_filter(self::neighbors($blank),fn($j)=>$j!==$last));$j=$choices[random_int(0,count($choices)-1)];$undo[]=$blank;$tiles[$blank]=$tiles[$j];$tiles[$j]=0;$last=$blank;$blank=$j;}
   if(self::route($tiles)||self::solve($tiles,$min-1,30000)!==null)continue;
   $known=array_reverse($undo);return ['tiles'=>$tiles,'known'=>$known,'reference'=>count($known),'minimum_verified'=>$min];
  }
  throw new \RuntimeException('A verified route puzzle could not be prepared. Please retry.');
 }
 public function initial(array $rules,bool $assisted): array {
  return self::puzzle(0)+['rules'=>$rules,'score'=>0,'correct'=>0,'wrong'=>0,'solved'=>0,'moves'=>0,'puzzle_moves'=>0,'nontrivial'=>0,'seen'=>[],'history'=>[],'puzzle_start_ms'=>0,'solved_reference'=>0,'solved_moves'=>0,'review'=>[],'assisted'=>$assisted,'done'=>false,'highlight'=>null];
 }
 public function publicState(array $s): array {
  return ['v2'=>true,'done'=>$this->exhausted($s),'reason'=>$s['reason']??null,'tiles'=>$s['tiles'],'solved'=>$s['solved'],'score'=>$s['score'],'moves'=>$s['moves'],'puzzle_moves'=>$s['puzzle_moves'],'reference_moves'=>$s['reference'],'minimum_verified'=>$s['minimum_verified'],'highlight'=>$s['highlight'],'can_undo'=>count($s['history'])>0,'completed'=>array_map(fn($r)=>['tiles'=>$r['tiles'],'route'=>$r['route'],'moves'=>$r['moves'],'reference'=>$r['reference']],$s['review'])];
 }
 public function action(array $s,array $input,int $elapsedMs,array $run): array {
  if($this->exhausted($s))return ['state'=>$s,'feedback'=>['hit'=>'All paths complete']];
  if($elapsedMs>=60000){$s['done']=true;$s['reason']=$s['solved']?'Time complete':'No path finished';return ['state'=>$s,'feedback'=>['hit'=>$s['reason']]];}
  if(!empty($input['tick']))return ['state'=>$s,'feedback'=>[]];
  $i=DB::integer($input['choice']??null,0,15);$blank=(int)array_search(0,$s['tiles'],true);
  if(!$s['tiles'][$i]||!self::adjacent($blank,$i))throw new \DomainException('Slide a tile beside the empty space.');
  $s['history'][]=['from'=>$i,'to'=>$blank];if(($s['known'][0]??-1)===$i)array_shift($s['known']);else array_unshift($s['known'],$blank);
  $s['tiles'][$blank]=$s['tiles'][$i];$s['tiles'][$i]=0;$s['moves']++;$s['puzzle_moves']++;$s['highlight']=null;$key=bin2hex(pack('C*',...$s['tiles']));
  if(!isset($s['seen'][$key])){$s['seen'][$key]=true;$s['nontrivial']++;}
  $route=self::route($s['tiles']);$feedback=[];
  if($route){
   $movesBonus=max(0,200-10*max(0,$s['puzzle_moves']-$s['reference']));$timeBonus=intdiv(100*max(0,20000-($elapsedMs-$s['puzzle_start_ms'])),20000);$points=500+$movesBonus+$timeBonus;
   $s['score']+=$points;$s['solved']++;$s['correct']++;$s['solved_reference']+=$s['reference'];$s['solved_moves']+=$s['puzzle_moves'];$s['review'][]=['tiles'=>$s['tiles'],'route'=>$route,'moves'=>$s['puzzle_moves'],'reference'=>$s['reference'],'points'=>$points,'path_bonus'=>500,'moves_bonus'=>$movesBonus,'time_bonus'=>$timeBonus];
   $feedback=['hit'=>'Path +500 · Moves +'.$movesBonus.' · Time +'.$timeBonus,'solved'=>true,'route'=>$route];
   if($s['solved']>=3){$s['done']=true;$s['reason']='Three paths connected';}
   else{$s=array_replace($s,self::puzzle($s['solved']));$s['puzzle_moves']=0;$s['history']=[];$s['puzzle_start_ms']=$elapsedMs;$s['seen']=[];}
  }
  return ['state'=>$s,'feedback'=>$feedback];
 }
 public function exhausted(array $s): bool {return !empty($s['done']);}
 public function score(array $s,int $actions): array {
  $excess=max(0,$s['solved_moves']-$s['solved_reference']);
  return $this->result($s['score'],$s['solved']*100000-$excess,intdiv($s['score']*1000,2400),$s['solved']>=1||$s['nontrivial']>=6,$s['solved']>=1,!$s['assisted']&&$s['solved']>=2&&$s['solved_moves']*4<=$s['solved_reference']*5,['score'=>$s['score'],'solved'=>$s['solved'],'moves'=>$s['moves'],'solved_moves'=>$s['solved_moves'],'reference_moves'=>$s['solved_reference'],'excess_moves'=>$excess,'efficiency'=>$s['solved_moves']?min(100,(int)round($s['solved_reference']*100/$s['solved_moves'])):0,'routes'=>$s['review'],'incomplete'=>$s['done']&&$s['solved']===3?null:$s['tiles']]);
 }
 private static function currentRoute(array $s): array {
  // Search for a shorter route first; the replay-maintained inverse is always a current-state legal fallback.
  $route=self::solve($s['tiles'],min(16,count($s['known'])),12000);return $route??$s['known'];
 }
 public function hint(array $s,int $elapsedMs): array {
  if($this->exhausted($s))return [];$route=self::currentRoute($s);return $route?['choices'=>[$route[0]],'text'=>'Slide the marked tile. This route was computed from your current board.']:[];
 }
 public function tool(array $s,string $tool,int $elapsedMs): array {
  if($this->exhausted($s))throw new \DomainException('This puzzle run has ended.');
  if($tool==='next'){$route=self::currentRoute($s);if(!$route)throw new \DomainException('No move hint is needed.');$s['highlight']=$route[0];$text='One next move is marked on your current board.';}
  elseif($tool==='undo'){
   if(!$s['history'])throw new \DomainException('There are no moves to undo yet.');$count=0;
   while($count<3&&$s['history']){$move=array_pop($s['history']);$blank=(int)array_search(0,$s['tiles'],true);$i=$move['to'];if($blank!==$move['from']||!self::adjacent($blank,$i))throw new \RuntimeException('Puzzle history could not be replayed.');$s['tiles'][$blank]=$s['tiles'][$i];$s['tiles'][$i]=0;if(($s['known'][0]??-1)===$i)array_shift($s['known']);else array_unshift($s['known'],$blank);$count++;}
   $s['highlight']=null;$text=$count.' moves reversed. Historical move count is preserved.';
  }else throw new \DomainException('Unknown route-puzzle tool.');
  $s['assisted']=true;return ['state'=>$s,'feedback'=>['hit'=>$text]];
 }
}
