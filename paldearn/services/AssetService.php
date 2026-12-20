<?php
declare(strict_types=1);
namespace PaldEarn;
/**
 * Resolves config/assets.php against the files actually present in images/icons and images/games.
 * Output per key: src (relative path that exists, or null), file (the expected PNG name), present (own file found),
 * via (which file/fallback answered), fallback (SVG path or null). Never returns a path that does not exist.
 */
final class AssetService {
 private static ?array $cache=null;
 public static function config(): array {return require dirname(__DIR__).'/config/assets.php';}
 /** @return array<string,array{src:?string,file:string,present:bool,via:?string,fallback:?string,family:?string,generation:string}> */
 public static function manifest(): array {
  if(self::$cache!==null)return self::$cache;
  $c=self::config();$root=dirname(__DIR__);$found=[];
  // Per name: a .webp copy only while it is not older than the art it was made from; otherwise the configured order.
  foreach($c['folders'] as $folder){$by=[];foreach($c['extensions'] as $ext)foreach(glob($root.'/'.$folder.'/*.'.$ext)?:[] as $path)$by[basename($path,'.'.$ext)][$ext]=$path;
   foreach($by as $name=>$v){if(isset($found[$name]))continue;$pick=null;if(isset($v['webp'])){$pick=$v['webp'];$w=filemtime($pick);foreach($v as $e=>$p)if($e!=='webp'&&filemtime($p)>$w+1){$pick=null;break;}}if(!$pick)foreach($c['extensions'] as $e)if(isset($v[$e])&&$e!=='webp'){$pick=$v[$e];break;}$pick??=$v['webp']??null;if($pick)$found[$name]=$folder.'/'.basename($pick);}}
  $find=fn(string $name)=>$found[$name]??null;
  $nameFamily=[];foreach($c['families'] as $fam=>[$members])foreach($members as $m)$nameFamily[$m]??=$fam;
  $keys=[];
  foreach($c['files_v1'] as $n)$keys[$n]='v1';
  foreach($c['files_v2'] as $n)$keys[$n]='v2';
  foreach(array_keys($c['families']) as $f)$keys[$f]??='alias';
  $out=[];
  foreach($keys as $key=>$generation){
   $family=isset($c['families'][$key])?$key:($nameFamily[$key]??null);
   [$members,$fallback]=$family?$c['families'][$family]:[[],null];
   $chain=isset($c['families'][$key])?$members:array_values(array_unique(array_merge([$key],$members)));
   $src=null;$via=null;foreach($chain as $m){if($p=$find($m)){$src=$p;$via=$m;break;}}
   if(!$src&&$fallback&&is_file($root.'/'.$fallback)){$src=$fallback;$via='fallback';}
   $out[$key]=['src'=>$src,'file'=>$generation==='alias'?null:$key.'.png','present'=>$find($key)!==null,'via'=>$via,'fallback'=>$fallback,'family'=>$family,'generation'=>$generation];
  }
  ksort($out);
  return self::$cache=$out;
 }
 /** Compact client map: key => src|null. */
 public static function publicMap(): array {return array_map(fn($a)=>$a['src'],self::manifest());}
}
