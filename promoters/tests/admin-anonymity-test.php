<?php
declare(strict_types=1);
/**
 * Promoters › My admin anonymity — test against an in-process fake Bot API (01-WaizEarn kit part 4, 2026-12-19).
 *
 *   C:\xampp\php\php.exe promoters\tests\admin-anonymity-test.php
 *
 * CLI only. Two throwaway databases on the local MariaDB (wpr_anon_t_* for Promoters, wpr_anon_m_* for the connected
 * chats), both dropped at the end. Telegram is never called: AnonBot::$transport is the fake below, the company-bot token
 * is a made-up constant defined before anything can load the real config, and WAIZ_TELEGRAM_API_BASE points at a closed
 * local port in case anything ever bypassed the fake. No real permission is edited anywhere.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

const FAKE_BOT_ID = 7100000001;
const PM_BOT_TOKEN = '7200000002:PROMOTERSfakeTOKENaaaaaaaaaaaaaaaaaaaa';
define('TELEGRAM_BOT_TOKEN', FAKE_BOT_ID . ':TESTtokenNOTrealAAAAAAAAAAAAAAAAAAAAAA');
define('WAIZ_TELEGRAM_API_BASE', 'http://127.0.0.1:9');

require dirname(__DIR__) . '/bootstrap.php';

use Waiz\Promoters\App\Admin;
use Waiz\Promoters\App\AnonBot;
use Waiz\Promoters\App\Anonymity;
use Waiz\Promoters\App\Api;
use Waiz\Promoters\App\Auth;
use Waiz\Promoters\App\Cfg;
use Waiz\Promoters\App\Me;
use Waiz\Promoters\App\Members;
use Waiz\Promoters\App\Schema;
use Waiz\Promoters\Lib\ApiError;
use Waiz\Promoters\Lib\Config;
use Waiz\Promoters\Lib\Db;
use Waiz\Promoters\Lib\Request;
use Waiz\Promoters\Lib\TelegramInitData;

const TG_A = 5000000001;   // Ana: administrator in several connected groups
const TG_B = 5000000002;   // Ben: administrator in C1 only
const TG_S = 5000000003;   // a stranger
const TG_M = 5000000004;   // a regular member of C1
const TG_R = 5000000005;   // a restricted Promoters account
const C1 = -1001000000001, C2 = -1001000000002, C3 = -1001000000003, C4 = -1001000000004, C5 = -1001000000005, C6 = -1001000000006;
const C7 = -1001000000007, C8 = -1001000000008, C9 = -1001000000009, C10 = -1001000000010, C11 = -1001000000011, C12 = -1001000000012;
const C13 = -1001000000013;

// ------------------------------------------------------------------ the fake Bot API (stateful, Telegram's semantics)
final class FakeBotApi
{
    public array $me = ['id' => FAKE_BOT_ID, 'is_bot' => true, 'first_name' => 'WaizEarn', 'username' => 'waizearn_bot'];
    /** chat id => ['type', 'title', 'migrate_to' => int, 'kicked' => bool, 'members' => [tg => member]] */
    public array $chats = [];
    /** every call: [method, params, answer] */
    public array $log = [];
    /** method => queued answers used before the normal behaviour (null = timeout) */
    public array $queue = [];
    /** runs right after a promote was applied (another admin acting at that moment, a lost read-back …) */
    public $afterPromote = null;
    public bool $timeoutAfterWrite = false;
    public bool $refusePromote = false;

    public function __invoke(string $method, array $params, int $timeout): ?array
    {
        $answer = !empty($this->queue[$method]) ? array_shift($this->queue[$method]) : $this->answer($method, $params);
        $this->log[] = [$method, $params, $answer];
        return $answer;
    }

    public function count(string $method = ''): int
    {
        return count(array_filter($this->log, static fn($l) => $method === '' || $l[0] === $method));
    }

    private function chatError(int $id): ?array
    {
        $c = $this->chats[$id] ?? null;
        if (!$c) return ['ok' => false, 'error_code' => 400, 'description' => 'Bad Request: chat not found'];
        if (!empty($c['kicked'])) return ['ok' => false, 'error_code' => 403, 'description' => 'Forbidden: bot was kicked from the supergroup chat'];
        if (!empty($c['migrate_to'])) return ['ok' => false, 'error_code' => 400, 'description' => 'Bad Request: group chat was upgraded to a supergroup chat',
            'parameters' => ['migrate_to_chat_id' => $c['migrate_to']]];
        return null;
    }

    private function answer(string $method, array $p): ?array
    {
        if ($method === 'getMe') return ['ok' => true, 'result' => $this->me];
        $id = (int) ($p['chat_id'] ?? 0);
        if ($err = $this->chatError($id)) return $err;
        if ($method === 'getChat') return ['ok' => true, 'result' => ['id' => $id, 'type' => $this->chats[$id]['type'], 'title' => $this->chats[$id]['title']]];
        $uid = (int) ($p['user_id'] ?? 0);
        if ($method === 'getChatMember') {
            return ['ok' => true, 'result' => $this->chats[$id]['members'][$uid] ?? ['status' => 'left', 'user' => ['id' => $uid, 'is_bot' => false, 'first_name' => 'Someone']]];
        }
        if ($method !== 'promoteChatMember') return ['ok' => false, 'error_code' => 404, 'description' => 'Not Found: method not found'];
        $bot = $this->chats[$id]['members'][FAKE_BOT_ID] ?? null;
        if (!$bot || $bot['status'] !== 'administrator' || empty($bot['can_promote_members'])) return ['ok' => false, 'error_code' => 400, 'description' => 'Bad Request: not enough rights'];
        $target = $this->chats[$id]['members'][$uid] ?? null;
        if ($target && ($target['status'] === 'creator' || ($target['status'] === 'administrator' && empty($target['can_be_edited'])))) {
            return ['ok' => false, 'error_code' => 400, 'description' => 'Bad Request: CHAT_ADMIN_REQUIRED'];
        }
        if ($this->refusePromote) return ['ok' => false, 'error_code' => 400, 'description' => 'Bad Request: RIGHT_FORBIDDEN'];
        foreach (Anonymity::SUPERGROUP_RIGHTS as $r) if (!empty($p[$r]) && empty($bot[$r])) return ['ok' => false, 'error_code' => 400, 'description' => 'Bad Request: RIGHT_FORBIDDEN'];
        // Telegram: every boolean left out is false, and all false demotes.
        $new = $target ?? ['status' => 'member', 'user' => ['id' => $uid, 'is_bot' => false, 'first_name' => 'Someone']];
        $any = false;
        foreach (Anonymity::SUPERGROUP_RIGHTS as $r) { $new[$r] = !empty($p[$r]); $any = $any || $new[$r]; }
        $new['is_anonymous'] = !empty($p['is_anonymous']);
        if ($any || $new['is_anonymous']) { $new['status'] = 'administrator'; $new['can_be_edited'] = true; }
        else $new = ['status' => 'member', 'user' => $new['user']];
        $this->chats[$id]['members'][$uid] = $new;
        if (is_callable($this->afterPromote)) ($this->afterPromote)($this, $id, $uid);
        if ($this->timeoutAfterWrite) return null;
        return ['ok' => true, 'result' => true];
    }
}

