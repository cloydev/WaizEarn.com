<?php
declare(strict_types=1);
namespace PaldEarn\Arcade;
use PaldEarn\DB;
use PaldEarn\Games\Game;

/** V2: single-answer, server-deadlined visual search. */
final class HueHunt extends Game {
 public function initial(array $rules,bool $assisted): array {
  return $this->grid(['rules'=>$rules,'index'=>0,'score'=>0,'correct'=>0,'wrong'=>0,'attempts'=>0,'answer_ms'=>0,'review'=>[],'assisted'=>$assisted,'done'=>false],0);
 }
 private function grid(array $s,int $start): array {
  $stage=min(3,intdiv($s['index'],5));$size=[3,4,5,5][$stage];
  $s['size']=$size;$s['target']=random_int(0,$size*$size-1);$s['hue']=[8,260,165,218][random_int(0,3)];$s['rotation']=random_int(0,3)*90;
  $s['start_ms']=$start;$s['base_deadline_ms']=[3000,2500,2000,1500][$stage];$s['deadline_ms']=$start+$s['base_deadline_ms'];$s['narrow']=null;return $s;
 }
 public function publicState(array $s): array {
  $stage=min(3,intdiv($s['index'],5));$tiles=[];
  if(!$this->exhausted($s))for($i=0;$i<$s['size']*$s['size'];$i++)$tiles[]=['hue'=>$s['hue']+($i===$s['target']?[14,11,8,6][$stage]:0),'angle'=>$s['rotation']+($i===$s['target']?24:0),'dim'=>is_array($s['narrow'])&&!in_array($i,$s['narrow'],true)];
  return ['v2'=>true,'done'=>$this->exhausted($s),'reason'=>$s['reason']??null,'index'=>$s['index'],'stage'=>$stage+1,'size'=>$s['size'],'tiles'=>$tiles,'score'=>$s['score'],'correct'=>$s['correct'],'wrong'=>$s['wrong'],'start_ms'=>$s['start_ms'],'deadline_ms'=>$s['deadline_ms'],'base_deadline_ms'=>$s['base_deadline_ms'],'attempts'=>$s['attempts'],'review'=>$s['review'],'last'=>$s['last']??null];
 }
 public function action(array $s,array $input,int $elapsedMs,array $run): array {
  if($this->exhausted($s))return ['state'=>$s,'feedback'=>['hit'=>'Round complete']];
  if($elapsedMs<$s['start_ms'])throw new \DomainException('The next grid is opening.');
  $tick=!empty($input['tick']);$ms=isset($input['ms'])?DB::integer($input['ms'],0,90000):$elapsedMs;
  if(abs($elapsedMs-$ms)>250)throw new \DomainException('This grid input is too old.');
  $timeout=$ms>=$s['deadline_ms'];if($tick&&!$timeout)return ['state'=>$s,'feedback'=>[]];
  if(!$tick&&isset($input['index'])&&(int)$input['index']!==$s['index'])throw new \DomainException('That grid was already answered.');
  $choice=$tick?-1:DB::integer($input['choice']??null,0,$s['size']*$s['size']-1);
  if(!$tick)$s['attempts']++;
  $correct=!$timeout&&$choice===$s['target'];$points=0;
  if($correct){$points=80+20*intdiv($s['index'],5)+min(40,intdiv(40*max(0,$s['deadline_ms']-$ms),$s['base_deadline_ms']));$s['score']+=$points;$s['correct']++;$s['answer_ms']+=max(0,$ms-$s['start_ms']);}
  else{$s['wrong']++;$s['score']=max(0,$s['score']-30);}
  $s['last']=['index'=>$s['index'],'choice'=>$choice,'target'=>$s['target'],'outcome'=>$correct?'correct':($timeout?'timeout':'wrong'),'points'=>$points,'size'=>$s['size'],'hue'=>$s['hue'],'rotation'=>$s['rotation']];
  $s['review'][]=['outcome'=>$s['last']['outcome'],'points'=>$points,'ms'=>max(0,$ms-$s['start_ms'])];$s['index']++;
  if($s['wrong']>=3||$s['index']>=20){$s['done']=true;$s['reason']=$s['wrong']>=3?'Three mistakes':'All twenty grids resolved';}
  else $s=$this->grid($s,$elapsedMs+250);
  return ['state'=>$s,'feedback'=>['correct'=>$correct,'hit'=>$correct?'+'.$points.' · Fast':($timeout?'Time out · −30':'Different tile missed · −30'),'reveal'=>$s['last']]];
 }
 public function exhausted(array $s): bool {return !empty($s['done']);}
 public function score(array $s,int $actions): array {
  return $this->result((int)$s['score'],-(int)$s['wrong'],intdiv($s['score']*1000,3000),$s['attempts']>=5,$s['correct']>=6,!$s['assisted']&&$s['correct']>=18&&$s['wrong']<=2,['score'=>$s['score'],'correct'=>$s['correct'],'wrong'=>$s['wrong'],'grids'=>$s['index'],'total'=>20,'attempts'=>$s['attempts'],'average_ms'=>$s['correct']?intdiv($s['answer_ms'],$s['correct']):0,'outcomes'=>$s['review']]);
 }
 public function hint(array $s,int $elapsedMs): array {return $this->exhausted($s)?[]:['choices'=>[$s['target']],'text'=>'Compare the hue and the angle of this visible pattern.'];}
 public function tool(array $s,string $tool,int $elapsedMs): array {
  if($this->exhausted($s)||$elapsedMs>=$s['deadline_ms'])throw new \DomainException('This grid has ended.');
  if($tool==='time'){$s['deadline_ms']+=2000;$text='Two seconds added. The speed bonus stays capped at 40.';}
  elseif($tool==='narrow'){$choices=range(0,$s['size']*$s['size']-1);$choices=array_values(array_diff($choices,[$s['target']]));shuffle($choices);$s['narrow']=array_merge([$s['target']],array_slice($choices,0,3));sort($s['narrow']);$text='Four choices remain. Compare their patterns.';}
  else throw new \DomainException('Unknown visual-search tool.');
  $s['assisted']=true;return ['state'=>$s,'feedback'=>['hit'=>$text]];
 }
}
