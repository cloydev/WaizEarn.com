<?php
declare(strict_types=1);
namespace PaldEarn\Arcade;
use PaldEarn\DB;
use PaldEarn\Games\Game;

/** V2 event chart. Every note is resolved once; a tick is sufficient to record idle misses. */
final class PianoRush extends Game {
 public function initial(array $rules,bool $assisted): array {
  $notes=[];$cursor=3000;/* 3 s lead-in: the first note is visible 1.6 s before the line */$rotation=random_int(0,3);$reverse=random_int(0,1);$patterns=[[0,1,2,3,2,1,0,2],[0,2,1,3,1,2,0,3],[0,1,3,2,0,2,3,1]];
  for($i=0;$i<80;$i++){
   $phrase=$i<16?0:($i<48?1:2);$lane=$patterns[$phrase][$i%8];if($reverse)$lane=3-$lane;$lane=($lane+$rotation)%4;
   if($i>0){$interval=$phrase===0?[700,650,600,650][$i%4]:($phrase===1?[625,500,625,500][$i%4]:[500,375,625,500][$i%4]);if($i%16===15)$interval=0;$cursor+=$interval;}
   $notes[]=['lane'=>$lane,'ms'=>$cursor];
  }
  $span=$cursor-3000;foreach($notes as &$note)$note['ms']=3000+intdiv(($note['ms']-3000)*45500,max(1,$span));unset($note);
  $calibration=max(-120,min(120,(int)($rules['calibration_ms']??0)));
  return ['version'=>2,'rules'=>$rules,'notes'=>$notes,'resolved'=>[],'used'=>[],'attempted'=>[],'score'=>0,'correct'=>0,'wrong'=>0,'perfect'=>0,'good'=>0,'misses'=>0,'off_taps'=>0,'streak'=>0,'best_streak'=>0,'miss_chain'=>0,'last_taps'=>[-1000,-1000,-1000,-1000],
   'lane_hits'=>[0,0,0,0],'lane_misses'=>[0,0,0,0],'elapsed_ms'=>0,'deadline_ms'=>50000,'calibration_ms'=>$calibration,'slow_until_ms'=>0,'done'=>false,'revive_offer'=>false,'revived'=>false,'reason'=>'','review'=>[],'boosted'=>$assisted];
 }
 public function publicState(array $s): array {return ['version'=>2,'notes'=>$s['notes'],'resolved'=>$s['resolved'],'used'=>$s['used'],'score'=>$s['score'],'perfect'=>$s['perfect'],'good'=>$s['good'],'misses'=>$s['misses'],'off_taps'=>$s['off_taps'],
  'hits'=>$s['correct'],'streak'=>$s['streak'],'best_streak'=>$s['best_streak'],'miss_chain'=>$s['miss_chain'],'elapsed_ms'=>$s['elapsed_ms'],'deadline_ms'=>$s['deadline_ms'],'calibration_ms'=>$s['calibration_ms'],'slow_until_ms'=>$s['slow_until_ms'],'done'=>$s['done'],'revive_offer'=>$s['revive_offer'],'reason'=>$s['reason'],'last_input_seq'=>(int)($s['last_input_seq']??0)];}
 private function advance(array &$s,int $judgeMs): void {
  if($s['done']||$s['revive_offer'])return;
  foreach($s['notes'] as $i=>$note){
   if(isset($s['resolved'][$i])||$note['ms']+150>=$judgeMs)continue;
   $s['resolved'][$i]='miss';$s['misses']++;$s['wrong']++;$s['lane_misses'][$note['lane']]++;$s['miss_chain']++;$s['streak']=0;
   if($s['miss_chain']>=4){$s['revive_offer']=!$s['revived'];$s['done']=true;$s['reason']='Four missed notes in a row.';return;}
  }
  if(count($s['resolved'])===80||$s['elapsed_ms']>=$s['deadline_ms']){$s['done']=true;$s['reason']='Song complete.';}
 }
 /** Delayed mobile input is judged at its captured time, within a bounded transport window. */
 private function eventTime(array $s,array $input,int $elapsedMs): int {
  $ms=DB::integer($input['ms']??$elapsedMs,0,600000);
  if($ms>$elapsedMs+1000||$ms<max(0,$elapsedMs-15000))throw new \DomainException('Connection delayed this input too long. Reconnect before continuing.');
  if($ms<(int)($s['last_input_ms']??0))throw new \DomainException('Game inputs must stay in time order.');
  return $ms;
 }
 public function action(array $s,array $input,int $elapsedMs,array $run): array {
  if(isset($input['events'])){
   if(!is_array($input['events'])||!$input['events']||count($input['events'])>64)throw new \DomainException('Send a bounded note batch.');
   $feedback=[];
   foreach($input['events'] as $event){
    if(!is_array($event))throw new \DomainException('Invalid note input.');
    $seq=DB::integer($event['seq']??null,1,100000);
    if($seq<=(int)($s['last_input_seq']??0))continue;
    $out=$this->tap($s,$event,$elapsedMs);$s=$out['state'];$s['last_input_seq']=$seq;$feedback=$out['feedback'];
   }
   return ['state'=>$s,'feedback'=>$feedback];
  }
  if(!empty($input['tick'])){
   if($s['done'])return ['state'=>$s,'feedback'=>['hit'=>$s['reason']]];
   $ms=$this->eventTime($s,$input,$elapsedMs);$s['last_input_ms']=$ms;$s['elapsed_ms']=$ms;
   $this->advance($s,$ms-$s['calibration_ms']);
   return ['state'=>$s,'feedback'=>['hit'=>$s['done']?$s['reason']:'']];
  }
  return $this->tap($s,$input,$elapsedMs);
 }
 private function tap(array $s,array $input,int $elapsedMs): array {
  if($s['done'])return ['state'=>$s,'feedback'=>['hit'=>$s['reason']]];
  $lane=DB::integer($input['lane']??null,0,3);$ms=$this->eventTime($s,$input,$elapsedMs);
  $s['last_input_ms']=$ms;$s['elapsed_ms']=$ms;
  $judge=$ms-$s['calibration_ms'];$this->advance($s,$judge);
  if($s['done'])return ['state'=>$s,'feedback'=>['hit'=>$s['reason']]];
  if($ms-$s['last_taps'][$lane]<40)return ['state'=>$s,'feedback'=>['hit'=>'Duplicate tap ignored']];
  $s['last_taps'][$lane]=$ms;$best=-1;$distance=151;$attempt=-1;$attemptDistance=251;
  foreach($s['notes'] as $i=>$note){
   if(isset($s['resolved'][$i]))continue;$d=abs($note['ms']-$judge);
   if($d<$attemptDistance){$attempt=$i;$attemptDistance=$d;}
   if($note['lane']===$lane&&$d<$distance){$best=$i;$distance=$d;}
  }
  if($attempt>=0)$s['attempted'][$attempt]=$s['notes'][$attempt]['ms'];
  if($best>=0){
   $perfect=$distance<=60;$s['resolved'][$best]=$perfect?'perfect':'good';$s['used'][]=$best;$s['attempted'][$best]=$s['notes'][$best]['ms'];$s['correct']++;$s[$perfect?'perfect':'good']++;$s['lane_hits'][$lane]++;
   $s['streak']++;$s['best_streak']=max($s['best_streak'],$s['streak']);$s['miss_chain']=0;
   $factor=100+10*min(5,intdiv($s['streak']-1,10));$points=intdiv(($perfect?120:70)*$factor,100);$s['score']+=$points;$feedback=['hit'=>($perfect?'Perfect':'Good').' +'.$points,'score_delta'=>$points,'note'=>$best];
  }else{$s['off_taps']++;$s['score']=max(0,$s['score']-30);$s['streak']=0;$feedback=['hit'=>'Off-note · −30','score_delta'=>-30];}
  if(count($s['resolved'])===80){$s['done']=true;$s['reason']='Song complete.';}
  return ['state'=>$s,'feedback'=>$feedback];
 }
 public function exhausted(array $s): bool {return (bool)$s['done'];}
 public function score(array $s,int $actions): array {
  $attempts=array_values($s['attempted']);$buckets=[];foreach($attempts as $time)$buckets[intdiv($time,10000)]=true;
  $span=$attempts?max($attempts)-min($attempts):0;$valid=count($attempts)>=20&&count($buckets)>=3&&$span>=15000;$raw=(int)$s['score'];
  return $this->result($raw,(int)$s['perfect'],intdiv($raw*1000,12600),$valid,$s['correct']>=32,$s['correct']>=76&&$s['perfect']>=64&&!$s['boosted'],
   ['score'=>$raw,'unit'=>'Rhythm score','hits'=>$s['correct'],'perfect'=>$s['perfect'],'good'=>$s['good'],'misses'=>$s['misses'],'off_taps'=>$s['off_taps'],'best_combo'=>$s['best_streak'],'attempted_notes'=>count($attempts),'notes'=>80,'lane_hits'=>$s['lane_hits'],'lane_misses'=>$s['lane_misses'],'performance'=>array_map(fn($i)=>$s['resolved'][$i]??'unplayed',range(0,79)),'reason'=>$s['reason'],'revive_offer'=>$s['revive_offer'],'calibration_ms'=>$s['calibration_ms']]);
 }
 public function hint(array $s,int $elapsedMs): array {return ['text'=>'Use D F J K. Perfect timing is within 60ms; four missed notes in a row end the song.'];}
 public function tool(array $s,string $tool,int $elapsedMs): array {
  if($tool==='slow'){
   if($s['done'])throw new \DomainException('Continue the song before slowing notes.');
   foreach($s['notes'] as $i=>&$note)if(!isset($s['resolved'][$i])&&$note['ms']>$elapsedMs){$delta=$note['ms']-$elapsedMs;$note['ms']=$elapsedMs+($delta<=6800?intdiv($delta*100,85):$delta+1200);}unset($note);
   $s['deadline_ms']+=1200;$s['slow_until_ms']=$elapsedMs+8000;$text='Future notes play at 85% speed for eight active seconds.';
  }elseif($tool==='revive'){
   if(!$s['revive_offer']||$s['revived'])throw new \DomainException('There is no song continuation available.');
   $next=null;foreach($s['notes'] as $i=>$note)if(!isset($s['resolved'][$i])){$next=$note['ms'];break;}
   if($next===null)throw new \DomainException('There are no notes left to continue.');
   $shift=max(0,$elapsedMs+700-$next);foreach($s['notes'] as $i=>&$note)if(!isset($s['resolved'][$i]))$note['ms']+=$shift;unset($note);
   $s['deadline_ms']+=$shift;$s['miss_chain']=0;$s['revive_offer']=false;$s['revived']=true;$s['done']=false;$s['reason']='';$text='Song continued. Previous misses and penalties remain.';
  }else throw new \DomainException('Unknown rhythm tool.');
  $s['boosted']=true;$s['elapsed_ms']=$elapsedMs;return ['state'=>$s,'feedback'=>['hit'=>$text]];
 }
}
