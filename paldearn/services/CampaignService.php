<?php
declare(strict_types=1);
namespace PaldEarn;
require_once dirname(__DIR__,2).'/shared/paldearn-bonuses.php';
final class CampaignService {
 public static function state(int $uid): array {return \WaizPaldearnBonuses::state($uid);}
 public static function acknowledge(int $uid,int $id): array {return \WaizPaldearnBonuses::acknowledge($uid,$id);}
 public static function submit(int $uid,int $id,array $file): array {return \WaizPaldearnBonuses::submit($uid,$id,$file);}
}