function adminOf(int $tg, string $first, bool $anon, array $over = []): array
{
    return array_merge(['status' => 'administrator', 'user' => ['id' => $tg, 'is_bot' => false, 'first_name' => $first],
        'can_be_edited' => true, 'is_anonymous' => $anon, 'can_manage_chat' => true, 'can_delete_messages' => true, 'can_manage_video_chats' => false,
        'can_restrict_members' => true, 'can_promote_members' => false, 'can_change_info' => false, 'can_invite_users' => true,
        'can_post_stories' => false, 'can_edit_stories' => false, 'can_delete_stories' => false, 'can_pin_messages' => true, 'can_manage_topics' => false,
        'custom_title' => 'Moderator'], $over);
}

function botOf(array $over = []): array
{
    $b = ['status' => 'administrator', 'user' => ['id' => FAKE_BOT_ID, 'is_bot' => true, 'first_name' => 'WaizEarn', 'username' => 'waizearn_bot'],
        'can_be_edited' => false, 'is_anonymous' => false];
    foreach (Anonymity::SUPERGROUP_RIGHTS as $r) $b[$r] = true;
    return array_merge($b, $over);
}

function world(FakeBotApi $f): void
{
    $ana = ['id' => TG_A, 'is_bot' => false, 'first_name' => 'Ana'];
    $f->chats = [
        C1 => ['type' => 'supergroup', 'title' => 'Waiz Community', 'members' => [TG_A => adminOf(TG_A, 'Ana', false), TG_B => adminOf(TG_B, 'Ben', true, ['custom_title' => 'Helper']),
            TG_M => ['status' => 'member', 'user' => ['id' => TG_M, 'is_bot' => false, 'first_name' => 'Mia']], FAKE_BOT_ID => botOf()]],
        C2 => ['type' => 'supergroup', 'title' => 'Waiz Tagalog', 'members' => [TG_A => adminOf(TG_A, 'Ana', true, ['can_manage_topics' => true, 'custom_title' => '']), FAKE_BOT_ID => botOf()]],
        C3 => ['type' => 'supergroup', 'title' => 'Owner Lounge', 'members' => [TG_A => ['status' => 'creator', 'user' => $ana, 'is_anonymous' => false], FAKE_BOT_ID => botOf()]],
        C4 => ['type' => 'group', 'title' => 'Old Basic Group', 'members' => [TG_A => adminOf(TG_A, 'Ana', false), FAKE_BOT_ID => botOf()]],
        C5 => ['type' => 'channel', 'title' => 'Waiz Announcements', 'members' => [TG_A => adminOf(TG_A, 'Ana', false, ['can_post_messages' => true, 'can_edit_messages' => true]), FAKE_BOT_ID => botOf()]],
        C6 => ['type' => 'group', 'title' => 'Moved Group', 'migrate_to' => -1001000000099, 'members' => []],
        C7 => ['type' => 'supergroup', 'title' => 'Kicked', 'kicked' => true, 'members' => []],
        C8 => ['type' => 'supergroup', 'title' => 'Learnify Only', 'members' => [TG_A => adminOf(TG_A, 'Ana', false), FAKE_BOT_ID => botOf()]],
        C9 => ['type' => 'supergroup', 'title' => 'Inactive', 'members' => [TG_A => adminOf(TG_A, 'Ana', false), FAKE_BOT_ID => botOf()]],
        C10 => ['type' => 'supergroup', 'title' => 'Added by someone else', 'members' => [TG_A => adminOf(TG_A, 'Ana', false, ['can_be_edited' => false]), FAKE_BOT_ID => botOf()]],
        C11 => ['type' => 'supergroup', 'title' => 'Weak bot', 'members' => [TG_A => adminOf(TG_A, 'Ana', false), FAKE_BOT_ID => botOf(['can_promote_members' => false])]],
        C12 => ['type' => 'supergroup', 'title' => 'Topics', 'members' => [TG_A => adminOf(TG_A, 'Ana', false, ['can_manage_topics' => true]), FAKE_BOT_ID => botOf(['can_manage_topics' => false])]],
        C13 => ['type' => 'supergroup', 'title' => 'Future rights', 'members' => [TG_A => adminOf(TG_A, 'Ana', false, ['can_fly_rockets' => true]), FAKE_BOT_ID => botOf()]],
    ];
}

