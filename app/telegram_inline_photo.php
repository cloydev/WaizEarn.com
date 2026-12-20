<?php
declare(strict_types=1);
// Telegram inline photo results require a publicly fetchable JPEG. Only
// dashboard-uploaded bot cards and announcements may be converted here — and
// (2026-11-26) Promoters managers' invite card images, shared via @waizearn_bot.
$relative=(string)($_GET['path']??'');
if(!preg_match('~^uploads/(?:start-cards|announcements|pm-invite)/[A-Za-z0-9._-]+\.(?:jpe?g|png|webp)$~i',$relative)){http_response_code(404);exit;}
$root=realpath(dirname(__DIR__));
$file=realpath(dirname(__DIR__).'/'.$relative);
if($root===false||$file===false||!str_starts_with($file,$root.DIRECTORY_SEPARATOR.'uploads'.DIRECTORY_SEPARATOR)||!is_file($file)){http_response_code(404);exit;}
if(!function_exists('imagecreatefromstring')){http_response_code(503);exit;}
$info=@getimagesize($file);
if(!$info||!in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP],true)||($info[0]*$info[1])>20000000){http_response_code(404);exit;}
$source=@file_get_contents($file);
$image=$source!==false?@imagecreatefromstring($source):false;
if(!$image){http_response_code(404);exit;}
$width=imagesx($image);$height=imagesy($image);
if(max($width,$height)>1600){
    $ratio=1600/max($width,$height);$scaled=imagescale($image,max(1,(int)round($width*$ratio)),max(1,(int)round($height*$ratio)));
    if($scaled){imagedestroy($image);$image=$scaled;}
}
header('Content-Type: image/jpeg');
header('Cache-Control: public, max-age=86400');
imageinterlace($image,true);
imagejpeg($image,null,75);
imagedestroy($image);
