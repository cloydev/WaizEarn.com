<?php
declare(strict_types=1);
namespace PaldEarn\Games;
use PaldEarn\DB;

final class PairPeek extends Game {
 private function deck(array $R): array {
  $cards=array_merge(range(0,(int)$R['pairs']-1),range(0,(int)$R['pairs']-1));
  shuffle($cards);
  return $cards;
 }

 public function initial(array $rules,bool $assisted): array {
  return ['cards'=>$this->deck($rules),'open'=>[],'matched'=>[],'boards'=>0,'reveals'=>0];
 }

 public function publicState(array $s): array {
  return ['matched'=>$s['matched'],'open'=>array_map(fn($i)=>['index'=>$i,'value'=>$s['cards'][$i]],$s['open']),'boards'=>$s['boards']];
 }

 public function action(array $s,array $input,int $elapsedMs,array $run): array {
  $R=$this->r($s);$size=2*(int)$R['pairs'];
  if(count($s['open'])===2)$s['open']=[];
  $i=DB::integer($input['choice']??null,0,$size-1);
  if(in_array($i,$s['matched'],true)||in_array($i,$s['open'],true))throw new \DomainException('Choose another card.');
  $s['open'][]=$i;
  $s['reveals']++;
  if(count($s['open'])===2){
   [$x,$y]=$s['open'];
   if($s['cards'][$x]===$s['cards'][$y]){$s['correct']++;array_push($s['matched'],$x,$y);$s['open']=[];}
   else $s['wrong']++;
  }
  if(count($s['matched'])===$size){
   $s['boards']++;
   if($s['boards']<$R['boards']){$s['cards']=$this->deck($R);$s['matched']=[];}
  }
  return ['state'=>$s,'feedback'=>[]];
 }

 public function exhausted(array $s): bool {return $s['boards']>=(int)$this->r($s)['boards'];}

 public function score(array $s,int $actions): array {
  $R=$this->r($s);$c=(int)$s['correct'];
  $n=max(0,intdiv(((int)$R['pair_points']*$c-(int)$R['miss_penalty']*$s['wrong'])*1000,(int)$R['normalize_div']));
  return $this->result($c,-(int)$s['wrong'],$n,$s['reveals']>=$R['valid_reveals'],$c>=$R['chest_pairs'],
   $s['boards']>=$R['mastery_boards']&&$s['wrong']<=$R['mastery_max_misses'],
   ['pairs'=>$c,'misses'=>(int)$s['wrong'],'boards'=>(int)$s['boards'],'reveals'=>(int)$s['reveals']]);
 }

 public function hint(array $s,int $elapsedMs): array {
  $R=$this->r($s);
  $concealed=array_values(array_diff(range(0,2*(int)$R['pairs']-1),$s['matched']));
  foreach($concealed as $i)foreach($concealed as $j)if($i!==$j&&$s['cards'][$i]===$s['cards'][$j])return ['choices'=>[$i,$j],'text'=>'These two cards make a pair.'];
  return [];
 }
}
