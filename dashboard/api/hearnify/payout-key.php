<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/bootstrap.php'; require dirname(__DIR__,2).'/auth.php';

/**
 * Hearnify payout key (2026-10-22).
 *
 * Cash-out destinations are encrypted with HEARNIFY_ENCRYPTION_KEY, or with the
 * key this action creates ON THIS SERVER in protected/hearnify.payout-key.php
 * (refused over the web, never in the uploaded folder). The key is generated
 * here, written once, never shown, and never replaced — replacing it would make
 * every earlier request unreadable. Requests stored while no key existed (the
 * "plain:" form hfEncryptPayout() falls back to) are encrypted in the same step.
 */
if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST')hfJson(['success'=>false,'error'=>['code'=>'METHOD_NOT_ALLOWED','message'=>'POST required.']],405);
$input=hfInput();hfRequireCsrf($input);
if(!function_exists('isMainAdmin')||!isMainAdmin())hfJson(['success'=>false,'error'=>['code'=>'FORBIDDEN','message'=>'Only the admin can manage the payout key.']],403);
if(!function_exists('hfPayoutKeyMaterial')||!hfHasDatabase())hfJson(['success'=>false,'error'=>['code'=>'HEARNIFY_UNAVAILABLE','message'=>'Hearnify is not connected on this server.']],409);

$file=defined('HEARNIFY_PAYOUT_KEY_FILE')?(string)HEARNIFY_PAYOUT_KEY_FILE:dirname(__DIR__,3).'/protected/hearnify.payout-key.php';
$db=getHearnifyDB();
$plainRows=static function()use($db):array{
    $rows=[];
    foreach(['hf_redemptions','hf_cash_queue'] as $table){
        try{$st=$db->query("SELECT id,payout_encrypted FROM {$table} WHERE payout_encrypted LIKE 'plain:%'");foreach($st->fetchAll(PDO::FETCH_ASSOC) as $r)$rows[]=[$table,(int)$r['id'],(string)$r['payout_encrypted']];}
        catch(Throwable $e){/* a table this install does not have */}
    }
    return $rows;
};
$source=trim((string)getenv('HEARNIFY_ENCRYPTION_KEY'))!==''?'environment':(is_file($file)?'server':'none');

if(($input['action']??'status')==='status'){
    hfJson(['success'=>true,'data'=>['configured'=>hfPayoutKeyMaterial()!=='','source'=>$source,'unencrypted'=>count($plainRows())]]);
}
if(($input['action']??'')!=='create')hfJson(['success'=>false,'error'=>['code'=>'UNKNOWN_ACTION','message'=>'Unknown action.']],400);

try{
    $material=hfPayoutKeyMaterial();
    if($material===''){
        $dir=dirname($file);
        if(!is_dir($dir)&&!@mkdir($dir,0750,true)&&!is_dir($dir))throw new RuntimeException('The protected folder could not be created.');
        $material=bin2hex(random_bytes(32));
        // 'x' never overwrites: a key that already exists is kept, whoever wrote it.
        $h=@fopen($file,'x');
        if($h===false)throw new RuntimeException(is_file($file)?'A payout key already exists on this server.':'The key file could not be written.');
        fwrite($h,"<?php\n// Hearnify payout key — created by the dashboard on this server. Never share, edit or delete it:\n// without it, payout details saved with it can no longer be read.\nreturn '".$material."';\n");
        fclose($h);@chmod($file,0600);
        $source='server';
    }
    // Encrypt what was stored while no key existed, with exactly the format hfEncryptPayout() writes.
    $key=hash('sha256',$material,true);$done=0;
    foreach($plainRows() as [$table,$id,$stored]){
        $plain=base64_decode(substr($stored,6),true);if($plain===false)continue;
        $iv=random_bytes(12);$tag='';$cipher=openssl_encrypt($plain,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag,'hearnify-payout-v1');
        if($cipher===false)continue;
        $u=$db->prepare("UPDATE {$table} SET payout_encrypted=? WHERE id=? AND payout_encrypted=?");
        $u->execute([base64_encode($iv.$tag.$cipher),$id,$stored]);$done+=$u->rowCount();
    }
    if(function_exists('logDashboardActivity'))logDashboardActivity('hearnify_payout_key','hearnify',null,'Created the Hearnify payout key on this server and encrypted '.$done.' stored payout destination(s).',['encrypted'=>$done,'source'=>$source]);
    hfJson(['success'=>true,'data'=>['configured'=>true,'source'=>$source,'encrypted'=>$done,'unencrypted'=>count($plainRows())]]);
}catch(Throwable $e){
    error_log('Hearnify payout key: '.$e->getMessage());
    hfJson(['success'=>false,'error'=>['code'=>'KEY_FAILED','message'=>$e->getMessage()]],500);
}