// ------------------------------------------------------------------ helpers
$pass = 0; $fail = 0; $T = [];
function ok(bool $cond, string $label): void
{
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ok    $label\n"; } else { $fail++; echo "  FAIL  $label\n"; }
}
function section(string $s): void { echo "\n$s\n"; }
function expectError(callable $fn, string $code, string $label, ?int $status = null): ?ApiError
{
    global $T;
    try { $r = $fn(); $T[] = json_encode($r); ok(false, "$label (expected $code, got success)"); return null; }
    catch (ApiError $e) {
        $T[] = $e->getMessage() . json_encode($e->details) . json_encode($e->fieldErrors);
        ok($e->errorCode === $code && ($status === null || $e->status === $status), "$label → {$e->errorCode} {$e->status}");
        return $e;
    }
}
function signInAs(int $tg, string $first, int $age = 0): string
{
    $init = TelegramInitData::sign(['id' => $tg, 'first_name' => $first, 'last_name' => 'Test', 'username' => strtolower($first) . '_t', 'language_code' => 'en'], PM_BOT_TOKEN, time() - $age);
    return Auth::signIn($init)['token'];
}
function useSession(string $token): array
{
    $_SERVER['HTTP_X_PM_SESSION'] = $token;
    Request::resetFake();
    return Auth::require();
}
function setAnon(array $m, int $chat, bool $want, bool $expect, ?string $version, ?string $key = null): array
{
    global $T;
    Request::resetFake();
    $r = Anonymity::set($m, ['chat' => Anonymity::ref($chat), 'anonymous' => $want, 'expect' => $expect,
        'version' => $version ?? (time() + 300) . '.' . str_repeat('A', 32), 'key' => $key ?? bin2hex(random_bytes(12))]);
    $T[] = json_encode($r);
    return $r;
}
function listAll(array $m): array
{
    global $T;
    $out = []; $cursor = 0; $pages = 0;
    do {
        $page = Anonymity::list($m, $cursor);
        $T[] = json_encode($page);
        $out = array_merge($out, $page['chats']);
        $cursor = $page['next'];
        $pages++;
    } while ($cursor !== null && $page['retry_after'] === 0 && $pages < 10);
    return $out;
}
function rowOf(array $chats, int $chatId): ?array
{
    $ref = Anonymity::ref($chatId);
    foreach ($chats as $c) if ($c['ref'] === $ref) return $c;
    return null;
}
function anonIn(FakeBotApi $f, int $chat, int $tg): ?bool { $m = $f->chats[$chat]['members'][$tg] ?? null; return isset($m['is_anonymous']) ? (bool) $m['is_anonymous'] : null; }

