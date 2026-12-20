<?php
declare(strict_types=1);
namespace PaldEarn;
/** Shared surfaces must never reinterpret the old pe_users.points balance. */
final class ValuationService {
 public static function account(int $uid): array {$p=DB::profile($uid);$b=LedgerService::balances($uid);$potential=$b['points']*LedgerService::VALUE['points']+$b['gold']*LedgerService::VALUE['gold']+$b['blue']*LedgerService::VALUE['blue'];return ['legacy_points'=>(int)$p['legacy_points'],'legacy_php_milli'=>(int)$p['legacy_points'],'new_balances'=>$b,'new_potential_usd_nano'=>$potential,'iron_potential_usd_nano'=>$b['iron']*LedgerService::VALUE['iron'],'withdrawable_usd_nano'=>$b['blue']*10,'held_usd_nano'=>(int)DB::one("SELECT COALESCE(SUM(usd_nano),0) n FROM pe_withdrawals_v2 WHERE user_id=? AND status NOT IN ('paid','rejected','cancelled','refunded')",[$uid])['n']];}
 public static function phpValue(int $nano): ?float {$fx=ProductService::settlementFx('PHP');if(!$fx['usable'])return null;return $nano/1000000000*((int)$fx['rate_million']/1000000);}
 /** Earnings only: exclude exchange, refunds, hold movement, and operator credits. */
 public static function earnedSince(string $utcStart,?string $utcEnd=null): array {return DB::all("SELECT l.user_id,u.tg_id,u.username,u.avatar,SUM(e.delta*CASE e.asset WHEN 'points' THEN ".LedgerService::VALUE['points']." WHEN 'gold' THEN 100 WHEN 'blue' THEN 10 ELSE 0 END) usd_nano FROM pe_ledger l JOIN pe_entries e ON e.transaction_id=l.id AND e.owner=CONCAT('user:',l.user_id) JOIN pe_users u ON u.id=l.user_id WHERE l.created_at>=? AND l.created_at<? AND l.kind IN ('game_chest','ad_bonus','ranking_award','team_award','checkin','daily_mission','weekly_mission','referral_commission','welcome','wheel_prize','wheel_jackpot','partner_task','room_prize','team_rank_prize') GROUP BY l.user_id,u.tg_id,u.username,u.avatar",[$utcStart,$utcEnd??gmdate('Y-m-d H:i:s',time()+1)]);}
}
