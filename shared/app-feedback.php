<?php
declare(strict_types=1);

/** Lightweight conversation support shared by PaldEarn and Hearnify. */
function companyFeedbackTables(string $prefix): array {
    if (!preg_match('/^[a-z]{2,8}$/', $prefix)) throw new InvalidArgumentException('Invalid feedback prefix.');
    return [$prefix.'_feedback_threads',$prefix.'_feedback_messages'];
}

function companyFeedbackEnsure(PDO $db,string $prefix): void {
    static $ready=[];$key=spl_object_id($db).':'.$prefix;if(isset($ready[$key]))return;
    [$threads,$messages]=companyFeedbackTables($prefix);
    $db->exec("CREATE TABLE IF NOT EXISTS {$threads}(id INT NOT NULL AUTO_INCREMENT,user_id INT NOT NULL,user_name VARCHAR(160) NOT NULL DEFAULT '',category VARCHAR(60) NOT NULL,subject VARCHAR(140) NOT NULL,status VARCHAR(20) NOT NULL DEFAULT 'replied',last_message VARCHAR(180) NOT NULL DEFAULT '',last_message_at DATETIME NOT NULL,awaiting_user_since DATETIME NULL,created_at DATETIME NOT NULL,updated_at DATETIME NULL,PRIMARY KEY(id),KEY idx_feedback_user(user_id,last_message_at),KEY idx_feedback_status(status,awaiting_user_since)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS {$messages}(id INT NOT NULL AUTO_INCREMENT,thread_id INT NOT NULL,sender_type VARCHAR(12) NOT NULL,message TEXT NOT NULL,created_at DATETIME NOT NULL,PRIMARY KEY(id),KEY idx_feedback_thread(thread_id,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready[$key]=true;
}

function companyFeedbackCategories(): array {return ['Payout / redemption','Account access','Rewards or balance','Bug report','Suggestion','Other'];}

function companyFeedbackReply(string $app,string $category,int $id): string {
    $steps=['Payout / redemption'=>'Include the payout method, amount, and approximate request time. Never share an OTP or password.','Account access'=>'Describe the last successful login and what appears now. Never share an OTP or password.','Rewards or balance'=>'Name the activity and approximate time so we can match it to server records.','Bug report'=>'Tell us what you tapped, what you expected, and what appeared.','Suggestion'=>'Tell us what outcome would make the app easier or more useful.','Other'=>'Add any relevant feature, date, or transaction detail.'];
    return "Thanks — {$app} Support received ticket #{$id}.\n\nNext step: ".($steps[$category]??$steps['Other'])."\n\nReply here within 30 minutes if you want to add details. Otherwise, this ticket closes automatically and you may open a new one anytime.";
}

function companyFeedbackPreview(string $message): string {$v=trim((string)preg_replace('/\s+/u',' ',$message));return mb_strlen($v)>160?mb_substr($v,0,157).'...':$v;}

function companyFeedbackSweep(PDO $db,string $prefix,string $app): int {
    companyFeedbackEnsure($db,$prefix);[$threads,$messages]=companyFeedbackTables($prefix);$cutoff=date('Y-m-d H:i:s',time()-1800);
    $find=$db->prepare("SELECT id FROM {$threads} WHERE status='replied' AND awaiting_user_since IS NOT NULL AND awaiting_user_since<=? LIMIT 200");$find->execute([$cutoff]);$count=0;
    foreach($find->fetchAll(PDO::FETCH_COLUMN)?:[] as $id){$now=date('Y-m-d H:i:s');$note="This {$app} ticket closed automatically after 30 minutes without a reply. You can submit a new ticket anytime.";$update=$db->prepare("UPDATE {$threads} SET status='closed',last_message=?,last_message_at=?,awaiting_user_since=NULL,updated_at=? WHERE id=? AND status='replied' AND awaiting_user_since<=?");$update->execute([companyFeedbackPreview($note),$now,$now,(int)$id,$cutoff]);if($update->rowCount()===1){$db->prepare("INSERT INTO {$messages}(thread_id,sender_type,message,created_at) VALUES(?,'support',?,?)")->execute([(int)$id,$note,$now]);$count++;}}
    return $count;
}

function companyFeedbackSubmit(PDO $db,string $prefix,string $app,array $user,string $category,string $subject,string $message): array {
    companyFeedbackEnsure($db,$prefix);companyFeedbackSweep($db,$prefix,$app);[$threads,$messages]=companyFeedbackTables($prefix);$category=trim($category);$subject=trim($subject);$message=trim($message);
    if(!in_array($category,companyFeedbackCategories(),true))return ['ok'=>false,'msg'=>'Choose a valid topic.'];if(mb_strlen($subject)<3||mb_strlen($subject)>120)return ['ok'=>false,'msg'=>'Subject must be 3–120 characters.'];if(mb_strlen($message)<10||mb_strlen($message)>2000)return ['ok'=>false,'msg'=>'Message must be 10–2000 characters.'];
    $now=date('Y-m-d H:i:s');$db->prepare("INSERT INTO {$threads}(user_id,user_name,category,subject,status,last_message,last_message_at,awaiting_user_since,created_at,updated_at) VALUES(?,?,?,?,'replied',?,?,?, ?,?)")->execute([(int)$user['id'],mb_substr((string)($user['name']??$user['username']??('User '.$user['id'])),0,160),$category,$subject,companyFeedbackPreview($message),$now,$now,$now,$now]);$id=(int)$db->lastInsertId();$reply=companyFeedbackReply($app,$category,$id);$insert=$db->prepare("INSERT INTO {$messages}(thread_id,sender_type,message,created_at) VALUES(?,?,?,?)");$insert->execute([$id,'user',$message,$now]);$insert->execute([$id,'support',$reply,$now]);$db->prepare("UPDATE {$threads} SET last_message=? WHERE id=?")->execute([companyFeedbackPreview($reply),$id]);return ['ok'=>true,'thread_id'=>$id,'auto_reply'=>$reply,'msg'=>'Feedback sent.'];
}

function companyFeedbackList(PDO $db,string $prefix,string $app,int $userId): array {
    companyFeedbackEnsure($db,$prefix);companyFeedbackSweep($db,$prefix,$app);[$threads,$messages]=companyFeedbackTables($prefix);$st=$db->prepare("SELECT * FROM {$threads} WHERE user_id=? ORDER BY last_message_at DESC,id DESC LIMIT 20");$st->execute([$userId]);$rows=$st->fetchAll(PDO::FETCH_ASSOC)?:[];foreach($rows as &$row){$m=$db->prepare("SELECT sender_type,message,created_at FROM {$messages} WHERE thread_id=? ORDER BY id ASC LIMIT 100");$m->execute([(int)$row['id']]);$row['messages']=$m->fetchAll(PDO::FETCH_ASSOC)?:[];}unset($row);return ['ok'=>true,'threads'=>$rows];
}

function companyFeedbackUserReply(PDO $db,string $prefix,string $app,int $userId,int $threadId,string $message): array {
    companyFeedbackEnsure($db,$prefix);companyFeedbackSweep($db,$prefix,$app);[$threads,$messages]=companyFeedbackTables($prefix);$message=trim($message);if(mb_strlen($message)<2||mb_strlen($message)>2000)return ['ok'=>false,'msg'=>'Reply must be 2–2000 characters.'];$now=date('Y-m-d H:i:s');try{$db->beginTransaction();$check=$db->prepare("SELECT status FROM {$threads} WHERE id=? AND user_id=? FOR UPDATE");$check->execute([$threadId,$userId]);$status=$check->fetchColumn();if($status===false){$db->rollBack();return ['ok'=>false,'msg'=>'Ticket not found.'];}if($status==='closed'){$db->rollBack();return ['ok'=>false,'msg'=>'This ticket is closed. Create a new one if you still need help.'];}$db->prepare("INSERT INTO {$messages}(thread_id,sender_type,message,created_at) VALUES(?,'user',?,?)")->execute([$threadId,$message,$now]);$db->prepare("UPDATE {$threads} SET status='open',last_message=?,last_message_at=?,awaiting_user_since=NULL,updated_at=? WHERE id=?")->execute([companyFeedbackPreview($message),$now,$now,$threadId]);$db->commit();return ['ok'=>true,'msg'=>'Reply added.'];}catch(Throwable $e){if($db->inTransaction())$db->rollBack();error_log($app.' feedback reply: '.$e->getMessage());return ['ok'=>false,'msg'=>'Could not add the reply safely.'];}
}

function companyFeedbackAdminList(PDO $db,string $prefix,string $app,int $limit=100): array {
    companyFeedbackEnsure($db,$prefix);companyFeedbackSweep($db,$prefix,$app);[$threads]=companyFeedbackTables($prefix);$limit=max(1,min(200,$limit));return $db->query("SELECT * FROM {$threads} ORDER BY FIELD(status,'open','replied','closed'),last_message_at DESC,id DESC LIMIT {$limit}")->fetchAll(PDO::FETCH_ASSOC)?:[];
}

function companyFeedbackAdminReply(PDO $db,string $prefix,string $app,int $threadId,string $message): array {
    companyFeedbackEnsure($db,$prefix);[$threads,$messages]=companyFeedbackTables($prefix);$message=trim($message);if($message===''||mb_strlen($message)>2000)return ['success'=>false,'message'=>'Reply must be 1–2000 characters.'];$check=$db->prepare("SELECT id FROM {$threads} WHERE id=?");$check->execute([$threadId]);if(!$check->fetchColumn())return ['success'=>false,'message'=>'Ticket not found.'];$now=date('Y-m-d H:i:s');$db->prepare("INSERT INTO {$messages}(thread_id,sender_type,message,created_at) VALUES(?,'support',?,?)")->execute([$threadId,$message,$now]);$db->prepare("UPDATE {$threads} SET status='replied',last_message=?,last_message_at=?,awaiting_user_since=?,updated_at=? WHERE id=?")->execute([companyFeedbackPreview($message),$now,$now,$now,$threadId]);return ['success'=>true,'message'=>"Reply sent to {$app}."];
}

function companyFeedbackAdminStatus(PDO $db,string $prefix,string $app,int $threadId,string $status): array {
    companyFeedbackEnsure($db,$prefix);[$threads]=companyFeedbackTables($prefix);if(!in_array($status,['open','closed'],true))return ['success'=>false,'message'=>'Invalid status.'];$now=date('Y-m-d H:i:s');$st=$db->prepare("UPDATE {$threads} SET status=?,awaiting_user_since=NULL,updated_at=? WHERE id=?");$st->execute([$status,$now,$threadId]);return ['success'=>true,'message'=>$status==='closed'?"{$app} ticket closed.":"{$app} ticket reopened."];
}
