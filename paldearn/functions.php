<?php
declare(strict_types=1);
if(!isset($GLOBALS['pald_config'])) require_once __DIR__.'/bootstrap.php';
function peDB(): PDO {return \PaldEarn\DB::get();}
function peNow(): DateTimeImmutable {static $now=null;return $now??=new DateTimeImmutable('now',new DateTimeZone('Asia/Manila'));}
function peToday(): string {return peNow()->format('Y-m-d');}
function peWeekMonday(?DateTimeImmutable $d=null): string {return ($d??peNow())->modify('monday this week')->format('Y-m-d');}
function peSetting(string $key,?string $value=null): string {if($value!==null)peDB()->prepare('INSERT INTO pe_settings(k,v) VALUES(?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)')->execute([$key,$value]);$s=peDB()->prepare('SELECT v FROM pe_settings WHERE k=?');$s->execute([$key]);return (string)($s->fetchColumn()?:'');}
function peRefCodeFor(int $uid): string {$s=peDB()->prepare('SELECT ref_code FROM pe_profiles WHERE user_id=?');$s->execute([$uid]);$code=(string)($s->fetchColumn()?:'');return $code!==''?'ref_'.$code:'';}
function peUser(int $uid): ?array {$s=peDB()->prepare('SELECT * FROM pe_users WHERE id=?');$s->execute([$uid]);return $s->fetch()?:null;}
function peEnsureSchema(PDO $db): void { \PaldEarn\Schema::ensure($db); }
function peEnsureAnnouncementTable(PDO $db): void { \PaldEarn\Schema::ensure($db); }
function peAnnouncementState(): array {return \PaldEarn\ProductService::announcement();}
function pePesos(int $points): float {return $points/1000;}
function peDailyPointsCap(): int {return 800;}
function peQualifiedInvites(int $uid,int $ignored=0): int {return (int)\PaldEarn\DB::one('SELECT COUNT(*) n FROM pe_referrals WHERE inviter_id=? AND qualified=1',[$uid])['n'];}
if(!defined('PE_TZ'))define('PE_TZ','Asia/Manila');
const PE_POINTS_PER_PESO = 1000;
const PE_MIN_REDEEM_PESOS = 100;
const PE_INTL_POINTS_PER_USD = 60000;
const PE_ASIA_COUNTRIES = ['PH','ID','VN','TH','MY','SG','BN','KH','LA','MM','TL','IN','PK','BD','LK','NP','BT','MV','CN','HK','MO','TW','JP','KR','KP','MN'];
if(!defined('PE_MONETAG_ZONE'))define('PE_MONETAG_ZONE','11249225');
// Compatibility formatting for historical PHP-denominated records only.
function peLocaleEngine(): void {require_once dirname(__DIR__).'/waiz-locale.php';}
function peDemoRegionOverride(): string {return 'auto';}
function peUserCountry(array $u): string {return strtoupper((string)($u['geo_country']??$u['country_code']??$u['country']??'PH'));}
function peRegionLanguage(array $u): string {return 'en';}
function peUserRegion(array $u): array {peLocaleEngine();$loc=waizResolveLocale('',peUserCountry($u));return $loc+['per_unit'=>1000/$loc['rate']];}
function peMoney(array $region,int $points): string {peLocaleEngine();return waizDisplayMoney($points/1000*$region['rate'],$region['currency']);}
function peWithdrawalDisplay(array $row,array $viewer): array {peLocaleEngine();$loc=peUserRegion($viewer);$display=waizMoneyDisplay((float)($row['pesos']??0),'PHP',$loc['currency']);return $display+['amount_label'=>$display['label']];}
