<?php
declare(strict_types=1);
namespace PaldEarn\Games;
use PaldEarn\DB;

final class OrbitTap extends Game {
 /** Marker angle 0..10000 (one full turn) for a target window (mirrored in assets/js/games/orbit-tap.js). */
 public static function motion(int $seed,int $ms,int $index): int {
  return (int)(($ms*6+$seed+$index*719)%10000);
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
  $motion=self::motion($s['seed'],$ms,$i);
  $distance=min(abs($motion-5000),10000-abs($motion-5000));
  $hit=$distance<=$R['perfect_distance']?(int)$R['perfect_points']:($distance<=$R['good_distance']?(int)$R['good_points']:0);
  $s['score']+=$hit;
  if($hit)$s['correct']++;else $s['wrong']++;
  $perfect=$hit===(int)$R['perfect_points'];
  if($perfect)$s['perfect']++;
  return ['state'=>$s,'feedback'=>['hit'=>$perfect?'Perfect':($hit?'Good':'Miss')]];
 }

 public function exhausted(array $s): bool {return count($s['used'])>=(int)$this->r($s)['windows'];}

 public function score(array $s,int $actions): array {
  $R=$this->r($s);$c=(int)$s['correct'];$metric=(int)$s['score'];
  return $this->result($metric,(int)$s['perfect'],intdiv($metric*1000,(int)$R['normalize_div']),count($s['used'])>=$R['valid_taps'],$c>=$R['chest_hits'],
   $c>=$R['mastery_hits']&&$s['perfect']>=$R['mastery_perfect'],
   ['hits'=>$c,'perfect'=>(int)$s['perfect'],'misses'=>(int)$s['wrong'],'taps'=>count($s['used'])]);
 }

 public function hint(array $s,int $elapsedMs): array {
  $R=$this->r($s);$width=(int)$R['window_ms'];$lead=(int)$R['hint_lead_ms'];
  $index=min((int)$R['windows']-1,intdiv($elapsedMs,$width));
  $best=$elapsedMs+$lead;$distance=PHP_INT_MAX;
  for($ms=$elapsedMs+$lead;$ms<min((int)$R['duration_s']*1000,($index+1)*$width);$ms+=5){$d=abs(self::motion($s['seed'],$ms,$index)-5000);if($d<$distance){$distance=$d;$best=$ms;}}
  return ['cue_after_ms'=>max(0,$best-$elapsedMs),'text'=>'Tap when the board flashes.'];
 }
}
