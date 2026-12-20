<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/bootstrap.php';
use PaldEarn\{DB,LedgerService,RankingService,AdminService,ReferralService};
\PaldEarn\Schema::ensure();
echo DB::json(['rankings'=>RankingService::settleDue()]).PHP_EOL;
$owner=DB::id();$acquired=DB::tx(function()use($owner){DB::run("INSERT IGNORE INTO pe_job_leases(name,owner,expires_at) VALUES('maintenance',?,UTC_TIMESTAMP())",[$owner]);$row=DB::one("SELECT * FROM pe_job_leases WHERE name='maintenance' FOR UPDATE");if(strtotime($row['expires_at'].' UTC')>time())return false;DB::run("UPDATE pe_job_leases SET owner=?,expires_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 10 MINUTE) WHERE name='maintenance'",[$owner]);return true;});
if(!$acquired){echo "Another worker owns the lease.\n";exit;}
try{
 foreach(DB::all("SELECT id,offer_id FROM pe_game_runs WHERE status='playing' AND deadline<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 3 MINUTE)") as $r)DB::tx(function()use($r){$run=DB::one('SELECT status,offer_id FROM pe_game_runs WHERE id=? FOR UPDATE',[$r['id']]);if($run['status']!=='playing')return;if($run['offer_id'])LedgerService::release($run['offer_id']);DB::run("UPDATE pe_game_runs SET status='expired' WHERE id=?",[$r['id']]);});
 \PaldEarn\RaffleService::tick();
 \PaldEarn\RoomService::tick();
 echo DB::json(['bot'=>\PaldEarn\BotService::flush(30)]).PHP_EOL;
 echo DB::json(['bonuses'=>\PaldEarn\BonusService::recover(null,100)]).PHP_EOL;
 foreach(DB::all("SELECT id FROM pe_offers o WHERE status='reserved' AND expires_at<UTC_TIMESTAMP() AND NOT EXISTS(SELECT 1 FROM pe_ad_attempts_v2 a WHERE a.offer_id=o.id AND a.status='pending') LIMIT 500") as $o)DB::tx(fn()=>LedgerService::release($o['id']));
 foreach(DB::all("SELECT id FROM pe_ad_attempts_v2 WHERE status='credited' AND recognized_nano=0 AND estimate_nano>0 LIMIT 100") as $a){try{DB::tx(fn()=>AdminService::recognize($a['id']));}catch(DomainException){break;}}
 foreach(DB::all("SELECT r.invitee_id,p.level FROM pe_referrals r JOIN pe_profiles p ON p.user_id=r.invitee_id WHERE r.qualified=1 AND p.level>1 AND NOT EXISTS(SELECT 1 FROM pe_ledger l WHERE l.business_key=CONCAT('ref-level:',r.invitee_id,':',p.level)) LIMIT 200") as $ref)DB::tx(fn()=>ReferralService::levelBonus((int)$ref['invitee_id'],(int)$ref['level']));
 DB::run('DELETE FROM pe_sessions WHERE expires_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY)');DB::run("UPDATE pe_team_votes SET status='expired' WHERE status='open' AND expires_at<UTC_TIMESTAMP()");
 DB::run('DELETE FROM pe_rate_limits_v2 WHERE updated_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 2 DAY) LIMIT 10000');
 DB::run("UPDATE pe_job_leases SET expires_at=UTC_TIMESTAMP(),completed_at=UTC_TIMESTAMP() WHERE name='maintenance' AND owner=?",[$owner]);echo "Maintenance complete.\n";
}catch(Throwable $e){error_log('Pald worker: '.$e->getMessage());fwrite(STDERR,"Worker failed; lease expires automatically.\n");exit(1);}