// ------------------------------------------------------------------ throwaway databases
$root = new PDO('mysql:host=127.0.0.1;port=3306;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$suffix = bin2hex(random_bytes(4));
$pmDb = 'wpr_anon_t_' . $suffix;
$mainDb = 'wpr_anon_m_' . $suffix;
$lockConn = null;
$cleanup = static function () use ($root, $pmDb, $mainDb, &$lockConn): void {
    Anonymity::$main = null;
    $lockConn = null;
    Db::reset();
    gc_collect_cycles();
    foreach ([$pmDb, $mainDb] as $db) {
        try { $root->exec("DROP DATABASE IF EXISTS `$db`"); } catch (Throwable $e) { echo "cleanup: could not drop $db: {$e->getMessage()}\n"; }
    }
    foreach ([WAIZ_ROOT . '/protected', sys_get_temp_dir()] as $dir) {
        $marker = $dir . '/promoters-v2-schema-' . substr(hash('sha256', $pmDb), 0, 12) . '.marker';
        if (is_file($marker)) @unlink($marker);
    }
};
register_shutdown_function($cleanup);
$root->exec("CREATE DATABASE `$pmDb` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$root->exec("CREATE DATABASE `$mainDb` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

Config::override(['env' => 'development', 'db_source' => 'config', 'db_dsn' => "mysql:host=127.0.0.1;port=3306;dbname=$pmDb;charset=utf8mb4",
    'db_user' => 'root', 'db_password' => '', 'bot_token' => PM_BOT_TOKEN, 'bot_username' => 'waizearnpromoters_bot',
    'webhook_secret' => str_repeat('w', 40), 'encryption_key_id' => 'kt', 'encryption_keys' => ['kt' => base64_encode(random_bytes(32))]]);
Db::reset();
Schema::ensure();
Db::run('ALTER TABLE pm_members AUTO_INCREMENT = ' . random_int(100000, 900000));   // fresh rate-limit buckets on every run

$main = new PDO("mysql:host=127.0.0.1;port=3306;dbname=$mainDb;charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$main->exec("CREATE TABLE waiz_bot_broadcast_chats (chat_id BIGINT NOT NULL, chat_type VARCHAR(24) NOT NULL DEFAULT 'group', title VARCHAR(255) NOT NULL DEFAULT '',
    username VARCHAR(255) NOT NULL DEFAULT '', bot VARCHAR(32) NOT NULL DEFAULT 'learnify', bot_status VARCHAR(32) NOT NULL DEFAULT '', can_post TINYINT(1) NOT NULL DEFAULT 0,
    active TINYINT(1) NOT NULL DEFAULT 1, PRIMARY KEY (chat_id, bot)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$ins = $main->prepare('INSERT INTO waiz_bot_broadcast_chats (chat_id, chat_type, title, username, bot, bot_status, active) VALUES (?, ?, ?, ?, ?, ?, ?)');
foreach ([[C1, 'supergroup', 'Waiz Community', 'waizcommunity', 'company', 1], [C2, 'supergroup', 'Waiz Tagalog', '', 'company', 1], [C3, 'supergroup', 'Owner Lounge', '', 'company', 1],
          [C4, 'group', 'Old Basic Group', '', 'company', 1], [C5, 'channel', 'Waiz Announcements', 'waizann', 'company', 1], [C6, 'group', 'Moved Group', '', 'company', 1],
          [C7, 'supergroup', 'Kicked', '', 'company', 1], [C8, 'supergroup', 'Learnify Only', '', 'learnify', 1], [C9, 'supergroup', 'Inactive', '', 'company', 0],
          [C10, 'supergroup', 'Added by someone else', '', 'company', 1], [C11, 'supergroup', 'Weak bot', '', 'company', 1], [C12, 'supergroup', 'Topics', '', 'company', 1],
          [C13, 'supergroup', 'Future rights', '', 'company', 1], [TG_A, 'private', 'Ana', '', 'company', 1]] as $r) {
    $ins->execute([$r[0], $r[1], $r[2], $r[3], $r[4], 'administrator', $r[5]]);
}
Anonymity::$main = $main;
$f = new FakeBotApi();
world($f);
AnonBot::$transport = $f;
AnonBot::reset();

echo "Promoters › My admin anonymity — fake Bot API, throwaway databases $pmDb + $mainDb\n";

// ------------------------------------------------------------------ sessions
$tokA = signInAs(TG_A, 'Ana');
$tokB = signInAs(TG_B, 'Ben');
$tokS = signInAs(TG_S, 'Sam');
$tokM = signInAs(TG_M, 'Mia');
$tokBot = signInAs(FAKE_BOT_ID, 'Botty');
$tokOld = signInAs(TG_A, 'Ana', 7200);   // launch data from 2 hours ago: may read, may not write
$tokR = signInAs(TG_R, 'Rae');
$open = new ReflectionMethod(Auth::class, 'open');
$demo = $open->invoke(null, Members::fromTelegram(['id' => Auth::DEMO_TG, 'first_name' => 'Demo', 'last_name' => 'Promoter', 'username' => 'demo_promoter']), '', 'demo');
$tokDemo = $demo['token'];
$sess = Db::one('SELECT kind, auth_at FROM pm_sessions WHERE token_hash = ?', [hash('sha256', $tokA)]);
section('Sessions');
ok(($sess['kind'] ?? '') === 'tg' && !empty($sess['auth_at']) && abs(strtotime($sess['auth_at'] . ' UTC') - time()) < 60, 'a Telegram sign-in stores kind tg and the launch time');
$sOld = Db::one('SELECT auth_at FROM pm_sessions WHERE token_hash = ?', [hash('sha256', $tokOld)]);
ok(abs(strtotime($sOld['auth_at'] . ' UTC') - (time() - 7200)) < 60, 'an older launch keeps its own Telegram time (2 h ago)');
ok((Db::value('SELECT kind FROM pm_sessions WHERE token_hash = ?', [hash('sha256', $tokDemo)])) === 'demo', 'the demo sign-in path stores kind demo');

// ------------------------------------------------------------------ release flag
section('Release flag (off by default)');
$mA = useSession($tokA);
ok(Cfg::get('admin_anon') === false && Me::config()['admin_anon'] === false, 'admin_anon is off by default and the app is told so');
expectError(fn() => Anonymity::list($mA), 'NOT_FOUND', 'flag off: the list does not exist', 404);
expectError(fn() => setAnon($mA, C1, true, false, null), 'NOT_FOUND', 'flag off: a write does not exist', 404);
expectError(fn() => Api::route('anon', 'GET', []), 'NOT_FOUND', 'flag off: GET ?r=anon through the API router', 404);
ok($f->count() === 0, 'flag off: Telegram was never asked');
Cfg::save(['admin_anon' => true], 'test');
ok(Cfg::get('admin_anon') === true && Me::config()['admin_anon'] === true, 'the team turns it on in Dashboard › Promoters › Settings');

// ------------------------------------------------------------------ who may see what
section('List: only chats where Telegram confirms the member is an administrator');
$listA = listAll($mA);
$byReason = [];
foreach ($listA as $c) $byReason[$c['title']] = $c['reason'];
ok(count($listA) === 9, 'Ana sees 9 communities (kicked, moved, other-bot and inactive rows are not shown) — got ' . count($listA));
ok(($byReason['Waiz Community'] ?? 'x') === '' && ($byReason['Waiz Tagalog'] ?? 'x') === '', 'C1 and C2 are editable');
ok(($byReason['Owner Lounge'] ?? '') === 'owner', 'owner: locked with reason owner');
ok(($byReason['Old Basic Group'] ?? '') === 'basic_group', 'basic group: locked with reason basic_group');
ok(($byReason['Waiz Announcements'] ?? '') === 'channel', 'channel: locked with reason channel');
ok(($byReason['Added by someone else'] ?? '') === 'not_editable', 'can_be_edited=false: locked with reason not_editable');
ok(($byReason['Weak bot'] ?? '') === 'bot_cannot_promote', 'bot without can_promote_members: reason bot_cannot_promote');
ok(($byReason['Topics'] ?? '') === 'bot_missing_rights', 'bot lacks a right the member has: reason bot_missing_rights');
ok(($byReason['Future rights'] ?? '') === 'unknown_right', 'an unmapped right: reason unknown_right');
$r1 = rowOf($listA, C1); $r2 = rowOf($listA, C2);
ok($r1 && $r1['anonymous'] === false && $r1['editable'] && is_string($r1['version']) && $r1['link'] === 'https://t.me/waizcommunity', 'C1 view: state off, editable, a version, the public link');
ok($r2 && $r2['anonymous'] === true && $r2['link'] === null, 'C2 view: state on, no link for a private group');
$json = json_encode($listA);
ok(!str_contains($json, '1001000000') && !str_contains($json, (string) TG_A) && !str_contains($json, 'can_'), 'the list carries no chat id, no Telegram id and no rights object');
$p1 = Anonymity::list($mA, 0);
ok(count($p1['chats']) === 8 && $p1['next'] === 10 && $p1['fresh'] === true && $p1['bot'] === '@waizearn_bot', 'paged: 10 candidates per page, next cursor 10, fresh session, @waizearn_bot');
$viaRouter = Api::route('anon', 'GET', ['cursor' => '10']);
ok(count($viaRouter['chats']) === 1 && $viaRouter['chats'][0]['title'] === 'Waiz Community' && $viaRouter['next'] === null, 'GET ?r=anon&cursor=10 through the router: the last page');
ok(listAll(useSession($tokS)) === [], 'a stranger sees nothing');
ok(listAll(useSession($tokM)) === [], 'a regular member sees nothing (members are never promoted)');
$listB = listAll(useSession($tokB));
ok(count($listB) === 1 && $listB[0]['title'] === 'Waiz Community' && $listB[0]['anonymous'] === true, 'Ben sees only his own group, with his own state');

// ------------------------------------------------------------------ both directions, two independent chats
section('Both directions in two independent chats');
$mA = useSession($tokA);
$promotes0 = $f->count('promoteChatMember');
$k1 = 'key-' . bin2hex(random_bytes(8));
$a = setAnon($mA, C1, true, false, $r1['version'], $k1);
ok($a['outcome'] === 'verified' && $a['ok'] === true && anonIn($f, C1, TG_A) === true, 'C1 off → on: verified, and Telegram shows Ana anonymous');
ok(anonIn($f, C2, TG_A) === true && anonIn($f, C1, TG_B) === true && $f->chats[C1]['members'][TG_B]['custom_title'] === 'Helper', 'C2, Ben and his title are untouched');
ok($f->chats[C1]['members'][TG_A]['custom_title'] === 'Moderator', 'Ana keeps her custom title (never sent)');
$last = end($f->log);
ok($last[0] === 'getChatMember' && (int) $last[1]['user_id'] === TG_A, 'success came only after the read-back of Ana');
$b = setAnon($mA, C2, false, true, $r2['version']);
ok($b['outcome'] === 'verified' && anonIn($f, C2, TG_A) === false && anonIn($f, C1, TG_A) === true, 'C2 on → off: verified; C1 stays on');
$c = setAnon($mA, C1, false, true, $a['chat']['version']);
ok($c['outcome'] === 'verified' && anonIn($f, C1, TG_A) === false, 'C1 on → off with the version from the last answer: verified');
$d = setAnon($mA, C2, true, false, $b['chat']['version']);
ok($d['outcome'] === 'verified' && anonIn($f, C2, TG_A) === true, 'C2 off → on: verified');
ok($f->count('promoteChatMember') - $promotes0 === 4, 'exactly one promoteChatMember per change (4)');
ok($f->chats[C1]['members'][FAKE_BOT_ID] == botOf() && $f->chats[C2]['members'][FAKE_BOT_ID] == botOf(), "the bot's own rights and visibility never changed");

section('Same state, idempotency and strict input');
$before = $f->count('promoteChatMember');
$e = setAnon($mA, C1, false, true, null);
ok($e['outcome'] === 'already' && $e['ok'] === true && $f->count('promoteChatMember') === $before, 'already off: verified success without calling promoteChatMember');
$replay = setAnon($mA, C1, true, false, $r1['version'], $k1);
ok(!empty($replay['replayed']) && $replay['outcome'] === 'verified' && $f->count('promoteChatMember') === $before && anonIn($f, C1, TG_A) === false,
    'the same key again returns the stored answer and changes nothing');
expectError(fn() => setAnon($mA, C1, false, false, $r1['version'], $k1), 'IDEMPOTENCY_CONFLICT', 'the same key for a different change', 409);
$calls = $f->count();
foreach (['user_id' => TG_B, 'bot' => 'otherbot', 'custom_title' => 'Boss', 'rights' => ['can_promote_members' => true], 'can_promote_members' => true, 'is_anonymous' => true] as $k => $v) {
    expectError(function () use ($mA, $k, $v) {
        Request::resetFake();
        return Anonymity::set($mA, ['chat' => Anonymity::ref(C1), 'anonymous' => true, 'expect' => false, 'version' => (time() + 60) . '.' . str_repeat('A', 32), 'key' => bin2hex(random_bytes(10)), $k => $v]);
    }, 'VALIDATION_FAILED', "a caller-supplied $k is refused", 422);
}
foreach (['"true"' => 'true', '1' => 1, '"toggle"' => 'toggle', 'null' => null] as $label => $v) {
    expectError(function () use ($mA, $v) {
        Request::resetFake();
        return Anonymity::set($mA, ['chat' => Anonymity::ref(C1), 'anonymous' => $v, 'expect' => false, 'version' => (time() + 60) . '.' . str_repeat('A', 32), 'key' => bin2hex(random_bytes(10))]);
    }, 'VALIDATION_FAILED', "anonymous = $label is not an explicit boolean", 422);
}
expectError(fn() => Api::route('anon/set', 'GET', []), 'METHOD_NOT_ALLOWED', 'a write over GET', 405);
ok($f->count() === $calls, 'refused input never reached Telegram');

// ------------------------------------------------------------------ authorization
section('Authorization');
expectError(fn() => setAnon($mA, C8, true, false, null), 'NOT_FOUND', 'a chat connected to another bot', 404);
expectError(fn() => setAnon($mA, C9, true, false, null), 'NOT_FOUND', 'an inactive connection', 404);
expectError(function () use ($mA) {
    Request::resetFake();
    return Anonymity::set($mA, ['chat' => str_repeat('Z', 22), 'anonymous' => true, 'expect' => false, 'version' => (time() + 60) . '.' . str_repeat('A', 32), 'key' => bin2hex(random_bytes(10))]);
}, 'NOT_FOUND', 'an invented chat reference', 404);
$before = $f->count('promoteChatMember');
$s = setAnon(useSession($tokS), C1, true, false, null);
ok($s['outcome'] === 'refused' && $s['reason'] === 'not_admin' && $s['chat'] === null, 'stranger: refused not_admin, nothing about the chat returned');
$s = setAnon(useSession($tokM), C1, true, false, null);
ok($s['outcome'] === 'refused' && $s['reason'] === 'not_admin', 'regular member: refused not_admin (never promoted)');
$s = setAnon(useSession($tokB), C2, true, false, null);
ok($s['outcome'] === 'refused' && $s['reason'] === 'not_admin', 'an administrator of another group: refused not_admin');
$s = setAnon(useSession($tokBot), C1, true, false, null);
ok($s['outcome'] === 'refused' && $s['reason'] === 'bot_target', '@waizearn_bot as the target: refused bot_target');
$mA = useSession($tokA);
foreach ([[C3, 'owner'], [C4, 'basic_group'], [C5, 'channel'], [C6, 'migrated'], [C7, 'bot_not_in_chat'], [C10, 'not_editable'], [C11, 'bot_cannot_promote'],
          [C12, 'bot_missing_rights'], [C13, 'unknown_right']] as [$chat, $why]) {
    $s = setAnon($mA, $chat, true, false, null);
    ok($s['outcome'] === 'refused' && $s['reason'] === $why, "refused with reason $why");
    if ($why === 'bot_missing_rights') ok(($s['missing'] ?? []) === ['can_manage_topics'], 'the missing bot right is named (can_manage_topics)');
}
$f->chats[C1]['members'][TG_A]['can_post_messages'] = true;
$s = setAnon($mA, C1, true, false, null);
ok($s['reason'] === 'incompatible', 'a channel-only right on a supergroup: refused incompatible');
unset($f->chats[C1]['members'][TG_A]['can_post_messages']);
$saved = $f->chats[C1]['members'][TG_A];
foreach (Anonymity::SUPERGROUP_RIGHTS as $r) $f->chats[C1]['members'][TG_A][$r] = false;
$s = setAnon($mA, C1, true, false, null);
ok($s['reason'] === 'no_rights', 'all rights false: refused (Telegram would read it as a demotion)');
$f->chats[C1]['members'][TG_A] = $saved;
ok($f->count('promoteChatMember') === $before, 'no refusal called promoteChatMember');
expectError(fn() => Anonymity::list(useSession($tokDemo)), 'DEMO_NOT_ALLOWED', 'demo account: no list', 403);
expectError(fn() => setAnon(useSession($tokDemo), C1, true, false, null), 'DEMO_NOT_ALLOWED', 'demo account: no write', 403);
$mR = useSession($tokR);
Db::run("UPDATE pm_members SET status = 'restricted' WHERE id = ?", [$mR['id']]);
expectError(fn() => Anonymity::list(useSession($tokR)), 'ACCOUNT_RESTRICTED', 'a restricted account', 403);
$mOld = useSession($tokOld);
$old = Anonymity::list($mOld, 10);
$oldC1 = rowOf($old['chats'], C1);
ok($old['fresh'] === false && $oldC1 !== null && is_string($oldC1['version']), 'launch data older than an hour: the list still reads (fresh = false)');
expectError(fn() => setAnon($mOld, C1, true, false, $oldC1['version'] ?? null), 'RECENT_AUTH_REQUIRED', 'launch data older than an hour: no write, even with a valid version', 401);
expectError(fn() => TelegramInitData::verify(TelegramInitData::sign(['id' => TG_A, 'first_name' => 'Ana'], PM_BOT_TOKEN, time() - 90000), PM_BOT_TOKEN, 86400),
    'AUTH_EXPIRED', 'launch data older than a day cannot sign in', 401);
$tokX = signInAs(TG_A, 'Ana');
Db::run('UPDATE pm_sessions SET expires_at = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE token_hash = ?', [hash('sha256', $tokX)]);
$_SERVER['HTTP_X_PM_SESSION'] = $tokX;
expectError(fn() => Api::route('anon', 'GET', []), 'AUTH_EXPIRED', 'an expired session (router)', 401);
$tokY = signInAs(TG_A, 'Ana');
$mY = useSession($tokY);
Db::run('DELETE FROM pm_sessions WHERE token_hash = ?', [hash('sha256', $tokY)]);
expectError(fn() => setAnon($mY, C1, true, false, null), 'AUTH_EXPIRED', 'a session ended between sign-in check and write', 401);
$f->me = ['id' => FAKE_BOT_ID, 'is_bot' => true, 'first_name' => 'Impostor', 'username' => 'impostor_bot'];
AnonBot::reset();
$mA = useSession($tokA);
expectError(fn() => Anonymity::list($mA), 'WRONG_BOT', 'wrong bot (username): nothing is read', 503);
$s = setAnon($mA, C1, true, false, null);
ok($s['outcome'] === 'refused' && $s['reason'] === 'wrong_bot', 'wrong bot (username): a write is refused');
$f->me = ['id' => 999, 'is_bot' => true, 'first_name' => 'WaizEarn', 'username' => 'waizearn_bot'];
AnonBot::reset();
expectError(fn() => Anonymity::list($mA), 'WRONG_BOT', 'wrong bot (id does not match the token)', 503);
$f->me = ['id' => FAKE_BOT_ID, 'is_bot' => true, 'first_name' => 'WaizEarn', 'username' => 'waizearn_bot'];
AnonBot::reset();
ok($f->count('promoteChatMember') === $before, 'still no promoteChatMember after every refusal');

// ------------------------------------------------------------------ drift, conflicts and Telegram failures
section('Drift, conflicts and Telegram failures');
$l = Anonymity::list($mA, 10);
$v1 = rowOf($l['chats'], C1)['version'];
$f->chats[C1]['members'][TG_A]['can_pin_messages'] = false;   // another admin changed Ana's rights after she looked
$before = $f->count('promoteChatMember');
$s = setAnon($mA, C1, true, false, $v1);
ok($s['outcome'] === 'stale' && $f->count('promoteChatMember') === $before && is_string($s['chat']['version'] ?? null), 'rights changed after the list: stale, no write, a fresh version');
$s = setAnon($mA, C1, true, false, $s['chat']['version']);
ok($s['outcome'] === 'verified' && $f->chats[C1]['members'][TG_A]['can_pin_messages'] === false, 'after refresh: verified, and the other admin\'s change is kept');
$s = setAnon($mA, C1, false, true, (time() + 300) . '.' . str_repeat('B', 32));
ok($s['outcome'] === 'stale', 'a forged version: stale');
$s = setAnon($mA, C1, false, false, $s['chat']['version']);
ok($s['outcome'] === 'stale', 'an expected state that does not match Telegram: stale');
$s = setAnon($mA, C1, false, true, $s['chat']['version']);
ok($s['outcome'] === 'verified' && anonIn($f, C1, TG_A) === false, 'back off with the fresh version');

$v2 = rowOf(listAll($mA), C2)['version'];
$f->afterPromote = static function (FakeBotApi $fx, int $chat, int $uid): void { $fx->chats[$chat]['members'][$uid]['can_delete_messages'] = false; };
$s = setAnon($mA, C2, false, true, $v2);
$f->afterPromote = null;
ok($s['outcome'] === 'conflict' && $s['reason'] === 'frozen', 'rights drifted during the write: conflict, writes frozen');
ok(Anonymity::frozenCount() === 1 && (Admin::badges()['anon'] ?? 0) === 1, 'the team sees one alert (badge)');
$alerts = Anonymity::staffAlerts();
ok(count($alerts) === 1 && $alerts[0]['chat'] === 'Waiz Tagalog' && $alerts[0]['member'] === 'Ana Test' && str_contains($alerts[0]['detail'], 'can_delete_messages'), 'the private alert names the group, the member and what changed');
$ev = Db::one("SELECT actor, subject, data FROM pm_events WHERE action = 'anon.frozen' ORDER BY id DESC LIMIT 1");
ok($ev && !str_contains((string) $ev['data'], '1001000000') && str_contains((string) $ev['data'], Anonymity::ref(C2)), 'the event log holds the opaque chat reference, not the chat id');
$calls = $f->count();
$s = setAnon($mA, C2, true, false, null);
ok($s['outcome'] === 'refused' && $s['reason'] === 'frozen' && $f->count() === $calls, 'frozen: refused before Telegram is even asked');
ok((rowOf(listAll($mA), C2)['reason'] ?? '') === 'frozen', 'frozen: the list shows the lock');
expectError(fn() => Admin::handle('anon_unfreeze', ['chat_id' => C2, 'member_id' => $mA['id']], 'dash:test', false), 'METHOD_NOT_ALLOWED', 'unfreeze needs POST', 405);
$u = Admin::handle('anon_unfreeze', ['chat_id' => C2, 'member_id' => $mA['id']], 'dash:test', true);
ok($u['ok'] === true && $u['rows'] === [] && Anonymity::frozenCount() === 0, 'the team clears the alert in Dashboard › Promoters › Settings');
ok(count(Admin::handle('settings', [], 'dash:test', false)['anon']) === 0 && Admin::handle('anon_alerts', [], 'dash:test', false)['rows'] === [], 'settings + anon_alerts return the (now empty) list');
$f->chats[C2]['members'][TG_A]['can_delete_messages'] = true;
$c2 = rowOf(listAll($mA), C2);
ok($c2['editable'] === true, 'after unfreeze the switch is editable again');

$s0 = $c2['anonymous'];
$f->timeoutAfterWrite = true;
$before = $f->count('promoteChatMember');
$s = setAnon($mA, C2, !$s0, $s0, $c2['version']);
$f->timeoutAfterWrite = false;
ok($s['outcome'] === 'verified' && anonIn($f, C2, TG_A) === !$s0 && $f->count('promoteChatMember') === $before + 1, 'timeout after a successful write: the read-back proves it (verified, one write)');

$c2 = rowOf(listAll($mA), C2);
$kLost = 'lost-' . bin2hex(random_bytes(8));
$f->afterPromote = static function (FakeBotApi $fx): void { $fx->queue['getChatMember'] = [null]; $fx->afterPromote = null; };
$s = setAnon($mA, C2, !$c2['anonymous'], $c2['anonymous'], $c2['version'], $kLost);
ok($s['outcome'] === 'pending' && $s['ok'] === false && !empty($s['retry']), 'read-back lost: pending, never shown as success');
$s2 = setAnon($mA, C2, !$c2['anonymous'], $c2['anonymous'], $c2['version'], $kLost);
ok($s2['outcome'] === 'already' && empty($s2['replayed']) && $f->count('promoteChatMember') === $before + 2, 'retry with the same key re-reads Telegram: already applied, no second write');

$c2 = rowOf(listAll($mA), C2);
$f->refusePromote = true;
$s = setAnon($mA, C2, !$c2['anonymous'], $c2['anonymous'], $c2['version']);
$f->refusePromote = false;
ok($s['outcome'] === 'refused' && $s['reason'] === 'telegram_refused' && anonIn($f, C2, TG_A) === $c2['anonymous'], 'Telegram refuses the write: refused, state unchanged');

$f->queue['getChat'] = [['ok' => false, 'error_code' => 429, 'description' => 'Too Many Requests: retry after 7', 'parameters' => ['retry_after' => 7]]];
$s = setAnon($mA, C2, !$c2['anonymous'], $c2['anonymous'], $c2['version']);
ok($s['outcome'] === 'rate_limited' && ($s['retry_after'] ?? 0) === 7, '429: rate_limited with Telegram\'s retry_after (7 s)');
$calls = $f->count();
$s = setAnon($mA, C2, !$c2['anonymous'], $c2['anonymous'], $c2['version']);
$page = Anonymity::list($mA, 0);
ok($s['outcome'] === 'rate_limited' && $page['retry_after'] > 0 && $page['chats'] === [] && $page['next'] === 0 && $f->count() === $calls,
    'during the wait nobody calls Telegram again (write and list wait it out)');
AnonBot::reset();

$f->queue['getChat'] = [null];
$s = setAnon($mA, C2, !$c2['anonymous'], $c2['anonymous'], $c2['version']);
ok($s['outcome'] === 'refused' && $s['reason'] === 'telegram_unreachable' && !empty($s['retry']), 'Telegram timeout before any write: refused, retryable');

section('Concurrent requests');
$lockConn = new PDO("mysql:host=127.0.0.1;port=3306;dbname=$pmDb;charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$lockConn->query("SELECT GET_LOCK('pm_anon:" . C1 . ':' . TG_A . "', 0)")->fetchColumn();
$c1 = rowOf(listAll($mA), C1);
$before = $f->count('promoteChatMember');
expectError(fn() => setAnon($mA, C1, true, false, $c1['version']), 'BUSY', 'a second write for the same chat and member waits', 409);
ok($f->count('promoteChatMember') === $before, 'the busy request never wrote');
$lockConn->query("SELECT RELEASE_LOCK('pm_anon:" . C1 . ':' . TG_A . "')")->fetchColumn();
$s = setAnon($mA, C1, true, false, $c1['version']);
ok($s['outcome'] === 'verified', 'after the first finishes, the next one runs');
$_SERVER['HTTP_X_PM_SESSION'] = $tokA;
Request::resetFake();
$viaRouter = Api::route('anon/set', 'POST', ['chat' => Anonymity::ref(C1), 'anonymous' => false, 'expect' => true, 'version' => $s['chat']['version'], 'key' => bin2hex(random_bytes(10))]);
ok($viaRouter['outcome'] === 'verified' && anonIn($f, C1, TG_A) === false, 'POST ?r=anon/set through the API router: verified');

// ------------------------------------------------------------------ what went out to Telegram
section('Outgoing calls, audit and secrets');
$allowed = ['getMe', 'getChat', 'getChatMember', 'promoteChatMember'];
ok(!array_diff(array_unique(array_column($f->log, 0)), $allowed), 'only getMe, getChat, getChatMember and promoteChatMember were ever called (no message to any group)');
$checked = 0; $bad = [];
foreach ($f->log as $i => [$method, $params, $answer]) {
    if ($method !== 'promoteChatMember') continue;
    $snap = null;
    for ($j = $i - 1; $j >= 0; $j--) {
        [$m2, $p2, $a2] = $f->log[$j];
        if ($m2 === 'getChatMember' && (int) $p2['chat_id'] === (int) $params['chat_id'] && (int) $p2['user_id'] === (int) $params['user_id']) { $snap = $a2['result'] ?? null; break; }
    }
    $checked++;
    if (!$snap) { $bad[] = "#$i no pre-read"; continue; }
    $keys = array_keys($params); sort($keys);
    $want = array_merge(['chat_id', 'user_id', 'is_anonymous'], Anonymity::SUPERGROUP_RIGHTS); sort($want);
    if ($keys !== $want) $bad[] = "#$i fields";
    foreach (Anonymity::SUPERGROUP_RIGHTS as $r) if ($params[$r] !== $snap[$r]) $bad[] = "#$i $r";
    if ($params['is_anonymous'] === $snap['is_anonymous']) $bad[] = "#$i boolean did not change";
    if (!in_array(true, array_intersect_key($params, array_flip(Anonymity::SUPERGROUP_RIGHTS)), true)) $bad[] = "#$i all false";
}
ok($checked >= 9 && !$bad, "every promoteChatMember ($checked) carried the complete pre-read rights; only is_anonymous differed" . ($bad ? ' — ' . implode(', ', $bad) : ''));
$audit = Db::all('SELECT * FROM pm_anon_audit');
$auditJson = json_encode($audit);
ok(count($audit) > 10 && !str_contains($auditJson, (string) TG_A) && !str_contains($auditJson, '1001000000') && !str_contains($auditJson, 'Ana'), 'audit rows: no Telegram id, no chat id, no name');
ok(!array_filter($audit, static fn($r) => !preg_match('/^[A-Za-z0-9_-]{22}$/', $r['actor_ref']) || !preg_match('/^[A-Za-z0-9_-]{22}$/', $r['chat_ref']) || !preg_match('/^[a-f0-9]{16}$/', $r['request_id'])),
    'audit rows: opaque actor and chat references, a request id');
$outcomes = array_unique(array_column($audit, 'outcome'));
ok(!array_diff(['attempt', 'verified', 'already', 'conflict', 'pending'], $outcomes) && (bool) preg_grep('/^refused:/', $outcomes), 'audit outcomes recorded: attempt, verified, already, conflict, pending, refused:…');
Db::run("INSERT INTO pm_anon_audit (actor_ref, chat_ref, request_id, desired, outcome, created_at) VALUES ('x', 'y', '', 1, 'old', UTC_TIMESTAMP() - INTERVAL 31 DAY)");
Db::run("INSERT INTO pm_anon_requests (idem, member_id, chat_ref, desired, result, created_at) VALUES (?, 1, 'y', 1, '{}', UTC_TIMESTAMP() - INTERVAL 3 DAY)", [str_repeat('0', 64)]);
setAnon($mA, C1, false, false, null);
ok((int) Db::value("SELECT COUNT(*) FROM pm_anon_audit WHERE outcome = 'old'") === 0 && (int) Db::value('SELECT COUNT(*) FROM pm_anon_requests WHERE idem = ?', [str_repeat('0', 64)]) === 0,
    'short retention: audit rows after 30 days and stored answers after 2 days are removed');
$f->queue['getChat'] = [['ok' => false, 'error_code' => 400, 'description' => 'Bad Request: see https://api.telegram.org/bot' . TELEGRAM_BOT_TOKEN . '/getChat']];
$raw = AnonBot::call('getChat', ['chat_id' => C1]);
ok(!str_contains($raw['description'], TELEGRAM_BOT_TOKEN) && !str_contains($raw['description'], 'api.telegram.org'), 'a Telegram description never carries the token or the address');
$threw = false;
try { AnonBot::call('sendMessage', ['chat_id' => C1, 'text' => 'hi']); } catch (LogicException $e) { $threw = true; }
ok($threw, 'the adapter refuses any other Bot API method (sendMessage)');
$all = implode("\n", $T);
ok(!str_contains($all, TELEGRAM_BOT_TOKEN) && !str_contains($all, substr(TELEGRAM_BOT_TOKEN, 11)), 'no answer or error in this run contains the bot token');

echo "\nadmin-anonymity-test: $pass passed, $fail failed\n";
$cleanup();
$left = (int) $root->query("SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME IN ('$pmDb', '$mainDb')")->fetchColumn();
echo $left === 0 ? "throwaway databases dropped\n" : "WARNING: $left throwaway database(s) left\n";
exit($fail === 0 && $left === 0 ? 0 : 1);
