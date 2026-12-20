<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/bootstrap.php'; require dirname(__DIR__,2).'/auth.php';
if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST')hfJson(['success'=>false,'error'=>['code'=>'METHOD_NOT_ALLOWED','message'=>'POST required.']],405);
$input=hfInput();hfRequireCsrf($input);$uuid=(string)($input['request_uuid']??'');$action=(string)($input['action']??'');$targets=['review'=>'reviewing','approve'=>'approved','paid'=>'paid'];

/* The payout helpers (hfAdminDecryptPayout, hfAdminRedemptionNet) and the decision itself live in
   services/HearnifyRedemptionService.php (2026-11-27): the Promoters manager desk settles through the same code. */
require_once dirname(__DIR__,2).'/services/HearnifyRedemptionService.php';

/* Revealing a sealed destination is its own audited, admin-only action — the
   plaintext is never rendered into the queue's HTML. */
if($action==='reveal'){
    if(!function_exists('isMainAdmin')||!isMainAdmin())hfJson(['success'=>false,'error'=>['code'=>'FORBIDDEN','message'=>'Only the admin can reveal payout details.']],403);
    try{
        $db=getHearnifyDB();
        $st=$db->prepare('SELECT payout_encrypted,payout_masked FROM hf_redemptions WHERE request_uuid=?');$st->execute([$uuid]);
        $row=$st->fetch(PDO::FETCH_ASSOC);
        if(!$row)hfJson(['success'=>false,'error'=>['code'=>'REQUEST_NOT_FOUND','message'=>'That request is no longer in the queue.']],404);
        $plain=hfAdminDecryptPayout((string)$row['payout_encrypted']);
        if(function_exists('logDashboardActivity'))logDashboardActivity('redeem_reveal','hearnify_redemption',null,'Revealed the Hearnify payout destination for '.$uuid,['request_uuid'=>$uuid]);
        hfJson(['success'=>true,'data'=>['request_uuid'=>$uuid,'account'=>$plain!==''?$plain:(string)$row['payout_masked']]]);
    }catch(Throwable $e){error_log('Hearnify payout reveal: '.$e->getMessage());hfJson(['success'=>false,'error'=>['code'=>'SERVER_ERROR','message'=>'The destination could not be read.']],500);}
}
/* Send on TON (owner, 2026-11-13: "when a user redeems or withdraws to a TON wallet, the admin approves so the system
   wallet sends the payout automatically"): a pending request is approved exactly as the Approve button does (receipts
   included), then the system wallet connected in Pald Earn takes it (HearnTonPayout::submitApproved). If the wallet
   cannot take it — not Live, above its limits, a QR destination — it stays approved for a hand payout. */
if($action==='ton_send'){
    try{
        $db=getHearnifyDB();
        $st=$db->prepare('SELECT * FROM hf_redemptions WHERE request_uuid=?');$st->execute([$uuid]);$row=$st->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('REQUEST_NOT_FOUND');
        if((string)$row['method']!=='TON')throw new DomainException('NOT_TON');
        if(!HearnTonPayout::live())throw new DomainException('TON_NOT_LIVE');
        if(in_array((string)$row['status'],['pending','reviewing'],true)){
            $upd=$db->prepare("UPDATE hf_redemptions SET status='approved',updated_at=NOW() WHERE id=? AND status IN ('pending','reviewing')");
            $upd->execute([(int)$row['id']]);
            if($upd->rowCount()===1){
                $row['status']='approved';
                try{
                    $who=$db->prepare("SELECT COALESCE(NULLIF(u.username,''),u.first_name) name,u.country_code,u.currency_code FROM hf_users u WHERE u.id=?");
                    $who->execute([(int)$row['user_id']]);$hu=$who->fetch(PDO::FETCH_ASSOC)?:[];
                    sendTelegramRedeemReceipt(['id'=>(int)$row['id'],'user_id'=>(int)$row['user_id'],'username'=>(string)($hu['name']??''),
                        'pesos'=>hfAdminRedemptionNet($row),'payment_reference'=>'',
                        'currency'=>(string)($row['currency_code']?:'PHP'),'user_currency'=>(string)($hu['currency_code']??''),'geo_country'=>(string)($hu['country_code']??''),
                        'method'=>'TON','account'=>(string)($row['payout_masked']??''),'admin_comment'=>''],'approved','hear');
                }catch(Throwable $e){error_log('Hearnify redeem receipt (TON): '.$e->getMessage());}
            }
        }
        if((string)$row['status']!=='approved'||str_starts_with((string)$row['admin_note'],'Automatic TON payout'))throw new DomainException('INVALID_STATUS');
        $send=HearnTonPayout::submitApproved($uuid);
        if(empty($send['auto']))hfJson(['success'=>false,'error'=>['code'=>'TON_NOT_TAKEN','message'=>'Approved — but the system wallet could not take it: '.(string)($send['reason']??'refused').'. Send it by hand, then mark it paid with the reference.']],422);
        hfJson(['success'=>true,'data'=>['request_uuid'=>$uuid,'status'=>'approved','auto'=>true,'usdt'=>$send['usdt']??null,'message'=>'Approved — the system wallet is sending '.(string)($send['usdt']??'').' USDT on TON.']]);
    }catch(DomainException $e){
        $message=match($e->getMessage()){'NOT_TON'=>'Only a TON payout is sent by the system wallet.','TON_NOT_LIVE'=>'Automatic sending is off: the system wallet is not Live (Pald Earn → Obsidian Mining → System payout wallet).','REQUEST_NOT_FOUND'=>'That request is no longer in the queue.',default=>'This request cannot be sent on TON in its current status.'};
        hfJson(['success'=>false,'error'=>['code'=>$e->getMessage(),'message'=>$message]],422);
    }catch(Throwable $e){error_log('Hearnify TON send: '.$e->getMessage());hfJson(['success'=>false,'error'=>['code'=>'SERVER_ERROR','message'=>'Action failed safely.']],500);}
}
/* Review, approve, mark paid or reject — one path shared with the Promoters manager desk (HearnifyRedemptionService). */
[$status,$body]=HearnifyRedemptionService::decide($uuid,$action,$input);
hfJson($body,$status);
