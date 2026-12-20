<?php
declare(strict_types=1);
namespace PaldEarn\Games;
use PaldEarn\DB;

final class TraceTrail extends Game {
 public function initial(array $rules,bool $assisted): array {
  $paths=[];$count=(int)$rules['points_per_path'];
  for($p=0;$p<$rules['paths'];$p++){
   for($i=0;$i<$count;$i++)$paths[$p][]=[
    'x'=>(int)$rules['origin_x']+intdiv($i*(int)$rules['span_x'],$count-1),
    'y'=>(int)$rules['center_y']+(int)round(sin($i/($count-1)*M_PI*2+$p)*(int)$rules['amplitude_y']),
   ];
  }
  return ['paths'=>$paths,'next'=>0,'samples'=>0,'inside'=>0];
 }

 public function publicState(array $s): array {return ['paths'=>$s['paths'],'next'=>$s['next']];}

 private function total(array $R): int {return (int)$R['paths']*(int)$R['points_per_path'];}

 public function action(array $s,array $input,int $elapsedMs,array $run): array {
  $R=$this->r($s);$per=(int)$R['points_per_path'];$total=$this->total($R);$radius2=(int)$R['corridor_radius']**2;
  $samples=$input['samples']??[];
  if(!is_array($samples)||count($samples)>$R['batch_max']||count($samples)<$R['batch_min'])throw new \DomainException('Trace a continuous line.');
  $next=$s['next'];
  foreach($samples as $point){
   $x=DB::integer($point['x']??null,0,1000);$y=DB::integer($point['y']??null,0,1000);
   $s['samples']++;
   $activePath=$s['paths'][min((int)$R['paths']-1,intdiv($s['next'],$per))];
   foreach($activePath as $corridor){if(($x-$corridor['x'])**2+($y-$corridor['y'])**2<=$radius2){$s['inside']++;break;}}
   if($s['next']<$total){
    $target=$s['paths'][intdiv($s['next'],$per)][$s['next']%$per];
    if(($x-$target['x'])**2+($y-$target['y'])**2<=$radius2)$s['next']++;
   }
  }
  $s['correct']=$s['next'];
  if($s['next']-$next>max((int)$R['burst_allowance'],(int)floor(($elapsedMs-(int)$run['last_action_ms'])/(int)$R['ms_per_checkpoint'])))throw new \DomainException('Trace was too fast to validate.');
  return ['state'=>$s,'feedback'=>[]];
 }

 public function exhausted(array $s): bool {return $s['next']>=$this->total($this->r($s));}

 private function accuracy(array $s): int {return min(10000,intdiv($s['inside']*10000,max(1,$s['samples'])));}

 public function score(array $s,int $actions): array {
  $R=$this->r($s);$accuracy=$this->accuracy($s);
  return $this->result((int)$s['correct'],0,intdiv($s['next']*$accuracy,(int)$R['normalize_div']),
   $s['next']>=$R['valid_checkpoints']&&$s['samples']>=$R['valid_samples'],
   $s['next']>=$R['chest_checkpoints']&&$accuracy>=$R['chest_accuracy'],
   $s['next']>=$R['mastery_checkpoints']&&$accuracy>=$R['mastery_accuracy'],
   ['checkpoints'=>(int)$s['next'],'total'=>$this->total($R),'accuracy'=>intdiv($accuracy,100),'paths'=>intdiv((int)$s['next'],(int)$R['points_per_path'])]);
 }

 public function hint(array $s,int $elapsedMs): array {
  return ['text'=>'Follow the larger dark dot, then continue along the mint line.'];
 }

 public function traceEntry(array $input,array $feedback): array {
  $samples=is_array($input['samples']??null)?$input['samples']:[];
  $first=$samples[0]??[];$last=$samples?end($samples):[];
  return ['n'=>count($samples),'a'=>[(int)($first['x']??0),(int)($first['y']??0)],'b'=>[(int)($last['x']??0),(int)($last['y']??0)]];
 }
}
