<?php
declare(strict_types=1);
if(!defined('PALDEARN_ROOT')) define('PALDEARN_ROOT',__DIR__);
$GLOBALS['pald_config']??=require __DIR__.'/config/app.php';
/**
 * Where a PaldEarn\ class lives (services/…). Two classes keep their names but live in neutral files: on 2026-10-20 the
 * live server lost services/AdService.php while every other file arrived (browser ad blockers and host malware scanners
 * both act on files named like ads), and the whole app stopped opening — "Class PaldEarn\AdService not found".
 */
function peClassFile(string $class): string {
 static $map=['AdService'=>'Earn/VideoRewards','ArcadeAdService'=>'Earn/ArcadeVideoRewards'];
 $rel=substr($class,9);return __DIR__.'/services/'.str_replace('\\','/',$map[$rel]??$rel).'.php';
}
spl_autoload_register(static function(string $class): void {
 if(!str_starts_with($class,'PaldEarn\\'))return;
 $path=peClassFile($class);if(is_file($path)){require_once $path;return;}
 // Linux is case-sensitive: a file whose name differs only in letter case (an upload from Windows) still loads.
 static $lower=null;if($lower===null){$lower=[];foreach(array_merge(glob(__DIR__.'/services/*.php')?:[],glob(__DIR__.'/services/*/*.php')?:[]) as $f)$lower[strtolower($f)]=$f;}
 if(isset($lower[strtolower($path)]))require_once $lower[strtolower($path)];
});
require_once __DIR__.'/functions.php';
