<?php
declare(strict_types=1);
namespace PaldEarn\Games;
use PaldEarn\DB;

final class HueHunt extends Game {
 public function initial(array $rules,bool $assisted): array {
  return ['index'=>0,'odd'=>random_int(0,(int)$rules['tiles']-1),'rotation'=>random_int(0,3)];
 }

 public function publicState(array $s): array {
  $R=$this->r($s);
  if($this->exhausted($s))return ['done'=>true];
  $delta=max((int)$R['hue_delta_min'],(int)$R['hue_delta_start']-intdiv($s['index'],(int)$R['hue_delta_every']));
  $tiles=[];
  for($i=0;$i<$R['tiles'];$i++)$tiles[]=['hue'=>(int)$R['base_hue']+($i===$s['odd']?$delta:0),'angle'=>($s['rotation']*90)+($i===$s['odd']?(int)$R['odd_tilt']:0)];
  return ['index'=>$s['index'],'tiles'=>$tiles];
 }

 public function action(array $s,array $input,int $elapsedMs,array $run): array {
  $R=$this->r($s);
  if($this->exhausted($s))throw new \DomainException('All grids complete.');
  $choice=DB::integer($input['choice']??null,0,(int)$R['tiles']-1);
  $yes=$choice===$s['odd'];
  $s[$yes?'correct':'wrong']++;
  $s['index']++;
  $s['odd']=random_int(0,(int)$R['tiles']-1);
  $s['rotation']=random_int(0,3);
  return ['state'=>$s,'feedback'=>['correct'=>$yes]];
 }

 public function exhausted(array $s): bool {return $s['index']>=(int)$this->r($s)['grids'];}

 public function score(array $s,int $actions): array {
  $R=$this->r($s);$c=(int)$s['correct'];
  return $this->result($c,-(int)$s['wrong'],$c*(int)$R['points_per_correct'],$s['index']>=$R['valid_answered'],$c>=$R['chest_correct'],
   $c>=$R['mastery_correct']&&$c*100>=max(1,$s['index'])*(int)$R['mastery_accuracy_pct'],
   ['correct'=>$c,'wrong'=>(int)$s['wrong'],'grids'=>(int)$s['index'],'total'=>(int)$R['grids']]);
 }

 public function hint(array $s,int $elapsedMs): array {
  return ['choices'=>[$s['odd']],'text'=>'Look closely at the marked tile.'];
 }
}
