<?php
declare(strict_types=1);
namespace PaldEarn\Games;
use PaldEarn\DB;

final class StackSnap extends Game {
 /** Block position 0..10000 for a target window (mirrored in assets/js/games/stack-snap.js). */
 public static function motion(int $seed,int $ms,int $index): int {
  $v=($ms*9+$seed+$index*997)%20000;
  return $v<=10000?$v:20000-$v;
 }

 public function initial(array $rules,bool $assisted): array {
  return ['seed'=>random_int(1,100000),'used'=>[],'perfect'=>0,'overlaps'=>[]];
 }

 public function publicState(array $s): array {return ['seed'=>$s['seed']];}

 public function action(array $s,array $input,int $elapsedMs,array $run): array {
  $R=$this->r($s);
  $i=DB::integer($input['index']??null,0,(int)$R['windows']-1);
  $ms=DB::integer($input['ms']??null,0,(int)$R['duration_s']*1000);
  if(abs($ms-$elapsedMs)>$R['latency_tolerance_ms']||in_array($i,$s['used'],true)||intdiv($ms,(int)$R['window_ms'])!==$i)throw new \DomainException('This target has passed.');
  $s['used'][]=$i;
  $overlap=max(0,10000-abs(self::motion($s['seed'],$ms,$i)-5000)*2);
  if($overlap>=$R['perfect_snap'])$overlap=10000;
  $s['score']+=$overlap;
  $s['overlaps'][]=$overlap;
  if($overlap>=$R['good_overlap'])$s['correct']++;
  if($overlap===10000)$s['perfect']++;
  return ['state'=>$s,'feedback'=>['hit'=>$overlap===10000?'Perfect':round($overlap/100).'% overlap']];
 }

 public function exhausted(array $s): bool {return count($s['used'])>=(int)$this->r($s)['windows'];}

 public function score(array $s,int $actions): array {
  $R=$this->r($s);$c=(int)$s['correct'];$metric=(int)$s['score'];
  $close=count(array_filter($s['overlaps'],fn($v)=>$v>=$R['mastery_overlap']));
  return $this->result($metric,(int)$s['perfect'],intdiv($metric*1000,(int)$R['normalize_div']),count($s['used'])>=$R['valid_taps'],$c>=$R['chest_blocks'],
   $close>=$R['mastery_blocks'],
   ['placed'=>count($s['used']),'landed'=>$c,'perfect'=>(int)$s['perfect'],'average_overlap'=>$s['overlaps']?intdiv(array_sum($s['overlaps']),count($s['overlaps'])*100):0]);
 }

 public function hint(array $s,int $elapsedMs): array {
  $R=$this->r($s);$width=(int)$R['window_ms'];$lead=(int)$R['hint_lead_ms'];
  $index=min((int)$R['windows']-1,intdiv($elapsedMs,$width));
  $best=$elapsedMs+$lead;$distance=PHP_INT_MAX;
  for($ms=$elapsedMs+$lead;$ms<min((int)$R['duration_s']*1000,($index+1)*$width);$ms+=5){$d=abs(self::motion($s['seed'],$ms,$index)-5000);if($d<$distance){$distance=$d;$best=$ms;}}
  return ['cue_after_ms'=>max(0,$best-$elapsedMs),'text'=>'Tap when the board flashes.'];
 }
}
