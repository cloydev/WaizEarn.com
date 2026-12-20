<?php
declare(strict_types=1);
namespace PaldEarn\Games;

/**
 * One game's rules engine. Instances are stateless: every method receives the run state.
 * The engine (GameService) owns timing, caps, reservations and persistence; a Game only
 * builds, validates and scores its own board. All methods are pure w.r.t. the database
 * except PopQuiz::initial, which reads the approved question bank.
 */
abstract class Game {
 public const CLASSES=[
  'trace-trail'=>TraceTrail::class,
  'pop-quiz'=>PopQuiz::class,
  'piano-rush'=>PianoRush::class,
  'pair-peek'=>PairPeek::class,
  'hue-hunt'=>HueHunt::class,
  'stack-snap'=>StackSnap::class,
  'orbit-tap'=>OrbitTap::class,
  'slide-path'=>SlidePath::class,
 ];
 /** @var array<string,Game> */
 private static array $instances=[];

 public function __construct(public readonly string $key) {}

 public static function for(string $key,?int $version=null): Game {
  if($version===2){$class='PaldEarn\\Arcade\\'.substr(self::CLASSES[$key]??'',strlen(__NAMESPACE__)+1);if(!class_exists($class))throw new \DomainException('This arcade game is not available yet.');return new $class($key);}
  if(!isset(self::CLASSES[$key]))throw new \DomainException('Unknown game.');
  return self::$instances[$key]??=new (self::CLASSES[$key])($key);
 }

 /** @return list<string> */
 public static function keys(): array {return array_keys(self::CLASSES);}

 /** Current rules for a game: common + game block + version (flat; game keys override common). */
 public static function rules(string $key): array {
  $cfg=$GLOBALS['pald_config']['game_rules']??require dirname(__DIR__,2).'/config/games.php';
  return array_replace($cfg['common'],$cfg['games'][$key]??[],['version'=>(int)$cfg['version'],'game'=>$key]);
 }

 /** The run's frozen rules, or the current rules for runs started before rules were snapshotted. */
 public function r(array $s): array {return $s['rules']??self::rules($this->key);}

 /** Full private state for a new round (server seed, answers, board). */
 abstract public function initial(array $rules,bool $assisted): array;

 /** Only what the client may see. */
 abstract public function publicState(array $s): array;

 /**
  * Validate and apply one input. $run carries last_action_ms, actions and mode.
  * @return array{state:array,feedback:array}
  * @throws \DomainException for an invalid move
  */
 abstract public function action(array $s,array $input,int $elapsedMs,array $run): array;

 /** All content in this round is finished. */
 abstract public function exhausted(array $s): bool;

 /** @return array{metric:int,tiebreak:int,normalized:int,valid:bool,chest:bool,mastery:bool,summary:array} */
 abstract public function score(array $s,int $actions): array;

 /** Assisted-practice tool payload; [] when no hint applies right now. */
 abstract public function hint(array $s,int $elapsedMs): array;

 public function tool(array $s,string $tool,int $elapsedMs): array {throw new \DomainException('This tool is unavailable.');}

 /** Compact (<200 bytes) record of one action for the stored trace. */
 public function traceEntry(array $input,array $feedback): array {
  $entry=[];
  foreach(['choice'=>'c','lane'=>'l','index'=>'i','ms'=>'t'] as $field=>$short)if(isset($input[$field])&&is_scalar($input[$field]))$entry[$short]=(int)$input[$field];
  if(isset($feedback['correct']))$entry['ok']=$feedback['correct']?1:0;
  if(isset($feedback['hit']))$entry['h']=mb_substr((string)$feedback['hit'],0,24);
  return $entry;
 }

 /** Shared result builder; clamps the normalized score. */
 protected function result(int $metric,int $tiebreak,int $normalized,bool $valid,bool $chest,bool $mastery,array $summary): array {
  return ['metric'=>$metric,'tiebreak'=>$tiebreak,'normalized'=>max(0,min(1000,$normalized)),'valid'=>$valid,'chest'=>$chest,'mastery'=>$mastery,'summary'=>$summary];
 }
}
