<?php
declare(strict_types=1);
namespace PaldEarn;
final class LegacyService {
 public static function holds(int $uid): array {if(!DB::one("SELECT TABLE_NAME FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='pe_clearance'"))return [];return DB::all("SELECT id,points_held,created_at FROM pe_clearance WHERE user_id=? AND status='active'",[$uid]);}
 public static function refund(int $uid,int $id): array {return DB::tx(function()use($uid,$id){DB::profile($uid,true);$r=DB::one('SELECT * FROM pe_clearance WHERE id=? AND user_id=? FOR UPDATE',[$id,$uid]);if(!$r)throw new \DomainException('Legacy hold not found.');if($r['status']==='refunded')return ['refunded'=>(int)$r['points_held'],'already_refunded'=>true];if($r['status']!=='active')throw new \DomainException('This legacy hold has already been settled.');DB::run('UPDATE pe_users SET points=points+? WHERE id=?',[$r['points_held'],$uid]);DB::run("UPDATE pe_clearance SET status='refunded',updated_at=UTC_TIMESTAMP() WHERE id=?",[$id]);DB::run("INSERT INTO pe_log(user_id,type,points,note,created_at) VALUES(?,'clearance_refund',?,'Legacy hold released during Pald Earn rebuild',UTC_TIMESTAMP())",[$uid,$r['points_held']]);ProductService::audit('user:'.$uid,'legacy_hold_refund','Release original legacy held Points',['hold'=>$id,'points'=>(int)$r['points_held']]);return ['refunded'=>(int)$r['points_held']];});}
}
