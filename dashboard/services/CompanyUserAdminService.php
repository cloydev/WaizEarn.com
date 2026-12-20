<?php
declare(strict_types=1);

require_once __DIR__ . '/CompanyDirectoryService.php';

final class CompanyUserAdminService
{
    public static function account(string $app, int $uid): array
    {
        if ($uid < 1 || !isset(CompanyDirectoryService::APPS[$app])) throw new DomainException('Invalid account.');
        [$db, $sql] = match ($app) {
            'learnify' => [getDB(), "SELECT u.id,u.username,COALESCE(NULLIF(u.telegram_id,0),u.tg_user_id) telegram_id,u.points,u.waiz_cash cash,COALESCE(a.correct,0) activity,u.status,u.created_at,u.last_seen FROM users u LEFT JOIN (SELECT user_id,SUM(correct_count) correct FROM user_quiz_sessions GROUP BY user_id) a ON a.user_id=u.id WHERE u.id=?"],
            'hearnify' => [getHearnifyDB(), "SELECT u.id,COALESCE(NULLIF(u.username,''),u.first_name) username,u.telegram_id,u.points_balance points,u.cash_balance cash,COALESCE(a.minutes,0) activity,u.status,u.created_at,u.last_seen_at last_seen FROM hf_users u LEFT JOIN (SELECT user_id,FLOOR(COALESCE(SUM(cycle_seconds),0)/60) minutes FROM hf_listen_cycles WHERE status='claimed' GROUP BY user_id) a ON a.user_id=u.id WHERE u.id=?"],
            'paldearn' => [self::paldDb(), "SELECT id,username,tg_id telegram_id,points,0 cash,total_earned activity,'active' status,created_at,last_seen FROM pe_users WHERE id=?"],
            'tracearn' => [self::traceDb(), "SELECT id,username,telegram_id,points,trace_cash cash,total_routes activity,status,created_at,last_seen FROM tr_users WHERE id=?"],
        };
        $st=$db->prepare($sql);$st->execute([$uid]);$row=$st->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('Account not found.');
        $row['app']=$app;$row['app_label']=CompanyDirectoryService::APPS[$app]['label'];
        $row['cash_label']=match($app){'learnify'=>'Waiz Cash','hearnify'=>'Hearn Cash','tracearn'=>'Trace Cash',default=>''};
        $row['activity_label']=match($app){'learnify'=>'correct answers','hearnify'=>'listening minutes','paldearn'=>'earned points','tracearn'=>'routes',default=>'activity'};
        [$minPoints,$minCash]=self::minimums($app,$db);
        $row['currencies']=[['key'=>'points','label'=>'Points','balance'=>(int)$row['points'],'minimum'=>0]];
        if($app==='paldearn'){
            $row['currencies'][0]['label']='Legacy Points';
            require_once dirname(__DIR__,2).'/paldearn/bootstrap.php';
            if(\PaldEarn\DB::one('SELECT user_id FROM pe_profiles WHERE user_id=?',[$uid]))$row['pald_v2']=\PaldEarn\ValuationService::account($uid);
        }
        if($app!=='paldearn')$row['currencies'][]=['key'=>'cash','label'=>$row['cash_label'],'balance'=>(float)$row['cash'],'minimum'=>0];
        $row['wallet_methods']=['GCash','Maya','PayPal','TON','Bank'];
        $row['auto_withdrawal']=self::schedule($app,$uid);
        return $row;
    }

    public static function saveSchedule(string $app,int $uid,array $input):array
    {
        self::accountExists($app,$uid); self::ensureScheduleSchema();
        $enabled=!empty($input['enabled']);$source=(string)($input['source']??'points');
        $amount=(float)($input['amount']??0);$method=mb_substr(trim((string)($input['method']??'')),0,40);
        $hours=(int)($input['every_hours']??24);
        if(!in_array($source,['points','cash'],true)||($app==='paldearn'&&$source==='cash'))throw new DomainException('Choose an available balance.');
        if($amount<=0||!is_finite($amount)||($source==='points'&&floor($amount)!==$amount))throw new DomainException('Enter a valid scheduled amount.');
        if(!in_array($method,['GCash','Maya','PayPal','TON','Bank'],true))throw new DomainException('Choose a supported wallet method.');
        if($hours<1||$hours>8760)throw new DomainException('Schedule must be between 1 hour and 1 year.');
        $db=match($app){'learnify'=>getDB(),'hearnify'=>getHearnifyDB(),'paldearn'=>self::paldDb(),'tracearn'=>self::traceDb()};
        $mins=self::minimums($app,$db);$minimum=$source==='cash'?$mins[1]:$mins[0];
        if($amount<$minimum)throw new DomainException('Scheduled amount must meet the '.number_format($minimum,$source==='cash'?2:0).' minimum.');
        getDB()->prepare("INSERT INTO waiz_user_auto_withdrawals(app,user_id,active,source_balance,amount,wallet_method,every_hours,next_run_at,created_at,updated_at) VALUES(?,?,?,?,?,?,?,DATE_ADD(NOW(),INTERVAL ? HOUR),NOW(),NOW()) ON DUPLICATE KEY UPDATE active=VALUES(active),source_balance=VALUES(source_balance),amount=VALUES(amount),wallet_method=VALUES(wallet_method),every_hours=VALUES(every_hours),next_run_at=DATE_ADD(NOW(),INTERVAL ? HOUR),updated_at=NOW()")
            ->execute([$app,$uid,$enabled?1:0,$source,$amount,$method,$hours,$hours,$hours]);
        return ['success'=>true,'message'=>$enabled?'Automatic withdrawal scheduled.':'Automatic withdrawal paused.','schedule'=>self::schedule($app,$uid)];
    }

    public static function runDueSchedules(int $limit=20):array
    {
        self::ensureScheduleSchema();$db=getDB();$lock=(int)$db->query("SELECT GET_LOCK('waiz_auto_withdraw_worker',0)")->fetchColumn();if($lock!==1)return ['processed'=>0];
        $processed=0;
        try{$rows=$db->query('SELECT * FROM waiz_user_auto_withdrawals WHERE active=1 AND next_run_at<=NOW() ORDER BY next_run_at,id LIMIT '.max(1,min(100,$limit)))->fetchAll(PDO::FETCH_ASSOC)?:[];
            foreach($rows as $r){$status='success';$message='Approved automatically.';try{self::approvedWithdrawal((string)$r['app'],(int)$r['user_id'],(string)$r['source_balance'],(float)$r['amount'],(string)$r['wallet_method']);}catch(Throwable $e){$status='skipped';$message=mb_substr($e->getMessage(),0,240);}
                // An account that no longer exists (the managed accounts removed 2026-10-23) switches its schedule off instead of retrying forever.
                $db->prepare('UPDATE waiz_user_auto_withdrawals SET active=IF(?,0,active),last_run_at=NOW(),last_status=?,last_message=?,next_run_at=DATE_ADD(NOW(),INTERVAL every_hours HOUR),updated_at=NOW() WHERE id=?')->execute([$message==='Account not found.'?1:0,$status,$message,$r['id']]);$processed++;}
        }finally{$db->query("SELECT RELEASE_LOCK('waiz_auto_withdraw_worker')");}
        return ['processed'=>$processed];
    }

    private static function ensureScheduleSchema():void
    {getDB()->exec("CREATE TABLE IF NOT EXISTS waiz_user_auto_withdrawals(id BIGINT AUTO_INCREMENT PRIMARY KEY,app VARCHAR(24) NOT NULL,user_id BIGINT NOT NULL,active TINYINT(1) NOT NULL DEFAULT 0,source_balance VARCHAR(12) NOT NULL,amount DECIMAL(18,2) NOT NULL,wallet_method VARCHAR(40) NOT NULL,every_hours INT NOT NULL,next_run_at DATETIME NULL,last_run_at DATETIME NULL,last_status VARCHAR(20) NULL,last_message VARCHAR(255) NULL,created_at DATETIME NOT NULL,updated_at DATETIME NOT NULL,UNIQUE KEY uniq_auto_withdraw(app,user_id),KEY idx_auto_due(active,next_run_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");}
    private static function schedule(string $app,int $uid):array
    {self::ensureScheduleSchema();$s=getDB()->prepare('SELECT active,source_balance,amount,wallet_method,every_hours,next_run_at,last_run_at,last_status,last_message FROM waiz_user_auto_withdrawals WHERE app=? AND user_id=?');$s->execute([$app,$uid]);return $s->fetch(PDO::FETCH_ASSOC)?:['active'=>0,'source_balance'=>'points','amount'=>'','wallet_method'=>'GCash','every_hours'=>24,'next_run_at'=>null,'last_run_at'=>null,'last_status'=>null,'last_message'=>null];}
    private static function accountExists(string $app,int $uid):void
    {if($uid<1||!isset(CompanyDirectoryService::APPS[$app]))throw new DomainException('Invalid account.');}

