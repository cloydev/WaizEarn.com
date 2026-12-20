<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
header('Content-Type: application/json');header('Cache-Control: no-store');
try{if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET')throw new RuntimeException('GET required',405);if(strlen($_SERVER['QUERY_STRING']??'')>4096)throw new DomainException('Request too large');\PaldEarn\Schema::ensure();echo json_encode(['ok'=>true,'data'=>\PaldEarn\AdService::callback($_GET)]);}catch(Throwable $e){http_response_code(in_array($e->getCode(),[403,405],true)?$e->getCode():400);echo '{"ok":false}';}
