<?php
declare(strict_types=1);
namespace PaldEarn\Arcade;
use PaldEarn\DB;
use PaldEarn\Games\Game;

/** Fixed-point block overlap, permanent crop and deterministic motion schedule. */
final class StackSnap extends Game {
 public function initial(array $rules,bool $assisted): array {
  return $this->next(['rules'=>$rules,'score'=>0,'correct'=>0,'wrong'=>0,'attempts'=>0,'perfect'=>0,'streak'=>0,'chest_chain'=>0,'chest'=>false,'index'=>0,'height'=>0,'best_height'=>0,'x'=>1600,'width'=>6800,'overlaps'=>[],'tower'=>[],'best_tower'=>[],'review'=>[],'assisted'=>$assisted,'done'=>false,'slow_left'=>0],1500); // 1.5 s lead-in before the first block
 }
 private function next(array $s,int $start): array {
  $span=10000-$s['width'];$slow=$s['slow_left']>0;if($slow)$s['slow_left']--;
  $s['gate']=['index'=>$s['index'],'start_ms'=>$start,'deadline_ms'=>$start+(int)round((48500/30)/($slow?.7:1)),'epoch_ms'=>$start,'phase'=>random_int(0,max(1,$span*2)),'speed'=>(int)round((4600+$s['index']*150)*($slow?.7:1)),'direction'=>random_int(0,1)?1:-1,'width'=>$s['width'],'slow'=>$slow];$period=max(1,$span*2);$cross=random_int(300,min(1200,$s['gate']['deadline_ms']-$start-100));$targetPhase=random_int(0,1)?$s['x']:$period-$s['x'];$phase=$targetPhase-(int)floor($cross*$s['gate']['speed']*$s['gate']['direction']/1000);$s['gate']['phase']=(($phase%$period)+$period)%$period;return $s;
 }
 public static function motion(array $g,int $ms): int {
  $span=10000-(int)$g['width'];if($span<=0)return 0;
  $phase=(int)$g['phase']+(int)floor(max(0,$ms-$g['epoch_ms'])*$g['speed']*$g['direction']/1000);$period=$span*2;$v=(($phase%$period)+$period)%$period;return $v<=$span?$v:$period-$v;
 }
 public function publicState(array $s): array {return ['v2'=>true,'done'=>$this->exhausted($s),'reason'=>$s['reason']??null,'score'=>$s['score'],'index'=>$s['index'],'height'=>$s['height'],'best_height'=>$s['best_height'],'x'=>$s['x'],'width'=>$s['width'],'lives'=>3-$s['wrong'],'perfect'=>$s['perfect'],'chest_chain'=>$s['chest_chain'],'chest'=>$s['chest'],'tower'=>array_slice($s['tower'],-9),'gate'=>$s['gate'],'last'=>$s['last']??null];}
 public function action(array $s,array $input,int $elapsedMs,array $run): array {
  if($this->exhausted($s))return ['state'=>$s,'feedback'=>['hit'=>'Tower run complete']];
  $g=$s['gate'];$tick=!empty($input['tick']);$ms=isset($input['ms'])?DB::integer($input['ms'],0,90000):$elapsedMs;
  if(abs($ms-$elapsedMs)>200)throw new \DomainException('This block input is too old.');
  if($ms<$g['start_ms'])throw new \DomainException('The next block has not entered yet.');
  if(!$tick&&isset($input['index'])&&(int)$input['index']!==$s['index'])throw new \DomainException('This block was already dropped.');
  if($tick&&$ms<$g['deadline_ms'])return ['state'=>$s,'feedback'=>[]];
  $timeout=$ms>=$g['deadline_ms'];if(!$tick)$s['attempts']++;
  $moving=self::motion($g,$ms);$supportX=$s['x'];$supportW=$s['width'];$movingW=$g['width'];
  $left=max($moving,$supportX);$right=min($moving+$movingW,$supportX+$supportW);$overlap=$timeout?0:max(0,$right-$left);$fraction=$movingW?intdiv($overlap*10000,$movingW):0;
  $perfect=$fraction>=9800;if($perfect){$fraction=10000;$overlap=$movingW;$left=$supportX;}
  $collapse=$overlap===0||$overlap<1088;$points=0;
  if($collapse){$s['wrong']++;$s['height']=0;$s['tower']=[];$s['x']=1600;$s['width']=6800;$s['streak']=0;$s['chest_chain']=0;}
  else{$points=intdiv(200*$fraction,10000)+($perfect?120+25*min($s['streak'],4):0);$s['score']+=$points;$s['correct']++;$s['height']++;$s['perfect']+=$perfect?1:0;$s['streak']=$perfect?$s['streak']+1:0;$s['x']=$left;$s['width']=$overlap;$s['overlaps'][]=$fraction;$s['chest_chain']=$fraction>=6000?$s['chest_chain']+1:0;$s['chest']=$s['chest']||$s['chest_chain']>=6;$s['tower'][]=['x'=>$left,'width'=>$overlap];if($s['height']>$s['best_height']){$s['best_height']=$s['height'];$s['best_tower']=$s['tower'];}}
  $s['last']=['outcome'=>$collapse?'collapse':($perfect?'perfect':'placed'),'overlap'=>$fraction,'points'=>$points,'moving_x'=>$moving,'moving_width'=>$movingW,'x'=>$left,'width'=>$overlap];$s['review'][]=$s['last'];$s['index']++;
  if($s['wrong']>=3||$s['index']>=30||$elapsedMs>=50000){$s['done']=true;$s['reason']=$s['wrong']>=3?'Three towers fell':'Stack complete';}
  else $s=$this->next($s,max($g['deadline_ms'],$elapsedMs+140));
  return ['state'=>$s,'feedback'=>['hit'=>$collapse?($timeout?'Block missed · tower fell':'Tower fell'):($perfect?'Perfect +'.$points:round($fraction/100).'% overlap +'.$points)]];
 }
 public function exhausted(array $s): bool {return !empty($s['done']);}
 public function score(array $s,int $actions): array {
  $average=$s['overlaps']?intdiv(array_sum($s['overlaps']),count($s['overlaps'])):0;
  return $this->result($s['score'],$s['best_height']*100+$s['perfect'],intdiv($s['score']*1000,12350),$s['attempts']>=8,$s['chest'],!$s['assisted']&&$s['correct']>=25&&$average>=9000&&$s['wrong']===0,['score'=>$s['score'],'placed'=>$s['attempts'],'landed'=>$s['correct'],'perfect'=>$s['perfect'],'average_overlap'=>round($average/100,1),'best_height'=>$s['best_height'],'collapses'=>$s['wrong'],'best_tower'=>$s['best_tower'],'outcomes'=>$s['review']]);
 }
 public function hint(array $s,int $elapsedMs): array {
  if($this->exhausted($s))return [];$best=$elapsedMs;$distance=PHP_INT_MAX;for($ms=max($elapsedMs,$s['gate']['start_ms']);$ms<$s['gate']['deadline_ms'];$ms+=5){$d=abs(self::motion($s['gate'],$ms)-$s['x']);if($d<$distance){$best=$ms;$distance=$d;}}
  return ['cue_after_ms'=>max(0,$best-$elapsedMs),'text'=>'Drop when the moving block aligns with the support.'];
 }
 public function tool(array $s,string $tool,int $elapsedMs): array {
  if($this->exhausted($s))throw new \DomainException('This tower run has ended.');
  if($tool==='width'){$old=$s['gate'];$s['width']=6800;$s['x']=max(0,min(3200,$s['x']));$s['gate']['phase']=min(3200,self::motion($old,$elapsedMs));$s['gate']['epoch_ms']=$elapsedMs;$s['gate']['width']=6800;$text='Support restored to its original width. Earlier scores are unchanged.';}
  elseif($tool==='slow'){$g=$s['gate'];$s['gate']['phase']=$g['phase']+(int)floor(max(0,$elapsedMs-$g['epoch_ms'])*$g['speed']*$g['direction']/1000);$s['gate']['epoch_ms']=$elapsedMs;$s['gate']['speed']=(int)round($g['speed']*.7);$s['gate']['deadline_ms']=$elapsedMs+(int)ceil(max(0,$g['deadline_ms']-$elapsedMs)/.7);$s['gate']['slow']=true;$s['slow_left']=2;$text='This block and the next two move at 70% speed.';}
  else throw new \DomainException('Unknown stacking tool.');
  $s['assisted']=true;return ['state'=>$s,'feedback'=>['hit'=>$text]];
 }
}
