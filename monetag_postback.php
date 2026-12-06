<?php
declare(strict_types=1);
require_once __DIR__.'/functions.php';
header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store');
$app=preg_replace('/[^a-z]/','',strtolower((string)($_GET['app']??'')));
if(!in_array($app,['learnify','hearnify','paldearn','tracearn'],true)){http_response_code(200);exit('ok');}
try{$db=getDB();$db->exec("CREATE TABLE IF NOT EXISTS waiz_monetag_events(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,app VARCHAR(24) NOT NULL,ymid VARCHAR(160) NOT NULL,telegram_id VARCHAR(32) NULL,zone_id VARCHAR(32) NULL,event_type VARCHAR(24) NULL,reward_event_type VARCHAR(24) NULL,estimated_price DECIMAL(16,8) NOT NULL DEFAULT 0,request_var VARCHAR(120) NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY uq_wme(app,ymid,event_type,reward_event_type),KEY idx_wme_app_day(app,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");$db->prepare('INSERT IGNORE INTO waiz_monetag_events(app,ymid,telegram_id,zone_id,event_type,reward_event_type,estimated_price,request_var) VALUES(?,?,?,?,?,?,?,?)')->execute([$app,mb_substr((string)($_GET['ymid']??''),0,160),mb_substr((string)($_GET['telegram_id']??''),0,32),mb_substr((string)($_GET['zone_id']??''),0,32),mb_substr((string)($_GET['event_type']??''),0,24),mb_substr((string)($_GET['reward_event_type']??''),0,24),max(0,(float)($_GET['estimated_price']??0)),mb_substr((string)($_GET['request_var']??''),0,120)]);}catch(Throwable $e){error_log('Shared Monetag postback: '.$e->getMessage());}
echo 'ok';
