<?php
declare(strict_types=1);
namespace PaldEarn\Games;
use PaldEarn\DB;

final class PianoRush extends Game {
 public const KEYS=['D','F','J','K'];

 public function initial(array $rules,bool $assisted): array {
  $notes=[];
  for($i=0;$i<$rules['notes'];$i++)$notes[]=['lane'=>random_int(0,(int)$rules['lanes']-1),'ms'=>(int)$rules['first_note_ms']+$i*(int)$rules['note_spacing_ms']];
  return ['notes'=>$notes,'used'=>[],'perfect'=>0];
 }

 public function publicState(array $s): array {return ['notes'=>$s['notes']];}

 public function action(array $s,array $input,int $elapsedMs,array $run): array {
  $R=$this->r($s);
  $lane=DB::integer($input['lane']??null,0,(int)$R['lanes']-1);
  $ms=DB::integer($input['ms']??null,0,(int)$R['duration_s']*1000);
  if(abs($ms-$elapsedMs)>$R['latency_tolerance_ms'])throw new \DomainException('Timing could not be verified.');
  $best=-1;$distance=(int)$R['hit_window_ms']+1;
  foreach($s['notes'] as $i=>$note)if($note['lane']===$lane&&!in_array($i,$s['used'],true)&&abs($note['ms']-$ms)<$distance){$best=$i;$distance=abs($note['ms']-$ms);}
  if($best>=0){
   $perfect=$distance<=$R['perfect_window_ms'];
   $s['used'][]=$best;$s['correct']++;
   $s['score']+=$perfect?(int)$R['perfect_points']:(int)$R['good_points'];
   if($perfect)$s['perfect']++;
   $feedback=['hit'=>$perfect?'Perfect':'Good'];
  }else{$s['wrong']++;$feedback=['hit'=>'Miss'];}
  return ['state'=>$s,'feedback'=>$feedback];
 }

 public function exhausted(array $s): bool {return count($s['used'])>=count($s['notes']);}

 public function score(array $s,int $actions): array {
  $R=$this->r($s);$c=(int)$s['correct'];$metric=(int)$s['score'];
  return $this->result($metric,(int)$s['perfect'],intdiv($metric*1000,(int)$R['normalize_div']),$actions>=$R['valid_actions'],$c>=$R['chest_hits'],
   $c>=$R['mastery_hits']&&$s['perfect']>=$R['mastery_perfect'],
   ['hits'=>$c,'perfect'=>(int)$s['perfect'],'misses'=>(int)$s['wrong'],'notes'=>count($s['notes'])]);
 }

 public function hint(array $s,int $elapsedMs): array {
  $R=$this->r($s);
  foreach($s['notes'] as $note)if($note['ms']>$elapsedMs+(int)$R['hint_lead_ms'])return ['text'=>'Next note: '.self::KEYS[$note['lane']].' at '.number_format($note['ms']/1000,1).' seconds.'];
  return [];
 }
}