    public static function approvedWithdrawal(string $app,int $uid,string $source,float $amount,string $method): array
    {
        if(!in_array($source,['points','cash'],true)||$amount<=0||!is_finite($amount))throw new DomainException('Enter a valid withdrawal amount.');
        if($source==='points'&&floor($amount)!==$amount)throw new DomainException('Points withdrawals must use a whole number.');
        if($app==='paldearn'&&$source==='cash')throw new DomainException('PaldEarn has no cash balance.');
        $allowed=['GCash','Maya','PayPal','TON','Bank'];$method=mb_substr(trim($method),0,40);
        if(!in_array($method,$allowed,true))throw new DomainException('Choose a supported wallet method.');
        $db=match($app){'learnify'=>getDB(),'hearnify'=>getHearnifyDB(),'paldearn'=>self::paldDb(),'tracearn'=>self::traceDb(),default=>throw new DomainException('Unknown app.')};
        if($app==='paldearn')\PaldEarn\Schema::ensure($db);
        // Keep operator attribution in the private audit. Native app records use
        // the usual withdrawal wording and never overwrite a wallet profile.
        $wallet=$method.' withdrawal';
        // DDL implicitly commits, so the acc_number widening has to happen
        // before the transaction opens or it would settle the payout early.
        if($app==='learnify'&&function_exists('waizEnsureWalletAddressSchema'))waizEnsureWalletAddressSchema(getDB());
        $db->beginTransaction();
        try{
            $result=match($app){
                'learnify'=>self::learnifyWithdrawal($db,$uid,$source,$amount,$method,$wallet),
                'hearnify'=>self::hearnifyWithdrawal($db,$uid,$source,$amount,$method,$wallet),
                'paldearn'=>self::paldearnWithdrawal($db,$uid,$amount,$method,$wallet),
                'tracearn'=>self::tracearnWithdrawal($db,$uid,$source,$amount,$method,$wallet),
            };
            $db->commit();
            self::audit($app,$uid,$source,$amount,$method,(string)$result['reference']);
            if($app==='learnify'){
                try{addNotification($uid,'redeem_approved','Withdrawal approved','Your withdrawal of '.number_format((float)$result['cash'],2).' '.$result['currency'].' via '.$method.' has been approved.');}
                catch(Throwable $e){error_log('Withdrawal notification: '.$e->getMessage());}
            }
            self::sendApprovedReceipt($app,$uid,$result);
            // A refresh failure must not report a committed debit as failed
            // and invite the operator to submit the same withdrawal again.
            try{return $result+self::account($app,$uid);}
            catch(Throwable $e){error_log('Withdrawal account refresh: '.$e->getMessage());return $result+['app'=>$app,'id'=>$uid];}
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }

    /* An operator-initiated payout is still a payout: the player has to be
       told, and the public proof feed has to show it, or the group receipt the
       operator is paid to publish silently skips every manual withdrawal.
       Routed through the SAME sendTelegramRedeemReceipt() the four request
       queues use, so it honours the receipt on/off switches, the per-app bot
       and the once-per-outcome ledger. After the commit, in its own try/catch:
       a Telegram failure must never fail a payout that has already moved. */
    private static function sendApprovedReceipt(string $app,int $uid,array $result):void
    {
        if(!function_exists('sendTelegramRedeemReceipt')||(int)($result['redeem_id']??0)<1)return;
        try{
            sendTelegramRedeemReceipt([
                'id'=>(int)$result['redeem_id'],'user_id'=>$uid,
                'username'=>(string)($result['username']??''),
                'pesos'=>(float)($result['cash']??0),'currency'=>(string)($result['currency']??'PHP'),
                'geo_country'=>(string)($result['geo_country']??''),
                'method'=>(string)($result['method']??''),'account'=>(string)($result['account']??''),
                'admin_comment'=>'',
            ],'approved',match($app){'learnify'=>'waiz','hearnify'=>'hear','paldearn'=>'pald','tracearn'=>'trace',default=>'waiz'});
        }catch(Throwable $e){error_log('Manual withdrawal receipt ('.$app.'): '.$e->getMessage());}
    }

    private static function learnifyWithdrawal(PDO $db,int $uid,string $source,float $amount,string $method,string $wallet):array
    {
        $s=$db->prepare('SELECT points,waiz_cash,username,wallet_name,wallet_number FROM users WHERE id=? FOR UPDATE');$s->execute([$uid]);$u=$s->fetch(PDO::FETCH_ASSOC);if(!$u)throw new DomainException('Account not found.');
        $points=$source==='points'?(int)round($amount):0;$cash=$source==='cash'?round($amount,2):waizDashRedeemNetForPoints($points,'PHP');
        $balance=$source==='points'?(float)$u['points']:(float)$u['waiz_cash'];if($amount>$balance)throw new DomainException('Amount exceeds the available balance.');
        $db->prepare($source==='points'?'UPDATE users SET points=points-? WHERE id=?':'UPDATE users SET waiz_cash=waiz_cash-? WHERE id=?')->execute([$source==='points'?$points:$cash,$uid]);
        /* redeem_transactions.acc_name and acc_number are both NOT NULL with no
           default. Passing the shared $wallet string ("Dashboard approved via
           GCash", 28 chars) wrote a BLANK acc_name and a truncated destination
           wherever the server runs permissively, and fails the INSERT outright
           under STRICT_TRANS_TABLES. So: record the player's own saved wallet
           when they have one, since that is where the money actually goes, and
           otherwise a short marker that fits. acc_number is VARCHAR(128) once
           waizEnsureWalletAddressSchema() has run (approvedWithdrawal calls it
           before the transaction), so a PayPal email or a TON address survives
           intact instead of being cut at 20 characters. */
        $accName=mb_substr(trim((string)($u['wallet_name']??''))?:trim((string)($u['username']??''))?:'Waiz Earn member',0,100);
        $accNumber=mb_substr(trim((string)($u['wallet_number']??''))?:$wallet,0,128);
        // Imported payout tables may have neither AUTO_INCREMENT nor every
        // newer optional column. Use the same insert path as player cash-outs
        // and carry its actual ID into the receipt and cash ledger.
        $id=(string)insertRowWithLegacyIdReturningId($db,'redeem_transactions',[
            'user_id'=>$uid,'points'=>$points,'pesos'=>$cash,'currency'=>'PHP',
            'method'=>$method,'status'=>'success','admin_comment'=>'Withdrawal approved',
            'acc_name'=>$accName,'acc_number'=>$accNumber,
            'created_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s'),
        ]);
        if($source==='points')insertPointsHistory($db,['user_id'=>$uid,'source'=>'Withdrawal approved','points'=>-$points,'status'=>'success','created_at'=>date('Y-m-d H:i:s')]);
        else insertWaizCashTransaction($db,$uid,$cash,'debit','Withdrawal approved',(int)$id);
        return ['success'=>true,'reference'=>'learnify-'.$id,'message'=>'Approved withdrawal recorded.',
                'redeem_id'=>(int)$id,'cash'=>$cash,'currency'=>'PHP','method'=>$method,'account'=>$accNumber,
                'username'=>(string)($u['username']??'')];
    }

    private static function hearnifyWithdrawal(PDO $db,int $uid,string $source,float $amount,string $method,string $wallet):array
    {
        $s=$db->prepare("SELECT points_balance,cash_balance,currency_code,country_code,COALESCE(NULLIF(username,''),first_name) username FROM hf_users WHERE id=? FOR UPDATE");$s->execute([$uid]);$u=$s->fetch(PDO::FETCH_ASSOC);if(!$u)throw new DomainException('Account not found.');
        $points=$source==='points'?(int)round($amount):0;$rate=1500;try{$q=$db->query("SELECT setting_value FROM hf_reward_settings WHERE setting_key='ph_points_per_php'");$stored=$q->fetchColumn();if(is_numeric($stored)&&(float)$stored>0)$rate=(float)$stored;}catch(Throwable $e){}$cash=$source==='cash'?round($amount,2):round($points/$rate,2);$column=$source==='points'?'points_balance':'cash_balance';$debit=$source==='points'?$points:$cash;
        if($debit>(float)$u[$column])throw new DomainException('Amount exceeds the available balance.');
        $db->prepare("UPDATE hf_users SET {$column}={$column}-? WHERE id=?")->execute([$debit,$uid]);$ref='HF-'.strtoupper(bin2hex(random_bytes(7)));
        $db->prepare("INSERT INTO hf_redemptions(request_uuid,app_key,user_id,points,currency_code,cash_amount,fee_amount,net_amount,method,payout_encrypted,payout_masked,status,admin_note,created_at,updated_at) VALUES(?,'hearnify',?,?,'PHP',?,0,?,?,?,?,'approved','Withdrawal approved',NOW(),NOW())")
            ->execute([$ref,$uid,$points,$cash,$cash,$method,function_exists('hfEncryptPayout')?hfEncryptPayout($wallet):base64_encode($wallet),self::mask($wallet)]);
        $rowId=(int)$db->lastInsertId();
        if($source==='points')$db->prepare("INSERT INTO hf_point_ledger(user_id,direction,points,balance_after,event_type,reference_id,created_at) VALUES(?,'debit',?,(SELECT points_balance FROM hf_users WHERE id=?),'redemption',?,NOW())")->execute([$uid,$points,$uid,$ref]);
        else $db->prepare("INSERT INTO hf_cash_ledger(user_id,direction,amount,balance_after,event_type,reference_id,created_at) VALUES(?,'debit',?,(SELECT cash_balance FROM hf_users WHERE id=?),'redemption',?,NOW())")->execute([$uid,$cash,$uid,'hearn-wd-'.substr($ref,0,16)]);
        // The receipt ledger keys on (app, redeem_id), so it needs the numeric
        // row id — the 'ADM-…' reference would never collide with itself but
        // also never match the row a later reader looks up.
        return ['success'=>true,'reference'=>$ref,'message'=>'Approved withdrawal recorded.',
                'redeem_id'=>$rowId,'cash'=>$cash,'currency'=>'PHP',
                'method'=>$method,'account'=>self::mask($wallet),'username'=>(string)($u['username']??''),
                'geo_country'=>(string)($u['country_code']??'')];
    }

    private static function paldearnWithdrawal(PDO $db,int $uid,float $amount,string $method,string $wallet):array
    {
        $points=(int)round($amount);$s=$db->prepare('SELECT points,username,geo_country FROM pe_users WHERE id=? FOR UPDATE');$s->execute([$uid]);$u=$s->fetch(PDO::FETCH_ASSOC);if(!$u)throw new DomainException('Account not found.');if($points>(int)$u['points'])throw new DomainException('Amount exceeds the available balance.');
        $cash=round($points/1000,2);$db->prepare('UPDATE pe_users SET points=points-? WHERE id=?')->execute([$points,$uid]);
        $id=(string)insertRowWithLegacyIdReturningId($db,'pe_redeem',[
            'user_id'=>$uid,'points'=>$points,'pesos'=>$cash,'method'=>$method,
            'acc_name'=>(string)$u['username'],'acc_number'=>$wallet,'status'=>'success',
            'created_at'=>gmdate('Y-m-d H:i:s'),'updated_at'=>gmdate('Y-m-d H:i:s'),
        ]);
        insertRowWithLegacyIdReturningId($db,'pe_log',[
            'user_id'=>$uid,'type'=>'redeem','points'=>-$points,
            'note'=>'Withdrawal approved','created_at'=>gmdate('Y-m-d H:i:s'),
        ]);
        return ['success'=>true,'reference'=>'paldearn-'.$id,'message'=>'Approved withdrawal recorded.',
                'redeem_id'=>(int)$id,'cash'=>$cash,'currency'=>'PHP','method'=>$method,'account'=>self::mask($wallet),
                'username'=>(string)($u['username']??''),'geo_country'=>(string)($u['geo_country']??'')];
    }

