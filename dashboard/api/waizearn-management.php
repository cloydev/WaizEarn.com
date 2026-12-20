<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/auth.php';
require_once dirname(__DIR__,2).'/waiz_exam_admin.php';
try {
 $method=strtoupper((string)($_SERVER['REQUEST_METHOD']??'GET'));$input=$method==='GET'?$_GET:($_POST?:dashInput());$action=(string)($input['action']??'');if($method!=='GET')dashRequireCsrf($input);
 // Active weekly ranking; retired invite boards allow payout history and release only.
 if(str_starts_with($action,'ranking_')){
  if(!function_exists('wlrSettings'))throw new DomainException('The rankings engine (shared/learnify-rankings.php) is not loaded on this server.');
  $rankBoard=static function(array $in):string{$b=(string)($in['board']??'');if(!in_array($b,['weekly','monthly'],true))throw new DomainException('Choose the weekly or the monthly board.');return $b;};
  if(in_array($action,['ranking_save','ranking_close'],true)&&$rankBoard($input)!=='weekly')throw new DomainException('Invite ranking management has been retired. Existing payouts remain available in history.');
  if($action==='ranking_snapshot')dashJson(['success'=>true,'settings'=>['weekly'=>wlrSettings(true)['weekly']],'weekly'=>wlrLiveStandings('weekly',30)]);
 if($action==='ranking_save'){$b=$rankBoard($input);$settings=$input['settings']??[];if(is_string($settings))$settings=json_decode($settings,true);if(!is_array($settings))throw new DomainException('Invalid ranking settings.');$ok=wlrSaveBoardSettings($b,$settings);dashJson(['success'=>$ok,'message'=>$ok?($b==='monthly'?'Monthly':'Weekly').' Ranking saved.':'Settings could not be saved.','settings'=>wlrSettings(true)[$b]],$ok?200:422);}
 if($action==='ranking_close'){$b=$rankBoard($input);$r=wlrCloseCurrent($b);dashJson(['success'=>true,'message'=>($b==='monthly'?'Monthly':'Weekly').' Ranking is closed and frozen for '.$r['period'].'. The next period opens automatically.','result'=>$r]);}
  if($action==='ranking_settle'){wlrSettleDue();dashJson(['success'=>true,'message'=>'Every closed week and month is settled. Prizes due are credited by the Learnify app within moments.']);}
  if($action==='ranking_results')dashJson(['success'=>true,'periods'=>wlrResults($rankBoard($input),12)]);
  // Confirmed Learnify ads grow the Weekly Ranking pool (shared 30% / 70% descending split).
  if($action==='ranking_adpool'){$wk=wlrWeek();$live=wlrLiveStandings('weekly',100);$pool=wlrAdPool(getDB(),$wk);$n=(int)($live['participants']??count($live['rows']));$cash=wlrAdCashShares((float)($pool['cash_pool_wc']??0),$n,(int)$pool['places']);dashJson(['success'=>true,'settings'=>wlrAdPoolSettings(),'pool'=>$pool,'period'=>$wk['label'],'participants'=>$n,'shares'=>array_slice(wlrAdShares((int)$pool['points'],$n,(int)$pool['places']),0,10),'cash_shares_wc'=>array_slice($cash,0,10)]);}
  if($action==='ranking_adpool_save'){if(function_exists('isMainAdmin')&&!isMainAdmin())throw new DomainException('Only the admin can change the Ad Bonus Pool.');$s=$input['settings']??[];if(is_string($s))$s=json_decode($s,true);if(!is_array($s))throw new DomainException('Invalid settings.');dashJson(['success'=>true,'message'=>'Ad Bonus Pool saved. It applies to this week and every week after.','settings'=>wlrSaveAdPoolSettings($s)]);}
  // Make-good: prizes real players were shown but never fully received (old minimums, held, old daily ceiling).
  if($action==='ranking_makegood_scan')dashJson(['success'=>true]+wlrMakeGoodScan(null,300));
  if($action==='ranking_makegood_pay'){if(function_exists('isMainAdmin')&&!isMainAdmin())throw new DomainException('Only the admin can pay missing prizes.');$r=wlrMakeGoodQueue();$n=$r['queued_full']+$r['queued_topup'];dashJson(['success'=>true,'result'=>$r,'message'=>$n?number_format($n).' missing prize'.($n===1?' is':'s are').' queued. The Learnify app credits them within moments and tells each player.':'Nothing was missing.']);}
  if($action==='ranking_release'){$b=$rankBoard($input);$key=(string)($input['period_key']??'');if(!preg_match('/^[WM]\d{4}-\d{2}$/',$key)||($key[0]==='M')!==($b==='monthly'))throw new DomainException('Unknown ranking period.');$n=wlrReleaseHeld($b,$key);dashJson(['success'=>true,'released'=>$n,'message'=>$n?'Released '.$n.' held prize'.($n===1?'':'s').(wlrCanPay()?' and paid '.($n===1?'it':'them').'.':' — the Learnify app credits '.($n===1?'it':'them').' within moments.'):'Nothing was waiting in that period.']);}
  throw new DomainException('Unknown ranking action.');
 }
 if($action==='quiz_list')dashJson(['success'=>true]+adminListQuizQuestions((string)($input['search']??''),(string)($input['type']??''),(int)($input['page']??1),(int)($input['per_page']??25),(string)($input['bank']??'')));
 if($action==='quiz_save'){$question=$input['question_data']??[];if(is_string($question))$question=json_decode($question,true);if(!is_array($question))throw new DomainException('Invalid question data.');dashJson(adminSaveQuizQuestion($question));}
 if($action==='quiz_delete')dashJson(adminDeleteQuizQuestion((int)($input['id']??0)));
 if($action==='exam_snapshot')dashJson(['success'=>true,'settings'=>waizExamGetSettings(),'questions'=>waizExamListQuestions()['questions']??[],'tiers'=>waizExamListRewardTiers()['tiers']??[],'filters'=>waizExamListChatFilters()['filters']??[],'top'=>waizExamTopScores(20)]);
 if($action==='exam_settings')dashJson(waizExamSaveSettings($input));
 if($action==='exam_question_save')dashJson(waizExamSaveQuestion($input));
 if($action==='exam_question_delete')dashJson(waizExamDeleteQuestion((int)($input['question_id']??0)));
 if($action==='exam_questions_delete_all')dashJson(waizExamDeleteAllQuestions());
 if($action==='exam_tier_save')dashJson(waizExamSaveRewardTier($input));
 if($action==='exam_tier_delete')dashJson(waizExamDeleteRewardTier((int)($input['tier_id']??0)));
 if($action==='exam_filter_add')dashJson(waizExamAddChatFilter((string)($input['phrase']??'')));
 if($action==='exam_filter_delete')dashJson(waizExamDeleteChatFilter((int)($input['filter_id']??0)));
 if($action==='exam_announcement')dashJson(waizExamAnnouncementSnapshot());
 throw new DomainException('Unknown Waiz management action.');
}catch(DomainException $e){dashJson(['success'=>false,'message'=>$e->getMessage()],422);}catch(Throwable $e){error_log('Waiz management API: '.$e->getMessage());dashJson(['success'=>false,'message'=>'The management action failed safely.'],500);}
