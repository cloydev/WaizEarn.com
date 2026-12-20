<?php
declare(strict_types=1);
namespace Tracearn;
use PDO, DomainException, Throwable;
require_once dirname(__DIR__).'/shared/local-demo.php';

// Never fall through to a hosted or previous-generation Tracearn database.
final class DB {
    public const SCHEMA = 'tracearn_midnight_demo';
    public const PLAYERS = 'tracearn_midnight_players';
    private static bool $players=false;
    public static function usePlayers(): void {
        if(self::$db && self::$db->inTransaction())throw new DomainException('Cannot switch during play.');
        if(!self::$players){self::$db=null;self::$players=true;}
    }
    public static function players(): bool {return self::$players;}
    public static function schema(): string {return self::$players?self::PLAYERS:self::SCHEMA;}
    public static function hosted(): bool {
        return PHP_SAPI!=='cli' && !waizLocalDemoRequest() && self::$players &&
            getenv('TRACEARN_HOSTED')==='1' && !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off' &&
            getenv('TRACEARN_PLAYER_USER') && getenv('TRACEARN_PLAYER_PASSWORD');
    }
    private static ?PDO $db = null;
    public static function connection(): PDO {
        if (PHP_SAPI !== 'cli' && !waizLocalDemoRequest() && !self::hosted()) throw new DomainException('Local Demo Center only.');
        if (!self::$db) {
            $prefix=self::$players?'TRACEARN_PLAYER_':'TRACEARN_DEMO_';
            $pdo = new PDO('mysql:host=127.0.0.1;dbname='.self::schema().';charset=utf8mb4',
                getenv($prefix.'USER') ?: 'root', getenv($prefix.'PASSWORD') ?: '',
                [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
                 PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_TIMEOUT=>3]);
            if (!waizLocalDemoDatabase($pdo) || $pdo->query('SELECT DATABASE()')->fetchColumn() !== self::schema())
                throw new DomainException('Local demo connection required.');
            $pdo->exec("SET time_zone = '+08:00'");
            $pdo->query('SELECT demo_slot, display_name FROM tr_users LIMIT 1');
            self::$db = $pdo;
        }
        return self::$db;
    }
    public static function query(string $sql,array $args=[]): \PDOStatement {
        $st=self::connection()->prepare($sql);$st->execute($args);return $st;
    }
    public static function one(string $sql,array $args=[]): ?array {return self::query($sql,$args)->fetch()?:null;}
    public static function all(string $sql,array $args=[]): array {return self::query($sql,$args)->fetchAll();}
    public static function user(int $id,bool $lock=false): array {
        return self::one('SELECT * FROM tr_users WHERE id=?'.($lock?' FOR UPDATE':''),[$id])??throw new DomainException('Player unavailable.');
    }
    public static function transaction(callable $fn): mixed {
        $db=self::connection();
        if($db->inTransaction())return $fn();
        $db->beginTransaction();
        try{$result=$fn();$db->commit();return $result;}
        catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }
}
final class AdminService {
    public static function log(string $admin,string $action,array $before,array $after): void {
        DB::query('INSERT INTO tr_admin_logs(admin,action,before_json,after_json,ip,created_at) VALUES(?,?,?,?,?,NOW())',
            [mb_substr($admin,0,100),$action,json_encode($before,JSON_THROW_ON_ERROR),json_encode($after,JSON_THROW_ON_ERROR),$_SERVER['REMOTE_ADDR']??'local']);
    }
}
final class Settings {
    public static function all(): array {
        return array_column(DB::all('SELECT * FROM tr_settings'),'setting_value','setting_key');
    }
    public static function get(string $key): mixed {return self::all()[$key]??null;}
}
final class EconomyService {
    public static function change(int $uid,int $amount,string $type,string $ref): void {self::post($uid,$amount,$type,$ref,false);}
    public static function cash(int $uid,float $amount,string $type,string $ref): void {self::post($uid,round($amount,2),$type,$ref,true);}
    private static function post(int $uid,int|float $amount,string $type,string $ref,bool $cash): void {
        DB::transaction(static function()use($uid,$amount,$type,$ref,$cash){
            $field=$cash?'trace_cash':'points'; $table=$cash?'tr_cash_ledger':'tr_point_ledger';
            $u=DB::user($uid,true);
            $exists=DB::one("SELECT user_id,amount,event_type FROM $table WHERE reference=?",[$ref]);
            if($exists){
                if($exists['user_id']!=$uid||$exists['amount']!=$amount||$exists['event_type']!==$type)throw new DomainException('Reference already used.');
                return;
            }
            if(!is_finite($amount)||$amount==0||abs($amount)>1000000000)throw new DomainException('Invalid adjustment.');
            $after=$cash?round((float)$u[$field]+$amount,2):(int)$u[$field]+$amount;
            if($after<0)throw new DomainException('Insufficient balance.');
            DB::query("UPDATE tr_users SET $field=? WHERE id=?",[$after,$uid]);
            DB::query("INSERT INTO $table(user_id,amount,balance_after,event_type,reference,created_at) VALUES(?,?,?,?,?,NOW())",
                [$uid,$amount,$after,$type,$ref]);
        });
    }
}
final class NotificationService {
    public static function send(int $uid,string $ref,string $title,string $body=''): void {
        DB::query('INSERT IGNORE INTO tr_notifications(user_id,reference,title,body,created_at) VALUES(?,?,?,?,NOW())',[$uid,$ref,$title,mb_substr($body,0,300)]);
    }
}
require_once __DIR__.'/services/Express.php';
require_once __DIR__.'/services/District.php';
require_once __DIR__.'/services/Player.php';
require_once __DIR__.'/services/Dispatch.php';
