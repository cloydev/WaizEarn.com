<?php
declare(strict_types=1);
namespace PaldEarn\Games;
use PaldEarn\DB;

final class PopQuiz extends Game {
 public function initial(array $rules,bool $assisted): array {
  $count=(int)$rules['questions'];
  $ids=array_map('intval',array_column(DB::all('SELECT id FROM pe_quiz_v2 WHERE reviewed=1'),'id'));
  if(count($ids)<$count)throw new \DomainException('The quiz catalog needs at least '.$count.' approved questions.');
  shuffle($ids);
  $ids=array_slice($ids,0,$count);
  $questions=[];
  foreach($ids as $id)$questions[]=DB::one('SELECT * FROM pe_quiz_v2 WHERE id=?',[$id]);
  return ['ids'=>$ids,'questions'=>$questions,'index'=>0];
 }

 public function publicState(array $s): array {
  if($this->exhausted($s))return ['done'=>true];
  $q=$s['questions'][$s['index']];
  return ['index'=>$s['index'],'question'=>$q['question'],'choices'=>json_decode($q['choices_json'],true),'category'=>$q['category']];
 }

 public function action(array $s,array $input,int $elapsedMs,array $run): array {
  $R=$this->r($s);
  if($this->exhausted($s))throw new \DomainException('All questions answered.');
  $q=$s['questions'][$s['index']];
  $choice=DB::integer($input['choice']??null,0,(int)$R['choices']-1);
  $yes=$choice===(int)$q['answer_index'];
  $s[$yes?'correct':'wrong']++;
  $s['review'][]=['question'=>$q['question'],'chosen'=>$choice,'answer'=>(int)$q['answer_index'],'explanation'=>$q['explanation']];
  $s['index']++;
  return ['state'=>$s,'feedback'=>['correct'=>$yes,'explanation'=>$q['explanation']]];
 }

 public function exhausted(array $s): bool {return $s['index']>=(int)$this->r($s)['questions'];}

 public function score(array $s,int $actions): array {
  $R=$this->r($s);$c=(int)$s['correct'];
  return $this->result($c,-(int)$s['wrong'],$c*(int)$R['points_per_correct'],$s['index']>=$R['valid_answered'],$c>=$R['chest_correct'],
   $c>=$R['mastery_correct']&&$c*100>=max(1,$s['index'])*(int)$R['mastery_accuracy_pct'],
   ['correct'=>$c,'wrong'=>(int)$s['wrong'],'answered'=>(int)$s['index'],'total'=>(int)$R['questions']]);
 }

 public function hint(array $s,int $elapsedMs): array {
  $R=$this->r($s);
  if($this->exhausted($s))throw new \DomainException('All questions are complete.');
  $answer=(int)$s['questions'][$s['index']]['answer_index'];
  $wrong=array_values(array_diff(range(0,(int)$R['choices']-1),[$answer]));
  return ['choices'=>array_slice($wrong,0,(int)$R['hint_remove']),'text'=>'Two wrong answers are marked.'];
 }
}
