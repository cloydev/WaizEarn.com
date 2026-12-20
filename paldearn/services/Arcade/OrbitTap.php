<?php
declare(strict_types=1);
namespace PaldEarn\Arcade;
use PaldEarn\DB;
use PaldEarn\Games\Game;

/** V2 radial timing; angles are integer millidegrees, including reverse wraparound. */
final class OrbitTap extends Game {
 /** Misses that end a round. 2026-10-23: five (was three), with wider and slower gates — most rounds ended before
  *  the 1,000-point chest. Thirty-six gates and the scoring are unchanged. */
 public const LIVES=5;
 public function initial(array $rules,bool $assisted): array {
  return $this->next(['rules'=>$rules,'score'=>0,'correct'=>0,'wrong'=>0,'attempts'=>0,'perfect'=>0,'good'=>0,'chain'=>0,'best_chain'=>0,'index'=>0,'review'=>[],'assisted'=>$assisted,'done'=>false,'effect'=>null,'effect_left'=>0,'base_direction'=>random_int(0,1)?1:-1],1500); // 1.5 s lead-in before the first gate
 }
 private function next(array $s,int $start): array {
  $stage=min(2,intdiv($s['index'],12));$effect=$s['effect_left']>0?$s['effect']:null;if($effect)$s['effect_left']--;else $s['effect']=null;
  $speed=[105000,125000,145000][$stage];$width=[56000,48000,40000][$stage];$duration=1208; // 36 gates after a 1.5 s lead-in fit the 45 s round
  if($effect==='slow'){$speed=intdiv($speed*3,4);$duration=(int)ceil($duration/.75);}if($effect==='wider')$width=intdiv($width*13,10);
  $direction=$s['base_direction']*($stage%2?-1:1);$angle=random_int(0,359999);$cross=random_int(350,min(1000,$duration-100));
  $s['gate']=['index'=>$s['index'],'start_ms'=>$start,'deadline_ms'=>$start+$duration,'epoch_ms'=>$start,'angle'=>$angle,'speed'=>$speed,'direction'=>$direction,'width'=>$width,'target'=>self::wrap($angle+(int)floor($cross*$speed*$direction/1000)),'effect'=>$effect,'preview_reverse'=>in_array($s['index'],[11,23],true)];return $s;
 }
 public static function wrap(int $angle): int {return (($angle%360000)+360000)%360000;}
 public static function motion(array $g,int $ms): int {return self::wrap($g['angle']+(int)floor(max(0,$ms-$g['epoch_ms'])*$g['speed']*$g['direction']/1000));}
 public static function distance(int $a,int $b): int {$d=abs(self::wrap($a)-self::wrap($b));return min($d,360000-$d);}
 public function publicState(array $s): array {return ['v2'=>true,'done'=>$this->exhausted($s),'reason'=>$s['reason']??null,'index'=>$s['index'],'score'=>$s['score'],'perfect'=>$s['perfect'],'good'=>$s['good'],'misses'=>$s['wrong'],'lives'=>self::LIVES,'chain'=>$s['chain'],'best_chain'=>$s['best_chain'],'hits'=>$s['correct'],'gate'=>$s['gate'],'effect_left'=>$s['effect_left'],'outcomes'=>array_column($s['review'],'outcome')];}
 public function action(array $s,array $input,int $elapsedMs,array $run): array {
  if($this->exhausted($s))return ['state'=>$s,'feedback'=>['hit'=>'Orbit complete']];
  $g=$s['gate'];$tick=!empty($input['tick']);$ms=isset($input['ms'])?DB::integer($input['ms'],0,90000):$elapsedMs;
  if(abs($elapsedMs-$ms)>200)throw new \DomainException('That timing input is too old.');
  if($ms<$g['start_ms'])throw new \DomainException('Wait for the next gate.');
  if(!$tick&&isset($input['index'])&&(int)$input['index']!==$s['index'])throw new \DomainException('This gate was already attempted.');
  if($tick&&$ms<$g['deadline_ms'])return ['state'=>$s,'feedback'=>[]];
  if(!$tick)$s['attempts']++;
  $distance=self::distance(self::motion($g,$ms),$g['target']);$timeout=$ms>=$g['deadline_ms'];
  $perfect=!$timeout&&!$tick&&$distance<=intdiv($g['width']*15,100);$hit=!$timeout&&!$tick&&$distance<=intdiv($g['width'],2);$points=0;
  if($hit){$points=($perfect?200:100)+25*min($s['chain'],4);$s['score']+=$points;$s['correct']++;$s[$perfect?'perfect':'good']++;$s['chain']++;$s['best_chain']=max($s['best_chain'],$s['chain']);}
  else{$s['wrong']++;$s['chain']=0;}
  $outcome=$hit?($perfect?'perfect':'good'):($timeout?'timeout':'miss');$s['review'][]=['outcome'=>$outcome,'points'=>$points,'distance'=>$distance];$s['index']++;
  if($s['wrong']>=self::LIVES||$s['index']>=36||$elapsedMs>=45000){$s['done']=true;$s['reason']=$s['wrong']>=self::LIVES?'Five missed gates':'All gates complete';}
  else $s=$this->next($s,max($g['deadline_ms'],$elapsedMs+100));
  return ['state'=>$s,'feedback'=>['hit'=>$hit?($perfect?'Perfect +':'Good +').$points:($timeout?'Gate expired':'Miss · watch the next arc')]];
 }
 public function exhausted(array $s): bool {return !empty($s['done']);}
 public function score(array $s,int $actions): array {return $this->result($s['score'],$s['perfect'],intdiv($s['score']*1000,10550),$s['attempts']>=10,$s['correct']>=12,!$s['assisted']&&$s['correct']>=32&&$s['perfect']>=24,['score'=>$s['score'],'hits'=>$s['correct'],'perfect'=>$s['perfect'],'good'=>$s['good'],'misses'=>$s['wrong'],'best_chain'=>$s['best_chain'],'attempts'=>$s['attempts'],'outcomes'=>$s['review']]);}
 public function hint(array $s,int $elapsedMs): array {
  if($this->exhausted($s))return [];$best=$elapsedMs;$distance=PHP_INT_MAX;for($ms=max($elapsedMs,$s['gate']['start_ms']);$ms<$s['gate']['deadline_ms'];$ms+=3){$d=self::distance(self::motion($s['gate'],$ms),$s['gate']['target']);if($d<$distance){$best=$ms;$distance=$d;}}
  return ['cue_after_ms'=>max(0,$best-$elapsedMs),'text'=>'Catch the center of the short target arc.'];
 }
 public function tool(array $s,string $tool,int $elapsedMs): array {
  if($this->exhausted($s))throw new \DomainException('This orbit run has ended.');
  if($s['gate']['effect']!==null||$s['effect_left']>0)throw new \DomainException('Wait until the active five-gate tool has finished. Tools cannot overlap.');
  if($tool==='wider'){$s['gate']['width']=intdiv($s['gate']['width']*13,10);$text='The current and next four target arcs are 30% wider.';}
  elseif($tool==='slow'){$s['gate']['angle']=self::motion($s['gate'],$elapsedMs);$s['gate']['epoch_ms']=$elapsedMs;$s['gate']['speed']=intdiv($s['gate']['speed']*3,4);$s['gate']['deadline_ms']=$elapsedMs+(int)ceil(max(0,$s['gate']['deadline_ms']-$elapsedMs)/.75);$text='The current and next four gates run at 75% speed.';}
  else throw new \DomainException('Unknown orbit tool.');
  $s['effect']=$tool;$s['effect_left']=4;$s['gate']['effect']=$tool;$s['assisted']=true;return ['state'=>$s,'feedback'=>['hit'=>$text]];
 }
}
