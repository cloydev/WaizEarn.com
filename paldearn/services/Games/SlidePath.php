<?php
declare(strict_types=1);
namespace PaldEarn\Games;
use PaldEarn\DB;

final class SlidePath extends Game {
 /** A scrambled board whose top row is not yet 1..size, plus the inverse move list that solves it. */
 public static function puzzle(int $size=4,int $scramble=10): array {
  $cells=$size*$size;
  $tiles=range(1,$cells-1);
  $blank=2*$size-1;
  array_splice($tiles,$blank,0,[0]);
  $last=-1;$inverse=[];
  for($i=0;$i<$scramble;$i++){
   $choices=[];
   foreach([-$size,$size,-1,1] as $d){$j=$blank+$d;if($j>=0&&$j<$cells&&($d===$size||$d===-$size||intdiv($blank,$size)===intdiv($j,$size))&&$j!==$last)$choices[]=$j;}
   $j=$choices[random_int(0,count($choices)-1)];
   $inverse[]=$blank;$tiles[$blank]=$tiles[$j];$tiles[$j]=0;$last=$blank;$blank=$j;
  }
  if(array_slice($tiles,0,$size)===range(1,$size))return self::puzzle($size,$scramble);
  return ['tiles'=>$tiles,'inverse'=>array_reverse($inverse)];
 }

 public function initial(array $rules,bool $assisted): array {
  return self::puzzle((int)$rules['size'],(int)$rules['scramble_moves'])+['solved'=>0,'moves'=>0,'puzzle_moves'=>0,'reference'=>(int)$rules['par_moves']];
 }

 public function publicState(array $s): array {return ['tiles'=>$s['tiles'],'solved'=>$s['solved']??0];}

 public function action(array $s,array $input,int $elapsedMs,array $run): array {
  $R=$this->r($s);$size=(int)$R['size'];$feedback=[];
  $i=DB::integer($input['choice']??null,0,$size*$size-1);
  $blank=array_search(0,$s['tiles'],true);
  if(!(abs($i-$blank)===$size||(abs($i-$blank)===1&&intdiv($i,$size)===intdiv($blank,$size))))throw new \DomainException('Slide a tile beside the empty space.');
  if(($s['inverse'][0]??-1)===$i)array_shift($s['inverse']);else array_unshift($s['inverse'],$blank);
  $s['tiles'][$blank]=$s['tiles'][$i];$s['tiles'][$i]=0;
  $s['moves']++;$s['puzzle_moves']++;
  if(array_slice($s['tiles'],0,$size)===range(1,$size)){
   $bonus=max(0,(int)$R['bonus_max']-max(0,$s['puzzle_moves']-(int)$R['par_moves'])*(int)$R['bonus_step']);
   $s['solved']++;$s['correct']++;
   $s['score']+=(int)$R['solve_points']+$bonus;
   $s['secondary']+=$bonus;
   $s=array_replace($s,self::puzzle($size,(int)$R['scramble_moves']));
   $s['puzzle_moves']=0;
   $feedback=['hit'=>'Path connected'];
  }
  return ['state'=>$s,'feedback'=>$feedback];
 }

 /** Puzzles keep coming until the clock ends. */
 public function exhausted(array $s): bool {return false;}

 public function score(array $s,int $actions): array {
  $R=$this->r($s);$solved=(int)$s['solved'];
  return $this->result($solved,(int)$s['secondary'],min(1000,(int)$s['score']),$s['moves']>=$R['valid_moves']||$solved>=1,$solved>=$R['chest_solved'],
   $solved>=$R['mastery_solved']&&$s['moves']<=intdiv($solved*(int)$R['mastery_moves_x10'],10),
   ['solved'=>$solved,'moves'=>(int)$s['moves'],'bonus'=>(int)$s['secondary']]);
 }

 public function hint(array $s,int $elapsedMs): array {
  return ['choices'=>isset($s['inverse'][0])?[$s['inverse'][0]]:[],'text'=>'Slide this tile to follow the solution path.'];
 }
}