    private static function tracearnWithdrawal(PDO $db,int $uid,string $source,float $amount,string $method,string $wallet):array
    {
        if (defined('Tracearn\\DB::SCHEMA')) throw new DomainException('Only local demo requests are available. Use the Tracearn wallet.');
        $s=$db->prepare('SELECT points,trace_cash,username,country FROM tr_users WHERE id=? FOR UPDATE');$s->execute([$uid]);$u=$s->fetch(PDO::FETCH_ASSOC);if(!$u)throw new DomainException('Account not found.');$points=$source==='points'?(int)round($amount):0;$rate=1000;try{if(class_exists('\\Tracearn\\Settings'))$rate=max(1,(int)\Tracearn\Settings::get('points_per_peso'));}catch(Throwable $e){}$cash=$source==='cash'?round($amount,2):round($points/$rate,2);$column=$source==='points'?'points':'trace_cash';$debit=$source==='points'?$points:$cash;if($debit>(float)$u[$column])throw new DomainException('Amount exceeds the available balance.');
        $day=date('Y-m-d');$q=$db->prepare('SELECT id FROM tr_redemptions WHERE user_id=? AND day=?');$q->execute([$uid,$day]);if($q->fetchColumn())throw new DomainException('Tracearn already has a withdrawal for this user today.');
        $db->prepare("UPDATE tr_users SET {$column}={$column}-? WHERE id=?")->execute([$debit,$uid]);$ref='adm-'.$uid.'-'.bin2hex(random_bytes(7));
        $db->prepare("INSERT INTO tr_redemptions(user_id,request_key,day,points,gross_php,fee_php,net_php,method,payout_encrypted,payout_masked,status,created_at) VALUES(?,?,?,?,?,0,?,?,?,?, 'paid',NOW())")->execute([$uid,$ref,$day,$points,$cash,$cash,$method,'admin:'.base64_encode($wallet),self::mask($wallet)]);
        $rowId=(int)$db->lastInsertId();
        $table=$source==='points'?'tr_point_ledger':'tr_cash_ledger';$amt=$source==='points'?-$points:-$cash;$db->prepare("INSERT INTO {$table}(user_id,amount,balance_after,event_type,reference,metadata_json,created_at) VALUES(?,?,?,'redemption',?,'{\"approved\":true}',NOW())")->execute([$uid,$amt,(float)$u[$column]-$debit,$ref]);
        return ['success'=>true,'reference'=>$ref,'message'=>'Approved withdrawal recorded.',
                'redeem_id'=>$rowId,'cash'=>$cash,'currency'=>'PHP','method'=>$method,'account'=>self::mask($wallet),
                'username'=>(string)($u['username']??''),'geo_country'=>(string)($u['country']??'')];
    }

    private static function audit(string $app,int $uid,string $source,float $amount,string $method,string $reference):void
    {
        try{$db=getDB();$db->exec("CREATE TABLE IF NOT EXISTS waiz_admin_manual_withdrawals(id BIGINT AUTO_INCREMENT PRIMARY KEY,app VARCHAR(24) NOT NULL,user_id BIGINT NOT NULL,source_balance VARCHAR(12) NOT NULL,amount DECIMAL(18,2) NOT NULL,method VARCHAR(40) NOT NULL,reference_id VARCHAR(100) NOT NULL,admin_name VARCHAR(120) NOT NULL,ip_address VARCHAR(64) NOT NULL,created_at DATETIME NOT NULL,UNIQUE KEY uniq_admin_wd_ref(reference_id),KEY idx_admin_wd_user(app,user_id,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");$db->prepare('INSERT INTO waiz_admin_manual_withdrawals(app,user_id,source_balance,amount,method,reference_id,admin_name,ip_address,created_at) VALUES(?,?,?,?,?,?,?,?,NOW())')->execute([$app,$uid,$source,$amount,$method,$reference,function_exists('currentAgentName')?currentAgentName():'Administrator',(string)($_SERVER['REMOTE_ADDR']??'cli')]);if(function_exists('logDashboardActivity'))logDashboardActivity('manual_withdrawal_approved','company_user',$uid,'Approved '.$app.' withdrawal from '.$source.' balance.',['amount'=>$amount,'method'=>$method,'reference'=>$reference]);}catch(Throwable $e){error_log('Manual withdrawal audit: '.$e->getMessage());}
    }
    private static function paldDb():PDO{require_once __DIR__.'/BotManagementService.php';return BotManagementService::paldDb();}
    private static function traceDb():PDO{require_once __DIR__.'/TracearnAdminService.php';if(!TracearnAdminService::available())throw new DomainException('Tracearn database is unavailable.');return \Tracearn\DB::connection();}
    /** Promoters' own connection (promoters_db locally, the main database live). Its bootstrap loads classes only — no session, no schema work. */
    private static function promoDb():PDO{require_once dirname(__DIR__,2).'/promoters/bootstrap.php';return \Waiz\Promoters\Lib\Db::pdo();}
    /** Pesos per US dollar (Company › Currency Values, the rate Promoters pays with) as a checked SQL literal. */
    private static function promoRate():string{require_once dirname(__DIR__,2).'/promoters/bootstrap.php';$r=sprintf('%.6F',1/\Waiz\Promoters\App\Cash::usdPerPhp());return preg_match('/^\d{1,4}(\.\d{1,6})?$/',$r)?$r:'60';}
    private static function minimums(string $app,PDO $db):array
    {
        // Waiz Cash / Hearn Cash v2: withdrawn from ₱30 ($0.50) — 500 WC; Hearn Cash is stored in pesos.
        if($app==='learnify')return [(float)getMinRedeemPoints(),(float)waizCashUnitsForPhp(WAIZ_CASH_MIN_PHP)];
        if($app==='paldearn')return [100000.0,0.0];
        if($app==='hearnify'){require_once dirname(__DIR__,2).'/hearnify/services/HearnCashService.php';$points=450000.0;try{$v=$db->query("SELECT setting_value FROM hf_reward_settings WHERE setting_key='minimum_redeem_points'")->fetchColumn();if(is_numeric($v)&&$v>0)$points=(float)$v;}catch(Throwable $e){}require_once dirname(__DIR__,2).'/shared/cash-v2.php';return [$points,(float)WAIZ_CASH_MIN_PHP];}
        if($app==='tracearn'){$points=100000.0;$cashRate=500.0;try{if(class_exists('\\Tracearn\\Settings')){$points=(float)\Tracearn\Settings::get('minimum_redeem_points');$cashRate=max(1.0,(float)\Tracearn\Settings::get('cash_points_rate'));}}catch(Throwable $e){}return [$points,ceil($points/$cashRate)];}
        throw new DomainException('Unknown app.');
    }
    private static function mask(string $v):string{$n=mb_strlen($v);return $n<5?str_repeat('*',$n):mb_substr($v,0,2).str_repeat('*',max(2,$n-4)).mb_substr($v,-2);}

    /* ======================= company redeem queue (read path) =============
       Four apps keep their payouts in four databases that cannot be joined,
       so the all-apps queue used to read EVERY row of all four and paginate
       in the browser — a multi-megabyte document that grew with the business.
       Paging, search, filtering and sorting are pushed into each app's own
       SQL here instead, and BOTH callers (dashboard/pages/redeem-requests.php
       for the first paint, the legacy `redeem_queue` bus for every repaint)
       come through this one function, so the two can never disagree. */
    public const QUEUE_APPS = ['waiz'=>'Learnify','pald'=>'PaldEarn','obs'=>'Obsidian','hear'=>'Hearnify','trace'=>'Tracearn','promo'=>'Promoters'];

    /* Each app's real status vocabulary mapped to the three buckets an
       operator actually thinks in. The queue's friendly filters select a
       bucket, so "Declined" reaches Hearnify's 'rejected' and 'cancelled'
       instead of silently hiding them. */
    private const QUEUE_STATUSES = [
        'waiz'  => ['pending'=>'open','success'=>'paid','declined'=>'declined'],
        'pald'  => ['pending'=>'open','success'=>'paid','declined'=>'declined'],
        'obs'   => ['held'=>'open','queued'=>'open','needs_funding'=>'open','signing'=>'open','submitted'=>'open','confirming'=>'open','uncertain'=>'open','failed_confirmed'=>'open','rejected_before_send'=>'open','paid'=>'paid','refunded'=>'declined','rejected'=>'declined'],
        'hear'  => ['pending'=>'open','reviewing'=>'open','approved'=>'open','paid'=>'paid','rejected'=>'declined','cancelled'=>'declined'],
        'trace' => ['pending'=>'open','paid'=>'paid','declined'=>'declined'],
        // Promoters payouts (rebuilt 2026-11-19): paid or returned in Promoters › Payouts.
        'promo' => ['scheduled'=>'open','review'=>'open','processing'=>'open','paid'=>'paid','returned'=>'declined'],
    ];

    public static function normalizeQueueFilters(array $in): array
    {
        $all=!empty($in['all']);
        $per=(int)($in['per_page']??25); $per=$all?2000:max(10,min(200,$per>0?$per:25));
        $date=static fn($v):string=>preg_match('/^\d{4}-\d{2}-\d{2}$/',(string)$v)?(string)$v:'';
        $status=strtolower(trim((string)($in['status']??'all')));
        return [
            'page'=>max(1,(int)($in['page']??1)),'per_page'=>$per,'all'=>$all,
            'app'=>isset(self::QUEUE_APPS[(string)($in['app']??'')])?(string)$in['app']:'all',
            'status'=>preg_match('/^[a-z]{3,24}$/',$status)?$status:'all',
            'method'=>(string)preg_replace('/[^a-z]/','',strtolower((string)($in['method']??''))),
            'search'=>mb_substr(trim((string)($in['search']??'')),0,80),
            'date_from'=>$date($in['date_from']??''),'date_to'=>$date($in['date_to']??''),
            'amount_min'=>max(0.0,(float)($in['amount_min']??0)),'amount_max'=>max(0.0,(float)($in['amount_max']??0)),
            'sort'=>in_array((string)($in['sort']??'when'),['when','amount','user','status','app'],true)?(string)($in['sort']??'when'):'when',
            'dir'=>strtolower((string)($in['dir']??'desc'))==='asc'?'asc':'desc',
        ];
    }

