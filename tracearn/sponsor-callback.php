<?php
declare(strict_types=1);
use Tracearn\{DB,Sponsor};
require_once __DIR__.'/bootstrap.php';
DB::usePlayers();
header('Cache-Control: no-store');
if(!DB::hosted()||($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(403);exit;}
try{if(Sponsor::callback($_GET)){echo 'OK';}else http_response_code(403);}
catch(Throwable $e){http_response_code(503);}
