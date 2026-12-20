<?php
declare(strict_types=1);
namespace PaldEarn\Arcade;
use PaldEarn\DB;
use PaldEarn\Games\Game;

/** Server-owned two-board memory game; concealed values are never serialized. */
final class PairPeek extends Game {
 private function deck(): array {$cards=array_merge(range(0,7),range(0,7));for($i=15;$i>0;$i--){$j=random_int(0,$i);[$cards[$i],$cards[$j]]=[$cards[$j],$cards[$i]];}return $cards;}
 public function initial(array $rules,bool $assisted): array {return ['version'=>2,'rules'=>$rules,'cards'=>$this->deck(),'open'=>[],'matched'=>[],'boards'=>0,'board_pairs'=>0,'moves'=>0,'reveals'=>0,'distinct'=>[],
  'score'=>0,'correct'=>0,'wrong'=>0,'review'=>[],'streak'=>0,'best_streak'=>0,'solved_motifs'=>[],'elapsed_ms'=>0,'preview_until_ms'=>1500,'mismatch_until_ms'=>0,'peek_until_ms'=>0,'find_until_ms'=>0,'find_index'=>null,'find_armed'=>false,'deadline_ms'=>51500,'done'=>false,'reason'=>'','chest'=>false,'boosted'=>$assisted];}
 public function publicState(array $s): array {
  $visible=$s['matched'];$preview=$s['elapsed_ms']<$s['preview_until_ms'];$peek=$s['elapsed_ms']<$s['peek_until_ms'];
  if($preview||$peek)$visible=range(0,15);else $visible=array_values(array_unique(array_merge($visible,$s['open'])));
  return ['version'=>2,'open'=>array_map(fn($i)=>['index'=>$i,'value'=>$s['cards'][$i]],$visible),'matched'=>$s['matched'],'boards'=>$s['boards'],'board_pairs'=>$s['board_pairs'],'pairs'=>$s['correct'],'moves'=>$s['moves'],'mismatches'=>$s['wrong'],'score'=>$s['score'],
   'selected'=>count($s['open'])===1?$s['open'][0]:null,'preview'=>$preview,'preview_until_ms'=>$s['preview_until_ms'],'peek_until_ms'=>$s['peek_until_ms'],'mismatch_until_ms'=>$s['mismatch_until_ms'],
   'find_index'=>$s['elapsed_ms']<$s['find_until_ms']?$s['find_index']:null,'find_until_ms'=>$s['find_until_ms'],'find_armed'=>$s['find_armed'],'elapsed_ms'=>$s['elapsed_ms'],'deadline_ms'=>$s['deadline_ms'],'done'=>$s['done'],'reason'=>$s['reason'],'chest'=>$s['chest']];
 }
 private function advance(array &$s,int $elapsedMs): void {
  $s['elapsed_ms']=$elapsedMs;
  if($s['mismatch_until_ms']&&$elapsedMs>=$s['mismatch_until_ms']){$s['open']=[];$s['mismatch_until_ms']=0;}
  if(!$s['done']&&$elapsedMs>=$s['deadline_ms']){$s['done']=true;$s['reason']=$s['correct']===0?'Time is up. No pairs matched.':'Time is up.';}
 }
 private function find(array &$s,int $elapsedMs): void {
  if(count($s['open'])!==1)return;$chosen=$s['open'][0];
  foreach($s['cards'] as $i=>$value)if($i!==$chosen&&$value===$s['cards'][$chosen]&&!in_array($i,$s['matched'],true)){$s['find_index']=$i;$s['find_until_ms']=$elapsedMs+2000;$s['find_armed']=false;return;}
 }
 public function action(array $s,array $input,int $elapsedMs,array $run): array {
  $this->advance($s,$elapsedMs);
  if($s['done']||!empty($input['tick']))return ['state'=>$s,'feedback'=>[]];
  if($elapsedMs<$s['preview_until_ms'])throw new \DomainException('Remember the preview; cards open when it ends.');
  if($s['mismatch_until_ms']>$elapsedMs)throw new \DomainException('Wait for the unmatched pair to turn back.');
  $i=DB::integer($input['choice']??null,0,15);
  if(in_array($i,$s['matched'],true)||in_array($i,$s['open'],true))throw new \DomainException('Choose a different concealed card.');
  $s['open'][]=$i;$s['reveals']++;$s['distinct'][$s['boards']*16+$i]=true;$feedback=[];
  if(count($s['open'])===1&&$s['find_armed'])$this->find($s,$elapsedMs);
  if(count($s['open'])===2){
   [$a,$b]=$s['open'];$s['moves']++;
   if($s['cards'][$a]===$s['cards'][$b]){
    $points=150+25*min(4,$s['streak']);$s['score']+=$points;$s['streak']++;$s['best_streak']=max($s['best_streak'],$s['streak']);$s['correct']++;$s['board_pairs']++;array_push($s['matched'],$a,$b);$s['open']=[];if(!in_array($s['cards'][$a],$s['solved_motifs'],true))$s['solved_motifs'][]=$s['cards'][$a];
    if($s['boards']===0&&$s['board_pairs']>=4)$s['chest']=true;
    $feedback=['correct'=>true,'hit'=>'+'.$points.' Memory score','score_delta'=>$points];
    if(count($s['matched'])===16){
     $s['score']+=400;$s['boards']++;$s['streak']=0;$feedback['hit']='Board complete · +400 bonus';$feedback['score_delta']+=400;
     if($s['boards']===2){$s['done']=true;$s['reason']='Both boards completed.';}
     else{$s['cards']=$this->deck();$s['matched']=[];$s['board_pairs']=0;$s['preview_until_ms']=$elapsedMs+1500;$s['find_index']=null;$s['find_until_ms']=0;}
    }
   }else{$s['wrong']++;$s['streak']=0;$s['score']=max(0,$s['score']-20);$s['mismatch_until_ms']=$elapsedMs+600;$feedback=['correct'=>false,'hit'=>'Not a pair · −20','score_delta'=>-20];}
  }
  return ['state'=>$s,'feedback'=>$feedback];
 }
 public function exhausted(array $s): bool {return (bool)$s['done'];}
 public function score(array $s,int $actions): array {
  $raw=(int)$s['score'];$accuracy=intdiv($s['correct']*100000,max(1,$s['moves']));
  return $this->result($raw,$accuracy,intdiv($raw*1000,4300),count($s['distinct'])>=8&&$s['moves']>=4,(bool)$s['chest'],$s['boards']===2&&$s['wrong']<=2&&!$s['boosted'],
   ['score'=>$raw,'unit'=>'Memory score','pairs'=>$s['correct'],'moves'=>$s['moves'],'mismatches'=>$s['wrong'],'accuracy'=>intdiv($accuracy,1000),'boards'=>$s['boards'],'reveals'=>$s['reveals'],'distinct_reveals'=>count($s['distinct']),'best_streak'=>$s['best_streak'],'matched'=>array_map(fn($i)=>['index'=>$i,'value'=>$s['cards'][$i]],$s['matched']),'solved_motifs'=>$s['solved_motifs'],'final_board'=>$this->publicState($s),'reason'=>$s['reason']]);
 }
 public function hint(array $s,int $elapsedMs): array {return ['text'=>'Remember the preview. Reach 1,000 game score for a chest.'];}
 public function tool(array $s,string $tool,int $elapsedMs): array {
  $this->advance($s,$elapsedMs);if($s['done'])throw new \DomainException('This memory round has ended.');
  if($tool==='peek'){$s['peek_until_ms']=$elapsedMs+2000;$text='Unmatched cards are visible for two seconds. Your selection is preserved.';}
  elseif($tool==='find'){
   if(count($s['open'])===2)throw new \DomainException('Wait for this pair to resolve.');
   $s['find_armed']=true;$this->find($s,$elapsedMs);$text=$s['find_armed']?'Choose one card; its partner will be marked for two seconds.':'The selected card’s partner is marked for two seconds.';
  }else throw new \DomainException('Unknown memory tool.');
  $s['boosted']=true;return ['state'=>$s,'feedback'=>['hit'=>$text]];
 }
}