    public static function redeemQueue(array $in): array
    {
        // TON payouts the system wallet sent (2026-11-13) settle before the queue is read, so it shows them as they are.
        require_once dirname(__DIR__,2).'/shared/ton-payouts.php';
        try { waizTonSettle(); } catch (Throwable $e) { error_log('redeem queue TON settle: '.$e->getMessage()); }
        $f=self::normalizeQueueFilters($in);
        // Merging N sorted streams only ever needs the first (page*per_page)+1
        // of each, so no app is ever asked for more than the page can contain.
        $limit=(int)min(5000,$f['per_page']*$f['page']+1);
        $merged=[];$errors=[];$apps=[];$statusCounts=[];$total=0;$openValue=0.0;$openCount=0;
        foreach (self::QUEUE_APPS as $key=>$name) {
            $card=['key'=>$key,'name'=>$name,'open'=>0,'total'=>0,'value_php'=>0.0,'online'=>false];
            try {
                // Every app is counted so the four cards stay truthful even
                // while the operator is looking at one of them, but only the
                // selected app contributes rows, the paging total and the
                // status pills — otherwise the pager would promise pages of
                // rows the filter can never show.
                $shown=$f['app']==='all'||$f['app']===$key;
                $r=self::queueApp($key,$f,$limit,$shown);
                $card['online']=true;$card['open']=$r['open'];$card['total']=$r['app_total'];$card['value_php']=$r['open_value'];
                $openValue+=$r['open_value'];$openCount+=$r['open'];
                if ($shown) {
                    foreach ($r['statuses'] as $s=>$c) $statusCounts[$s]=($statusCounts[$s]??0)+$c;
                    $total+=$r['total'];
                    foreach ($r['rows'] as $row) $merged[]=$row;
                }
            } catch (Throwable $e) {
                // One dead app costs its own rows and nothing else: the queue
                // still has to settle the other three.
                $errors[]=$name.' is unreachable.'; error_log('redeem queue ('.$key.'): '.$e->getMessage());
            }
            $apps[$key]=$card;
        }
        $dir=$f['dir']==='asc'?1:-1;
        $cmp=match($f['sort']){
            'amount'=>static fn(array $a,array $b):int=>$a['php_value']<=>$b['php_value'],
            'user'  =>static fn(array $a,array $b):int=>strcasecmp($a['user'],$b['user']),
            'status'=>static fn(array $a,array $b):int=>strcmp($a['status'],$b['status']),
            'app'   =>static fn(array $a,array $b):int=>strcmp($a['app'],$b['app']),
            default =>static fn(array $a,array $b):int=>strcmp($a['at'],$b['at']),
        };
        usort($merged,static fn(array $a,array $b):int=>$dir*(($cmp($a,$b))?:strcmp($a['at'],$b['at'])));
        $pages=max(1,(int)ceil($total/max(1,$f['per_page'])));
        $page=min($f['page'],$pages);
        $slice=array_slice($merged,($page-1)*$f['per_page'],$f['per_page']);
        return ['success'=>true,'rows'=>array_values($slice),'total'=>$total,'page'=>$page,'pages'=>$pages,
                'per_page'=>$f['per_page'],'apps'=>$apps,'statuses'=>$statusCounts,'open'=>$openCount,
                'open_value_php'=>round($openValue,2),'errors'=>$errors,'filters'=>$f,
                // Whether "Send on TON" can be offered: the system wallet is connected AND Live (Pald Earn → Obsidian Mining).
                'ton'=>waizTonState()];
    }

    /**
     * Payout QR codes (2026-10-22). A request paid to a QR the player uploaded
     * carries that image, and the queue shows it instead of account details.
     * Looked up separately and guarded, so a database that has not received the
     * column yet still lists every request.
     */
    private static function queueAttachQr(string $key,PDO $db,array $rows): array
    {
        if (!$rows) return $rows;
        [$table,$col]=match($key){
            'waiz'=>['redeem_transactions','payout_qr'],'pald'=>['pe_redeem','qr_path'],'hear'=>['hf_redemptions','payout_qr'],
            'trace'=>['tr_redemptions','payout_qr'],'promo'=>['',''],'obs'=>['',''],default=>['',''],
        };
        if ($table==='') return $rows;
        require_once dirname(__DIR__,2).'/shared/payout-qr.php';
        try {
            $q=$db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
            $q->execute([$table,$col]);
            if (!$q->fetchColumn()) return $rows;
            $ids=array_values(array_unique(array_map(static fn(array $r):int=>(int)$r['id'],$rows)));
            $st=$db->prepare("SELECT id,{$col} qr FROM {$table} WHERE id IN (".implode(',',array_fill(0,count($ids),'?')).") AND {$col} IS NOT NULL AND {$col}<>''");
            $st->execute($ids);
            $map=[];foreach($st->fetchAll(PDO::FETCH_ASSOC)?:[] as $r)$map[(int)$r['id']]=(string)$r['qr'];
            foreach ($rows as &$row) {
                $url=isset($map[(int)$row['id']])?waizPayoutQrPublicUrl($map[(int)$row['id']]):'';
                $row['qr']=$url;
                if ($url!=='') $row['account']=WAIZ_PAYOUT_QR_LABEL;
            }
            unset($row);
        } catch (Throwable $e) { error_log('redeem queue qr ('.$key.'): '.$e->getMessage()); }
        if($key==='pald'){
            try{
                $ids=array_column($rows,'id');$q=$db->prepare('SELECT id,redeem_id,blue_micro,status,payment_ref,reason FROM pe_withdrawals_v2 WHERE redeem_id IN ('.implode(',',array_fill(0,count($ids),'?')).')');$q->execute($ids);
                $modern=[];foreach($q->fetchAll(PDO::FETCH_ASSOC) as $w)$modern[(int)$w['redeem_id']]=$w;
                foreach($rows as &$row)if(isset($modern[(int)$row['id']])){$w=$modern[(int)$row['id']];$row['withdrawal_id']=(int)$w['id'];$row['blue_micro']=(int)$w['blue_micro'];$row['withdrawal_status']=$w['status'];$row['payment_ref']=$w['payment_ref'];$row['note']=$w['reason'];$row['sealed']=empty($row['qr']);}
                unset($row);
            }catch(Throwable $e){error_log('redeem queue Blue metadata: '.$e->getMessage());}
        }
        return $rows;
    }

    /**
     * TON payouts the system wallet holds (2026-11-13): which rows it is sending (auto_ton) and how far (ton_state), so
     * the queue never offers a hand payout for money that may already be on its way. Guarded: without Pald Earn the
     * rows are returned untouched.
     */
    private static function queueAttachTon(string $key,PDO $db,array $rows): array
    {
        if(!$rows||!in_array($key,['waiz','pald','hear'],true))return $rows;
        require_once dirname(__DIR__,2).'/shared/ton-payouts.php';
        try{
            if(!waizTonPald())return $rows;
            $marks=[];
            if($key==='waiz'&&waizLearnifyTonColumn($db)){
                $ids=array_map(static fn(array $r):int=>(int)$r['id'],$rows);
                $q=$db->prepare('SELECT id,ton_job_id FROM redeem_transactions WHERE id IN ('.implode(',',array_fill(0,count($ids),'?')).') AND ton_job_id IS NOT NULL');
                $q->execute($ids);
                foreach($q->fetchAll(PDO::FETCH_ASSOC)?:[] as $m)$marks[(int)$m['id']]=(int)$m['ton_job_id'];
            }
            foreach($rows as &$row){
                if(strcasecmp((string)($row['method']??''),'TON')!==0)continue;
                [$app,$ref]=match($key){
                    'waiz'=>['learnify','learn-'.(int)$row['id']],
                    'pald'=>['paldearn',!empty($row['withdrawal_id'])?'paldw-'.(int)$row['withdrawal_id']:''],
                    default=>['hearnify','hf-'.(string)$row['ref']],
                };
                if($ref==='')continue;
                $job=\PaldEarn\TonJobService::get($app,$ref);
                $holding=$job&&in_array($job['status'],['queued','needs_funding','signing','confirming','uncertain','paid'],true);
                if($key==='waiz')$holding=$holding&&isset($marks[(int)$row['id']]);
                if($key==='pald')$holding=$holding&&($row['withdrawal_status']??'')==='processing';
                if($key==='hear')$holding=$holding&&!empty($row['auto_ton']);
                if($key==='waiz'&&!$job&&isset($marks[(int)$row['id']])){$row['auto_ton']=true;$row['ton_state']='queued';continue;}   // being handed over
                $row['auto_ton']=(bool)$holding;
                if($holding)$row['ton_state']=(string)$job['status'];
            }
            unset($row);
        }catch(Throwable $e){error_log('redeem queue TON ('.$key.'): '.$e->getMessage());}
        return $rows;
    }

    /**
     * Full payout destinations (owner, 2026-12-19: "please do not add like reveal full … easy to copy account number or
     * address and see user account name … both dashboards and manager in promoters"). Pald Earn Blue withdrawals,
     * Obsidian, Hearnify and Promoters keep the destination encrypted at rest; it is decrypted here, on the server, for the
     * rows being shown, so the queue, the review drawer, the CSV and the Promoters manager desk show the number to pay and
     * the name on the account with no separate reveal step. Nothing is written and encryption at rest is unchanged. A
     * destination this server cannot read stays masked, with dest_error saying why. Callers are admin-only (redeem_queue,
     * redeem_row, the page) or the manager desk (deskOpenRows, behind the manager's PIN and session).
     */
    private static function queueAttachDest(string $key,PDO $db,array $rows): array
    {
        if(!$rows||!in_array($key,['pald','obs','hear','promo'],true))return $rows;
        $fail='This server cannot read the saved destination (payout key missing or changed).';
        $in=static fn(array $ids):string=>implode(',',array_fill(0,count($ids),'?'));
        try{
            if($key==='hear'){
                if(!function_exists('hfAdminDecryptPayout'))require_once __DIR__.'/HearnifyRedemptionService.php';
                $refs=array_values(array_unique(array_filter(array_map(static fn(array $r):string=>(string)($r['ref']??''),$rows))));
                if(!$refs)return $rows;
                $q=$db->prepare('SELECT request_uuid,payout_encrypted FROM hf_redemptions WHERE request_uuid IN ('.$in($refs).')');
                $q->execute($refs);
                $sealed=[];foreach($q->fetchAll(PDO::FETCH_ASSOC)?:[] as $h)$sealed[(string)$h['request_uuid']]=(string)$h['payout_encrypted'];
                foreach($rows as &$row){
                    $plain=isset($sealed[(string)$row['ref']])?hfAdminDecryptPayout($sealed[(string)$row['ref']]):'';
                    if($plain===''){$row['dest_error']=$fail;continue;}
                    [$name,$acct,$label]=self::destSplit($plain);
                    if($name!=='')$row['account_name']=$name;
                    if(empty($row['qr'])&&$acct!==''&&strcasecmp($label,'QR code')!==0)$row['account']=$acct;
                    $row['sealed']=false;
                }
                unset($row);
            }elseif($key==='pald'){
                $ids=[];foreach($rows as $r)if(!empty($r['withdrawal_id']))$ids[]=(int)$r['withdrawal_id'];
                if(!$ids)return $rows;
                require_once dirname(__DIR__,2).'/paldearn/bootstrap.php';
                $q=$db->prepare('SELECT id,destination_cipher FROM pe_withdrawals_v2 WHERE id IN ('.$in($ids).')');
                $q->execute($ids);
                $ciphers=[];foreach($q->fetchAll(PDO::FETCH_ASSOC)?:[] as $w)$ciphers[(int)$w['id']]=(string)$w['destination_cipher'];
                foreach($rows as &$row){
                    $wid=(int)($row['withdrawal_id']??0);
                    if($wid<=0||!isset($ciphers[$wid]))continue;
                    $c=$ciphers[$wid];
                    // No sealed copy (a placeholder "method:GCash"): the request's own fields are all there is.
                    if($c===''||str_starts_with($c,'method:')){$row['sealed']=false;continue;}
                    try{$d=\PaldEarn\WalletService::decrypt($c);}catch(Throwable $e){$row['dest_error']=$fail;continue;}
                    $acct=trim((string)($d['account']??($d['address']??'')));$name=trim((string)($d['name']??''));
                    if(empty($row['qr'])&&$acct!=='')$row['account']=$acct;
                    if($name!=='')$row['account_name']=$name;
                    $row['sealed']=false;
                }
                unset($row);
            }elseif($key==='obs'){
                $ids=array_values(array_unique(array_map(static fn(array $r):int=>(int)($r['obs_id']??$r['id']),$rows)));
                require_once dirname(__DIR__,2).'/paldearn/bootstrap.php';
                $q=$db->prepare('SELECT id,address_cipher,memo_cipher FROM pe_obs_payouts WHERE id IN ('.$in($ids).')');
                $q->execute($ids);
                $map=[];foreach($q->fetchAll(PDO::FETCH_ASSOC)?:[] as $o)$map[(int)$o['id']]=$o;
                foreach($rows as &$row){
                    $o=$map[(int)($row['obs_id']??$row['id'])]??null;
                    if(!$o||(string)$o['address_cipher']==='')continue;
                    try{$d=\PaldEarn\WalletService::decrypt((string)$o['address_cipher']);}catch(Throwable $e){$row['dest_error']=$fail;continue;}
                    $ton=strtoupper((string)($row['method']??'TON'))==='TON';
                    $acct=trim((string)($ton?($d['address']??''):($d['account']??'')));$name=trim((string)($d['name']??''));
                    if(!$ton&&!empty($d['qr'])){
                        require_once dirname(__DIR__,2).'/shared/payout-qr.php';
                        $row['qr']=waizPayoutQrPublicUrl((string)$d['qr']);
                        if($row['qr']!=='')$row['account']=WAIZ_PAYOUT_QR_LABEL;
                    }
                    if(empty($row['qr'])&&$acct!=='')$row['account']=$acct;
                    if($name!=='')$row['account_name']=$name;
                    if((string)($o['memo_cipher']??'')!==''){
                        // A TON memo (exchange deposits need it): shown and copied beside the address.
                        try{$m=trim((string)(\PaldEarn\WalletService::decrypt((string)$o['memo_cipher'])['memo']??''));if($m!=='')$row['memo']=$m;}catch(Throwable $e){}
                    }
                    $row['sealed']=false;
                }
                unset($row);
            }else{
                $ids=array_values(array_unique(array_map(static fn(array $r):int=>(int)$r['id'],$rows)));
                $q=$db->prepare('SELECT id,account_enc FROM pm_payouts WHERE id IN ('.$in($ids).')');
                $q->execute($ids);
                $map=[];foreach($q->fetchAll(PDO::FETCH_ASSOC)?:[] as $p)$map[(int)$p['id']]=(string)$p['account_enc'];
                foreach($rows as &$row){
                    $enc=$map[(int)$row['id']]??'';
                    // Nothing sealed was saved (an old or demo row): only the masked copy exists, so say so.
                    if($enc===''){if(str_contains((string)($row['account']??''),'•')){$row['sealed']=true;$row['dest_error']='Only a masked copy of this account was saved. Ask the promoter for the full number.';}continue;}
                    $plain=trim(\Waiz\Promoters\App\Payouts::unseal($enc));
                    if($plain===''){$row['dest_error']=$fail;continue;}
                    $row['account']=$plain;
                    $row['sealed']=false;
                }
                unset($row);
            }
        }catch(Throwable $e){error_log('redeem queue destinations ('.$key.'): '.$e->getMessage());}
        return $rows;
    }

