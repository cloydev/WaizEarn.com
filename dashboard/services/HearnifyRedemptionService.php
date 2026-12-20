<?php
declare(strict_types=1);

/**
 * Hearnify withdrawal decisions — ONE path (2026-11-27).
 *
 * The dashboard's api/hearnify/redemptions.php and the Promoters manager desk (ManagerDeskService, owner 2026-11-27:
 * "for all our apps add in manager that manager can Decline or approved a withdrawal") both call decide(), so the status
 * rules, the refund, the automatic-TON guard and the listener's receipt can never differ between them. The code moved
 * here unchanged from api/hearnify/redemptions.php, with the two helpers that file defined. It stays in the dashboard's
 * services, away from every player-facing code path.
 */

if (!function_exists('hfAdminDecryptPayout')) {
    /**
     * The inverse of hfEncryptPayout() (hearnify/functions.php:588).
     *
     * Hearnify ships the encryptor but no counterpart, so a listener's payout
     * destination could be stored and never read back — the company queue could
     * show "****" and nothing else, which means the operator cannot actually send
     * the money from the page that asks them to approve it. Falls back to the
     * base64 form CompanyUserAdminService writes when no encryption key is configured.
     */
    function hfAdminDecryptPayout(string $stored): string {
        $stored=trim($stored);
        if($stored==='')return '';
        if(str_starts_with($stored,'admin:'))$stored=substr($stored,6);
        // Stored while this server had no payout key (hfEncryptPayout, 2026-10-22).
        if(str_starts_with($stored,'plain:')){$p=base64_decode(substr($stored,6),true);return $p!==false&&mb_check_encoding($p,'UTF-8')?$p:'';}
        $raw=base64_decode($stored,true);
        if($raw===false)return '';
        if(strlen($raw)>28){
            // The server's key first (environment or the dashboard-created file), then the development key old local rows used.
            $material=function_exists('hfPayoutKeyMaterial')?hfPayoutKeyMaterial():trim((string)getenv('HEARNIFY_ENCRYPTION_KEY'));
            foreach(array_unique(array_filter([$material,'development-only-key'])) as $m){
                $plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',hash('sha256',$m,true),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),'hearnify-payout-v1');
                if($plain!==false&&$plain!=='')return $plain;
            }
        }
        // No key on this server: hearnifyWithdrawal() stored a plain base64 string.
        return mb_check_encoding($raw,'UTF-8')?$raw:'';
    }
}

if (!function_exists('hfAdminRedemptionNet')) {
    /** Net payout value, including older Points requests saved before cash fields existed. */
    function hfAdminRedemptionNet(array $row): float {
        $net=(float)($row['net_amount']??0);
        if($net>0)return $net;
        $cash=(float)($row['cash_amount']??0);
        if($cash>0)return $cash;
        $points=(int)($row['points']??0);
        if($points<=0)return 0.0;
        if(function_exists('hfLocaleEngine'))hfLocaleEngine();
        $settings=function_exists('hfSettings')?hfSettings():[];
        $pointsPerPhp=(float)($settings['ph_points_per_php']??1500);
        if(!is_finite($pointsPerPhp)||$pointsPerPhp<=0)$pointsPerPhp=1500.0;
        $pointsPerPhp=max(0.01,$pointsPerPhp);
        $currency=strtoupper((string)($row['currency_code']??'PHP'));
        $php=round($points/$pointsPerPhp,2);
        $fee=(float)($row['fee_amount']??0);
        if(function_exists('waizConvertToPhp'))$fee=waizConvertToPhp($fee,$currency);
        $php=max(0.0,$php-$fee);
        if(function_exists('waizCurrency'))$php*=(float)(waizCurrency($currency)['rate']??1);
        return round($php,2);
    }
}

