<?php
declare(strict_types=1);
namespace PaldEarn\Arcade;
use PaldEarn\DB;
use PaldEarn\Games\Game;

/** V2 precision trail. Geometry and travelled-length accounting use integer coordinates. */
final class TraceTrail extends Game {
 public function initial(array $rules,bool $assisted): array {
  $paths=[];$phase=random_int(-15,15);$flip=random_int(0,1)?1:-1;
  for($p=0;$p<3;$p++)for($i=0;$i<40;$i++){
   $u=$i/39;$wave=$p===0?sin($u*M_PI*1.25):sin($u*M_PI*2+($p===2?.45:0));
   $paths[$p][]=['x'=>90+(int)round(820*$u),'y'=>500+(int)round($wave*($p===0?190:245)*$flip)+$phase];
  }
  return ['version'=>2,'rules'=>$rules,'paths'=>$paths,'path'=>0,'checkpoint'=>0,'next'=>0,'score'=>0,'correct'=>0,'wrong'=>0,'review'=>[],
   'hearts'=>3,'lost'=>0,'path_lost'=>[0,0,0],'path_length'=>[0,0,0],'path_inside'=>[0,0,0],'path_accuracy'=>[],
   'stroke'=>false,'last_point'=>null,'last_t'=>0,'last_accept'=>null,'outside_since'=>null,'elapsed_ms'=>0,'done'=>false,'reason'=>'',
   'wider_paths'=>[],'guide_until_ms'=>0,'chest'=>false,'boosted'=>$assisted,'trace'=>[],'samples'=>0];
 }
 private function width(array $s): int {return (int)round([43.75,34.375,28.125][min(2,$s['path'])]*(in_array($s['path'],$s['wider_paths'],true)?1.3:1));}
 private function accuracy(array $s): int {return min(10000,intdiv(array_sum($s['path_inside'])*10000,max(1,array_sum($s['path_length']))));}
 public function publicState(array $s): array {return ['version'=>2,'paths'=>$s['paths'],'path'=>$s['path'],'next'=>$s['next'],'checkpoint'=>$s['checkpoint'],
  'corridor_width'=>$this->width($s),'hearts'=>$s['hearts'],'score'=>$s['score'],'accuracy'=>$this->accuracy($s),'stroke'=>$s['stroke'],
  'guide_until_ms'=>$s['guide_until_ms'],'elapsed_ms'=>$s['elapsed_ms'],'deadline_ms'=>50000,'done'=>$s['done'],'reason'=>$s['reason'],'chest'=>$s['chest'],'last_input_seq'=>(int)($s['last_input_seq']??0),
  'last_point'=>$s['last_point'],'last_t'=>$s['last_t'],'outside_since'=>$s['outside_since']];}
 /** Squared distance to a segment, with a millionth-resolution integer projection. */
 private function segmentDistance(array $p,array $a,array $b): int {
  $dx=$b['x']-$a['x'];$dy=$b['y']-$a['y'];$den=$dx*$dx+$dy*$dy;
  $t=$den?max(0,min(1000000,intdiv((($p['x']-$a['x'])*$dx+($p['y']-$a['y'])*$dy)*1000000,$den))):0;
  $x=$a['x']+intdiv($dx*$t,1000000);$y=$a['y']+intdiv($dy*$t,1000000);
  return ($p['x']-$x)**2+($p['y']-$y)**2;
 }
 private function inside(array $s,array $p): bool {
  $path=$s['paths'][$s['path']];$r=$this->width($s);
  // Restrict to the current stretch: a distant branch cannot authorize a shortcut.
  for($i=max(0,$s['checkpoint']-3);$i<min(39,$s['checkpoint']+3);$i++)if($this->segmentDistance($p,$path[$i],$path[$i+1])<=$r*$r)return true;
  return false;
 }
 private function lose(array &$s,string $reason): void {
  if(!$s['stroke'])return;
  $s['hearts']--;$s['lost']++;$s['wrong']++;$s['path_lost'][$s['path']]++;$s['score']=max(0,$s['score']-50);
  $s['stroke']=false;$s['last_point']=null;$s['outside_since']=null;
  $s['reason']=$s['hearts']===0?($reason==='lift'?'You lifted or left the path three times.':'You left the path three times.'):'Touch your last checkpoint to resume.';
  if($s['hearts']===0)$s['done']=true;
 }
 private function accept(array &$s,array $p): bool {
  // Tracearn uses a forgiving checkpoint radius and validates the corridor separately.
  // Dense score checkpoints must never require a line narrower than the visible corridor.
  $target=$s['paths'][$s['path']][$s['checkpoint']];$radius=(int)ceil($this->width($s)*1.35);
  if(($p['x']-$target['x'])**2+($p['y']-$target['y'])**2>$radius*$radius)return false;
  if($s['last_accept']&&($p['x']-$s['last_accept']['x'])**2+($p['y']-$s['last_accept']['y'])**2<25)return false;
  $s['last_accept']=$p;$s['checkpoint']++;$s['next']++;$s['correct']++;$s['score']+=10;
  if($s['checkpoint']===40){
   $k=$s['path'];$accuracy=min(10000,intdiv($s['path_inside'][$k]*10000,max(1,$s['path_length'][$k])));
   $s['path_accuracy'][]=$accuracy;$s['score']+=intdiv(400*$accuracy,10000)+($s['path_lost'][$k]===0?100:0);
   if($accuracy>=7500)$s['chest']=true;
   $s['stroke']=false;$s['last_point']=null;$s['last_accept']=null;$s['outside_since']=null;
   if($k===2){$s['done']=true;$s['reason']='All three paths completed.';}else{$s['path']++;$s['checkpoint']=0;$s['reason']='Path complete. Hold the next start dot.';}
   return true;
  }
  return false;
 }
 public function action(array $s,array $input,int $elapsedMs,array $run): array {
  $s['elapsed_ms']=$elapsedMs;
  if($s['done'])return ['state'=>$s,'feedback'=>['hit'=>$s['reason']]];
  $feedback=[];
  if(!empty($input['tick'])){
   $tick=DB::integer($input['ms']??$elapsedMs,0,600000);
   if($tick>$elapsedMs+1000||$tick<max(0,$elapsedMs-15000))throw new \DomainException('Trace timing could not be verified.');
   if($tick>=50000){$s['done']=true;$s['reason']='Time is up.';return ['state'=>$s,'feedback'=>['hit'=>$s['reason']]];}
   if($tick<$s['last_t'])return ['state'=>$s,'feedback'=>[]];
   $elapsedMs=$tick;$s['elapsed_ms']=$tick;
   if($s['stroke']&&$s['outside_since']!==null&&$elapsedMs-$s['outside_since']>300){$this->lose($s,'outside');$feedback=['hit'=>$s['reason']];}
   return ['state'=>$s,'feedback'=>$feedback];
  }
  $samples=$input['samples']??[];
  if(!is_array($samples)||count($samples)>240)throw new \DomainException('Send a bounded continuous trace.');
  $previousTime=max((int)($run['last_action_ms']??0),(int)$s['last_t']);$count=count($samples);
  foreach($samples as $index=>$point){
   if(!is_array($point))throw new \DomainException('Invalid trace coordinates.');
   $seq=isset($point['seq'])?DB::integer($point['seq'],1,100000):null;
   if($seq!==null&&$seq<=(int)($s['last_input_seq']??0))continue;
   $p=['x'=>DB::integer($point['x']??null,0,1000),'y'=>DB::integer($point['y']??null,0,1000)];
   $t=isset($point['t'])?DB::integer($point['t'],0,600000):$previousTime+intdiv(max(0,$elapsedMs-$previousTime)*($index+1),max(1,$count));
   if($t<$s['last_t']||$t>$elapsedMs+1000||$t<max(0,$elapsedMs-15000))throw new \DomainException('Trace timing could not be verified.');
   if($t>=50000){$s['done']=true;$s['reason']='Time is up.';break;}
   if($seq!==null)$s['last_input_seq']=$seq;
   $s['samples']++;
   if(!$s['stroke']){
    $anchor=$s['paths'][$s['path']][max(0,$s['checkpoint']-1)];$r=$this->width($s);
    if(($p['x']-$anchor['x'])**2+($p['y']-$anchor['y'])**2>$r*$r){$s['last_t']=$t;continue;}
    $s['stroke']=true;$s['reason']='';$s['last_point']=$p;$s['last_t']=$t;$s['outside_since']=null;
    if($s['checkpoint']===0)$this->accept($s,$p);
    if((!empty($point['end'])||!empty($point['cancel']))&&$s['stroke'])$this->lose($s,'lift');
    continue;
   }
   $a=$s['last_point'];$distance=(int)floor(sqrt(($p['x']-$a['x'])**2+($p['y']-$a['y'])**2));$dt=$t-$s['last_t'];
   if($distance>max(45,$dt*3))throw new \DomainException('Move continuously; jumping across the board is not a trace.');
   $steps=max(1,(int)ceil($distance/5));$finished=false;
   for($j=1;$j<=$steps;$j++){
    $q=['x'=>$a['x']+intdiv(($p['x']-$a['x'])*$j,$steps),'y'=>$a['y']+intdiv(($p['y']-$a['y'])*$j,$steps)];
    $qt=$s['last_t']+intdiv($dt*$j,$steps);$length=$distance?max(1,intdiv($distance,$steps)):0;$path=$s['path'];
    $s['path_length'][$path]+=$length;
    if($this->inside($s,$q)){
     $s['path_inside'][$path]+=$length;$s['outside_since']=null;
     if($this->accept($s,$q)){$finished=true;break;}
    }else{
     $s['outside_since']??=$qt;
     if($qt-$s['outside_since']>300){$this->lose($s,'outside');$feedback=['hit'=>$s['reason']];break;}
    }
   }
   if(count($s['trace'])<1000)$s['trace'][]=['x'=>$p['x'],'y'=>$p['y'],'path'=>$s['path'],'t'=>$t];
   $s['last_t']=$t;
   if($s['stroke'])$s['last_point']=$p;
   if((!empty($point['end'])||!empty($point['cancel']))&&$s['stroke'])$this->lose($s,'lift');
   if($s['done'])break;
  }
  if((!empty($input['end'])||!empty($input['cancel']))&&$s['stroke']){$this->lose($s,'lift');$feedback=['hit'=>$s['reason']];}
  return ['state'=>$s,'feedback'=>$feedback+['score'=>$s['score']]];
 }
 public function exhausted(array $s): bool {return (bool)$s['done'];}
 public function score(array $s,int $actions): array {
  $accuracy=$this->accuracy($s);$raw=(int)$s['score'];
  return $this->result($raw,$accuracy,intdiv($raw*1000,2700),$s['next']>=20&&$s['samples']>=20,(bool)$s['chest'],count($s['path_accuracy'])===3&&$accuracy>=9500&&$s['lost']===0&&!$s['boosted'],
   ['score'=>$raw,'unit'=>'Trail score','checkpoints'=>$s['next'],'paths'=>count($s['path_accuracy']),'accuracy'=>intdiv($accuracy,100),'accuracy_basis_points'=>$accuracy,'mistakes'=>$s['lost'],'hearts'=>$s['hearts'],'reason'=>$s['reason'],'path_accuracy'=>$s['path_accuracy'],'template'=>$s['paths'],'trace'=>$s['trace'],'tip'=>$s['lost']?'Slow down at sharp turns and restart at your last checkpoint.':'Keep your pointer centered through every bend.']);
 }
 public function hint(array $s,int $elapsedMs): array {return ['text'=>'Hold the large checkpoint and follow the mint corridor without lifting.'];}
 public function tool(array $s,string $tool,int $elapsedMs): array {
  if($s['done']||$elapsedMs>=50000)throw new \DomainException('This trail has ended.');
  if($tool==='wider'){if(in_array($s['path'],$s['wider_paths'],true))throw new \DomainException('This path is already wider.');$s['wider_paths'][]=$s['path'];$text='The active corridor is 30% wider.';}
  elseif($tool==='guide'){$s['guide_until_ms']=$elapsedMs+2000;$text='Follow the two-second ghost guide; checkpoints still need your input.';}
  else throw new \DomainException('Unknown trail tool.');
  $s['boosted']=true;$s['elapsed_ms']=$elapsedMs;return ['state'=>$s,'feedback'=>['hit'=>$text]];
 }
 public function traceEntry(array $input,array $feedback): array {$a=$input['samples']??[];return ['n'=>count($a),'a'=>$a[0]??null,'b'=>$a?end($a):null,'end'=>!empty($input['end']),'cancel'=>!empty($input['cancel'])];}
}