    /** Hearnify's sealed text "Account name: Juan\nGCash number: 0917…" → ['Juan', '0917…', 'GCash number']; any other
     *  text is the account itself. */
    private static function destSplit(string $plain): array
    {
        $plain=trim(str_replace("\r",'',$plain));
        if(!preg_match('/^Account name:[ \t]*(.*)$/mi',$plain,$n))return ['',$plain,''];
        $rest=trim((string)preg_replace('/^Account name:.*$/mi','',$plain));
        if(preg_match('/^([^:\n]{1,40}):[ \t]*(.+)$/m',$rest,$a))return [trim($n[1]),trim($a[2]),trim($a[1])];
        return [trim($n[1]),$rest,''];
    }

    /** One app's slice of the queue: its own SQL, its own database, its own failure. */
    private static function queueApp(string $key,array $f,int $limit,bool $wantRows): array
    {
        $db=match($key){
            'waiz'=>getDB(),
            'pald'=>self::paldDb(),
            'obs'=>self::paldDb(),
            'hear'=>(function_exists('hfHasDatabase')&&hfHasDatabase())?getHearnifyDB():throw new RuntimeException('Hearnify database is not configured.'),
            'trace'=>self::traceDb(),
            'promo'=>self::promoDb(),
            default=>throw new RuntimeException('Unknown app.'),
        };
        [$from,$select,$phpExpr,$search,$userExpr]=self::queueSpec($key,$db);
        $where=['1=1'];$params=[];
        $dateExpr=$key==='obs'?'DATE_ADD(r.created_at, INTERVAL 8 HOUR)':'r.created_at';
        if ($f['date_from']!=='') { $where[]=$dateExpr.' >= ?'; $params[]=$f['date_from'].' 00:00:00'; }
        if ($f['date_to']!=='')   { $where[]=$dateExpr.' <= ?'; $params[]=$f['date_to'].' 23:59:59'; }
        if ($f['method']!=='')    { $frag=self::queueMethodSql('r.method',$f['method'],$params); if($frag!=='')$where[]='('.$frag.')'; }
        if ($f['search']!=='')    { $like='%'.$f['search'].'%'; $ors=[]; foreach($search as $expr){$ors[]=$expr.' LIKE ?';$params[]=$like;} $where[]='('.implode(' OR ',$ors).')'; }
        // Amount bounds are always compared in PESOS, never against the raw
        // column: a USD row and a peso row are otherwise ranked as if $10 and
        // 10 pesos were the same money.
        if ($f['amount_min']>0) { $where[]=$phpExpr.' >= ?'; $params[]=$f['amount_min']; }
        if ($f['amount_max']>0) { $where[]=$phpExpr.' <= ?'; $params[]=$f['amount_max']; }
        $base=implode(' AND ',$where);

        $statuses=[];$appTotal=0;$open=0;$openValue=0.0;
        $q=$db->prepare("SELECT r.status s, COUNT(*) c, COALESCE(SUM({$phpExpr}),0) v FROM {$from} WHERE {$base} GROUP BY r.status");
        $q->execute($params);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC)?:[] as $row) {
            $s=strtolower((string)$row['s']);$c=(int)$row['c'];
            $statuses[$s]=($statuses[$s]??0)+$c;$appTotal+=$c;
            if ((self::QUEUE_STATUSES[$key][$s]??'')==='open') { $open+=$c; $openValue+=(float)$row['v']; }
        }
        $wanted=self::queueStatusesFor($key,$f['status']);
        $total=0; foreach ($wanted as $s) $total+=(int)($statuses[$s]??0);

        $rows=[];
        if ($wantRows && $wanted && $total>0) {
            $order=match($f['sort']){'amount'=>$phpExpr,'user'=>$userExpr,'status'=>'r.status',default=>'r.created_at'};
            $rowParams=$params; $marks=str_repeat('?,',count($wanted)-1).'?';
            foreach ($wanted as $s) $rowParams[]=$s;
            $sql="SELECT {$select} FROM {$from} WHERE {$base} AND r.status IN ({$marks}) ORDER BY {$order} ".strtoupper($f['dir']).", r.id ".strtoupper($f['dir'])." LIMIT ".$limit;
            $st=$db->prepare($sql);$st->execute($rowParams);
            $rows=self::queueAttachDest($key,$db,self::queueAttachTon($key,$db,self::queueAttachQr($key,$db,self::queueNormalize($key,$db,$st->fetchAll(PDO::FETCH_ASSOC)?:[]))));
        }
        return ['rows'=>$rows,'total'=>$total,'app_total'=>$appTotal,'open'=>$open,'open_value'=>round($openValue,2),'statuses'=>$statuses];
    }

    /** [from, select, php-equivalent expression, searchable expressions, user expression] */
    private static function queueSpec(string $key,PDO $db): array
    {
        if ($key==='waiz') {
            // Mirrors waizDashRedeemCurrencyForCountry(): an account stamped
            // with a non-Asian country holds USD in `pesos`, and older rows
            // have no currency column value at all.
            $rate=sprintf('%.6F',(float)(function_exists('waizDashIntlPhpPerUsd')?waizDashIntlPhpPerUsd():60));
            $asia=implode(',',array_map(static fn($c)=>"'".$c."'",defined('WAIZ_DASH_ASIA_COUNTRIES')?WAIZ_DASH_ASIA_COUNTRIES:['PH']));
            $cur="UPPER(COALESCE(NULLIF(r.currency,''),CASE WHEN u.geo_country IS NOT NULL AND u.geo_country<>'' AND UPPER(u.geo_country) NOT IN ({$asia}) THEN 'USD' ELSE 'PHP' END))";
            return [
                'redeem_transactions r LEFT JOIN users u ON u.id=r.user_id',
                "r.id,r.user_id,r.points,r.pesos,r.currency,r.status,r.method,r.acc_number,r.acc_name,r.created_at,r.admin_comment,u.username,u.geo_country,COALESCE(NULLIF(u.telegram_id,0),u.tg_user_id) tgid",
                "(CASE WHEN {$cur}='USD' THEN r.pesos*{$rate} ELSE r.pesos END)",
                ['u.username','CAST(r.user_id AS CHAR)','CAST(COALESCE(NULLIF(u.telegram_id,0),u.tg_user_id) AS CHAR)','r.acc_number','r.acc_name','r.method','CAST(r.id AS CHAR)','CAST(r.pesos AS CHAR)'],
                'u.username',
            ];
        }
        if ($key==='pald') {
            return [
                'pe_redeem r LEFT JOIN pe_users u ON u.id=r.user_id',
                "r.id,r.user_id,r.points,r.pesos,r.status,r.method,r.acc_number,r.acc_name,r.created_at,u.username,COALESCE(u.tg_id,0) tgid",
                'r.pesos',
                ['u.username','CAST(r.user_id AS CHAR)','CAST(COALESCE(u.tg_id,0) AS CHAR)','r.acc_number','r.acc_name','r.method','CAST(r.id AS CHAR)','CAST(r.pesos AS CHAR)'],
                'u.username',
            ];
        }
        if ($key==='obs') {
            $rate=sprintf('%.6F',(float)(function_exists('waizConvertToPhp')?waizConvertToPhp(1.0,'USD'):self::promoRate()));
            $php="(CASE WHEN UPPER(COALESCE(r.method,'TON'))='TON' THEN r.net_micro/1000000*{$rate} ELSE COALESCE(r.payout_minor,0)/100 END)";
            return [
                'pe_obs_payouts r LEFT JOIN pe_users u ON u.id=r.user_id',
                "r.id,r.public_id,r.user_id,r.units,r.gross_micro,r.fee_micro,r.net_micro,r.method,r.currency,r.payout_minor,r.status,r.address_masked,r.account_name,r.tx_hash,r.paid_by,r.last_error,DATE_ADD(r.created_at, INTERVAL 8 HOUR) created_at,COALESCE(u.username,'') username,COALESCE(u.tg_id,0) tgid,{$php} php_value",
                $php,
                ['u.username','CAST(r.user_id AS CHAR)','CAST(COALESCE(u.tg_id,0) AS CHAR)','r.public_id','r.address_masked','r.method','r.tx_hash','CAST(r.gross_micro AS CHAR)'],
                'u.username',
            ];
        }
        if ($key==='hear') {
            // hf_redemptions mixes currencies in one column, so summing it raw
            // and stamping the newest row's currency on the total (what the
            // exposure card used to do) states a number whose unit is a lie.
            // Every row is taken to pesos at the dashboard's own rates first.
            // Older Points withdrawals have no saved cash_amount/net_amount;
            // value those from the Hearnify point rate just as the app's feed
            // does, instead of presenting €0 / ₱0 for a real point request.
            require_once dirname(__DIR__,2).'/waiz-locale.php';
            $x='COALESCE(NULLIF(r.net_amount,0),NULLIF(r.cash_amount,0),0)';
            $feeX='COALESCE(r.fee_amount,0)';
            $storedPhp=$x;
            $feePhp=$feeX;
            try {
                $cases='';$feeCases='';
                foreach ($db->query("SELECT DISTINCT UPPER(COALESCE(NULLIF(currency_code,''),'PHP')) c FROM hf_redemptions")->fetchAll(PDO::FETCH_COLUMN)?:[] as $code) {
                    $code=(string)$code;
                    if ($code==='PHP'||!preg_match('/^[A-Z]{3}$/',$code)) continue;
                    $rate=function_exists('waizConvertToPhp')?waizConvertToPhp(1.0,$code):0.0;
                    if ($rate>0) {
                        $quoted=$db->quote($code);$sqlRate=sprintf('%.8F',$rate);
                        $cases.=' WHEN '.$quoted.' THEN '.$x.'*'.$sqlRate;
                        $feeCases.=' WHEN '.$quoted.' THEN '.$feeX.'*'.$sqlRate;
                    }
                }
                if ($cases!=='') {
                    $currency="UPPER(COALESCE(NULLIF(r.currency_code,''),'PHP'))";
                    $storedPhp="(CASE {$currency}{$cases} ELSE {$x} END)";
                    $feePhp="(CASE {$currency}{$feeCases} ELSE {$feeX} END)";
                }
            } catch (Throwable $e) { /* one currency or none: the raw amount is already pesos */ }
            $pointsRate=sprintf('%.8F',self::hearnifyPointsPerPhp($db));
            $pointsPhp="ROUND(COALESCE(r.points,0)/{$pointsRate},2)";
            $estimatedPhp="GREATEST(0,{$pointsPhp}-{$feePhp})";
            $php="(CASE WHEN {$x}>0 THEN {$storedPhp} WHEN COALESCE(r.points,0)>0 THEN {$estimatedPhp} ELSE 0 END)";
            return [
                'hf_redemptions r LEFT JOIN hf_users u ON u.id=r.user_id',
                "r.id,r.user_id,r.points,r.cash_amount,r.fee_amount,r.net_amount,r.currency_code,r.status,r.method,r.payout_masked,r.request_uuid,r.admin_note,r.created_at,COALESCE(NULLIF(u.username,''),u.first_name) username,u.telegram_id tgid,{$php} php_value",
                $php,
                ["COALESCE(NULLIF(u.username,''),u.first_name)",'CAST(r.user_id AS CHAR)','CAST(u.telegram_id AS CHAR)','r.payout_masked','r.method','r.request_uuid','CAST(r.cash_amount AS CHAR)'],
                "COALESCE(NULLIF(u.username,''),u.first_name)",
            ];
        }
        if ($key==='promo') {
            // Promoters payouts (rebuilt 2026-11-19): the automatic 15-day payouts in US micro-dollars (pm_payouts).
            // They are paid, marked paid with the transfer reference, or returned in Promoters › Payouts — this lane
            // lists them so the company-wide queue stays complete. created_at is stored UTC; Manila like every queue.
            $rate=self::promoRate();
            return [
                "(SELECT p.id,CONCAT('PM-',p.id) AS public_id,p.member_id AS user_id,p.status,p.method,p.amount_micro,p.account_mask,
                         p.account_name,p.flags,p.reference,p.note,p.cycle,DATE_ADD(p.created_at, INTERVAL 8 HOUR) AS created_at,
                         m.first_name,m.tg_username,m.telegram_id
                    FROM pm_payouts p LEFT JOIN pm_members m ON m.id=p.member_id) r",
                'r.*',
                "(r.amount_micro/1000000*{$rate})",
                ["COALESCE(r.tg_username,'')","COALESCE(r.first_name,'')",'CAST(r.telegram_id AS CHAR)','r.public_id','r.account_mask','r.method','CAST(r.user_id AS CHAR)','CAST(r.amount_micro/1000000 AS CHAR)'],
                "COALESCE(NULLIF(r.tg_username,''),r.first_name)",
            ];
        }
        return [
            'tr_redemptions r LEFT JOIN tr_users u ON u.id=r.user_id',
            "r.id,r.user_id,r.points,r.gross_php,r.fee_php,r.net_php,r.status,r.method,r.payout_masked,r.request_key,r.created_at,u.username,u.telegram_id tgid",
            'r.net_php',
            ['u.username','CAST(r.user_id AS CHAR)','CAST(u.telegram_id AS CHAR)','r.payout_masked','r.method','r.request_key','CAST(r.net_php AS CHAR)'],
            'u.username',
        ];
    }

    private static function queueNormalize(string $key,PDO $db,array $rows): array
    {
        $out=[];
        if ($key==='waiz' && function_exists('waizDashAnnotateRedeemRows')) {
            // Labels each row with the currency its `pesos` column really holds
            // and re-prices stale pending rows; without it an international
            // request renders with a peso sign at a 1:1 value.
            try { $rows=waizDashAnnotateRedeemRows($db,$rows); } catch (Throwable $e) { error_log('redeem queue annotate: '.$e->getMessage()); }
        }
        // The cash the request took, in the app's own unit (owner, 2026-11-26: "display in redeem request … like 500
        // hearncash and not only ₱300"). Hearn Cash is stored in pesos: the ledger debit of the withdrawal ÷ ₱0.06.
        // Waiz Cash withdrawals record their units in waiz_wc_withdrawals. Points cash-outs have neither.
        $cashUnits=[];
        try {
            if ($key==='hear' && $rows) {
                $refs=[];
                foreach ($rows as $r) if ((int)($r['points']??0)===0 && !empty($r['request_uuid'])) $refs['hearn-wd-'.substr((string)$r['request_uuid'],0,16)]=(string)$r['request_uuid'];
                if ($refs) {
                    $q=$db->prepare("SELECT reference_id,amount FROM hf_cash_ledger WHERE event_type='hearn_withdraw' AND direction='debit' AND reference_id IN (".implode(',',array_fill(0,count($refs),'?')).')');
                    $q->execute(array_keys($refs));
                    foreach ($q->fetchAll(PDO::FETCH_ASSOC)?:[] as $l) {
                        $php=(float)$l['amount'];
                        if (isset($refs[$l['reference_id']]) && $php>0) $cashUnits[$refs[$l['reference_id']]]=(int)round(function_exists('waizCashUnitsForPhp')?waizCashUnitsForPhp($php):$php/0.06);
                    }
                }
            } elseif ($key==='waiz' && $rows) {
                $ids=array_values(array_unique(array_map(static fn($r)=>(int)$r['id'],$rows)));
                $q=$db->prepare('SELECT redeem_tx_id,wc FROM waiz_wc_withdrawals WHERE redeem_tx_id IN ('.implode(',',array_fill(0,count($ids),'?')).')');
                $q->execute($ids);
                foreach ($q->fetchAll(PDO::FETCH_ASSOC)?:[] as $w) if ((float)$w['wc']>0) $cashUnits[(string)(int)$w['redeem_tx_id']]=(int)round((float)$w['wc']);
            }
        } catch (Throwable $e) { error_log('redeem queue cash units: '.$e->getMessage()); }
        foreach ($rows as $r) {
            $status=strtolower((string)($r['status']??''));
            $row=['app'=>$key,'id'=>(int)$r['id'],'user_id'=>(int)$r['user_id'],'telegram_id'=>(int)($r['tgid']??0),
                  'user'=>trim((string)($r['username']??'')),'points'=>(float)($r['points']??0),
                  'status'=>$status,'bucket'=>self::QUEUE_STATUSES[$key][$status]??'open',
                  'method'=>(string)($r['method']??''),'method_key'=>function_exists('waizWalletMethodKey')?waizWalletMethodKey((string)($r['method']??'')):'wallet',
                  'at'=>(string)($r['created_at']??''),'sealed'=>false,'row_key'=>''];
            if ($key==='waiz') {
                $row+=['ref'=>(string)$r['id'],'amount'=>(float)$r['pesos'],'fee'=>0.0,'net'=>(float)$r['pesos'],
                       'currency'=>strtoupper((string)($r['currency']?:'PHP')),'php_value'=>(float)($r['php_value']??$r['pesos']),
                       'account'=>(string)($r['acc_number']??''),'account_name'=>(string)($r['acc_name']??''),
                       'note'=>(string)($r['admin_comment']??''),
                       'cash_units'=>$cashUnits[(string)(int)$r['id']]??0,'cash_name'=>'Waiz Cash'];
            } elseif ($key==='pald') {
                $row['row_key']='paldearn:'.(int)$r['id'];
                $gameKey=strtolower((string)($r['method']??''));if(in_array($gameKey,['mlbb','codm','roblox'],true))$row['method_key']=$gameKey;
                $row+=['ref'=>(string)$r['id'],'amount'=>(float)$r['pesos'],'fee'=>0.0,
                       'net'=>(float)$r['pesos'],'currency'=>'PHP','php_value'=>round((float)$r['pesos'],2),
                       'account'=>(string)($r['acc_number']??''),'account_name'=>(string)($r['acc_name']??''),'note'=>''];
            } elseif ($key==='obs') {
                $ton=strtoupper((string)($r['method']??'TON'))==='TON';
                $rate=(float)(function_exists('waizConvertToPhp')?waizConvertToPhp(1.0,'USD'):self::promoRate());
                $amount=$ton?(float)$r['gross_micro']/1e6:(float)($r['payout_minor']??0)/100;
                $net=$ton?(float)$r['net_micro']/1e6:$amount;
                $row['row_key']='obsidian:'.(int)$r['id'];
                $row['sealed']=true;
                $row+=['ref'=>(string)$r['public_id'],'amount'=>$amount,'fee'=>$ton?(float)$r['fee_micro']/1e6:0.0,
                       'net'=>$net,'currency'=>$ton?'USDT':'PHP','php_value'=>$ton?round($net*$rate,2):round($net,2),
                       'account'=>(string)($r['address_masked']??''),'account_name'=>(string)($r['account_name']??''),
                       'note'=>(string)($r['last_error']??''),'obs_id'=>(int)$r['id'],'obs_units'=>(int)$r['units'],
                       'payment_ref'=>(string)($r['tx_hash']??''),'paid_by'=>(string)($r['paid_by']??'')];
            } elseif ($key==='promo') {
                // Shown with its masked destination; the full account, payment and return live in Promoters › Payouts.
                $handle=trim((string)($r['tg_username']??''));
                $row['user']=$handle!==''?'@'.$handle:trim((string)($r['first_name']??''));
                $row['telegram_id']=(int)($r['telegram_id']??0);
                $row['promo_state']=(string)$r['status'];
                $row['provider']='manual';
                $usd=round((int)$r['amount_micro']/1000000,2);
                $row+=['ref'=>(string)$r['public_id'],'amount'=>$usd,'fee'=>0.0,'net'=>$usd,'currency'=>'USD','principal_usd'=>$usd,
                       'php_value'=>round((int)$r['amount_micro']/1000000*(float)self::promoRate(),2),
                       'account'=>(string)($r['account_mask']??''),'account_name'=>(string)($r['account_name']??''),
                       'note'=>(string)($r['note']??''),'payment_ref'=>(string)($r['reference']??'')];
            } elseif ($key==='hear') {
                $currency=strtoupper((string)($r['currency_code']?:'PHP'));
                $gross=(float)($r['cash_amount']??0);
                $netStored=(float)($r['net_amount']??0);
                $phpValue=(float)($r['php_value']??0);
                $points=(int)($r['points']??0);
                $fee=(float)($r['fee_amount']??0);
                $estimated=false;
                if ($gross<=0 && $netStored>0) $gross=$netStored+$fee;
                if ($gross<=0 && $netStored<=0 && $points>0) {
                    $grossPhp=round($points/self::hearnifyPointsPerPhp($db),2);
                    $feePhp=function_exists('waizConvertToPhp')?waizConvertToPhp($fee,$currency):$fee;
                    $phpValue=max(0.0,$grossPhp-$feePhp);
                    // Historical rows are valuations, not a new payout quote:
                    // retain cents for EUR/USD estimates instead of applying
                    // today's whole-unit payout step to an amount never stored.
                    $gross=self::hearnifyLocalAmount($grossPhp,$currency);
                    $estimated=true;
                }
                $net=$netStored>0?$netStored:($estimated?max(0.0,$gross-$fee):$gross);
                if ($phpValue<=0 && $net>0) $phpValue=function_exists('waizConvertToPhp')?waizConvertToPhp($net,$currency):$net;
                $row['sealed']=true;
                $row+=['ref'=>(string)$r['request_uuid'],'amount'=>$gross,'fee'=>$fee,
                       'net'=>$net,'currency'=>$currency,
                       'php_value'=>round($phpValue,2),'amount_estimated'=>$estimated,
                       'account'=>(string)($r['payout_masked']??''),'account_name'=>'','note'=>(string)($r['admin_note']??''),
                       // Withdraw now sent by the system wallet (2026-11-13): it is paid — or returned — automatically.
                       'auto_ton'=>str_starts_with((string)($r['admin_note']??''),'Automatic TON payout'),
                       // No ledger link (older requests): a peso request took exactly its gross in Hearn Cash.
                       'cash_units'=>$cashUnits[(string)$r['request_uuid']]??($points===0&&$currency==='PHP'&&$gross>0&&!$estimated?(int)round($gross/0.06):0),'cash_name'=>'Hearn Cash'];
            } else {
                $row['sealed']=true;
                $row+=['ref'=>(string)$r['request_key'],'amount'=>(float)$r['gross_php'],'fee'=>(float)($r['fee_php']??0),
                       'net'=>(float)$r['net_php'],'currency'=>'PHP','php_value'=>round((float)$r['net_php'],2),
                       'account'=>(string)($r['payout_masked']??''),'account_name'=>'','note'=>''];
            }
            $out[]=$row;
        }
        return $out;
    }

    /** Hearnify's saved coin-to-peso rate, with the app's documented default. */
    private static function hearnifyPointsPerPhp(PDO $db): float
    {
        static $cache=[];
        $id=spl_object_id($db);
        if(isset($cache[$id]))return $cache[$id];
        try{
            $q=$db->prepare("SELECT setting_value FROM hf_reward_settings WHERE setting_key='ph_points_per_php' LIMIT 1");
            $q->execute();$value=$q->fetchColumn();
            if(is_numeric($value)&&(float)$value>0)return $cache[$id]=max(0.01,(float)$value);
        }catch(Throwable $e){}
        return $cache[$id]=1500.0;
    }

    /** Exact two-decimal estimate for an old points-only request. */
    private static function hearnifyLocalAmount(float $php,string $currency): float
    {
        if(function_exists('waizCurrency')){
            $cur=waizCurrency($currency);
            return round(max(0.0,$php)*(float)($cur['rate']??1),2);
        }
        return round(max(0.0,$php),2);
    }

    /** The literal statuses this app can be in for a friendly bucket or an exact status. */
    private static function queueStatusesFor(string $app,string $want): array
    {
        $map=self::QUEUE_STATUSES[$app]??[];
        if ($want===''||$want==='all') return array_keys($map);
        if (in_array($want,['open','paid','declined'],true)) return array_keys(array_filter($map,static fn(string $b):bool=>$b===$want));
        return isset($map[$want])?[$want]:[];
    }

    /* The method column holds free text ("GoTyme Bank", "paymaya", "gcash"),
       so the filter matches the same way waizWalletMethodKey() buckets it. */
    private static function queueMethodSql(string $col,string $key,array &$params): string
    {
        $like=['gcash'=>'%gcash%','maya'=>'%maya%','paypal'=>'%paypal%','gotyme'=>'%gotyme%'];
        if (isset($like[$key])) { $params[]=$like[$key]; return "LOWER({$col}) LIKE ?"; }
        if ($key==='ton')  { $params[]='ton%'; return "LOWER({$col}) LIKE ?"; }
        // "GoTyme Bank" contains "bank", so a plain bank filter would swallow it.
        if ($key==='bank') { $params[]='%bank%'; $params[]='%gotyme%'; return "LOWER({$col}) LIKE ? AND LOWER({$col}) NOT LIKE ?"; }
        if ($key==='wallet') {
            $parts=[];
            foreach (['%gcash%','%maya%','%paypal%','%gotyme%','%bank%','ton%'] as $p) { $parts[]="LOWER({$col}) NOT LIKE ?"; $params[]=$p; }
            return implode(' AND ',$parts);
        }
        return '';
    }

    /** Open requests of one app for the Promoters manager desk (ManagerDeskService, 2026-11-27): the queue's own SQL,
        filters and row shape, read-only. */
    public static function deskOpenRows(string $app,array $f,int $limit): array
    {
        if(!in_array($app,['waiz','pald','hear'],true))throw new DomainException('Unknown app.');
        return self::queueApp($app,$f,max(1,min(500,$limit)),true)['rows'];
    }

    /* ------------------------------------------------ one row, in full ---- */
    /**
     * Everything the operator needs before releasing money: who the member is,
     * what they still hold, what they have already been paid, and the payout
     * destination — in full, with the account name (queueAttachDest, 2026-12-19).
     */
    public static function redeemRow(string $app,string $ref): array
    {
        if (!isset(self::QUEUE_APPS[$app])) throw new DomainException('Unknown app.');
        $db=match($app){
            'waiz'=>getDB(),'pald'=>self::paldDb(),
            'obs'=>self::paldDb(),
            'hear'=>(function_exists('hfHasDatabase')&&hfHasDatabase())?getHearnifyDB():throw new DomainException('Hearnify database is not configured.'),
            'trace'=>self::traceDb(),
            'promo'=>self::promoDb(),
        };
        [$from,$select]=self::queueSpec($app,$db);
        $idCol=match($app){'hear'=>'r.request_uuid','trace'=>'r.request_key','promo'=>'r.public_id','obs'=>'r.public_id',default=>'r.id'};
        $st=$db->prepare("SELECT {$select} FROM {$from} WHERE {$idCol}=? LIMIT 1");
        $st->execute([$ref]);
        $found=$st->fetchAll(PDO::FETCH_ASSOC)?:[];
        if (!$found) throw new DomainException('That request is no longer in the queue.');
        $row=self::queueAttachDest($app,$db,self::queueAttachQr($app,$db,self::queueNormalize($app,$db,$found)))[0];
        $row['app_name']=self::QUEUE_APPS[$app];
        $row['history']=self::redeemHistory($app,$db,(int)$row['user_id'],$row['ref']);
        try {
            $row['member']=$app==='promo'
                ? self::promoWallet($db,(int)$row['user_id'])
                : self::account(match($app){'waiz'=>'learnify','pald'=>'paldearn','obs'=>'paldearn','hear'=>'hearnify','trace'=>'tracearn'},(int)$row['user_id']);
        } catch (Throwable $e) { $row['member']=null; }
        return ['success'=>true,'row'=>$row];
    }

    /** A Promoters member's wallet in US dollars (the rebuilt programme's ledger). */
    private static function promoWallet(PDO $db,int $memberId): array
    {
        require_once dirname(__DIR__,2).'/promoters/bootstrap.php';
        $b=\Waiz\Promoters\App\Ledger::balances($memberId);
        $usd=static fn(int $m):string=>'$'.number_format($m/1000000,2);
        return ['wallet_text'=>$usd($b['available']).' available · '.$usd($b['hold']).' on hold · '.$usd($b['withdrawn']).' paid so far',
            'earned_text'=>$usd($b['earned']).' earned from clips, invites and missions'];
    }

    /** What this member has already been paid in this app, newest first. */
    private static function redeemHistory(string $app,PDO $db,int $uid,string $skipRef): array
    {
        if ($uid<1) return [];
        $sql=match($app){
            'waiz' =>"SELECT id ref,pesos amount,COALESCE(NULLIF(currency,''),'PHP') cur,status,created_at FROM redeem_transactions WHERE user_id=? ORDER BY id DESC LIMIT 8",
            'pald' =>"SELECT id ref,pesos amount,'PHP' cur,status,created_at FROM pe_redeem WHERE user_id=? ORDER BY id DESC LIMIT 8",
            'obs'  =>"SELECT public_id ref,CASE WHEN UPPER(COALESCE(method,'TON'))='TON' THEN net_micro/1000000 ELSE COALESCE(payout_minor,0)/100 END amount,CASE WHEN UPPER(COALESCE(method,'TON'))='TON' THEN 'USDT' ELSE 'PHP' END cur,status,DATE_ADD(created_at, INTERVAL 8 HOUR) created_at FROM pe_obs_payouts WHERE user_id=? ORDER BY id DESC LIMIT 8",
            'hear' =>"SELECT request_uuid ref,COALESCE(NULLIF(net_amount,0),NULLIF(cash_amount,0),0) amount,COALESCE(NULLIF(currency_code,''),'PHP') cur,points,status,created_at FROM hf_redemptions WHERE user_id=? ORDER BY id DESC LIMIT 8",
            'trace'=>"SELECT request_key ref,net_php amount,'PHP' cur,status,created_at FROM tr_redemptions WHERE user_id=? ORDER BY id DESC LIMIT 8",
            'promo'=>"SELECT CONCAT('PM-',id) ref,amount_micro/1000000 amount,'USD' cur,status,DATE_ADD(created_at, INTERVAL 8 HOUR) created_at FROM pm_payouts WHERE member_id=? ORDER BY id DESC LIMIT 8",
        };
        try {
            $st=$db->prepare($sql);$st->execute([$uid]);
            $out=[];
            foreach ($st->fetchAll(PDO::FETCH_ASSOC)?:[] as $h) {
                if ((string)$h['ref']===$skipRef) continue;
                $amount=(float)$h['amount'];$currency=strtoupper((string)$h['cur']);
                if($app==='hear'&&$amount<=0&&(int)($h['points']??0)>0){
                    $php=round((int)$h['points']/self::hearnifyPointsPerPhp($db),2);
                    $amount=self::hearnifyLocalAmount($php,$currency);
                }
                $out[]=['ref'=>(string)$h['ref'],'amount'=>$amount,'currency'=>$currency,
                        'status'=>strtolower((string)$h['status']),'at'=>(string)$h['created_at']];
            }
            return $out;
        } catch (Throwable $e) { return []; }
    }

    /* ================= PaldEarn: ONE settle path, not two =================
       dashboard/apps/paldearn/redemptions.php posts to api/paldearn.php while
       the company queue posts to legacy.php's update_redeem, and only the
       second one ever told the player. Both entry points call this now, so
       whether a PaldEarn player hears about their own payout no longer
       depends on which dashboard page the operator happened to be on.
       $actor (2026-11-27): who settles it in the audit — 'manager:<id>' from the Promoters manager desk. */
    public static function settlePaldearnRedemption(int $id,string $status,string $comment='',string $paymentRef='',string $actor='admin:company'): array
    {
        require_once dirname(__DIR__,2).'/paldearn/bootstrap.php';
        if($id<1)throw new DomainException('Invalid redemption action.');
        // Schema changes must finish before opening the payout transaction.
        \PaldEarn\Schema::ensure();
        $modern=\PaldEarn\DB::one('SELECT id,status FROM pe_withdrawals_v2 WHERE redeem_id=?',[$id]);
        if($modern){
            $decision=strtolower(trim($status));$paymentRef=trim($paymentRef);
            /* Send on TON (owner, 2026-11-13: "the admin approves and the system wallet sends it automatically"): approve as
               usual (the approval receipts go out), then the system wallet takes it. If it cannot, it stays approved for a
               hand payout. */
            if($decision==='ton_send'){
                require_once dirname(__DIR__,2).'/shared/ton-payouts.php';
                $now=\PaldEarn\DB::tx(function()use($id,$comment){
                    $w=\PaldEarn\DB::one('SELECT * FROM pe_withdrawals_v2 WHERE redeem_id=? FOR UPDATE',[$id]);
                    $wid=(int)$w['id'];$current=$w['status'];$reason=mb_substr(trim($comment),0,500)?:'Your withdrawal is approved.';
                    if($current==='requested'){\PaldEarn\WalletService::transition($wid,'under_review','',$reason,'admin:company');$current='under_review';}
                    if($current==='under_review'){\PaldEarn\WalletService::transition($wid,'approved','',$reason,'admin:company');$current='approved';}
                    return $current;
                });
                \PaldEarn\BotService::kick();
                if($now!=='approved')return ['success'=>false,'message'=>'Only a withdrawal waiting for approval can be sent on TON.'];
                $send=\PaldEarn\WalletService::sendOnTon((int)$modern['id'],'admin:company');
                if(empty($send['ok']))return ['success'=>false,'auto'=>false,'status'=>'approved','message'=>'Approved — but the system wallet could not take it: '.$send['reason'].'. Send it by hand, then add the transfer reference.'];
                waizTonKick();
                return ['success'=>true,'auto'=>true,'status'=>'processing','usdt'=>$send['usdt'],'message'=>'Approved — the system wallet is sending '.$send['usdt'].' USDT on TON.'];
            }
            // A withdrawal the system wallet holds: a job not sent yet is taken back first; one on its way refuses this.
            if(in_array($decision,['declined','rejected'],true)||$paymentRef!==''){
                $why=\PaldEarn\WalletService::tonRelease((int)$modern['id']);
                if($why!=='')return ['success'=>false,'message'=>$why];
            }
            $result=\PaldEarn\DB::tx(function()use($id,$decision,$comment,$paymentRef,$actor){
                $w=\PaldEarn\DB::one('SELECT * FROM pe_withdrawals_v2 WHERE redeem_id=? FOR UPDATE',[$id]);
                $wid=(int)$w['id'];$current=$w['status'];$reason=mb_substr(trim($comment),0,500)?:(in_array($decision,['declined','rejected'],true)?'Your withdrawal was declined.':'Your withdrawal is approved.');
                if(in_array($decision,['declined','rejected'],true)){
                    if($current==='rejected')return ['success'=>true,'status'=>'rejected','message'=>'Already declined and refunded.'];
                    // An automatic TON payout taken back before it was sent (tonRelease above): failed, then the Blue returns once.
                    if(in_array($current,['processing','failed'],true)&&!empty($w['ton_job_id'])){
                        if($current==='processing')\PaldEarn\WalletService::transition($wid,'failed','',$reason,$actor);
                        return ['success'=>true,'message'=>'Declined; held Blue refunded once.']+\PaldEarn\WalletService::transition($wid,'refunded','',$reason,$actor,true);
                    }
                    return ['success'=>true,'message'=>'Declined; held Blue refunded once.']+\PaldEarn\WalletService::transition($wid,'rejected','',$reason,$actor);
                }
                if(!in_array($decision,['approved','success','paid'],true))throw new DomainException('Invalid redemption action.');
                if($current==='paid'){
                    if($paymentRef!==''&&$paymentRef!==$w['payment_ref'])throw new DomainException('This payout already has a different payment reference.');
                    return ['success'=>true,'status'=>'paid','message'=>'This payout is already settled.'];
                }
                if(!in_array($current,['requested','under_review','approved','processing','failed'],true))throw new DomainException('This withdrawal cannot be approved.');
                // An automatic TON payout that stopped before sending: paid by hand with its reference (or declined to refund).
                if($current==='failed'){
                    if($paymentRef==='')throw new DomainException('This TON payout was not sent. Enter the reference of a payment you sent by hand, or decline it to return the Blue.');
                    \PaldEarn\WalletService::transition($wid,'processing','',$reason,$actor);$current='processing';
                }
                if($current==='requested'){\PaldEarn\WalletService::transition($wid,'under_review','',$reason,$actor);$current='under_review';}
                if($current==='under_review'){\PaldEarn\WalletService::transition($wid,'approved','',$reason,$actor);$current='approved';}
                if($paymentRef==='')return ['success'=>true,'status'=>'approved','message'=>'Approved and queued for payment. Add the transfer reference after sending payment.'];
                if($current==='approved')\PaldEarn\WalletService::transition($wid,'processing','',$reason,$actor);
                return ['success'=>true,'message'=>'Payment recorded. Player and channel receipts are queued.']+\PaldEarn\WalletService::transition($wid,'paid',$paymentRef,$reason,$actor);
            });
            \PaldEarn\BotService::kick();return $result;
        }
        $status=strtolower(trim($status));
        if ($status==='approved') $status='success';
        if ($id<1||!in_array($status,['success','declined'],true)) throw new DomainException('Invalid redemption action.');
        $comment=mb_substr(trim($comment),0,500);
        $pe=self::paldDb();
        $pe->beginTransaction();
        try {
            $st=$pe->prepare('SELECT * FROM pe_redeem WHERE id=? FOR UPDATE');$st->execute([$id]);
            $row=$st->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new DomainException('Redemption not found.');
            if (strtolower((string)$row['status'])===$status) {
                $pe->commit();
                return ['success'=>true,'status'=>$status,'message'=>$status==='success'?'Withdrawal already approved.':'Withdrawal already declined and refunded.'];
            }
            if (strtolower((string)$row['status'])!=='pending') throw new DomainException('This redemption was already processed.');
            $pe->prepare("UPDATE pe_redeem SET status=?,updated_at=NOW() WHERE id=? AND status='pending'")->execute([$status,$id]);
            if ($status==='declined') {
                $pe->prepare('UPDATE pe_users SET points=points+? WHERE id=?')->execute([(int)$row['points'],(int)$row['user_id']]);
                $pe->prepare("INSERT INTO pe_log(user_id,type,points,note,created_at) VALUES(?,'redeem_refund',?,?,NOW())")
                   ->execute([(int)$row['user_id'],(int)$row['points'],mb_substr($comment!==''?$comment:'Redeem declined by admin',0,160)]);
            }
            $pe->commit();
        } catch (Throwable $e) { if ($pe->inTransaction()) $pe->rollBack(); throw $e; }
        // After the commit: a Telegram failure must never undo a settled payout
        // or an issued refund.
        try {
            $who=$pe->prepare('SELECT username,geo_country FROM pe_users WHERE id=?');
            $who->execute([(int)$row['user_id']]);
            $u=$who->fetch(PDO::FETCH_ASSOC)?:[];
            if (function_exists('sendTelegramRedeemReceipt')) sendTelegramRedeemReceipt([
                'id'=>$id,'user_id'=>(int)$row['user_id'],'username'=>(string)($u['username']??''),
                'pesos'=>(float)($row['pesos']??0),'currency'=>'PHP','geo_country'=>(string)($u['geo_country']??''),
                'method'=>(string)($row['method']??''),'account'=>(string)($row['acc_number']??''),
                'admin_comment'=>$comment,
            ],$status==='declined'?'declined':'approved','pald');
        } catch (Throwable $e) { error_log('PaldEarn redeem receipt: '.$e->getMessage()); }
        return ['success'=>true,'message'=>$status==='success'?'Redemption marked paid.':'Redemption declined and points refunded.','status'=>$status];
    }
}