final class HearnifyRedemptionService
{
    /**
     * review | approve | paid | reject one request. $input carries 'note' and 'payment_reference' (the dashboard sends its
     * request body). Returns [HTTP status, body] exactly as api/hearnify/redemptions.php answered before the move:
     * [200, ['success'=>true,'data'=>[request_uuid,status]]] or [4xx|500, ['success'=>false,'error'=>[code,message]]].
     */
    public static function decide(string $uuid, string $action, array $input): array
    {
        $targets=['review'=>'reviewing','approve'=>'approved','paid'=>'paid'];
        /* Automatic TON payouts (Withdraw now, 2026-11-13): the system wallet connected in Pald Earn sends them and marks them
           paid by itself. One the sender may already have sent can never be rejected (that would be a refund AND a transfer) or
           marked paid by hand; one it has not sent is first taken back from the sender, so it can never go out as well. */
        if(($action==='reject'||$action==='paid')&&$uuid!==''&&class_exists('HearnTonPayout')&&($autoJob=HearnTonPayout::job($uuid))){
            $jobState=(string)$autoJob['status'];
            if($jobState==='paid')return [422,['success'=>false,'error'=>['code'=>'AUTO_TON_PAID','message'=>'The system wallet already paid this on TON (transaction '.substr((string)$autoJob['tx_hash'],0,16).'…). It is marked paid automatically.']]];
            $stopped=in_array($jobState,['cancelled','failed_confirmed'],true)
                ||(in_array($jobState,['queued','needs_funding','rejected_before_send'],true)&&\PaldEarn\TonJobService::cancel('hearnify','hf-'.$uuid,$action==='reject'?'rejected by an operator':'paid by hand by an operator'));
            if(!$stopped){$again=HearnTonPayout::job($uuid);$stopped=$again&&in_array((string)$again['status'],['cancelled','failed_confirmed'],true);}
            if(!$stopped)return [409,['success'=>false,'error'=>['code'=>'AUTO_TON_SENDING','message'=>'The system wallet is sending this payout on TON right now. It settles by itself: paid, or returned to the listener if the network refuses it.']]];
        }
        $db=null;
        try{
            $db=getHearnifyDB();$db->beginTransaction();
            $stmt=$db->prepare('SELECT * FROM hf_redemptions WHERE request_uuid=? FOR UPDATE');$stmt->execute([$uuid]);$row=$stmt->fetch();
            if(!$row)throw new DomainException('REQUEST_NOT_FOUND');
            if($action==='reject'){
                if(in_array($row['status'],['paid','rejected','cancelled'],true))throw new DomainException('INVALID_STATUS');
                if(empty($row['refund_reference'])){
                    $ref='refund-'.$uuid;
                    $cashRefund=HearnCashService::refundCashIn($db,$row,$ref);
                    if(!$cashRefund){
                        $db->prepare('UPDATE hf_users SET points_balance=points_balance+? WHERE id=?')->execute([(int)$row['points'],(int)$row['user_id']]);
                        $balance=(int)$db->query('SELECT points_balance FROM hf_users WHERE id='.(int)$row['user_id'])->fetchColumn();
                        $db->prepare('INSERT INTO hf_point_ledger(user_id,direction,points,balance_after,event_type,reference_id,created_at) VALUES(?,\'credit\',?,?,\'redemption_refund\',?,NOW())')->execute([(int)$row['user_id'],(int)$row['points'],$balance,$ref]);
                    }
                    $db->prepare("UPDATE hf_redemptions SET status='rejected',refund_reference=?,admin_note=?,updated_at=NOW() WHERE id=?")->execute([$ref,(string)($input['note']??''),(int)$row['id']]);
                }
            }
            elseif(isset($targets[$action])){
                $allowed=['review'=>['pending'],'approve'=>['pending','reviewing'],'paid'=>['approved']];
                if(!in_array($row['status'],$allowed[$action],true))throw new DomainException('INVALID_STATUS');
                $target=$targets[$action];
                if($target==='paid'){
                    $reference=trim((string)($input['payment_reference']??''));
                    if(strlen($reference)<4||strlen($reference)>191||preg_match('/[\x00-\x1F\x7F]/',$reference))throw new DomainException('PAYMENT_REFERENCE_REQUIRED');
                    $db->prepare("UPDATE hf_redemptions SET status='paid',paid_at=NOW(),payment_reference=?,updated_at=NOW() WHERE id=?")
                       ->execute([$reference,(int)$row['id']]);
                }else{
                    $db->prepare('UPDATE hf_redemptions SET status=?,updated_at=NOW() WHERE id=?')
                       ->execute([$target,(int)$row['id']]);
                }
            }else throw new DomainException('INVALID_ACTION');
            $db->commit();
            /* The listener's receipt, in the Hearnify bot and in their own currency.
               Sent AFTER the commit so a failed Telegram call can never roll back a
               settled payout, and only on the two decisions a listener cares about:
               approve (the money is released) and reject (the points came back).
               'paid' is a bookkeeping flag they were already told about. */
            if(in_array($action,['approve','reject','paid'],true)){
                try{
                    $who=$db->prepare("SELECT COALESCE(NULLIF(u.username,''),u.first_name) name,u.country_code,u.currency_code FROM hf_users u WHERE u.id=?");
                    $who->execute([(int)$row['user_id']]);$hu=$who->fetch(PDO::FETCH_ASSOC)?:[];
                    sendTelegramRedeemReceipt([
                        'id'=>(int)$row['id'],'user_id'=>(int)$row['user_id'],
                        'username'=>(string)($hu['name']??''),
                        // net_amount is what actually leaves; cash_amount is the gross.
                        'pesos'=>hfAdminRedemptionNet($row),
                        'payment_reference'=>$action==='paid'?(string)$input['payment_reference']:'',
                        'currency'=>(string)($row['currency_code']?:'PHP'),
                        'user_currency'=>(string)($hu['currency_code']??''),
                        'geo_country'=>(string)($hu['country_code']??''),
                        'method'=>(string)$row['method'],
                        'account'=>(string)($row['payout_masked']??''),
                        'admin_comment'=>(string)($input['note']??''),
                    ],$action==='reject'?'declined':($action==='paid'?'paid':'approved'),'hear');
                }catch(Throwable $e){error_log('Hearnify redeem receipt: '.$e->getMessage());}
            }
            return [200,['success'=>true,'data'=>['request_uuid'=>$uuid,'status'=>$action==='reject'?'rejected':$targets[$action]]]];
        }
        catch(DomainException $e){
            if($db instanceof PDO&&$db->inTransaction())$db->rollBack();
            $message=match($e->getMessage()){'PAYMENT_REFERENCE_REQUIRED'=>'Enter the payment provider transfer reference before marking this request paid.','CASH_DEBIT_NOT_FOUND'=>'The original cash debit is missing. Review this request before issuing a refund.',default=>'This request cannot move to that status.'};
            return [422,['success'=>false,'error'=>['code'=>$e->getMessage(),'message'=>$message]]];
        }
        catch(Throwable $e){
            if($db instanceof PDO&&$db->inTransaction())$db->rollBack();
            error_log('Hearnify redemption admin: '.$e->getMessage());
            return [500,['success'=>false,'error'=>['code'=>'SERVER_ERROR','message'=>'Action failed safely.']]];
        }
    }
}
