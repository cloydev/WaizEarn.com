<?php
declare(strict_types=1);
namespace PaldEarn;

/**
 * Dashboard-only bot operations for @paldearn_bot that talk to Telegram or the file system. They run outside the
 * admin transaction (a network call must never hold database locks) and are audited. Destinations are the shared
 * registry's verified chats for the 'paldearn' bot (dashboard › Announcements uses the same list).
 */
final class BotAdmin {
 private static function shared(): void {
  $root=dirname(__DIR__,2);require_once $root.'/shared/app-paths.php';require_once waizAppPath('learnify').'/protected/config.local.php';require_once waizAppPath('learnify').'/bot_functions.php';
 }
 /** Verified groups/channels where @paldearn_bot is an administrator. */
 public static function destinations(): array {
  self::shared();$out=[];
  foreach((array)getBotBroadcastChats('paldearn') as $d)$out[]=['id'=>(string)$d['chat_id'],'title'=>(string)($d['title']??$d['username']??$d['chat_id']),'type'=>(string)($d['chat_type']??$d['type']??''),'username'=>(string)($d['username']??''),'active'=>!empty($d['active']),'can_post'=>!empty($d['can_post']),'members'=>(int)($d['member_count']??0)];
  return ['destinations'=>$out,'bot'=>BotService::username()];
 }
 /** Verify a channel/group by @username or numeric id (the bot must already be an administrator there). */
 public static function addDestination(string $chat,string $actor): array {
  self::shared();require_once dirname(__DIR__,2).'/dashboard/services/AnnouncementManagementService.php';
  $r=\AnnouncementManagementService::addDestination(trim($chat),'paldearn');ProductService::audit($actor,'bot_destination',$r['message']??'checked',['chat'=>$chat]);
  return $r+self::destinations();
 }
 /** Store an image for a template: JPEG/PNG/WebP up to 5 MB, saved as JPEG/PNG under uploads/bot/ (Telegram-safe). */
 public static function upload(string $dataUrl,string $actor): array {
  if(!preg_match('~^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=\r\n]+)$~',$dataUrl,$m))throw new \DomainException('Choose a JPEG, PNG or WebP image.');
  $bin=base64_decode($m[2],true);if($bin===false||strlen($bin)<100||strlen($bin)>5*1024*1024)throw new \DomainException('Images must be smaller than 5 MB.');
  $info=@getimagesizefromstring($bin);if(!$info||$info[0]<200||$info[1]<100||$info[0]>6000||$info[1]>6000)throw new \DomainException('Use an image at least 200 × 100 pixels.');
  $ext=$m[1]==='png'?'png':'jpg';
  if($m[1]==='webp'){if(!function_exists('imagecreatefromstring'))throw new \DomainException('This server cannot convert WebP. Upload a JPEG or PNG.');$img=imagecreatefromstring($bin);ob_start();imagejpeg($img,null,88);$bin=(string)ob_get_clean();imagedestroy($img);$ext='jpg';}
  $dir=PALDEARN_ROOT.'/uploads/bot';if(!is_dir($dir)&&!mkdir($dir,0755,true)&&!is_dir($dir))throw new \DomainException('The upload folder could not be created.');
  if(!is_file($dir.'/index.html'))@file_put_contents($dir.'/index.html','');
  $name=sha1($bin).'.'.$ext;file_put_contents($dir.'/'.$name,$bin);ProductService::audit($actor,'bot_upload','Template image',['file'=>$name]);
  return ['path'=>'uploads/bot/'.$name];
 }
 /** Send one template (as currently edited) to a Telegram user or a chosen destination. Explicit operator action only. */
 public static function test(string $event,array $template,string $chat,array $sample,string $actor): array {
  if(!isset(BotService::EVENTS[$event]))throw new \DomainException('Choose an update.');if(!preg_match('/^-?\d{5,20}$/D',trim($chat)))throw new \DomainException('Enter a numeric Telegram user or chat ID.');
  $p=BotService::render($event,$sample,null,['text'=>(string)($template['text']??''),'image'=>(string)($template['image']??''),'buttons'=>(array)($template['buttons']??[])]);if(!$p||trim(strip_tags($p['text']))==='')throw new \DomainException('Write the message first.');
  $p['text']='🧪 <i>Test</i>'."\n\n".$p['text'];$r=BotService::deliver((int)trim($chat),$p);
  ProductService::audit($actor,'bot_test',$event,['chat'=>$chat,'ok'=>$r['ok']]);
  if(!$r['ok'])throw new \DomainException('Telegram said: '.$r['error']);return ['sent'=>true];
 }
 public static function flush(string $actor): array {$r=BotService::flush(40,true);ProductService::audit($actor,'bot_flush','Process queue',$r);return $r;}
 /** The Saturday picture of the raffle box (template image "auto:raffle", 2026-11-29), drawn now to check it in the editor. */
 public static function rafflePicture(string $actor): array {
  require_once dirname(__DIR__,2).'/shared/rank-images.php';
  $engine=\wzriEngine();if(!$engine['ok'])throw new \DomainException($engine['why']);
  $path=BotService::rafflePicture(true);if($path==='')throw new \DomainException('The raffle picture could not be made — see Audit › Recent server errors.');
  ProductService::audit($actor,'bot_raffle_picture','Raffle box picture made',['file'=>basename($path)]);
  return ['path'=>$path];
 }
 /** The real ranking picture of one app for the editor (2026-11-29, "live images should actual ranking page image"):
  *  the newest one when it is under 10 minutes old, otherwise drawn now. A send draws its own when it goes out. */
 public static function livePicture(string $app,string $actor): array {
  require_once dirname(__DIR__,2).'/shared/live-media.php';require_once dirname(__DIR__,2).'/shared/rank-images.php';
  if(!isset(\WAIZ_LIVE_RANKS[$app]))throw new \DomainException('Choose Pald Earn, Learnify or Hearnify.');
  $rel=\waizLiveMediaPath('live:rank:'.$app,600);
  if($rel===null){$engine=\wzriEngine();throw new \DomainException($engine['ok']?\WAIZ_LIVE_RANKS[$app].': the picture could not be made right now — see Audit › Recent server errors.':$engine['why']);}
  return ['path'=>$rel,'at'=>(int)@filemtime(dirname(__DIR__,2).'/'.$rel)];
 }
}
