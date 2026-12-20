<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__,2).'/shared/app-dbs.php';
$db=waizMainPdo();if(!$db)throw new RuntimeException('Waiz main database is unavailable.');
$s=$db->prepare("SELECT id,slug,name,bot_username,logo_url FROM wh_apps WHERE slug='paldearn'");$s->execute();$row=$s->fetch(PDO::FETCH_ASSOC);if(!$row)throw new RuntimeException('Existing Pald registry row was not found. Add the app in Waiz Mini App Hub first.');
echo json_encode(['database'=>$db->query('SELECT DATABASE()')->fetchColumn(),'before'=>$row,'apply'=>in_array('--apply',$argv,true)],JSON_UNESCAPED_SLASHES).PHP_EOL;
if(in_array('--apply',$argv,true)){$db->prepare("UPDATE wh_apps SET name='Pald Earn',tagline='A little play. A little progress.',logo_url='assets/img/apps/paldearn.svg',accent_hex='#8B8CF8',supported_languages='en,fil,id,th,ms' WHERE id=? AND slug='paldearn'")->execute([$row['id']]);echo "Updated the existing registry row; identity, visibility and legacy valuation unchanged.\n";}
