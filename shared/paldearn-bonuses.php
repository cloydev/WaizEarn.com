<?php
declare(strict_types=1);

require_once __DIR__.'/app-dbs.php';

/** Learnify owns campaigns and proof review. Telegram IDs connect accounts; IDs never cross databases. */
final class WaizPaldearnBonuses {
    public static function ensure(PDO $db): void {
        static $ready=[];$key=spl_object_id($db);if(isset($ready[$key]))return;
        if($db->inTransaction())throw new LogicException('Bonus setup must precede transactions.');
        if(!$db->query("SHOW COLUMNS FROM waiz_custom_bonuses LIKE 'paldearn_enabled'")->fetch()){
            try{$db->exec('ALTER TABLE waiz_custom_bonuses ADD COLUMN paldearn_enabled TINYINT NOT NULL DEFAULT 0');}
            catch(PDOException $e){if((int)($e->errorInfo[1]??0)!==1060)throw $e;}
        }
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_paldearn_bonus_submissions (
            bonus_id INT NOT NULL, telegram_id BIGINT NOT NULL, paldearn_user_id BIGINT NOT NULL,
            learnify_user_id INT NOT NULL DEFAULT 0, proof_id INT NULL, player_name VARCHAR(120) NOT NULL,
            reward_gold_milli BIGINT NOT NULL, status VARCHAR(16) NOT NULL DEFAULT 'pending',
            acknowledged_at DATETIME NULL, delivered_proof_id INT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY(bonus_id,telegram_id), UNIQUE KEY proof(proof_id), KEY player(telegram_id,status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $ready[$key]=true;
    }
    public static function main(): PDO {
        $db=waizMainPdo();if(!$db)throw new DomainException('Bonus offers are temporarily unavailable. Please retry.');
        self::ensure($db);return $db;
    }
    private static function one(PDO $db,string $sql,array $args=[]): array {
        $q=$db->prepare($sql);$q->execute($args);return $q->fetch(PDO::FETCH_ASSOC)?:[];
    }
    public static function learnifyUser(PDO $db,int $tg): int {
        if($tg<=0)return 0;
        return (int)(self::one($db,'SELECT id FROM users WHERE telegram_id=? OR tg_user_id=? ORDER BY id DESC LIMIT 1',[$tg,$tg])['id']??0);
    }
    public static function learnifyStatuses(PDO $db,int $uid): array {
        self::ensure($db);
        $u=self::one($db,'SELECT telegram_id,tg_user_id FROM users WHERE id=?',[$uid]);
        $tg=(int)(($u['telegram_id']??0)?:($u['tg_user_id']??0));if($tg<=0)return [];
        $q=$db->prepare('SELECT bonus_id,status FROM waiz_paldearn_bonus_submissions WHERE telegram_id=?');$q->execute([$tg]);
        return $q->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    public static function state(int $uid): array {
        $p=\PaldEarn\DB::profile($uid);$tg=(int)$p['tg_id'];if($tg<=0)return ['cards'=>[]];
        $db=self::main();self::deliver($uid,$tg,$db);$learn=self::learnifyUser($db,$tg);
        $q=$db->prepare("SELECT b.*,s.status submission_status,s.acknowledged_at,s.reward_gold_milli,s.proof_id,
            p.admin_note,p.media,p.media_type
            FROM waiz_custom_bonuses b
            LEFT JOIN waiz_paldearn_bonus_submissions s ON s.bonus_id=b.id AND s.telegram_id=?
            LEFT JOIN waiz_custom_bonus_proofs p ON p.id=s.proof_id
            WHERE (b.active=1 AND b.paldearn_enabled=1 AND b.btype='download') OR s.status='approved'
            ORDER BY (s.status='approved') DESC,b.id DESC LIMIT 100");$q->execute([$tg]);$cards=[];
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $b){
            $status=$b['submission_status']??'available';
            if($status==='approved'&&$b['acknowledged_at'])continue;
            if($status!=='approved'&&$learn>0){
                if(self::one($db,'SELECT bonus_id FROM waiz_custom_bonus_claims WHERE bonus_id=? AND user_id=?',[$b['id'],$learn]))continue;
                $proof=self::one($db,'SELECT status FROM waiz_custom_bonus_proofs WHERE bonus_id=? AND user_id=? ORDER BY id DESC LIMIT 1',[$b['id'],$learn]);
                if(in_array($proof['status']??'',['pending','approved'],true)&&empty($b['proof_id']))continue;
            }
            $gold=in_array($status,['pending','approved'],true)?(int)$b['reward_gold_milli']:max(0,(int)$b['reward_points'])*100;
            if($gold<=0)continue;
            $cards[]=['id'=>(int)$b['id'],'title'=>$b['title'],'description'=>$b['description']??'',
                'image'=>$b['image']??'','gold_milli'=>$gold,'status'=>$status,'note'=>$b['admin_note']??'',
                'download_url'=>$b['download_url']??'','promo_code'=>$b['promo_code']??'',
                'instructions'=>$b['instructions']??'','example_title'=>$b['example_title']??'',
                'example_desc'=>$b['example_desc']??'','example_media'=>$b['example_media']??'',
                'example_media_type'=>$b['example_media_type']??'image',
                'cards'=>json_decode($b['cards_json']??'[]',true)?:[]];
        }
        return ['cards'=>$cards];
    }
    public static function submit(int $uid,int $bid,array $file): array {
        $p=\PaldEarn\DB::profile($uid);if($p['status']!=='active')throw new DomainException('Your account cannot submit proofs.');
        $tg=(int)$p['tg_id'];if($tg<=0)throw new DomainException('Open Paldearn through Telegram to submit proof.');
        $db=self::main();$saved=self::store($file);
        try{
            $db->beginTransaction();
            // Lock the campaign to serialize submissions and review across both apps.
            $b=self::one($db,"SELECT * FROM waiz_custom_bonuses WHERE id=? AND active=1 AND paldearn_enabled=1 AND btype='download' FOR UPDATE",[$bid]);
            if(!$b||(int)$b['reward_points']<=0)throw new DomainException('This bonus is no longer available.');
            $learn=self::learnifyUser($db,$tg);
            $old=self::one($db,'SELECT * FROM waiz_paldearn_bonus_submissions WHERE bonus_id=? AND telegram_id=? FOR UPDATE',[$bid,$tg]);
            if(in_array($old['status']??'',['pending','approved'],true))throw new DomainException('Your bonus is already submitted or approved.');
            if($learn>0){
                if(self::one($db,'SELECT bonus_id FROM waiz_custom_bonus_claims WHERE bonus_id=? AND user_id=?',[$bid,$learn]))throw new DomainException('This bonus is already claimed in Learnify.');
                $last=self::one($db,'SELECT status FROM waiz_custom_bonus_proofs WHERE bonus_id=? AND user_id=? ORDER BY id DESC LIMIT 1',[$bid,$learn]);
                if(in_array($last['status']??'',['pending','approved'],true))throw new DomainException('This bonus already has a proof in review.');
            }
            $db->prepare("INSERT INTO waiz_custom_bonus_proofs(bonus_id,user_id,media,media_type,status) VALUES(?,?,?,?,'pending')")->execute([$bid,$learn,$saved['path'],$saved['type']]);
            $proof=(int)$db->lastInsertId();$gold=(int)$b['reward_points']*100;
            $db->prepare("INSERT INTO waiz_paldearn_bonus_submissions(bonus_id,telegram_id,paldearn_user_id,learnify_user_id,proof_id,player_name,reward_gold_milli)
                VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE proof_id=VALUES(proof_id),reward_gold_milli=VALUES(reward_gold_milli),learnify_user_id=VALUES(learnify_user_id),status='pending',acknowledged_at=NULL")
                ->execute([$bid,$tg,$uid,$learn,$proof,mb_substr((string)$p['username'],0,120),$gold]);
            $db->commit();
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();@unlink(dirname(__DIR__).'/'.$saved['path']);throw $e;}
        return ['submitted'=>true,'status'=>'pending'];
    }
    private static function store(array $file): array {
        if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_uploaded_file($file['tmp_name']??''))throw new DomainException('Choose a proof image or screen recording.');
        $mime=(string)mime_content_type($file['tmp_name']);
        $types=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','video/mp4'=>'mp4','video/webm'=>'webm','video/quicktime'=>'mov'];
        if(!isset($types[$mime]))throw new DomainException('Use a PNG, JPG, WebP, MP4, WebM or MOV proof.');
        $video=str_starts_with($mime,'video/');$limit=($video?25:10)*1048576;
        if(filesize($file['tmp_name'])>$limit)throw new DomainException($video?'Recording must be under 25 MB.':'Screenshot must be under 10 MB.');
        if(!$video&&!@getimagesize($file['tmp_name']))throw new DomainException('Choose a valid screenshot.');
        $dir=dirname(__DIR__).'/uploads/proofs';if(!is_dir($dir)&&!mkdir($dir,0755,true))throw new RuntimeException('Proof storage is unavailable.');
        $path='uploads/proofs/pald_bonus_'.bin2hex(random_bytes(16)).'.'.$types[$mime];
        if(!move_uploaded_file($file['tmp_name'],dirname(__DIR__).'/'.$path))throw new RuntimeException('Proof upload could not finish.');
        return ['path'=>$path,'type'=>$video?'video':'image'];
    }
    /** Runs in the Learnify review transaction; approval pays only the originating app. */
    public static function review(PDO $db,array $proof,bool $approve,string $note): ?array {
        $s=self::one($db,'SELECT * FROM waiz_paldearn_bonus_submissions WHERE proof_id=? FOR UPDATE',[$proof['id']]);if(!$s)return null;
        $status=$approve?'approved':'declined';
        $db->prepare('UPDATE waiz_custom_bonus_proofs SET status=?,admin_note=?,reviewed_at=NOW() WHERE id=?')->execute([$status,$note,$proof['id']]);
        $db->prepare('UPDATE waiz_paldearn_bonus_submissions SET status=? WHERE proof_id=?')->execute([$status,$proof['id']]);
        $learn=self::learnifyUser($db,(int)$s['telegram_id']);
        if($approve&&$learn>0)$db->prepare('INSERT IGNORE INTO waiz_custom_bonus_claims(bonus_id,user_id) VALUES(?,?)')->execute([$s['bonus_id'],$learn]);
        return $s+['decision'=>$status];
    }
    /** Recoverable cross-database delivery. Local receipt and Gold posting commit together, so retries cannot double-pay. */
    public static function deliver(int $uid,int $tg,?PDO $db=null): void {
        $db??=self::main();
        $q=$db->prepare("SELECT s.*,COALESCE(b.title,'Bonus reward') title,p.admin_note FROM waiz_paldearn_bonus_submissions s
            LEFT JOIN waiz_custom_bonuses b ON b.id=s.bonus_id LEFT JOIN waiz_custom_bonus_proofs p ON p.id=s.proof_id
            WHERE s.paldearn_user_id=? AND s.telegram_id=? AND s.status IN ('approved','declined')
            AND (s.delivered_proof_id IS NULL OR s.delivered_proof_id<>s.proof_id)");$q->execute([$uid,$tg]);
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $s){
            \PaldEarn\DB::tx(function()use($uid,$s){
                \PaldEarn\DB::profile($uid,true);
                if(\PaldEarn\DB::one('SELECT proof_id FROM pe_bonus_deliveries WHERE proof_id=?',[$s['proof_id']]))return;
                if($s['status']==='approved'){
                    $gold=(int)$s['reward_gold_milli'];$offer=\PaldEarn\LedgerService::reservePromotion($uid,'learnify_bonus',$gold*\PaldEarn\LedgerService::VALUE['gold']);
                    \PaldEarn\LedgerService::grant($offer,$uid,'learnify-bonus:'.$s['bonus_id'].':'.$s['telegram_id'],'bonus_task',['gold'=>$gold],['bonus_id'=>(int)$s['bonus_id'],'title'=>$s['title']]);
                    \PaldEarn\ProductService::notify($uid,'Bonus approved', $s['title'].' · '.number_format($gold/1000,1).' Gold added to your wallet. Open the bonus to view your approval.');
                }else \PaldEarn\ProductService::notify($uid,'Bonus proof declined',$s['title'].': '.($s['admin_note']?:'Please submit a clearer proof.'));
                \PaldEarn\DB::run('INSERT INTO pe_bonus_deliveries(proof_id,user_id,status,created_at) VALUES(?,?,?,UTC_TIMESTAMP())',[$s['proof_id'],$uid,$s['status']]);
            });
            $db->prepare('UPDATE waiz_paldearn_bonus_submissions SET delivered_proof_id=? WHERE proof_id=?')->execute([$s['proof_id'],$s['proof_id']]);
        }
    }
    public static function acknowledge(int $uid,int $bid): array {
        $p=\PaldEarn\DB::profile($uid);$db=self::main();self::deliver($uid,(int)$p['tg_id'],$db);
        $db->prepare("UPDATE waiz_paldearn_bonus_submissions SET acknowledged_at=NOW() WHERE bonus_id=? AND telegram_id=? AND paldearn_user_id=? AND status='approved' AND delivered_proof_id=proof_id")
            ->execute([$bid,$p['tg_id'],$uid]);return ['acknowledged'=>true];
    }
}
