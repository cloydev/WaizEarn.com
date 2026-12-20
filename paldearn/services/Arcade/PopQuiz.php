<?php
declare(strict_types=1);
namespace PaldEarn\Arcade;
use PaldEarn\DB;
use PaldEarn\Games\Game;

/** Ten independently timed questions. Only the current question is serialized to the player. */
final class PopQuiz extends Game {
 public function initial(array $rules,bool $assisted): array {
  $groups=[];foreach(DB::all('SELECT id,category FROM pe_quiz_v2 WHERE reviewed=1') as $row)$groups[$row['category']][]=(int)$row['id'];
  if(array_sum(array_map('count',$groups))<10)throw new \DomainException('The quiz needs ten approved questions.');
  foreach($groups as &$ids)shuffle($ids);unset($ids);$chosen=[];
  // Round-robin categories keeps maths from overwhelming a larger reviewed bank.
  while(count($chosen)<10){$added=false;foreach($groups as &$ids){if($ids){$chosen[]=array_pop($ids);$added=true;if(count($chosen)===10)break;}}unset($ids);if(!$added)break;}
  shuffle($chosen);$questions=[];foreach($chosen as $id)$questions[]=DB::one('SELECT * FROM pe_quiz_v2 WHERE id=?',[$id]);
  return ['version'=>2,'rules'=>$rules,'questions'=>$questions,'index'=>0,'score'=>0,'correct'=>0,'wrong'=>0,'review'=>[],'manual_attempts'=>0,'manual_correct'=>0,'assisted_answers'=>0,'timeouts'=>0,'streak'=>0,'best_streak'=>0,
   'base_score'=>0,'speed_score'=>0,'streak_score'=>0,'double_score'=>0,'armed_double'=>null,'question_tools'=>[],'started_ms'=>0,'deadline_ms'=>12000,'elapsed_ms'=>0,'done'=>false,'reason'=>'','boosted'=>$assisted];
 }
 public function publicState(array $s): array {
  $out=['version'=>2,'index'=>$s['index'],'total'=>10,'score'=>$s['score'],'correct'=>$s['correct'],'wrong'=>$s['wrong'],'streak'=>$s['streak'],'manual_correct'=>$s['manual_correct'],'assisted_answers'=>$s['assisted_answers'],'timeouts'=>$s['timeouts'],
   'elapsed_ms'=>$s['elapsed_ms'],'started_ms'=>$s['started_ms'],'deadline_ms'=>$s['deadline_ms'],'run_deadline_ms'=>130000,'armed_double'=>$s['armed_double']===$s['index'],'done'=>$s['done'],'reason'=>$s['reason']];
  if(!$s['done']){$q=$s['questions'][$s['index']];$out+=['question'=>$q['question'],'choices'=>json_decode($q['choices_json'],true),'category'=>$q['category']];}
  return $out;
 }
 private function answer(array $s,?int $choice,int $elapsedMs,bool $automatic=false,bool $timeout=false): array {
  $q=$s['questions'][$s['index']];$correct=!$timeout&&($automatic||$choice===(int)$q['answer_index']);$remaining=max(0,$s['deadline_ms']-$elapsedMs);$base=0;$speed=0;$streakBonus=0;$double=0;
  if(!$timeout){if($automatic)$s['assisted_answers']++;else{$s['manual_attempts']++;if($correct)$s['manual_correct']++;}}
  if($timeout)$s['timeouts']++;
  if($correct){
   $s['correct']++;$base=100;
   if(!$automatic){$speed=intdiv(60*$remaining,12000);$streakBonus=20*min(3,$s['streak']);$s['streak']++;$s['best_streak']=max($s['best_streak'],$s['streak']);if($s['armed_double']===$s['index'])$double=$base+$speed+$streakBonus;}
   else $s['streak']=0;
  }else{$s['wrong']++;$s['streak']=0;}
  $points=$base+$speed+$streakBonus+$double;$s['score']+=$points;$s['base_score']+=$base;$s['speed_score']+=$speed;$s['streak_score']+=$streakBonus;$s['double_score']+=$double;
  $s['review'][]=['question'=>$q['question'],'choices'=>json_decode($q['choices_json'],true),'chosen'=>$automatic?(int)$q['answer_index']:$choice,'answer'=>(int)$q['answer_index'],'explanation'=>$q['explanation'],'correct'=>$correct,'automatic'=>$automatic,'timeout'=>$timeout,'score'=>$points,'base'=>$base,'speed'=>$speed,'streak'=>$streakBonus,'double'=>$double];
  $nextStart=($timeout?(int)$s['deadline_ms']:$elapsedMs)+450;$s['index']++;$s['armed_double']=null;$s['started_ms']=$nextStart;$s['deadline_ms']=$s['started_ms']+12000;
  if($s['index']===10){$s['done']=true;$s['reason']='All ten questions answered.';}
  return ['state'=>$s,'feedback'=>['correct'=>$correct,'hit'=>$timeout?"Time’s up":($automatic?'Correct · assisted':($correct?'+'.$points.' Quiz score':'Incorrect')),'answer'=>(int)$q['answer_index'],'explanation'=>$q['explanation'],'score_delta'=>$points,'timeout'=>$timeout,'automatic'=>$automatic,'question'=>$s['index']-1]];
 }
 public function action(array $s,array $input,int $elapsedMs,array $run): array {
  $s['elapsed_ms']=$elapsedMs;
  if($s['done'])return ['state'=>$s,'feedback'=>[]];
  if($elapsedMs>=$s['deadline_ms']){$out=[];while(!$s['done']&&$elapsedMs>=$s['deadline_ms']){$out=$this->answer($s,null,$s['deadline_ms'],false,true);$s=$out['state'];}$s['elapsed_ms']=$elapsedMs;return ['state'=>$s,'feedback'=>$out['feedback']??[]];}
  if(!empty($input['tick']))return ['state'=>$s,'feedback'=>[]];
  if($elapsedMs<$s['started_ms'])throw new \DomainException('The next question starts after the answer feedback.');
  $choice=DB::integer($input['choice']??null,0,3);return $this->answer($s,$choice,$elapsedMs);
 }
 public function exhausted(array $s): bool {return (bool)$s['done'];}
 public function score(array $s,int $actions): array {
  $raw=(int)$s['score'];$accuracy=intdiv($s['manual_correct']*100000,max(1,$s['manual_attempts']));
  return $this->result($raw,$accuracy,intdiv($raw*1000,2080),$s['manual_attempts']>=4&&$s['manual_attempts']+$s['assisted_answers']>=5,$s['correct']>=5,$s['manual_correct']>=9&&!$s['boosted'],
   ['score'=>$raw,'unit'=>'Quiz score','correct'=>$s['correct'],'wrong'=>$s['wrong'],'timeouts'=>$s['timeouts'],'answered'=>$s['manual_attempts']+$s['assisted_answers'],'total'=>10,'manual_correct'=>$s['manual_correct'],'manual_attempts'=>$s['manual_attempts'],'assisted_answers'=>$s['assisted_answers'],'best_streak'=>$s['best_streak'],'base'=>$s['base_score'],'speed_bonus'=>$s['speed_score'],'streak_bonus'=>$s['streak_score'],'double_bonus'=>$s['double_score'],'reason'=>$s['reason'],'review'=>$s['review']]);
 }
 public function hint(array $s,int $elapsedMs): array {return ['text'=>'Each question has twelve seconds. Faster correct manual answers earn a speed bonus.'];}
 public function tool(array $s,string $tool,int $elapsedMs): array {
  if($s['done']||$elapsedMs>=$s['deadline_ms']||$elapsedMs<$s['started_ms'])throw new \DomainException('This question is no longer available for a tool.');
  if(isset($s['question_tools'][$s['index']]))throw new \DomainException('Use only one tool on this question.');
  if(!in_array($tool,['correct','double'],true))throw new \DomainException('Unknown quiz tool.');
  $s['question_tools'][$s['index']]=$tool;$s['boosted']=true;$s['elapsed_ms']=$elapsedMs;
  if($tool==='correct')return $this->answer($s,null,$elapsedMs,true);
  $s['armed_double']=$s['index'];return ['state'=>$s,'feedback'=>['hit'=>'×2 armed for this question. A correct manual answer scores double.']];
 }
}
